<?php
// Screener homework for one symbol - the screener (on localhost) calls this on AWS.
// Stage 1b: StreetInsider only. More sources and checks get added one stage at a time.
// Usage: homework.php?symbol=KAPA
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: http://localhost');     // only the screener on your PC may read the answer

$symbol = strtoupper(trim(isset($_GET['symbol']) ? $_GET['symbol'] : ''));
if (!preg_match('/^[A-Z0-9.]{1,10}$/', $symbol)) {
    echo json_encode(array('ok' => false, 'error' => 'bad symbol'));
    exit;
}

define('NEWS_FUNCTIONS_ONLY', true);             // proxy_sec_xml.php: load the functions, don't build its page
ob_start();                                      // the news code can print warnings - keep them out of the answer
require_once(__DIR__ . '/proxy_sec_xml.php');    // also sets $yesterdayDays

$sources = array();
$sources['streetinsider'] = streetInsiderNewsStatus($symbol, $yesterdayDays);

$noise = trim(ob_get_clean());

// overall answer: any source with news -> news; otherwise any source that failed -> unknown (check by hand)
$overall = 'no_news';
foreach ($sources as $s) {
    if ($s['status'] === 'news')    { $overall = 'news'; break; }
    if ($s['status'] === 'unknown') { $overall = 'unknown'; }
}

echo json_encode(array(
    'ok'             => true,
    'symbol'         => $symbol,
    'yesterday_days' => $yesterdayDays,
    'news'           => $overall,              // news / no_news / unknown
    'sources'        => $sources,
    'warnings'       => ($noise === '') ? null : substr(strip_tags($noise), 0, 500)
));