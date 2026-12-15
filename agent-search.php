<?php
/**
 * Search for Agents endpoint (isitagentready.com check, OPTIONAL tier).
 * GET https://evasdesigns.in/.well-known/search?q={query}
 * Returns matching site pages as text/markdown (HTML is never returned here).
 * Rewritten from /.well-known/search by .htaccess.
 */
declare(strict_types=1);

header('Content-Type: text/markdown; charset=utf-8');
header('Access-Control-Allow-Origin: *');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

$q = trim((string)($_GET['q'] ?? ''));
$q = substr($q, 0, 200);

if ($q === '') {
    http_response_code(400);
    echo "# Evas Designs site search\n\nUsage: GET /.well-known/search?q={query}\n\nReturns up to 8 matching pages as text/markdown. Query is matched against page titles, headings, descriptions and URLs.\n";
    exit;
}

$indexFile = __DIR__ . '/api/v1/search-index.json';
$index = is_file($indexFile) ? json_decode((string)file_get_contents($indexFile), true) : null;
if (!is_array($index['pages'] ?? null)) {
    http_response_code(500);
    echo "Search index unavailable. Browse the sitemap: https://evasdesigns.in/sitemap.xml\n";
    exit;
}

$stop = ['the','and','for','with','you','your','what','how','why','does','is','are','in','of','to','a','an','on','near','me','best','top'];
$terms = [];
foreach (preg_split('/[^a-z0-9]+/i', strtolower($q)) as $w) {
    if ($w !== '' && strlen($w) > 1 && !in_array($w, $stop, true)) { $terms[] = $w; }
}
if (!$terms) { $terms = [strtolower($q)]; }

$scored = [];
foreach ($index['pages'] as $p) {
    $title = strtolower($p['title'] . ' ');
    $h1 = strtolower($p['h1'] . ' ');
    $desc = strtolower($p['description'] . ' ');
    $url = strtolower($p['url']);
    $score = 0;
    foreach ($terms as $t) {
        if (str_contains($title, $t)) { $score += 6; }
        if (str_contains($h1, $t)) { $score += 4; }
        if (str_contains($url, $t)) { $score += 4; }
        if (str_contains($desc, $t)) { $score += 2; }
    }
    if ($score > 0) { $scored[] = [$score, $p]; }
}
usort($scored, fn($a, $b) => $b[0] <=> $a[0]);
$top = array_slice($scored, 0, 8);

$out = "# Search results for: " . $q . "\n\n";
if (!$top) {
    $out .= "No matching pages. Browse the sitemap: https://evasdesigns.in/sitemap.xml or ask the studio agent: https://evasdesigns.in/a2a/\n";
} else {
    $n = 1;
    foreach ($top as [$score, $p]) {
        $desc = trim($p['description']);
        if (strlen($desc) > 220) { $desc = substr($desc, 0, 217) . '...'; }
        $out .= "{$n}. [{$p['title']}]({$p['url']})\n";
        if ($desc !== '') { $out .= "   {$desc}\n"; }
        $n++;
    }
    $out .= "\nPowered by the Evas Designs site index (199 pages). For answers, not links, ask the studio agent: https://evasdesigns.in/a2a/ (A2A) or https://evasdesigns.in/mcp/ (MCP).\n";
}
echo $out;
