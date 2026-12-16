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



// The Asian-stock rule - the same one that turns newslookup's CEO box red.
// $profile = one row of yahoo-finance-company-profile.py's answer (ceo, otherExecutives, country, city, description)
// $cik     = the company's CIK, or "NOT_FOUND" (then only Yahoo's officer list is checked)
// Red if: an officer/director has an Asian-pattern surname, OR the description names an Asian country, OR the country/city is Asian.
function asianStockCheck($profile, $cik)
{
    $honorifics = array('Mr.', 'Ms.', 'Mrs.', 'Dr.', 'Prof.');
    $country = $profile['country'];
    $city = $profile['city'];
    $description = $profile['description'];
    $ceo = $profile['ceo'];
    $ceoRaw = $profile['ceo'];
    $otherExecutives = $profile['otherExecutives'];

    // ---- MERGE Yahoo officers + SEC insider filings (feeds the Asian surname check) ----
    // Yahoo covers foreign issuers (exempt from SEC Form 3/4); SEC adds directors & 10% owners Yahoo misses.
    $officersSource = 'yahoo';
    if (!is_array($otherExecutives)) {
        $otherExecutives = array();
    }
    if (!empty($cik) && $cik !== 'NOT_FOUND') {
        $secInsiders = getSecInsiders($cik);

        // same person in either order: "Mr. Gerald T. Proehl" == "Proehl Gerald T"
        // same person despite order, spacing or degrees: "KangJyh Lee Ph.D." == "Lee Kang Jyh"
        // same person with a short first name: "Douglas W. Samuelson" == "Samuelson Doug"
        $nameTokens = function ($n) {
            $t = preg_split('/[^a-z]+/', strtolower($n), -1, PREG_SPLIT_NO_EMPTY);
            return array_values(array_filter($t, function ($w) {
                return strlen($w) > 1 && !in_array($w, array('mr', 'mrs', 'ms', 'dr', 'prof', 'jr', 'sr', 'ii', 'iii', 'iv',
                                                              'phd', 'ph', 'md', 'jd', 'cpa', 'cfa', 'mba', 'esq'));
            }));
        };
        $letterKey = function ($t) {
            $letters = str_split(implode('', $t));
            sort($letters);
            return implode('', $letters);
        };
        $sameName = function ($a, $b) use ($letterKey) {          // $a, $b = token arrays from $nameTokens
            if ($letterKey($a) === $letterKey($b)) return true;
            foreach ($a as $i => $x) {
                foreach ($b as $j => $y) {
                    if ($x !== $y || strlen($x) < 3) continue;    // a shared surname...
                    foreach ($a as $i2 => $x2) {
                        foreach ($b as $j2 => $y2) {
                            if ($i2 === $i || $j2 === $j) continue;
                            $short = (strlen($x2) <= strlen($y2)) ? $x2 : $y2;
                            $long  = ($short === $x2) ? $y2 : $x2;
                            if (strlen($short) >= 3 && strpos($long, $short) === 0) return true;   // ...plus Doug/Douglas
                        }
                    }
                }
            }
            return false;
        };
        $seen = array();                                          // token arrays of everyone already listed
        foreach ($otherExecutives as $exec) {
            if (!empty($exec['name'])) {
                $seen[] = $nameTokens($exec['name']);
            }
        }

        $secAdded = 0;
        foreach ($secInsiders as $ins) {
            // CEO: Yahoo first (nicer name order), SEC only if Yahoo had none
            if (empty($ceoRaw) && preg_match('/\b(CEO|chief executive)/i', $ins['role'])) {
                $ceoRaw = $ins['name'];
                $ceo    = $ins['name'];
            }
            $t = $nameTokens($ins['name']);
            if (!$t) continue;
            $dup = false;
            foreach ($seen as $s) { if ($sameName($t, $s)) { $dup = true; break; } }
            if ($dup) continue;                                   // already on Yahoo's list
            $seen[] = $t;
            $otherExecutives[] = array('title' => $ins['role'], 'name' => $ins['name']);
            $secAdded++;
        }

        if ($secAdded > 0) {
            $officersSource = (count($otherExecutives) > $secAdded) ? 'yahoo+sec' : 'sec';
        }
    }

    $chineseCityArray = "/\b(china|japan|singapore|taiwan|malaysia|korea|hong kong)\b/i";

    $allNames = [];
    if (!empty($ceoRaw)) {
      $allNames[] = removeHonorifics($ceoRaw, $honorifics);
    }

    foreach ($otherExecutives as $exec) {
      if (!empty($exec['name'])) {
      $allNames[] = removeHonorifics($exec['name'], $honorifics);
      }
    }

    $concatenatedNames = implode(' ', $allNames);

    preg_match_all($chineseCityArray, $description, $matches);

    $chineseSurnames = ["Li", "Wang", "Zhang", "Liu", "Chen", "Yang", "Huang", "Zhao", "Wu", "Zhou", "Xu", "Sun", "Ma", "Hu", "Gao", "Lin", "He", "Guo", "Luo", "Deng", "Long", "Kwan", "Yau", "Ho", "Tsu", "Qian", "Jie", "Tuo", "Ze", "Dongye", "Dao", "Du", "Zhi", "Xu", "Di", "Bo", "Du", "Duan", "Gao", "Cai", "Xiyong", "Hou", "Xiao", "Sui", "Ming", "Mei", "Phua", "Wing", "Fung", "Siu", "Lu", "Pun", "Ping", "Xiaoyan", "Mi", "Jin", "Chow", "Ching", "Chang", "Chan", "Kim", "Ly", "Zhai", "Yin", "Yan", "You", "Jiulong", "Yu", "Ngan", "Cheng", "Wong", "Hang", "Song", "Jinghua", "Xykis", "Zhaoying", "Lim", "Woon", "Ngee", "Tan", "Wook", "Suk", "Lee", "Kau", "Hwang", "Kan", "Teh", "Lau", "Tak", "Kee", "Chooi", "Phing", "Wai", "Jang", "Chai", "Zhamu", "Fang", "Teo", "Cheong", "Jia", "Jin", "Yee", "Won", "Hiew", "Gan", "Yong", "Sheng", "Tan", "Chuang", "Tang", "Gu", "Shao-Lee", "Chiao-Chieh", "Yinying", "Feng", "Ouyang", "Qi", "Zhu", "Shi", "Jiang", "Wei", "Tian", "Dong", "Liang", "Xie", "Cao", "Zeng", "Peng", "Shen", "Yuan", "Qin", "Xue", "Tao", "Ren", "Kong", "Mao", "Hao", "Leung", "Tsang", "Yip", "Kwok", "Cheung", "Ng", "Lam", "Chu", "Tse", "Fong", "Kwong", "Nguyen", "Tran", "Pham", "Liao", "Park", "Choi", "Kang", "Yoon", "Cho", "Shin", "Kwon", "Hsu", "Bae", "Tsai", "Hsieh", "Hsiao", "Chiu", "Kuo", "Lai", "Chou","Han", "Oh", "Seo", "Jung", "Ji"];

    $surnamePattern = "/\b(" . implode("|", $chineseSurnames) . ")\b/i";

    $ceoHasChineseSurname = preg_match($surnamePattern, $concatenatedNames);
    $descriptionContainsAsianCountry = preg_match($chineseCityArray, $description);

    // ---- Asian-stock check as DATA for the Claude dump ----
    $asianMatchedNames = array();
    foreach (array_unique($allNames) as $oneName) {
        if (preg_match($surnamePattern, $oneName)) {
            $asianMatchedNames[] = $oneName;
        }
    }
    $asianCheck = array(
        'country'               => trim($country . ' (' . $city . ')'),
        'country_is_asian'      => (bool) preg_match($chineseCityArray, $country . ' ' . $city),
        'description_countries' => array_values(array_unique(array_map('strtolower', $matches[0]))),
        'executives_checked'    => count(array_unique($allNames)),
        'executives_matched'    => $asianMatchedNames,  // surname match only - can include Western names like "Lee" or "Kim"
        'officers_source'       => $officersSource,     // 'yahoo', 'sec' or 'yahoo+sec'
        'executives_list'       => array_values(array_map(function ($e) {   // every officer/director checked, with title
            return trim(($e['name'] ?? '') . (!empty($e['title']) ? ' (' . $e['title'] . ')' : ''));
        }, $otherExecutives))
    );

    if ($ceoHasChineseSurname || $descriptionContainsAsianCountry || $asianCheck['country_is_asian']) {
        $asianCheck['ceo_box_red'] = true;              // tells the page to add an Asian red flag too
    }

    return array(
        'check'           => $asianCheck,              // the data for the Claude dump ('ceo_box_red' = red)
        'ceo'             => $ceo,
        'ceo_raw'         => $ceoRaw,                  // Yahoo's CEO, or the SEC's if Yahoo had none
        'executives'      => $otherExecutives,         // Yahoo officers + SEC insiders, deduped
        'all_names'       => $allNames,                // every name checked (CEO first), honorifics removed
        'matched_names'   => $asianMatchedNames,
        'surnames'        => $chineseSurnames,
        'country_pattern' => $chineseCityArray,
    );
}



// The Asian check's answer for the screener homework: 'red' (with 'label' and 'why'), 'ok', or 'unknown' (check by hand).
// Same Yahoo company profile and CIK lookup as newslookup's CEO box, then the same rule (asianStockCheck above).
function asianHomeworkStatus($symbol)
{
    $venv_python = '/var/www/html/newslookup/venv/bin/python3';
    $profileJson = shell_exec(escapeshellcmd($venv_python . ' ./pythonscrape/yahoo-finance-company-profile.py ' . $symbol));
    $profile = json_decode((string) $profileJson, true);
    if (empty($profile[0]) || !is_array($profile[0])) {
        return array('status' => 'unknown', 'why' => 'Yahoo company profile failed');
    }
    $profile = $profile[0];

    $cik = !empty($profile['cik']) ? $profile['cik'] : getCikFromSec($symbol);      // same order as newslookup: Yahoo's CIK, then SEC's list
    if (empty($cik)) $cik = 'NOT_FOUND';

    $ac = asianStockCheck($profile, $cik);
    $c = $ac['check'];
    if (!empty($c['ceo_box_red'])) {
        $why = array();
        if ($c['country_is_asian'])             $why[] = 'country: ' . $c['country'];
        if (count($c['description_countries'])) $why[] = 'description mentions: ' . implode(', ', $c['description_countries']);
        if (count($c['executives_matched']))    $why[] = 'surnames: ' . implode(', ', $c['executives_matched']);
        return array('status' => 'red', 'label' => 'ASIAN', 'why' => implode(' | ', $why));
    }
    if (!$c['executives_checked']) {                            // no CEO or officers to check - newslookup shows "CEO - NULL - CHECK E*TRADE"
        return array('status' => 'unknown', 'why' => 'no officers/directors found to check');
    }
    return array('status' => 'ok', 'why' => $c['executives_checked'] . ' officers/directors checked, ' . $c['country']);
}