'use strict';
/* Pure sizing/quality/format math for the image tool. UMD-style: works in the
   browser (window.ImageCore) and in Node tests (require). No DOM access here.
   PHP mirrors: compute_target_size(), savings_percent(), output_filename()
   in app/bootstrap.php — keep the formulas in sync. */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.ImageCore = factory();
})(typeof self !== 'undefined' ? self : this, function () {
  var INPUT_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp'];
  var OUTPUT_FORMATS = ['jpeg', 'png', 'webp'];

  function clampQuality(q) {
    q = Math.round(Number(q));
    if (!isFinite(q)) return 82;
    return Math.max(1, Math.min(100, q));
  }
  /* Fit w x h inside maxW x maxH (0 = no limit), preserve aspect, never upscale. */
  function computeTargetSize(w, h, maxW, maxH) {
    w = Math.floor(Number(w)); h = Math.floor(Number(h));
    maxW = Math.floor(Number(maxW) || 0); maxH = Math.floor(Number(maxH) || 0);
    if (!(w >= 1) || !(h >= 1)) return { width: 0, height: 0, scale: 0 };
    var scale = 1;
    if (maxW > 0) scale = Math.min(scale, maxW / w);
    if (maxH > 0) scale = Math.min(scale, maxH / h);
    if (scale >= 1) return { width: w, height: h, scale: 1 };
    return {
      width: Math.max(1, Math.round(w * scale)),
      height: Math.max(1, Math.round(h * scale)),
      scale: scale
    };
  }
  /* Positive = output smaller. One decimal place. */
  function savingsPercent(originalBytes, outputBytes) {
    originalBytes = Number(originalBytes); outputBytes = Number(outputBytes);
    if (!(originalBytes > 0)) return 0;
    return Math.round((1 - outputBytes / originalBytes) * 1000) / 10;
  }
  function formatBytes(n) {
    n = Number(n);
    if (!(n >= 0)) return '0 B';
    if (n < 1024) return Math.round(n) + ' B';
    if (n < 1048576) return (Math.round(n / 1024 * 10) / 10) + ' KB';
    return (Math.round(n / 1048576 * 100) / 100) + ' MB';
  }
  function outputFilename(originalName, format) {
    var base = String(originalName || 'image').split(/[\\/]/).pop().replace(/\.[^.]*$/, '');
    base = base.replace(/[^A-Za-z0-9._-]+/g, '-').replace(/^[-.]+|[-.]+$/g, '');
    if (!base) base = 'image';
    var ext = format === 'jpeg' ? 'jpg' : String(format || 'jpg');
    return base.slice(0, 80) + '.' + ext;
  }
  /* Validate file metadata before decode. limits: {maxBytes, maxFiles} checked by caller for count. */
  function validateFileMeta(meta, limits) {
    limits = limits || {};
    var maxBytes = limits.maxBytes || 20 * 1048576;
    if (!meta || !meta.type) return { ok: false, error: 'Unknown file type.' };
    if (INPUT_TYPES.indexOf(meta.type) === -1)
      return { ok: false, error: 'Unsupported type ' + meta.type + '. Use JPEG, PNG, WebP, GIF or BMP.' };
    if (!(meta.size > 0)) return { ok: false, error: 'File is empty.' };
    if (meta.size > maxBytes)
      return { ok: false, error: 'File is ' + formatBytes(meta.size) + '; limit is ' + formatBytes(maxBytes) + '.' };
    return { ok: true, error: '' };
  }
  function validateDimensions(w, h, limits) {
    limits = limits || {};
    var maxDim = limits.maxDimension || 12000;
    var maxPix = limits.maxPixels || 60000000;
    if (!(w >= 1) || !(h >= 1)) return { ok: false, error: 'Could not read image dimensions.' };
    if (w > maxDim || h > maxDim) return { ok: false, error: 'Dimensions ' + w + 'x' + h + ' exceed ' + maxDim + 'px per side.' };
    if (w * h > maxPix) return { ok: false, error: 'Image has too many pixels (limit ' + maxPix + ').' };
    return { ok: true, error: '' };
  }
  /* Which output formats to offer given browser encode support booleans. */
  function availableFormats(support) {
    support = support || {};
    return OUTPUT_FORMATS.filter(function (f) {
      if (f === 'webp') return !!support.webp;
      return true; // jpeg + png canvas encoding is universally supported
    });
  }
  return {
    INPUT_TYPES: INPUT_TYPES, OUTPUT_FORMATS: OUTPUT_FORMATS,
    clampQuality: clampQuality, computeTargetSize: computeTargetSize,
    savingsPercent: savingsPercent, formatBytes: formatBytes,
    outputFilename: outputFilename, validateFileMeta: validateFileMeta,
    validateDimensions: validateDimensions, availableFormats: availableFormats
  };
});
