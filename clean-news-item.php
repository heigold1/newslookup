<?php
// cleanNewsItem() - shared by proxy.php (Yahoo + Seeking Alpha for the Claude dump) and seeking-alpha-news.php.
// Builds one untouched news item for the Claude dump:
// original title + link, and the time converted properly to New York time (handles daylight saving).
function cleanNewsItem($source, $title, $link, $pubDate)
{
    $item = array(
        'source'       => $source,
        'title'        => trim((string) $title),
        'link'         => trim((string) $link),
        'pub_date_raw' => trim((string) $pubDate),   // exactly as the RSS feed sent it (GMT)
        'date_et'      => '',
        'time_et'      => ''
    );
    try {
        $dt = new DateTime($item['pub_date_raw']);
        $dt->setTimezone(new DateTimeZone('America/New_York'));
        $item['date_et'] = $dt->format('D, d M Y');    // e.g. "Fri, 13 Nov 2026"
        $item['time_et'] = $dt->format('g:i A T');     // e.g. "8:09 PM EST"
    } catch (Exception $e) {
        // leave date/time blank if the feed's date can't be read
    }
    return $item;
}