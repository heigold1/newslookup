<?php
// Returns one symbol's after-hours trading (4:00-8:00 PM ET) on a given day, from Yahoo's 5-minute chart bars.
// Usage: afterhours-for-date.php?symbol=FISN&date=2026-12-11
header('Content-Type: application/json');

$symbol = strtoupper(trim($_GET['symbol'] ?? ''));
$date   = trim($_GET['date'] ?? '');

if (!preg_match('/^[A-Z0-9.]{1,10}$/', $symbol) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['ok' => false, 'error' => 'bad symbol or date']);
    exit;
}

$tz   = new DateTimeZone('America/New_York');
$from = (new DateTime("$date 16:00", $tz))->getTimestamp();   // after-hours session: 4:00 PM ...
$to   = (new DateTime("$date 20:00", $tz))->getTimestamp();   // ... to 8:00 PM ET

// A finished day's after-hours never changes, so each one is downloaded once and cached
$todayNY   = (new DateTime('now', $tz))->format('Y-m-d');
$cacheable = ($date < $todayNY);
$cacheFile = sys_get_temp_dir() . '/yahoo-afterhours-' . $symbol . '-' . $date . '.json';
$json = ($cacheable && is_file($cacheFile)) ? file_get_contents($cacheFile) : false;

if ($json === false) {
    $url = 'https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode(str_replace('.', '-', $symbol))
         . '?interval=5m&includePrePost=true&period1=' . $from . '&period2=' . $to;
    $ctx  = stream_context_create(['http' => ['timeout' => 20, 'user_agent' => 'Mozilla/5.0 newsreader']]);
    $json = @file_get_contents($url, false, $ctx);
    if ($json === false || strpos($json, '"chart"') === false) {
        echo json_encode(['ok' => false, 'error' => 'could not load Yahoo chart data']);
        exit;
    }
}

$data = json_decode($json, true);
$r    = $data['chart']['result'][0] ?? null;
if (!$r) {
    echo json_encode(['ok' => false, 'error' => 'Yahoo returned no chart data']);
    exit;
}
if ($cacheable) @file_put_contents($cacheFile, $json);

$ts = $r['timestamp'] ?? array();
$q  = $r['indicators']['quote'][0] ?? array();
$high = $low = $last = $highTime = $lastTime = null;

foreach ($ts as $i => $t) {
    if ($t < $from || $t >= $to) continue;                    // after-hours bars only
    $h = $q['high'][$i]  ?? null;
    $l = $q['low'][$i]   ?? null;
    $c = $q['close'][$i] ?? null;
    if ($h !== null && ($high === null || $h > $high)) { $high = $h; $highTime = $t; }
    if ($l !== null && ($low  === null || $l < $low))    $low  = $l;
    if ($c !== null) { $last = $c; $lastTime = $t; }
}

$hm = function ($t) use ($tz) { return $t === null ? null : (new DateTime('@' . $t))->setTimezone($tz)->format('H:i'); };

echo json_encode([
    'ok'        => true,
    'symbol'    => $symbol,
    'date'      => $date,
    'trades'    => $last !== null,                            // false = no after-hours trades that day
    'high'      => $high,
    'low'       => $low,
    'last'      => $last,                                     // the last after-hours price
    'high_time' => $hm($highTime),                            // e.g. "16:35" (Eastern, start of the 5-minute bar)
    'last_time' => $hm($lastTime)
]);