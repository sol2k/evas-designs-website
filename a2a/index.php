<?php
/**
 * Evas Designs A2A endpoint — JSON-RPC 2.0 over HTTP POST.
 * Agent card: /.well-known/agent-card.json
 * Docs: /agent-access/
 * All skills are read-only and return an already-completed task.
 */
declare(strict_types=1);

require __DIR__ . '/skills_a.php';
require __DIR__ . '/skills_b.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

$METHOD = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($METHOD === 'OPTIONS') { http_response_code(204); exit; }
if ($METHOD !== 'POST') {
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    if ($METHOD === 'GET' && str_contains($accept, 'text/html')) {
        serveHumanPage();
    }
    http_response_code(405);
    echo json_encode([
        'error' => 'method_not_allowed',
        'hint' => 'POST JSON-RPC 2.0 with method "message/send". Agent card: https://evasdesigns.in/.well-known/agent-card.json',
    ]);
    exit;
}

$raw = file_get_contents('php://input');
if (strlen($raw) > 32768) { rpcError(null, -32600, 'Request too large (32 KiB max).'); }
$req = json_decode($raw, true);
if (!is_array($req)) { rpcError(null, -32700, 'Parse error: body must be a JSON-RPC 2.0 request object.'); }

$id = $req['id'] ?? null;
if (($req['jsonrpc'] ?? '') !== '2.0' || !isset($req['method'])) {
    rpcError($id, -32600, 'Invalid Request: expected {"jsonrpc":"2.0","id":...,"method":"message/send","params":{...}}');
}

if ($req['method'] !== 'message/send') {
    rpcError($id, -32601, 'Method not found. This agent supports only message/send; every skill completes within the request, so there is nothing to poll or cancel.');
}

$params = $req['params'] ?? [];
$message = $params['message'] ?? null;
if (!is_array($message) || !isset($message['parts']) || !is_array($message['parts'])) {
    rpcError($id, -32602, 'Invalid params: message.parts is required. Send a text part and/or a data part with {"skillId": "..."}.'); 
}

/* ---- extract text + data parts ---- */
$text = '';
$data = [];
foreach ($message['parts'] as $part) {
    if (!is_array($part)) continue;
    $kind = $part['kind'] ?? '';
    if ($kind === 'text' && isset($part['text'])) $text .= ' ' . $part['text'];
    if ($kind === 'data' && isset($part['data']) && is_array($part['data'])) $data = array_merge($data, $part['data']);
}
$text = trim($text);

$skillId = isset($data['skillId']) ? (string)$data['skillId'] : routeByKeywords($text);

/* ---- dispatch ---- */
switch ($skillId) {
    case 'get_business_profile':   [$md, $d] = skillBusiness(); break;
    case 'plan_interior_design':   [$md, $d] = skillInteriors(); break;
    case 'plan_home_construction': [$md, $d] = skillConstruction(); break;
    case 'plan_home_renovation':   [$md, $d] = skillRenovation(); break;
    case 'estimate_project_cost':  [$md, $d] = skillEstimate($data, $text); break;
    case 'check_service_area':     [$md, $d] = skillServiceArea(); break;
    case 'view_project_portfolio': [$md, $d] = skillPortfolio(); break;
    default:                       [$md, $d] = skillFallback($text); $skillId = 'fallback'; break;
}

$now = gmdate('c');
$taskId = 'task-' . bin2hex(random_bytes(8));
$contextId = 'ctx-' . bin2hex(random_bytes(8));

$agentMessage = [
    'kind' => 'message',
    'messageId' => 'msg-' . bin2hex(random_bytes(8)),
    'role' => 'agent',
    'parts' => [
        ['kind' => 'text', 'text' => $md],
        ['kind' => 'data', 'data' => $d],
    ],
];

$result = [
    'kind' => 'task',
    'id' => $taskId,
    'contextId' => $contextId,
    'status' => ['state' => 'completed', 'timestamp' => $now],
    'artifacts' => [[
        'artifactId' => 'artifact-' . bin2hex(random_bytes(6)),
        'name' => $skillId,
        'parts' => [
            ['kind' => 'text', 'text' => $md],
            ['kind' => 'data', 'data' => $d],
        ],
    ]],
    'history' => [$message, $agentMessage],
    'metadata' => [
        'agent' => 'Evas Designs Studio Agent 1.0.0',
        'skillId' => $skillId,
        'readOnly' => true,
        'estimateDisclaimer' => 'Cost figures are published 2026-27 guide bands, not quotations; final pricing follows a free site inspection and itemised BOQ.',
        'source' => 'https://evasdesigns.in/agent-access/',
    ],
];

echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
exit;

/* ================= helpers ================= */

function rpcError($id, int $code, string $msg): void {
    http_response_code($code === -32700 ? 400 : ($code === -32601 ? 404 : 422));
    echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]]);
    exit;
}

function routeByKeywords(string $text): string {
    $t = strtolower($text);
    $map = [
        'estimate_project_cost'  => ['estimate', 'budget', 'how much', 'cost of', 'price of', 'quote', 'per sq ft', 'per square', 'lakh'],
        'plan_home_renovation'   => ['renovat', 'remodel', 'refurbish', 'grap', 'construction ban', 'old house', 'upgrade', 'makeover'],
        'plan_home_construction' => ['construct', 'build', 'builder', 'plot', 'turnkey', 'stilt', 'sanction', 'floor'],
        'plan_interior_design'   => ['interior', 'modular kitchen', 'wardrobe', 'false ceiling', 'furniture', 'decor', 'bhk', 'design fee'],
        'check_service_area'     => ['serve', 'service area', 'locality', 'location', 'near me', 'do you work', 'areas', 'noida', 'faridabad', 'ghaziabad'],
        'view_project_portfolio' => ['portfolio', 'project', 'case study', 'completed', 'past work', 'reference', 'nivasa', 'photos'],
        'get_business_profile'   => ['who are', 'about', 'contact', 'phone', 'whatsapp', 'address', 'studio', 'evas', 'reviews', 'rating'],
    ];
    $best = ''; $bestScore = 0;
    foreach ($map as $skill => $words) {
        $score = 0;
        foreach ($words as $w) if (str_contains($t, $w)) $score += strlen($w);
        if ($score > $bestScore) { $bestScore = $score; $best = $skill; }
    }
    return $bestScore > 0 ? $best : 'fallback';
}

function footer(string $page): string {
    return "\n\n---\nThese are published 2026-27 guide figures, not a quotation. Final pricing follows a free site inspection and an itemised BOQ. Talk to the studio: +91 99991 45949 or WhatsApp +91 84475 12475 (Mon-Sat, 10:00-19:00 IST). Source: https://evasdesigns.in$page";
}

function serveHumanPage(): void {
    header('Content-Type: text/html; charset=utf-8');
    http_response_code(200);
    $year = gmdate('Y');
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Evas Designs A2A Endpoint | Agent2Agent JSON-RPC</title>
<meta name="description" content="The Evas Designs Agent2Agent (A2A) endpoint. AI agents POST JSON-RPC 2.0 message/send requests here; humans can read the documentation and try an example.">
<meta name="robots" content="noindex, follow">
<link rel="icon" href="/images/favicon.png" type="image/png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,300;0,9..144,400;1,9..144,300&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  :root { --espresso:#1B1611; --cream:#F7F2EA; --gold:#B08D57; --gold-light:#C9A96F; --muted:#8A7F72; }
  * { margin:0; padding:0; box-sizing:border-box; }
  body { font-family:'Inter',sans-serif; background:var(--cream); color:var(--espresso); line-height:1.65; }
  .wrap { max-width:880px; margin:0 auto; padding:56px 24px 72px; }
  header { display:flex; align-items:center; gap:14px; margin-bottom:48px; }
  header img { width:52px; height:auto; }
  header .brand { font-family:'Fraunces',serif; font-size:1.3rem; text-decoration:none; color:var(--espresso); }
  header .brand em { color:var(--gold); font-style:italic; }
  .eyebrow { font-size:.72rem; letter-spacing:.22em; text-transform:uppercase; color:var(--gold); font-weight:600; }
  h1 { font-family:'Fraunces',serif; font-weight:400; font-size:clamp(2rem,5vw,3rem); line-height:1.15; margin:14px 0 18px; }
  h1 em { font-style:italic; color:var(--gold); }
  h2 { font-family:'Fraunces',serif; font-weight:400; font-size:1.5rem; margin:44px 0 14px; }
  p { color:#3B332B; margin-bottom:14px; }
  code { background:#EFE7DA; padding:2px 7px; border-radius:6px; font-size:.9em; }
  pre { background:var(--espresso); color:#F5EFE6; padding:22px 24px; border-radius:14px; overflow-x:auto; font-size:.82rem; line-height:1.6; margin:16px 0 8px; }
  pre code { background:none; padding:0; color:inherit; }
  .badge { display:inline-block; background:var(--espresso); color:var(--gold-light); font-size:.72rem; letter-spacing:.14em; text-transform:uppercase; padding:6px 14px; border-radius:999px; margin:4px 6px 4px 0; }
  table { width:100%; border-collapse:collapse; margin:14px 0; font-size:.92rem; }
  th, td { text-align:left; padding:12px 14px; border-bottom:1px solid #E4D9C8; vertical-align:top; }
  th { font-weight:600; }
  td code { white-space:nowrap; }
  .note { background:#fff; border:1px solid #E4D9C8; border-left:4px solid var(--gold); border-radius:12px; padding:20px 24px; margin:20px 0; }
  a { color:var(--gold); }
  .btn { display:inline-block; background:var(--espresso); color:#fff; text-decoration:none; padding:14px 26px; border-radius:999px; font-weight:600; font-size:.9rem; margin:8px 8px 0 0; }
  .btn.alt { background:transparent; color:var(--espresso); border:1px solid var(--espresso); }
  footer { margin-top:56px; padding-top:24px; border-top:1px solid #E4D9C8; font-size:.85rem; color:var(--muted); }
</style>
</head>
<body>
<div class="wrap">
  <header>
    <img src="/images/evas-designs-logo.png" alt="Evas Designs logo">
    <a class="brand" href="/">Evas <em>Designs</em></a>
  </header>

  <span class="eyebrow">Agent2Agent &middot; JSON-RPC 2.0 &middot; Read-only</span>
  <h1>You found the <em>machine door.</em></h1>
  <p>This URL is the <strong>A2A (Agent2Agent) endpoint</strong> of Evas Designs &mdash; the luxury design-build studio in Gurugram and South Delhi. It is meant for AI agents, not browsers: agents POST JSON-RPC 2.0 <code>message/send</code> requests here and receive completed answers about interior design, architecture, house construction and home renovation in Delhi NCR, including 2026-27 cost bands, timelines, compliances and service areas.</p>

  <div class="note">
    <strong>Are you a person?</strong> You probably want the <a href="/agent-access/">agent access documentation</a>, the <a href="/">Evas Designs website</a>, or a human on <a href="tel:+919999145949">+91 99991 45949</a> / <a href="https://wa.me/918447512475" rel="noopener">WhatsApp +91 84475 12475</a> (Mon&ndash;Sat, 10:00&ndash;19:00 IST).
  </div>

  <h2>How an agent calls this endpoint</h2>
  <p>Fetch the agent card, then POST <code>message/send</code> with the skill named in a data part. Every skill completes within the request &mdash; the response is already the finished task.</p>
  <pre><code>curl -X POST https://evasdesigns.in/a2a/ \\
  -H "Content-Type: application/json" \\
  -d '{
    "jsonrpc": "2.0", "id": 1, "method": "message/send",
    "params": { "message": { "role": "user", "parts": [
      { "kind": "text", "text": "Budget for a complete renovation of a 1,800 sq ft 3BHK?" },
      { "kind": "data", "data": { "skillId": "estimate_project_cost",
        "projectType": "renovation", "areaSqft": 1800, "tier": "complete" } }
    ] } }
  }'</code></pre>

  <h2>The seven skills</h2>
  <div>
    <span class="badge">get_business_profile</span>
    <span class="badge">plan_interior_design</span>
    <span class="badge">plan_home_construction</span>
    <span class="badge">plan_home_renovation</span>
    <span class="badge">estimate_project_cost</span>
    <span class="badge">check_service_area</span>
    <span class="badge">view_project_portfolio</span>
  </div>

  <h2>Discovery documents</h2>
  <table>
    <tr><th>Resource</th><th>URL</th></tr>
    <tr><td>Agent card</td><td><a href="/.well-known/agent-card.json"><code>/.well-known/agent-card.json</code></a></td></tr>
    <tr><td>Skill documents</td><td><a href="/.well-known/agent-skills/evas-designs-studio.md"><code>/.well-known/agent-skills/</code></a></td></tr>
    <tr><td>Data manifest</td><td><a href="/api/v1/manifest.json"><code>/api/v1/manifest.json</code></a></td></tr>
    <tr><td>LLM knowledge files</td><td><a href="/llms.txt"><code>/llms.txt</code></a> &middot; <a href="/llms-full.txt"><code>/llms-full.txt</code></a></td></tr>
    <tr><td>Full documentation</td><td><a href="/agent-access/"><code>/agent-access/</code></a></td></tr>
  </table>

  <p style="margin-top:28px;">
    <a class="btn" href="/agent-access/">Read the documentation</a>
    <a class="btn alt" href="/.well-known/agent-card.json">Fetch the agent card</a>
  </p>

  <footer>
    &copy; $year Evas Designs &middot; W5/3, DLF Phase 3, Gurugram 122010 &middot; C-71, Shivalik Colony, Malviya Nagar, New Delhi 110017 &middot; Cost figures are published 2026-27 guide bands, not quotations.
  </footer>
</div>
</body>
</html>
HTML;
    exit;
}
