<?php
// Returns one symbol's trading halts on a given day, from Nasdaq Trader's halts RSS feed.
// Usage: halts-for-date.php?symbol=RETO&date=2026-12-03
header('Content-Type: application/json');

$symbol = strtoupper(trim($_GET['symbol'] ?? ''));
$date   = trim($_GET['date'] ?? '');

if (!preg_match('/^[A-Z0-9.]{1,10}$/', $symbol) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['ok' => false, 'error' => 'bad symbol or date']);
    exit;
}

list($y, $m, $d) = explode('-', $date);
$haltDate = $m . $d . $y;                                     // the feed wants MMDDYYYY

// Past days never change, so each day's feed (~250 KB) is downloaded once and cached
$cacheFile = sys_get_temp_dir() . '/nasdaq-halts-' . $haltDate . '.xml';
$todayNY   = (new DateTime('now', new DateTimeZone('America/New_York')))->format('Y-m-d');
$isToday   = ($date === $todayNY);
$xml = (!$isToday && is_file($cacheFile)) ? file_get_contents($cacheFile) : false;

if ($xml === false) {
    $ctx = stream_context_create(['http' => ['timeout' => 20, 'user_agent' => 'Mozilla/5.0 newsreader']]);
    $xml = @file_get_contents('https://www.nasdaqtrader.com/rss.aspx?feed=tradehalts&haltdate=' . $haltDate, false, $ctx);
    if ($xml === false || strpos($xml, '<rss') === false) {
        echo json_encode(['ok' => false, 'error' => 'could not load the Nasdaq Trader halts feed']);
        exit;
    }
    if (!$isToday) @file_put_contents($cacheFile, $xml);
}

$feed = @simplexml_load_string($xml);
if ($feed === false) {
    echo json_encode(['ok' => false, 'error' => 'could not read the Nasdaq Trader halts feed']);
    exit;
}

$times = array();
foreach ($feed->channel->item as $item) {
    if (strtoupper(trim((string) $item->title)) !== $symbol) continue;
    $ndaq = $item->children('ndaq', true);
    if (trim((string) $ndaq->HaltDate) !== "$m/$d/$y") continue;
    $times[] = substr(trim((string) $ndaq->HaltTime), 0, 5);   // e.g. "13:28" (Eastern)
}
sort($times);
$afterNoon = count(array_filter($times, function ($t) { return $t >= '12:00'; }));

echo json_encode([
    'ok'         => true,
    'symbol'     => $symbol,
    'date'       => $date,
    'count'      => count($times),
    'after_noon' => $afterNoon,
    'times'      => $times
]);