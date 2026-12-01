<?php
// Evas Designs — A2A agent call analytics dashboard.
// Access: https://evasdesigns.in/agent-stats/?key=YOUR_KEY
declare(strict_types=1);

const EVAS_STATS_KEY = 'CHANGE-ME-EVAS-2026'; // <-- set your own key
const DATA_FILE = __DIR__ . '/data/calls.jsonl';

if (!hash_equals(EVAS_STATS_KEY, (string)($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('Forbidden');
}

// ---- CSV export ----
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="a2a-calls.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['time_utc', 'ip', 'user_agent', 'skill', 'valid_jsonrpc']);
    foreach (read_lines() as $r) {
        fputcsv($out, [$r['t'] ?? '', $r['ip'] ?? '', $r['ua'] ?? '', $r['skill'] ?? '', $r['ok'] ?? '']);
    }
    fclose($out);
    exit;
}

function read_lines(): array
{
    if (!is_file(DATA_FILE)) return [];
    $lines = file(DATA_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $rows = [];
    foreach (array_slice((array)$lines, -50000) as $ln) {
        $d = json_decode($ln, true);
        if (is_array($d)) $rows[] = $d;
    }
    return $rows;
}

function is_bot(string $ua): bool
{
    return (bool)preg_match('/bot|crawl|spider|curl|wget|python-requests|postman|insomnia|uptime|pingdom|statuscake|health/i', $ua);
}

$rows = read_lines();
$total = count($rows);
$bot = 0; $human = 0; $today = 0; $skillCount = []; $daily = []; $hourly = array_fill(0, 24, 0);
$todayStr = gmdate('Y-m-d');
$cutoff = strtotime('-29 days 00:00:00 UTC');
for ($i = 0; $i < 30; $i++) { $daily[gmdate('Y-m-d', strtotime("+$i days", $cutoff))] = 0; }

foreach ($rows as $r) {
    $ua = (string)($r['ua'] ?? '');
    is_bot($ua) ? $bot++ : $human++;
    $skill = $r['skill'] ?? 'unknown';
    $skillCount[$skill] = ($skillCount[$skill] ?? 0) + 1;
    $t = strtotime((string)($r['t'] ?? 'now'));
    $d = gmdate('Y-m-d', $t);
    if (isset($daily[$d])) $daily[$d]++;
    if ($d === $todayStr) $today++;
    $hourly[(int)gmdate('G', $t)]++;
}
arsort($skillCount);
$maxDaily = max(1, max($daily));
$recent = array_slice(array_reverse($rows), 0, 50);
$keyQ = rawurlencode(EVAS_STATS_KEY);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>A2A Agent Analytics · Evas Designs</title>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<style>
  :root{--bg:#F7F2E9;--card:#FCF9F3;--line:#E7DECB;--ink:#1B1611;--soft:#6b6257;--gold:#B08D57;}
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:'Segoe UI',Inter,system-ui,sans-serif;background:var(--bg);color:var(--ink);padding:32px 20px 64px}
  .wrap{max-width:1120px;margin:0 auto}
  h1{font-size:1.5rem;font-weight:650;letter-spacing:.2px}
  h1 small{color:var(--soft);font-weight:500;font-size:.85rem;margin-left:8px}
  .sub{color:var(--soft);font-size:.85rem;margin-top:4px}
  .grid{display:grid;gap:16px;margin-top:24px}
  .kpis{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}
  .card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:20px 22px;box-shadow:0 6px 18px rgba(27,22,17,.04)}
  .kpi .num{font-size:2rem;font-weight:700;color:var(--gold)}
  .kpi .lbl{font-size:.78rem;text-transform:uppercase;letter-spacing:.08em;color:var(--soft);margin-top:2px}
  .cols{grid-template-columns:2fr 1fr}
  @media(max-width:860px){.cols{grid-template-columns:1fr}}
  h3{font-size:.95rem;margin-bottom:14px}
  table{width:100%;border-collapse:collapse;font-size:.8rem}
  th,td{text-align:left;padding:8px 10px;border-bottom:1px solid var(--line);vertical-align:top}
  th{font-size:.7rem;text-transform:uppercase;letter-spacing:.07em;color:var(--soft)}
  td.ua{max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--soft)}
  .chip{display:inline-block;padding:2px 10px;border-radius:999px;border:1px solid var(--line);font-size:.75rem;background:#fff}
  .bar-row{display:flex;align-items:center;gap:10px;margin-bottom:10px;font-size:.82rem}
  .bar-row .name{width:170px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--soft)}
  .bar{height:14px;background:var(--gold);border-radius:4px;min-width:2px}
  .bar-row .count{width:36px;text-align:right;font-weight:600}
  a.btn{display:inline-block;margin-top:20px;padding:10px 18px;border:1px solid var(--gold);border-radius:8px;color:var(--gold);text-decoration:none;font-size:.85rem}
  footer{margin-top:32px;font-size:.75rem;color:var(--soft)}
</style>
</head>
<body>
<div class="wrap">
  <h1>Evas Designs · A2A Agent Analytics <small>/a2a/ endpoint</small></h1>
  <p class="sub">Logged locally by the endpoint. <?php echo $total === 0 ? 'No calls logged yet — add the logging snippet to the live /a2a/index.php (see README).' : 'Times shown in UTC.'; ?></p>

  <div class="grid kpis">
    <div class="card kpi"><div class="num"><?php echo $total; ?></div><div class="lbl">Total calls</div></div>
    <div class="card kpi"><div class="num"><?php echo $today; ?></div><div class="lbl">Calls today (UTC)</div></div>
    <div class="card kpi"><div class="num"><?php echo $human; ?></div><div class="lbl">Human-like callers</div></div>
    <div class="card kpi"><div class="num"><?php echo $bot; ?></div><div class="lbl">Bots / probes</div></div>
  </div>

  <div class="grid cols" style="margin-top:16px">
    <div class="card"><h3>Calls per day · last 30 days</h3><canvas id="daily" height="120"></canvas></div>
    <div class="card"><h3>Calls by hour (UTC)</h3><canvas id="hourly" height="120"></canvas></div>
  </div>

  <div class="grid cols" style="margin-top:16px">
    <div class="card">
      <h3>Calls by skill</h3>
      <?php if (!$skillCount): ?><p class="sub">No data yet.</p><?php endif; ?>
      <?php $mx = max(1, max($skillCount ?: [1])); foreach ($skillCount as $name => $n): ?>
        <div class="bar-row"><span class="name"><?php echo htmlspecialchars((string)$name); ?></span><span class="bar" style="width:<?php echo round($n / $mx * 100); ?>%"></span><span class="count"><?php echo $n; ?></span></div>
      <?php endforeach; ?>
    </div>
    <div class="card">
      <h3>Latest 50 calls</h3>
      <?php if (!$recent): ?><p class="sub">No data yet.</p><?php else: ?>
      <table><thead><tr><th>Time (UTC)</th><th>Skill</th><th>Caller</th></tr></thead><tbody>
      <?php foreach ($recent as $r): ?>
        <tr>
          <td><?php echo htmlspecialchars(substr((string)($r['t'] ?? ''), 0, 19)); ?></td>
          <td><span class="chip"><?php echo htmlspecialchars((string)($r['skill'] ?? 'unknown')); ?></span></td>
          <td class="ua" title="<?php echo htmlspecialchars((string)($r['ua'] ?? '')); ?>"><?php echo htmlspecialchars((string)($r['ua'] ?? '')); ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table>
      <?php endif; ?>
    </div>
  </div>

  <a class="btn" href="?key=<?php echo $keyQ; ?>&export=csv">Export all as CSV</a>
  <footer>Evas Designs internal dashboard · noindex · data: /agent-stats/data/calls.jsonl</footer>
</div>
<script>
const daily = <?php echo json_encode(['labels' => array_keys($daily), 'values' => array_values($daily)]); ?>;
const hourly = <?php echo json_encode(array_values($hourly)); ?>;
new Chart(document.getElementById('daily'), {type:'bar',
  data:{labels:daily.labels, datasets:[{data:daily.values, backgroundColor:'#B08D57', borderRadius:4}]},
  options:{plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true, ticks:{precision:0}}}}});
new Chart(document.getElementById('hourly'), {type:'bar',
  data:{labels:[...Array(24).keys()].map(h=>String(h).padStart(2,'0')), datasets:[{data:hourly, backgroundColor:'#1B1611', borderRadius:4}]},
  options:{plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true, ticks:{precision:0}}}}});
</script>
</body>
</html>
