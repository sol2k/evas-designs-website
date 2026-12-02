<?php
/**
 * Evas Designs MCP server — Model Context Protocol, Streamable HTTP (stateless).
 * Endpoint: POST https://evasdesigns.in/mcp/  (JSON-RPC 2.0)
 * Wraps the same skill layer as the A2A endpoint (/a2a/).
 * Tools: ask_agent, get_services, estimate_construction_cost,
 *        get_service_areas, request_consultation.
 * All tools are read-only except request_consultation, which stores a lead
 * in a JSONL file outside the web root and returns human-handoff links.
 */
declare(strict_types=1);

require __DIR__ . '/../a2a/skills_a.php';
require __DIR__ . '/../a2a/skills_b.php';

const MCP_PROTOCOL_VERSION = '2025-06-18';
const SERVER_NAME = 'evas-designs-mcp';
const SERVER_VERSION = '1.0.0';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, MCP-Protocol-Version');

$METHOD = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($METHOD === 'OPTIONS') { http_response_code(204); exit; }

if ($METHOD !== 'POST') {
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    if ($METHOD === 'GET' && str_contains($accept, 'text/html')) {
        serveHumanPage();
    }
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed',
        'hint' => 'POST MCP JSON-RPC 2.0 here (methods: initialize, tools/list, tools/call). Docs: https://evasdesigns.in/agent-access/']);
    exit;
}

/* ---------- parse ---------- */
$raw = file_get_contents('php://input');
if (strlen($raw) > 32768) { rpcError(null, -32600, 'Request too large (32 KiB max).'); }
$req = json_decode($raw, true);
if (!is_array($req) || ($req['jsonrpc'] ?? '') !== '2.0' || !isset($req['method'])) {
    rpcError($req['id'] ?? null, -32700, 'Parse error: expected a JSON-RPC 2.0 request object.');
}

$id = $req['id'] ?? null;
$method = (string)$req['method'];
$params = is_array($req['params'] ?? null) ? $req['params'] : [];

/* client protocol version: header wins, params fallback, default latest */
$clientVersion = $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? (is_string($params['protocolVersion'] ?? null) ? $params['protocolVersion'] : MCP_PROTOCOL_VERSION);

/* ---------- dispatch ---------- */
switch ($method) {

    case 'initialize':
        echo json_encode([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => [
                'protocolVersion' => $clientVersion,
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => SERVER_NAME, 'version' => SERVER_VERSION],
                'instructions' => 'Evas Designs studio MCP. Use ask_agent for any natural-language question about interior design, architecture, construction or renovation in Delhi NCR; estimate_construction_cost for indicative budgets; get_service_areas to check coverage; request_consultation to hand a human lead to the studio. Cost figures are 2026-27 guide bands, not quotations.',
            ],
        ], JSON_UNESCAPED_SLASHES);
        exit;

    case 'notifications/initialized':
    case 'notifications/cancelled':
        http_response_code(202);
        echo json_encode(['jsonrpc' => '2.0']);
        exit;

    case 'ping':
        echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => new stdClass()]);
        exit;

    case 'tools/list':
        echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => mcpTools()]], JSON_UNESCAPED_SLASHES);
        exit;

    case 'tools/call':
        $name = (string)($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $tool = mcpTools($name);
        if ($tool === null) {
            rpcError($id, -32602, "Unknown tool '$name'. Call tools/list for the five available tools.");
        }
        [$content, $structured, $isError] = callTool($name, $args);
        $result = ['content' => $content, 'isError' => $isError];
        if ($structured !== null) { $result['structuredContent'] = $structured; }
        echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;

    default:
        rpcError($id, -32601, "Method not found: $method. Supported: initialize, ping, tools/list, tools/call.");
}

/* ================= tool implementations ================= */

function callTool(string $name, array $a): array {
    switch ($name) {
        case 'ask_agent': return toolAskAgent($a);
        case 'get_services': return toolGetServices();
        case 'estimate_construction_cost': return toolEstimate($a);
        case 'get_service_areas': return toolServiceAreas($a);
        case 'request_consultation': return toolRequestConsultation($a);
    }
    return [[['type' => 'text', 'text' => "Unknown tool $name"]], null, true];
}

/** ask_agent — free-text question routed to the studio skill layer. */
function toolAskAgent(array $a): array {
    $message = clean((string)($a['message'] ?? ''), 4000);
    if ($message === '') {
        return [[['type' => 'text', 'text' => 'Parameter "message" (string) is required.']], null, true];
    }
    $data = is_array($a['data'] ?? null) ? $a['data'] : [];
    if (isset($a['skillId'])) { $data['skillId'] = (string)$a['skillId']; }
    $text = $message;
    if (is_array($a['context'] ?? null)) {
        $ctxBits = [];
        foreach ($a['context'] as $k => $v) { $ctxBits[] = "$k: " . (is_scalar($v) ? (string)$v : json_encode($v)); }
        if ($ctxBits) { $text .= "\nContext: " . implode('; ', $ctxBits); }
    }

    $skillId = isset($data['skillId']) ? (string)$data['skillId'] : routeByKeywords($text);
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
    return [
        [['type' => 'text', 'text' => $md]],
        ['skill' => $skillId, 'answer' => $d, 'replySource' => 'evas-designs-agent-v1'],
        false,
    ];
}

/** get_services — the studio's service catalog with 2026-27 rate anchors. */
function toolGetServices(): array {
    [, $interiors] = skillInteriors();
    [, $construction] = skillConstruction();
    [, $renovation] = skillRenovation();
    $services = [
        ['id' => 'interior_design', 'name' => 'Interior Design',
         'scope' => 'Full-home interiors for apartments, builder floors, bungalows and villas: modular kitchens, wardrobes, false ceilings, lighting, decor; office, retail, restaurant and cafe interiors.',
         'rateBandsPerSqftCarpet_INR' => $interiors['rateBandsPerSqftCarpet_INR'],
         'timelineWeeks' => $interiors['timelineWeeks'], 'url' => 'https://evasdesigns.in/services/interior-design/'],
        ['id' => 'architecture', 'name' => 'Residential Architecture',
         'scope' => 'In-house architectural and structural drawings, 3D elevations, sanction drawings and approvals support for plotted homes, builder floors, duplexes and villas.',
         'feeModels' => ['6-12% of construction cost', 'Rs 75-180 per sq ft design-only', 'fixed lump sum', 'folded into design-build rate'],
         'url' => 'https://evasdesigns.in/building-architect-in-gurgaon/'],
        ['id' => 'construction', 'name' => 'Turnkey House Construction',
         'scope' => 'Architecture to handover on your own plot: structural design, approvals, grey structure, services, finishes. Builder floors, duplexes, villas, farmhouses; stilt-plus-4 where FAR applies.',
         'rateBandsPerSqftBuiltUp_INR' => $construction['rateBandsPerSqftBuiltUp_INR'],
         'timelineMonths' => $construction['timelineMonths'], 'url' => 'https://evasdesigns.in/house-construction-company-gurgaon/'],
        ['id' => 'renovation', 'name' => 'Home Renovation',
         'scope' => 'Complete turnkey renovation from strip-out to handover: demolition, structural repairs, rewiring, replumbing, waterproofing, flooring, kitchens, bathrooms, ceilings, woodwork, painting. RWA/society NOC filed by the studio.',
         'rateBandsPerSqftCarpet_INR' => $renovation['rateBandsPerSqftCarpet_INR'],
         'timelineWeeks' => $renovation['timelineWeeks'], 'url' => 'https://evasdesigns.in/complete-home-renovation-gurgaon/'],
    ];
    $text = "## Evas Designs services\n\n";
    foreach ($services as $s) {
        $text .= "### {$s['name']}\n{$s['scope']}\n";
        if (isset($s['rateBandsPerSqftCarpet_INR']) || isset($s['rateBandsPerSqftBuiltUp_INR'])) {
            $bands = $s['rateBandsPerSqftCarpet_INR'] ?? $s['rateBandsPerSqftBuiltUp_INR'];
            $unit = isset($s['rateBandsPerSqftBuiltUp_INR']) ? 'built-up' : 'carpet';
            $rows = [];
            foreach ($bands as $tier => [$lo, $hi]) { $rows[] = "- $tier: Rs $lo-" . ($tier === 'luxury' || $tier === 'gut_structural' ? "$hi+" : $hi) . " per sq ft ($unit)"; }
            $text .= implode("\n", $rows) . "\n";
        }
        $text .= "\n";
    }
    $text .= "All rates exclude GST (18% on most works contracts). Figures are published 2026-27 guide bands, not quotations.";
    return [[['type' => 'text', 'text' => $text]], ['services' => $services, 'studio' => studioFacts(), 'lastReviewed' => '2026-12-02'], false];
}

/** estimate_construction_cost — indicative budget. Despite the name it covers
 *  construction, interiors and renovation: pass projectType accordingly. */
function toolEstimate(array $a): array {
    $data = [];
    if (isset($a['projectType'])) { $data['projectType'] = (string)$a['projectType']; }
    if (isset($a['areaSqft'])) { $data['areaSqft'] = $a['areaSqft']; }
    if (isset($a['tier'])) { $data['tier'] = (string)$a['tier']; }
    [$md, $d] = skillEstimate($data, (string)($a['notes'] ?? ''));
    $isError = ($d['status'] ?? '') === 'input-required';
    return [[['type' => 'text', 'text' => $md]], $d, $isError];
}

/** get_service_areas — coverage check; optional locality lookup. */
function toolServiceAreas(array $a): array {
    [, $d] = skillServiceArea();
    $haystack = [
        'gurgaon' => ['full service (interiors + construction)', 'DLF Phase 1-5, Sushant Lok 1-3, South City 1-2, Golf Course Road, Golf Course Extension Road, Nirvana Country, Sohna Road, MG Road, Palam Vihar, Ardee City, Malibu Towne, Rosewood City, Greenwood City, Suncity, sectors 14-62, all major condominiums'],
        'southDelhi' => ['full service (interiors + renovation)', 'Malviya Nagar, Greater Kailash 1-2, Vasant Kunj, Vasant Vihar, Panchsheel Park, Hauz Khas, Saket, Green Park, Defence Colony, Chattarpur, Safdarjung Enclave, South Extension, Sarvodaya Enclave'],
        'widerNCR' => ['construction projects only', 'Noida, Greater Noida, Faridabad, Ghaziabad, East and West Delhi plotted colonies'],
    ];
    $locality = clean((string)($a['locality'] ?? ''), 120);
    if ($locality !== '') {
        $q = strtolower($locality);
        $hits = [];
        foreach ($haystack as $zone => [$scope, $list]) {
            if (str_contains(strtolower($list), $q) || str_contains(strtolower($zone), $q)) {
                $hits[] = ['zone' => $zone, 'scope' => $scope];
            }
        }
        // substring the other way (query longer than list entry, e.g. "DLF Phase 3")
        if (!$hits) {
            foreach ($haystack as $zone => [$scope, $list]) {
                foreach (explode(',', $list) as $entry) {
                    $e = strtolower(trim($entry));
                    if ($e !== '' && (str_contains($q, $e) || str_contains($e, $q))) { $hits[] = ['zone' => $zone, 'scope' => $scope, 'matched' => trim($entry)]; break; }
                }
            }
        }
        $served = count($hits) > 0;
        $text = $served
            ? "**$locality** is inside the Evas Designs service area (" . implode('; ', array_map(fn($h) => $h['scope'], $hits)) . "). Studios: DLF Phase 3, Gurugram and Malviya Nagar, New Delhi."
            : "**$locality** is not in the published service list. Evas Designs works across Gurgaon, South Delhi and the wider Delhi NCR (construction only outside Gurgaon/South Delhi); it does not take execution work outside Delhi NCR. Confirm edge cases on +91 99991 45949.";
        return [[['type' => 'text', 'text' => $text]],
                ['locality' => $locality, 'served' => $served, 'matches' => $hits, 'coverage' => $d], false];
    }
    $fullMd = "## Where Evas Designs works\n\n- **Gurgaon:** " . $haystack['gurgaon'][1] . " — " . $haystack['gurgaon'][0] . "\n- **South Delhi:** " . $haystack['southDelhi'][1] . " — " . $haystack['southDelhi'][0] . "\n- **Wider NCR (construction only):** " . $haystack['widerNCR'][1] . "\n- Outside Delhi NCR: execution work not taken.";
    return [[['type' => 'text', 'text' => $fullMd]], $d, false];
}

/** request_consultation — the one state-changing tool: stores a lead outside
 *  the web root and returns human-handoff links (WhatsApp prefilled, phone). */
function toolRequestConsultation(array $a): array {
    $name = clean((string)($a['name'] ?? ''), 120);
    $phoneRaw = (string)($a['phone'] ?? '');
    $phoneDigits = preg_replace('/[^0-9]/', '', $phoneRaw);
    $projectType = clean((string)($a['projectType'] ?? ''), 80);
    $location = clean((string)($a['location'] ?? ''), 120);
    $message = clean((string)($a['message'] ?? ''), 1000);

    if ($name === '' || strlen($name) < 2) {
        return [[['type' => 'text', 'text' => 'Parameter "name" (min 2 chars) is required.' ]], null, true];
    }
    if ($phoneDigits === '' || strlen($phoneDigits) < 8 || strlen($phoneDigits) > 15) {
        return [[['type' => 'text', 'text' => 'Parameter "phone" must contain 8-15 digits (country code optional, e.g. +91 99991 45949).' ]], null, true];
    }
    if (!rateLimitOk()) {
        return [[['type' => 'text', 'text' => 'Rate limit: too many consultation requests from this client recently. Please call +91 99991 45949 directly.' ]], null, true];
    }

    $lead = [
        'consultationId' => 'csl-' . bin2hex(random_bytes(8)),
        'receivedAt' => gmdate('c'),
        'name' => $name,
        'phone' => $phoneRaw,
        'projectType' => $projectType,
        'location' => $location,
        'message' => $message,
        'source' => 'mcp',
        'remoteAddr' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
    ];
    storeLead($lead);

    $waText = rawurlencode("Hi Evas Designs, I am $name. I would like a consultation."
        . ($projectType !== '' ? " Project: $projectType." : '')
        . ($location !== '' ? " Location: $location." : '')
        . ($message !== '' ? " Details: $message" : '')
        . " (Ref {$lead['consultationId']})");
    $waLink = "https://wa.me/918447512475?text=$waText";

    $text = "## Consultation request received\n\n"
        . "Reference **{$lead['consultationId']}**. The studio responds within one working day (Mon-Sat, 10:00-19:00 IST).\n\n"
        . "Fastest handoff: [WhatsApp the studio]($waLink) (message pre-filled with the lead details) or call +91 99991 45949.";
    return [[['type' => 'text', 'text' => $text]],
            ['consultationId' => $lead['consultationId'], 'receivedAt' => $lead['receivedAt'],
             'handoff' => ['whatsapp' => $waLink, 'phone' => '+91 99991 45949'],
             'expectResponseWithin' => '1 working day'], false];
}

/* ================= helpers ================= */

/* Shared A2A helpers the skill layer expects (same behaviour as /a2a/).
 * Declared unconditionally: PHP only hoists unconditional function
 * declarations, and the dispatcher above runs before this section. */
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

function studioFacts(): array {
    return ['name' => 'Evas Designs', 'phone' => '+91 99991 45949', 'whatsapp' => '+91 84475 12475',
            'hours' => 'Mon-Sat 10:00-19:00 IST',
            'studios' => ['W5/3, DLF Phase 3, Gurugram 122010', 'C-71, Shivalik Colony, Malviya Nagar, New Delhi 110017'],
            'experience' => '10+ years, 180+ projects, 4.9/5 (47 reviews)'];
}

function clean(string $s, int $max): string {
    $s = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $s);
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
}

function rateLimitOk(): bool {
    $dir = sys_get_temp_dir();
    $ip = preg_replace('/[^0-9a-fA-F.:]/', '', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $f = $dir . '/evas_mcp_rl_' . substr(md5($ip), 0, 16) . '.cnt';
    $hour = (int)(time() / 3600);
    $count = 0; $stamp = 0;
    if (is_file($f)) { [$stamp, $count] = array_map('intval', explode(':', (string)file_get_contents($f)) + [0, 0]); }
    if ($stamp !== $hour) { $count = 0; }
    $count++;
    @file_put_contents($f, "$hour:$count", LOCK_EX);
    return $count <= 10;
}

/** Lead file lives outside the web root, same candidates as the heartbeat key. */
function storeLead(array $lead): void {
    $candidates = [];
    foreach ([2, 3, 4] as $up) {
        $base = dirname(__DIR__, $up);
        if (is_dir($base) && is_writable($base)) { $candidates[] = $base . '/evas_mcp_leads.jsonl'; }
    }
    $candidates[] = sys_get_temp_dir() . '/evas_mcp_leads.jsonl';
    foreach ($candidates as $path) {
        $line = json_encode($lead, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        $fp = @fopen($path, 'ab');
        if ($fp === false) continue;
        if (flock($fp, LOCK_EX)) {
            fwrite($fp, $line);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
        @chmod($path, 0600);
        return;
    }
}

function rpcError($id, int $code, string $msg): void {
    http_response_code($code === -32700 ? 400 : ($code === -32601 ? 404 : 422));
    echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]]);
    exit;
}

function textSchemaProp(string $desc, bool $required, array $extra = []): array {
    return array_merge(['type' => 'string', 'description' => $desc], $extra, $required ? [] : []);
}

/** Tool catalog (all five, or one by name). */
function mcpTools(?string $only = null): ?array {
    $tools = [
        [
            'name' => 'ask_agent',
            'title' => 'Ask the Evas Designs agent',
            'description' => 'Communicate with the existing Evas Designs agent. Send any natural-language question about interior design, architecture, house construction or home renovation in Delhi NCR and get the studio agent\'s full answer: 2026-27 cost bands, timelines, approvals, GRAP rules, portfolio, contact. Optionally pin a skillId (get_business_profile, plan_interior_design, plan_home_construction, plan_home_renovation, estimate_project_cost, check_service_area, view_project_portfolio) to skip keyword routing.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'message' => ['type' => 'string', 'description' => 'The question or instruction for the agent, in plain text.'],
                    'skillId' => ['type' => 'string', 'description' => 'Optional: pin one of the seven A2A skills instead of keyword routing.'],
                    'context' => ['type' => 'object', 'description' => 'Optional: key-value context merged into the question (e.g. {"locality":"DLF Phase 3","bhk":3}).'],
                ],
                'required' => ['message'],
            ],
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ],
        [
            'name' => 'get_services',
            'title' => 'Evas Designs service catalog',
            'description' => 'Retrieve the architecture, interior design, construction and renovation services of Evas Designs with scope notes, 2026-27 rate bands per sq ft, timelines and canonical URLs. Use before answering "what do they do" questions.',
            'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ],
        [
            'name' => 'estimate_construction_cost',
            'title' => 'Estimate project cost',
            'description' => 'Calculate an indicative building cost. Despite the name it covers all three project types: pass projectType "construction" (rates per built-up sq ft), "interiors" or "renovation" (rates per carpet sq ft). Returns tier-wise INR ranges for the given area; excludes GST, appliances, loose furniture and automation hardware. Figures are published 2026-27 guide bands, not quotations.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'projectType' => ['type' => 'string', 'enum' => ['construction', 'interiors', 'renovation'], 'description' => 'Kind of project. Construction = build on a plot (built-up area); interiors = interior design/fit-out (carpet); renovation = strip-out/refurbishment (carpet).'],
                    'areaSqft' => ['type' => 'number', 'minimum' => 100, 'maximum' => 100000, 'description' => 'Area in sq ft: built-up for construction, carpet for interiors/renovation.'],
                    'tier' => ['type' => 'string', 'enum' => ['standard', 'premium', 'luxury', 'cosmetic', 'partial', 'complete', 'gut'], 'description' => 'Optional: restrict to one band (standard/premium/luxury for construction+interiors; cosmetic/partial/complete/gut for renovation).'],
                    'notes' => ['type' => 'string', 'description' => 'Optional free text; used to infer type/area when the structured params are missing.'],
                ],
                'required' => ['projectType', 'areaSqft'],
            ],
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ],
        [
            'name' => 'get_service_areas',
            'title' => 'Check geographical coverage',
            'description' => 'Check whether Evas Designs serves a locality. Without a locality it returns the full coverage map: Gurgaon and South Delhi (full service), wider NCR (construction only: Noida, Greater Noida, Faridabad, Ghaziabad). Execution work outside Delhi NCR is not taken.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'locality' => ['type' => 'string', 'description' => 'Optional: locality to check, e.g. "Sushant Lok", "Vasant Kunj", "Noida".'],
                ],
            ],
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ],
        [
            'name' => 'request_consultation',
            'title' => 'Request a consultation (lead)',
            'description' => 'Generate a potential-customer lead for the studio: store the request and return handoff links (WhatsApp with a pre-filled message, direct phone). Use when a user wants to talk to a human about a real project. Requires name and phone; projectType, location and message make the handoff faster.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string', 'description' => 'Customer name (min 2 chars).'],
                    'phone' => ['type' => 'string', 'description' => 'Customer phone, 8-15 digits, country code optional (e.g. "+91 99991 45949").'],
                    'projectType' => ['type' => 'string', 'description' => 'Optional: e.g. "4BHK interiors", "plot construction", "full renovation".'],
                    'location' => ['type' => 'string', 'description' => 'Optional: tower / sector / colony.'],
                    'message' => ['type' => 'string', 'description' => 'Optional: anything else relevant (size, timeline, budget range).'],
                ],
                'required' => ['name', 'phone'],
            ],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        ],
    ];
    if ($only === null) return $tools;
    foreach ($tools as $t) { if ($t['name'] === $only) return $t; }
    return null;
}

/* ================= human documentation page ================= */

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
<title>Evas Designs MCP Server | Model Context Protocol</title>
<meta name="description" content="The Evas Designs MCP server. AI agents connect over the Model Context Protocol to ask the studio agent, list services, estimate construction costs, check service areas and request consultations.">
<meta name="robots" content="noindex, follow">
<link rel="icon" href="/images/favicon.png" type="image/png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,300;0,9..144,400;1,9..144,300&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  :root { --espresso:#1B1611; --cream:#F7F2EA; --gold:#B08D57; --gold-light:#C9A96F; --muted:#8A7F72; }
  * { margin:0; padding:0; box-sizing:border-box; }
  body { font-family:'Inter',sans-serif; background:var(--cream); color:var(--espresso); line-height:1.65; }
  .wrap { max-width:920px; margin:0 auto; padding:56px 24px 72px; }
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
  .badge { display:inline-block; background:var(--espresso); color:var(--gold-light); font-size:.72rem; letter-spacing:.14em; padding:6px 14px; border-radius:999px; margin:4px 6px 4px 0; }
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

  <span class="eyebrow">Model Context Protocol &middot; Streamable HTTP &middot; Stateless</span>
  <h1>The Evas Designs <em>MCP server.</em></h1>
  <p>This URL is the <strong>Model Context Protocol endpoint</strong> of Evas Designs &mdash; the luxury design-build studio in Gurugram and South Delhi. Point any MCP client (Claude Desktop, Cursor, an agent framework, a custom LLM app) at <code>https://evasdesigns.in/mcp/</code> and its models can talk to the studio agent: ask anything about interior design, architecture, construction and renovation in Delhi NCR, estimate budgets, check coverage, and hand real customers over to the human studio.</p>

  <div class="note">
    <strong>Are you a person?</strong> You probably want the <a href="/agent-access/">agent access documentation</a>, the <a href="/">Evas Designs website</a>, or a human on <a href="tel:+919999145949">+91 99991 45949</a> / <a href="https://wa.me/918447512475" rel="noopener">WhatsApp +91 84475 12475</a> (Mon&ndash;Sat, 10:00&ndash;19:00 IST).
  </div>

  <h2>Connect</h2>
  <p>Transport: <strong>Streamable HTTP</strong> (stateless). POST JSON-RPC 2.0; the server answers <code>application/json</code>. No authentication, no API key, no session. CORS is open.</p>
  <pre><code>{
  "mcpServers": {
    "evas-designs": { "url": "https://evasdesigns.in/mcp/" }
  }
}</code></pre>

  <h2>Handshake</h2>
  <pre><code>curl -X POST https://evasdesigns.in/mcp/ \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"example","version":"1.0"}}}'</code></pre>

  <h2>The five tools</h2>
  <table>
    <tr><th>Tool</th><th>What it does</th></tr>
    <tr><td><code>ask_agent</code></td><td>Communicate with the existing Evas Designs agent: any natural-language question, answered from the studio's skill layer (seven skills, keyword-routed or pinned via <code>skillId</code>).</td></tr>
    <tr><td><code>get_services</code></td><td>Retrieve the architecture, interior and construction service catalog with 2026-27 rate bands, timelines and URLs.</td></tr>
    <tr><td><code>estimate_construction_cost</code></td><td>Calculate indicative building costs. Covers construction (per built-up sq ft), interiors and renovation (per carpet sq ft): pass <code>projectType</code>, <code>areaSqft</code>, optional <code>tier</code>. Returns INR lakh ranges, GST excluded.</td></tr>
    <tr><td><code>get_service_areas</code></td><td>Check geographical coverage, optionally for one locality. Gurgaon + South Delhi full service; wider NCR construction only; outside NCR not served.</td></tr>
    <tr><td><code>request_consultation</code></td><td>Generate a potential-customer lead. Stores the request safely and returns WhatsApp (pre-filled) and phone handoff links. Requires <code>name</code> + <code>phone</code>.</td></tr>
  </table>

  <h2>Example: tools/call</h2>
  <pre><code>curl -X POST https://evasdesigns.in/mcp/ \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"estimate_construction_cost","arguments":{"projectType":"construction","areaSqft":2500,"tier":"premium"}}}'</code></pre>

  <h2>Sibling protocols</h2>
  <table>
    <tr><th>Protocol</th><th>URL</th></tr>
    <tr><td>MCP (this server)</td><td><code>https://evasdesigns.in/mcp/</code></td></tr>
    <tr><td>A2A JSON-RPC</td><td><code>https://evasdesigns.in/a2a/</code></td></tr>
    <tr><td>Agent card</td><td><code>/.well-known/agent-card.json</code></td></tr>
    <tr><td>Documentation</td><td><a href="/agent-access/"><code>/agent-access/</code></a></td></tr>
    <tr><td>LLM knowledge</td><td><code>/llms.txt</code> &middot; <code>/llms-full.txt</code></td></tr>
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
