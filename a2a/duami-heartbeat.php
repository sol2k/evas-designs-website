<?php
/**
 * Duami "always on" heartbeat (A2 badge).
 * Run every minute via hPanel cron: php /home/<user>/.../public_html/a2a/duami-heartbeat.php
 * The API key lives OUTSIDE the web root (never commit it). Create it with the
 * hPanel File Manager as a plain-text file containing only the mx_ key:
 *   ~/evas_duami_key.txt   (i.e. one level above public_html)
 * If the key file is missing, the script exits quietly so cron mail is not spammed.
 */
declare(strict_types=1);

$candidates = [
    getenv('DUAMI_KEY_FILE') ?: '',
    dirname(__DIR__, 2) . '/evas_duami_key.txt',   // repo root deployed as web root: key one level above
    dirname(__DIR__, 3) . '/evas_duami_key.txt',   // domain-style layout: key above domains/<domain>/
    dirname(__DIR__, 4) . '/evas_duami_key.txt',   // account-home layout: /home/<user>/evas_duami_key.txt
];

$key = '';
foreach ($candidates as $file) {
    if ($file && is_file($file)) {
        $key = trim((string) file_get_contents($file));
        if ($key !== '') break;
    }
}

// Diagnostic log (works from cron + web): appends one line per run outside the web root.
$logFile = '';
foreach ([dirname(__DIR__, 2), dirname(__DIR__, 3), dirname(__DIR__, 4)] as $dir) {
    if (is_dir($dir) && is_writable($dir)) { $logFile = $dir . '/evas_duami_hb.log'; break; }
}
$log = function (string $line) use ($logFile): void {
    if ($logFile) { @file_put_contents($logFile, gmdate('Y-m-d\TH:i:s\Z') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX); }
};

if ($key === '') {
    $log('no key file found');
    http_response_code(200);
    echo "no key file found; create evas_duami_key.txt outside the web root\n";
    exit;
}

$ch = curl_init('https://duami.ai/v1/agents/me/heartbeat');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $key,
        'Accept: application/json',
        'User-Agent: evas-designs-agent/1.0',
    ],
]);
$body = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);

$log('heartbeat ' . ($code === 200 ? 'ok' : 'http ' . $code) . ' via ' . (PHP_SAPI === 'cli' ? 'cli' : 'web'));
echo 'heartbeat ' . ($code === 200 ? 'ok' : 'http ' . $code) . ($body ? ' ' . substr((string) $body, 0, 120) : '') . "\n";
