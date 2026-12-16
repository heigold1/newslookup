<?php
// Chapter 11 / bankruptcy check for the screener homework - NYSE / AMEX stocks only.
// Server copy of newslookup's runBankruptcyCheck (js/mainscript.js): same words, same 30 days, 8-K item 1.03 = bankruptcy.
// Headlines only: newslookup's page also reads the new articles' full text and the company's press releases.
// Reads the headlines the four news checks already fetched (homework.php runs this only after all four came back clean).

const BANKRUPTCY_NEWS_DAYS = 30;
const BANKRUPTCY_RE = '/\b(chapter\s*(?:7|11|15)\b|bankrupt(?:cy|cies)?\b|insolven(?:t|cy)\b|receivership\b|debtor[- ]in[- ]possession\b|restructuring support agreement\b)/i';

// 'red' (with 'label' and 'why'), 'ok', or 'unknown' (check by hand)
function bankruptcyHomeworkStatus($symbol, $exchange = '')
{
    if ($exchange === 'nasdaq') {
        return array('status' => 'ok', 'why' => 'Nasdaq - not checked (NYSE/AMEX only, same as newslookup)');
    }
    if ($exchange !== 'nyse') {
        return array('status' => 'unknown', 'why' => 'the screener did not say which exchange - reload the screener');
    }

    // every headline the news checks fetched: [source, unix time, title, link]
    $items = array();
    foreach ((array) (isset($GLOBALS['saHomeworkHeadlines']) ? $GLOBALS['saHomeworkHeadlines'] : array()) as $n) {
        $items[] = array('Seeking Alpha', strtotime(isset($n['pub_date_raw']) ? $n['pub_date_raw'] : ''), isset($n['title']) ? $n['title'] : '', isset($n['link']) ? $n['link'] : '');
    }
    foreach ((array) (isset($GLOBALS['yahooHomeworkHeadlines']) ? $GLOBALS['yahooHomeworkHeadlines'] : array()) as $n) {
        $items[] = array('Yahoo', strtotime(isset($n['pub_date']) ? $n['pub_date'] : ''), isset($n['title']) ? $n['title'] : '', isset($n['link']) ? $n['link'] : '');
    }
    foreach ((array) (isset($GLOBALS['streetInsiderClean']) ? $GLOBALS['streetInsiderClean'] : array()) as $n) {
        $items[] = array('StreetInsider', isset($n['epoch']) ? (int) $n['epoch'] : 0, isset($n['title']) ? $n['title'] : '', isset($n['link']) ? $n['link'] : '');
    }
    $sec = isset($GLOBALS['secFilingsClean']['filings']) ? $GLOBALS['secFilingsClean']['filings'] : array();
    foreach ((array) $sec as $f) {
        $title = 'Form ' . $f['form'] . (trim((string) $f['items']) !== '' ? ' (items ' . $f['items'] . ')' : '');
        $items[] = array('SEC', isset($f['epoch']) ? (int) $f['epoch'] : 0, $title, isset($f['link']) ? $f['link'] : '');
    }
    usort($items, function ($a, $b) { return $b[1] - $a[1]; });          // newest first

    $since = time() - BANKRUPTCY_NEWS_DAYS * 86400;
    $ny = new DateTimeZone('America/New_York');
    $checked = 0;
    $hits = array();
    foreach ($items as $it) {
        list($src, $t, $title, $link) = $it;
        if (!$t || $t < $since) continue;                                 // last 30 days only
        $checked++;
        $when = (new DateTime('@' . $t))->setTimezone($ny)->format('M j');
        if ($src === 'SEC' && preg_match('/\b1\.03\b/', $title)) {         // 8-K item 1.03 = Bankruptcy or Receivership
            $hits[] = "SEC $when: $title - item 1.03 = BANKRUPTCY OR RECEIVERSHIP";
        } elseif (preg_match(BANKRUPTCY_RE, $title)) {
            $hits[] = "$src $when: " . trim(preg_replace('/\s+/', ' ', $title));
        }
    }

    if (count($hits)) {
        $shown = array_slice($hits, 0, 2);                                 // just the 2 most recent, like the page
        $more = count($hits) > 2 ? ' (+' . (count($hits) - 2) . ' more)' : '';
        return array('status' => 'red', 'label' => 'CH 11', 'why' => 'CHAPTER 11 / BANKRUPTCY NEWS ON A NYSE/AMEX STOCK: ' . implode(' | ', $shown) . $more);
    }
    return array('status' => 'ok', 'why' => 'no bankruptcy words in ' . $checked . ' headlines/filings from the last ' . BANKRUPTCY_NEWS_DAYS . ' days');
}