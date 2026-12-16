<?php
// Screener homework for one symbol - the screener (on localhost) calls this on AWS.
// StreetInsider, then the SEC (only if StreetInsider found nothing). More sources and checks get added one stage at a time.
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
require_once(__DIR__ . '/sec-cik.php');          // getCikFromSec() - same CIK lookup as newslookup

$sources = array();
$sources['streetinsider'] = streetInsiderNewsStatus($symbol, $yesterdayDays);
if ($sources['streetinsider']['status'] !== 'news') {          // early stop: StreetInsider already found news
    $sources['sec'] = secNewsStatus($symbol, $yesterdayDays);
}

$noise = trim(ob_get_clean());

// overall answer: any source with news -> news; otherwise any source that failed -> unknown (check by hand)
$overall = 'no_news';
foreach ($sources as $s) {
    if ($s['status'] === 'news')    { $overall = 'news'; break; }
    if ($s['status'] === 'unknown') { $overall = 'unknown'; }
}

// sources not built yet - until every source is in, never answer no_news (the screener would show a green you can't trust)
$notCheckedYet = array('yahoo', 'seekingalpha');
if ($overall === 'no_news' && count($notCheckedYet)) $overall = 'unknown';

echo json_encode(array(
    'ok'             => true,
    'symbol'         => $symbol,
    'yesterday_days' => $yesterdayDays,
    'news'           => $overall,              // news / no_news / unknown
    'sources'        => $sources,
    'warnings'       => ($noise === '') ? null : substr(strip_tags($noise), 0, 500), 
    'not_checked_yet' => $notCheckedYet,
));