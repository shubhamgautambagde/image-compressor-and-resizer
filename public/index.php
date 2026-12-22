<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
start_session();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'");
$r = (string)($_GET['r'] ?? 'home');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
function post_csrf(): void { if (!csrf_ok()) { http_response_code(419); exit('Invalid or expired form token. Go back and try again.'); } }
function page(string $title, string $html): void { layout_start($title); echo $html; layout_end(); }
function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data); exit;
}

try {
switch ($r) {

case 'home': {
    $u = current_user();
    $h = '<section class="hero"><h1>Compress, resize and convert images — right in your browser.</h1>'
       . '<p>Batch-process JPEG, PNG, WebP, GIF and BMP images with a quality slider, size limits and format conversion. See before/after bytes and percent saved, then download. Files are processed locally; nothing is uploaded unless you save a result to your account.</p>'
       . '<p><a class="btn" href="?r=tool">Open the compressor</a>'
       . ($u ? ' <a class="btn ghost" href="?r=history">My images</a>' : ' <a class="btn ghost" href="?r=register">Create free account</a>') . '</p>'
       . '<p class="muted">Guest batch: up to ' . (int)cfg('guest_max_files') . ' images. Account batch: up to ' . (int)cfg('account_max_files') . ' with private history.</p></section>'
       . '<section class="grid3">'
       . '<div class="card"><h2>Batch queue</h2><p>Drag &amp; drop multiple images, process them sequentially, compare side by side, download one by one or all at once.</p><a href="?r=tool">Try it →</a></div>'
       . '<div class="card"><h2>Honest format support</h2><p>WebP output is offered only when your browser can actually encode it — detected live, never claimed blindly.</p><a href="?r=features">Engine details →</a></div>'
       . '<div class="card"><h2>Private history</h2><p>Saved results live outside the public folder under random names, visible only to you, with expiry and ZIP download.</p><a href="?r=' . ($u ? 'history' : 'register') . '">' . ($u ? 'My images →' : 'Create account →') . '</a></div>'
       . '</section><section><h2>Engines — honestly</h2>' . engine_table() . '</section>';
    page('Home', $h);
    break;
}

case 'features': {
    page('Features', '<h1>Features</h1><div class="grid3">'
      . '<div class="card"><h2>Quality + resize</h2><p>Quality slider for JPEG/WebP, max width/height with aspect ratio preserved and never upscaled.</p></div>'
      . '<div class="card"><h2>Metadata stripped</h2><p>Re-encoding drops EXIF (including GPS) by default. Transparency is preserved for PNG/WebP; JPEG gets a white background.</p></div>'
      . '<div class="card"><h2>Before / after</h2><p>Every file shows original and output bytes, dimensions and percent saved before you download.</p></div></div>'
      . '<h2>Engines &amp; limits</h2>' . engine_table()
      . '<p class="muted">Input limit 20 MB per file in the browser; saved results up to ' . (int)cfg('max_upload_mb') . ' MB, max ' . number_format((int)cfg('max_dimension')) . 'px per side and ' . number_format((int)cfg('max_pixels')) . ' pixels (validated again on the server).</p>');
    break;
}

case 'pricing': {
    $h = '<h1>Pricing</h1><p class="flash warn">SAMPLE pricing only — payments are NOT connected and no checkout exists in this build. The owner must set real prices before launch.</p><div class="grid3">';
    foreach (sample_plans() as [$name, $price, $feats]) {
        $h .= '<div class="card"><h2>' . e($name) . '</h2><p class="price">' . '₹' . number_format($price) . '<span class="muted"> /month (sample)</span></p><ul>';
        foreach ($feats as $f) $h .= '<li>' . e($f) . '</li>';
        $h .= '</ul><a class="btn ghost" href="?r=register">Start free</a></div>';
    }
    page('Pricing (sample)', $h . '</div>');
    break;
}

case 'faq': {
    $qa = [
        ['Are my images uploaded?', 'Processing happens in your browser via the Canvas API. Nothing is uploaded unless you click "Save to history" (account only) or use the optional server engine when GD is available on the host.'],
        ['Which formats can I convert to?', 'JPEG and PNG always; WebP only when your browser can encode it (the tool detects this and disables the option otherwise). AVIF output is not offered in this build.'],
        ['What happens to transparency and animation?', 'PNG/WebP keep transparency. JPEG has none, so transparent areas become white. Animated GIF/WebP keep only the first frame — the tool warns you.'],
        ['Is metadata (EXIF/GPS) kept?', 'No. Re-encoding strips metadata by default, which is the privacy-safe choice.'],
        ['Why is my PNG sometimes larger after "compression"?', 'PNG is lossless; quality mainly affects JPEG/WebP. For photos, JPEG or WebP at quality 75–85 usually saves the most. The tool always shows the real before/after sizes.'],
        ['How long are saved images kept?', (int)cfg('expiry_days') . ' days by default (owner-configurable), then the cleanup cron deletes them.'],
        ['Is email connected?', 'No. Password-reset links are shown on-screen in demo mode only and labelled as such.'],
    ];
    $h = '<h1>FAQ</h1>';
    foreach ($qa as [$qq, $aa]) $h .= '<details class="card"><summary>' . e($qq) . '</summary><p>' . e($aa) . '</p></details>';
    page('FAQ', $h);
    break;
}

case 'privacy': case 'terms': {
    $kind = $r === 'privacy' ? 'Privacy policy' : 'Terms of service';
    page($kind, '<h1>' . $kind . '</h1><p class="flash warn">Placeholder — owner review required. This text is not legal advice and must be replaced by the owner before launch.</p>'
      . '<p>Browser processing keeps images on your device. Results you save are stored privately, shown only to your account, and deleted at expiry or when you delete them. The owner must document data retention, subprocessors, refunds, acceptable use and contact details here.</p>');
    break;
}

case 'register': {
    if ($method === 'POST') {
        post_csrf();
        try {
            $u = create_user((string)($_POST['name'] ?? ''), (string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
            session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id'];
            flash('Welcome! ' . ((int)$u['is_admin'] ? 'You are the first user, so you are the admin.' : 'Your account is ready.'));
            redirect('dashboard');
        } catch (Throwable $ex) { flash($ex->getMessage(), 'err'); redirect('register'); }
    }
    page('Create account', '<h1>Create account</h1><form method="post" class="form card">' . csrf_field()
      . '<label>Full name<input name="name" required maxlength="120" autocomplete="name"></label>'
      . '<label>Email<input name="email" type="email" required maxlength="190" autocomplete="email"></label>'
      . '<label>Password (min 8 characters)<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>'
      . '<button class="btn" type="submit">Create account</button><p class="muted">The first registered user becomes admin. Email verification is NOT connected in this build.</p></form>');
    break;
}

case 'login': {
    if ($method === 'POST') {
        post_csrf();
        try {
            $u = authenticate((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
            if (!$u) { flash('Invalid email or password, or the account is disabled.', 'err'); redirect('login'); }
            session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id'];
            redirect('dashboard');
        } catch (Throwable $ex) { flash($ex->getMessage(), 'err'); redirect('login'); }
    }
    page('Log in', '<h1>Log in</h1><form method="post" class="form card">' . csrf_field()
      . '<label>Email<input name="email" type="email" required autocomplete="email"></label>'
      . '<label>Password<input name="password" type="password" required autocomplete="current-password"></label>'
      . '<button class="btn" type="submit">Log in</button><p><a href="?r=forgot">Forgot password?</a> · <a href="?r=register">Create account</a></p></form>');
    break;
}

case 'logout': {
    if ($method === 'POST') { post_csrf(); $_SESSION = []; session_destroy(); }
    redirect('home');
}

case 'forgot': {
    $extra = '';
    if ($method === 'POST') {
        post_csrf();
        $token = create_password_reset((string)($_POST['email'] ?? ''));
        if (is_demo() && $token) {
            $extra = '<p class="flash warn">DEMO ONLY — email is NOT connected, so the reset link is shown here instead of being emailed: '
                   . '<a href="?r=reset&amp;token=' . e($token) . '">?r=reset&amp;token=' . e($token) . '</a> (valid 1 hour)</p>';
        } else {
            $extra = '<p class="flash ok">If that email has an account, a reset link would be emailed. Email is NOT connected in this build — the owner must configure mail for production.</p>';
        }
    }
    page('Forgot password', '<h1>Forgot password</h1>' . $extra . '<form method="post" class="form card">' . csrf_field()
      . '<label>Email<input name="email" type="email" required autocomplete="email"></label>'
      . '<button class="btn" type="submit">Request reset link</button></form>');
    break;
}

case 'reset': {
    $token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
    if ($method === 'POST') {
        post_csrf();
        try {
            if (reset_password_with_token($token, (string)($_POST['password'] ?? ''))) { flash('Password updated. Please log in.'); redirect('login'); }
            flash('That reset link is invalid or expired.', 'err'); redirect('forgot');
        } catch (Throwable $ex) { flash($ex->getMessage(), 'err'); redirect('reset&token=' . urlencode($token)); }
    }
    page('Reset password', '<h1>Reset password</h1><form method="post" class="form card">' . csrf_field()
      . '<input type="hidden" name="token" value="' . e($token) . '">'
      . '<label>New password (min 8 characters)<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>'
      . '<button class="btn" type="submit">Set new password</button></form>');
    break;
}

case 'dashboard': {
    $u = require_login(); $s = user_stats((int)$u['id']);
    $recent = all_rows('SELECT * FROM images WHERE user_id=? ORDER BY id DESC LIMIT 5', [(int)$u['id']]);
    $saved = $s['original_bytes'] > 0 ? savings_percent($s['original_bytes'], $s['bytes']) : 0;
    $h = '<h1>Dashboard</h1><div class="grid3">'
       . '<div class="card stat"><span>' . $s['images'] . '</span>Saved images</div>'
       . '<div class="card stat"><span>' . e(fmt_bytes($s['bytes'])) . '</span>Stored (was ' . e(fmt_bytes($s['original_bytes'])) . ')</div>'
       . '<div class="card stat"><span>' . $saved . '%</span>Overall saved</div></div>'
       . '<p><a class="btn" href="?r=tool">Open compressor</a> <a class="btn ghost" href="?r=history">History (' . $s['jobs'] . ' jobs)</a></p>'
       . '<h2>Recent images</h2>';
    if (!$recent) $h .= '<p class="muted">Nothing saved yet. Process an image and save the result.</p>';
    else {
        $h .= '<div class="table-scroll"><table><thead><tr><th>Name</th><th>Format</th><th>Size</th><th>Dimensions</th><th>Saved</th><th></th></tr></thead><tbody>';
        foreach ($recent as $d) $h .= '<tr><td>' . e($d['title']) . '</td><td>' . e(strtoupper((string)$d['format_out'])) . '</td><td>' . e(fmt_bytes((int)$d['size_bytes'])) . '</td><td>' . (int)$d['width'] . '×' . (int)$d['height'] . '</td><td>' . ((int)$d['original_size'] > 0 ? savings_percent((int)$d['original_size'], (int)$d['size_bytes']) . '%' : '—') . '</td><td><a href="?r=image&amp;id=' . (int)$d['id'] . '">Open</a></td></tr>';
        $h .= '</tbody></table></div>';
    }
    page('Dashboard', $h);
    break;
}

case 'profile': {
    $u = require_login();
    if ($method === 'POST') {
        post_csrf();
        try {
            if (($_POST['action'] ?? '') === 'password') {
                if (!password_verify((string)($_POST['current'] ?? ''), (string)$u['password_hash'])) throw new InvalidArgumentException('Current password is incorrect.');
                if (strlen((string)($_POST['password'] ?? '')) < 8) throw new InvalidArgumentException('New password must be at least 8 characters.');
                q('UPDATE users SET password_hash=?,updated_at=? WHERE id=?', [password_hash((string)$_POST['password'], PASSWORD_DEFAULT), now(), (int)$u['id']]);
                audit((int)$u['id'], 'user.password_change', '');
                flash('Password changed.');
            } else {
                $name = trim((string)($_POST['name'] ?? ''));
                if (mb_strlen($name) < 2) throw new InvalidArgumentException('Please enter your name.');
                q('UPDATE users SET name=?,updated_at=? WHERE id=?', [$name, now(), (int)$u['id']]);
                flash('Profile updated.');
            }
        } catch (Throwable $ex) { flash($ex->getMessage(), 'err'); }
        redirect('profile');
    }
    page('Profile', '<h1>Profile</h1><form method="post" class="form card">' . csrf_field()
      . '<label>Full name<input name="name" required maxlength="120" value="' . e($u['name']) . '"></label>'
      . '<label>Email<input value="' . e($u['email']) . '" disabled></label>'
      . '<p class="muted">Role: ' . ((int)$u['is_admin'] ? 'Admin' : 'User') . ' · Member since ' . e($u['created_at']) . ' UTC</p>'
      . '<button class="btn" type="submit">Save profile</button></form>'
      . '<form method="post" class="form card">' . csrf_field() . '<input type="hidden" name="action" value="password">'
      . '<h2>Change password</h2><label>Current password<input name="current" type="password" required autocomplete="current-password"></label>'
      . '<label>New password<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>'
      . '<button class="btn" type="submit">Change password</button></form>');
    break;
}

/* ----- core tool ----- */
case 'tool': {
    $u = current_user();
    $maxFiles = $u ? (int)cfg('account_max_files') : (int)cfg('guest_max_files');
    $h = '<h1>Image compressor &amp; converter</h1>'
       . '<p>Drag &amp; drop images (JPEG/PNG/WebP/GIF/BMP as your browser supports), pick quality, size and format, then process. '
       . 'Work happens <strong>in your browser</strong>; metadata is stripped by re-encoding. '
       . ($u ? 'Save results to your private history, or download-all as one ZIP.'
             : 'As a guest, downloads are one-by-one — <a href="?r=register">create an account</a> for history + ZIP download.')
       . ' Batch limit: ' . $maxFiles . ' image(s), 20 MB each.</p>'
       . '<div id="image-tool" data-logged-in="' . ($u ? '1' : '0') . '" data-max-files="' . $maxFiles . '" data-csrf="' . e(csrf_token()) . '">'
       . '<label class="drop-zone" id="drop-zone">Drag &amp; drop images here, or click to choose'
       . '<input type="file" id="file-input" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" multiple hidden></label>'
       . '<div class="card"><div class="row">'
       . '<label>Output format<select id="format"><option value="jpeg">JPEG</option><option value="png">PNG</option><option value="webp">WebP</option></select></label>'
       . '<label>Quality (JPEG/WebP)<input type="range" id="quality" min="10" max="100" value="82"> <span id="quality-val">82</span></label>'
       . '<label>Max width (px, 0 = keep)<input type="number" id="max-width" min="0" max="12000" value="0"></label>'
       . '<label>Max height (px, 0 = keep)<input type="number" id="max-height" min="0" max="12000" value="0"></label>'
       . '</div><p class="muted" id="webp-note">Checking WebP encode support…</p>'
       . '<p id="batch-actions" style="display:none"><button class="btn" type="button" id="process-all">Process all</button> '
       . '<button class="btn ghost" type="button" id="download-all">Download all' . ($u ? ' (ZIP)' : '') . '</button> '
       . '<button class="btn ghost" type="button" id="clear-all">Clear</button></p></div>'
       . '<p id="tool-status" style="display:none" aria-live="polite"></p>'
       . '<div id="queue"></div></div>'
       . '<noscript><p class="flash err">The browser engine needs JavaScript. ' . (gd_available() ? 'You can use the server engine below instead.' : 'The server engine (GD) is also unavailable on this host, so this tool cannot run without JavaScript here.') . '</p></noscript>';
    if (gd_available()) {
        $h .= '<section class="card"><h2>Server engine (GD) — available on this host</h2>'
            . '<p>Optional: process one image on the server instead. ' . ($u ? 'The result is saved to your history.' : 'As a guest the result downloads immediately.') . '</p>'
            . '<form method="post" action="?r=server_process" enctype="multipart/form-data" class="form">' . csrf_field()
            . '<label>Image<input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" required></label>'
            . '<div class="row"><label>Format<select name="format"><option value="jpeg">JPEG</option><option value="png">PNG</option><option value="webp">WebP</option></select></label>'
            . '<label>Quality<input type="number" name="quality" min="10" max="100" value="82"></label>'
            . '<label>Max width<input type="number" name="max_width" min="0" max="12000" value="0"></label>'
            . '<label>Max height<input type="number" name="max_height" min="0" max="12000" value="0"></label></div>'
            . '<button class="btn" type="submit">Process on server</button></form></section>';
    } else {
        $h .= '<section class="card"><h2>Server engine (GD)</h2><p class="flash warn">NOT available on this host — the GD extension is not installed, so server-side processing is disabled. '
            . 'The browser engine above is fully functional. On typical shared hosting with GD enabled, a server-side form appears here automatically.</p></section>';
    }
    page('Compressor', $h);
    break;
}

case 'save_image': {
    $u = current_user();
    if (!$u) json_out(['ok' => false, 'error' => 'Log in to save images to history.'], 401);
    if ($method !== 'POST') json_out(['ok' => false, 'error' => 'POST required.'], 405);
    if (!csrf_ok()) json_out(['ok' => false, 'error' => 'Invalid form token. Reload the tool page.'], 419);
    try {
        if (!guest_rate_ok('save_image')) json_out(['ok' => false, 'error' => 'Hourly save limit reached. Try later.'], 429);
        $f = $_FILES['image'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new InvalidArgumentException('No image received.');
        $bytes = file_get_contents($f['tmp_name']);
        if ($bytes === false) throw new InvalidArgumentException('Could not read the uploaded image.');
        $img = save_image((int)$u['id'], $bytes, [
            'title' => output_filename((string)($_POST['original_name'] ?? 'image'), (string)($_POST['format_out'] ?? 'jpeg')),
            'original_name' => (string)($_POST['original_name'] ?? ''),
            'original_size' => (int)($_POST['original_size'] ?? 0),
            'original_width' => (int)($_POST['original_width'] ?? 0),
            'original_height' => (int)($_POST['original_height'] ?? 0),
            'format_out' => (string)($_POST['format_out'] ?? ''),
            'quality' => isset($_POST['quality']) ? (int)$_POST['quality'] : null,
        ]);
        record_usage('save_image');
        json_out(['ok' => true, 'id' => (int)$img['id'], 'size' => (int)$img['size_bytes'],
                  'width' => (int)$img['width'], 'height' => (int)$img['height']]);
    } catch (Throwable $ex) {
        json_out(['ok' => false, 'error' => $ex->getMessage()], 422);
    }
    break;
}

case 'server_process': {
    if ($method !== 'POST') { redirect('tool'); }
    post_csrf();
    $u = current_user();
    try {
        if (!gd_available()) throw new RuntimeException('Server engine (GD) is NOT available on this host. Use the browser engine.');
        if (!$u && !guest_rate_ok('server_process')) throw new RuntimeException('Guest hourly limit reached. Create a free account or try later.');
        $f = $_FILES['image'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new InvalidArgumentException('Please choose an image.');
        $bytes = file_get_contents($f['tmp_name']);
        if ($bytes === false) throw new InvalidArgumentException('Could not read the uploaded image.');
        [, , $ow, $oh] = validate_image_bytes($bytes);
        $format = in_array($_POST['format'] ?? 'jpeg', ['jpeg', 'png', 'webp'], true) ? (string)$_POST['format'] : 'jpeg';
        [$out, $mime, $tw, $th] = gd_process_image($bytes, $format, (int)($_POST['quality'] ?? 82), (int)($_POST['max_width'] ?? 0), (int)($_POST['max_height'] ?? 0));
        $name = output_filename((string)$f['name'], $format);
        if ($u) {
            $img = save_image((int)$u['id'], $out, ['title' => $name, 'original_name' => (string)$f['name'],
                'original_size' => strlen($bytes), 'original_width' => $ow, 'original_height' => $oh,
                'format_out' => $format, 'quality' => (int)($_POST['quality'] ?? 82)]);
            flash('Processed on server: ' . fmt_bytes(strlen($bytes)) . ' → ' . fmt_bytes(strlen($out)) . ' (' . savings_percent(strlen($bytes), strlen($out)) . '% saved), ' . $tw . '×' . $th . '.');
            redirect('image&id=' . (int)$img['id']);
        }
        record_usage('server_process');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . strlen($out));
        echo $out; exit;
    } catch (Throwable $ex) { flash($ex->getMessage(), 'err'); redirect('tool'); }
    break;
}

case 'history': {
    $u = require_login();
    $imgs = all_rows('SELECT * FROM images WHERE user_id=? ORDER BY id DESC LIMIT 100', [(int)$u['id']]);
    $jobs = all_rows('SELECT * FROM jobs WHERE user_id=? ORDER BY id DESC LIMIT 20', [(int)$u['id']]);
    $h = '<h1>My images &amp; history</h1><p><a class="btn" href="?r=tool">Open compressor</a></p>';
    if (!$imgs) $h .= '<p class="muted">No saved images yet.</p>';
    else {
        $ids = implode(',', array_map(fn($d) => (int)$d['id'], $imgs));
        $h .= '<p><a class="btn ghost" href="?r=zip&amp;ids=' . e($ids) . '">Download all listed as ZIP</a></p>'
            . '<div class="table-scroll"><table><thead><tr><th>Name</th><th>Format</th><th>Size</th><th>Dimensions</th><th>Saved</th><th>Status</th><th>Expires (UTC)</th><th></th></tr></thead><tbody>';
        foreach ($imgs as $d) $h .= '<tr><td>' . e($d['title']) . '</td><td>' . e(strtoupper((string)$d['format_out'])) . '</td><td>' . e(fmt_bytes((int)$d['size_bytes'])) . '</td><td>' . (int)$d['width'] . '×' . (int)$d['height'] . '</td><td>' . ((int)$d['original_size'] > 0 ? savings_percent((int)$d['original_size'], (int)$d['size_bytes']) . '%' : '—') . '</td><td>' . (image_expired($d) ? '<span class="badge warn">expired</span>' : '<span class="badge ok">ready</span>') . '</td><td>' . e($d['expires_at'] ?? 'never') . '</td><td><a href="?r=image&amp;id=' . (int)$d['id'] . '">Open</a></td></tr>';
        $h .= '</tbody></table></div>';
    }
    $h .= '<h2>Recent jobs</h2>';
    if (!$jobs) $h .= '<p class="muted">No jobs yet.</p>';
    else {
        $h .= '<div class="table-scroll"><table><thead><tr><th>Job</th><th>Status</th><th>Detail</th><th>When (UTC)</th></tr></thead><tbody>';
        foreach ($jobs as $j) $h .= '<tr><td>' . e($j['kind']) . '</td><td>' . e($j['status']) . '</td><td>' . e($j['detail']) . '</td><td>' . e($j['created_at']) . '</td></tr>';
        $h .= '</tbody></table></div>';
    }
    page('My images', $h);
    break;
}

case 'image': {
    $u = require_login();
    $img = get_owned_image((int)($_GET['id'] ?? 0), (int)$u['id']);
    if (!$img) { http_response_code(404); page('Not found', '<h1>Not found</h1><p>That image does not exist or is not yours.</p>'); break; }
    $expired = image_expired($img);
    $h = '<h1>' . e($img['title']) . '</h1>';
    if ($expired) $h .= '<p class="flash err">This image has expired and will be removed by cleanup. Downloads are disabled.</p>';
    else $h .= '<p><img src="?r=download&amp;id=' . (int)$img['id'] . '&amp;inline=1" alt="' . e($img['title']) . '" style="max-width:100%;border:1px solid var(--line);border-radius:12px"></p>';
    $h .= '<div class="table-scroll"><table><tbody>'
        . '<tr><th>Original name</th><td>' . e($img['original_name'] ?: '—') . '</td></tr>'
        . '<tr><th>Format</th><td>' . e(strtoupper((string)$img['format_out'])) . ' (' . e($img['mime']) . ')' . ($img['quality'] !== null ? ', quality ' . (int)$img['quality'] : '') . '</td></tr>'
        . '<tr><th>Size</th><td>' . e(fmt_bytes((int)$img['size_bytes'])) . ((int)$img['original_size'] > 0 ? ' (original ' . e(fmt_bytes((int)$img['original_size'])) . ', ' . savings_percent((int)$img['original_size'], (int)$img['size_bytes']) . '% saved)' : '') . '</td></tr>'
        . '<tr><th>Dimensions</th><td>' . (int)$img['width'] . '×' . (int)$img['height'] . ((int)$img['original_width'] > 0 ? ' (original ' . (int)$img['original_width'] . '×' . (int)$img['original_height'] . ')' : '') . '</td></tr>'
        . '<tr><th>SHA-256</th><td><code>' . e($img['sha256']) . '</code></td></tr>'
        . '<tr><th>Created (UTC)</th><td>' . e($img['created_at']) . '</td></tr>'
        . '<tr><th>Expires (UTC)</th><td>' . e($img['expires_at'] ?? 'never') . '</td></tr></tbody></table></div>'
        . '<p>' . ($expired ? '' : '<a class="btn" href="?r=download&amp;id=' . (int)$img['id'] . '">Download image</a> ')
        . '<a class="btn ghost" href="?r=history">Back to history</a></p>'
        . '<form method="post" action="?r=delete" class="form card" data-confirm="Delete this image permanently?">' . csrf_field()
        . '<input type="hidden" name="id" value="' . (int)$img['id'] . '"><button class="btn danger" type="submit">Delete permanently</button></form>';
    page('Image details', $h);
    break;
}

case 'download': {
    $u = require_login();
    $img = get_owned_image((int)($_GET['id'] ?? 0), (int)$u['id']);
    if (!$img) { http_response_code(404); exit('Not found.'); }
    if (image_expired($img)) { http_response_code(410); exit('This image has expired.'); }
    $path = storage_dir() . '/' . basename((string)$img['stored_name']);
    if (!is_file($path)) { http_response_code(404); exit('File missing from storage.'); }
    $inline = ($_GET['inline'] ?? '') === '1';
    $ext = pathinfo((string)$img['stored_name'], PATHINFO_EXTENSION);
    header('Content-Type: ' . $img['mime']);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . safe_download_name(pathinfo((string)$img['title'], PATHINFO_FILENAME), $ext) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path); exit;
}

case 'zip': {
    $u = require_login();
    if (!class_exists('ZipArchive')) { http_response_code(501); exit('ZIP extension is not available on this host; download images individually.'); }
    $ids = array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? ''))));
    $imgs = [];
    foreach (array_slice($ids, 0, 100) as $id) {
        $img = get_owned_image($id, (int)$u['id']);
        if ($img && !image_expired($img)) $imgs[] = $img;
    }
    if (!$imgs) { http_response_code(404); exit('No downloadable images found for those IDs.'); }
    $tmp = tempnam(sys_get_temp_dir(), 'imgs_zip_');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { http_response_code(500); exit('Could not create ZIP.'); }
    $used = [];
    foreach ($imgs as $img) {
        $path = storage_dir() . '/' . basename((string)$img['stored_name']);
        if (!is_file($path)) continue;
        $name = safe_download_name(pathinfo((string)$img['title'], PATHINFO_FILENAME), pathinfo((string)$img['stored_name'], PATHINFO_EXTENSION));
        if (isset($used[$name])) $name = pathinfo($name, PATHINFO_FILENAME) . '-' . (int)$img['id'] . '.' . pathinfo($name, PATHINFO_EXTENSION);
        $used[$name] = true;
        $zip->addFile($path, $name);
    }
    $zip->close();
    audit((int)$u['id'], 'image.zip_download', count($imgs) . ' image(s)');
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="images.zip"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp); exit;
}

case 'delete': {
    $u = require_login(); post_csrf();
    $img = get_owned_image((int)($_POST['id'] ?? 0), (int)$u['id']);
    if (!$img) { http_response_code(404); exit('Not found.'); }
    delete_image($img);
    flash('Image deleted.');
    redirect('history');
}

case 'admin': {
    $u = require_admin();
    if ($method === 'POST') {
        post_csrf();
        $target = one('SELECT * FROM users WHERE id=?', [(int)($_POST['user_id'] ?? 0)]);
        if ($target && (int)$target['id'] !== (int)$u['id']) {
            $new = (int)$target['is_active'] ? 0 : 1;
            q('UPDATE users SET is_active=?,updated_at=? WHERE id=?', [$new, now(), (int)$target['id']]);
            audit((int)$u['id'], 'admin.user_' . ($new ? 'enable' : 'disable'), (string)$target['email']);
            flash('User ' . ($new ? 'enabled' : 'disabled') . '.');
        } else flash('Cannot change your own account here.', 'err');
        redirect('admin');
    }
    $stats = one('SELECT (SELECT COUNT(*) FROM users) users, (SELECT COUNT(*) FROM images) imgs, (SELECT COALESCE(SUM(size_bytes),0) FROM images) bytes, (SELECT COUNT(*) FROM jobs) jobs');
    $users = all_rows('SELECT u.*, (SELECT COUNT(*) FROM images i WHERE i.user_id=u.id) img_count FROM users u ORDER BY u.id LIMIT 200');
    $logs = all_rows('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 50');
    $h = '<h1>Admin</h1><div class="grid3">'
       . '<div class="card stat"><span>' . (int)$stats['users'] . '</span>Users</div>'
       . '<div class="card stat"><span>' . (int)$stats['imgs'] . '</span>Images (' . e(fmt_bytes((int)$stats['bytes'])) . ')</div>'
       . '<div class="card stat"><span>' . (int)$stats['jobs'] . '</span>Jobs</div></div>'
       . '<p class="muted">Mode: ' . (is_demo() ? 'DEMO (SQLite)' : 'Production (MySQL)') . ' · GD server engine: ' . (gd_available() ? 'available' : 'NOT available on this host') . ' · Email: NOT connected · Payments: NOT connected.</p>'
       . '<h2>Users</h2><div class="table-scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Images</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($users as $x) {
        $h .= '<tr><td>' . e($x['name']) . '</td><td>' . e($x['email']) . '</td><td>' . ((int)$x['is_admin'] ? 'Admin' : 'User') . '</td><td>' . (int)$x['img_count'] . '</td><td>' . ((int)$x['is_active'] ? 'active' : 'disabled') . '</td><td>';
        if ((int)$x['id'] !== (int)$u['id']) $h .= '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="user_id" value="' . (int)$x['id'] . '"><button class="btn small ghost" type="submit">' . ((int)$x['is_active'] ? 'Disable' : 'Enable') . '</button></form>';
        $h .= '</td></tr>';
    }
    $h .= '</tbody></table></div><h2>Audit log (latest 50)</h2><div class="table-scroll"><table><thead><tr><th>When (UTC)</th><th>Actor</th><th>Action</th><th>Detail</th></tr></thead><tbody>';
    foreach ($logs as $l) $h .= '<tr><td>' . e($l['created_at']) . '</td><td>' . e($l['actor_id'] ?? '—') . '</td><td>' . e($l['action']) . '</td><td>' . e($l['detail']) . '</td></tr>';
    page('Admin', $h . '</tbody></table></div>');
    break;
}

default:
    http_response_code(404);
    page('Not found', '<h1>404 — page not found</h1><p><a href="?r=home">Go home</a></p>');
}
} catch (Throwable $ex) {
    error_log('[' . cfg('app_name') . '] ' . $ex->getMessage());
    http_response_code(500);
    page('Error', '<h1>Something went wrong</h1><p>Please try again. The error was logged without exposing details.</p>');
}
