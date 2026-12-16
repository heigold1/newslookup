<?php 

include './Samples/config.php';
require_once './Common/Common.php';               // E*TRADE SDK - for the halt price check in getTradeHalts()
require_once './OAuth/etOAuth.class.php';
require_once './Market/MarketClient.class.php';
require_once("simple_html_dom.php"); 
require_once("country-codes.php");
require_once('red-flag-check.php');
require_once('regex-street-insider.php');          // for tidyRedLabels() - rounded news labels

libxml_use_internal_errors(true);

require_once(__DIR__ . '/yesterday-days.php');     // sets $yesterdayDays

error_reporting(1);
//ini_set('display_errors', 1);

// header('Content-type: text/html');
$symbol=$_GET['symbol'];
$originalSymbol = $_GET['originalSymbol']; 
$host_name=$_GET['host_name'];
$which_website=$_GET['which_website'];
$stockOrFund=$_GET['stockOrFund']; 
$google_keyword_string = $_GET['google_keyword_string'];

fopen("cookies.txt", "w");


$honorifics = ['Mr.', 'Ms.', 'Mrs.', 'Dr.', 'Prof.'];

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


function getYMDTradeDate($daysBack)
{
    $trade_date = "";

    $trade_date = date('Y-m-d', strtotime("-" . $daysBack . " days"));

    return $trade_date;
}

function get_yahoo_trade_date($daysBack)
{
    $trade_date = "";

    $week_day = date('l', strtotime("-" . $daysBack . " days"));
    $week_day = mb_substr($week_day, 0, 3);
    $month_day = date(', d M Y', strtotime("-" . $daysBack . " days"));
    $trade_date = $week_day . $month_day;

    return $trade_date;
}

function get_yahoo_friday_trade_date()
{
    $friday_yahoo_trade_date = "";

    $friday_yahoo_trade_week_day = date('l', strtotime("-3 days"));
    $friday_yahoo_trade_week_day = mb_substr($friday_yahoo_trade_week_day, 0, 3);
    $friday_yahoo_trade_month_day = date(', d M Y', strtotime("-3 days"));
    $friday_yahoo_trade_date = $friday_yahoo_trade_week_day . $friday_yahoo_trade_month_day;

    return $friday_yahoo_trade_date;
}

function get_yahoo_saturday_trade_date()
{
    $saturday_yahoo_trade_date = "";

    $saturday_yahoo_trade_week_day = date('l', strtotime("-2 days"));
    $saturday_yahoo_trade_week_day = mb_substr($saturday_yahoo_trade_week_day, 0, 3);
    $saturday_yahoo_trade_month_day = date(', d M Y', strtotime("-2 days"));
    $saturday_yahoo_trade_date = $saturday_yahoo_trade_week_day . $saturday_yahoo_trade_month_day;

    return $saturday_yahoo_trade_date;
}

function get_yahoo_yesterday_trade_date()
{
    $yesterday_yahoo_trade_date = "";

    $yesterday_yahoo_trade_week_day = date('l', strtotime("-1 days"));
    $yesterday_yahoo_trade_week_day = mb_substr($yesterday_yahoo_trade_week_day, 0, 3);
    $yesterday_yahoo_trade_month_day = date(', d M Y', strtotime("-1 days"));
    $yesterday_yahoo_trade_date = $yesterday_yahoo_trade_week_day . $yesterday_yahoo_trade_month_day;

    return $yesterday_yahoo_trade_date;
}

function get_yahoo_todays_trade_date()
{
    $todays_yahoo_trade_date = "";

    $todays_yahoo_trade_week_day = date('l');
    $todays_yahoo_trade_week_day = mb_substr($todays_yahoo_trade_week_day, 0, 3);
    $todays_yahoo_trade_month_day = date(', d M Y');
    $todays_yahoo_trade_date = $todays_yahoo_trade_week_day . $todays_yahoo_trade_month_day;

    return $todays_yahoo_trade_date;
}






function get_marketwatch_trade_date($daysBack)
{
    $trade_date = "";
    $month = date('M',strtotime("-" . $daysBack . " days"));

    if ($month == ('Mar'))
    {
      $trade_date = "Mar. " . date('d, Y',strtotime("-" . $daysBack . " days"));      
    } 
    else if ($month == ('Apr'))
    {
      $trade_date = "Apr. " . date('d, Y',strtotime("-" . $daysBack . " days"));      
    }
    else if ($month == ('May'))
    {
      $trade_date = "May. " . date('d, Y',strtotime("-" . $daysBack . " days"));      
    }
    else 
    {
      $trade_date = date('M. d, Y',strtotime("-" . $daysBack . " days"));      
    }

    $trade_date = preg_replace('/0([1-9]),/', '$1,', $trade_date);

    return $trade_date;
}




function get_marketwatch_friday_trade_date()
{
    $friday_marketwatch_trade_date = "";
    $month = date('M',strtotime("-3 days"));

    if ($month == ('Mar'))
    {
      $friday_marketwatch_trade_date = "March. " . date('d, Y',strtotime("-3 days"));      
    }
    else if ($month == ('Apr'))
    {
      $friday_marketwatch_trade_date = "Apr. " . date('d, Y',strtotime("-3 days"));      
    }
    else if ($month == ('May'))
    {
      $friday_marketwatch_trade_date = "May. " . date('d, Y',strtotime("-3 days"));      
    }
    else 
    {
      $friday_marketwatch_trade_date = date('M. d, Y',strtotime("-3 days"));      
    }

    $friday_marketwatch_trade_date = preg_replace('/0([1-9]),/', '$1,', $friday_marketwatch_trade_date);

    return $friday_marketwatch_trade_date;
}

function get_marketwatch_saturday_trade_date()
{
    $saturday_marketwatch_trade_date = "";
    $month = date('M',strtotime("-2 days"));

    if ($month == ('Mar'))
    {
      $saturday_marketwatch_trade_date = "March. " . date('d, Y',strtotime("-2 days"));
    }
    else if ($month == ('Apr'))
    {
      $saturday_marketwatch_trade_date = "Apr. " . date('d, Y',strtotime("-2 days"));
    }
    else if ($month == ('May'))
    {
      $saturday_marketwatch_trade_date = "May. " . date('d, Y',strtotime("-2 days"));
    }
    else
    {
      $saturday_marketwatch_trade_date = date('M. d, Y',strtotime("-2 days"));
    }

    $saturday_marketwatch_trade_date = preg_replace('/0([1-9]),/', '$1,', $saturday_marketwatch_trade_date);

    return $saturday_marketwatch_trade_date;
}

function get_marketwatch_yesterday_trade_date()
{
    $yesterday_marketwatch_trade_date = "";
    $month = date('M',strtotime("-1 days"));

    if ($month == ('Mar'))
    {
      $yesterday_marketwatch_trade_date = "March. " . date('d, Y',strtotime("-1 days"));
    }
    else if ($month == ('Apr'))
    {
      $yesterday_marketwatch_trade_date = "Apr. " . date('d, Y',strtotime("-1 days"));
    }
    else if ($month == ('May'))
    {
      $yesterday_marketwatch_trade_date = "May. " . date('d, Y',strtotime("-1 days"));
    }
    else
    {
      $yesterday_marketwatch_trade_date = date('M. d, Y',strtotime("-1 days"));
    }

    $yesterday_marketwatch_trade_date = preg_replace('/0([1-9]),/', '$1,', $yesterday_marketwatch_trade_date);

    return $yesterday_marketwatch_trade_date;
}

function get_marketwatch_today_trade_date()
{
    $today_marketwatch_trade_date = "";
    $month = date('M');

    if ($month == ('Mar'))
    {
      $today_marketwatch_trade_date = "Mar. " . date('d, Y');
    }
    else if ($month == ('Apr'))
    {
      $today_marketwatch_trade_date = "Apr. " . date('d, Y');
    }
    else if ($month == ('May'))
    {
      $today_marketwatch_trade_date = "May. " . date('d, Y');
    }
    else
    {
      $today_marketwatch_trade_date = date('M. d, Y');
    }

    $today_marketwatch_trade_date = preg_replace('/0([1-9]),/', '$1,', $today_marketwatch_trade_date);

    return $today_marketwatch_trade_date;
}

function mapCountryCodes($code)
{
  $map = array(
    'US' => 'USA',

); 
  $country = $map[$code]; 

}


function calcFinVizAvgVolume($string)
{
    $string = preg_replace('/.*Avg Volume/', '', $string);

    $string = preg_replace('/Price.*$/', '', $string); 
    $string = rtrim($string);  

    $string = preg_replace('/string/', '', $string);

    $thousands = false; 
    $millions = false;

    if (preg_match('/K/', $string)){ $thousands = true;}
    if (preg_match('/M/', $string)){ $millions = true;}

    $string = preg_replace('/M|K/', '', $string); 
    $string = rtrim($string);

    $string = preg_replace("/<.*?>/", "", $string);
    $string = rtrim($string);

    $string = floatval($string);

    if ($thousands){ $string*= 1000;} elseif ($millions){ $string *= 1000000;}

    $string = number_format($string);

    return($string);
}

function addYahooSectorIndustry($symbol, $sector, $industry, $country, $companyName)
{

    if (preg_match('/NO SECTOR/', $sector) || preg_match('/COMPANY NOT FOUND/', $sector))
    {
        return;
    }

    if (preg_match('/ETF\/ETN/', $sector)) 
    {
        $industry .= " " . $companyName; 
    }

    $servername = "localhost";
    $username = "superuser";
    $password = "heimer27";
    $db = "daytrade"; 
    $mysqli = null;
    $date = date("Y-m-d"); 

    // Check connection
    try {
        $mysqli = new mysqli($servername, $username, $password, $db);
    } catch (mysqli_sql_exception $e) {

    } 

    $symbol = $mysqli->real_escape_string($symbol);
    $sector = $mysqli->real_escape_string($sector);
    $industry = $mysqli->real_escape_string($industry);
    $country = $mysqli->real_escape_string($country);
    $date = $mysqli->real_escape_string($date);

    $sqlStatement = "REPLACE INTO sector (symbol, sector, industry, country, date) VALUES ('" . $symbol . "', '" . $sector . "', '" . $industry . "', '" . $country . "','" . $date . "')"; 

    $mysqli->query("REPLACE INTO sector (symbol, sector, industry, country, date) VALUES ('" . $symbol . "', '" . $sector . "', '" . $industry . "', '" . $country . "','" . $date . "')");

}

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

function curl_get_contents($url)
{
    $ch = curl_init();

    curl_setopt($ch, CURLOPT_HEADER, 0);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_URL, $url);

    $data = curl_exec($ch);
    curl_close($ch);

    return $data;
}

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

// Same rule as the IB screener (C:\TWS API\...\MarketDataPanel.java): ((avg_volume > 200) && (symbol_length < 5) && (last > 0.10))
// IB counts volume in lots of 100 shares, so 200 = 20,000 shares/day. E*TRADE's averageVolume is in plain shares.
const HALT_MIN_AVG_VOLUME = 20000;   // halted stocks averaging this many shares/day or fewer are dropped (AGXI, Dec 2026)
const HALT_MIN_PRICE      = 0.10;    // ...and so are ones trading at or below this price
const HALT_MIN_DROP_PCT   = 10;      // halted stocks must be at least this % below yesterday's close to be shown

// Asks E*TRADE for the current price, previous close and average volume of a list of symbols (25 per call).
// Returns array('SYM' => array('current' => 1.23, 'prev_close' => 1.50, 'avg_volume' => 250000)).
// Symbols E*TRADE gives no usable price for are left out, so the caller keeps them (better than missing a real one).
function getHaltQuotes($symbols)
{
    $quotes  = array();
    $symbols = array_values(array_unique($symbols));
    if (count($symbols) == 0) return $quotes;

    $ini = @parse_ini_file(dirname(__FILE__) . '/etrade.ini', true);
    if ($ini === false) return $quotes;

    $consumer = new etOAuthConsumer($ini['OAuth']['oauth_consumer_key'], $ini['OAuth']['consumer_secret']);
    $consumer->oauth_token        = $ini['OAuth']['oauth_token'];
    $consumer->oauth_token_secret = $ini['OAuth']['oauth_token_secret'];
    $client = new MarketClient($consumer);

    // outside 9:30-4:00 ET, use the pre-market / after-hours price if there is one
    $nowET = new DateTime('now', new DateTimeZone('America/New_York'));
    $hhmm  = (int) $nowET->format('Hi');
    $regularHours = ($hhmm >= 930 && $hhmm < 1600);

    foreach (array_chunk($symbols, 25) as $chunk) {
        try {
            $params = new getQuoteParams();
            $params->__set('symbolList', $chunk);
            $params->__set('afterhourFlag', true);
            $params->__set('detailFlag', 'All');
            $xml = @simplexml_load_string($client->getQuote($params));
        } catch (Exception $e) {
            continue;                                // this batch failed - those symbols are kept
        }
        if (!$xml) continue;

        foreach ($xml->QuoteData as $qd) {
            $sym  = strtoupper(trim((string) $qd->Product->symbol));
            $all  = $qd->All;
            $prev = haltQuoteNum($all->previousClose);
            $last = haltQuoteNum($all->lastTrade);
            $ext  = haltQuoteNum($all->ExtendedHourQuoteDetail->lastPrice);
            $current = (!$regularHours && $ext > 0) ? $ext : $last;
            if ($sym !== '' && $prev > 0 && $current > 0) {
                $quotes[$sym] = array('current'    => $current,
                                      'prev_close' => $prev,
                                      'avg_volume' => (float) $all->averageVolume);   // shares/day (the "eTradeAVG" number)
            }
        }
    }
    return $quotes;
}

// E*TRADE sends sub-penny prices like "12E-4" - turns them into 0.0012
function haltQuoteNum($value)
{
    $value = trim((string) $value);
    if (preg_match('/E-4$/', $value)) return floatval(preg_replace('/E-4$/', '', $value)) / 10000;
    return floatval($value);
}


function getTradeHalts()
{
    $rss_feed = simplexml_load_file("https://www.nasdaqtrader.com/rss.aspx?feed=tradehalts");

    $returnArray['halt_table'] = "<table>"; 
    $haltSymbolList = array(); 
    $currentlyHalted = array(); 
    $resumingToday   = array();   // <-- NEW: red-row deep-halt resumption candidates
    $dateTime = new DateTime(); 
    $dateTime->modify('-8 hours'); 
    $currentDate = $dateTime->format("m/d/Y"); 

    $now = new DateTime();        // <-- NEW: for future-time comparison
    $now->modify('-8 hours');     // keep it on the same clock basis as $currentDate

    $servername = "localhost";
    $username = "superuser";
    $password = "heimer27";
    $db = "daytrade"; 
    $mysqli = null;
    $date = date("Y-m-d"); 

    // Check connection
    try {
        $mysqli = new mysqli($servername, $username, $password, $db);
    } catch (mysqli_sql_exception $e) {

    } 

    $orderSymbols = array();

    // --- Pull symbols from orders table ---
    $result = $mysqli->query("SELECT DISTINCT symbol FROM orders");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $orderSymbols[] = strtoupper(trim($row['symbol']));
        }
    }

    // --- Pull symbols from halts table ---
    $resultHalts = $mysqli->query("SELECT DISTINCT symbol FROM halts");
    if ($resultHalts) {
        while ($row = $resultHalts->fetch_assoc()) {
            $orderSymbols[] = strtoupper(trim($row['symbol']));
        }
    }

    // Remove duplicates just in case
    $orderSymbols = array_unique($orderSymbols);


    foreach ($rss_feed->channel->item as $feed_item) {

      $ns = $feed_item->getNamespaces(true); 
      $child = $feed_item->children($ns["ndaq"]);

      $date = $child->HaltDate; 
      $resumptionTime = $child->ResumptionTradeTime; 
      $symbol = trim($feed_item->title); 
      $reasonCode = trim($child->ReasonCode); 

        if (!preg_match('/^[A-Za-z]+$/', $symbol)) {          // skip anything that isn't plain letters (SLG$!, ABC.W, XYZ-P, ...)
          continue;
        }


      // ---- Pull the fields needed for red-row detection ----
      $haltDateStr        = trim($child->HaltDate);
      $resumptionDateStr  = trim($child->ResumptionDate);
      $quoteTimeStr       = trim($child->ResumptionQuoteTime);
      $tradeTimeStr       = trim($child->ResumptionTradeTime);
      $symbolUpper        = strtoupper($symbol);

      // ======================================================
      // RED LIST: deep-halt resumption candidates (resuming today)
      // Keys off ResumptionDate == today, so it must live OUTSIDE
      // the HaltDate == today block below.
      // ======================================================
      if (
            $haltDateStr !== $currentDate               // halted on a prior day (deep halt)
         && $resumptionDateStr === $currentDate          // resuming today
         && $reasonCode !== "LUDP"                        // exclude 5-min volatility pauses
      ) {
          // Build full datetimes (date + time) for the future-time check
          $quoteDateTime = ($quoteTimeStr !== "")
              ? DateTime::createFromFormat('m/d/Y H:i:s', $resumptionDateStr . ' ' . $quoteTimeStr)
              : null;
          $tradeDateTime = ($tradeTimeStr !== "")
              ? DateTime::createFromFormat('m/d/Y H:i:s', $resumptionDateStr . ' ' . $tradeTimeStr)
              : null;

          $quoteAhead = ($quoteDateTime !== false && $quoteDateTime !== null && $quoteDateTime > $now);
          $tradeAhead = ($tradeDateTime !== false && $tradeDateTime !== null && $tradeDateTime > $now);

          // Either/or: still upcoming if quote OR trade reopen is in the future
          if ($quoteAhead || $tradeAhead) {

              $alreadyTradedRed = in_array($symbolUpper, $orderSymbols);

              if (!$alreadyTradedRed) {
                  $resumingToday[$symbolUpper] = $reasonCode;
              }
          }
      }

      // ======================================================
      // GREEN LIST: your existing "currently halted today" logic
      // ======================================================
      if ($date == $currentDate)
      {
        if (!in_array($symbol, $haltSymbolList)) {
            array_push($haltSymbolList, $symbol); 
        }

            if ($resumptionTime == "") {

                $symbol = strtoupper($symbol);

                // Filters
                $alreadyTraded = in_array($symbol, $orderSymbols);

                // Dedupe: don't green-list something already flagged red
                if (!$alreadyTraded && !isset($resumingToday[$symbol])) {
                    $currentlyHalted[$symbol] = $reasonCode;
                }
            }     

      }
    }

    // ---- only keep halted stocks that are down at least HALT_MIN_DROP_PCT% from yesterday's close ----
    $haltQuotes = getHaltQuotes(array_merge(array_keys($currentlyHalted), array_keys($resumingToday)));
    $haltNotDownEnough = function ($s) use ($haltQuotes) {
        return isset($haltQuotes[$s])
            && $haltQuotes[$s]['current'] > $haltQuotes[$s]['prev_close'] * (1 - HALT_MIN_DROP_PCT / 100);
    };

    // ---- and drop super-thin / sub-dime stocks, same as the IB screener (5+ letter symbols skip this, like the screener) ----
    $haltTooThin = function ($s) use ($haltQuotes) {
        if (strlen($s) >= 5 || !isset($haltQuotes[$s])) return false;     // no E*TRADE quote -> keep it (better than missing a real one)
        return $haltQuotes[$s]['avg_volume'] <= HALT_MIN_AVG_VOLUME
            || $haltQuotes[$s]['current']    <= HALT_MIN_PRICE;
    };

    foreach (array_keys($currentlyHalted) as $s) {
        if ($haltTooThin($s) || $haltNotDownEnough($s)) {
            unset($currentlyHalted[$s]);
        }
    }
    foreach (array_keys($resumingToday) as $s) {
        if ($haltTooThin($s) || $haltNotDownEnough($s)) {
            unset($resumingToday[$s]);
        }
    }

    $returnArray['halt_symbol_list'] = json_encode($haltSymbolList); 
    $returnArray['currently_halted'] = json_encode($currentlyHalted); 
    $returnArray['resuming_today']   = json_encode($resumingToday);   // <-- NEW

    return $returnArray; 
}




function grabEtradeHTML($etrade_host_name, $url)
{

    $ch = curl_init();
    $header=array('GET /1575051 HTTP/1.1',
    "Host: www.etrade.wallst.com",
    'Accept:text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
    'Accept-Language:en-US,en;q=0.8',
    'Cookie: oda_bsid=386242%3A%3A@@*; 1432%5F0=C3D1E46964D0597C69BAB2D9F8A3652F',
    'Cache-Control:max-age=0',
    'Connection:keep-alive',
    'User-Agent:Mozilla/5.0 (Macintosh; Intel Mac OS X 10_8_4) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/27.0.1453.116 Safari/537.36',
    );

    curl_setopt($ch,CURLOPT_URL, $url);
    curl_setopt($ch,CURLOPT_RETURNTRANSFER,true);
    curl_setopt($ch,CURLOPT_CONNECTTIMEOUT,0);
    curl_setopt( $ch, CURLOPT_COOKIESESSION, true );

        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($_h, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 );
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);

    curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);

    curl_setopt($ch,CURLOPT_COOKIEFILE,'cookies.txt');
    curl_setopt($ch,CURLOPT_COOKIEJAR,'cookies.txt');
    curl_setopt($ch,CURLOPT_HTTPHEADER,$header);

    $returnHTML = curl_exec($ch);

    return $returnHTML;

} // end of function grabEtradeHTML


function grabHTML($function_host_name, $url)
{

    $ch = curl_init();
    $header=array('GET /1575051 HTTP/1.1',
        "Host: $function_host_name",
        'Accept:text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language:en-US,en;q=0.8',
        'Cache-Control:max-age=0',
        'Connection:keep-alive',
        'User-Agent:Mozilla/5.0 (Macintosh; Intel Mac OS X 10_8_4) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/27.0.1453.116 Safari/537.36',
    );

    curl_setopt($ch,CURLOPT_URL,$url);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
    curl_setopt($ch,CURLOPT_RETURNTRANSFER,true);
    curl_setopt($ch,CURLOPT_CONNECTTIMEOUT, 300);
    curl_setopt( $ch, CURLOPT_COOKIESESSION, true );
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 );
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);

    curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);

    curl_setopt($ch,CURLOPT_COOKIEFILE,'cookies.txt');
    curl_setopt($ch,CURLOPT_COOKIEJAR,'cookies.txt');
    curl_setopt($ch,CURLOPT_HTTPHEADER,$header);

    curl_setopt($ch, CURLOPT_VERBOSE, false);
    curl_setopt($ch, CURLOPT_STDERR,$f = fopen(__DIR__ . "/error.log", "w+"));

    $response = curl_exec($ch);

    if (curl_errno($ch)) {
        echo 'Curl error: ' . curl_error($ch);
    } else {
        $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        return htmlspecialchars($response);
    }


} // end of function grabHTML

// Free industry gate: call BEFORE run_red_flag_checks(). Exact matches only,
// so "Pharmaceutical Retailers" and "Medical Distribution" do NOT match.
// Empty/unknown industry returns true so the check still runs to be safe.
function rf_is_healthcare_industry(?string $industry): bool
{
    $industry = strtolower(trim((string)$industry));
    if ($industry === '') {
        return true;
    }
    $allowed = [
        'biotechnology',
        'drug manufacturers - general',
        'drug manufacturers - specialty & generic',
        'medical devices',
        'medical instruments & supplies',
        'diagnostics & research',
    ];
    return in_array($industry, $allowed, true);
}


$ret = "";
$finalReturn = "";

if ($which_website == "marketwatch")
{
      $url = "https://www.marketwatch.com/investing/$stockOrFund/$symbol"; 
      $marketwatch_todays_date = date('l'); 

      $results = grabHTML("www.marketwatch.com", $url);
      $results = str_replace(PHP_EOL, '', $results);
      $results = preg_replace('/<head>(.*)<\/head>/', "", $results);

      preg_match('/<div class="article__content">(.*)<\/div>/', $results, $arrayMatch);

      $batchString = $arrayMatch[0];

      preg_match_all('/<div class="article__content">(.*?)<\/div>/', $batchString, $individualArticleDiv);

      $finalArray = array();

      $classActionAdded == false;
/*
      foreach ($individualArticleDiv[0] as $articleDiv)
      {
          $articleStruct = array();

          preg_match('/href="(.*?)"/', $articleDiv, $linksArray);
          $articleStruct['link'] = $linksArray[1];
          preg_match('/<a.*>(.*?)<\/a>/', $articleDiv, $headlinesArray);
          $articleStruct['headline'] = $headlinesArray[1];
          preg_match('/data-est="(.*?)"/', $articleDiv, $timeStampArray);
          $timeStamp = $timeStampArray[1];
          preg_match('/article__timestamp">(.*?)<\/li>/', $articleDiv, $dateStringArray);
          $articleStruct['date'] = $dateStringArray[1];

          $timeStampInt = strtotime($timeStamp);

          if ($articleStruct['link'] != "")
          {
              $finalArray[$timeStampInt] = $articleStruct; 
          }
      }

      krsort($finalArray);

*/

      $marketWatchNewsHTML = '<html><head><link rel="stylesheet" href="./css/combined-min-1.0.5754.css" type="text/css"/>
      <link type="text/css" href="./css/quote-layout.css" rel="stylesheet"/>
        <link type="text/css" href="./css/quote-typography.css" rel="stylesheet"/>
      </head>
      <body>
      '; 

      $marketWatchNewsHTML = "<h1>Marketwatch News</h1>";
      $marketWatchNewsHTML .= '<div style="max-height: 300px; overflow: auto;">';

      $classActionAdded = false; 

      foreach ($individualArticleDiv[0] as $articleDiv)
      {
          $articleStruct = array();

          preg_match('/href="(.*?)"/', $articleDiv, $linksArray);
          $articleStruct['link'] = $linksArray[1];
          preg_match('/<a.*>(.*?)<\/a>/', $articleDiv, $headlinesArray);
          $articleStruct['headline'] = $headlinesArray[1];
          preg_match('/data-est="(.*?)"/', $articleDiv, $timeStampArray);
          $timeStamp = $timeStampArray[1];
          preg_match('/data-est=".*?">(.*?)<\/span>/', $articleDiv, $dateStringArray);
          $articleStruct['date'] = $dateStringArray[1];

          // am/pm  red green highlighting  
          for ($i = $yesterdayDays; $i >= 1; $i--)
          {
              if (preg_match('/(' .  get_marketwatch_trade_date($i) . ')/', $articleStruct['date']))
              {
                  $articleStruct['date'] = preg_replace('/p\.m\./', '<span style="background-color: red">p.m.</span>', $articleStruct['date']); 
                  if ($i == $yesterdayDays) 
                  {
                      $articleStruct['date'] = preg_replace('/a\.m\./', '<span style="background-color: lightgreen">a.m.</span>', $articleStruct['date']); 
                
                  }
                  else
                  {
                      $articleStruct['date'] = preg_replace('/a\.m\./', '<span style="background-color: red">a.m.</span>', $articleStruct['date']); 
                  }  
              }
          }

          $timeStampInt = strtotime($timeStamp);

          if ($articleStruct['link'] != "")
          {
              $finalArray[$timeStampInt] = $articleStruct; 
          }
      }
      krsort($finalArray);

      $classActionAdded = false;

      foreach ($finalArray as $article)
      {
          if (preg_match('/class.action/i', $article['headline']))
          {
              if ($classActionAdded == true)
              {
                continue;              
              }
              else
              {
                $classActionAdded = true;
              }
          }

          $marketWatchNewsHTML .= '<div>' . $article['date'] . '&nbsp;&nbsp;<a target="blank" href="' . $article['link'] . '">' . $article['headline'] . '</a></div>';
      }

      $marketWatchNewsHTML .= '</div>';

      // yellow highlighting for before yesterday
      for ($daysBack = 14; $daysBack >= 7; $daysBack--)
      {
          // light yellow is #FFFFC5
          $marketWatchNewsHTML = preg_replace('/(' .  get_marketwatch_trade_date($daysBack) . ')/', '<span style="font-size: 10px; background-color:yellow ; color:black">$1</span>', $marketWatchNewsHTML);      
      }

      for ($daysBack = 6; $daysBack > $yesterdayDays; $daysBack--)
      {
          $marketWatchNewsHTML = preg_replace('/(' .  get_marketwatch_trade_date($daysBack) . ')/', '<span style="font-size: 10px; background-color:yellow ; color:black">$1</span>', $marketWatchNewsHTML);      
      }


      // blue highlighting for yesterday
      for ($daysBack = $yesterdayDays; $daysBack >= 1; $daysBack--)
      {
          $marketWatchNewsHTML = preg_replace('/(' .  get_marketwatch_trade_date($daysBack) . ')/', '<span style="font-size: 12px; background-color:#0747a1 ; color:white">$1</span>', $marketWatchNewsHTML);
      }

      $marketWatchNewsHTML = preg_replace('/(' .  get_marketwatch_today_trade_date() . ')/', '<span style="font-size: 10px; background-color:black; color:white">$1</span>', $marketWatchNewsHTML);           

      $marketWatchNewsHTML = preg_replace('/([0-9][0-9]:[0-9][0-9] [a-z]\.m\.  Today)|([0-9]:[0-9][0-9] [a-z]\.m\.  Today)/', '<span style="font-size: 8px; background-color:black; color:white">$1$2</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/([0-9][0-9] min ago)|([0-9] min ago)/', '<span style="font-size: 8px; background-color:black; color:white">$1$2</span>', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ delist/i', '<span style="font-size: 55px; background-color:red; color:black"><b> delist - check the date</b></span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/Delist/', '<span style="font-size: 55px; background-color:red; color:black"><b> delist - check the date</b></span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ chapter 11|chapter 11 /i', '<span style="font-size: 55px; background-color:red; color:black"><br><br><b> &nbsp;CHAPTER 11</b>&nbsp;</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ reverse split|reverse split /i', '<span style="font-size: 55px; background-color:red; color:black"><b> &nbsp;REVERSE SPLIT - CHECK THE DATE</b>&nbsp;</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ reverse.stock split|reverse stock split /i', '<span style="font-size: 25px; background-color:red; color:black"><b> &nbsp;REVERSE SPLIT</b>&nbsp;</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ seeking alpha|seeking alpha /i', '<font size="3" style="font-size: 12px; background-color:#CCFF99; color: black; display: inline-block;">&nbsp;<b>Seeking Alpha</b>&nbsp;</font>', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ downgrade|downgrade /i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;DOWNGRADE</b>&nbsp;</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ ex-dividend|ex-dividend /i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;EX-DIVIDEND (chase at 25%)</b>&nbsp;</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ sales miss|sales miss /i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;SALES MISS (Chase at 65-70%)</b>&nbsp;</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ miss sales|miss sales /i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;MISS SALES (Chase at 65-70%)</b>&nbsp;</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ disappointing sales|disappointing sales /i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;DISAPPOINTINT SALES (Chase at 65-70%)</b>&nbsp;</span>', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ sales results|sales results /i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;SALES RESULTS (If bad, chase at 65-70%)</b>&nbsp;</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ 8-k/i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp;8-K</span> (if it involves litigation, then back off)</b>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ accountant/i', '<span style="font-size: 25px; background-color:red; color:black"><b> &nbsp;accountant (if hiring new accountant, 35-40%)</b>&nbsp;</span>', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ clinical trial/i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;clinical trial</b>&nbsp;</span>', $marketWatchNewsHTML);            
      $marketWatchNewsHTML = preg_replace('/ recall/i', '<span style="font-size: 25px; background-color:red; color:black"><b> &nbsp;recall (bad, back ff)</b>&nbsp;</span>', $marketWatchNewsHTML);                  
      $marketWatchNewsHTML = preg_replace('/ etf/i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;ETF</b>&nbsp;</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ etn/i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;ETN</b>&nbsp;</span>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/[ \']disruption[ \']/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;disruption&nbsp;</span> (chase at 52%)</b>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ abandon/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;abandon&nbsp;</span> (65-70%)</b>', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ bankrupt/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;bankrupt&nbsp;</span>(65%)</b>', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ terminate| terminates| terminated| termination/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;terminate&nbsp;</span> (65%) </b>', $marketWatchNewsHTML);            
      $marketWatchNewsHTML = preg_replace('/ drug/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;drug&nbsp;</span></b>', $marketWatchNewsHTML);            
      $marketWatchNewsHTML = preg_replace('/ guidance/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;GUIDANCE</span></b>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ regulatory update/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;regulatory update (35% even if regulation is good)</span></b>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ susbended/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;suspended</span> (65-70%)</b>&nbsp;', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ fraud/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;fraud</span></b>&nbsp;', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ dividend/i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp;DIVIDEND -  CHECK THE ISSUING DATE)</span></b>&nbsp;', $marketWatchNewsHTML); 
      $marketWatchNewsHTML = preg_replace('/ strategic alternatives/i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp;strategic alternatives</span>**BANKRUPTCY**</b>&nbsp;', $marketWatchNewsHTML);                  
      $marketWatchNewsHTML = preg_replace('/ unpatentable/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;unpatentable</span> (65%)</b>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ accelerate or increase/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;accelerate or increase</span> (Possible Chapter 11, stay away)</b>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ denial of application/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;denial of application</span> (65%)</b>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ restructuring support agreement/i', '<span style="font-size: 35px; background-color:red; color:black"><b>&nbsp;Restructuring Support Agreement</span> (53%)</b>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ breach of contract/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;breach of contract</span> (If lost lawsuit, then 75%, if won then 35% premarket/first round)</b>&nbsp;', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ jury verdict/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;jury verdict</span> BE CAREFUL (If lost major lawsuit, then 70-75%)</b>&nbsp;', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ fcc/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;FCC</span> if regulation had long-term ratifications, then 65-70%</b>&nbsp;', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ layoffs/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;layoffs</span> (check Jay\'s percentages)</b>&nbsp;', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ layoff/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;layoff</span> (check Jay\'s percentages)</b>&nbsp;', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ lays off/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;lays off</span> (check Jay\'s percentages)</b>&nbsp;', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ restructuring/i', '<span style="font-size: 45px; background-color:red; color:black"><b>&nbsp;restructuring</span></b>&nbsp;', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/ restructure/i', '<span style="font-size: 45px; background-color:red; color:black"><b>&nbsp;restructure</span></b>&nbsp;', $marketWatchNewsHTML);      
      $marketWatchNewsHTML = preg_replace('/nasdaq rejects(.*)listing/i', '<span style="font-size: 12px; background-color:red; color:black"><b>Nasdaq rejects $1 listing</span> If delisting tomorrow 65%, if delisting days away then 50-55%</b>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ clinical hold/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;clinical hold</span> (65 - 70%)</b>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ withdrawal(.*)application/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; withdrawal $1 application (55%)</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ convertible senior notes/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; convertible senior notes (back off until you see a price)</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ amendment(.*?) to secured credit facilities/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; amendments to secured credit facilities (65%)</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ notice of effectiveness/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; notice of effectiveness (40% till you see the notice)</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ equity investment/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; equity investment - look for price of new shares</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ lease termination/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; DANGER - Chapter 7 warning - 90%</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ redemption of public shares/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; Redemption of Public Shares - 92%</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ phase 2/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; Phase 2 - 82% and set a stop loss of around 12%</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ investor call/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; INVESTOR CALL - CHECK THE DATE &nbsp;</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ strategic update/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; STRATEGIC UPDATE - BE CAREFUL &nbsp;</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ attorney general/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; attorney general (if there is an attorney general probe then 45-50%) &nbsp;</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ merger/i', '<span style="font-size: 12px; background-color:red; color:black"><br><br><b>&nbsp; merger - if changing deadline (or update in general, 35%), if lawfirm investigating then 22% &nbsp;</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ preliminary(.*?)outlook/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; Preliminary$1Outlook -</span> <span style="font-size: 12px; background-color:lightgreen; color:black">41% right off the bat, then 48% literally 3 minutes later.  TAKE NO MORE THAN 5% AND BAIL &nbsp;</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ conference call to provide update/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; Conference Call to Provide Update -</span> <span style="font-size: 12px; background-color:lightgreen; color:black">CHECK THE DATE/TIME OF THE CALL &nbsp;</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ fictitious sales/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; fictitious sales - STAY AWAY </b></span> &nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ board of directors/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; board of directors - if change to board of directors - 20%  </b></span> &nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ class action/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; class action</b></span> &nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ business combination/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; BUSINESS COMBINATION - TREAT AS A NEWLY-ISSUED STOCK </b></span> &nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ annual meeting of shareholders/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; annual meeting of shareholders - 40% early </b></span> &nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ transcript/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; transcript  </b></span> &nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ share consolidation/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; share consolidation - REVERSE STOCK SPLIT </b></span> &nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ share exchange transaction/i', '<span style="font-size: 20px; background-color:red; color:black"><b>&nbsp; share exchange transaction - 47% </b></span> &nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ closes(.*)offering/i', '<span style="font-size: 22px; background-color:red; color:black"><b>&nbsp; closes offering - be careful, 24%</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ announces pricing/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Announces Pricing </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ late interest payment/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; late interest payment - BACK OFF, POSSIBLE CHAPTER 11 </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q1 loss/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q1 LOSS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q2 loss/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q2 LOSS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q3 loss/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q3 LOSS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q4 loss/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q4 LOSS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ first.quarter/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; FIRST QUARTER </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ second.quarter/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; SECOND QUARTER </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ third.quarter/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; THIRD QUARTER </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ fourth.quarter/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; FOURTH QUARTER </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q1- results/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q1 - RESULTS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q2 - results/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q2 - RESULTS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q3 - results/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q3 - RESULTS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q4 - results/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q4 - RESULTS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q1 earnings/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q1 EARNINGS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q2 earnings/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q2 EARNINGS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q3 earnings/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q3 EARNINGS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ q4 earnings/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q4 EARNINGS </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ withdrawal of auditors\' report/i', "<span style=\"font-size: 25px; background-color:red; color:black\"><b>&nbsp; Withdrawal of Auditors' Report - 40\% </b></span>&nbsp;", $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ withdraws audit report/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; withdraws audit report - 40% </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ withdrawing audits/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; withdrawing audits - 40% </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ move to otc/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; MOVE TO OTC - DELISTING - BE CAREFUL </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ corporate update/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; CORPORATE UPDATE - BACK OFF </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ provides update/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; PROVIDES UPDATE - BACK OFF </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ external advisor| external adviser/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; EXTERNAL ADVISOR - BACK OFF </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ turnaround/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; TURNAROUND - BACK OFF </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ clinical.stage/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; CLINICAL STAGE - BACK OFF </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ ratio change/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; RATIO CHANGE - REVERSE SPLIT </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ 10\-q/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; 10-Q </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ registered direct offering/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; REGISTERED DIRECT OFFERING </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ fda clearance/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; FDA Clearance - back off </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ deficiency in compliance/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Deficiency in Compliance - CHECK FOR DELISTING</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ net asset value/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; NET ASSET VALUE - 25%</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ efficacy data/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; EFFICACY DATA - DRUG NEWS</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ phase 1/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; PHASE 1!!!!</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ phase 2/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; PHASE 2!!!!</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ phase 3/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; PHASE 3!!!!</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ to present/i', '<span style="font-size: 25px; background-color:#202020; color:white"><b>&nbsp; TO PRESENT - CHECK DATE - IF EARNINGS THEN OK TO CHASE AROUND 21-23%</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ shareholder investigation/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; SHAREHOLDER INVESTIGATION - 19.5%</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ announces an investigation/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; ANNOUNCES AN INVESTIGATION - 19.5%</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ convertible bonds/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; convertible bonds (back off until you see a price)</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ equity grants/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; EQUITY GRANTS - (20-23% early on)</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ to announce/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; TO ANNOUNCE - CHECK THE DATE </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ to report/i', '<span style="font-size: 25px; background-color: red; color:white"><b>&nbsp; TO REPORT - CHECK THE DATE - DO NOT CHASE EARLY </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ to host/i', '<span style="font-size: 25px; background-color: red; color:white"><b>&nbsp; TO HOST - CHECK THE DATE </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ to release/i', '<span style="font-size: 25px; background-color: black; color:white"><b>&nbsp; TO RELEASE - CHECK THE DATE </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ schedules/i', '<span style="font-size: 25px; background-color: black; color:white"><b>&nbsp; SCHEDULES - CHECK THE DATE </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ sets date for the release of/i', '<span style="font-size: 25px; background-color: black; color:white"><b>&nbsp; SETS DATE FOR THE RELEASE OF - CHECK THE DATE </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ collaboration/i', '<span style="font-size: 25px; background-color: red; color:white"><b>&nbsp; COLLABORATION - CAREFUL </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ china/i', '<span style="font-size: 65px; background-color: red; color:black"><br><br><b>&nbsp; CHINA </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ taiwan/i', '<span style="font-size: 65px; background-color: red; color:black"><b>&nbsp; TAIWAN </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ hong kong/i', '<span style="font-size: 65px; background-color: red; color:black"><b>&nbsp; HONG KONG </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ kerrisdale/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; Kerrisdale - 65% </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ to showcase/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; TO SHOWCASE - CHECK THE DATE </b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ rescue financing/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; 
        RESCUE FINANCING - BE CAREFUL</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/ liquidity/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; LIQUIDITY - BACK OFF</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/annual report/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; ANNUAL REPORT</b></span>&nbsp;', $marketWatchNewsHTML);
      $marketWatchNewsHTML = preg_replace('/IPO/', '<span style="font-size: 45px; background-color: red; color:black"><b>&nbsp; IPO - CHECK THE DATE</b></span>&nbsp;', $marketWatchNewsHTML);



      $marketWatchNewsHTML .= '</body></html>'; 

      echo $marketWatchNewsHTML;       
}
else if ($which_website == "yahoo")
{
    // grab the news 

    $companyName = $_GET['company_name']; 
    $companyNameArray = explode(" ", $companyName);

      $venv_python = '/var/www/html/newslookup/venv/bin/python3';
      $command = escapeshellcmd($venv_python . ' ./pythonscrape/scrape-yahoo-finance-rss.py ' . $symbol . ' ' . $yesterdayDays);
      $allNews = shell_exec($command);

      // ---- split off the untouched Yahoo headlines (for the Claude dump) before any highlighting ----
      $yahooCleanNews = array();
      $newsParts = explode("<!--CLEAN_NEWS_JSON-->", (string) $allNews, 2);
      $allNews = $newsParts[0];
      if (isset($newsParts[1])) {
          $decoded = json_decode(trim($newsParts[1]), true);
          if (is_array($decoded)) {
              $yahooCleanNews = $decoded;
          }
      }

      $country = "";
      $yahooFinanceSector = ""; 
      $yahooFinanceIndustry = ""; 
      $website = ""; 
      $cik = ""; 
      $asianCheck = null;     // Asian-stock check for the Claude dump - filled in when the Yahoo profile loads

      $venv_python = '/var/www/html/newslookup/venv/bin/python3';
      $command = escapeshellcmd($venv_python . ' ./pythonscrape/yahoo-finance-company-profile.py ' . $symbol);
      $yahooFinanceJson = shell_exec($command);

      // Make the HTTP GET request

      if ($yahooFinanceJson === false) {
        // Handle error, e.g., unable to connect to the API
        $country = "CHECK E*TRADE";
        $yahooFinanceSector = "NOT LISTED"; 
        $yahooFinanceIndustry = "NOT LISTED"; 
        $website = "NOT LISTED"; 
        $cik = getCikFromSec($symbol);
            if (empty($cik)) {
                $cik = "NOT_FOUND";
            }
        $ceo = "NOT_FOUND"; 
        $description = "NOT_FOUND"; 
      }
      else
      {
        $yahooFinanceObject = json_decode($yahooFinanceJson, true); 
        if (empty($yahooFinanceObject))
        {
          $country = "CHECK E*TRADE";
          $yahooFinanceSector = "NOT LISTED"; 
          $yahooFinanceIndustry = "NOT LISTED"; 
          $website = "NOT LISTED"; 
          $cik = getCikFromSec($symbol);
            if (empty($cik)) {
                $cik = "NOT_FOUND";
            }
          $ceo = "NOT_FOUND"; 
          $description = "NOT_FOUND"; 
        }
        else 
        {
          $country = $yahooFinanceObject[0]['country']; 
//           $country = $countryCodes[$yahooFinanceObject[0]['country']];
          $yahooFinanceSector = $yahooFinanceObject[0]['sector']; 
          $yahooFinanceIndustry = $yahooFinanceObject[0]['industry']; 
          $website = $yahooFinanceObject[0]['website'];
          $city = $yahooFinanceObject[0]['city']; 
          $state = $yahooFinanceObject[0]['state']; 
          $cik = $yahooFinanceObject[0]['cik']; 
          if (empty($cik)) {
              $cik = getCikFromSec($symbol);
              if (empty($cik)) {
                  $cik = "NOT_FOUND";
              }
          }
          $ceo = $yahooFinanceObject[0]['ceo']; 
          $ceoRaw = $yahooFinanceObject[0]['ceo']; 
          $otherExecutives = $yahooFinanceObject[0]['otherExecutives'];       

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
          $description = $yahooFinanceObject[0]['description']; 
          $descriptionRegex = $description;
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

          preg_match_all($chineseCityArray, $descriptionRegex, $matches);

          if (!empty($matches[0])) {
            // Join all the matched countries with a comma and space, then prepend to the text
            $descriptionRegex = strtoupper(implode(", ", array_unique($matches[0]))) . " - " . $descriptionRegex;
          }


          $descriptionRegex = preg_replace($chineseCityArray, '<br><br><span style="display: inline-block; font-size: 45px; font-weight: bold; line-height: 1.1; background-color: red; color: black; padding: 2px 14px; margin: 4px 0; border-radius: 12px;">$1</span> $1', $descriptionRegex);
          $descriptionRegex .= '<button onclick="prepareChineseJay(\'' . $symbol . '\',\''. addslashes($ceo). '\',\'' . addslashes($description) . '\')">Prepare Chinese Question</button>';   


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

            if ($ceoRaw == null) {
                    $ceo = '<br><span style="display: inline-block; font-size: 50px; line-height: 1.1; background-color: red; padding: 2px 16px; margin: 4px 0; border-radius: 14px;">
                    <a target="_blank" href="https://www.etrade.wallst.com/etrade-web/fundamentals?symbol=' . $symbol . '">
                    CEO - NULL - CHECK E*TRADE</a></span>'; 
                } else {
                  $ceo = '<br><span style="display: inline-block; font-size: 55px; line-height: 1.1; background-color: red; padding: 2px 16px; margin: 4px 0; border-radius: 14px;">CEO ' . $ceoRaw . '</span>'; 
                }

                // small line under the CEO box: which officer/director names look Asian
                // hover over "(of N officers/directors checked)" to see everyone who was checked, with titles
                $titleByName = array();
                foreach ($otherExecutives as $exec) {
                    if (!empty($exec['name'])) $titleByName[removeHonorifics($exec['name'], $honorifics)] = $exec['title'] ?? '';
                }
                $tipRows = '';
                foreach (array_unique($allNames) as $oneName) {
                    $oneTitle = $titleByName[$oneName] ?? (($oneName === removeHonorifics($ceoRaw ?? '', $honorifics)) ? 'CEO' : '');
                    $isAsian  = in_array($oneName, $asianMatchedNames, true);
                    $tipRows .= '<span style="display: block; padding: 1px 8px;' . ($isAsian ? ' background-color: pink; font-weight: bold;' : '') . '">'
                              . htmlspecialchars($oneName) . ($oneTitle !== '' ? ' - ' . htmlspecialchars($oneTitle) : '') . '</span>';
                }
                // hover box (a plain title tooltip can't be colored); position: fixed so the scrolling panel can't clip it
                $tipShow = 'var t=this.nextElementSibling, r=this.getBoundingClientRect(); t.style.display=\'block\'; t.style.left=r.left+\'px\';'
                         . ' t.style.top=((r.bottom+4+t.offsetHeight > window.innerHeight) ? (r.top-4-t.offsetHeight) : (r.bottom+4))+\'px\';';
                $tipHide = 'this.nextElementSibling.style.display=\'none\';';

                $ceo .= '<br><span style="font-size: 16px; font-weight: bold; color: #b00000;">Asian-pattern surnames: '
                      . (count($asianMatchedNames)
                            ? htmlspecialchars(implode(', ', $asianMatchedNames))
                            : 'none')
                      . ' <span onmouseenter="' . $tipShow . '" onmouseleave="' . $tipHide . '" style="font-weight: normal; color: #555; cursor: help; border-bottom: 1px dotted #555;">(of ' . count(array_unique($allNames)) . ' officers/directors checked)</span>'
                      . '<span style="display: none; position: fixed; z-index: 200000; background-color: #fffff0; color: #000; border: 1px solid #888; box-shadow: 2px 2px 6px rgba(0,0,0,0.3); font-size: 13px; font-weight: normal; padding: 4px 0; white-space: nowrap;">'
                      . '<span style="display: block; padding: 0 8px 3px 8px; color: #555;">Officers/directors checked (pink = Asian-pattern surname):</span>'
                      . $tipRows . '</span></span>';

            } elseif ($ceoRaw == null) {

                $ceo = '<br><span style="display: inline-block; font-size: 50px; line-height: 1.1; background-color: red; padding: 2px 16px; margin: 4px 0; border-radius: 14px;">
                <a target="_blank" href="https://www.etrade.wallst.com/etrade-web/fundamentals?symbol=' . $symbol . '">
                CEO - NULL - CHECK E*TRADE</a></span>'; 
            }

          if (trim($city) == "")
          {
              $city = "ALPHA";
          }
          if (trim($state) == "")
          {
              $state = "ALPHA";
          }

          $country .= " (" . $city . ", " . $state . ")"; 
        }

      }

      if ($country == null)
      {
        $country = "NOT LISTED, CHECK"; 
      }

      if ($cik == null)
      {
        $cik = "NOT_FOUND"; 
      }

      $companyWebsite = '<a target="_blank" style="font-size: 15px;" onclick="return openPage(this.href)" href="' . $website . '" class="tab-link"><b>Website</b></a>&nbsp;&nbsp;';

      addYahooSectorIndustry($symbol, $yahooFinanceSector, $yahooFinanceIndustry, $country, $companyName);

      error_log("RF DEBUG symbol=$symbol industry=[" . var_export($yahooFinanceIndustry ?? null, true) . "] gate=" . (rf_is_healthcare_industry($yahooFinanceIndustry ?? '') ? 'yes' : 'no'));

      $redFlag = false;
      $redFlagText = "NO RED FLAGS";

      $industry = trim((string)($yahooFinanceIndustry ?? ''));

      if ($industry === '') {
          $redFlag = true;
          $redFlagText = 'INDUSTRY UNKNOWN - RED FLAG CHECK SKIPPED - REFRESH';
      } elseif (rf_is_healthcare_industry($industry)) {

        // Runs the check; returns [pipeline array, ok?]. "ok" = a real numeric count came back with no error.
        $runCheck = function () use ($symbol) {
            $rf = run_red_flag_checks($symbol);
            $p  = $rf['details']['pipeline'] ?? [];
            $ok = empty($rf['error']) && empty($p['error'])
                  && isset($p['pipeline_count']) && is_numeric($p['pipeline_count']);
            error_log("RF RESULT symbol=$symbol ok=" . ($ok ? 'yes' : 'no')
                . " count=" . ($p['pipeline_count'] ?? 'none')
                . " flag=" . (!empty($p['flag']) ? 'yes' : 'no')
                . " err=" . json_encode($rf['error'] ?? ($p['error'] ?? null))
                . " products=" . json_encode($p['products'] ?? []));
            return [$p, $ok];
        };

        [$p, $ok] = $runCheck();

        // Second opinion if the first run failed or said "clean"
        if (!$ok || empty($p['flag'])) {
            [$p2, $ok2] = $runCheck();
            if ($ok2 && (!empty($p2['flag']) || !$ok)) {
                [$p, $ok] = [$p2, $ok2];
            }
        }

        if (!$ok) {
            $redFlag = true;
            $redFlagText = 'RED-FLAG CHECK FAILED - CHECK PIPELINE COUNT';
        } elseif (!empty($p['flag'])) {
            $redFlag = true;
            $redFlagText = 'PHARMACEUTICAL WITH 2 OR LESS DRUGS IN PIPELINE (found: ' . (int)$p['pipeline_count'] . ')';
        }
      }

      $sectorCountry = '<span style="font-size: 15px;">SECTOR - ' . $yahooFinanceSector . '</span>&nbsp;&nbsp;<span id="industry" style="font-size: 15px;">INDUSTRY - ' . $yahooFinanceIndustry . ' </span>' . 'CEO ' . $ceo . '<br><br><div id="country" style="font-size: 15px; height:75px; ">' . $country . '</div>'; 

      $returnCompanyName = '<h1>' . $companyName . '</h1>';

      $returnCompanyName = preg_replace('/ holding/i', '<span style="font-size: 45px; background-color:red; color:black"><b>&nbsp;HOLDING</span></b>&nbsp;', $returnCompanyName);  
      $returnCompanyName = preg_replace('/ hldgs/i', '<span style="font-size: 45px; background-color:red; color:black"><b>&nbsp;HLDGS</span></b>&nbsp;', $returnCompanyName);  
      $returnCompanyName = preg_replace('/ class a/i', '<span style="font-size: 45px; background-color:red; color:black"><b>&nbsp;CLASS A</span></b>&nbsp;', $returnCompanyName);  

      $yesterdayVolume = (int) $_GET['yesterday_volume'];
      $currentVolume = (int) $_GET['total_volume'];
      $volumeRatio = 0; 

      if ($yesterdayVolume == 0)
      {
        $volumeRation = "DIV0";
      }
      else 
      {
        $volumeRatio = $currentVolume/$yesterdayVolume;         
      }

      $volumeRatio = number_format((float)$volumeRatio, 2, '.', '');
      $yesterdayVolume = number_format($yesterdayVolume);
      $currentVolume = number_format($currentVolume);

      $volumeRatioHTML = '<span id="vol_ratio" style="font-size: 20px; display: inline-block;"><b>&nbsp;' . $volumeRatio . '&nbsp;</b></span>';

      $yesterdayVolumeHTML = '<span id="vol_yesterday" style="font-size: 12px; background-color:lightgrey; color: black; display: inline-block;"><b>YEST Vol - ' . $yesterdayVolume . '</b></span>'; 

      $currentVolumeHTML = '<span id="vol_current" style="font-size: 12px; background-color:#ff9999; color: black; display: inline-block;"><b>Vol - ' . $currentVolume . '</b></span>'; 

      $avgVol10days = '<span id="vol_10_day" style="font-size: 20px; background-color:#CCFF99; color: black; display: inline-block;"><b>eTradeAVG - ' . number_format((int) $_GET['ten_day_volume']) . '</b></span>'; 

      // todo - put in the avgVol3Months from finviz.com
      // $avgVol3Months = 

      $google_keyword_string = $returnCompanyName; 
      $google_keyword_string = trim($google_keyword_string); 
      $google_keyword_string = preg_replace('/<h1>/', "", $google_keyword_string);
      $google_keyword_string = preg_replace('/<\/h1>/', "", $google_keyword_string);
      $google_keyword_string = preg_replace('/\(/', "", $google_keyword_string);
      $google_keyword_string = preg_replace('/\)/', "", $google_keyword_string);
      $google_keyword_string = preg_replace('/\,/', "", $google_keyword_string);
      $google_keyword_string = preg_replace('/ /', "+", $google_keyword_string);

      $google_keyword_string = preg_replace('/&/i', "+", $google_keyword_string);
      $google_keyword_string = preg_replace('/amp;/i', "+", $google_keyword_string);
      $google_keyword_string = preg_replace('/.international/i', "+", $google_keyword_string);
      $google_keyword_string = preg_replace('/inc\./i', "+", $google_keyword_string);
      $google_keyword_string = preg_replace('/ltd\./i', "+", $google_keyword_string);

      $googleNewsFlag = "there is no google news"; 
      $googleNewsURL = "https://www.google.com/search?q=stock+" . $symbol . "&tbm=nws"; 

      $googleNewsResults = grabHTML("www.google.com", $googleNewsURL);

      if (
        preg_match('/minutes? ago/', $googleNewsResults) || 
        preg_match('/mins ago/', $googleNewsResults)  
      )
      {
          $googleNewsFlag = "there is google news"; 
      }

      /*** Seeking Alpha RSS Parse ***/ 


      $rssSeekingAlpha = simplexml_load_file("https://seekingalpha.com/api/sa/combined/" . $originalSymbol . ".xml");

      $seekingAlphaNews = "<ul class='newsSide'>";
      $seekingAlphaNews .= "<li style='font-size: 20px !important; background-color: #00ff00;'>Seeking Alpha News</li>";

      $classActionAdded = false;
      $j = 0;
      $saCleanNews = array();          // untouched Seeking Alpha headlines for the Claude dump 


         if (isset($rssSeekingAlpha->channel->item) && count($rssSeekingAlpha->channel->item) > 0) {

          foreach ($rssSeekingAlpha->channel->item as $feedItem) {
            $j++;

            // Convert time from GMT to AM/PM New York (handles EST/EDT automatically)
            $convertedDate = new DateTime((string) $feedItem->pubDate);
            $convertedDate->setTimezone(new DateTimeZone('America/New_York'));

            $publicationDate = $feedItem->pubDate;
            $publicationDate = preg_replace("/[0-9][0-9]\:[0-9][0-9]\:[0-9][0-9] \-[0-9][0-9][0-9][0-9]/", "", $publicationDate); 
            $publicationTime = $convertedDate->format("g:i A");

            $newsTitle = $feedItem->title; 

            if (preg_match('/class.action/i', $newsTitle))
            {
                if ($classActionAdded == true)
                {
                  continue;              
                }
                else
                {
                  $classActionAdded = true;
                }
            }

            // Untouched copy, saved BEFORE the title regex rules below
            $saCleanNews[] = cleanNewsItem('Seeking Alpha', $feedItem->title, $feedItem->link, $feedItem->pubDate);

            $seekingAlphaNews .= "<li "; 

            // red/green highlighting for yesterday/today
            for ($i = $yesterdayDays; $i >= 1; $i--)
            {
                if (preg_match('/(' .  get_yahoo_trade_date($i) . ')/', $publicationDate))
                {
                    $publicationTime = preg_replace('/PM/', '<span style="background-color: red; font-size: 18px;">PM</span>', $publicationTime); 
                    if ($i == $yesterdayDays) 
                    {
                        $publicationTime = preg_replace('/AM/', '<span style="background-color: #00ff00; ; font-size: 18px;">AM</span>', $publicationTime); 
                  
                    }
                    else
                    {
                        $publicationTime = preg_replace('/AM/', '<span style="background-color: red; font-size: 18px;">AM</span>', $publicationTime); 
                    }  
                }
            }

            if ($j % 2 == 1)
            {
              $seekingAlphaNews .=  "style='background-color: #ebd8bd; '"; 
            };
            
            // if the regular expression contains (.*) then we need to do it per title, to avoid greedy regular expressions

            $newsTitle = preg_replace('/ withdrawal(.*?)application/i', '<span style="font-size: 12px; background-color:red; color:black"><b> withdrawal $1 application (55%) </b></span> ', $newsTitle);
            $newsTitle = preg_replace('/nasdaq rejects(.*?)listing/i', '<span style="font-size: 12px; background-color:red; color:black"><b>Nasdaq rejects $1 listing</span> If delisting tomorrow 65%, if delisting days away then 50-55%</b>&nbsp;', $newsTitle);

            $seekingAlphaNews .= " ><a target='_blank' href='$feedItem->link'> " . $publicationDate . " " . $publicationTime . " - <br>" . $newsTitle . "</a><button onclick=\"prepareChatGPTQuestion('$symbol', '$feedItem->link')\" style='margin-left:5px;'>ChatGPT</button> <button onclick=\"prepareChatGPTEarn('$feedItem->link')\" style='margin-left:5px;'>EARN</button> <button onclick=\"prepareChatGPTMisc('$feedItem->link')\">MISC</button>";
          }
        }
        else 
        {
            $seekingAlphaNews .= "<br><br><span style='font-size: 45px;'>NO ITEMS FOUND</span>"; 
        }

      $seekingAlphaNews .=  "</ul>";

      $seekingAlphaNews .= "yesterdayDays = " . $yesterdayDays . "<br>"; 

    /*** End of Seeking Alpha RSS Parse ***/ 


      $finalReturn = "<td valign='top' style='width: 50%' >" . str_replace('<a ', '<a target="_blank" onclick="return openPage(this.href)" ', $allNews) . '</td><td valign="top" style="width: 50%">' . $stockSplitsTable . $seekingAlphaNews . /* str_replace('<a ', '<a target="_blank" onclick="return openPage(this.href)" ', $googleNews) .  */  '</td>';

      $finalReturn = preg_replace($patterns = array("/<img[^>]+\>/i", "/<embed.+?<\/embed>/im", "/<iframe.+?<\/iframe>/im", "/<script.+?<\/script>/im"), $replace = array("", "", "", ""), $finalReturn);

      $finalReturn = preg_replace('/Headlines/', '<b>Yahoo Headlines</b>', $finalReturn);
      $finalReturn = preg_replace('/<cite>/', '<cite> - ', $finalReturn);              
      $finalReturn = preg_replace('/<span>/', '<span style="font-size: 12px; background-color:#D8D8D8; color:black"><b> ', $finalReturn); 
      $finalReturn = preg_replace('/<\/span>/', '</b></span>', $finalReturn); 

      $finalReturn = preg_replace('/([A-Z][a-z][a-z] [0-9][0-9]:[0-9][0-9][A-Z]M EDT)|([A-Z][a-z][a-z] [0-9]:[0-9][0-9][A-Z]M EDT)/', '<span style="font-size: 12px; background-color:black; color:white">$1$2</span> ', $finalReturn);
      $finalReturn = preg_replace('/([A-Z][a-z][a-z] [0-9][0-9]:[0-9][0-9][A-Z]M EST)|([A-Z][a-z][a-z] [0-9]:[0-9][0-9][A-Z]M EST)/', '<span style="font-size: 12px; background-color:black; color:white">$1$2</span> ', $finalReturn);

      // light yellow highlighting for - from two weeks ago to a week ago.
      // light yellow is #FFFFC5 
      for ($daysBack = 14; $daysBack > 6; $daysBack--)
      {
          $finalReturn = preg_replace('/(' .  get_yahoo_trade_date($daysBack) . ')/', '<span style="font-size: 12px; background-color: yellow; color:black">$1</span>', $finalReturn);
      }

      // darker yellow highlighting for - a weeks ago to (yesterday days)
      // yellow highlighting for before yesterday
      for ($daysBack = 5; $daysBack > $yesterdayDays; $daysBack--)
      {
          $finalReturn = preg_replace('/(' .  get_yahoo_trade_date($daysBack) . ')/', '<span style="font-size: 12px; background-color:yellow ; color:black">$1</span>', $finalReturn);      
      }

      // blue highlighting for yesterday
      for ($daysBack = $yesterdayDays; $daysBack >= 1; $daysBack--)
      {
          $finalReturn = preg_replace('/(' .  get_yahoo_trade_date($daysBack) . ')/', '<span style="font-size: 12px; background-color:#0747a1 ; color:white">$1</span>', $finalReturn);
      }

      $finalReturn = preg_replace('/(' .  get_yahoo_yesterday_trade_date() . ')/', '<span style="font-size: 12px; background-color:   #0747a1; color:white; border: 1px solid red;"> $1</span> ', $finalReturn);
      $finalReturn = preg_replace('/(' .  get_yahoo_todays_trade_date() . ')/', '<span style="font-size: 12px; background-color:  black; color:white; border: 1px solid red;"> $1</span> ', $finalReturn);

      $finalReturn = preg_replace('/ voluntarily delist/i', '<span style="font-size: 65px; background-color:red; color:black"><b> voluntarily delist - 65%</b></span>', $finalReturn);
      $finalReturn = preg_replace('/ voluntary delist/i', '<span style="font-size: 65px; background-color:red; color:black"><b> voluntary delist - 65%</b></span>', $finalReturn);
      $finalReturn = preg_replace('/ delist/i', '<span style="font-size: 65px; background-color:red; color:black"><b> delist </b></span>', $finalReturn);
      $finalReturn = preg_replace('/Delist/', '<span style="font-size: 65px; background-color:red; color:black"><b> delist </b></span>', $finalReturn);
      $finalReturn = preg_replace('/ chapter 11|chapter 11 /i', '<span style="font-size: 55px; background-color:red; color:black"><br><br><b> &nbsp;CHAPTER 11</b></span>', $finalReturn);
      $finalReturn = preg_replace('/ reverse split|reverse split /i', '<span style="font-size: 65px; background-color:red; color:black"><b> &nbsp;<br>REVERSE<br><br><br> SPLIT<br><br> - CHECK<br><br><br> DATE</b></span>', $finalReturn);
      $finalReturn = preg_replace('/ reverse.stock split|reverse stock split /i', '<div style="font-size: 65px; background-color:red; color:black; display: inline-block;"><b><br>REVERSE<br><br><br> SPLIT<br><br> - CHECK<br><br><br> DATE</b></div>', $finalReturn);
      $finalReturn = preg_replace('/ reverse.share split|reverse stock split /i', '<div style="font-size: 65px; background-color:red; color:black; display: inline-block;"><b><br>REVERSE<br><br><br> SPLIT<br><br> - CHECK<br><br><br> DATE</b></div>', $finalReturn);
      $finalReturn = preg_replace('/rbc capital downgrade/i', '<span style="font-size: 25px; background-color:red; color:black"><b> &nbsp;RBC CAPITAL DOWNGRADE - STAY AWAY</b></span>', $finalReturn);      
      $finalReturn = preg_replace('/ downgrade|downgrade /i', '<span style="font-size: 15px; background-color:red; color:black"><b> &nbsp;DOWNGRADE</b></span>', $finalReturn); 
      $finalReturn = preg_replace('/ lowered to/i', '<span style="font-size: 15px; background-color:red; color:black"><b> &nbsp;LOWERED TO</b></span>', $finalReturn);      
      $finalReturn = preg_replace('/ ex-dividend|ex-dividend /i', '<div style="font-size: 12px; background-color:red; display: inline-block;">EX-DIVIDEND (chase at 25%)</div>', $finalReturn);
      $finalReturn = preg_replace('/ sales miss|sales miss /i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;SALES MISS (Chase at 65-70%)</b>&nbsp;</span>', $finalReturn);      
      $finalReturn = preg_replace('/ miss sales|miss sales /i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;MISS SALES (Chase at 65-70%)</b>&nbsp;</span>', $finalReturn);
      $finalReturn = preg_replace('/ disappointing sales|disappointing sales /i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;DISAPPOINTINT SALES (Chase at 65-70%)</b>&nbsp;</span>', $finalReturn);      
      $finalReturn = preg_replace('/ sales results|sales results /i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;SALES RESULTS (If bad, chase at 65-70%)</b>&nbsp;</span>', $finalReturn);      
      $finalReturn = preg_replace('/ ..-k/i', '<br><br><span style="font-size: 35px; background-color:red; color:black"><b>&nbsp;$1 - LOOK</span></b>&nbsp;<br><br>', $finalReturn);
      $finalReturn = preg_replace('/ accountant/i', '<span style="font-size: 25px; background-color:red; color:black"><b> &nbsp;accountant (if hiring new accountant, 35-40%)</b>&nbsp;</span>', $finalReturn);            
      $finalReturn = preg_replace('/ clinical trial/i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;clinical trial</b>&nbsp;</span>', $finalReturn);            
      $finalReturn = preg_replace('/ recall/i', '<span style="font-size: 25px; background-color:red; color:black"><b> &nbsp;recall (bad, back off)</b>&nbsp;</span>', $finalReturn);                  
      $finalReturn = preg_replace('/ etf/i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;ETF</b>&nbsp;</span>', $finalReturn);                        
      $finalReturn = preg_replace('/ etn/i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;ETN</b>&nbsp;</span>', $finalReturn);                        
      $finalReturn = preg_replace('/[ \']disruption[ \']/i', '<span style="font-size: 12px; background-color:red; color:black"><b> &nbsp;disruption&nbsp;</span> (chase at 52%)</b>', $finalReturn);
      $finalReturn = preg_replace('/ abandon/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;abandon&nbsp;</span> (65-70%)</b>', $finalReturn);
      $finalReturn = preg_replace('/ bankrupt/i', '<span style="font-size: 35px; background-color:red; color:black"><b><br><br>&nbsp;bankrupt - are they winding down?  Check for sale of assets</span></b>', $finalReturn);      
      $finalReturn = preg_replace('/ terminate| terminates| terminated| termination/i', '<span style="font-size: 20px; background-color:red; color:black"><b>&nbsp;TERMINATE&nbsp; --- CHECK THE SEVERITY, DO YOU NEED 70%?</span> </b>', $finalReturn);            

      $finalReturn = preg_replace('/ drug/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;drug </span></b> ', $finalReturn);

      $finalReturn = preg_replace('/ guidance/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;GUIDANCE </span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ regulatory update/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;regulatory update (35% even if regulation is good)</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ suspended/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;suspended</span> (65-70%)</b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ fraud/i', '<span style="font-size: 45px; background-color:red; color:black"><b>&nbsp;fraud</span></b>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ dividend/i', '<span style="font-size: 55px; background-color:red; color:black"><br><br><b>&nbsp;DIVIDEND<br><br> - CHECK<br><br> ISSUING<br><br> DATE)</span></b>&nbsp;', $finalReturn);             
      $finalReturn = preg_replace('/ strategic alternatives/i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp;strategic alternatives - check if winding down</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ unpatentable/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;unpatentable</span> (60%)</b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ accelerate or increase/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;accelerate or increase</span> (Possible Chapter 11, stay away)</b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ denial of application/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;denial of application</span> (65%)</b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ restructuring support agreement/i', '<span style="font-size: 15px; background-color:red; color:black"><b>&nbsp;Restructuring Support Agreement</span> (53%)</b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ breach of contract/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;breach of contract</span> (If lost lawsuit, then 75%, if won then 35% premarket/first round)</b>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ jury verdict/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;jury verdict</span> BE CAREFUL (If lost major lawsuit, then 70-75%)</b>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ fcc/i', '<span style="font-size: 15px; background-color:red; color:black"><b>&nbsp;FCC</span> if regulation had long-term ratifications, then 65-70%</b>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ layoffs/i', '<span style="font-size: 15px; background-color:red; color:black"><b>&nbsp;layoffs</span> (check Jay\'s percentages)</b>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ layoff/i', '<span style="font-size: 15px; background-color:red; color:black"><b>&nbsp;layoff</span> (check Jay\'s percentages)</b>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ lays off/i', '<span style="font-size: 15px; background-color:red; color:black"><b>&nbsp;lays off</span> (check Jay\'s percentages)</b>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ restructuring/i', '<br><br><span style="font-size: 45px; background-color:red; color:black"><b>&nbsp;restructuring</span><br></b>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ restructure/i', '<br><br><span style="font-size: 45px; background-color:red; color:black"><b>&nbsp;restructure</span><br></b>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ clinical hold/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp;clinical hold</span> (65 - 70%)</b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ convertible senior notes/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; convertible senior notes (back off until you see a price)</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ amendment(.*?) to secured credit facilities/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; amendments to secured credit facilities (65%)</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ notice of effectiveness/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; notice of effectiveness (40% till you see the notice)</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ equity investment/i', '<span style="font-size: 15px; background-color:red; color:black"><b>&nbsp; equity investment - look for price of new shares</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ lease termination/i', '<span style="font-size: 15px; background-color:red; color:black"><b>&nbsp; DANGER - Chapter 7 warning - 90%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ redemption of public shares/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; Redemption of Public Shares - 92%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ investor call/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; INVESTOR CALL - CHECK THE DATE &nbsp;</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ strategic update/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; STRATEGIC UPDATE - BE CAREFUL &nbsp;</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ strategic shift/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; STRATEGIC SHIFT - BE CAREFUL &nbsp;</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ attorney general/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; attorney general (if there is an attorney general probe then 45-50%) &nbsp;</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ merger/i', '<span style="font-size: 55px; background-color:red; color:black"><br><br><b>&nbsp; MERGER<br><br> - STAY AWAY</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ take private/i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp; TAKE PRIVATE<br><br> - STAY AWAY</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ preliminary(.*?)outlook/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; Preliminary$1Outlook -</span> <span style="font-size: 12px; background-color:lightgreen; color:black">41% right off the bat, then 48% literally 3 minutes later.  TAKE NO MORE THAN 5% AND BAIL &nbsp;</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ conference call to provide update/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; Conference Call to Provide Update -</span> <span style="font-size: 12px; background-color:lightgreen; color:black">CHECK THE DATE/TIME OF THE CALL &nbsp;</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ seeking alpha/i', '<span style="font-size: 25px; background-color:red; color:black">SEEKING ALPHA &nbsp;</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ fictitious sales/i', '<span style="font-size: 12px; background-color:red; color:black"><b>&nbsp; fictitious sales - STAY AWAY </b></span> &nbsp;', $finalReturn);     
      $finalReturn = preg_replace('/ board of directors/i', '<span style="font-size: 15px; background-color:red; color:black"><b>&nbsp; board of directors - if no big deal then 20% </b></span> &nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ class action/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; class action - 20-23%</b></span> &nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ business combination/i', '<span style="font-size: 55px; background-color:red; color:black"><br><br><b>&nbsp; BUSINESS<br><br> COMBINATION<br></b></span> &nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ annual meeting of shareholders/i', '<span style="font-size: 15px; background-color:red; color:black"><b>&nbsp; annual meeting of shareholders - 40% early</b></span> &nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ transcript/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; transcript </b></span> &nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ share consolidation/i', '<span style="font-size: 65px; background-color:red; color:black"><b>&nbsp; <br><br>REVERSE<br><br><br> SPLIT<br><br> - CHECK<br><br><br> DATE</b></span> &nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ share exchange transaction/i', '<span style="font-size: 20px; background-color:red; color:black"><b>&nbsp; share exchange transaction - 47% </b></span> &nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ closes(.*?)offering/i', '<span style="font-size: 22px; background-color:red; color:black"><b>&nbsp; closes offering - be careful, 24%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ announces pricing/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Announces Pricing </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ late interest payment/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; late interest payment - BACK OFF, POSSIBLE CHAPTER 11 </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q1 loss/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q1 LOSS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q2 loss/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q2 LOSS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q3 loss/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q3 LOSS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q4 loss/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q4 LOSS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ first.quarter/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; FIRST QUARTER </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ second.quarter/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; SECOND QUARTER </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ third.quarter/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; THIRD QUARTER </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ fourth.quarter/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; FOURTH QUARTER </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q1- results/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q1 - RESULTS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q2 - results/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q2 - RESULTS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q3 - results/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q3 - RESULTS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q4 - results/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q4 - RESULTS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q1 earnings/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q1 EARNINGS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q2 earnings/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q2 EARNINGS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q3 earnings/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q3 EARNINGS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q4 earnings/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Q4 EARNINGS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ withdrawal of auditors\' report/i', "<span style=\"font-size: 25px; background-color:red; color:black\"><b>&nbsp; Withdrawal of Auditors' Report - 40\% </b></span>&nbsp;", $finalReturn);
      $finalReturn = preg_replace('/ withdraws audit report/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; withdraws audit report - 40% </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ withdrawing audits/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; withdrawing audits - 40% </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ move to otc/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; MOVE TO OTC - DELISTING - BE CAREFUL </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ corporate update/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; CORPORATE UPDATE - BACK OFF </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ provides update/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; PROVIDES UPDATE - BACK OFF </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ external advisor| external adviser/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; EXTERNAL ADVISOR - BACK OFF </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ turnaround/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; TURNAROUND - BACK OFF </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ clinical.stage/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; CLINICAL STAGE - BACK OFF </b></span>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ ratio change/i', '<span style="font-size: 65px; background-color:red; color:black"><b>&nbsp; <br><br>REVERSE<br><br><br> SPLIT<br><br> - CHECK<br><br><br> DATE</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ 10\-q/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; 10-Q </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ registered direct offering/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; REGISTERED DIRECT OFFERING </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ fda clearance/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; FDA Clearance - back off </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ deficiency in compliance/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; Deficiency in Compliance - CHECK FOR DELISTING</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ net asset value/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; NET ASSET VALUE - 25%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ efficacy data/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; EFFICACY DATA - DRUG NEWS</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ phase 1/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; PHASE 1!!!!</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ phase 2/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; PHASE 2!!!!</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ phase 3/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; PHASE 3!!!! CHECK PIPELINE, IF MANY DRUGS THEN YOU CAN GO EARLY AT 80%!!!</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ to present/i', '<span style="font-size: 65px; background-color: red; color:black"><b><br>TO<br><br>PRESENT<br><br>CHECK<br><br>DATE</b><br></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ to participate/i', '<span style="font-size: 65px; background-color: red; color:black"><b><br>TO<br><br>PARTICIPATE<br><br>CHECK<br><br>DATE</b><br></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ to co.host/i', '<span style="font-size: 65px; background-color: red; color:black"><b><br>TO<br><br>CO-HOST<br><br>CHECK<br><br>DATE</b><br></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ shareholder investigation/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; SHAREHOLDER INVESTIGATION - 19.5%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ announces an investigation/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; ANNOUNCES AN INVESTIGATION - 19.5%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ convertible bonds/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; convertible bonds (back off until you see a price)</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ equity grants/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; EQUITY GRANTS - (20-23% early on)</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ to announce/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; TO ANNOUNCE - CHECK THE DATE </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ to report/i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp; TO<br><br> REPORT<br><br> - CHECK<br><br> DATE </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ to host/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; TO HOST - CHECK THE DATE </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ to release/i', '<span style="font-size: 25px; background-color: #202020; color:white"><b>&nbsp; TO RELEASE - CHECK THE DATE </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ schedules/i', '<span style="font-size: 25px; background-color: #202020; color:white"><b>&nbsp; SCHEDULES - CHECK THE DATE </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ sets date for the release of/i', '<span style="font-size: 25px; background-color: #202020; color:white"><b>&nbsp; SETS DATE FOR THE RELEASE OF - CHECK THE DATE </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ collaboration/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; COLLABORATION - CAREFUL </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ china/i', '<span style="font-size: 65px; background-color: red; color:black"><br><br><b>&nbsp; CHINA </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ taiwan/i', '<span style="font-size: 65px; background-color: red; color:black"><b>&nbsp; TAIWAN </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ hong kong/i', '<span style="font-size: 65px; background-color: red; color:black"><b>&nbsp; HONG KONG </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ kerrisdale/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; Kerrisdale - 65% </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q1 results/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; Q1 RESULTS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q2 results/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; Q2 RESULTS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q3 results/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; Q3 RESULTS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ q4 results/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; Q4 RESULTS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ clinical/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; CLINICAL - DRUG NEWS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ preclinical/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; PRECLINICAL - DRUG NEWS </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ to showcase/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; TO SHOWCASE - CHECK THE DATE </b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ rescue financing/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; RESCUE FINANCING - BE CAREFUL</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ begins trading/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; BEGINS TRADING - 29%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ consider shorting/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; CONSIDER SHORTING - 35%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ liquidity/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; LIQUIDITY - BACK OFF</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/annual report/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; ANNUAL REPORT</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/IPO/', '<span style="font-size: 55px; background-color: red; color:black"><b>&nbsp; IPO</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ call put ratio/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; CALL PUT RATIO - OK AT 20%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ (s-[0-9])/i', '<span style="font-size: 35px; background-color:red; color:black"><b>&nbsp;$1</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/(Files \$.*?M)/i', '<span style="font-size: 25px; background-color: red; color:black"><b>&nbsp; $1 - OFFERING!!!</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ (cuts.*?guidance)/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;$1</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ chapter 22/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;CHAPTER 22</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ (disappointing.*?results)/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;$1</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ (reports.*?results)/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;$1 - IF PRELIMINARY AND NO INCOME/LOSS IS MENTIONED YOU CAN GO IN AT 40%</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ EPS/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;EPS </span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ committee investigation/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; COMMITTEE INVESTIGATION - STAY AWAY</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ (posts.*?data)/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;$1</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ (illegally.*\")/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;$1 - STAY AWAY</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ at+the+market/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;AT THE MARKET - ADJUSTMENT COULD HAPPEN</span></b>&nbsp;', $finalReturn);      
      $finalReturn = preg_replace('/ debt financing/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;DEBT FINANCING - STAY AWAY - FOR DAYS</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/ liquidation/i', '<span style="font-size: 35px; background-color:red; color:black"><b>&nbsp;LIQUIDATION - STAY AWAY</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/\bSPAC\b/i', '<span style="font-size: 35px; background-color:red; color:black"><b>&nbsp;SPAC - STAY AWAY</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/ to begin trading/i', '<span style="font-size: 35px; background-color:red; color:black"><b>&nbsp;TO BEGIN TRADING - CHECK THE DATE</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/ distribution ratios/i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp;DISTRIBUTION<br><br> RATIOS<br><br> - CHECK DATE</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/ distribution date/i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp;DISTRIBUTION<br><br> DATE<br><br> - CHECK DATE</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/ Hindenburg/i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp;HINDENBERG<br><br> RESEARCH<br><br> - STAY AWAY</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/ mentioned cautiously/i', '<span style="font-size: 35px; background-color:red; color:black"><b>&nbsp;MENTIONED CAUTIOUSLY - STAY AWAY</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/ to join /i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;TO JOIN - TREAT AS HIGH RISK, 21-23%</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/ upcoming /i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp;UPCOMING<br><br> - CHECK<br><br> DATE</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/ listing deficiency /i', '<span style="font-size: 55px; background-color:red; color:black"><b>&nbsp;LISTING DEFICIENCY<br><br> - CHECK<br><br> DATE</span></b>&nbsp;', $finalReturn);   
      $finalReturn = preg_replace('/ mentioned as short/i', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp;MENTIONED AS SHORT - BACK OFF</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ transaction support agreement/i', '<span style="font-size: 55px; background-color:red; color:black"><br><br><b>&nbsp;TRANSACTION SUPPORT AGREEMENT - BANKRUPTCY</span><br><br></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ to highlight/i', '<span style="font-size: 65px; background-color:red; color:black"><br><br><b>&nbsp;TO<br><br>HIGHLIGHT<br><br>CHECK<br><br>DATE<br><br></span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ short report/i', '<br><br><span style="font-size: 35px; background-color:red; color:black"><b>SHORT REPORT - STAY AWAY</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ mixed shelf/i', '<span style="font-size: 35px; background-color:red; color:black"><b>MIXED SHELF - OFFERING</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ closing of private placement/i', '<span style="font-size: 35px; background-color:red; color:black"><b>CLOSING OF PRIVATE PLACEMENT</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ files to sell/i', '<span style="font-size: 25px; background-color:red; color:black"><b>FILES TO SELL - OFFERING</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ delays filing/i', '<span style="font-size: 35px; background-color:red; color:black"><b>DELAYS FILING - 40%</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ recapitalization/i', '<span style="font-size: 35px; background-color:red; color:black"><b>RECAPITALIZATION - BANKRUPTCY</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ department of justice/i', '<span style="font-size: 25px; background-color:red; color:black"><b> DEPARTMENT OF JUSTICE - STAY AWAY</span></b>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ license agreements/i', '<span style="font-size: 25px; background-color:red; color:black"><b>LICENSE AGREEMENTS - 40% NEWS UPDATE</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ private placement/i', '<span style="font-size: 25px; background-color:red; color:black"><b>PRIVATE PLACEMENT - CHECK INSIDE ARTICLE FOR PRICE</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ SEC investigation/i', '<span style="font-size: 25px; background-color:red; color:black"><b>SEC INVESTIGATION - STAY AWAY</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ U\.S\. probe/i', '<span style="font-size: 25px; background-color:red; color:black"><b>U.S. PROBE - STAY AWAY</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ to submit/i', '<span style="font-size: 25px; background-color:red; color:black"><b>TO SUBMIT - CHECK DATE - IF IN THE FUTURE THEN ITS OK TO CHASE AT USUAL ENTRY</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ launch/i', '<span style="font-size: 20px; background-color:orange; color:black; "><b>LAUNCH - IF ABOUT TO LAUNCH OR LAUNCH IS SUCCESSFUL, 18-20%.  IF FAILED LAUNCH, 40%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ to supply/i', '<span style="font-size: 20px; background-color:#00ff00; color:black; "><b>TO SUPPLY - THIS IS OK</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ enters partnership/i', '<span style="font-size: 20px; background-color:#00ff00; color:black; "><b>ENTERS PARTNERSHIP - THIS IS OK AT 40%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ announces partnership/i', '<span style="font-size: 20px; background-color:#00ff00; color:black; "><b>ANNOUNCES PARTNERSHIP - THIS IS OK AT 40%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ shareholder update/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>SHAREHOLDER UPDATE - 40%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ granted extension (.*?) listing/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>GRANTED EXTENSION $1 LISTING - 40%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ preliminary purchase/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>PRELIMINARY PURCHASE - 40%</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ patent filing/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>patent filing - 40% news update</b></span>&nbsp;', $finalReturn);
      $finalReturn = preg_replace('/ insolvency/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>INSOLVENCY - STAY AWAY</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ (announces.*?presentation)/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>$1 - CHECK DATE</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ exercise of warrants/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>EXERCISE OF WARRANTS - STAY AWAY</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ (regains .*?compliance)/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>$1 - 30-35%</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ successfully delivers/i', '<span style="font-size: 20px; background-color:#00ff00; color:black; "><b> SUCCESSFULLY DELIVERS - THIS IS OK AT 18-20%</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ notice of allowance/i', '<span style="font-size: 20px; background-color:#00ff00; color:black; "><b> NOTICE OF ALLOWANCE - THIS IS OK AT 18-20%</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ (closes.*loan)/i', '<span style="font-size: 20px; background-color:red; color:black; "><b> $1 - NEWS UPDATE - 40%</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ announces financing/i', '<span style="font-size: 20px; background-color:red; color:black; "><b> ANNOUNCES FINANCING - BACK OFF, COULD BE A SHARE PRICE</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ public offering/i', '<span style="font-size: 25px; background-color:red; color:black; "><b> PUBLIC OFFERING - STAY AWAY</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ share offering/i', '<span style="font-size: 25px; background-color:red; color:black; "><b> SHARE OFFERING - STAY AWAY</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ purchase order/i', '<span style="font-size: 25px; background-color:red; color:black; "><b> PURCHASE ORDER - BACK OFF, EVEN IF IT LOOKS GOOD</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ withdraws appliction/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>WITHDRAWS APPLICATION</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ review options/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>REVIEW OPTIONS</b></span><br><br><span style="font-size: 50px; background-color:red; color:black; "><b>STAY AWAY</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ ceo exits/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>CEO EXITS</b></span><br><br><span style="font-size: 50px; background-color:red; color:black; "><b>STAY AWAY</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ strategic review/i', '<span style="font-size: 25px; background-color:red; color:black; "><b>STRAGETIC REVIEW</b></span><br><br><span style="font-size: 50px; background-color:red; color:black; "><b>STAY AWAY</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ changes name/i', '<span style="font-size: 40px; background-color:red; color:black; "><b>CHANGES NAME</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace(
          '/\b(ends\s+(?:the\s+|its\s+)?contract)\b/i',
          '<span style="font-size: 20px; background-color:red; color:black;"><b>$1 - BACK WAY, WAY OFF, LIKE 70%</b></span>&nbsp;',
          $finalReturn
      );
      $finalReturn = preg_replace('/ customer loss/i', '<span style="font-size: 40px; background-color:red; color:black; "><b>CUSTOMER LOSS - BACK WAY, WAY OFF, LIKE 70%</b></span>&nbsp;', $finalReturn); 
      $finalReturn = preg_replace('/ definitive agreement/i', '<span style="font-size: 40px; background-color:red; color:black; "><b>DEVINITIVE AGREEMENT - CHECK FOR SHARE PRICE.</b></span>&nbsp;', $finalReturn);  
      $finalReturn = preg_replace('/ pivotal study/i', '<span style="font-size: 40px; background-color:red; color:black; "><b>PIVOTAL STUDY - PHASE 3 </b></span>&nbsp;', $finalReturn);  





      $returnArray['dividendCheckDate'] = 0; 
      if (preg_match('/dividend/i', $finalReturn))
      {
        $returnArray['dividendCheckDate'] = 1; 
      }
      $returnArray['checkReportDate'] = 0;
      if (preg_match('/to report/i', $finalReturn))
      {
        $returnArray['checkReportDate'] = 1;
      }
      $returnArray['checkAnnouncementDate'] = 0;
      if (preg_match('/to announce/i', $finalReturn))
      {
        $returnArray['checkAnnouncementDate'] = 1;
      }
      $returnArray['checkPresentationDate'] = 0;
      if (preg_match('/to present/i', $returnHtml))
      {
        $returnArray['checkPresentationDate'] = 1;
      }
      if (preg_match('/to highlight/i', $returnHtml))
      {
        $returnArray['checkHighlightDate'] = 1;
      }
      if (preg_match('/to participate/i', $returnHtml))
      {
        $returnArray['checkParticipationDate'] = 1;
      }


       $message_board = '</font><a target="_blank" onclick="return openPage(this.href)" href="http://finance.yahoo.com/quote/' . $symbol . '/community?ltr=1"> Yahoo Message Boards</a>&nbsp;&nbsp;&nbsp;&nbsp;'; 
      $company_profile = '<a target="_blank" onclick="return openPage(this.href)" href="http://finance.yahoo.com/quote/' . $symbol . '/profile">Yahoo Company</a> &nbsp;'; 
      $yahoo_main_page = '<a target="_blank" href="http://finance.yahoo.com/q?s=' . $symbol . '&ql=1">Yahoo Main</a>&nbsp;&nbsp';
      $fidelity = '<a target="_blank" href="https://digital.fidelity.com/prgw/digital/research/quote/dashboard/summary?symbol=' . $symbol . '">Fidelity</a>&nbsp;&nbsp'; 
      $yahoo_5_day_chart = '<a target="_blank" href="http://finance.yahoo.com/echarts?s=' . $symbol . '+Interactive#symbol=' . $symbol . ';range=5d">5-day Chart for ' . $symbol . '</a><br><br>';
      $google = '<a target="_blank" onclick="return openPage(this.href)" href="https://www.google.com/search?hl=en&gl=us&tbm=nws&authuser=1&q=' . $google_keyword_string . '">Google news</a>';
        $google = preg_replace('/<h1>/', '', $google);
        $google = preg_replace('/<\/h1>/', '', $google);
      $nasdaqInfo = '&nbsp;&nbsp;<a target="_blank" onclick="return openPage(this.href)" href="https://www.nasdaq.com/symbol/' . $symbol . '/sec-filings"> Nasdaq Info</a>&nbsp;&nbsp;'; 
      $streetInsider = '&nbsp;&nbsp;<a target="_blank" onclick="return openPage(this.href)" href="https://www.streetinsider.com/stock_lookup.php?LookUp=Get+Quote&q=' . $symbol . '"> SI</a>&nbsp;&nbsp;'; 

      $streetInsiderScrape = '&nbsp;&nbsp;<a target="_blank" onclick="return openPage(this.href)" href="./scrape-street-insider.php?symbol=' . $symbol . '"> SI Scrape</a>&nbsp;&nbsp;';  




      $splits = '&nbsp;&nbsp;<a target="_blank" onclick="return openPage(this.href)" href="https://www.stocksplithistory.com/?symbol=' . $symbol . '"> Splits</a>&nbsp;&nbsp;'; 

      $marketStackFromDate = getYMDTradeDate(100); 
      $marketStackToDate = getYMDTradeDate(1); 
      $marketStackURL = "https://api.marketstack.com/v2/eod?access_key=d36ab142bed5a1430fcde797063f6b9a&symbols=" . $symbol . "&date_from=" . $marketStackFromDate . "&date_to=" . $marketStackToDate;         
      $marketStackOHLC = '&nbsp;&nbsp;<a target="_blank" onclick="return openPage(this.href)" href= ' . $marketStackURL . '> OHLC</a>&nbsp;&nbsp;&nbsp;&nbsp;'; 

      $seekingAlphaURL = "https://seekingalpha.com/symbol/" . $originalSymbol; 
      $seekingAlpha = '&nbsp;&nbsp;<a target="_blank" onclick="return openPage(this.href)" href= ' . $seekingAlphaURL . '> Seeking Alpha' . '</a>&nbsp;&nbsp;&nbsp;&nbsp;'; 

      $otcMarketsURL = "https://www.otcmarkets.com/stock/" . $symbol . "/profile";
      $otcMarkets = '&nbsp;&nbsp;<a target="_blank" onclick="return openPage(this.href)" href= ' . $otcMarketsURL . '> OTC Markets' . '</a>&nbsp;&nbsp;&nbsp;&nbsp;'; 

      $financialModelingPrep = '&nbsp;&nbsp;<a target="_blank" onclick="return openPage(this.href)" href= ' . $apiUrl . '> FinModelPrepApi' . '</a>&nbsp;&nbsp;&nbsp;&nbsp;'; 

      $eTrade = '&nbsp;&nbsp;<a target="_blank" href="https://www.etrade.wallst.com/v1/stocks/snapshot/snapshot.asp?ChallengeUrl=https://idp.etrade.com/idp/SSO.saml2&reinitiate-handshake=0&prospectnavyear=2011&AuthnContext=prospect&env=PRD&symbol=' . $symbol . '&rsO=new&country=US">E*TRADE news for ' . $symbol . '</a>';

      $cikNumbers = '&nbsp;&nbsp;<a target="_blank" href="https://www.sec.gov/files/company_tickers.json">CIKs</a>';

      $finalReturn = tidyRedLabels($finalReturn);          // rounded labels in the Yahoo Finance / Seeking Alpha news only

      $finalReturn = $yahooDates . $returnCompanyName . $companyWebsite . $sectorCountry . $returnYesterdaysClose . $preMarketYesterdaysClose[0] . "<br>" . "<div style='display: inline-block;'>" . /* $yesterdayVolumeHTML . */ $currentVolumeHTML .  /* $volumeRatioHTML . */ $avgVol10days . /* $avgVolYahoo . */ $company_profile . $yahoo_main_page . $fidelity .  $message_board . $google . $nasdaqInfo . $streetInsider . $streetInsiderScrape . $splits . $marketStackOHLC . $seekingAlpha . $otcMarkets . $financialModelingPrep . $eTrade . $cikNumbers . '<table width="700px"><tr width="575px">' . $finalReturn . '</tr></table>' . $googleNewsFlag . $googleNewsHtmlDOM[0];  

      $tradeHaltsArray = getTradeHalts(); 

      $returnArray['halt_symbol_list'] = $tradeHaltsArray['halt_symbol_list']; 
      $returnArray['currently_halted'] = $tradeHaltsArray['currently_halted']; 
      $returnArray['resuming_today']   = $tradeHaltsArray['resuming_today'];
      $returnArray['final_return'] = $finalReturn;
      $returnArray['cik'] = $cik; 
      $returnArray['description'] = $description; 
      $returnArray['descriptionRegex'] = $descriptionRegex; 
      $returnArray['ceo'] = $ceo; 
      $returnArray['red_flags'] = $redFlag; 
      $returnArray['asian_check'] = $asianCheck;
      $returnArray['asian_surnames']        = isset($chineseSurnames) ? array_values(array_unique($chineseSurnames)) : array();   // for the news-text Asian check in mainscript.js
      $returnArray['asian_country_pattern'] = isset($chineseCityArray) ? $chineseCityArray : '';
      $returnArray['red_flag_text'] = $redFlagText; 

      // Untouched headlines from both feeds, for the Claude dump ----
      $newsClean = array();
      foreach ($yahooCleanNews as $n) {
          $newsClean[] = cleanNewsItem('Yahoo Finance',
                                       isset($n['title'])    ? $n['title']    : '',
                                       isset($n['link'])     ? $n['link']     : '',
                                       isset($n['pub_date']) ? $n['pub_date'] : '');
      }
      foreach ($saCleanNews as $n) {
          $newsClean[] = $n;
      }
      $returnArray['news_clean'] = $newsClean;

      echo json_encode($returnArray); 

} // if ($which_website == "yahoo")
else if ($which_website == "bigcharts")
{
      // Delayed quote from Yahoo Finance (scrape-bigcharts.py) - passed through exactly as the script returns it:
      // pct_down|price|time|day_low|day_low_time|session_date
      $venv_python = '/var/www/html/newslookup/venv/bin/python3';
      $command = escapeshellcmd($venv_python . ' ./pythonscrape/scrape-bigcharts.py ' . $symbol);
      $bigChartsValues = shell_exec($command);

      echo trim((string) $bigChartsValues); 

} // if ($which_website == "bigcharts")
else if ($which_website == "streetinsider")
{
 $url =  "https://www.streetinsider.com/stock_lookup.php?LookUp=Get+Quote&q=$symbol";

      $result = grabEtradeHTML("https://www.streetinsider.com", $url);
      $html = str_get_html("**" + $result + "**");  

      echo "url is $url"; 

}
else if ($which_website == "etrade")
{
      $url =  "www.etrade.wallst.com/v1/stocks/news/search_results.asp?symbol=$symbol&rsO=new";
      $result = grabEtradeHTML("www.etrade.wallst.com", $url);
      $html = str_get_html($result);  
      $eTradeNewsDiv = $html->find('#news_story');

      $returnEtradeHTML = $eTradeNewsDiv[0]; 
      $returnEtradeHTML = preg_replace('/<div class="fRight newsSideWidth t10">(.*)<div class="clear"><\/div>/', '', $returnEtradeHTML); 
      $returnEtradeHTML = preg_replace('/width:306px;/', 'width:600px;', $returnEtradeHTML); 

      echo $returnEtradeHTML; 
}

?>
