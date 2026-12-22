<?php
declare(strict_types=1);
/* 032 Image Compressor & Converter — core bootstrap.
   Production = MySQL via config/config.php (see config/config.example.php).
   No config file => labelled SQLite DEMO fallback (storage/demo.sqlite).
   Browser-Canvas image engine + optional GD server engine. No framework,
   no Composer, no CDN, no external runtime dependency. */
define('APP_ROOT', dirname(__DIR__));

function app_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $defaults = [
        'app_name' => 'PixelPress Images', // generic placeholder brand — owner should rename
        'driver' => 'sqlite', 'sqlite_path' => APP_ROOT . '/storage/demo.sqlite',
        'db_host' => '127.0.0.1', 'db_port' => 3306, 'db_name' => '', 'db_user' => '', 'db_pass' => '',
        'demo_mode' => true, 'base_url' => '', 'mail_from' => '', // email NOT connected
        'storage_private' => APP_ROOT . '/storage/private',
        'max_upload_mb' => 10, 'guest_max_files' => 10, 'account_max_files' => 30,
        'guest_hourly_limit' => 60, 'expiry_days' => 30, 'max_dimension' => 12000, 'max_pixels' => 60000000, 'currency' => 'INR',
    ];
    $file = APP_ROOT . '/config/config.php';
    if (is_file($file)) {
        $loaded = require $file;
        if (is_array($loaded)) $defaults = array_merge($defaults, $loaded);
        if (($defaults['driver'] ?? '') === 'mysql') $defaults['demo_mode'] = (bool)($loaded['demo_mode'] ?? false);
    }
    if (getenv('APP_SQLITE_PATH')) { $defaults['driver'] = 'sqlite'; $defaults['sqlite_path'] = getenv('APP_SQLITE_PATH'); $defaults['demo_mode'] = true; }
    if (getenv('APP_STORAGE_PATH')) $defaults['storage_private'] = getenv('APP_STORAGE_PATH');
    if (getenv('APP_DEMO_MODE') !== false) $defaults['demo_mode'] = getenv('APP_DEMO_MODE') === '1';
    return $cfg = $defaults;
}
function cfg(string $k, $d = null) { $c = app_config(); return $c[$k] ?? $d; }
function is_demo(): bool { return (bool)cfg('demo_mode', true); }
function storage_dir(): string {
    $d = (string)cfg('storage_private');
    if (!is_dir($d)) mkdir($d, 0775, true);
    return rtrim($d, '/');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = app_config();
    if (($c['driver'] ?? 'sqlite') === 'mysql') {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], (int)$c['db_port'], $c['db_name']), $c['db_user'], $c['db_pass']);
    } else {
        $dir = dirname((string)$c['sqlite_path']);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $pdo = new PDO('sqlite:' . $c['sqlite_path']);
        $pdo->exec('PRAGMA foreign_keys=ON');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    create_tables($pdo);
    return $pdo;
}
function driver(PDO $pdo): string { return (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME); }

function create_tables(PDO $pdo): void {
    $my = driver($pdo) === 'mysql';
    $id = $my ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $t = [
        "users(id $id, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, is_admin INT NOT NULL DEFAULT 0, is_active INT NOT NULL DEFAULT 1, created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL)",
        "password_resets(id $id, user_id INT NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at VARCHAR(19) NOT NULL, used_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL)",
        "login_attempts(id $id, email VARCHAR(190) NOT NULL, ip VARCHAR(64) NOT NULL DEFAULT '', success INT NOT NULL DEFAULT 0, created_at VARCHAR(19) NOT NULL)",
        "audit_logs(id $id, actor_id INT NULL, action VARCHAR(80) NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)",
        "images(id $id, user_id INT NOT NULL, title VARCHAR(200) NOT NULL, original_name VARCHAR(255) NOT NULL DEFAULT '', stored_name VARCHAR(80) NOT NULL, mime VARCHAR(80) NOT NULL, size_bytes INT NOT NULL DEFAULT 0, width INT NOT NULL DEFAULT 0, height INT NOT NULL DEFAULT 0, original_size INT NOT NULL DEFAULT 0, original_width INT NOT NULL DEFAULT 0, original_height INT NOT NULL DEFAULT 0, format_out VARCHAR(10) NOT NULL DEFAULT '', quality INT NULL, sha256 VARCHAR(64) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'ready', expires_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL)",
        "jobs(id $id, user_id INT NULL, kind VARCHAR(40) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'completed', detail VARCHAR(255) NOT NULL DEFAULT '', image_id INT NULL, created_at VARCHAR(19) NOT NULL)",
        "usage_events(id $id, ip_hash VARCHAR(64) NOT NULL, kind VARCHAR(40) NOT NULL, created_at VARCHAR(19) NOT NULL)",
    ];
    foreach ($t as $sql) $pdo->exec("CREATE TABLE IF NOT EXISTS $sql$eng");
    $idx = [['idx_images_user','images','user_id,created_at'],['idx_jobs_user','jobs','user_id,created_at'],
            ['idx_usage_ip','usage_events','ip_hash,created_at'],['idx_audit_created','audit_logs','created_at'],
            ['idx_login_email','login_attempts','email,created_at']];
    foreach ($idx as [$n, $tb, $cols]) {
        if ($my) { $q = $pdo->prepare('SELECT COUNT(*) c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME=?'); $q->execute([$n]); if (!(int)$q->fetch()['c']) $pdo->exec("CREATE INDEX $n ON $tb($cols)"); }
        else $pdo->exec("CREATE INDEX IF NOT EXISTS $n ON $tb($cols)");
    }
}

/* ---------- helpers ---------- */
function now(): string { return gmdate('Y-m-d H:i:s'); }
function now_plus_days(int $d): string { return gmdate('Y-m-d H:i:s', time() + $d * 86400); }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function q(string $sql, array $args = []): PDOStatement { $st = db()->prepare($sql); $st->execute($args); return $st; }
function one(string $sql, array $args = []): ?array { $r = q($sql, $args)->fetch(); return $r ?: null; }
function all_rows(string $sql, array $args = []): array { return q($sql, $args)->fetchAll(); }
function audit(?int $actor, string $action, string $detail = ''): void {
    try { q('INSERT INTO audit_logs(actor_id,action,detail,created_at) VALUES(?,?,?,?)', [$actor, $action, mb_substr($detail, 0, 255), now()]); } catch (Throwable) {}
}
function fmt_bytes(int $n): string {
    if ($n < 1024) return $n . ' B';
    if ($n < 1048576) return round($n / 1024, 1) . ' KB';
    return round($n / 1048576, 2) . ' MB';
}
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? 'cli'); }
function ip_hash(): string { return hash('sha256', client_ip()); }

/* ---------- session / csrf / flash ---------- */
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (PHP_SAPI === 'cli') { $_SESSION ??= []; return; }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_name('pixelpress_sess');
    session_start();
}
function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_ok(): bool {
    start_session();
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
}
function flash(string $msg, string $type = 'ok'): void { start_session(); $_SESSION['flash'][] = [$type, $msg]; }
function take_flashes(): array { start_session(); $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
function redirect(string $route): void { header('Location: ?r=' . $route); exit; }

/* ---------- users / auth ---------- */
function create_user(string $name, string $email, string $password): array {
    $name = trim($name); $email = strtolower(trim($email));
    if (mb_strlen($name) < 2) throw new InvalidArgumentException('Please enter your name.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Please enter a valid email address.');
    if (strlen($password) < 8) throw new InvalidArgumentException('Password must be at least 8 characters.');
    if (one('SELECT id FROM users WHERE email=?', [$email])) throw new InvalidArgumentException('An account with this email already exists.');
    $isAdmin = ((int)one('SELECT COUNT(*) c FROM users')['c'] === 0) ? 1 : 0; // first user = admin
    q('INSERT INTO users(name,email,password_hash,is_admin,is_active,created_at,updated_at) VALUES(?,?,?,?,1,?,?)',
      [$name, $email, password_hash($password, PASSWORD_DEFAULT), $isAdmin, now(), now()]);
    $u = one('SELECT * FROM users WHERE id=?', [(int)db()->lastInsertId()]);
    audit((int)$u['id'], 'user.register', $email . ($isAdmin ? ' (first user, admin)' : ''));
    return $u;
}
function login_rate_limited(string $email): bool {
    $since = gmdate('Y-m-d H:i:s', time() - 900);
    $c = (int)one('SELECT COUNT(*) c FROM login_attempts WHERE email=? AND success=0 AND created_at>=?', [strtolower(trim($email)), $since])['c'];
    return $c >= 8;
}
function authenticate(string $email, string $password): ?array {
    $email = strtolower(trim($email));
    if (login_rate_limited($email)) throw new RuntimeException('Too many failed login attempts. Please wait 15 minutes and try again.');
    $u = one('SELECT * FROM users WHERE email=?', [$email]);
    $ok = $u && (int)$u['is_active'] === 1 && password_verify($password, (string)$u['password_hash']);
    q('INSERT INTO login_attempts(email,ip,success,created_at) VALUES(?,?,?,?)', [$email, client_ip(), $ok ? 1 : 0, now()]);
    if (!$ok) return null;
    audit((int)$u['id'], 'user.login', $email);
    return $u;
}
function current_user(): ?array {
    start_session();
    if (empty($_SESSION['uid'])) return null;
    $u = one('SELECT * FROM users WHERE id=? AND is_active=1', [(int)$_SESSION['uid']]);
    return $u ?: null;
}
function require_login(): array { $u = current_user(); if (!$u) { flash('Please log in first.', 'err'); redirect('login'); } return $u; }
function require_admin(): array { $u = require_login(); if (!(int)$u['is_admin']) { http_response_code(403); exit('Forbidden — admin only.'); } return $u; }
function create_password_reset(string $email): ?string {
    $u = one('SELECT * FROM users WHERE email=?', [strtolower(trim($email))]);
    if (!$u) return null;
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO password_resets(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)',
      [(int)$u['id'], hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 3600), now()]);
    audit((int)$u['id'], 'user.reset_requested', '');
    return $token;
}
function reset_password_with_token(string $token, string $newPassword): bool {
    if (strlen($newPassword) < 8) throw new InvalidArgumentException('Password must be at least 8 characters.');
    $r = one('SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL', [hash('sha256', $token)]);
    if (!$r || strtotime((string)$r['expires_at'] . ' UTC') < time()) return false;
    q('UPDATE users SET password_hash=?,updated_at=? WHERE id=?', [password_hash($newPassword, PASSWORD_DEFAULT), now(), (int)$r['user_id']]);
    q('UPDATE password_resets SET used_at=? WHERE id=?', [now(), (int)$r['id']]);
    audit((int)$r['user_id'], 'user.password_reset', '');
    return true;
}

/* ---------- guest rate limit ---------- */
function guest_usage_count(string $kind): int {
    $since = gmdate('Y-m-d H:i:s', time() - 3600);
    return (int)one('SELECT COUNT(*) c FROM usage_events WHERE ip_hash=? AND kind=? AND created_at>=?', [ip_hash(), $kind, $since])['c'];
}
function guest_rate_ok(string $kind): bool { return guest_usage_count($kind) < (int)cfg('guest_hourly_limit', 20); }
function record_usage(string $kind): void { q('INSERT INTO usage_events(ip_hash,kind,created_at) VALUES(?,?,?)', [ip_hash(), $kind, now()]); }

/* ---------- image domain ---------- */
/* Allowed saved/output image types: mime => [extension, IMAGETYPE_*]. */
function allowed_image_types(): array {
    return [
        'image/jpeg' => ['jpg', IMAGETYPE_JPEG],
        'image/png'  => ['png', IMAGETYPE_PNG],
        'image/webp' => ['webp', defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : 18],
        'image/gif'  => ['gif', IMAGETYPE_GIF],
    ];
}
/* Validate image bytes by content (fileinfo + getimagesize), size and
   dimension/pixel caps. Returns [mime, ext, width, height] or throws. */
function validate_image_bytes(string $bytes, ?int $maxBytes = null): array {
    $maxBytes ??= (int)cfg('max_upload_mb', 10) * 1048576;
    if (strlen($bytes) === 0) throw new InvalidArgumentException('The uploaded file is empty.');
    if (strlen($bytes) > $maxBytes) throw new InvalidArgumentException('File is too large. Maximum is ' . fmt_bytes($maxBytes) . '.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    $allowed = allowed_image_types();
    if (!isset($allowed[$mime])) throw new InvalidArgumentException('Unsupported image type (' . $mime . '). Allowed: JPEG, PNG, WebP, GIF.');
    $info = @getimagesizefromstring($bytes);
    if (!$info || (int)$info[2] !== $allowed[$mime][1]) throw new InvalidArgumentException('That file is not a valid ' . strtoupper($allowed[$mime][0]) . ' image.');
    [$w, $h] = [(int)$info[0], (int)$info[1]];
    $maxDim = (int)cfg('max_dimension', 12000);
    $maxPix = (int)cfg('max_pixels', 60000000);
    if ($w < 1 || $h < 1 || $w > $maxDim || $h > $maxDim) throw new InvalidArgumentException("Image dimensions {$w}x{$h} exceed the {$maxDim}px per-side limit.");
    if ($w * $h > $maxPix) throw new InvalidArgumentException('Image has too many pixels (limit ' . number_format($maxPix) . ').');
    return [$mime, $allowed[$mime][0], $w, $h];
}
/* Mirror of image-core.js computeTargetSize (keep in sync). */
function compute_target_size(int $w, int $h, int $maxW, int $maxH): array {
    if ($w < 1 || $h < 1) return [0, 0];
    $scale = 1.0;
    if ($maxW > 0) $scale = min($scale, $maxW / $w);
    if ($maxH > 0) $scale = min($scale, $maxH / $h);
    if ($scale >= 1.0) return [$w, $h];
    return [max(1, (int)round($w * $scale)), max(1, (int)round($h * $scale))];
}
/* Mirror of image-core.js savingsPercent. Positive = smaller output. */
function savings_percent(int $original, int $output): float {
    if ($original <= 0) return 0.0;
    return round((1 - $output / $original) * 100, 1);
}
function output_filename(string $originalName, string $format): string {
    $base = pathinfo(str_replace('\\', '/', $originalName), PATHINFO_FILENAME); // last segment only
    $base = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($base));
    $base = trim((string)$base, '-.');
    $ext = $format === 'jpeg' ? 'jpg' : $format;
    return ($base !== '' ? mb_substr($base, 0, 80) : 'image') . '.' . $ext;
}
function gd_available(): bool { return extension_loaded('gd') && function_exists('imagecreatefromstring'); }

/* Server-side processing via GD, only when the extension exists.
   Returns [bytes, mime, width, height] or throws. Never faked: callers must
   check gd_available() and label the engine unavailable otherwise. */
function gd_process_image(string $bytes, string $format, int $quality, int $maxW, int $maxH): array {
    if (!gd_available()) throw new RuntimeException('Server image engine (GD) is not available on this host.');
    validate_image_bytes($bytes);
    $src = @imagecreatefromstring($bytes);
    if ($src === false) throw new InvalidArgumentException('GD could not decode that image.');
    $w = imagesx($src); $h = imagesy($src);
    [$tw, $th] = compute_target_size($w, $h, $maxW, $maxH);
    $dst = $src;
    if ($tw !== $w || $th !== $h) {
        $dst = imagecreatetruecolor($tw, $th);
        imagealphablending($dst, false); imagesavealpha($dst, true);
        if ($format === 'jpeg') { // JPEG has no transparency: white background
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $tw, $th, $white);
            imagealphablending($dst, true);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
    } elseif ($format === 'jpeg') {
        $dst = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $w, $h, $white);
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
    }
    $quality = max(1, min(100, $quality));
    ob_start();
    $ok = match ($format) {
        'jpeg' => imagejpeg($dst, null, $quality),
        'png' => imagepng($dst, null, (int)round((100 - $quality) / 100 * 9)),
        'webp' => function_exists('imagewebp') ? imagewebp($dst, null, $quality) : false,
        default => false,
    };
    $out = ob_get_clean();
    if ($dst !== $src) imagedestroy($dst);
    imagedestroy($src);
    if (!$ok || $out === '' || $out === false) throw new RuntimeException('GD could not encode ' . strtoupper($format) . ' on this host (format may be unsupported).');
    return [$out, 'image/' . $format, $tw, $th];
}

/* ---------- saved images ---------- */
function save_image(int $userId, string $bytes, array $meta): array {
    [$mime, $ext, $w, $h] = validate_image_bytes($bytes);
    $stored = bin2hex(random_bytes(20)) . '.' . $ext;
    if (file_put_contents(storage_dir() . '/' . $stored, $bytes) === false) throw new RuntimeException('Could not store the file. Check storage permissions.');
    $title = trim((string)($meta['title'] ?? '')) ?: 'Image';
    $expiry = (int)cfg('expiry_days', 30);
    q('INSERT INTO images(user_id,title,original_name,stored_name,mime,size_bytes,width,height,original_size,original_width,original_height,format_out,quality,sha256,status,expires_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$userId, mb_substr($title, 0, 200), mb_substr((string)($meta['original_name'] ?? ''), 0, 255), $stored, $mime,
       strlen($bytes), $w, $h, max(0, (int)($meta['original_size'] ?? 0)), max(0, (int)($meta['original_width'] ?? 0)),
       max(0, (int)($meta['original_height'] ?? 0)), mb_substr((string)($meta['format_out'] ?? $ext), 0, 10),
       isset($meta['quality']) ? max(1, min(100, (int)$meta['quality'])) : null, hash('sha256', $bytes), 'ready',
       $expiry > 0 ? now_plus_days($expiry) : null, now(), now()]);
    $img = one('SELECT * FROM images WHERE id=?', [(int)db()->lastInsertId()]);
    q('INSERT INTO jobs(user_id,kind,status,detail,image_id,created_at) VALUES(?,?,?,?,?,?)',
      [$userId, 'save_image', 'completed', mb_substr($title, 0, 255), (int)$img['id'], now()]);
    audit($userId, 'image.create', '#' . $img['id'] . ' ' . $mime);
    return $img;
}
function get_owned_image(int $id, int $userId): ?array {
    return one('SELECT * FROM images WHERE id=? AND user_id=?', [$id, $userId]);
}
function image_expired(array $img): bool {
    return !empty($img['expires_at']) && strtotime((string)$img['expires_at'] . ' UTC') < time();
}
function delete_image(array $img): void {
    $path = storage_dir() . '/' . basename((string)$img['stored_name']);
    if (is_file($path)) @unlink($path);
    q('DELETE FROM images WHERE id=?', [(int)$img['id']]);
    audit((int)$img['user_id'], 'image.delete', '#' . $img['id']);
}
function cleanup_expired(): int {
    $rows = all_rows('SELECT * FROM images WHERE expires_at IS NOT NULL AND expires_at<?', [now()]);
    foreach ($rows as $r) delete_image($r);
    q('DELETE FROM password_resets WHERE expires_at<?', [now()]);
    q('DELETE FROM login_attempts WHERE created_at<?', [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]);
    q('DELETE FROM usage_events WHERE created_at<?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
    return count($rows);
}
function user_stats(int $userId): array {
    $d = one('SELECT COUNT(*) c, COALESCE(SUM(size_bytes),0) bytes, COALESCE(SUM(original_size),0) orig FROM images WHERE user_id=?', [$userId]);
    $j = one('SELECT COUNT(*) c FROM jobs WHERE user_id=?', [$userId]);
    return ['images' => (int)$d['c'], 'bytes' => (int)$d['bytes'], 'original_bytes' => (int)$d['orig'], 'jobs' => (int)$j['c']];
}
function safe_download_name(string $title, string $ext): string {
    $n = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($title));
    $n = trim((string)$n, '-.');
    return ($n !== '' ? mb_substr($n, 0, 80) : 'image') . '.' . $ext;
}

/* ---------- layout ---------- */
function layout_start(string $title): void {
    $u = current_user();
    $name = e(cfg('app_name'));
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . e($title) . ' · ' . $name . '</title><meta name="description" content="Compress, resize and convert images in your browser; save results to a private history.">';
    echo '<link rel="stylesheet" href="assets/style.css"></head><body>';
    if (is_demo()) echo '<div class="demo-banner">DEMO MODE — SQLite fallback, sample data only. Configure MySQL via <a href="install.php">install.php</a> for production. Email is NOT connected.</div>';
    echo '<header class="site-header"><a class="brand" href="?r=home">' . $name . '</a><nav>';
    echo '<a href="?r=tool">Compressor</a><a href="?r=features">Features</a><a href="?r=pricing">Pricing</a><a href="?r=faq">FAQ</a>';
    if ($u) {
        echo '<a href="?r=dashboard">Dashboard</a><a href="?r=history">My images</a><a href="?r=profile">Profile</a>';
        if ((int)$u['is_admin']) echo '<a href="?r=admin">Admin</a>';
        echo '<form method="post" action="?r=logout" class="inline">' . csrf_field() . '<button class="linklike" type="submit">Log out (' . e($u['name']) . ')</button></form>';
    } else echo '<a href="?r=login">Log in</a><a class="btn small" href="?r=register">Create account</a>';
    echo '</nav></header><main class="wrap">';
    foreach (take_flashes() as [$type, $msg]) echo '<div class="flash ' . e($type) . '">' . e($msg) . '</div>';
}
function layout_end(): void {
    echo '</main><footer class="site-footer"><span>' . e(cfg('app_name')) . ' — placeholder brand, owner to rename.</span>'
       . '<nav><a href="?r=privacy">Privacy</a><a href="?r=terms">Terms</a><a href="?r=faq">Help / FAQ</a></nav></footer>'
       . '<script src="assets/image-core.js" defer></script><script src="assets/app.js" defer></script></body></html>';
}
function engine_table(): string {
    $gd = gd_available();
    $rows = [
        ['Browser engine (Canvas API)', 'Available', 'Decodes JPEG/PNG/WebP/GIF/BMP as your browser supports; outputs JPEG/PNG and WebP where the browser supports encoding it (detected live in the tool). Re-encoding strips EXIF/metadata.'],
        ['Server engine (PHP GD)', $gd ? 'Available on this host' : 'NOT available on this host', $gd
            ? 'Optional server-side compress/resize/convert form is shown in the tool.'
            : 'The GD extension is not installed here, so server-side processing is disabled and labelled as such. The browser engine above is used instead — nothing is faked.'],
        ['AVIF output', 'NOT available in this build', 'Browser AVIF encoding support is not reliable enough to claim; not offered.'],
        ['Animated GIF/WebP preservation', 'NOT available', 'Canvas re-encode keeps the first frame only. The tool warns before processing GIFs.'],
        ['Email delivery / password-reset email', 'NOT connected', 'No mail service configured. Reset links are shown on-screen in demo mode only.'],
        ['Payments', 'NOT connected', 'Pricing shown is SAMPLE only; no checkout.'],
    ];
    $h = '<div class="table-scroll"><table><thead><tr><th>Capability</th><th>Status</th><th>Notes</th></tr></thead><tbody>';
    foreach ($rows as $r) $h .= '<tr><td>' . e($r[0]) . '</td><td><span class="badge ' . ($r[1] === 'Available' || str_starts_with($r[1], 'Available') ? 'ok' : 'warn') . '">' . e($r[1]) . '</span></td><td>' . e($r[2]) . '</td></tr>';
    return $h . '</tbody></table></div>';
}
function sample_plans(): array {
    return [
        ['Free (sample)', 0, ['Guest batch up to ' . (int)cfg('guest_max_files') . ' images', 'JPEG/PNG/WebP output (browser permitting)', 'Account history with ' . (int)cfg('expiry_days') . '-day expiry']],
        ['Pro (sample)', 999, ['Batch up to ' . (int)cfg('account_max_files') . ' images', 'Private saved library + ZIP download', 'Higher limits (owner to define)']],
        ['Team (sample)', 2499, ['Everything in Pro', 'Shared workspace (not in this build)', 'Owner to define seats']],
    ];
}
