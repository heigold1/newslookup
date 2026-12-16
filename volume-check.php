<?php
// Volume check for the screener homework: today's volume can't be higher than the previous day's.
// From E*TRADE's quote (totalVolume vs previousDayVolume - both in shares), same E*TRADE login as yesterday_close.php.
// A red answer (VOL UP) means don't click the BUY badge. If E*TRADE can't answer (expired token...) -> ? (check by hand).
require_once(__DIR__ . '/Samples/config.php');
require_once(__DIR__ . '/Common/Common.php');
require_once(__DIR__ . '/OAuth/etOAuth.class.php');
require_once(__DIR__ . '/Market/MarketClient.class.php');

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
        $xml = @simplexml_load_string($client->getQuote($params));
    } catch (Throwable $e) {
        $msg = method_exists($e, 'getErrorMessage') ? $e->getErrorMessage() : $e->getMessage();
        $msg = trim((string) $msg);
        if (preg_match('/oauth_problem=(\w+)/', $msg, $m)) $msg = 'oauth_problem=' . $m[1];   // e.g. token_expired
        return array('status' => 'unknown', 'why' => 'E*TRADE quote failed - ' . substr(strtok($msg, "\r\n"), 0, 120));
    }

    $all = ($xml && isset($xml->QuoteData->All)) ? $xml->QuoteData->All : null;
    if (!$all || trim((string) $all->totalVolume) === '' || trim((string) $all->previousDayVolume) === '') {
        return array('status' => 'unknown', 'why' => 'E*TRADE sent no volume numbers (token expired?) - volume not checked');
    }
    $today = (float) $all->totalVolume;
    $prev  = (float) $all->previousDayVolume;
    if ($prev <= 0) {
        return array('status' => 'unknown', 'why' => 'E*TRADE says the previous day had no volume - check by hand');
    }

    $line = 'today ' . number_format($today) . ($today > $prev ? ' > ' : ' <= ') . 'previous day ' . number_format($prev);
    if ($today > $prev) {
        return array('status' => 'red', 'label' => 'VOL UP', 'why' => 'VOLUME UP: ' . $line . ' - don\'t buy');
    }
    return array('status' => 'ok', 'why' => $line);
}