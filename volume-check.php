<?php
// Volume check for the screener homework: today's volume can't be higher than the previous day's.
// From E*TRADE's quote (totalVolume vs previousDayVolume - both in shares), same E*TRADE login as yesterday_close.php.
// E*TRADE now and then sends previousDayVolume = 0: it's asked up to 3 times, then the previous day's volume comes
// from Marketstack instead (marketstack-api-historical-data.php, same as the newslookup page uses).
// A red answer (VOL UP) means don't click the BUY badge. If nothing can answer (expired token...) -> ? (check by hand).
require_once(__DIR__ . '/Samples/config.php');
require_once(__DIR__ . '/Common/Common.php');
require_once(__DIR__ . '/OAuth/etOAuth.class.php');
require_once(__DIR__ . '/Market/MarketClient.class.php');

if (!defined('VOLUME_MARKETSTACK_URL')) {
    define('VOLUME_MARKETSTACK_URL', 'http://localhost/newslookup/marketstack-api-historical-data.php');
}

// The last trading day's volume from Marketstack, or null if it doesn't have that day (yet).
function volumePrevFromMarketstack($symbol)
{
    $ctx = stream_context_create(array('http' => array('timeout' => 10)));
    $raw = @file_get_contents(VOLUME_MARKETSTACK_URL . '?symbol=' . urlencode($symbol), false, $ctx);
    $ms = $raw ? json_decode($raw, true) : null;
    if (!is_array($ms) || empty($ms['yest_volume']) || empty($ms['ohlc'][0]['x'])) return null;

    // only if its newest bar really is the last trading day (Marketstack can be a day behind)
    $daysBack = isset($GLOBALS['yesterdayDays']) ? (int) $GLOBALS['yesterdayDays'] : 1;
    $lastTradingDay = date('Y-m-d', strtotime('-' . $daysBack . ' days'));
    if (gmdate('Y-m-d', (int) ($ms['ohlc'][0]['x'] / 1000)) !== $lastTradingDay) return null;
    return (float) $ms['yest_volume'];
}

// 'red' (with 'label' and 'why'), 'ok', or 'unknown' (check by hand)
function volumeHomeworkStatus($symbol, $exchange = '')
{
    try {
        $ini = @parse_ini_file(__DIR__ . '/etrade.ini', true);
        if ($ini === false) {
            return array('status' => 'unknown', 'why' => 'etrade.ini not found - volume not checked');
        }
        $consumer = new etOAuthConsumer($ini['OAuth']['oauth_consumer_key'], $ini['OAuth']['consumer_secret']);
        $consumer->oauth_token        = $ini['OAuth']['oauth_token'];
        $consumer->oauth_token_secret = $ini['OAuth']['oauth_token_secret'];
        $client = new MarketClient($consumer);

        $params = new getQuoteParams();
        $params->__set('symbolList', array($symbol));
        $params->__set('afterhourFlag', true);
        $params->__set('detailFlag', 'All');
    } catch (Throwable $e) {
        return array('status' => 'unknown', 'why' => 'E*TRADE setup failed - ' . substr(trim((string) $e->getMessage()), 0, 120));
    }

    // ask E*TRADE up to 3 times, 1 second apart, until it sends both volumes
    $all = null;
    $why = '';
    for ($try = 1; $try <= 3; $try++) {
        try {
            $xml = @simplexml_load_string($client->getQuote($params));
        } catch (Throwable $e) {                                  // expired token etc. - asking again won't help
            $msg = method_exists($e, 'getErrorMessage') ? $e->getErrorMessage() : $e->getMessage();
            $msg = trim((string) $msg);
            if (preg_match('/oauth_problem=(\w+)/', $msg, $m)) $msg = 'oauth_problem=' . $m[1];   // e.g. token_expired
            return array('status' => 'unknown', 'why' => 'E*TRADE quote failed - ' . substr(strtok($msg, "\r\n"), 0, 120));
        }
        $all = ($xml && isset($xml->QuoteData->All)) ? $xml->QuoteData->All : null;
        if (!$all || trim((string) $all->totalVolume) === '' || trim((string) $all->previousDayVolume) === '') {
            $why = 'E*TRADE sent no volume numbers (asked 3 times)';
            $all = null;
        } elseif ((float) $all->previousDayVolume <= 0) {
            $why = 'E*TRADE said the previous day had no volume (asked 3 times)';
        } else {
            $why = '';
            break;                                                // good numbers
        }
        if ($try < 3) sleep(1);
    }
    if (!$all) {                                                  // no "today" - nothing to compare
        return array('status' => 'unknown', 'why' => $why);
    }

    $today  = (float) $all->totalVolume;
    $prev   = (float) $all->previousDayVolume;
    $source = '';
    if ($prev <= 0) {                                             // E*TRADE kept saying 0 - try Marketstack for the previous day
        $msPrev = volumePrevFromMarketstack($symbol);
        if ($msPrev === null || $msPrev <= 0) {
            return array('status' => 'unknown', 'why' => $why . ', and Marketstack has no volume for the last trading day either');
        }
        $prev   = $msPrev;
        $source = ' (previous day from Marketstack - E*TRADE said 0)';
    }

    $line = 'today ' . number_format($today) . ($today > $prev ? ' > ' : ' <= ') . 'previous day ' . number_format($prev) . $source;
    if ($today > $prev) {
        return array('status' => 'red', 'label' => 'VOL UP', 'why' => 'VOLUME UP: ' . $line . ' - don\'t buy');
    }
    return array('status' => 'ok', 'why' => $line);
}