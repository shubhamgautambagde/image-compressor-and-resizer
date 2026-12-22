'use strict';
/* Node tests for public/assets/image-core.js. Run directly or via tests/run.php.
   Prints NODE_PASS=<n> NODE_FAIL=<n>; exits non-zero on failure. */
const Core = require('../public/assets/image-core.js');
let pass = 0, fail = 0;
function ok(cond, name) {
  if (cond) { pass++; console.log('PASS  [js] ' + name); }
  else { fail++; console.log('FAIL  [js] ' + name); }
}
function eq(a, b, name) { ok(JSON.stringify(a) === JSON.stringify(b), name + ' (got ' + JSON.stringify(a) + ')'); }

eq(Core.computeTargetSize(4000, 3000, 1000, 0), { width: 1000, height: 750, scale: 0.25 }, 'resize by max width keeps aspect');
eq(Core.computeTargetSize(4000, 3000, 0, 1500).height, 1500, 'resize by max height');
eq(Core.computeTargetSize(800, 600, 1920, 1080), { width: 800, height: 600, scale: 1 }, 'never upscales');
eq(Core.computeTargetSize(1000, 333, 500, 500).height, 167, 'rounding keeps aspect approx');
eq(Core.computeTargetSize(0, 100, 50, 50).width, 0, 'invalid dimensions give 0');
eq(Core.savingsPercent(100000, 25000), 75, 'savings 75%');
eq(Core.savingsPercent(1000, 1500), -50, 'negative savings when output larger');
eq(Core.savingsPercent(0, 100), 0, 'savings with zero original is 0');
eq(Core.formatBytes(512), '512 B', 'formatBytes B');
eq(Core.formatBytes(2048), '2 KB', 'formatBytes KB');
eq(Core.formatBytes(5 * 1048576), '5 MB', 'formatBytes MB');
eq(Core.outputFilename('My Photo!.PNG', 'jpeg'), 'My-Photo.jpg', 'output filename sanitized + jpg ext');
eq(Core.outputFilename('', 'webp'), 'image.webp', 'output filename fallback');
eq(Core.outputFilename('../../etc/passwd', 'png'), 'passwd.png', 'output filename strips path traversal');
eq(Core.clampQuality(0), 1, 'quality clamped low');
eq(Core.clampQuality(250), 100, 'quality clamped high');
eq(Core.clampQuality('x'), 82, 'quality default on garbage');
ok(Core.validateFileMeta({ type: 'image/png', size: 1000 }, {}).ok, 'valid PNG meta accepted');
ok(!Core.validateFileMeta({ type: 'application/pdf', size: 1000 }, {}).ok, 'PDF meta rejected');
ok(!Core.validateFileMeta({ type: 'image/jpeg', size: 0 }, {}).ok, 'empty file rejected');
ok(!Core.validateFileMeta({ type: 'image/jpeg', size: 50 * 1048576 }, { maxBytes: 20 * 1048576 }).ok, 'oversize file rejected');
ok(Core.validateDimensions(4000, 3000, {}).ok, 'normal dimensions accepted');
ok(!Core.validateDimensions(20000, 100, {}).ok, 'over-wide image rejected');
ok(!Core.validateDimensions(10000, 10000, {}).ok, 'too many pixels rejected');
eq(Core.availableFormats({ webp: true }), ['jpeg', 'png', 'webp'], 'webp offered when supported');
eq(Core.availableFormats({ webp: false }), ['jpeg', 'png'], 'webp hidden when unsupported');

console.log('NODE_PASS=' + pass + ' NODE_FAIL=' + fail);
process.exit(fail ? 1 : 0);
