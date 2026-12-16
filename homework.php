<?php
// Screener homework for one symbol - the screener (on localhost) calls this on AWS.
// 1. the news sources, fastest first - stops at the first one that says news or ?
// 2. only if every news source came back clean: the red flag checks (Asian, SPAC, bankruptcy, volume) - a red one makes the badge red
// Usage: homework.php?symbol=KAPA
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: http://localhost');     // only the screener on your PC may read the answer

$symbol = strtoupper(trim(isset($_GET['symbol']) ? $_GET['symbol'] : ''));
if (!preg_match('/^[A-Z0-9.]{1,10}$/', $symbol)) {
    echo json_encode(array('ok' => false, 'error' => 'bad symbol'));
    exit;
}

$exchange = strtolower(trim(isset($_GET['exchange']) ? $_GET['exchange'] : ''));   // "nasdaq" or "nyse" - the screener's table

define('NEWS_FUNCTIONS_ONLY', true);             // proxy_sec_xml.php: load the functions, don't build its page
ob_start();                                      // the news code can print warnings - keep them out of the answer
require_once(__DIR__ . '/proxy_sec_xml.php');    // also sets $yesterdayDays
require_once(__DIR__ . '/sec-cik.php');          // getCikFromSec() - same CIK lookup as newslookup
require_once(__DIR__ . '/yahoo-news.php');       // yahooNewsStatus()
require_once(__DIR__ . '/seeking-alpha-news.php');   // seekingAlphaNewsStatus()
require_once(__DIR__ . '/asian-check.php');      // asianHomeworkStatus()
define('SPAC_FUNCTIONS_ONLY', true);             // spac-check.php: load the functions, don't print its page
require_once(__DIR__ . '/spac-check.php');       // spacHomeworkStatus()
require_once(__DIR__ . '/bankruptcy-check.php'); // bankruptcyHomeworkStatus()
require_once(__DIR__ . '/volume-check.php');     // volumeHomeworkStatus() - E*TRADE quote

$sources = array();
// sources in order - stop at the first one that says news or ? (only a clean run can turn green)
// fastest first (measured Dec 2026: Seeking Alpha ~100 ms, Yahoo ~330, SEC ~350, StreetInsider ~430 when not cached)
// StreetInsider last also means it's fetched less often - easier on its per-ticker rate limit
$checks = array(
    'seekingalpha'  => 'seekingAlphaNewsStatus',
    'yahoo'         => 'yahooNewsStatus',
    'sec'           => 'secNewsStatus',
    'streetinsider' => 'streetInsiderNewsStatus',
);
foreach ($checks as $name => $check) {
    $started = microtime(true);
    $sources[$name] = $check($symbol, $yesterdayDays);
    $sources[$name]['ms'] = (int) round((microtime(true) - $started) * 1000);   // how long this source took
    if ($sources[$name]['status'] !== 'no_news') break;      // news or ? - the answer can't turn green any more, stop here
}

// overall answer: any source with news -> news; otherwise any source that failed -> unknown (check by hand)
$overall = 'no_news';
foreach ($sources as $s) {
    if ($s['status'] === 'news')    { $overall = 'news'; break; }
    if ($s['status'] === 'unknown') { $overall = 'unknown'; }
}

// sources not built yet - until every source is in, never answer no_news (the screener would show a green you can't trust)
$notCheckedYet = array();                        // every news source is in - no_news is allowed now
if ($overall === 'no_news' && count($notCheckedYet)) $overall = 'unknown';

// red flag checks - only for stocks that would otherwise go green (news or ? get looked up by hand anyway)
// red -> the badge is red; can't finish -> ? (never green unless every check passed)
$redChecks = array();
$redLabel = null;
if ($overall === 'no_news') {
    $redList = array(
        'asian' => 'asianHomeworkStatus',
        'spac'  => 'spacHomeworkStatus',
        'bankruptcy' => 'bankruptcyHomeworkStatus',
        'volume'     => 'volumeHomeworkStatus',
    );
    foreach ($redList as $name => $check) {
        $started = microtime(true);
        $redChecks[$name] = $check($symbol, $exchange);       // only the bankruptcy check uses the exchange
        $redChecks[$name]['ms'] = (int) round((microtime(true) - $started) * 1000);
        if ($redChecks[$name]['status'] === 'red')     { $overall = 'red'; $redLabel = $redChecks[$name]['label']; break; }
        if ($redChecks[$name]['status'] === 'unknown') { $overall = 'unknown'; break; }
    }
}

$noise = trim(ob_get_clean());

echo json_encode(array(
    'ok'             => true,
    'symbol'         => $symbol,
    'yesterday_days' => $yesterdayDays,
    'news'           => $overall,              // news / no_news / unknown / red
    'red_label'      => $redLabel,             // e.g. "ASIAN" when news is red
    'sources'        => $sources,
    'red_checks'     => $redChecks,
    'warnings'       => ($noise === '') ? null : substr(strip_tags($noise), 0, 500),
    'not_checked_yet' => $notCheckedYet,
));