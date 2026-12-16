<?php
// getCikFromSec($symbol) - ticker -> 10-digit CIK, from SEC's company_tickers.json (cached for a day).
// Shared: proxy.php (newslookup) and homework.php (screener homework) both load this file.

function getCikFromSec($symbol) {
    $cacheFile = '/var/www/html/newslookup/cache/company_tickers.json';
    $cacheMaxAge = 86400;
    $data = null;

    // Use the cache only if it exists and is fresh
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) <= $cacheMaxAge) {
        $data = json_decode(file_get_contents($cacheFile), true);
    }

    // No usable cache -> fetch fresh from SEC
    if (empty($data)) {
        $ch = curl_init('https://www.sec.gov/files/company_tickers.json');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['User-Agent: Brent Heigold brent@heigoldinvestments.com']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            return null; // fetch itself failed, nothing to work with
        }

        $data = json_decode($response, true); // use it directly, don't round-trip through the file

        @file_put_contents($cacheFile, $response); // best-effort save for next time; ignored if it fails
    }

    if (empty($data)) {
        return null;
    }

    foreach ($data as $entry) {
        if (strcasecmp($entry['ticker'], $symbol) === 0) {
            return str_pad($entry['cik_str'], 10, '0', STR_PAD_LEFT);
        }
    }
    return null;
}