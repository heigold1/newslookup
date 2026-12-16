<?php
// spac-check.php?symbol=XYZ
// Did this company go public through a SPAC merger (a "de-SPAC")? Uses SEC EDGAR only:
//   1) a FORMER NAME like "Athena Technology Acquisition Corp. II"   (strongest signal)
//   2) SPAC-style UNITS ticker on the same company, e.g. ATEKU next to ATEK
//   3) industry code 6770 "Blank Checks" (= still a SPAC shell)
//   plus, as supporting detail: merger filings (S-4, F-4, 425, DEFM14A) and warrant tickers (e.g. AGXIW).
// Returns JSON: { ok, symbol, cik, is_spac, days_ago, former_name, renamed, signals, unit_tickers, warrants, merger_forms, sic, sic_desc, error }
// Built after AGXI (Dec 9 2026): renamed from Athena Technology Acquisition Corp. II on 2026-12-02 - a loss.

if (!defined('SPAC_FUNCTIONS_ONLY')) {          // the page itself - homework.php loads this file only for spacCheck()
    header('Content-Type: application/json');
    date_default_timezone_set('America/New_York');
}

const SPAC_SEC_UA        = 'User-Agent: Brent Heigold brent@heigoldinvestments.com';   // same as proxy.php - SEC requires contact info
const SPAC_FORMS_DAYS    = 730;     // count merger filings from the last 2 years
const SPAC_SUBS_CACHE    = 21600;   // cache each company's SEC record for 6 hours
const SPAC_TICKERS_CACHE = 86400;   // cache SEC's ticker list for a day (same file proxy.php uses)

function spac_get($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_ENCODING       => '',
        CURLOPT_HTTPHEADER     => [SPAC_SEC_UA],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code != 200) {
        throw new Exception("SEC download failed (HTTP $code): $url");
    }
    return $body;
}

// fresh cached copy if we have one, otherwise download (and fall back to an older copy if SEC is down)
function spac_cached_json($file, $maxAge, $url) {
    if (file_exists($file) && time() - filemtime($file) < $maxAge) {
        $d = json_decode(file_get_contents($file), true);
        if (!empty($d)) return $d;
    }
    try {
        $body = spac_get($url);
        $d = json_decode($body, true);
        if (empty($d)) throw new Exception("SEC sent back something that isn't JSON: $url");
        @file_put_contents($file, $body);
        return $d;
    } catch (Exception $e) {
        if (file_exists($file)) {
            $d = json_decode(file_get_contents($file), true);
            if (!empty($d)) return $d;
        }
        throw $e;
    }
}

// The SPAC check itself - used by this page (newslookup's SPAC modal) and by homework.php (the screener's red SPAC badge).
// Returns the same answer the page always sent back (see the top of this file).
function spacCheck($symbol)
{
    $out = ['ok' => false, 'symbol' => null, 'cik' => null, 'is_spac' => false, 'days_ago' => null,
            'former_name' => null, 'renamed' => null, 'signals' => [], 'unit_tickers' => [], 'warrants' => [],
            'merger_forms' => [], 'sic' => null, 'sic_desc' => null, 'error' => null];
    $ny = new DateTimeZone('America/New_York');       // dates in New York time, whoever loads this file

    try {
        $symbol = strtoupper(trim((string) $symbol));
        if (!preg_match('/^[A-Z][A-Z.\-]{0,9}$/', $symbol)) throw new Exception("bad symbol");
        $out['symbol'] = $symbol;

        // ---- 1. symbol -> CIK, and every ticker SEC knows (to spot warrants like AGXIW) ----
        @mkdir(__DIR__ . '/cache');
        $tickers = spac_cached_json(__DIR__ . '/cache/company_tickers.json', SPAC_TICKERS_CACHE,
                                    'https://www.sec.gov/files/company_tickers.json');
        $allTickers = [];
        $cik = null;
        foreach ($tickers as $t) {
            $allTickers[strtoupper($t['ticker'])] = true;
            if (strcasecmp($t['ticker'], $symbol) === 0) $cik = str_pad($t['cik_str'], 10, '0', STR_PAD_LEFT);
        }
        $base = preg_replace('/[.\-].*$/', '', $symbol);
        foreach ([$base . 'W', $base . '.WS', $base . '-WT', $base . 'WS'] as $w) {
            if (isset($allTickers[$w])) $out['warrants'][] = $w;
        }
        if (!$cik) {                                      // not an SEC filer under this ticker (some foreign stocks) - nothing more to check
            $out['ok'] = true;
            $out['error'] = "no SEC CIK for this ticker";
            return $out;
        }
        $out['cik'] = $cik;

        // ---- 2. the company's SEC record ----
        $sub = spac_cached_json(sys_get_temp_dir() . "/newslookup_spac_$cik.json", SPAC_SUBS_CACHE,
                                "https://data.sec.gov/submissions/CIK$cik.json");
        $out['sic']      = $sub['sic'] ?? null;
        $out['sic_desc'] = $sub['sicDescription'] ?? null;
        $today = new DateTime('today', $ny);

        // former name like "... Acquisition Corp", "... Merger Corp", "... SPAC", "... Blank Check", or "... Corp IV" (SPAC series)
        $spacName = '/\bacquisition\b|\bmerger\s+corp|\bspac\b|blank\s+check|\bcorp(?:oration)?\.?,?\s+(?:I|II|III|IV|V|VI|VII|VIII|IX|X)\b/i';
        foreach (($sub['formerNames'] ?? []) as $fn) {
            if (!preg_match($spacName, $fn['name'] ?? '')) continue;
            $to = substr($fn['to'] ?? '', 0, 10);
            if ($out['renamed'] === null || $to > $out['renamed']) {    // keep the most recent SPAC name
                $out['former_name'] = $fn['name'];
                $out['renamed']     = $to ?: null;
            }
        }
        if ($out['former_name']) {
            $out['signals'][] = 'former SPAC name';
            if ($out['renamed']) {
                $out['days_ago'] = (int) (new DateTime($out['renamed'], $ny))->diff($today)->format('%r%a');
            }
        }

        // units: a ticker ending in U whose base ticker is also on this company (ATEKU next to ATEK)
        $coTickers = array_map('strtoupper', $sub['tickers'] ?? []);
        foreach ($coTickers as $t) {
            if (strlen($t) >= 4 && substr($t, -1) === 'U' && in_array(substr($t, 0, -1), $coTickers)) $out['unit_tickers'][] = $t;
        }
        if ($out['unit_tickers']) $out['signals'][] = 'SPAC units ticker';
        foreach ($coTickers as $t) {                       // old warrant tickers on the same company (ATEKW)
            if ($t !== $symbol && preg_match('/^[A-Z]{3,5}W$/', $t) && in_array(substr($t, 0, -1), $coTickers)
                && !in_array($t, $out['warrants'])) $out['warrants'][] = $t;
        }

        if ((string) $out['sic'] === '6770') $out['signals'][] = 'industry code 6770 Blank Checks';

        // merger filings in the last 2 years (supporting detail only - normal mergers file these too)
        $r = $sub['filings']['recent'] ?? [];
        $since = (clone $today)->modify('-' . SPAC_FORMS_DAYS . ' days')->format('Y-m-d');
        foreach (($r['form'] ?? []) as $i => $form) {
            if (($r['filingDate'][$i] ?? '') < $since) continue;
            $f = preg_replace('#/A$#', '', $form);
            if (in_array($f, ['S-4', 'F-4', '425', 'DEFM14A'])) {
                $out['merger_forms'][$f] = ($out['merger_forms'][$f] ?? 0) + 1;
            }
        }

        $out['is_spac'] = count($out['signals']) > 0;
        $out['ok'] = true;
    } catch (Exception $e) {
        $out['error'] = $e->getMessage();
    }
    return $out;
}

if (!defined('SPAC_FUNCTIONS_ONLY')) {          // the page itself - skipped when homework.php loads this file for spacCheck()
    echo json_encode(spacCheck($_GET['symbol'] ?? ''));
}



// The SPAC check's answer for the screener homework: 'red' (with 'label' and 'why'), 'ok', or 'unknown' (check by hand).
// Same rule as newslookup's pink SPAC box: red unless the SPAC merger is dated more than SPAC_HOMEWORK_DAYS ago
// (so a SPAC shell - units ticker or industry code 6770 - is always red).
const SPAC_HOMEWORK_DAYS = 365;

function spacHomeworkStatus($symbol)
{
    $s = spacCheck($symbol);
    if (!$s['ok']) {
        return array('status' => 'unknown', 'why' => 'SPAC check failed: ' . $s['error']);
    }
    if (!$s['is_spac']) {
        return array('status' => 'ok', 'why' => 'not a SPAC' . ($s['error'] ? ' (' . $s['error'] . ')' : ''));
    }
    if ($s['days_ago'] !== null && $s['days_ago'] > SPAC_HOMEWORK_DAYS) {
        return array('status' => 'ok', 'why' => 'merged out of a SPAC ' . $s['days_ago'] . ' days ago - over ' . SPAC_HOMEWORK_DAYS . ', not counted');
    }

    $why = array();
    if ($s['former_name'])  $why[] = 'formerly "' . $s['former_name'] . '"' . ($s['renamed'] ? ' (renamed ' . $s['renamed'] . ', ' . $s['days_ago'] . ' days ago)' : '');
    if ($s['unit_tickers']) $why[] = 'SPAC units ' . implode(', ', $s['unit_tickers']);
    if (in_array('industry code 6770 Blank Checks', $s['signals'])) $why[] = 'still a blank-check shell (SEC code 6770)';
    if ($s['warrants'])     $why[] = 'warrants ' . implode(', ', $s['warrants']);
    return array('status' => 'red', 'label' => 'SPAC', 'why' => implode(' | ', $why));
}