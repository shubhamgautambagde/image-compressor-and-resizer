<?php
declare(strict_types=1);
/* Unit/logic tests on a temp SQLite DB + Node tests for image-core.js.
   Run: php tests/run.php — prints pass/fail counts, exits non-zero on failure.
   Node part is skipped with a note only if node is genuinely absent. */
$tmp = sys_get_temp_dir() . '/img032_test_' . bin2hex(random_bytes(6));
mkdir($tmp . '/private', 0775, true);
putenv('APP_SQLITE_PATH=' . $tmp . '/test.sqlite');
putenv('APP_STORAGE_PATH=' . $tmp . '/private');
require dirname(__DIR__) . '/app/bootstrap.php';
$_SESSION = [];

$pass = 0; $fail = 0;
function ok(bool $cond, string $name): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS  $name\n"; }
    else { $fail++; echo "FAIL  $name\n"; }
}
function throws(callable $fn, string $name): void {
    try { $fn(); ok(false, $name . ' (no exception)'); }
    catch (Throwable) { ok(true, $name); }
}

/* Real minimal fixtures generated programmatically (24x16 PNG + JPEG). */
$png  = base64_decode('iVBORw0KGgoAAAANSUhEUgAAABgAAAAQCAYAAAAMJL+VAAAAIUlEQVR4nGOUOyH3n4GGgImWho9aMGrBqAWjFoxaQC0AAJPwAiMraYvTAAAAAElFTkSuQmCC');
$jpeg = base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAAQABgDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDkKKKK8U/TAooooA//2Q==');

/* --- validation --- */
[$mime, $ext, $w, $h] = validate_image_bytes($png);
ok($mime === 'image/png' && $ext === 'png' && $w === 24 && $h === 16, 'valid PNG fixture accepted with dimensions');
[$mime2, $ext2] = validate_image_bytes($jpeg);
ok($mime2 === 'image/jpeg' && $ext2 === 'jpg', 'valid JPEG fixture accepted');
ok(getimagesizefromstring($png)[2] === IMAGETYPE_PNG, 'fixture really is a PNG per getimagesize');
throws(fn() => validate_image_bytes('this is not an image at all'), 'text bytes rejected as image');
throws(fn() => validate_image_bytes(''), 'empty upload rejected');
throws(fn() => validate_image_bytes($png, 10), 'oversize image rejected by byte cap');
throws(fn() => validate_image_bytes("%PDF-1.4 fake pdf bytes"), 'PDF bytes rejected as image');
/* PNG header with lying IHDR dimensions (20000x10) must hit dimension cap. */
$lying = $png;
$lying = substr_replace($lying, pack('N', 20000), 16, 4);
throws(fn() => validate_image_bytes($lying), 'over-wide dimensions rejected');

/* --- sizing / savings math (PHP mirror of image-core.js) --- */
ok(compute_target_size(4000, 3000, 1000, 0) === [1000, 750], 'target size by max width keeps aspect');
ok(compute_target_size(800, 600, 1920, 1080) === [800, 600], 'target size never upscales');
ok(compute_target_size(1000, 333, 500, 500) === [500, 167], 'target size rounding matches JS');
ok(savings_percent(100000, 25000) === 75.0, 'savings percent 75');
ok(savings_percent(1000, 1500) === -50.0, 'savings percent negative when larger');
ok(savings_percent(0, 100) === 0.0, 'savings percent zero-original guard');
ok(output_filename('My Photo!.PNG', 'jpeg') === 'My-Photo.jpg', 'output filename sanitized');
ok(output_filename('../../etc/passwd', 'png') === 'passwd.png', 'output filename strips traversal');

/* --- GD honesty --- */
if (gd_available()) {
    [$out, $omime, $tw, $th] = gd_process_image($png, 'jpeg', 80, 12, 0);
    ok($omime === 'image/jpeg' && $tw === 12 && $th === 8, 'GD engine processes + resizes when available');
    ok(validate_image_bytes($out)[0] === 'image/jpeg', 'GD output validates as JPEG');
} else {
    ok(true, 'GD absent on this host — detected honestly (server engine labelled unavailable)');
    throws(fn() => gd_process_image($png, 'jpeg', 80, 0, 0), 'GD processing refuses (not faked) when GD absent');
}

/* --- users / auth --- */
$admin = create_user('Admin One', 'admin@example.com', 'password123');
ok((int)$admin['is_admin'] === 1, 'first registered user is admin');
$user = create_user('User Two', 'user@example.com', 'password456');
ok((int)$user['is_admin'] === 0, 'second user is not admin');
throws(fn() => create_user('Dup', 'user@example.com', 'password789'), 'duplicate email rejected');
ok(authenticate('user@example.com', 'password456') !== null, 'login with correct password');
ok(authenticate('user@example.com', 'wrong-password') === null, 'login with wrong password rejected');
$token = create_password_reset('user@example.com');
ok(is_string($token) && reset_password_with_token($token, 'newpassword1'), 'password reset flow works');
ok(!reset_password_with_token($token, 'anotherpass1'), 'reset token cannot be reused');
$tok = csrf_token(); $_POST['csrf'] = $tok;
ok(csrf_ok(), 'valid CSRF token accepted');
$_POST['csrf'] = 'bogus';
ok(!csrf_ok(), 'invalid CSRF token rejected');

/* --- saved images / ownership / expiry --- */
$img = save_image((int)$user['id'], $png, ['title' => 'photo.png', 'original_name' => 'photo.bmp',
    'original_size' => 100000, 'original_width' => 2400, 'original_height' => 1600,
    'format_out' => 'png', 'quality' => 82]);
ok(is_file(storage_dir() . '/' . $img['stored_name']), 'saved image exists in private storage');
ok((int)$img['width'] === 24 && strlen((string)$img['sha256']) === 64, 'image records dimensions + sha256');
ok(get_owned_image((int)$img['id'], (int)$user['id']) !== null, 'owner can fetch image');
ok(get_owned_image((int)$img['id'], (int)$admin['id']) === null, 'other user cannot fetch image (ownership)');
throws(fn() => save_image((int)$user['id'], 'not an image', []), 'saving invalid image bytes rejected');
ok(!image_expired($img), 'fresh image not expired');
q('UPDATE images SET expires_at=? WHERE id=?', ['2000-01-01 00:00:00', (int)$img['id']]);
ok(image_expired(get_owned_image((int)$img['id'], (int)$user['id'])), 'past expiry detected');
$removed = cleanup_expired();
ok($removed === 1 && get_owned_image((int)$img['id'], (int)$user['id']) === null, 'cleanup_expired deletes expired image row');
ok(!is_file(storage_dir() . '/' . $img['stored_name']), 'cleanup_expired deletes expired file');
$stats = user_stats((int)$user['id']);
ok($stats['jobs'] === 1 && $stats['images'] === 0, 'user stats reflect jobs/images');

/* --- rate limit --- */
for ($i = 0; $i < (int)cfg('guest_hourly_limit'); $i++) record_usage('save_image');
ok(!guest_rate_ok('save_image'), 'hourly save rate limit enforced');

/* --- Node tests for image-core.js --- */
$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($node === '') {
    echo "SKIP  node not found — image-core.js tests skipped (PHP mirror tests above still ran)\n";
} else {
    $out = [];
    $code = 0;
    exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/image-core.test.js') . ' 2>&1', $out, $code);
    foreach ($out as $line) echo $line . "\n";
    $joined = implode("\n", $out);
    if (preg_match('/NODE_PASS=(\d+) NODE_FAIL=(\d+)/', $joined, $m)) {
        $pass += (int)$m[1]; $fail += (int)$m[2];
    } else {
        $fail++; echo "FAIL  node test output unparseable\n";
    }
    if ($code !== 0 && !preg_match('/NODE_FAIL=[1-9]/', $joined)) { $fail++; echo "FAIL  node tests exited $code\n"; }
}

/* cleanup temp */
foreach (glob($tmp . '/private/*') ?: [] as $f) @unlink($f);
@unlink($tmp . '/test.sqlite'); @rmdir($tmp . '/private'); @rmdir($tmp);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
