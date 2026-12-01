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
