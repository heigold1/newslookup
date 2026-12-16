<?php
// Yahoo Finance news - shared by proxy.php (newslookup) and homework.php (screener homework).

// Runs scrape-yahoo-finance-rss.py. Returns 'html' = the Yahoo Finance News box, and
// 'clean' = the untouched headlines (each with its own 'recent' answer), or null if the scraper sent none (it failed).
function getYahooNews($symbol, $yesterdayDays)
{
    $venv_python = '/var/www/html/newslookup/venv/bin/python3';
    $command = escapeshellcmd($venv_python . ' ./pythonscrape/scrape-yahoo-finance-rss.py ' . $symbol . ' ' . $yesterdayDays);
    $allNews = shell_exec($command);

    // split off the untouched headlines (for the Claude dump and the homework) before any highlighting
    $clean = null;
    $newsParts = explode("<!--CLEAN_NEWS_JSON-->", (string) $allNews, 2);
    if (isset($newsParts[1])) {
        $decoded = json_decode(trim($newsParts[1]), true);
        if (is_array($decoded)) {
            $clean = $decoded;
        }
    }
    return array('html' => $newsParts[0], 'clean' => $clean);
}

// Yahoo's answer for the screener homework: 'news', 'no_news' or 'unknown' (check by hand).
// Recent = the scraper's own rule (the same one as its colors): today, any day in between,
// or the last trading day only if it came out in the PM. No headlines at all = check by hand.
function yahooNewsStatus($symbol, $yesterdayDays)
{
    $news = getYahooNews($symbol, $yesterdayDays);
    $GLOBALS['yahooHomeworkHeadlines'] = is_array($news['clean']) ? $news['clean'] : array();   // every headline, for the bankruptcy check
    if ($news['clean'] === null) {
        return array('status' => 'unknown', 'items' => array(), 'why' => 'Yahoo feed failed');
    }
    if (!count($news['clean'])) {
        return array('status' => 'unknown', 'items' => array(), 'why' => 'no headlines at all - new listing / SPAC merger?');
    }

    $recent = array();
    foreach ($news['clean'] as $n) {
        if (!array_key_exists('recent', $n)) {                  // old scraper on the server - it doesn't say what's recent
            return array('status' => 'unknown', 'items' => array(), 'why' => 'Yahoo scraper is out of date');
        }
        if (!$n['recent']) continue;
        $title = trim((string) $n['title']);
        if (preg_match('/\bform\s*(4|144|s-8)\b/i', $title)) continue;     // routine filings aren't news
        $dateEt = ''; $timeEt = '';
        try {                                                   // New York time, for the hover text only
            $dt = new DateTime((string) $n['pub_date']);
            $dt->setTimezone(new DateTimeZone('America/New_York'));
            $dateEt = $dt->format('D, d M Y');
            $timeEt = $dt->format('g:i A T');
        } catch (Exception $e) {
        }
        $recent[] = array('date_et' => $dateEt, 'time_et' => $timeEt, 'title' => $title, 'link' => (string) $n['link']);
    }
    if (count($recent)) {
        return array('status' => 'news', 'items' => $recent);
    }
    $out = array('status' => 'no_news', 'items' => array());
    $newestT = 0;                                               // newest headline of any day, for the hover text
    foreach ($news['clean'] as $n) {
        $title = trim((string) $n['title']);
        if (preg_match('/\bform\s*(4|144|s-8)\b/i', $title)) continue;     // routine filings aren't news
        $t = strtotime((string) $n['pub_date']);
        if ($t && $t > $newestT) {
            $newestT = $t;
            $out['newest'] = array('when'  => (new DateTime('@' . $t))->setTimezone(new DateTimeZone('America/New_York'))->format('D M j g:i A'),
                                   'title' => $title);
        }
    }
    return $out;
}