<?php
// Seeking Alpha news - shared by proxy.php (newslookup) and homework.php (screener homework).
require_once(__DIR__ . '/clean-news-item.php');      // cleanNewsItem()

// Seeking Alpha's own copy of the trade-date helper (never shared with another news source).
// e.g. sa_trade_date(0) = today "Tue, 15 Dec 2026", sa_trade_date(1) = yesterday
function sa_trade_date($daysBack)
{
    $week_day = date('l', strtotime("-" . $daysBack . " days"));
    $week_day = mb_substr($week_day, 0, 3);
    $month_day = date(', d M Y', strtotime("-" . $daysBack . " days"));
    return $week_day . $month_day;
}

// Reads Seeking Alpha's RSS feed. Returns 'html' = the Seeking Alpha News box, and
// 'clean' = the untouched headlines (each with its own 'recent' answer), or null if the feed didn't load.
function getSeekingAlphaNews($symbol, $originalSymbol, $yesterdayDays)
{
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

            // this headline's own recent-news answer for the screener homework - same rule as the colors:
            // today (the page colors it black), any day in between, or the last trading day only if it came out in the PM
            $itemRecent = (strpos($publicationDate, sa_trade_date(0)) !== false);
            for ($i = $yesterdayDays; $i >= 1; $i--)
            {
                if (strpos($publicationDate, sa_trade_date($i)) !== false && ($i != $yesterdayDays || $convertedDate->format("A") == "PM"))
                {
                    $itemRecent = true;
                }
            }

            // Untouched copy, saved BEFORE the title regex rules below
            $cleanItem = cleanNewsItem('Seeking Alpha', $feedItem->title, $feedItem->link, $feedItem->pubDate);
            $cleanItem['recent'] = $itemRecent;
            $saCleanNews[] = $cleanItem;

            $seekingAlphaNews .= "<li ";

            // red/green highlighting for yesterday/today
            for ($i = $yesterdayDays; $i >= 1; $i--)
            {
                if (preg_match('/(' .  sa_trade_date($i) . ')/', $publicationDate))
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

      return array('html' => $seekingAlphaNews, 'clean' => ($rssSeekingAlpha === false) ? null : $saCleanNews);
}



// Seeking Alpha's answer for the screener homework: 'news', 'no_news' or 'unknown' (check by hand).
// Recent = the rule above (the same one as the colors): today, any day in between,
// or the last trading day only if it came out in the PM. No headlines at all = check by hand.
function seekingAlphaNewsStatus($symbol, $yesterdayDays)
{
    $news = getSeekingAlphaNews($symbol, $symbol, $yesterdayDays);
    $GLOBALS['saHomeworkHeadlines'] = is_array($news['clean']) ? $news['clean'] : array();      // every headline, for the bankruptcy check
    if ($news['clean'] === null) {
        return array('status' => 'unknown', 'items' => array(), 'why' => 'Seeking Alpha feed failed');
    }
    if (!count($news['clean'])) {
        return array('status' => 'unknown', 'items' => array(), 'why' => 'no headlines at all - new listing / SPAC merger?');
    }

    $recent = array();
    foreach ($news['clean'] as $n) {
        if (empty($n['recent'])) continue;
        if (preg_match('/\bform\s*(4|144|s-8)\b/i', $n['title'])) continue;     // routine filings aren't news
        $recent[] = array('date_et' => $n['date_et'], 'time_et' => $n['time_et'], 'title' => $n['title'], 'link' => $n['link']);
    }
    if (count($recent)) {
        return array('status' => 'news', 'items' => $recent);
    }
    $out = array('status' => 'no_news', 'items' => array());
    $newestT = 0;                                               // newest headline of any day, for the hover text
    foreach ($news['clean'] as $n) {
        $title = trim((string) $n['title']);
        if (preg_match('/\bform\s*(4|144|s-8)\b/i', $title)) continue;     // routine filings aren't news
        $t = strtotime((string) $n['pub_date_raw']);
        if ($t && $t > $newestT) {
            $newestT = $t;
            $out['newest'] = array('when'  => (new DateTime('@' . $t))->setTimezone(new DateTimeZone('America/New_York'))->format('D M j g:i A'),
                                   'title' => $title);
        }
    }
    return $out;
}