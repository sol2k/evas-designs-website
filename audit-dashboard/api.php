<?php
// Evas Designs SEO Audit Dashboard API
// Actions: status | run (chunked) | snapshots | get | delete | import_gsc | gsc_list | gsc_get
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const SITE = 'https://evasdesigns.in';
const SITEMAP = 'https://evasdesigns.in/sitemap.xml';
const CRAWL_UA = 'EvasDesigns-AuditBot/1.0 (+https://evasdesigns.in/audit-dashboard/)';
const CHUNK = 40;

error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);
set_time_limit(120);
ignore_user_abort(true);

function jout($arr, int $code = 200): void { http_response_code($code); echo json_encode($arr, JSON_UNESCAPED_SLASHES); exit; }
function fail(string $msg, int $code = 400): void { jout(['ok' => false, 'error' => $msg], $code); }

function data_dir(): string {
    $candidates = [];
    for ($i = 2; $i <= 4; $i++) { $candidates[] = dirname(__DIR__, $i) . '/evas_audit_data'; }
    $candidates[] = sys_get_temp_dir() . '/evas_audit_data';
    foreach ($candidates as $d) {
        if ((is_dir($d) || @mkdir($d, 0700, true)) && is_writable($d)) return $d;
    }
    return sys_get_temp_dir();
}
$D = data_dir();
$SNAP = $D . '/snapshots';
$GSC = $D . '/gsc';
if (!is_dir($SNAP)) @mkdir($SNAP, 0700, true);
if (!is_dir($GSC)) @mkdir($GSC, 0700, true);
$INDEX = $D . '/index.json';
$STATE = $D . '/run-state.json';

function token_ok(): bool {
    $keyFile = null;
    for ($i = 2; $i <= 4; $i++) { $c = dirname(__DIR__, $i) . '/evas_duami_key.txt'; if (is_file($c)) { $keyFile = $c; break; } }
    if (!$keyFile) return false;
    $key = trim((string) file_get_contents($keyFile));
    if ($key === '') return false;
    $expected = substr(hash('sha256', $key . 'evas-audit-salt-v1'), 0, 24);
    $given = $_GET['token'] ?? ($_SERVER['HTTP_X_AUDIT_TOKEN'] ?? '');
    return is_string($given) && hash_equals($expected, $given);
}

/* ---------------- classification ---------------- */
function classify(string $url): array {
    $p = (string) parse_url($url, PHP_URL_PATH);
    $p = strtolower($p);
    // service type (first match wins)
    $type = 'other';
    $typeRules = [
        'architecture' => ['architecture-firm-in-', 'best-architecture', 'architect-and-construction', 'building-plan-approval'],
        'interior'     => ['interior-designer', 'interior-design-cost', 'interior-design-and-home-renovation', 'interior-work', 'bhk-interior-design-cost', 'interior-design-cost-per-sqft', 'modular-kitchen', 'bathroom-renovation-cost', 'interior-designer-malviya', 'interior-design-and-home-renovation'],
        'renovation'   => ['renovation-contractor-in-', 'home-renovation', 'renovate-vs-rebuild', 'kothi-renovation', 'complete-home-renovation', 'house-renovation-cost'],
        'construction' => ['construction', 'builder-floor', 'house-construction', 'villa-construction', 'duplex', 'civil-construction', 'plot', 'builder-floor-construction'],
    ];
    foreach ($typeRules as $t => $pats) { foreach ($pats as $pat) { if (str_contains($p, $pat)) { $type = $t; break 2; } } }
    if ($p === '/' || $p === '') $type = 'interior'; // homepage owns interior designer head term
    // intent
    $infoPats = ['/blog/', 'best-places', 'vastu', 'muhurat', 'ban-delhi', 'grap', 'is-construction-allowed', 'checklist', 'free-construction-cost-calculator', 'sustainable', 'what-to-build', 'renovate-vs-rebuild', 'griha-pravesh', 'interior-work-during'];
    $transPats = ['architecture-firm-in-', 'renovation-contractor-in-', 'interior-designer-in-', 'cost', 'top-10', 'best-architecture', 'best-building-construction', 'building-construction-architect'];
    $intent = 'commercial';
    foreach ($infoPats as $pat) { if (str_contains($p, $pat)) { $intent = 'informational'; break; } }
    if ($intent !== 'informational') { foreach ($transPats as $pat) { if (str_contains($p, $pat)) { $intent = 'transactional'; break; } } }
    $utility = ['agent-access', '/a2a', '/mcp', 'llms', 'store-locator', 'sitemap', 'api/', '.xml', 'robots', 'duami'];
    foreach ($utility as $u) { if (str_contains($p, $u)) { $intent = 'utility'; break; } }
    // area cluster (first match wins)
    $cluster = 'ncr-wide';
    $clusterRules = [
        'golf-course-road'       => ['golf-course-road', 'ardee-city'],
        'golf-course-extension'  => ['golf-course-extension', 'sector-55', 'sector-56', 'sector-57', 'sector-58', 'sector-62', 'nirvana-country'],
        'dlf'                    => ['dlf-phase', 'malibu-towne', 'suncity', 'rosewood-city'],
        'sushant-lok'            => ['sushant-lok', 'sector-43', 'sector-45'],
        'south-city'             => ['south-city', 'sector-50', 'sector-51'],
        'mg-road-sohna'          => ['mg-road', 'sohna-road', 'sector-46'],
        'dwarka'                 => ['dwarka'],
        'south-delhi'            => ['delhi', 'malviya-nagar', 'saket', 'greater-kailash', 'green-park', 'hauz-khas', 'defence-colony', 'panchsheel', 'vasant-vihar', 'vasant-kunj', 'safdarjung', 'chattarpur', 'south-extension', 'akbar-road', 'sarurdaya'],
    ];
    foreach ($clusterRules as $c => $pats) { foreach ($pats as $pat) { if (str_contains($p, $pat)) { $cluster = $c; break 2; } } }
    if ($cluster === 'ncr-wide' && str_contains($p, 'gurgaon')) $cluster = 'gurgaon-other';
    return ['type' => $type, 'intent' => $intent, 'cluster' => $cluster];
}

function page_score(array $pg): array {
    $score = 100; $issues = [];
    if ($pg['status'] !== 200) { $score -= 100; $issues[] = 'HTTP ' . $pg['status']; }
    if ($pg['title_len'] === 0) { $score -= 20; $issues[] = 'missing title'; }
    elseif ($pg['title_len'] > 65) { $score -= ($pg['title_len'] > 80 ? 15 : 10); $issues[] = 'title ' . $pg['title_len'] . ' chars'; }
    if ($pg['desc_len'] === 0) { $score -= 15; $issues[] = 'missing meta description'; }
    elseif ($pg['desc_len'] > 160) { $score -= 5; $issues[] = 'description ' . $pg['desc_len'] . ' chars'; }
    if ($pg['h1_count'] !== 1) { $score -= 10; $issues[] = 'h1 count ' . $pg['h1_count']; }
    if ($pg['words'] < 300) { $score -= 15; $issues[] = 'thin (' . $pg['words'] . 'w)'; }
    elseif ($pg['words'] < 800) { $score -= 5; $issues[] = 'light (' . $pg['words'] . 'w)'; }
    if (!$pg['has_schema']) { $score -= 10; $issues[] = 'no schema'; }
    if (!$pg['has_canonical']) { $score -= 5; $issues[] = 'no canonical'; }
    if ($pg['img_missing_alt'] > 0) { $score -= min(10, 5 + $pg['img_missing_alt']); $issues[] = $pg['img_missing_alt'] . ' imgs w/o alt'; }
    return [max(0, $score), $issues];
}

/* ---------------- fetch helpers ---------------- */
function multi_fetch(array $urls, string $method = 'GET', int $timeout = 10, int $concurrency = 8): array {
    $out = [];
    $chunks = array_chunk(array_values($urls), $concurrency);
    foreach ($chunks as $batch) {
        $mh = curl_multi_init();
        $map = [];
        foreach ($batch as $u) {
            $ch = curl_init($u);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_NOBODY => $method === 'HEAD',
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => CRAWL_UA,
                CURLOPT_ENCODING => '',
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $map[(int) $ch] = ['ch' => $ch, 'url' => $u];
            curl_multi_add_handle($mh, $ch);
        }
        $running = null;
        do { curl_multi_exec($mh, $running); curl_multi_select($mh, 0.2); } while ($running > 0);
        foreach ($map as $m) {
            $body = curl_multi_getcontent($m['ch']);
            $out[$m['url']] = ['status' => (int) curl_getinfo($m['ch'], CURLINFO_RESPONSE_CODE), 'body' => $method === 'GET' ? $body : ''];
            curl_multi_remove_handle($mh, $m['ch']);
            curl_close($m['ch']);
        }
        curl_multi_close($mh);
    }
    return $out;
}

function analyze_page(string $url, int $status, string $html): array {
    $pg = ['url' => $url, 'status' => $status, 'title_len' => 0, 'title' => '', 'desc_len' => 0, 'h1_count' => 0, 'words' => 0, 'has_schema' => false, 'schema_types' => [], 'has_canonical' => false, 'img_total' => 0, 'img_missing_alt' => 0, 'links' => []];
    if ($status !== 200 || $html === '') return $pg;
    if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) { $pg['title'] = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')); $pg['title_len'] = mb_strlen($pg['title']); }
    if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\'](.*?)["\']/is', $html, $m)) $pg['desc_len'] = mb_strlen(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
    $pg['h1_count'] = preg_match_all('/<h1[\s>]/i', $html);
    $text = preg_replace('/<script\b.*?<\/script>|<style\b.*?<\/style>/is', ' ', $html);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
    $pg['words'] = str_word_count($text);
    if (preg_match_all('/<script[^>]+application\/ld\+json[^>]*>(.*?)<\/script>/is', $html, $mm)) {
        foreach ($mm[1] as $block) {
            $d = json_decode(html_entity_decode(trim($block)), true);
            if (!is_array($d)) continue;
            $pg['has_schema'] = true;
            $nodes = isset($d['@graph']) && is_array($d['@graph']) ? $d['@graph'] : [$d];
            foreach ($nodes as $n) { if (is_array($n) && isset($n['@type'])) $pg['schema_types'][] = is_string($n['@type']) ? $n['@type'] : implode(',', (array) $n['@type']); }
        }
    }
    $pg['has_canonical'] = (bool) preg_match('/<link[^>]+rel=["\']canonical["\']/i', $html);
    $pg['img_total'] = preg_match_all('/<img[\s>]/i', $html);
    if (preg_match_all('/<img\b[^>]*>/i', $html, $im)) { foreach ($im[0] as $tag) { if (!preg_match('/\balt\s*=\s*["\'][^"\']+["\']/i', $tag) && !preg_match('/\balt\s*=\s*["\']{2}/i', $tag) && stripos($tag, 'alt=') === false) $pg['img_missing_alt']++; } }
    if (preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\']/i', $html, $am)) {
        foreach ($am[1] as $h) {
            $h = trim($h);
            if ($h === '' || str_starts_with($h, '#') || str_starts_with($h, 'mailto:') || str_starts_with($h, 'tel:') || str_starts_with($h, 'javascript:')) continue;
            if (str_starts_with($h, 'http')) {
                if (!str_starts_with($h, SITE)) continue;
                $abs = (string) parse_url($h, PHP_URL_PATH);
            } else {
                $srcPath = (string) parse_url($url, PHP_URL_PATH);
                $base = rtrim(str_replace('\\', '/', dirname($srcPath)), '/');
                $abs = ($h[0] === '/' ? '' : ($base === '/' ? '' : $base) . '/') . $h;
            }
            $abs = (string) parse_url($abs, PHP_URL_PATH);
            if ($abs === '' || $abs === null) continue;
            $pg['links'][] = $abs;
        }
    }
    return $pg;
}

/* ---------------- actions ---------------- */
$action = $_GET['action'] ?? 'status';

if ($action === 'status') {
    $index = is_file($INDEX) ? json_decode((string) file_get_contents($INDEX), true) : ['snapshots' => []];
    $gscFiles = is_dir($GSC) ? array_values(array_diff(scandir($GSC) ?: [], ['.', '..'])) : [];
    $last = $index['snapshots'] ? $index['snapshots'][count($index['snapshots']) - 1] : null;
    jout(['ok' => true, 'snapshots' => $index['snapshots'], 'last' => $last, 'gsc_files' => $gscFiles, 'token_required' => true, 'chunk' => CHUNK]);
}

if ($action === 'run') {
    if (!token_ok()) fail('valid token required', 403);
    $lock = $D . '/run.lock';
    if (is_file($lock) && (time() - (int) file_get_contents($lock)) < 600) fail('another run is in progress', 409);
    file_put_contents($lock, (string) time(), LOCK_EX);

    $offset = (int) ($_GET['offset'] ?? 0);
    if ($offset === 0 || !is_file($STATE)) {
        $sm = multi_fetch([SITEMAP], 'GET', 15, 1);
        $xml = $sm[SITEMAP]['body'] ?? '';
        preg_match_all('/<loc>(.*?)<\/loc>/s', $xml, $m);
        $urls = array_values(array_unique(array_map('trim', $m[1])));
        $urls = array_filter($urls, fn($u) => str_starts_with($u, SITE) && !str_ends_with($u, '.xml'));
        $urls = array_values($urls);
        $state = ['started' => time(), 'urls' => $urls, 'results' => [], 'linkset' => []];
    } else {
        $state = json_decode((string) file_get_contents($STATE), true);
    }
    $urls = $state['urls'];
    $total = count($urls);
    $batch = array_slice($urls, $offset, CHUNK);
    $fetched = multi_fetch($batch, 'GET', 12, 10);
    foreach ($batch as $u) {
        $r = $fetched[$u] ?? ['status' => 0, 'body' => ''];
        $pg = analyze_page($u, $r['status'], (string) $r['body']);
        $cls = classify($u);
        [$score, $issues] = page_score($pg);
        $state['results'][] = [
            'url' => $u, 'status' => $pg['status'], 'title' => $pg['title'], 'title_len' => $pg['title_len'],
            'desc_len' => $pg['desc_len'], 'h1_count' => $pg['h1_count'], 'words' => $pg['words'],
            'schema_types' => array_values(array_unique($pg['schema_types'])), 'has_canonical' => $pg['has_canonical'],
            'img_total' => $pg['img_total'], 'img_missing_alt' => $pg['img_missing_alt'],
            'type' => $cls['type'], 'intent' => $cls['intent'], 'cluster' => $cls['cluster'],
            'score' => $score, 'issues' => $issues, 'links' => $pg['links'],
        ];
        foreach ($pg['links'] as $h) $state['linkset'][$h] = true;
    }
    $processed = count($state['results']);
    $done = $processed >= $total;

    if (!$done) {
        file_put_contents($STATE, json_encode($state), LOCK_EX);
        @unlink($lock);
        jout(['ok' => true, 'done' => false, 'processed' => $processed, 'total' => $total]);
    }

    // finalize: broken-link check on unknown internal hrefs
    $known = [];
    foreach ($urls as $u) {
        $path = (string) parse_url($u, PHP_URL_PATH);
        $known[rtrim($path, '/') . '/'] = true;
        $known[$path] = true;
    }
    $check = [];
    $linkPaths = array_keys($state['linkset']);
    usort($linkPaths, fn($a, $b) => substr_count($b, '/best-places-to-live-in/') <=> substr_count($a, '/best-places-to-live-in/'));
    foreach ($linkPaths as $path) {
        if (count($check) >= 800) break;
        if ($path === null || $path === '') continue;
        if (preg_match('/\.(jpg|jpeg|png|webp|gif|svg|css|js|ico|woff2?|pdf)$/i', $path)) continue;
        $p1 = rtrim($path, '/') . '/'; $p2 = rtrim($path, '/');
        if (isset($known[$p1]) || isset($known[$p2])) continue;
        $check[SITE . (str_starts_with($path, '/') ? $path : '/' . $path)] = true;
    }
    $broken = [];
    if ($check) {
        $res = multi_fetch(array_keys($check), 'HEAD', 10, 10);
        foreach ($res as $u => $r) { if ($r['status'] === 404) $broken[] = $u; }
    }
    // aggregates
    $pages = $state['results'];
    $scores = array_column($pages, 'score');
    $agg = [
        'pages' => count($pages),
        'avg_score' => $scores ? round(array_sum($scores) / count($scores), 1) : 0,
        'http_errors' => count(array_filter($pages, fn($p) => $p['status'] !== 200)),
        'title_over' => count(array_filter($pages, fn($p) => $p['title_len'] > 65)),
        'desc_over' => count(array_filter($pages, fn($p) => $p['desc_len'] > 160)),
        'thin' => count(array_filter($pages, fn($p) => $p['words'] < 800)),
        'no_schema' => count(array_filter($pages, fn($p) => !$p['schema_types'])),
        'missing_alt' => array_sum(array_column($pages, 'img_missing_alt')),
        'broken_links' => $broken,
        'by_type' => [], 'by_cluster' => [], 'by_intent' => [],
    ];
    foreach ($pages as $p) {
        foreach (['type' => 'by_type', 'cluster' => 'by_cluster', 'intent' => 'by_intent'] as $k => $bucket) {
            $key = $p[$k];
            if (!isset($agg[$bucket][$key])) $agg[$bucket][$key] = ['n' => 0, 'avg' => 0, 'sum' => 0];
            $agg[$bucket][$key]['n']++; $agg[$bucket][$key]['sum'] += $p['score'];
        }
    }
    foreach (['by_type', 'by_cluster', 'by_intent'] as $bucket) { foreach ($agg[$bucket] as $k => $v) $agg[$bucket][$k]['avg'] = round($v['sum'] / $v['n'], 1); }
    foreach ($pages as &$p) unset($p['links']);
    unset($p);

    $snap = ['id' => date('Ymd-His'), 't' => time(), 'meta' => ['pages' => count($pages), 'duration_s' => time() - (int) $state['started']], 'aggregates' => $agg, 'pages' => $pages];
    file_put_contents($SNAP . '/' . $snap['id'] . '.json', json_encode($snap, JSON_UNESCAPED_SLASHES), LOCK_EX);
    $index = is_file($INDEX) ? json_decode((string) file_get_contents($INDEX), true) : ['snapshots' => []];
    $index['snapshots'][] = ['id' => $snap['id'], 't' => $snap['t'], 'pages' => $snap['meta']['pages'], 'avg_score' => $agg['avg_score'], 'http_errors' => $agg['http_errors'], 'broken' => count($broken), 'thin' => $agg['thin']];
    file_put_contents($INDEX, json_encode($index, JSON_UNESCAPED_SLASHES), LOCK_EX);
    @unlink($STATE); @unlink($lock);
    jout(['ok' => true, 'done' => true, 'snapshot' => ['id' => $snap['id'], 't' => $snap['t'], 'pages' => $snap['meta']['pages'], 'avg_score' => $agg['avg_score'], 'http_errors' => $agg['http_errors'], 'broken' => count($broken)]]);
}

if ($action === 'snapshots') {
    $index = is_file($INDEX) ? json_decode((string) file_get_contents($INDEX), true) : ['snapshots' => []];
    jout(['ok' => true, 'snapshots' => $index['snapshots']]);
}

if ($action === 'get') {
    $id = preg_replace('/[^0-9A-Za-z\-]/', '', (string) ($_GET['id'] ?? ''));
    $f = $SNAP . '/' . $id . '.json';
    if (!is_file($f)) fail('snapshot not found', 404);
    jout(['ok' => true, 'snapshot' => json_decode((string) file_get_contents($f), true)]);
}

if ($action === 'delete') {
    if (!token_ok()) fail('valid token required', 403);
    $id = preg_replace('/[^0-9A-Za-z\-]/', '', (string) ($_GET['id'] ?? ''));
    $f = $SNAP . '/' . $id . '.json';
    if (is_file($f)) unlink($f);
    $index = is_file($INDEX) ? json_decode((string) file_get_contents($INDEX), true) : ['snapshots' => []];
    $index['snapshots'] = array_values(array_filter($index['snapshots'], fn($s) => $s['id'] !== $id));
    file_put_contents($INDEX, json_encode($index, JSON_UNESCAPED_SLASHES), LOCK_EX);
    jout(['ok' => true]);
}

if ($action === 'import_gsc') {
    if (!token_ok()) fail('valid token required', 403);
    $raw = (string) file_get_contents('php://input');
    if (strlen($raw) > 8 * 1024 * 1024) fail('payload too large (8MB max)');
    $name = preg_replace('/[^0-9A-Za-z\-_]/', '_', (string) ($_GET['name'] ?? 'import')) . '-' . date('Ymd');
    $rows = [];
    $lines = preg_split('/\r\n|\r|\n/', $raw);
    $header = null;
    foreach ($lines as $i => $line) {
        if (trim($line) === '') continue;
        $cols = str_getcsv($line);
        if ($header === null) { $header = array_map(fn($c) => strtolower(trim($c)), $cols); continue; }
        if (count($cols) < 7) continue;
        $r = array_combine(array_slice($header, 0, 7), array_slice($cols, 0, 7));
        if (!$r || empty($r['date'])) continue;
        $rows[] = ['date' => $r['date'], 'query' => (string) ($r['query'] ?? ''), 'page' => (string) ($r['page'] ?? ''), 'clicks' => (int) ($r['clicks'] ?? 0), 'impressions' => (int) ($r['impressions'] ?? 0), 'ctr' => (float) str_replace('%', '', (string) ($r['ctr'] ?? '0')), 'position' => (float) ($r['position'] ?? 0)];
    }
    if (!$rows) fail('no parseable rows. Expected GSC CSV header: Date,Query,Page,Clicks,Impressions,CTR,Position');
    file_put_contents($GSC . '/' . $name . '.json', json_encode(['imported_at' => time(), 'rows' => $rows], JSON_UNESCAPED_SLASHES), LOCK_EX);
    jout(['ok' => true, 'file' => $name . '.json', 'rows' => count($rows)]);
}

if ($action === 'gsc_list') {
    $files = is_dir($GSC) ? array_values(array_diff(scandir($GSC) ?: [], ['.', '..'])) : [];
    jout(['ok' => true, 'files' => $files]);
}

if ($action === 'gsc_delete') {
    if (!token_ok()) fail('valid token required', 403);
    $name = preg_replace('/[^0-9A-Za-z\-_.]/', '', (string) ($_GET['name'] ?? ''));
    $f = $GSC . '/' . $name;
    if (is_file($f)) unlink($f);
    jout(['ok' => true]);
}

if ($action === 'gsc_get') {
    $name = preg_replace('/[^0-9A-Za-z\-_.]/', '', (string) ($_GET['name'] ?? ''));
    $f = $GSC . '/' . $name;
    if (!is_file($f)) fail('file not found', 404);
    jout(['ok' => true, 'data' => json_decode((string) file_get_contents($f), true)]);
}

fail('unknown action');
