<?php
declare(strict_types=1);
// One-time Duami key setup. Self-deletes after successful use. Noindex.
header('X-Robots-Tag: noindex, nofollow', true);
$token = '262483e202877925728bf72a71fdb8c8';

function fail(string $msg, int $code = 400): void { http_response_code($code); echo 'SETUP FAILED: ' . htmlspecialchars($msg, ENT_QUOTES); exit; }

// Already configured? Refuse and self-delete.
$candidates = [
    dirname(__DIR__, 2) . '/evas_duami_key.txt',
    dirname(__DIR__, 3) . '/evas_duami_key.txt',
    dirname(__DIR__, 4) . '/evas_duami_key.txt',
];
foreach ($candidates as $file) {
    if (is_file($file) && trim((string) file_get_contents($file)) !== '') {
        @unlink(__FILE__);
        fail('key file already exists; this page has self-deleted', 403);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Duami key setup | Evas Designs</title>
<style>body{font-family:system-ui,sans-serif;background:#1B1611;color:#F5EFE6;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}form{background:#241E17;padding:2rem 2.25rem;border-radius:14px;max-width:420px;width:100%}h1{font-size:1.25rem;margin:0 0 .5rem}p{color:#B8AB97;font-size:.9rem;line-height:1.5}input{width:100%;box-sizing:border-box;padding:.7rem;border-radius:8px;border:1px solid #4a4036;background:#171310;color:#F5EFE6;margin:.75rem 0;font-family:monospace}button{width:100%;padding:.8rem;border:0;border-radius:8px;background:#C9A24B;color:#1B1611;font-weight:600;font-size:1rem;cursor:pointer}button:hover{background:#d8b35e}</style></head><body><form method="post">
<h1>Duami heartbeat key - one-time setup</h1>
<p>Paste the Duami API key (starts with <code>mx_</code>) below and press Save. It is written to a file <em>outside</em> the public web root; this page deletes itself immediately after.</p>
<input name="token" type="hidden" value="<?php echo htmlspecialchars($token, ENT_QUOTES); ?>">
<input name="key" autocomplete="off" spellcheck="false" required>
<button type="submit">Save key</button></form></body></html>
<?php
    exit;
}

if (!hash_equals($token, (string) ($_POST['token'] ?? ''))) fail('bad token');
$key = trim((string) ($_POST['key'] ?? ''));
if (!preg_match('/^mx_[A-Za-z0-9]{16,128}$/', $key)) fail('key must look like mx_ followed by at least 16 characters');

$dir = dirname(__DIR__, 2);
if (!is_dir($dir) || !is_writable($dir)) fail('home directory not writable', 500);
$target = $dir . '/evas_duami_key.txt';
if (file_put_contents($target, $key . "\n", LOCK_EX) === false) fail('could not write key file', 500);
chmod($target, 0600);
@unlink(__FILE__);
echo 'OK - key saved to ' . htmlspecialchars($target, ENT_QUOTES) . ' and this setup page has deleted itself.';
