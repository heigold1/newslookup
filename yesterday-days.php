<?php
// Shared by newslookup/proxy.php, newslookup/proxy_sec_xml.php and newscheck/newsproxy.php.
// $yesterdayDays = how many calendar days back the last trading day was
// (Sun = 2, Mon = 3, Tue-Fri = 1, the day after a market holiday = more).
// Works out NYSE holidays by rule for any year - nothing to update.

$yesterdayDaysOverride = 0;        // set to a number (e.g. 3) to force it; 0 = work it out automatically

if (!function_exists('nyseHolidays')) {
    function nyseHolidays($y)
    {
        // nth weekday of a month ($dow: 1 = Mon ... 4 = Thu; $n = -1 means the last one)
        $nth = function ($n, $dow, $month) use ($y) {
            if ($n > 0) {
                $first = (int) date('N', mktime(0, 0, 0, $month, 1, $y));
                $day   = 1 + (($dow - $first + 7) % 7) + ($n - 1) * 7;
            } else {
                $last  = (int) date('t', mktime(0, 0, 0, $month, 1, $y));
                $lastW = (int) date('N', mktime(0, 0, 0, $month, $last, $y));
                $day   = $last - (($lastW - $dow + 7) % 7);
            }
            return date('Y-m-d', mktime(0, 0, 0, $month, $day, $y));
        };
        // fixed-date holiday: Saturday -> the Friday before, Sunday -> the Monday after
        $observed = function ($month, $day, $fridayBefore = true) use ($y) {
            $ts = mktime(0, 0, 0, $month, $day, $y);
            $w  = (int) date('N', $ts);
            if ($w == 6) return $fridayBefore ? date('Y-m-d', $ts - 86400) : null;
            if ($w == 7) return date('Y-m-d', $ts + 86400);
            return date('Y-m-d', $ts);
        };
        // Easter Sunday (Anonymous Gregorian algorithm); Good Friday is 2 days before
        $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100; $d = intdiv($b, 4); $e = $b % 4;
        $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $em = intdiv($h + $l - 7 * $m + 114, 31); $ed = (($h + $l - 7 * $m + 114) % 31) + 1;
        $goodFriday = date('Y-m-d', mktime(0, 0, 0, $em, $ed - 2, $y));

        return array_values(array_filter(array(
            $observed(1, 1, false),        // New Year's Day (NYSE stays open the Friday before)
            $nth(3, 1, 1),                 // Martin Luther King Jr. Day
            $nth(3, 1, 2),                 // Presidents' Day
            $goodFriday,                   // Good Friday
            $nth(-1, 1, 5),                // Memorial Day
            $observed(6, 19),              // Juneteenth
            $observed(7, 4),               // Independence Day
            $nth(1, 1, 9),                 // Labor Day
            $nth(4, 4, 11),                // Thanksgiving
            $observed(12, 25),             // Christmas
        )));
    }
}

if (!function_exists('calcYesterdayDays')) {
    function calcYesterdayDays()
    {
        for ($days = 1; $days <= 10; $days++) {
            $ts = strtotime("-" . $days . " days");
            if ((int) date('N', $ts) < 6 && !in_array(date('Y-m-d', $ts), nyseHolidays((int) date('Y', $ts)))) {   // 6 = Sat, 7 = Sun
                return $days;
            }
        }
        return 1;
    }
}

$yesterdayDays = ($yesterdayDaysOverride > 0) ? $yesterdayDaysOverride : calcYesterdayDays();