'use strict';
/* Batch image compressor/converter using the browser Canvas engine.
   Files are decoded and re-encoded locally (metadata stripped by re-encode).
   Saving to account history uploads only the processed result; the server
   re-validates mime/size/dimensions before private storage. */
(function () {
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  var tool = document.getElementById('image-tool');
  if (!tool || !window.ImageCore) return;
  var Core = window.ImageCore;
  var loggedIn = tool.getAttribute('data-logged-in') === '1';
  var maxFiles = Number(tool.getAttribute('data-max-files') || 10);
  var csrf = tool.getAttribute('data-csrf') || '';
  var drop = document.getElementById('drop-zone');
  var input = document.getElementById('file-input');
  var queueEl = document.getElementById('queue');
  var statusEl = document.getElementById('tool-status');
  var qualityEl = document.getElementById('quality');
  var qualityVal = document.getElementById('quality-val');
  var formatEl = document.getElementById('format');
  var maxWEl = document.getElementById('max-width');
  var maxHEl = document.getElementById('max-height');
  var items = []; // {file,url,w,h,result:{blob,url,w,h,name}|null,savedId}

  function setStatus(msg, isErr) {
    statusEl.textContent = msg || '';
    statusEl.className = isErr ? 'flash err' : 'flash ok';
    statusEl.style.display = msg ? '' : 'none';
  }
  if (qualityEl) qualityEl.addEventListener('input', function () { qualityVal.textContent = qualityEl.value; });

  /* Detect WebP encode support honestly; disable the option if unsupported. */
  (function detectWebp() {
    var c = document.createElement('canvas'); c.width = c.height = 1;
    var supported = c.toDataURL('image/webp').indexOf('data:image/webp') === 0;
    var opt = formatEl.querySelector('option[value="webp"]');
    if (opt && !supported) { opt.disabled = true; opt.textContent = 'WebP (not supported by this browser)'; }
    var note = document.getElementById('webp-note');
    if (note) note.textContent = supported
      ? 'This browser can encode WebP, so WebP output is available.'
      : 'This browser cannot encode WebP, so WebP output is disabled here. JPEG/PNG still work.';
  })();

  function addFiles(fileList) {
    var added = 0, errors = [];
    Array.prototype.forEach.call(fileList, function (file) {
      if (items.length >= maxFiles) { errors.push('Batch limit is ' + maxFiles + ' image(s)' + (loggedIn ? '.' : ' for guests — create an account for more.')); return; }
      var v = Core.validateFileMeta({ type: file.type, size: file.size }, { maxBytes: 20 * 1048576 });
      if (!v.ok) { errors.push(file.name + ': ' + v.error); return; }
      items.push({ file: file, url: URL.createObjectURL(file), w: 0, h: 0, result: null, savedId: 0 });
      added++;
    });
    if (errors.length) setStatus(errors.join(' '), true);
    else if (added) setStatus(added + ' image(s) added. Choose settings, then Process all.');
    render();
  }

  input.addEventListener('change', function () { addFiles(input.files); input.value = ''; });
  ['dragover', 'dragenter'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('dragging'); });
  });
  ['dragleave', 'drop'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('dragging'); });
  });
  drop.addEventListener('drop', function (e) { addFiles(e.dataTransfer.files); });

  function decode(file) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () { resolve({ img: img, url: url }); };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('Browser could not decode ' + file.name)); };
      img.src = url;
    });
  }

  function processItem(item) {
    var format = formatEl.value;
    var quality = Core.clampQuality(qualityEl.value) / 100;
    return decode(item.file).then(function (d) {
      var img = d.img;
      item.w = img.naturalWidth; item.h = img.naturalHeight;
      var dv = Core.validateDimensions(item.w, item.h, {});
      if (!dv.ok) { URL.revokeObjectURL(d.url); throw new Error(item.file.name + ': ' + dv.error); }
      var target = Core.computeTargetSize(item.w, item.h, Number(maxWEl.value) || 0, Number(maxHEl.value) || 0);
      var canvas = document.createElement('canvas');
      canvas.width = target.width; canvas.height = target.height;
      var ctx = canvas.getContext('2d');
      if (format === 'jpeg') { ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, canvas.width, canvas.height); }
      ctx.drawImage(img, 0, 0, target.width, target.height);
      URL.revokeObjectURL(d.url);
      return new Promise(function (resolve, reject) {
        canvas.toBlob(function (blob) {
          if (!blob) { reject(new Error('Encoding failed for ' + item.file.name)); return; }
          if (blob.type !== 'image/' + format) {
            reject(new Error('This browser cannot encode ' + format.toUpperCase() + ' (it produced ' + blob.type + '). Choose another format.'));
            return;
          }
          if (item.result) URL.revokeObjectURL(item.result.url);
          item.result = {
            blob: blob, url: URL.createObjectURL(blob),
            w: target.width, h: target.height,
            name: Core.outputFilename(item.file.name, format), format: format,
            quality: Core.clampQuality(qualityEl.value)
          };
          item.savedId = 0;
          resolve(item);
        }, 'image/' + format, quality);
      });
    });
  }

  function download(item) {
    var a = document.createElement('a');
    a.href = item.result.url; a.download = item.result.name;
    document.body.appendChild(a); a.click(); a.remove();
  }

  function saveItem(item) {
    var fd = new FormData();
    fd.append('csrf', csrf);
    fd.append('image', item.result.blob, item.result.name);
    fd.append('original_name', item.file.name);
    fd.append('original_size', String(item.file.size));
    fd.append('original_width', String(item.w));
    fd.append('original_height', String(item.h));
    fd.append('format_out', item.result.format);
    fd.append('quality', String(item.result.quality));
    return fetch('index.php?r=save_image', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (res) { return res.json().then(function (j) { if (!res.ok || !j.ok) throw new Error(j.error || 'Save failed'); return j; }); })
      .then(function (j) { item.savedId = j.id; return j; });
  }

  function render() {
    queueEl.innerHTML = '';
    items.forEach(function (item, idx) {
      var card = document.createElement('div'); card.className = 'card queue-item';
      var title = document.createElement('h3');
      title.textContent = (idx + 1) + '. ' + item.file.name;
      card.appendChild(title);
      if (item.file.type === 'image/gif') {
        var warn = document.createElement('p'); warn.className = 'flash warn';
        warn.textContent = 'GIF: re-encoding keeps only the first frame (animation is not preserved).';
        card.appendChild(warn);
      }
      var cols = document.createElement('div'); cols.className = 'compare';
      var before = document.createElement('figure');
      before.innerHTML = '<figcaption>Before</figcaption>';
      var bimg = document.createElement('img'); bimg.src = item.url; bimg.alt = 'Original ' + item.file.name;
      var bmeta = document.createElement('p'); bmeta.className = 'muted';
      bmeta.textContent = Core.formatBytes(item.file.size) + (item.w ? ' · ' + item.w + '×' + item.h : '');
      before.appendChild(bimg); before.appendChild(bmeta);
      cols.appendChild(before);
      var after = document.createElement('figure');
      after.innerHTML = '<figcaption>After</figcaption>';
      if (item.result) {
        var aimg = document.createElement('img'); aimg.src = item.result.url; aimg.alt = 'Processed ' + item.result.name;
        var saved = Core.savingsPercent(item.file.size, item.result.blob.size);
        var ameta = document.createElement('p');
        ameta.innerHTML = '';
        ameta.textContent = Core.formatBytes(item.result.blob.size) + ' · ' + item.result.w + '×' + item.result.h +
          ' · ' + (saved >= 0 ? saved + '% smaller' : Math.abs(saved) + '% larger') + ' · ' + item.result.name;
        after.appendChild(aimg); after.appendChild(ameta);
      } else {
        var p = document.createElement('p'); p.className = 'muted'; p.textContent = 'Not processed yet.';
        after.appendChild(p);
      }
      cols.appendChild(after);
      card.appendChild(cols);
      var actions = document.createElement('p');
      function btn(label, fn, disabled) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'btn small ghost'; b.textContent = label; b.disabled = !!disabled;
        b.addEventListener('click', fn); actions.appendChild(b); actions.appendChild(document.createTextNode(' '));
      }
      btn('Process', function () {
        processItem(item).then(render).catch(function (e) { setStatus(e.message, true); });
      });
      if (item.result) {
        btn('Download', function () { download(item); });
        if (loggedIn) btn(item.savedId ? 'Saved ✓' : 'Save to history', function () {
          saveItem(item).then(function () { setStatus('Saved ' + item.result.name + ' to your history.'); render(); })
            .catch(function (e) { setStatus(e.message, true); });
        }, !!item.savedId);
      }
      btn('Remove', function () {
        URL.revokeObjectURL(item.url);
        if (item.result) URL.revokeObjectURL(item.result.url);
        items.splice(idx, 1); render();
      });
      card.appendChild(actions);
      queueEl.appendChild(card);
    });
    document.getElementById('batch-actions').style.display = items.length ? '' : 'none';
  }

  document.getElementById('process-all').addEventListener('click', function () {
    if (!items.length) return;
    setStatus('Processing ' + items.length + ' image(s) sequentially…');
    var chain = Promise.resolve(), done = 0, failed = [];
    items.forEach(function (item) {
      chain = chain.then(function () {
        return processItem(item).then(function () { done++; render(); })
          .catch(function (e) { failed.push(e.message); });
      });
    });
    chain.then(function () {
      render();
      var totalIn = 0, totalOut = 0;
      items.forEach(function (i) { if (i.result) { totalIn += i.file.size; totalOut += i.result.blob.size; } });
      var msg = 'Processed ' + done + '/' + items.length + '. Total ' + Core.formatBytes(totalIn) + ' → ' +
        Core.formatBytes(totalOut) + ' (' + Core.savingsPercent(totalIn, totalOut) + '% saved). Metadata stripped by re-encode.';
      if (failed.length) msg += ' Failed: ' + failed.join(' ');
      setStatus(msg, failed.length > 0);
    });
  });

  document.getElementById('download-all').addEventListener('click', function () {
    var ready = items.filter(function (i) { return i.result; });
    if (!ready.length) { setStatus('Process at least one image first.', true); return; }
    if (loggedIn) {
      setStatus('Saving results, then downloading a ZIP…');
      var chain = Promise.resolve();
      ready.forEach(function (item) {
        if (!item.savedId) chain = chain.then(function () { return saveItem(item); });
      });
      chain.then(function () {
        render();
        var ids = ready.map(function (i) { return i.savedId; }).join(',');
        window.location.href = 'index.php?r=zip&ids=' + encodeURIComponent(ids);
      }).catch(function (e) { setStatus(e.message, true); });
    } else {
      setStatus('Guest mode: downloading files one by one (your browser may ask permission). Create an account for a single ZIP download.');
      ready.forEach(function (item, i) { setTimeout(function () { download(item); }, i * 400); });
    }
  });

  document.getElementById('clear-all').addEventListener('click', function () {
    items.forEach(function (i) { URL.revokeObjectURL(i.url); if (i.result) URL.revokeObjectURL(i.result.url); });
    items = []; render(); setStatus('');
  });

  render();
})();
