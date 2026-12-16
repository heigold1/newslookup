<?php
// Asian-stock check - shared by proxy.php (the red CEO box) and homework.php (the screener's red ASIAN badge).
// ---- Officers & directors from SEC insider filings (Form 3/4/5) ----
// Used when Yahoo has no officer list. Returns [['name','role','date'], ...] for PEOPLE
// who filed in the last $maxYears years (companies/funds like "Proehl Investment Ventures LLC" are skipped).
function getSecInsiders($cik, $maxYears = 3) {
    $cik = str_pad(preg_replace('/\D/', '', (string) $cik), 10, '0', STR_PAD_LEFT);
    if ((int) $cik === 0) {
        return array();
    }

    $ch = curl_init('https://www.sec.gov/cgi-bin/own-disp?action=getissuer&CIK=' . $cik);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['User-Agent: Brent Heigold brent@heigoldinvestments.com']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $html = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($html === false || $httpCode !== 200) {
        return array();
    }

    // <tr><td><a href="...getowner...">NAME</a></td> <td>owner CIK</td> <td>YYYY-MM-DD</td> <td>ROLE</td>
    preg_match_all(
        '#<tr><td[^>]*><a href="/cgi-bin/own-disp\?action=getowner[^"]*">([^<]+)</a></td>\s*<td>.*?</td>\s*<td>(\d{4}-\d{2}-\d{2})</td>\s*<td>([^<]*)</td>#i',
        $html, $rows, PREG_SET_ORDER
    );

    $cutoff        = date('Y-m-d', strtotime('-' . $maxYears . ' years'));
    $entityPattern = '/\b(LLC|INC|CORP|CORPORATION|LTD|LIMITED|LP|L\.P|FUND|TRUST|CAPITAL|PARTNERS|HOLDINGS|VENTURES|MANAGEMENT|GROUP|ADVISORS|BANK)\b/i';

    $insiders = array();
    foreach ($rows as $r) {
        $name = trim(html_entity_decode($r[1], ENT_QUOTES));
        $role = trim(html_entity_decode($r[3], ENT_QUOTES));
        if ($r[2] < $cutoff) continue;                    // left the company years ago
        if (preg_match($entityPattern, $name)) continue;  // a company/fund, not a person
        $insiders[] = array(
            'name' => ucwords(strtolower($name), " -"),   // "PROEHL GERALD T" -> "Proehl Gerald T" (SEC puts last name first)
            'role' => $role,
            'date' => $r[2]
        );
    }
    return $insiders;
}

// Helper function to remove honorifics
function removeHonorifics($name, $honorifics) {
    foreach ($honorifics as $title) {
        // Remove the title if it exists at the start of the name
        if (stripos($name, $title) === 0) {
            $name = trim(substr($name, strlen($title)));
        }
    }
    // Remove degrees/suffixes at the END: "KangJyh Lee Ph.D." -> "KangJyh Lee", "Mary Kim, CPA, MBA" -> "Mary Kim"
    $name = preg_replace('/(?:,?\s+(?:Ph\.?\s?D\.?|M\.?D\.?|J\.?D\.?|CPA|CFA|MBA|Esq\.?|Jr\.?|Sr\.?|II|III|IV))+\s*$/i', '', $name);
    return trim($name);
}