
// Global variables

var windowName1;
var windowName2;
var windowName3;
var windowName4; 
var windowName5; 
var windowName6; 
var windowName7; 
var windowName8; 
var windowName9; 
var windowName10; 

document.addEventListener('DOMContentLoaded', function() {

    document.addEventListener('click', function (e) {
        if (e.target.classList.contains('ignore-btn')) {

            const symbol = e.target.getAttribute('data-symbol');
            const row = e.target.closest('tr');
            row.remove();

            fetch('/newslookup/save-halt-ignore.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ symbol: symbol })
            });

        }
    });

});

// ===================== CLAUDE DUMP =====================
// One central place to keep every API result from the current lookup.
var claudeDump = null;

// ---------- RED FLAG PANEL: a list of messages, each in its own pink box ----------
// Any check can call addRedFlag("...") - the panel turns red as soon as there is one.
var redFlagList = [];
var redFlagHtml = {};              // optional HTML version of a flag (e.g. names linked to their article): {"flag text": "html"}
var redFlagsYahooDone = false;     // "NO RED FLAGS" only shows once the Yahoo pipeline check has actually run
var redFlagPending = {};           // slow background checks: {"news text": "running" | "failed"} - shown as a grey line

function resetRedFlags() {
    redFlagList = [];
    redFlagHtml = {};
    redFlagsYahooDone = false;
    redFlagPending = {};
    renderRedFlags();
}

// html (optional) = what to show in the box instead of the plain text. It must already be escaped.
function addRedFlag(text, html) {
    text = $.trim(String(text || ""));
    if (text && $.inArray(text, redFlagList) === -1) redFlagList.push(text);
    if (text && html) redFlagHtml[text] = html;
    renderRedFlags();
}

// state: "running", "failed", or null when finished. Ignored if the check belongs to an older lookup.
function setRedFlagPending(dump, name, state) {
    if (dump !== claudeDump) return;
    if (state) redFlagPending[name] = state; else delete redFlagPending[name];
    renderRedFlags();
}

// Called at the start of each lookup. The two slow checks only start a few seconds later
// (after the Yahoo and SEC panel calls), so they're marked as running right away.
function markBackgroundChecksPending(dump) {
    setRedFlagPending(dump, "news text", "running");
    setRedFlagPending(dump, "SEC press release", "running");
    setTimeout(function () {                     // safety: if one never finished (or never started), say so
        if (dump !== claudeDump) return;
        $.each(redFlagPending, function (name, st) { if (st === "running") redFlagPending[name] = "failed"; });
        renderRedFlags();
    }, 120000);
}

function renderRedFlags() {
    var $rf = $("#red_flags_container").empty();
        $.each(redFlagList, function (k, t) {
        var $msg = $("<span class='rf-msg'></span>");
        if (redFlagHtml[t]) $msg.html(redFlagHtml[t]); else $msg.text(t);
        $rf.append($msg);
    });
    if (!redFlagList.length && redFlagsYahooDone) $rf.append($("<span class='rf-msg'></span>").text("NO RED FLAGS"));

    var running = [], failed = [];
    $.each(redFlagPending, function (name, st) { (st === "failed" ? failed : running).push(name); });
    if (running.length) $rf.append($("<div class='rf-pending'></div>").text("\u23F3 Still checking: " + running.join(", ")));
    if (failed.length)  $rf.append($("<div class='rf-pending'></div>").text("\u26A0 Didn't finish: " + failed.join(", ") + " - check by hand"));

    $rf.toggleClass("rf-alert", redFlagList.length > 0);
}

// ---------- DELISTING CHECK (delisting_check.php) - runs in the background at the start of every lookup ----------
// The server checks every source listed in delisting_check.php ($DL_SOURCES); each hit becomes a pink box.
function fetchDelistingCheck(symbol) {
    var dump = claudeDump;                                   // the lookup this check belongs to
    dump.delisting = {status: "loading", error: null, sources_checked: [], flags: [], errors: []};
    $.ajax({
        url: "delisting_check.php",
        data: {symbol: symbol},
        dataType: "json",
        timeout: 30000,
        success: function (res) {
            if (dump !== claudeDump) return;                 // a newer lookup has started - ignore this one
            if (!res || !res.ok) {
                dump.delisting.status = "failed";
                dump.delisting.error  = (res && res.error) || "unknown error";
                addRedFlag("DELISTING CHECK FAILED - CHECK BY HAND");
                return;
            }
            dump.delisting.status          = "done";
            dump.delisting.sources_checked = res.sources_checked || [];
            dump.delisting.flags           = res.flags || [];
            dump.delisting.errors          = res.errors || [];
            $.each(dump.delisting.flags,  function (k, f) { if (f.level !== "info") addRedFlag(f.text); });   // "info" = more than a month away
            $.each(dump.delisting.errors, function (k, e) { addRedFlag("DELISTING CHECK FAILED (" + e.source + ") - CHECK BY HAND"); });
        },
        error: function (xhr, textStatus, thrownError) {
            if (dump !== claudeDump) return;
            dump.delisting.status = "failed";
            dump.delisting.error  = "HTTP " + xhr.status + " " + (thrownError || textStatus);
            addRedFlag("DELISTING CHECK FAILED - CHECK BY HAND");
        }
    });
}


// ---------- SPAC MERGER CHECK (spac-check.php) - background, at the start of every lookup ----------
// Built after AGXI (Dec 9 2026): merged with Athena Technology Acquisition Corp. II one week earlier - a loss.
// Merged within SPAC_MODAL_DAYS: big red modal (OK only) + pink box. Within SPAC_FLAG_DAYS: pink box only.
// Older (e.g. HYLN 2020, LCID 2021): Claude dump only.
var SPAC_FLAG_DAYS  = 365;
var SPAC_MODAL_DAYS = 90;

function runSpacCheck(symbol) {
    var dump = claudeDump;                                   // the lookup this check belongs to
    dump.spac = {status: "loading"};
    $.ajax({
        url: "spac-check.php",
        data: {symbol: symbol},
        dataType: "json",
        timeout: 30000,
        success: function (res) {
            if (dump !== claudeDump) return;                 // a newer lookup has started - ignore this one
            if (!res || !res.ok) {
                dump.spac = {status: "failed", error: (res && res.error) || "unknown error"};
                addRedFlag("SPAC CHECK FAILED - CHECK BY HAND");
                return;
            }
            res.status = "done";
            dump.spac = res;
            if (!res.is_spac) return;

            var days = res.days_ago;
            if (days !== null && days > SPAC_FLAG_DAYS) return;    // merged long ago - Claude dump only

            var esc    = function (s) { return $("<div>").text(s).html(); };
            var ago    = (days === null) ? "" : (days <= 0 ? "TODAY" : (days === 1 ? "1 DAY AGO" : days + " DAYS AGO"));
            var parts  = [];                                  // each part: [main words, small detail shown in brackets]
            if (res.former_name)         parts.push(["FORMERLY \u201C" + res.former_name + "\u201D", res.renamed ? "renamed " + res.renamed : ""]);
            if (res.unit_tickers.length) parts.push(["SPAC UNITS " + res.unit_tickers.join(", "), ""]);
            if (res.warrants.length)     parts.push(["WARRANTS " + res.warrants.join(", "), ""]);
            if ($.inArray("industry code 6770 Blank Checks", res.signals) !== -1) parts.push(["STILL A BLANK-CHECK SHELL", "SEC industry code 6770"]);
            var forms = $.map(res.merger_forms, function (n, f) { return n + "\u00D7 " + f; });
            if (forms.length)            parts.push(["MERGER FILINGS", forms.join(", ") + " in the last 2 years"]);

            var asText = function (pt) { return pt[0] + (pt[1] ? " (" + pt[1] + ")" : ""); };
            var asHtml = function (pt) { return esc(pt[0]) + (pt[1] ? " <span style='font-size: 65%; font-weight: normal;'>(" + esc(pt[1]) + ")</span>" : ""); };
            var head   = "SPAC MERGER" + (ago ? " " + ago : "");

            addRedFlag(head + ": " + $.map(parts, asText).join(" \u00B7 "),
                       esc(head) + ": " + $.map(parts, asHtml).join(" &middot; "));

            if (days !== null && days <= SPAC_MODAL_DAYS) {
                $("#spac-title").text(head);
                $("#spac-text").html($.map(parts, asHtml).join("<br>"));
                document.getElementById('spac-modal').style.display = "block";
            }
        },
        error: function (xhr, textStatus, thrownError) {
            if (dump !== claudeDump) return;
            dump.spac = {status: "failed", error: "HTTP " + xhr.status + " " + (thrownError || textStatus)};
            addRedFlag("SPAC CHECK FAILED - CHECK BY HAND");
        }
    });
}


// ---------- YESTERDAY'S BLOW-OFF CHECK (Jay's "leave it alone" pattern) ----------
// e.g. RETO Thu Dec 3: $85.00 high -> $10.37 close, halted 36 times (22 after noon), offering the next morning.
// Any stock: a pink red-flag box. Asian stock: also the big red modal (OK only).
// Every hit is logged once per symbol per day to logs/blowoff-warnings.log, to compare against Jay's recaps.
var BLOWOFF_DROP_PCT       = 50;     // yesterday's close at least this % below yesterday's high
var BLOWOFF_MIN_HALTS      = 2;      // at least this many halts yesterday
var BLOWOFF_AFTERNOON_HALT = true;   // any halt at/after 12:00 PM ET yesterday also counts
var BLOWOFF_RUNUP_PCT      = 50;     // yesterday's high must be at least this % above the previous close (Jay: the chasers at the top)

function runBlowoffCheck(symbol) {
    var dump  = claudeDump;                                   // the lookup this check belongs to
    var ymd   = function (b) { return new Date(b.x).toISOString().slice(0, 10); };
    var today = cdNyParts(Date.now() / 1000).ymd;
    var bars  = $.grep((dump.marketstack && dump.marketstack.ohlc) || [],
                       function (b) { return b && b.x && ymd(b) < today; });     // finished trading days only
    if (!bars.length) return;                                 // no daily price history - nothing to check

    var y   = bars[0];                                        // the previous trading day (Friday, on a Monday)
    var day = ymd(y);

    // Jay's pattern starts with a big run-up: the high must be well above the previous close
    // (no previous day, e.g. a brand-new listing? use that day's open instead)
    var p    = bars[1];
    var base = (p && +p.c > 0) ? +p.c : +y.o;

    var fetchDay = function (url) {                           // resolves with the JSON, or null if the check failed
        var d = $.Deferred();
        $.ajax({
            url: url,
            data: {symbol: symbol, date: day},
            dataType: "json",
            timeout: 30000,
            success: function (res) { d.resolve(res && res.ok ? res : null); },
            error:   function ()    { d.resolve(null); }
        });
        return d.promise();
    };

    // the daily bar is the regular session only - add that day's after-hours (4:00-8:00 PM ET) to the high and the finish
    fetchDay("afterhours-for-date.php").done(function (ah) {
        if (dump !== claudeDump) return;                      // a newer lookup has started - ignore this one

        var ahTraded = !!(ah && ah.trades);
        var highIsAH = ahTraded && +ah.high > +y.h;           // did the high come after the close?
        var high     = highIsAH ? +ah.high : +y.h;            // the day's high, after-hours included
        var finish   = ahTraded ? +ah.last : +y.c;            // where it ended up, after-hours included

        var runUp = (base > 0) ? (high - base) / base * 100 : 0;
        if (runUp < BLOWOFF_RUNUP_PCT) return;                // no run-up - a plain drop isn't a blow-off

        var dropPct = (high > 0) ? (high - finish) / high * 100 : 0;
        if (dropPct < BLOWOFF_DROP_PCT) return;               // it never came back down - a run-up that held isn't a blow-off

        fetchDay("halts-for-date.php").done(function (halts) {   // halts = {count, after_noon, times} or null if the check failed
            if (dump !== claudeDump) return;

            var px     = function (v) { v = +v; return "$" + (v < 1 ? v.toFixed(4) : v.toFixed(2)); };
            var dayPct = (p && +p.c > 0) ? (y.c - p.c) / p.c * 100 : null;
            var ahNote = function (isAH, t) { return isAH ? " after hours" + (t ? " " + t : "") : ""; };
            var parts  = [];                                  // each part: [main words, small detail shown in brackets]

            // the run-up goes first - it's the start of the story
            parts.push(["RAN UP " + runUp.toFixed(0) + "% ABOVE THE " + (p ? "PREVIOUS DAY'S CLOSE" : "DAY'S OPEN"),
                        px(base) + " \u2192 " + px(high) + ahNote(highIsAH, ah && ah.high_time)]);

            // the close-to-close move (display only - it doesn't decide whether the warning fires)
            if (dayPct !== null)
                parts.push([(dayPct >= 0 ? "UP " : "DROPPED ") + Math.abs(dayPct).toFixed(0) + "% FROM THE PREVIOUS DAY'S CLOSE", px(p.c) + " \u2192 " + px(y.c)]);

            parts.push(["FELL " + dropPct.toFixed(0) + "% FROM ITS HIGH",
                        px(high) + " \u2192 " + px(finish) + ahNote(ahTraded, ah && ah.last_time)]);

            if (halts && (halts.count >= BLOWOFF_MIN_HALTS || (BLOWOFF_AFTERNOON_HALT && halts.after_noon > 0)))
                parts.push(["HALTED " + halts.count + "\u00D7", halts.after_noon ? halts.after_noon + " after noon" : ""]);   // extra detail only
            if (!halts) parts.push(["HALT CHECK FAILED - CHECK BY HAND", ""]);
            if (!ah)    parts.push(["AFTER-HOURS CHECK FAILED - CHECK BY HAND", ""]);

            var esc    = function (s) { return $("<div>").text(s).html(); };
            var asText = function (pt) { return pt[0] + (pt[1] ? " (" + pt[1] + ")" : ""); };
            var asHtml = function (pt) { return esc(pt[0]) + (pt[1] ? " <span style='font-size: 65%; font-weight: normal;'>(" + esc(pt[1]) + ")</span>" : ""); };

            var when    = cdDayLabel(day).toUpperCase();
            var text    = "BLOW-OFF " + when + ": " + $.map(parts, asText).join(" \u00B7 ");
            var ac      = dump.yahoo && dump.yahoo.asian_check;
            var isAsian = !!(ac && (ac.country_is_asian || (ac.description_countries || []).length));

            dump.blowoff = {day: day, text: text, asian: isAsian, halts: halts, afterhours: ah};
            addRedFlag(text, "BLOW-OFF " + esc(when) + ": " + $.map(parts, asHtml).join(" &middot; "));

            // modal for ALL stocks now; the title still calls out Asian ones
            $("#blowoff-title").html(isAsian ? "ASIAN STOCK &middot; BLOW-OFF YESTERDAY" : "BLOW-OFF YESTERDAY");
            $("#blowoff-text").html(esc(when) + ":<br>" + $.map(parts, asHtml).join("<br>"));
            document.getElementById('blowoff-modal').style.display = "block";

            var logKey = "blowoffLogged-" + today + "-" + symbol;       // log each symbol once per day
            try { if (localStorage.getItem(logKey)) return; localStorage.setItem(logKey, "1"); } catch (e) {}
            fetch('log-blowoff.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ symbol: symbol, level: isAsian ? "modal" : "flag", text: text })
            });
        });
    });
}

// ---------- ASIAN NAMES IN THE NEWS ----------
// The profile check (proxy.php) only sees the company's own officers. This one reads the NEW headlines, the fetched
// article text and the recent 8-K press releases - e.g. board members or a merger partner's people named in a release.
// It uses the SAME surname list as proxy.php (sent over as yahoo.asian_surnames), but only matches capitalized
// "First Last" pairs, so normal English words don't count. One pink box, updated as more text arrives.

function removeRedFlag(text) {
    redFlagList = $.grep(redFlagList, function (t) { return t !== text; });
    delete redFlagHtml[text];
    renderRedFlags();
}

function cdEsc(s) {                              // plain text -> safe HTML
    return String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
}

function cdPhpRegexToJs(p) {                     // "/\b(china|japan)\b/i" -> /\b(china|japan)\b/gi
    var m = /^\/(.*)\/([a-z]*)$/.exec(String(p || ""));
    if (!m) return null;
    try { return new RegExp(m[1], "g" + (m[2].indexOf("i") >= 0 ? "i" : "")); } catch (e) { return null; }
}

// Is the company being talked about right next to this spot in the text?
// Matches the company's core name ("Microsoft Corporation" -> "Microsoft"), its first word if that's distinctive,
// or the ticker in capitals ("MSFT").
var CD_NAME_WINDOW = 150;                        // characters either side of the name

function cdCompanyNearMatcher(companyName, ticker) {
    var esc = function (s) { return s.replace(/[.*+?^${}()|[\]\\]/g, "\\$&"); };
    var core = cdPlain(companyName).replace(/\(.*?\)/g, " ")
        .replace(/\b(common stock|ordinary shares?|american depositary shares?|ads|class [a-z]|inc|incorporated|corp|corporation|co|company|ltd|limited|plc|llc|lp|holdings?|group|sa|nv|ag|the)\b\.?/gi, " ")
        .replace(/[.,&]/g, " ").replace(/\s+/g, " ").trim();
    var generic = {china: 1, american: 1, global: 1, first: 1, united: 1, international: 1, national: 1, general: 1,
                   great: 1, golden: 1, smart: 1, green: 1, asia: 1, pacific: 1, digital: 1, world: 1, new: 1};
    var parts = [];
    if (core) parts.push(esc(core).replace(/ /g, "\\s+"));
    var first = core.split(" ")[0] || "";
    if (first.length >= 4 && !generic[first.toLowerCase()]) parts.push(esc(first));
    var nameRe   = parts.length ? new RegExp("\\b(" + parts.join("|") + ")\\b", "i") : null;
    var tickerRe = ticker ? new RegExp("\\b" + esc(String(ticker).toUpperCase()) + "\\b") : null;   // capitals only
    return function (text, start, end) {
        var w = text.slice(Math.max(0, start - CD_NAME_WINDOW), end + CD_NAME_WINDOW);
        return !!((nameRe && nameRe.test(w)) || (tickerRe && tickerRe.test(w)));
    };
}

function runNewsAsianCheck(dump) {
    if (!dump || dump !== claudeDump) return;               // a newer lookup has started - ignore
    var yh = dump.yahoo || {};
    var surnames = yh.asian_surnames || [];
    var countryRe = cdPhpRegexToJs(yh.asian_country_pattern);

    // surnames that are also everyday English words - skipped in news text (they still count in the profile check)
    var skip = {he: 1, you: 1, long: 1, song: 1, won: 1, ping: 1, wing: 1, hang: 1, bo: 1, di: 1, ma: 1, mi: 1, sun: 1, ze: 1};
    var set = {};
    $.each(surnames, function (k, s) { s = String(s).toLowerCase(); if (!skip[s]) set[s] = 1; });

    // {text, link, own} - link = the article / filing the text came from; own = the company's own SEC filing
    var texts = [];
    $.each(dump.last_new_items || [], function (k, it) { if (it.title) texts.push({text: String(it.title), link: it.link || "", own: it.src === "SEC"}); });
    $.each((dump.articles && dump.articles.items) || [], function (k, a) { if (a.ok && a.text) texts.push({text: String(a.text), link: a.link || "", own: false}); });
    $.each((dump.sec_docs && dump.sec_docs.press_releases) || [], function (k, pr) { if (pr.text) texts.push({text: String(pr.text), link: pr.link || "", own: true}); });

    // in other people's news, only count a name if the company itself is mentioned right next to it
    var nearCompany = cdCompanyNearMatcher((dump.etrade && dump.etrade.company_name) || "", dump.ticker);

    var names = {}, countries = {};                         // names: {"First Last": link of the first text it was found in}
    $.each(texts, function (k, src) {
        var t = src.text;
        var words = [], m, wre = /[A-Z][a-z]+(?:-[A-Z]?[a-z]+)?/g;
        while ((m = wre.exec(t)) !== null) words.push({w: m[0], start: m.index, end: m.index + m[0].length});
        for (var i = 0; i + 1 < words.length; i++) {
            var a = words[i], b = words[i + 1];
            if (!/^ +$/.test(t.slice(a.end, b.start))) continue;          // must be "First Last" with only a space between
            var pair = a.w + " " + b.w;
            if (pair === "Hong Kong") continue;                           // a place, counted under countries
            if (set[a.w.toLowerCase()] || set[b.w.toLowerCase()]) {
                if (!src.own && !nearCompany(t, a.start, b.end)) continue;   // e.g. a competitor's CEO in a news article
                if (!(pair in names) || (!names[pair] && src.link)) names[pair] = src.link;   // keep the first link found
            }
        }
        if (countryRe) {
            var c;
            countryRe.lastIndex = 0;
            while ((c = countryRe.exec(t)) !== null) {
                if (!src.own && !nearCompany(t, c.index, c.index + c[0].length)) continue;   // e.g. "chip supply from Taiwan" in a general news article
                var ck = c[0].toLowerCase();
                if (!(ck in countries) || (!countries[ck] && src.link)) countries[ck] = src.link;   // keep the first link found
            }
        }
    });

    var nameList = Object.keys(names), countryList = Object.keys(countries);
    dump.asian_news = {texts_checked: texts.length, names: nameList, countries: countryList, name_links: names};

    if (dump.asian_news_flag) removeRedFlag(dump.asian_news_flag);        // replace the previous box, if any
    dump.asian_news_flag = null;

    var flag = null, flagHtml = null;
    if (!surnames.length && texts.length) {
        flag = "ASIAN NAME CHECK ON THE NEWS COULDN'T RUN (no surname list - profile didn't load) - CHECK BY HAND";
    } else if (nameList.length || countryList.length) {
        var more     = nameList.length > 10 ? " +" + (nameList.length - 10) + " more" : "";
        var mentions = countryList.length ? " | MENTIONS: " + countryList.join(", ").toUpperCase() : "";
        var mentionsHtml = countryList.length ? " | MENTIONS: " + $.map(countryList, function (c) {
            return countries[c]
                ? '<a href="' + cdEsc(countries[c]) + '" target="_blank" rel="noopener">' + cdEsc(c.toUpperCase()) + '</a>'
                : cdEsc(c.toUpperCase());
        }).join(", ") : "";
        var shown    = nameList.slice(0, 10).join(", ") + more;
        var shownHtml = $.map(nameList.slice(0, 10), function (n) {
            return names[n]
                ? '<a href="' + cdEsc(names[n]) + '" target="_blank" rel="noopener">' + cdEsc(n) + '</a>'
                : cdEsc(n);
        }).join(", ") + cdEsc(more);
        flag     = (nameList.length ? "ASIAN NAMES IN NEW NEWS: " + shown     : "NEW NEWS MENTIONS ASIA") + mentions;
        flagHtml = (nameList.length ? "ASIAN NAMES IN NEW NEWS: " + shownHtml : "NEW NEWS MENTIONS ASIA") + mentionsHtml;
    }
    if (flag) {
        dump.asian_news_flag = flag;
        addRedFlag(flag, flagHtml);
    }

    runBankruptcyCheck(dump);                                // same texts: Chapter 11 / bankruptcy on a NYSE / AMEX stock
}


// ---------- BANKRUPTCY NEWS ON A NYSE / NYSE AMERICAN (AMEX) STOCK ----------
// Jay, on LVWR: "Asking me about LVWR on the NYSE with chapter 11 implications?"
// Looks at the last BANKRUPTCY_NEWS_DAYS days of headlines (Yahoo, Seeking Alpha, StreetInsider, SEC filings),
// the fetched text of the NEW articles and the company's own 8-K press releases.
// A hit: a red flag + the big red modal (OK only), shown once per lookup. Runs again each time more text
// arrives (it's called from runNewsAsianCheck), so the flag fills in as the articles and press releases load.
var BANKRUPTCY_NEWS_DAYS = 30;
var BANKRUPTCY_RE = /\b(chapter\s*(?:7|11|15)\b|bankrupt(?:cy|cies)?\b|insolven(?:t|cy)\b|receivership\b|debtor[- ]in[- ]possession\b|restructuring support agreement\b)/i;

function cdIsNyseOrAmex(ex) {                    // E*TRADE's primaryExchange code
    ex = String(ex || "").toUpperCase().replace(/[^A-Z]/g, "");
    return /^(NYSE|NYS|NYQ|NYSEMKT|NYSEAMERICAN|AMEX|ASE|ASQ)$/.test(ex);
}

function runBankruptcyCheck(dump) {
    if (!dump || dump !== claudeDump) return;               // a newer lookup has started - ignore
    var ex = dump.etrade && dump.etrade.exchange;
    if (!cdIsNyseOrAmex(ex)) return;                        // NYSE / AMEX only (Nasdaq and OTC are left alone)
    var exName = "NYSE/AMEX";

    var since = Date.now() / 1000 - BANKRUPTCY_NEWS_DAYS * 86400;
    var nearCompany = cdCompanyNearMatcher((dump.etrade && dump.etrade.company_name) || "", dump.ticker);
    var hits = [];                                          // {where, snip, link}

    // the first mention in one text (needCompany: in other people's articles, the company must be named right next to it)
    var check = function (where, text, link, needCompany) {
        text = String(text || "");
        var re = new RegExp(BANKRUPTCY_RE.source, "gi"), m;
        while ((m = re.exec(text)) !== null) {
            if (needCompany && !nearCompany(text, m.index, m.index + m[0].length)) continue;
            var s = Math.max(0, m.index - 80), e = Math.min(text.length, m.index + m[0].length + 80);
            var snip = (s > 0 ? "\u2026" : "") + text.slice(s, e).replace(/\s+/g, " ").trim() + (e < text.length ? "\u2026" : "");
            hits.push({where: where, snip: snip, link: link || ""});
            return;
        }
    };

    $.each(dump.last_all_items || [], function (k, it) {
        if (it.sec === null || it.sec < since) return;      // recent headlines only
        if (it.src === "SEC" && /\b1\.03\b/.test(it.title || "")) {   // 8-K item 1.03 = Bankruptcy or Receivership
            hits.push({where: "SEC " + it.when, snip: it.title + " - item 1.03 = BANKRUPTCY OR RECEIVERSHIP", link: it.link || ""});
            return;
        }
        check(it.src + " " + it.when, it.title, it.link, false);
    });
    $.each((dump.articles && dump.articles.items) || [], function (k, a) { if (a.ok && a.text) check("Article", a.text, a.link, true); });
    $.each((dump.sec_docs && dump.sec_docs.press_releases) || [], function (k, pr) { if (pr.text) check("SEC press release", pr.text, pr.link, false); });

    dump.bankruptcy = {exchange: ex, hits: hits};
    if (dump.bankruptcy_flag) removeRedFlag(dump.bankruptcy_flag);        // replace the previous box, if any
    dump.bankruptcy_flag = null;
    if (!hits.length) return;

    var shown = hits.slice(0, 2);                           // just the 2 most recent
    var more  = hits.length > shown.length ? " +" + (hits.length - shown.length) + " more" : "";
    var linked = function (h, style) {
        var t = cdEsc(h.where) + ": " + cdEsc(h.snip);
        return h.link ? '<a href="' + cdEsc(h.link) + '" target="_blank" rel="noopener"' + (style ? ' style="' + style + '"' : '') + '>' + t + '</a>' : t;
    };

    var flag = "CHAPTER 11 / BANKRUPTCY NEWS ON A " + exName + " STOCK: " + $.map(shown, function (h) { return h.where + ": " + h.snip; }).join(" | ") + more;
    var flagHtml = "CHAPTER 11 / BANKRUPTCY NEWS ON A " + cdEsc(exName) + " STOCK: " + $.map(shown, function (h) { return linked(h, ""); }).join(" | ") + cdEsc(more);
    dump.bankruptcy_flag = flag;
    addRedFlag(flag, flagHtml);

    $("#bankruptcy-title").html("CHAPTER 11 / BANKRUPTCY NEWS &middot; " + cdEsc(exName));
    $("#bankruptcy-text").html($.map(shown, function (h) {
        return '<div style="margin: 0 0 12px 0;">' + linked(h, "color: white;") + '</div>';
    }).join("") + (more ? '<div>' + cdEsc(more) + '</div>' : ''));
    if (!dump.bankruptcy_modal_shown) {                     // pop up once per lookup; later runs just update the text
        dump.bankruptcy_modal_shown = true;
        document.getElementById('bankruptcy-modal').style.display = "block";
    }
}

function newClaudeDump(ticker) {
    return {
        ticker: ticker,
        startedAt: new Date().toLocaleString(),

        // ---- yesterday_close.php (E*TRADE quote) ----
        etrade: {
            raw: null,                       // exact text E*TRADE sent back (kept so errors are visible)
            error: null,                     // filled in if the call failed or returned no data
            prev_close: null,
            low: null,
            high: null,
            bid: null,
            last_trade: null,
            extended_hour_last_trade: null,
            ten_day_volume: null,
            total_volume: null,
            company_name: null,
            exchange: null,             
            server_now_epoch: null,   // server clock (seconds) at lookup time - used to age the headlines
            server_now_et: null,      // same moment in New York time, e.g. "Mon, 17 Nov 2025 9:42:10 AM EST"
            market_session: null      // pre-market / market open / after hours / closed
        },

        // ---- marketstack-api-historical-data.php (daily OHLC history) ----
        marketstack: {
            raw: null,                       // exact text Marketstack sent back
            error: null,                     // filled in if the call failed
            symbol_used: null,               // symbol actually used (Pink Sheet 5-letter retries drop a letter)

            // close-to-close % change (day_1 = last trading day)
            day_1: null, day_2: null, day_3: null, day_4: null, day_5: null,
            // % the day's low got below the previous day's close
            day_1_low: null, day_2_low: null, day_3_low: null, day_4_low: null, day_5_low: null,
            // volume ratio vs. the previous day
            day_1_volume: null, day_2_volume: null, day_3_volume: null, day_4_volume: null, day_5_volume: null,
            // actual share volume
            day_1_total_volume: null, day_2_total_volume: null, day_3_total_volume: null,
            day_4_total_volume: null, day_5_total_volume: null,

            day_1_recovery: null,            // % the last day's close bounced off its low
            yest_volume: null,
            five_day_average_volume: null,
            penny_to_dollar: null,
            new_stock: null,
            count: null,                     // number of trading days of history returned
            ohlc: null                       // [{x: date ms, o, h, l, c, v}, ...] newest first
        },

        // ---- proxy.php which_website=bigcharts (actually yfinance via scrape-bigcharts.py) ----
        // Deliberately 15-minute-delayed, to measure how fast the stock is dropping.
        bigcharts: {
            raw: null,                       // exact text returned, e.g. "-40.48|2.75|15:44:00"
            error: null,                     // filled in if the call failed, or NF / ERR came back
            pct_change: null,                // % of the 15-min-ago candle's low vs. previous close
            price: null,                     // that candle's low (4 decimals under $1)
            time: null,                      // that candle's time (New York time)
            day_low: null,                   // lowest price of the day up to 15 min ago - PRE-MARKET INCLUDED
            day_low_time: null,              // when that low happened (New York time)
            session_date: null               // the trading day these candles belong to, e.g. "2026-11-13"
        },                                   // <-- this was "}" - now "},"

        // ---- proxy.php which_website=yahoo (profile, news, halts, red-flag check) ----
        yahoo: {
            raw: null,                       // exact text returned
            error: null,                     // filled in if the call failed

            final_return: null,              // the whole right-hand panel as HTML (profile, volume, links, news)
            description: null,               // company business description
            descriptionRegex: null,          // description as HTML with keywords highlighted
            ceo: null,
            cik: null,                       // SEC company ID

            red_flags: null,                 // true/false from the Claude red-flag check
            red_flag_text: null,             // that check's explanation

            asian_check: null,               // {country, country_is_asian, description_countries, executives_checked, executives_matched}

            // 1 = this phrase appears in the news, so check the date
            dividendCheckDate: null,         // "dividend"
            checkReportDate: null,           // "to report"
            checkAnnouncementDate: null,     // "to announce"
            checkPresentationDate: null,     // "to present"
            checkHighlightDate: null,        // "to highlight"
            checkParticipationDate: null,    // "to participate"

            // market-wide halt lists from the Nasdaq Trader feed
            halt_symbol_list: null,          // every symbol halted today
            currently_halted: null,          // {SYMBOL: reason code} halted right now
            resuming_today: null,            // {SYMBOL: reason code} deep halts resuming today

            // THIS ticker's halt status, worked out from the lists above
            halted_today: null,              // true if this ticker was halted at any point today
            currently_halted_reason: null,   // reason code if halted right now, otherwise null
            resuming_today_reason: null,      // reason code if it's a deep halt resuming today, otherwise null

            news_clean: null   
        },

        // ---- proxy_sec_xml.php (StreetInsider news + SEC filings + sector count) ----
        sec: {
            raw: null,                       // exact text the server sent back
            error: null,                     // filled if the call failed
            html: null,                      // the left-bottom panel HTML (has the old regex labels - NOT for the dump)
            industry: null,                  // this stock's industry, from your sector table
            industryCount: null,             // how many stocks in that industry are in your sector table

            // 1 = this phrase appears in the StreetInsider news, so check the date
            dividendCheckDate: null,
            checkReportDate: null,
            checkAnnouncementDate: null,
            checkPresentationDate: null,
            checkHighlightDate: null,
            checkParticipationDate: null,

            corporate_action: null,          // from your corporateActionsStocks list, e.g. "REVERSE SPLIT 3 TRADING DAYS AGO"

            sec_filings_clean: null,         // step B - untouched SEC filings
            streetinsider_clean: null        // step C - untouched StreetInsider headlines
        },

        // ---- claude_dump_sec.php (background: press-release text + going-concern lines from sec.gov) ----
        sec_docs: {
            status: null,                    // "loading" / "done" / "failed"
            error: null,
            press_releases: null,            // recent 8-K / 6-K: [{form, items, date_et, time_et, epoch, link, exhibit, text, full_length, going_concern_lines}]
                        going_concern: null              // latest 10-Q / 10-K / 20-F: {form, date_et, time_et, link, chars_searched, substantial_doubt, lines}
        },

        // ---- claude_dump_articles.php (background: text of the NEW non-SEC news articles) ----
        articles: {
            status: null,                    // "loading" / "done" / "failed" / "none"
            error: null,
            items: null                      // [{link, ok, chars, text, error}]
        }
        // (more sources get added here as we go)
    };
}

// ===================== CLAUDE DUMP: TEXT BUILDER =====================
// Turns claudeDump into one plain-text block to paste into Claude.
// FACTS AND FLAGS ONLY - the trading rules live in the briefing notes, never in here.

var CD_NEW_NEWS_CUTOFF_HOUR   = 15;   // NEW news = published after 3:00 PM ET ...
var CD_NEW_NEWS_CUTOFF_MINUTE = 0;    // ... on the previous trading day ("late afternoon")

var CD_DAY_NAMES   = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
var CD_MONTH_NAMES = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

function cdNum(v) {                                   // "3.44" -> 3.44, "2,258,111" -> 2258111, junk -> null
    var n = parseFloat(String(v).replace(/,/g, ""));
    return isNaN(n) ? null : n;
}

function cdMoney(v) {                                 // 3.4 -> "$3.40", 0.0345 -> "$0.0345"
    var n = cdNum(v);
    if (n === null) return "n/a";
    return "$" + (n >= 1 ? n.toFixed(2) : n.toFixed(4));
}

function cdPctNum(price, base) {                      // % change from base to price, as a number
    var p = cdNum(price), b = cdNum(base);
    if (p === null || b === null || b === 0) return null;
    return (p - b) / b * 100;
}

function cdPct(price, base) {                         // same, as text: "-29.9%"
    var x = cdPctNum(price, base);
    if (x === null) return "n/a";
    return (x >= 0 ? "+" : "") + x.toFixed(1) + "%";
}

function cdSignedPct(v) {                             // "-25.54" -> "-25.54%", "DV0" stays "DV0"
    var n = cdNum(v);
    if (n === null) return String(v);
    return (n >= 0 ? "+" : "") + n.toFixed(2) + "%";
}

function cdShares(v) {                                // 2258111 -> "2,258,111"
    var n = cdNum(v);
    return n === null ? "n/a" : Math.round(n).toLocaleString("en-US");
}

function cdPlain(html) {                              // strip HTML tags and extra spaces
    return $.trim($("<div>").html(html || "").text()).replace(/\s+/g, " ");
}

function cdAge(nowSec, thenSec) {                     // "2d 11h ago", "3h 12m ago", "45m ago"
    var s = Math.max(0, nowSec - thenSec);
    var d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60);
    if (d >= 7) return d + "d ago";
    if (d > 0)  return d + "d " + h + "h ago";
    if (h > 0)  return h + "h " + m + "m ago";
    return m + "m ago";
}

function cdNyParts(sec) {                             // New York date, hour and weekday of an epoch (seconds)
    var parts = {};
    $.each(new Intl.DateTimeFormat("en-US", {timeZone: "America/New_York", hourCycle: "h23",
            year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", weekday: "short"})
            .formatToParts(new Date(sec * 1000)), function (i, p) { parts[p.type] = p.value; });
    return {ymd: parts.year + "-" + parts.month + "-" + parts.day, hour: parseInt(parts.hour, 10), weekday: parts.weekday};
}

function cdNyEpoch(ymd, hour, minute) {               // epoch (seconds) of a New York wall-clock time
    var p = ymd.split("-");
    var guess = Date.UTC(+p[0], +p[1] - 1, +p[2], hour + 5, minute) / 1000;   // assume EST (UTC-5)
    if (cdNyParts(guess).hour !== hour) guess -= 3600;                         // no - it's EDT (UTC-4)
    return guess;
}

function cdDayLabel(ymd) {                            // "2026-11-13" -> "Fri 13 Nov"
    var p = ymd.split("-");
    var d = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2], 12));
    return CD_DAY_NAMES[d.getUTCDay()] + " " + d.getUTCDate() + " " + CD_MONTH_NAMES[d.getUTCMonth()];
}

function cdShortWhen(dateEt, timeEt) {                // "Fri, 13 Nov 2026" + "8:09 PM EST" -> "Fri 13 Nov 8:09 PM EST"
    var m = /^(\w{3}), (\d{1,2}) (\w{3}) \d{4}$/.exec($.trim(dateEt || ""));
    return (m ? m[1] + " " + parseInt(m[2], 10) + " " + m[3] : (dateEt || "?")) + " " + (timeEt || "");
}

function buildClaudeDump() {
    var cd = claudeDump;
    if (!cd) return "No lookup has been run yet.";
    var et = cd.etrade, ms = cd.marketstack, bc = cd.bigcharts, yh = cd.yahoo, sec = cd.sec;
    var L = [];       // the output, one line per entry
    var i;

    // ---------- NOW (server clock; browser clock if the E*TRADE call failed) ----------
    var nowSec  = cdNum(et.server_now_epoch);
    var nowText = et.server_now_et;
    var session = et.market_session || "unknown";
    if (!nowSec) {
        nowSec  = Math.floor(Date.now() / 1000);
        nowText = new Date().toLocaleString("en-US", {timeZone: "America/New_York"}) + " ET (browser clock - the E*TRADE call failed)";
    }
    var now = cdNyParts(nowSec);

    // ---------- the trading day the NEW-news cutoff hangs off ----------
    // Marketstack only has days the market really traded (holidays skipped), and its newest bar is never today.
    var tradingDays = $.map(ms.ohlc || [], function (bar) {
        return (bar && bar.x) ? new Date(bar.x).toISOString().slice(0, 10) : null;
    });
    var refDay = null;
    if (now.weekday !== "Sat" && now.weekday !== "Sun" && now.hour >= 16) {
        refDay = now.ymd;                                   // after the 4 PM close, today IS the last trading day
    } else {
        for (i = 0; i < tradingDays.length; i++) {
            if (tradingDays[i] < now.ymd) { refDay = tradingDays[i]; break; }
        }
    }
    if (!refDay) {                                          // no Marketstack data - fall back to the previous weekday
        var back = nowSec - 86400;
        while (cdNyParts(back).weekday === "Sat" || cdNyParts(back).weekday === "Sun") back -= 86400;
        refDay = cdNyParts(back).ymd;
    }
    var cutoffSec  = cdNyEpoch(refDay, CD_NEW_NEWS_CUTOFF_HOUR, CD_NEW_NEWS_CUTOFF_MINUTE);
    var ch = CD_NEW_NEWS_CUTOFF_HOUR, cm = CD_NEW_NEWS_CUTOFF_MINUTE;
    var cutoffText = cdDayLabel(refDay) + " " + ((ch % 12) || 12) + ":" + (cm < 10 ? "0" : "") + cm + (ch < 12 ? " AM" : " PM") + " ET";

    // ---------- prices ----------
    var refClose = cdNum($("#yestCloseText").val()) || cdNum(et.prev_close);    // the same close your screen uses
    var current, currentSource;
    if (session === "market open") {
        current = cdNum(et.last_trade);
        currentSource = "last trade";
    } else {
        current = cdNum(et.extended_hour_last_trade) || cdNum(et.last_trade);
        currentSource = "extended-hours last trade";
    }
    var company = cdPlain(et.company_name);

    // ---------- HEADER ----------
    L.push("=== CLAUDE DUMP: " + String(cd.ticker || "").toUpperCase() + " - " + company + (et.exchange ? " (" + et.exchange + ")" : "") + " ===");
    L.push("NOW: " + nowText + " - " + session);
    L.push("Apply the rules in my briefing notes. This dump gives you FACTS and FLAGS from my software only - it does not repeat my rules.");
    L.push("All prices, percentages and ages were calculated by my software - use them as given. All times are New York time.");
    L.push("");
    L.push("START YOUR ANSWER WITH THESE TWO LINES:");
    L.push("FAST DROP (Jay): __%   — base tier if it drops fast; use the 5%-bounce bump-down");
    L.push("SLOW / NO FAST DROP (Claude): __%   — red-flag-adjusted tier");
    L.push("Then brief point form: KEY NEWS / RULES APPLIED / WARNINGS. Always say whether going-concern doubt EXISTS (see SEC DOCUMENTS below). Keep it short and pastable.");
    L.push("SPEED MATTERS - I'm trading live. Answer from this dump first: the press release, article text and going-concern lines are already in it.");
    L.push("Only search the web or open a link if a NEW headline has no text here AND it could change the tier.");
    L.push("If you're unsure whether a rule applies, choose the DEEPER (safer) tier and say UNSURE plus why, in one line.");

    // ---------- PRICE ACTION ----------
    L.push("");
    L.push("--- PRICE ACTION ---");
    L.push("Reference close (today's drop is measured from this): " + cdMoney(refClose));
    L.push("Current price (E*TRADE real-time, " + currentSource + "): " + cdMoney(current) + " (" + cdPct(current, refClose) + ")");
    L.push("E*TRADE day low: " + cdMoney(et.low) + " (" + cdPct(et.low, refClose) + ")   high: " + cdMoney(et.high) + "   bid: " + cdMoney(et.bid));
    var vol = cdNum(et.total_volume), avgVol = cdNum(et.ten_day_volume);
    L.push("Volume today: " + cdShares(vol) + " shares" + (vol !== null && avgVol ? " = " + (vol / avgVol).toFixed(1) + "x the 10-day average (" + cdShares(avgVol) + ")" : ""));

    var bcOk    = !bc.error && cdNum(bc.price) !== null;
    var bcStale = (bcOk && bc.session_date && bc.session_date !== now.ymd) ? " - from " + cdDayLabel(bc.session_date) + ", not today" : "";
    if (bcOk) {
        L.push("Delayed quote (15 min old, Yahoo): " + cdMoney(bc.price) + " at " + String(bc.time).slice(0, 5) + bcStale);
        if (cdNum(bc.day_low) !== null) {
            L.push("Delayed low of the day (pre-market included): " + cdMoney(bc.day_low) + " at " + String(bc.day_low_time).slice(0, 5) + " (" + cdPct(bc.day_low, refClose) + ")" + bcStale);
        }
    } else {
        L.push("Delayed quote: not available (" + cdPlain(String(bc.error || "no data")) + ")");
    }

    // ---------- JAY'S FAST-DROP CHECK ----------
    var penny = (refClose !== null && refClose < 1) || (current !== null && current < 1);
    var threshold = penny ? 15 : 10;
    L.push("");
    L.push("--- JAY'S FAST-DROP CHECK (for reference) ---");
    L.push("Threshold: " + threshold + "% below the delayed price or the delayed low" + (penny ? " (penny stock)" : " (15% if penny - including if your entry price lands under $1.00)"));
    if (bcOk && current !== null && !bcStale) {
        var vsPrice = cdPctNum(current, bc.price), vsLow = cdPctNum(current, bc.day_low);
        if (vsPrice !== null) L.push("Current vs delayed price: " + vsPrice.toFixed(1) + "% -> " + (vsPrice <= -threshold ? "MET" : "not met"));
        if (vsLow !== null)   L.push("Current vs delayed low of the day: " + vsLow.toFixed(1) + "% -> " + (vsLow <= -threshold ? "MET" : "not met"));
    } else {
        L.push("Not available right now (no delayed quote from today).");
    }

    // ---------- LAST 5 TRADING DAYS ----------
    L.push("");
    L.push("--- LAST 5 TRADING DAYS (Marketstack) ---");
    for (i = 1; i <= 5; i++) {
        L.push((tradingDays[i - 1] ? cdDayLabel(tradingDays[i - 1]) : "Day " + i) + ": close " + cdSignedPct(ms["day_" + i])
             + " | low " + cdSignedPct(ms["day_" + i + "_low"]) + " (vs the close before)"
             + " | volume " + ms["day_" + i + "_volume"] + "x the day before (" + cdShares(ms["day_" + i + "_total_volume"]) + " shares)");
    }
    if (cdNum(ms.day_1_recovery) !== null) L.push("The last day closed " + ms.day_1_recovery + "% above its low.");
    L.push("Trading history: " + (ms.count || 0) + " trading days in the last 100 calendar days" + (ms.new_stock ? " - NEW STOCK (hasn't traded a full month)" : ""));

    // ---------- FLAGS ----------
    L.push("");
    L.push("--- FLAGS FROM MY SOFTWARE ---");
    var d1 = cdNum(ms.day_1), d1v = cdNum(ms.day_1_volume), why = [];
    if (d1v !== null && d1v >= 5) why.push("volume was " + d1v.toFixed(2) + "x the day before");
    if (d1 !== null && d1 >= 25)  why.push("it closed +" + d1.toFixed(2) + "% vs the day before");
    L.push("HIGH-RISK (last trading day" + (tradingDays[0] ? ", " + cdDayLabel(tradingDays[0]) : "") + "): " + (why.length ? "YES - " + why.join("; ") : "no"));
    L.push("Penny stock: " + (penny ? "YES" : "no") + " (reference close " + cdMoney(refClose) + ", current " + cdMoney(current) + ")");

    var halt = yh.currently_halted_reason ? "CURRENTLY HALTED (reason " + yh.currently_halted_reason + ")"
             : yh.resuming_today_reason   ? "deep halt RESUMING TODAY (reason " + yh.resuming_today_reason + ")"
             : yh.halted_today            ? "was halted earlier today"
             : "not halted today";
    L.push("Halts: " + halt);
    var dl = cd.delisting;
    if (!dl || dl.status === "loading") {
        L.push("Delisting check: STILL LOADING - click CLAUDE DUMP again in a few seconds");
    } else if (dl.status !== "done") {
        L.push("Delisting check: FAILED (" + cdPlain(String(dl.error || "unknown error")) + ") - delisting NOT checked");
    } else {
        L.push("Delisting check (" + (dl.sources_checked || []).join(", ") + "): "
             + (dl.flags.length ? $.map(dl.flags, function (f) { return f.text + (f.level === "info" ? " [more than a month away]" : ""); }).join(" | ") : "nothing found"));
        $.each(dl.errors, function (k, e) { L.push("Delisting check - SOURCE FAILED, not checked: " + e.source + " (" + e.error + ")"); });
    }

    var sp = cd.spac;
    if (!sp || sp.status === "loading") {
        L.push("SPAC check: STILL LOADING - click CLAUDE DUMP again in a few seconds");
    } else if (sp.status !== "done") {
        L.push("SPAC check: FAILED (" + cdPlain(String(sp.error || "unknown error")) + ") - SPAC merger NOT checked");
    } else if (!sp.is_spac) {
        L.push("SPAC check (SEC EDGAR): no sign of a SPAC merger" + (sp.error ? " (" + sp.error + ")" : "")
             + (sp.sic_desc ? " - SEC industry: " + sp.sic_desc : ""));
    } else {
        var spBits = [];
        if (sp.former_name)         spBits.push("formerly \"" + sp.former_name + "\"" + (sp.renamed ? ", renamed " + sp.renamed + (sp.days_ago !== null ? " (" + sp.days_ago + " days ago)" : "") : ""));
        if (sp.unit_tickers.length) spBits.push("SPAC units: " + sp.unit_tickers.join(", "));
        if (sp.warrants.length)     spBits.push("warrants: " + sp.warrants.join(", "));
        var spForms = $.map(sp.merger_forms, function (n, f) { return n + "x " + f; });
        if (spForms.length)         spBits.push("merger filings (2 yrs): " + spForms.join(", "));
        if (sp.sic_desc)            spBits.push("SEC industry now: " + sp.sic_desc);
        L.push("SPAC check (SEC EDGAR): WENT PUBLIC VIA SPAC MERGER - " + spBits.join(" | "));
    }

    L.push("Corporate action list: " + (sec.corporate_action || "none"));
    L.push("Industry: " + (sec.industry || "n/a") + " - " + (sec.industryCount || 0) + " stocks in this industry on my sector list");
    L.push("Pipeline check (healthcare industries only): "
         + (cdPlain(yh.red_flag_text) || "n/a").replace(/PHARMACEUTICAL WITH 2 OR LESS DRUGS IN PIPELINE/i, "2 OR FEWER DRUGS/PRODUCTS IN PIPELINE"));

    var ac = yh.asian_check;
    if (ac) {
        L.push("Asian check: country " + ac.country + (ac.country_is_asian ? " - ASIAN COUNTRY" : "")
             + " | description mentions: " + (ac.description_countries.length ? ac.description_countries.join(", ") : "none")
             + " | executives with Asian-pattern surnames: " + (ac.executives_matched.length ? ac.executives_matched.join(", ") : "none")
             + " (of " + ac.executives_checked + " checked" + (ac.officers_source ? ", names from " + ac.officers_source.toUpperCase().replace("+", " + ") : "")
             + "; surname match only - may include Western names like Lee or Kim)");
        if (ac.executives_list && ac.executives_list.length) {
            L.push("Officers/directors/10% owners checked: " + ac.executives_list.join("; "));
        }
    } else {
        L.push("Asian check: not available (the company profile didn't load)");
    }

    var an = cd.asian_news;
    L.push("Asian check (NEW headlines + article + press release text): " + (!an
         ? "not run yet (articles / SEC text still loading - click CLAUDE DUMP again in a few seconds)"
         : "names " + (an.names.length ? an.names.join(", ") : "none")
           + " | countries " + (an.countries.length ? an.countries.join(", ") : "none")
           + " (" + an.texts_checked + " texts checked; capitalized name pairs matched against my surname list - check each name yourself)"));

    var scf = sec.sec_filings_clean, si = sec.streetinsider_clean;
    L.push("SEC filings: " + (scf ? (scf.found ? "loaded" : scf.status) : "not loaded"));
    L.push("StreetInsider: " + (!si ? "not available this time"
                              : si.length ? si.length + " headlines loaded"
                              : "NO headlines (the feed may have been rate-limited - that is NOT the same as no news)"));

    var problems = [];
    $.each({"E*TRADE": et.error, "Marketstack": ms.error, "Delayed quote": bc.error, "Yahoo": yh.error, "SEC/StreetInsider": sec.error},
        function (name, err) { if (err) problems.push(name + ": " + cdPlain(String(err)).slice(0, 120)); });
    if (problems.length) L.push("DATA PROBLEMS (treat missing data with caution): " + problems.join(" | "));

    // ---------- NEWS: Yahoo + Seeking Alpha + StreetInsider + SEC, newest first ----------
    var items = [];
    $.each(yh.news_clean || [], function (k, n) {
        var t = Date.parse(n.pub_date_raw);
        items.push({sec: isNaN(t) ? null : t / 1000, src: (n.source === "Seeking Alpha" ? "SA" : "Yahoo"),
                    when: cdShortWhen(n.date_et, n.time_et), title: n.title, link: n.link});
    });
    $.each(si || [], function (k, n) {
        items.push({sec: cdNum(n.epoch), src: "StreetInsider", when: cdShortWhen(n.date_et, n.time_et), title: n.title, link: n.link});
    });
    $.each((scf && scf.filings) || [], function (k, f) {
        items.push({sec: cdNum(f.epoch), src: "SEC", when: cdShortWhen(f.date_et, f.time_et),
                    title: "Form " + f.form + (f.items ? " (items " + f.items + ")" : "") + ((f.form_name && f.form_name !== f.form) ? " - " + f.form_name : ""),
                    link: f.link});
    });

    var seen = {};                                          // drop exact duplicate headlines
    items = $.grep(items, function (it) {
        var key = $.trim(it.title || "").toLowerCase().replace(/\s+/g, " ");
        if (!key || seen[key]) return false;
        seen[key] = true;
        return true;
    });
    items.sort(function (a, b) { return (b.sec || 0) - (a.sec || 0); });

    function newsLine(it, withLink) {
        var line = "[" + (it.sec ? cdAge(nowSec, it.sec) : "age unknown") + "]  " + it.when + "  " + it.src + "  " + $.trim(it.title).replace(/\s+/g, " ");
        return (withLink && it.link) ? line + "\n      " + it.link : line;
    }

    var newItems = $.grep(items, function (it) { return it.sec !== null && it.sec >= cutoffSec; });
    var oldItems = $.grep(items, function (it) { return !(it.sec !== null && it.sec >= cutoffSec); });
    cd.last_new_items   = newItems;          // kept for COPY LINKS and the article fetch
    cd.last_all_items   = items;             // every headline/filing, newest first - for the bankruptcy check
    cd.last_cutoff_text = cutoffText;
    cd.last_cutoff_sec  = cutoffSec;         // kept for the Seeking Alpha headlines in the EARN prompt

    L.push("");
    L.push("--- NEW NEWS: since " + cutoffText + " (this is what's moving it today) ---");
    if (newItems.length) { $.each(newItems, function (k, it) { L.push(newsLine(it, true)); }); }
    else { L.push("(none - no headlines or filings since the cutoff)"); }

    var phrases = [];
    $.each(["dividend", "to report", "to announce", "to present", "to highlight", "to participate"], function (k, phrase) {
        $.each(newItems, function (j, it) {
            if ((it.title || "").toLowerCase().indexOf(phrase) !== -1) { phrases.push('"' + phrase + '"'); return false; }
        });
    });
    if (phrases.length) L.push("Date phrases in the NEW headlines (check the dates): " + phrases.join(", "));

    L.push("");
    L.push("--- OLDER NEWS: already digested by the market - background only ---");
    L.push("(Still flag anything with a date that matters going forward: delisting, offering, reverse split, going concern.)");
    if (oldItems.length) { $.each(oldItems, function (k, it) { L.push(newsLine(it, false)); }); }
    else { L.push("(none)"); }

    L.push("");
    L.push("--- HOW TO READ THE NEWS ---");
    L.push("- Ignore headlines about other companies, UNLESS it's a competitor and the news is about a competing product.");
    L.push("- Group headlines about the same event. For EACH distinct event, read one primary source (the press release, the SEC filing,");
    L.push("  or its text in the ARTICLE TEXT / SEC DOCUMENTS sections). Repeats of an event you've already read can be skipped.");
    L.push("- Never judge by the headline alone. Vague ones (\"gives update on...\", \"announces...\", \"reports Q3 results\") can hide the real story.");
    L.push("- For anything that could move the stock, SIZE IT against the company: what share of its staff, revenue, customers, assets or");
    L.push("  cash is affected, and how final or certain is it? (A 5% layoff and an 85% layoff are completely different news.)");
    L.push("- You can't open links inside this pasted dump. The NEW-news links are also in my message as plain text - open those.");
    L.push("  For any other article, search for its exact headline.");
    L.push("- Seeking Alpha is paywalled - use the press release text in SEC DOCUMENTS instead.");

    // ---------- ARTICLE TEXT (NEW news, fetched in the background) ----------
    var ar = cd.articles || {};
    L.push("");
    L.push("--- ARTICLE TEXT for the NEW news (fetched by my software) ---");
    if (ar.status === "none") {
        L.push("(no NEW articles to fetch - SEC filings are in SEC DOCUMENTS, Seeking Alpha is paywalled)");
    } else if (!ar.status) {
        L.push("Not fetched (the lookup didn't get that far).");
    } else if (ar.status === "loading") {
        L.push("STILL LOADING when this was copied - click CLAUDE DUMP again in a few seconds.");
    } else if (ar.status !== "done") {
        L.push("Could not fetch the articles (" + (ar.error || "unknown error") + ") - use the links in my message.");
    } else {
        var titles = {};
        $.each(newItems, function (k, it) { if (it.link) titles[it.link] = it.when + "  " + it.src + "  " + $.trim(it.title).replace(/\s+/g, " "); });
        $.each(ar.items || [], function (k, a) {
            L.push("");
            L.push(">> " + (titles[a.link] || a.link));
            L.push(a.ok ? a.text : "(could not read it: " + a.error + " - use the link in my message)");
        });
    }


    // ---------- SEC DOCUMENTS (fetched from sec.gov in the background) ----------
    var sd = cd.sec_docs || {};
    L.push("");
    L.push("--- SEC DOCUMENTS (fetched from sec.gov by my software - no need to open these links) ---");
    if (!sd.status) {
        L.push("Not fetched (the lookup didn't get that far) - going concern NOT checked.");
    } else if (sd.status === "loading") {
        L.push("STILL LOADING when this was copied - click CLAUDE DUMP again in a few seconds to get the press release and going-concern check.");
    } else if (sd.status !== "done") {
        L.push("Could not fetch SEC documents (" + (sd.error || "unknown error") + ") - going concern NOT checked.");
    } else {
        var gc = sd.going_concern;
        if (gc && !gc.error) {
            L.push("GOING CONCERN - latest " + gc.form + " (filed " + cdShortWhen(gc.date_et, gc.time_et) + ", " + cdShares(gc.chars_searched) + " characters searched).");
            L.push("Judge from these sentences whether the company says substantial doubt EXISTS, or whether it's standard boilerplate:");
            if (gc.lines && gc.lines.length) { $.each(gc.lines, function (k, s) { L.push("  > " + s); }); }
            else { L.push("  (no mention of \"going concern\" or \"substantial doubt\" anywhere in it)"); }
        } else {
            L.push("GOING CONCERN: " + (gc ? gc.form + " could not be read (" + gc.error + ")" : "no 10-Q / 10-K / 20-F on file") + " - NOT checked.");
        }
        if (sd.press_releases && sd.press_releases.length) {
            $.each(sd.press_releases, function (k, pr) {
                L.push("");
                L.push("SEC FILING - Form " + pr.form + (pr.items ? " (items " + pr.items + ")" : "") + ", filed " + cdShortWhen(pr.date_et, pr.time_et)
                     + " [" + (pr.epoch >= cutoffSec ? "NEW" : "older - already digested") + "]" + (pr.exhibit ? " - " + pr.exhibit : "") + ":");
                L.push(pr.text || "(no text)");
            });
        } else {
            L.push("");
            L.push("PRESS RELEASES: no 8-K / 6-K filed in the last 5 days.");
        }
    }


    // ---------- COMPANY ----------
    L.push("");
    L.push("--- COMPANY ---");
    L.push(company + (et.exchange ? " (" + et.exchange + ")" : "") + (ac ? " - " + ac.country : ""));
    L.push("Industry: " + (sec.industry || "n/a") + "   CEO: " + (cdPlain(yh.ceo) || "n/a"));
    L.push(cdPlain(yh.description) || "(no description)");

    return L.join("\n");
}

function copyClaudeDump() {
    var text = buildClaudeDump();
    var box = document.getElementById("prepareChatGPT");
    box.value = text;
    $(box).select();
    try {
        var successful = document.execCommand('copy');
        console.log('Claude dump copy was ' + (successful ? 'successful' : 'unsuccessful') + ' (' + text.length + ' characters)');
    } catch (err) {
        console.log('Oops, unable to copy the Claude dump');
    }
}

// Starts the sec.gov fetch for the Claude dump in the BACKGROUND (async), right after the Yahoo call.
// It isn't done on the button click because the browser only allows copying to the clipboard
// for a few seconds after a click - too short to wait for sec.gov.
function fetchClaudeDumpSecDocs(cik) {
    var dump = claudeDump;                           // the lookup this fetch belongs to
    dump.sec_docs.status = "loading";
    $.ajax({
        url: "claude_dump_sec.php",
        data: {cik: cik},
        dataType: "json",
        timeout: 90000,
        success: function (data) {
            if (data && data.ok) {
                $.extend(dump.sec_docs, data);
                dump.sec_docs.status = "done";
                runNewsAsianCheck(dump);                 // Asian names / countries in the 8-K press release text
                setRedFlagPending(dump, "SEC press release", null);
            } else {
                dump.sec_docs.status = "failed";
                dump.sec_docs.error = (data && data.error) || "unknown error";
                setRedFlagPending(dump, "SEC press release", "failed");
            }
        },
        error: function (xhr, textStatus, thrownError) {
            dump.sec_docs.status = "failed";
            dump.sec_docs.error = "HTTP " + xhr.status + " " + (thrownError || textStatus);
            setRedFlagPending(dump, "SEC press release", "failed");
        }
    });
}

// Copies ONLY the NEW-news links - short enough to paste as plain message text next to the dump.
// (Claude can open links typed in the message, but not links inside a pasted attachment.)
function copyClaudeLinks() {
    if (!claudeDump) return;
    buildClaudeDump();                               // works out which items are NEW
    var items = claudeDump.last_new_items || [];
    var L = ["Links for the NEW news in the attached CLAUDE DUMP for " + String(claudeDump.ticker || "").toUpperCase()
           + " (since " + claudeDump.last_cutoff_text + "):"];
    $.each(items, function (k, it) {
        if (it.link) L.push(it.when + " " + it.src + ": " + $.trim(it.title).replace(/\s+/g, " ").slice(0, 90) + "\n" + it.link);
    });
    if (L.length === 1) L.push("(none - no NEW news since the cutoff)");
    var text = L.join("\n");
    var box = document.getElementById("prepareChatGPT");
    box.value = text;
    $(box).select();
    try {
        var successful = document.execCommand('copy');
        console.log('Claude links copy was ' + (successful ? 'successful' : 'unsuccessful') + ' (' + (L.length - 1) + ' links)');
    } catch (err) {
        console.log('Oops, unable to copy the Claude links');
    }
}

// Fetches the TEXT of the NEW news articles in the BACKGROUND, right after the SEC panel call
// (by then every news source is in). Skips SEC filings (already in SEC DOCUMENTS) and Seeking Alpha (paywalled).
var CD_MAX_ARTICLES = 15;

function fetchClaudeDumpArticles() {
    var dump = claudeDump;                           // the lookup this fetch belongs to
    buildClaudeDump();                               // works out which items are NEW
    var urls = [];
    $.each(dump.last_new_items || [], function (k, it) {
        if (!it.link || it.src === "SEC") return;
        if (/seekingalpha\.com|sec\.gov|streetinsider\.com\/SEC\+Filings/i.test(it.link)) return;
        if (urls.length < CD_MAX_ARTICLES) urls.push(it.link);
    });
    if (!urls.length) {
        dump.articles.status = "none";
        runNewsAsianCheck(dump);                     // still check the NEW headlines themselves
        setRedFlagPending(dump, "news text", null);  // nothing to fetch - done
        return;
    }
    dump.articles.status = "loading";
    $.ajax({
        url: "claude_dump_articles.php",
        type: "POST",
        data: {urls: urls},
        dataType: "json",
        timeout: 90000,
        success: function (data) {
            if (data && data.ok) {
                dump.articles.items = data.articles;
                dump.articles.status = "done";
                runNewsAsianCheck(dump);                 // Asian names / countries in the article text
                setRedFlagPending(dump, "news text", null);
            } else {
                dump.articles.status = "failed";
                dump.articles.error = (data && data.error) || "unknown error";
                setRedFlagPending(dump, "news text", "failed");
            }
        },
        error: function (xhr, textStatus, thrownError) {
            dump.articles.status = "failed";
            dump.articles.error = "HTTP " + xhr.status + " " + (thrownError || textStatus);
            setRedFlagPending(dump, "news text", "failed");
        }
    });
}

// One line at the top of every prompt (STOCK: SYMBOL - COMPANY NAME), so each Claude chat shows which stock it's about.
// It reads the current lookup (claudeDump), so the buttons in proxy.php / proxy_sec_xml.php / newscheck don't need to pass anything new.
function promptStockHeader(symbol) {
    var sym = String(symbol || "");
    if (!/^[A-Za-z.\-]{1,10}$/.test(sym)) {          // no symbol passed, or a link got passed by mistake -> use the current lookup's ticker
        sym = (claudeDump && claudeDump.ticker) ? String(claudeDump.ticker) : "";
    }
    var name = (claudeDump && claudeDump.etrade && claudeDump.etrade.company_name) ? String(claudeDump.etrade.company_name).trim() : "";
    return "STOCK: " + (sym ? sym.toUpperCase() : "(unknown symbol)") + (name ? " - " + name : "") + "\n\n";
}

function prepareChatGPTQuestion(symbol, link)
{

    var randomBillion = Math.floor(Math.random() * 1000000001);


    var message = promptStockHeader() + ` - Can you go through the following link (symbol is ` + symbol + `) and tell me if there are any red flags, 
    like any mention of bankruptcy, insolvency, dissolving of assets or subsidiaries, major layoffs,  
    is going to begin trading on the OTC or Pink Sheets within a day/week/couple weeks (i.e. delist), shutting down operations, 
    or a risk of an upcoming share offering or share dilution (i.e S-1, S-2, 424B3, notice of effectiveness, etc...), 
    pharmaceutical drug news (i.e. phase 1/2/3 results, of which even good results can still cause the stock to drop), 
    corporate turnaround efforts, any kind of shutdown, or anything similar to that? 

    Maybe a delisting notice where the delisting is months away (mentioned in the article), or an earnings net income where they simply didn't make as much as what was estimated, 
    or maybe losing a client/contract, or maybe an investigation by the Department of Justice or other governmental entity.  

    If there are no red flags found, just say 'No red flags found' with a brief point-form description of what the article generally is about.  
    And if there are no red flags about a particlar area, don't worry about telling me about it (i.e. you don't need to say 'No mention of bankruptcy', etc...).  

    Also - don't take into account news from other articles (unless you see a delisting date!), only focus on what is spoken about in this article.  
    So don't worry about like 'in another article I found from last week, they declared a quarterly net loss ', etc... 

    And please be brief, just make it in point form.  Here is the filing link: ` + link + `?rand=` + randomBillion + `

    Please start your answer with two lines:
    FAST DROP (Jay): __%   — base tier if it drops fast; use the 5%-bounce bump-down
    SLOW / NO FAST DROP (Claude): __%   — red-flag-adjusted tier
    Then the brief point-form details, and always say whether going-concern language appears.

    Also - can you please make your response pastable, so I can just paste it into my notes in my software? 

    Also, use the color emoji markers (🟥🟧🟨🟩⬜) in your pastable response, to highlight things that need to be pointed out.  Here is the color key:

    🟥 Red (white text): STAY AWAY, delisting dates within weeks, confirmed going concern, Chapter 11, SPAC first day
    🟧 Orange: serious red flags (defaults, equity lines, delisting determinations, guidance cuts, toxic dilution)
    🟨 Yellow: mild flags or things to check
    🟩 Green: offsets and positives
    ⬜ Grey: couldn't check / not applicable

    Please make sure the entire answer is pastable (i.e. include the "FAST DROP", "SLOW / NO FAST DROP (Claude)" section in the pastable area as well)

`

    ; 

    document.getElementById("prepareChatGPT").value = message;

        var copyTextarea = $("#prepareChatGPT");
        copyTextarea.select();

        try {
          var successful = document.execCommand('copy');
          var msg = successful ? 'successful' : 'unsuccessful';
          console.log('Copying text command was ' + msg);
        } catch (err) {
          console.log('Oops, unable to copy');
        }
}


function prepareNumDaysTradedChatGPT(symbol, numDaysTraded)
{
    var message = promptStockHeader() + ` - My OHLC API data is telling me that there are only ` + numDaysTraded + ` days traded for ticker symbol ` + symbol + `.  Is that true (i.e. is it an entirely new symbol/company) or is it simply taking on a new symbol because of a merger/acquisition, and therefore it's not an entirely new ticker symbol/company?

    I need to be careful here, as stocks whose companies have just come off the back-end of a SPAC merger can drop literally 65% in an hour, so I need to know any kind of red flags I can find. 

    `; 
    
    document.getElementById("prepareChatGPT").value = message;

    var copyTextarea = $("#prepareChatGPT");
    copyTextarea.select();

    try {
      var successful = document.execCommand('copy');
      var msg = successful ? 'successful' : 'unsuccessful';
      console.log('Copying text command was ' + msg);
    } catch (err) {
      console.log('Oops, unable to copy');
    }
}

function chatGPTHalts(symbol)
{
    var message = promptStockHeader() + ` is currently halted. My coach's strategy for halts is: 

    When a stock is halted, as long as there are no red  flags with the company, my coach will put in an order at 10% under the halt price during the halt, in case it drops that far afterwards when the stock is released from the halt, (which it often does). 

    However if there are red flags with the company, then it risks going through a series of "waterfall halts", in that case please warn me with what you find. 

    But if there are no serious red flags with the company then let me know and I'll go put in an order at 10% under the halt price. 

    Don't worry about going back multiple days for news, only check and see if there is any news that came out this morning or in the after-hours last night. 

    Also - I won't send you anything that is pending news, as we have to wait and see what the news is before we place our order, so that's an entirely different ballpark. 

    So can you inspect this ` + symbol + ` and tell me if it's safe to do a halts trade today? `; 
    
    document.getElementById("prepareChatGPT").value = message;

    var copyTextarea = $("#prepareChatGPT");
    copyTextarea.select();

    try {
      var successful = document.execCommand('copy');
      var msg = successful ? 'successful' : 'unsuccessful';
      console.log('Copying text command was ' + msg);
    } catch (err) {
      console.log('Oops, unable to copy');
    }
}

// Seeking Alpha headlines for the EARN prompt - the same list as the "Seeking Alpha News" panel, newest first.
// NEW = since the Claude dump cutoff (3:00 PM ET on the previous trading day): today, last night, previous afternoon.
// Anything older is marked (older), up to SA_PROMPT_MAX_OLDER of them.
var SA_PROMPT_EXTRA_DAYS = 2;     // also list older headlines from this many trading days before the cutoff, marked (older)
var SA_PROMPT_MAX_OLDER  = 15;    // safety cap on how many older ones

function saHeadlinesForPrompt() {
    var yh = (claudeDump && claudeDump.yahoo) || {};
    if (!yh.news_clean) return "Seeking Alpha headlines: none found (the lookup hadn't loaded the news yet).";

    buildClaudeDump();                                   // works out the NEW-news cutoff
    var cutoffSec = claudeDump.last_cutoff_sec || 0;
    // after the 4 PM close the Claude dump moves its cutoff to 3 PM TODAY - for this prompt, today's headlines stay NEW,
    // so step back to 3 PM on the trading day BEFORE today
    var todayYmd = cdNyParts(Date.now() / 1000).ymd;
    if (cutoffSec && cdNyParts(cutoffSec).ymd === todayYmd) {
        var prevDay = null;
        $.each((claudeDump.marketstack && claudeDump.marketstack.ohlc) || [], function (k, bar) {   // real trading days (skips holidays)
            var d = (bar && bar.x) ? new Date(bar.x).toISOString().slice(0, 10) : null;
            if (d && d < todayYmd && (!prevDay || d > prevDay)) prevDay = d;
        });
        if (!prevDay) {                                  // no Marketstack data - previous weekday
            var back = cutoffSec - 86400;
            while (cdNyParts(back).weekday === "Sat" || cdNyParts(back).weekday === "Sun") back -= 86400;
            prevDay = cdNyParts(back).ymd;
        }
        cutoffSec = cdNyEpoch(prevDay, CD_NEW_NEWS_CUTOFF_HOUR, CD_NEW_NEWS_CUTOFF_MINUTE);
    }

    // older headlines go back SA_PROMPT_EXTRA_DAYS more weekdays before the cutoff (e.g. Mon 3 PM -> Thu 3 PM)
    var olderCutoffSec = cutoffSec, extraDays = 0;
    while (extraDays < SA_PROMPT_EXTRA_DAYS) {
        olderCutoffSec -= 86400;
        var wd = cdNyParts(olderCutoffSec).weekday;
        if (wd !== "Sat" && wd !== "Sun") extraDays++;
    }

    var rows = [];
    $.each(yh.news_clean, function (k, n) {
        if (n.source !== "Seeking Alpha" || !$.trim(n.title || "")) return;
        var t = Date.parse(n.pub_date_raw);
        rows.push({sec: isNaN(t) ? 0 : t / 1000, n: n});
    });
    rows.sort(function (a, b) { return b.sec - a.sec; });

    var L = [], older = 0;
    $.each(rows, function (k, r) {
        var isNew = r.sec > 0 && r.sec >= cutoffSec;
        if (!isNew && (r.sec < olderCutoffSec || ++older > SA_PROMPT_MAX_OLDER)) return;   // too old, or too many
        var time = String(r.n.time_et || "").replace(/\s+[A-Z]{2,4}$/, "");      // "1:02 PM EST" -> "1:02 PM"
        var when = $.trim((r.n.date_et || "") + " " + time) || "(no date)";
        L.push("- " + when + " - " + $.trim(r.n.title).replace(/\s+/g, " ") + (isNew ? "" : " (older)"));
    });

    if (!L.length) return "Seeking Alpha headlines: none found.";
    return "Seeking Alpha headlines:\n" + L.join("\n");
}


function prepareChatGPTEarn(link) {

var saHeadlines = saHeadlinesForPrompt();

var message = promptStockHeader() + `Can you go through the following article and A) Tell me if it is an earnings net income or loss, and B) If it is an earnings net income, look at other factors about the company and tell me if my 40% entry is safe, or if there are red flags that suggest that I should go lower than 40% (i.e 52.5%)?  Or maybe there are even additional news articles today (or last night, or late in the afternoon on the previous trading day) talking about significant layoffs, or the loss of a major customer, etc... that would make it worse than a typical earnings net income/loss.  The link is ${link}

${saHeadlines}

Just to brief you - we already know that the reason why an earnings net income stock is dropping is because they EPS wasn't as high as expected.  We understand this go into those at 40%.  I need to know of any other red flags that may affect the price. For example, the cut their dividends from $0.15/share to $0.01/share, mass layoffs, guidance problems, delisting risk, etc... 

Also - for earnings net loss - we just default those to 50%.  

I'm mostly concerned about going in to a net income/loss stock too early (i.e. 40% for a net income when there are other red flags that suggest a lower price, or 50% for a net loss when there are other red flags that suggest a lower price).

Also - don't take into account news from other articles (unless you see a delisting date!) unless they are from today, or last night, or late in the afternoon of the previous trading day.  Only focus on what is spoken about in this article.  So don't worry about like 'in another article I found from last week, they declared a quarterly net loss ', etc...

But you CAN be like 'in another article I found from this morning, one of their competitors came out with a product similar to it's _____, (etc...)'.  Which would then suggest a lower entry than a typical 40% for net earnings, 50% for net loss. 

Please be brief, just a couple points in point form, and then the suggested tier# and percentage, as I am day trading and my time is very limited.  

Please start your answer with two lines:
FAST DROP (Jay): __%   — base tier if it drops fast; use the 5%-bounce bump-down
SLOW / NO FAST DROP (Claude): __%   — red-flag-adjusted tier
Then the brief point-form details, and always say whether going-concern language appears.

Also - can you please make your response pastable, so I can just paste it into my notes in my software? 

Also, use the color emoji markers (🟥🟧🟨🟩⬜) in your pastable response, to highlight things that need to be pointed out.  Here is the color key:

🟥 Red (white text): STAY AWAY, delisting dates within weeks, confirmed going concern, Chapter 11, SPAC first day
🟧 Orange: serious red flags (defaults, equity lines, delisting determinations, guidance cuts, toxic dilution)
🟨 Yellow: mild flags or things to check
🟩 Green: offsets and positives
⬜ Grey: couldn't check / not applicable

Please make sure the entire answer is pastable (i.e. include the "FAST DROP", "SLOW / NO FAST DROP (Claude)" section in the pastable area as well)

`;

    document.getElementById("prepareChatGPT").value = message;

        var copyTextarea = $("#prepareChatGPT");
        copyTextarea.select();

        try {
          var successful = document.execCommand('copy');
          var msg = successful ? 'successful' : 'unsuccessful';
          console.log('Copying text command was ' + msg);
        } catch (err) {
          console.log('Oops, unable to copy');
        }

    return message;
}

function prepareChatGPTMisc(link) {

    var message = promptStockHeader() + ` - Can you go through the following article and tell me if it looks to you like a basic 40% news update or if there are red flags indicating that I should be going way, way lower (i.e. like maybe 50-60-70-75%%)?

    For example, the article may say that a business lost a customer, but if the customer provides only 5% of the revenue, then that's a 40% update.

    But if the business lost a customer and the customer provides 85% of the revenue, then that is MAJOR and a 70-75% entry is better.

    Here are some examples of typical 40% news articles:

        - The day a company receives a delisting notice, so they have 180 days to get their stock over $1.00, and no pressure yet - 40%.
        - The day that news comes out saying that a reverse stock split is coming in the next few days, almost always drops 40% and recovers. 

    Let's give some more examples of articles where we might think it's a 40% update but it's way, way worse when you look into it: 

        - On May 27th, 2026, company Verra Mobility (VRRM) lost a customer (Avis Budget).  You might think it's a typical 40% update but this loss will result in $123 million annualized reduction to segment profitability, which represents approximately 30% of Verra Motility's estimated 2026 EBITDA.  That is MAJOR, WAY more than just a typical 40% news update.  And it showed, because on that morning their stock dropped 74%.  Again, that's not a typical 40% news update.

    Also - don't take into account news from other articles (unless you see a delisting date!), only focus on what is spoken about in this article.  So don't worry about like 'in another article I found from last week, they declared a quarterly net loss ', etc...

    Also, I need you to point out the following red flags: 

    1) SPAC merger warning — If this is a newly listed company that came from a SPAC merger, please flag the SPAC redemption rate if available, as 90%+ redemptions = STAY AWAY entirely.  Or at least just let me know, "HEY, SPAC MERGER ALERT!"
    2) New stock warning — If this stock has less than 2 weeks of trading history, please flag that as a red flag regardless of the news.
    3) Drug news clarification — If this involves pharmaceutical drug news (Phase 1/2/3), even positive results can cause drops — Phase 1 = 50-55%, Phase 2 (incl. Phase 1/2) = 60-65%, Phase 3 = 80% (if the company has multiple drugs in its pipeline), or 85% if Phase 3 is essentially the company's only drug/thin pipeline. If no phase is explicitly stated, treat as no-defined-phase (85%).

    Here is the link: ${link}

    Please start your answer with two lines:
    FAST DROP (Jay): __%   — base tier if it drops fast; use the 5%-bounce bump-down
    SLOW / NO FAST DROP (Claude): __%   — red-flag-adjusted tier
    Then the brief point-form details, and always say whether going-concern language appears.

    Also - can you please make your response pastable, so I can just paste it into my notes in my software? 

    Also, use the color emoji markers (🟥🟧🟨🟩⬜) in your pastable response, to highlight things that need to be pointed out.  Here is the color key:

    🟥 Red (white text): STAY AWAY, delisting dates within weeks, confirmed going concern, Chapter 11, SPAC first day
    🟧 Orange: serious red flags (defaults, equity lines, delisting determinations, guidance cuts, toxic dilution)
    🟨 Yellow: mild flags or things to check
    🟩 Green: offsets and positives
    ⬜ Grey: couldn't check / not applicable

    Please make sure the entire answer is pastable (i.e. include the "FAST DROP", "SLOW / NO FAST DROP (Claude)" section in the pastable area as well)


`;

    document.getElementById("prepareChatGPT").value = message;

        var copyTextarea = $("#prepareChatGPT");
        copyTextarea.select();

        try {
          var successful = document.execCommand('copy');
          var msg = successful ? 'successful' : 'unsuccessful';
          console.log('Copying text command was ' + msg);
        } catch (err) {
          console.log('Oops, unable to copy');
        }

    return message;
}

function prepareChineseJay(symbol, ceo, description)
{

    var message = symbol + " (Chinese alert)" + "CEO: " + ceo + " DESCRIPTION: " + description; 

    //`Can you read the following link and tell me if there are any red flags in this SEC filing? Here is the link: ${link}`;
    
    document.getElementById("prepareChatGPT").value = message;

        var copyTextarea = $("#prepareChatGPT");
        copyTextarea.select();

        try {
          var successful = document.execCommand('copy');
          var msg = successful ? 'successful' : 'unsuccessful';
          console.log('Copying text command was ' + msg);
        } catch (err) {
          console.log('Oops, unable to copy');
        }
}

// Previous-day spike / volume context for the Claude prompts.
// Jay's high-risk rule: the previous day CLOSED 25%+ above ITS previous close, or traded over 5x ITS previous day's volume.
var HIGH_RISK_SPIKE_PCT = 25;
var HIGH_RISK_VOL_RATIO = 5;
var PROMPT_OHLC_DAYS    = 5;      // how many recent trading days to list

function promptSpikeContext() {
    var ymd  = function (b) { return new Date(b.x).toISOString().slice(0, 10); };
    var today = cdNyParts(Date.now() / 1000).ymd;
    var bars = $.grep((claudeDump && claudeDump.marketstack && claudeDump.marketstack.ohlc) || [],
                      function (b) { return b && b.x && ymd(b) < today; });     // finished trading days only

    if (bars.length < 2) {
        return "For context: I don't have enough recent price history to tell whether yesterday was a spike day"
             + (bars.length ? " (only one trading day on record - it may be a brand-new listing)." : " (the daily price data didn't load).");
    }

    var px  = function (p) { p = +p; return "$" + (p < 1 ? p.toFixed(4) : p.toFixed(2)); };
    var vol = function (v) { return Math.round(+v).toLocaleString("en-US"); };
    var day = function (b) { return cdDayLabel(ymd(b)); };

    var y = bars[0], p = bars[1];                          // y = previous trading day, p = the day before it
    var pct   = p.c > 0 ? (y.c - p.c) / p.c * 100 : null;
    var ratio = p.v > 0 ? y.v / p.v : null;
    var spiked   = pct   !== null && pct   >= HIGH_RISK_SPIKE_PCT;
    var volHeavy = ratio !== null && ratio >  HIGH_RISK_VOL_RATIO;

    var move = pct === null ? "with no usable prior close to compare it to"
             : Math.abs(pct) < 0.05 ? "flat from its previous close of " + px(p.c)
             : (pct > 0 ? "up " : "down ") + Math.abs(pct).toFixed(1) + "% from its previous close of " + px(p.c);
    var volText = ratio === null ? "on " + vol(y.v) + " shares (no prior-day volume to compare it to)"
             : "on " + vol(y.v) + " shares of volume, " + ratio.toFixed(1) + " times the " + vol(p.v) + " shares it traded the day before";
    var rule = "a close " + HIGH_RISK_SPIKE_PCT + "%+ above its own previous close, or volume over "
             + HIGH_RISK_VOL_RATIO + "x its own previous day";

    // a split shows up as the WHOLE day (low included) trading 3x+ away from the prior close - a real spike dips near it
    var looksLikeSplit = function (newer, older) {
        return older.c > 0 && (newer.l >= 3 * older.c || newer.h <= older.c / 3);
    };

    var L = [];
    if (looksLikeSplit(y, p)) {
        var up = y.c > p.c;
        L.push("For context: on " + day(y) + " (its last trading day) it closed at " + px(y.c) + ", but the day before ("
             + day(p) + ") it closed at " + px(p.c) + ". The whole day traded about "
             + (up ? (y.c / p.c).toFixed(0) + "x above" : (p.c / y.c).toFixed(0) + "x below")
             + " that, which looks like a " + (up ? "reverse split" : "stock split") + " taking effect rather than a real "
             + (up ? "spike" : "drop") + ", so I can't measure a clean spike % or volume multiple. Please check whether a split took effect that day.");
    } else {
    L.push("For context, here's how it traded going into today: on " + day(y) + " (its last trading day) it closed at "
         + px(y.c) + ", " + move + ", " + volText + ".");
    if (spiked || volHeavy) {
        var why = [];
        if (spiked)   why.push("closed " + pct.toFixed(1) + "% above its previous close");
        if (volHeavy) why.push("traded " + ratio.toFixed(1) + "x its previous day's volume");
        L.push("By my coach's rule (" + rule + "), that makes it a HIGH-RISK spiked stock: it " + why.join(" and ")
             + ". Please factor that in when you look at why it's dropping today.");
    } else {
        L.push("That's under my coach's high-risk thresholds (" + rule + "), so it doesn't count as a high-risk spiked stock.");
    }
    }
    L.push("");
    L.push("Last " + Math.min(PROMPT_OHLC_DAYS, bars.length) + " trading days (open / high / low / close, volume):");
    var shown = bars.slice(0, PROMPT_OHLC_DAYS);
    $.each(shown, function (k, b) {
        L.push("- " + day(b) + ": " + px(b.o) + " / " + px(b.h) + " / " + px(b.l) + " / " + px(b.c) + ", " + vol(b.v) + " shares");
        if (k + 1 < shown.length && looksLikeSplit(b, shown[k + 1])) {
            L.push("  (the price jump between these two days looks like a split - the prices below are from before it and aren't adjusted)");
        }
    });
    return L.join("\n");
}


function prepareNoNewsChatGPT(symbol) {

    var spikeContext = promptSpikeContext();

    var message = promptStockHeader() + `Can you check and see if any news has come out for stock market symbol "${symbol}" in the after-hours of last night, or this morning?  

    I can't seem to find any recent news and I need to know why it is dropping. 

    ${spikeContext}

    But I thought I would check with you and see if you can find anything from this morning or after-hours last night (or maybe the last hour & a half of yesterday's session), you know?
    Recent enough to still be considered as "still being digested by the market". 

    For example, yesterday morning is irrelevant because it had all day yesterday to be digested by the market, so I don't need to know about it. 

    Also, I understand that a lot of the time stocks drop on no-news, if that's the case then so be it.  If that's the case then just say "I couldn't find any news". 

    Also, don't worry about speculating on whether it's going up or down.

    If they ceased all operations, then put it in large text so I can see it. 

    If you can't access SEC EDGAR directly because the SEC blocks automated requests unless they include a contact email, my contact email is brent@heigoldinvestments.com 

    Also - can you please make your response pastable, so I can just paste it into my notes in my software? 

    Also, use the color emoji markers (🟥🟧🟨🟩⬜) in your pastable response, to highlight things that need to be pointed out.  Here is the color key:

    🟥 Red (white text): STAY AWAY, delisting dates within weeks, confirmed going concern, Chapter 11, SPAC first day
    🟧 Orange: serious red flags (defaults, equity lines, delisting determinations, guidance cuts, toxic dilution)
    🟨 Yellow: mild flags or things to check
    🟩 Green: offsets and positives
    ⬜ Grey: couldn't check / not applicable

    Please make sure the entire answer is pastable (i.e. include the "FAST DROP", "SLOW / NO FAST DROP (Claude)" section in the pastable area as well)

    Let me know! 

`;

    document.getElementById("prepareChatGPT").value = message;

        var copyTextarea = $("#prepareChatGPT");
        copyTextarea.select();

        try {
          var successful = document.execCommand('copy');
          var msg = successful ? 'successful' : 'unsuccessful';
          console.log('Copying text command was ' + msg);
        } catch (err) {
          console.log('Oops, unable to copy');
        }

    return message;
}


function preparePinkSheetChatGPT(symbol, closingPrice) {

    var message = `When I trade Pink Sheets, the criteria usually is: 

    - If they are penny Pink Sheet stocks, I'll jump in at around 85% (down from the previous day's closing price). 
    - If they are Pink Sheet DOLLAR stocks I can jump in at 75% (down from the previous day's closing price). 
    - So to clarify - if the previous day's closing price is over $1.00, then I can jump in a bit sooner than 85%, more like 75% (again, down from the previous day's closing price). 
        - HOWEVER, if it closed at like $1.10 and therefore the 75% price is like $0.275, then that's a TOTAL penny stock, so 85%.
    - So it's like - the closer the price is to like $1.75 and higher, the more safer it is to jump in at the 75% mark.  You know? 
    - Perfect example - On March 20th, 2026, Pink Sheet security MGNC's closing price was $1.72 and it dropped 75% to $0.42 and recovered nicely from there.  
    - This Pink Sheet stock's symbol is ${symbol} and it's previous day's closing price was ${closingPrice}. 
    - Can you give me an assessment as to what you think is the best entry (i.e. 75% or maybe 80-85% to be safe)?   
        - How about - can look at the recent OHLC data and today's Level II bids/asks and see if there are any liquidiy risks that would suggest 85% as opposed to 75%? 

    So again, the general rule is Pink Sheet penny - 85%, Pink Sheet dollar - 75%, I'm just asking you to do the nuancing. 

    Here are a couple rules you added: 

    ⚡ Simple rule upgrade (this is gold for you)
    Add this filter:
        If previous close is $1.00–$1.25 → treat as penny stock unless strong liquidity is visible
        So:
            - $1.70+ → 75% valid
            - $1.30–1.70 → 75–80% (case-by-case)
            - $1.00–1.25 → default to 80–85%

    ⚡ Clean rule (refined)
    ✅ Base rule:
        - $1.25+ → you can consider 75%
        - $1.00–1.25 → treat as 80–85% (penny behavior)

    ⚠️ BUT add this 1 filter (this is the key)
    Even if it’s above $1.25, ask:
        “Does 75% drop put me into a dead zone (< ~$0.40)?”
        - If YES → go 80–85%
        - If NO → 75% is fine

    🔥 Final “2-second rule”
        Prev close ≥ $1.25
            - AND 75% level ≥ ~$0.40 → ✅ 75%
            - BUT 75% level < ~$0.40 → ⚠️ 80–85%

    LAST BUT NOT LEAST!!! 
    - It it's 75% entry is WAY ABOVE the $1.00 mark, we can consider 65-70%, IF-AND-ONLY-IF: 
        1. High starting price (this is #1 driver)
        - $5+ → consider
        - $10+ → strong candidate

        2. 75% level is STILL very liquid
        Ask:
            - “Is 75% still above ~$2–$3?”
            - Yes → ✅ safer to go earlier
            - No → ❌ stick to 75%+

        3. Tight spreads / real bids (Level II)
            - Bids stacked within a few cents
            - Not huge gaps between levels
            - No “ghost town” book
            - If tight → earlier entry OK
            - If thin → DO NOT go early

        4. Not a trash OTC / dilution machine
        Avoid early entry if:
            - constant offerings
            - reverse split history
            - sketchy China/AI pump names
            - You WANT:
            - ADRs / real companies
            - steady trading behavior

        5. Price action = controlled drop (not panic crash)
            - Gradual selloff → ✅ early entry works
            - Violent flush candles → ❌ wait deeper

        🔥 Simple “2-second upgrade rule”
        After your 75% check:
        If ALL are true → go 65–70%
            - Price ≥ $5
            - 75% level ≥ ~$2–3
            - Tight Level II
            - Not a dilution ticker
            - Controlled drop
        Otherwise:
            → default back to 75%

        Please keep it brief, just a few lines and then your recommended entry percentage, as my time is limited. 
        Also - just for easy readability for me, please make the very last line, the recommended percentage entry so I don't have to fish for it. 

`;

    document.getElementById("pinkSheetChatGPT").value = message;

        var copyTextarea = $("#prepareChatGPT");
        copyTextarea.select();

        try {
          var successful = document.execCommand('copy');
          var msg = successful ? 'successful' : 'unsuccessful';
          console.log('Copying text command was ' + msg);
        } catch (err) {
          console.log('Oops, unable to copy');
        }

    return message;
}

function CopyToClipboard() {
  var copyTextarea = $("#orderStub");
  copyTextarea.select();
  try {
    var successful = document.execCommand('copy');
    var msg = successful ? 'successful' : 'unsuccessful';
    console.log('Copying text command was ' + msg);
  } catch (err) {
    console.log('Oops, unable to copy');
  }
}

function playChineseStock() {
    if (!window.audioUnlocked) return;
    window.sounds.chinese.currentTime = 0;
    window.sounds.chinese.play().catch(e => console.log("Play failed:", e));
}

function playHighRiskStock(){
    if (!window.audioUnlocked) return;
    window.sounds.highRisk.currentTime = 0;
    window.sounds.highRisk.play().catch(e => console.log("Play failed:", e));
}

function playLowVolumeStock(){
    if (!window.audioUnlocked) return;
    window.sounds.lowVolume.currentTime = 0;
    window.sounds.lowVolume.play().catch(e => console.log("Play failed:", e));
}

function playForeignStock(){
    if (!window.audioUnlocked) return;
    window.sounds.foreign.currentTime = 0;
    window.sounds.foreign.play().catch(e => console.log("Play failed:", e));
}

function playCheckTradeHalts(){
console.log("inside playCheckTradeHalts");
  var audioSiren = new Audio('./wav/check-trade-halts.mp3');
  audioSiren.play();
console.log("inside playCheckTradeHalts, just finished playing");
}

function playReverseStockSplit(){
    if (!window.audioUnlocked) return;
    window.sounds.reverseSplit.currentTime = 0;
    window.sounds.reverseSplit.play().catch(e => console.log("Play failed:", e));
}

function playDelist(){
    if (!window.audioUnlocked) return;
    window.sounds.delist.currentTime = 0;
    window.sounds.delist.play().catch(e => console.log("Play failed:", e));
}

function generateHaltedStocksTable(stocks, resumingToday) {
    // Guard against undefined/null being passed in
    stocks = stocks || {};
    resumingToday = resumingToday || {};

    let table = '<table id="haltedTable" style="border: 1px solid black; border-collapse: collapse; width: 100%; text-align: center;">';
    table += '<thead><tr style="height: 15px !important;"><th style="border: 1px solid black;">Symbol</th><th style="border: 1px solid black;">Reason</th><th style="border: 1px solid black;"></th></tr></thead>';
    table += '<tbody>';

    // --- RED ROWS FIRST: resuming-today candidates (the high-value setup) ---
    for (const [symbol, reasonCode] of Object.entries(resumingToday)) {
        table += `
            <tr style="height: 15px !important; background-color: #ffb3b3;">
                <td style="border: 1px solid black;">
                    <a target="_blank" href="http://ec2-52-89-7-59.us-west-2.compute.amazonaws.com/newslookup/index.php?symbol=${symbol}&check-sec=1">${symbol}</a>
                </td>
                <td style="border: 1px solid black;">${reasonCode}</td>
                <td style="border: 1px solid black;">
                    <span class="ignore-btn" data-symbol="${symbol}" style="cursor:pointer; color:blue; text-decoration:underline;">
                        ignore
                    </span>
                </td>
            </tr>
        `;
    }

    // --- GREEN ROWS: currently-halted (your existing behavior) ---
    for (const [symbol, reasonCode] of Object.entries(stocks)) {
        table += `
            <tr style="height: 15px !important; background-color: #00ff00;">
                <td style="border: 1px solid black;">
                    <a target="_blank" href="http://ec2-52-89-7-59.us-west-2.compute.amazonaws.com/newslookup/index.php?symbol=${symbol}&check-sec=1">${symbol}</a>
                </td>
                <td style="border: 1px solid black;">${reasonCode}</td>
                <td style="border: 1px solid black;">
                    <span class="ignore-btn" data-symbol="${symbol}" style="cursor:pointer; color:blue; text-decoration:underline;">
                        ignore
                    </span>
                </td>
            </tr>
        `;
    }

    table += '</tbody></table>';
    return table;
}


// when someone clicks to open up a link for marketwatch or yahoo finance.
function openPage(link){
  var latestWindowNumber = $("#windowNumber").html();
  latestWindowNumber++;

  switch(latestWindowNumber)
  {

    case 2: 
      windowName2 = window.open(link, "window" + latestWindowNumber);
    break; 

    case 3: 
      windowName3 = window.open(link, "window" + latestWindowNumber);
    break; 

    case 4: 
      windowName4 = window.open(link, "window" + latestWindowNumber);
    break; 
  
    case 5: 
      windowName5 = window.open(link, "window" + latestWindowNumber);
    break; 

    case 6: 
      windowName6 = window.open(link, "window" + latestWindowNumber);
    break; 

    case 7: 
      windowName7 = window.open(link, "window" + latestWindowNumber);
    break; 

    case 8:  
      windowName8 = window.open(link, "window" + latestWindowNumber);
    break; 

    case 9: 
      windowName9 = window.open(link, "window" + latestWindowNumber);
    break; 

    case 10: 
      windowName10 = window.open(link, "window" + latestWindowNumber);
    break; 

  }



  $("#windowNumber").html(latestWindowNumber);

  return false;
}


function getSystemTime()
{
    const date = new Date();
    var hours = date.getHours(); // 24-hour format
    var minutes = date.getMinutes();

    minutes = minutes < 10 ? '0' + minutes : minutes;

    const time = parseInt(`${hours}${minutes}`);

    return time;  
}

function closePage(){
  if (windowName)
  {
    windowName.close();
  }
}

function calcAll(){
    var original_symbol = $.trim($("#quote_input").val()); 
    original_symbol = original_symbol.replace(/\.p\./gi, ".P"); 
    original_symbol = original_symbol.toUpperCase();

    var newCalculatedPrice = $("#yestCloseText").val() - ($("#entryPercentage").val()*($("#yestCloseText").val()/100))
    $("#calculatedPrice").html(newCalculatedPrice.toFixed(5)); 

    var newCalculatedPercentage=(($("#yestCloseText").val()-$("#entryPrice").val())/$("#yestCloseText").val())*100
    $("#calculatedPercentage").html(newCalculatedPercentage.toFixed(2)); 

    var finalNumShares = $("#amountSpending").val()/$("#entryPrice").val(); 

    var finalPriceDisplay =  $("#entryPrice").val()
    finalPriceDisplay = parseFloat(finalPriceDisplay);

    if (finalPriceDisplay < 1.00)
    {
        finalPriceDisplay = finalPriceDisplay.toFixed(4);
    }   
    else
    {
        finalPriceDisplay = finalPriceDisplay.toFixed(2);
    }

    var roundSharesOptionValue =  $("input[name=roundShares]:checked").val(); 

    var finalNumSharesRounded = (Math.round(finalNumShares/roundSharesOptionValue)*roundSharesOptionValue); 
    if (finalNumSharesRounded > finalNumShares)
    {
      finalNumSharesRounded -= roundSharesOptionValue; 
    }

    // Under 100 shares: start over and round DOWN to the nearest 10.
    // Under 10 shares: 5 shares if we can afford 5, otherwise 2 shares (the minimum).
    // Only goes over #amountSpending when even 2 shares cost more than it.

    if (finalNumSharesRounded < 100)
    {
        finalNumShares = $("#amountSpending").val()/$("#entryPrice").val(); 
        finalNumSharesRounded = (Math.floor(finalNumShares/10)*10); 
        if (finalNumSharesRounded < 10)
        {
          if (finalNumShares >= 5)
          {
            finalNumSharesRounded = 5; 
          }
          else
          {
            finalNumSharesRounded = 2; 
          }
        }
    }


    var finalEntryPrice = Number($("#entryPrice").val());
    var totalValue = finalEntryPrice*finalNumSharesRounded; 
    var totalValueString = totalValue.toString(); 
    var positionOfDecimal = totalValueString.indexOf(".");
    if (positionOfDecimal > -1)
    {
            totalValueString = totalValueString.substr(0, positionOfDecimal); 
    }
    totalValueString = totalValueString.toString().replace(/,/g, "").replace(/\B(?=(\d{3})+(?!\d))/g, ",");

    var finalNumSharesWithCommas = finalNumShares.toFixed(2); 
    finalNumSharesWithCommas = finalNumSharesWithCommas.toString().replace(/,/g, "").replace(/\B(?=(\d{3})+(?!\d))/g, ",");

    var finalSharesRoundedWithCommas = finalNumSharesRounded;
    finalSharesRoundedWithCommas = finalSharesRoundedWithCommas.toString().replace(/,/g, "").replace(/\B(?=(\d{3})+(?!\d))/g, ",");    

      $("#numShares").html(finalNumSharesWithCommas); 
  
    var orderType = "";

    if (parseInt($("#day1").html().replace(/,/g, '')) > 24.00)
    {
      orderType += " HR_" + parseInt($("#day1").html());
    }

    cikNumber = " CIK_" + $("#cik").html(); 


    $("#orderStub").val(original_symbol + " BUY " + finalSharesRoundedWithCommas + " $" + finalPriceDisplay + " (" + newCalculatedPercentage.toFixed(2) + "%) -- $" + $("#yestCloseText").val() + orderType + cikNumber); 


} // end of calcAll() function 

function expectedHighRiskPercentage(spikePercent, priceType) {
    // Define tiers: [minSpike, maxSpike, minFlush, maxFlush]
    const tiers = [
        [25, 30, 25, 26],
        [30, 35, 26, 27],
        [35, 40, 27, 29],
        [40, 45, 29, 31],
        [45, 50, 30, 32],
        [50, 60, 31, 33],
        [60, 70, 32, 34],
        [70, 80, 34, 36],
        [80, 90, 35, 37],
        [90, 100, 36, 38],
        [100, 110, 38, 40],
        [110, 120, 39, 41],
        [120, 130, 40, 42],
        [130, 140, 41, 43],
        [140, 150, 42, 44],
        [150, 160, 43, 45],
        [160, 180, 45, 47],
        [180, 200, 47, 49],
        [200, 225, 49, 51],
        [225, 250, 51, 53],
        [250, 1000, 53, 55] // catch-all for >250%
    ];

    // Find the tier the spikePercent falls into
    let flush = null;
    for (let i = 0; i < tiers.length; i++) {
        let [minSpike, maxSpike, minFlush, maxFlush] = tiers[i];
        if (spikePercent >= minSpike && spikePercent <= maxSpike) {
            // Linear interpolation within tier
            let ratio = (spikePercent - minSpike) / (maxSpike - minSpike);
            flush = minFlush + ratio * (maxFlush - minFlush);
            break;
        }
    }

    // If somehow spikePercent < 25, fallback
    if (flush === null) flush = 24;

    // Adjust for penny/subpenny
    if (priceType === "penny") flush += 4;
    if (priceType === "subpenny") flush += 7;

    return parseFloat(flush.toFixed(1));
}

function calcBigChartsPercentage()
{
    var myBigchartsPercentage = $("#bigcharts_percent_change").html(); 
    var myCalculatedPercentage = $("#calculatedPercentage").html(); 

    myBigchartsPercentage = parseFloat(myBigchartsPercentage).toFixed(2); 
    myCalculatedPercentage = parseFloat(myCalculatedPercentage).toFixed(2); 


    var bigChartsDifference = myCalculatedPercentage - myBigchartsPercentage; 

    if (bigChartsDifference > 10)
    {
        $("#td_bigcharts_change").css("background-color", "#00ff00");  
    }
    else 
    {
        $("#td_bigcharts_change").css("background-color", "transparent");  
    }

}

// if the user manually types in a new number of shares, recalculate only the order stub 
function reCalcOrderStub()
{
    var orderStub = $("#orderStub").val();
    var orderStubSplit = orderStub.split(" ");
    var numShares = orderStubSplit[2];
    var finalPriceDisplay =  $("#entryPrice").val(); 

    var endOfString = / --(.+)/;
    var endOfStringMatch = orderStub.match(endOfString);



    var original_symbol = $.trim($("#quote_input").val()); 
    original_symbol = original_symbol.replace(/\.p\./gi, ".P"); 
    original_symbol = original_symbol.toUpperCase(); 

    numSharesWithoutCommas = numShares.replace(/,/g, "")

    var totalValue = (numSharesWithoutCommas*finalPriceDisplay);

    var totalValueString = totalValue.toString(); 
    var positionOfDecimal = totalValueString.indexOf(".");
    if (positionOfDecimal > -1)
    {
            totalValueString = totalValueString.substr(0, positionOfDecimal); 
    }
    totalValueString = totalValueString.toString().replace(/,/g, "").replace(/\B(?=(\d{3})+(?!\d))/g, ",");

    var newCalculatedPercentage=(($("#yestCloseText").val()-$("#entryPrice").val())/$("#yestCloseText").val())*100
    $("#calculatedPercentage").html(newCalculatedPercentage.toFixed(2)); 

    if (finalPriceDisplay < 1.00)
    {
        finalPriceDisplay = "0" + finalPriceDisplay.toString(); 
    }   

    var ctl = document.getElementById("orderStub");
    var startPos = ctl.selectionStart;

    $("#orderStub").val(original_symbol + " BUY " + numShares + " $" + finalPriceDisplay + " (" + newCalculatedPercentage.toFixed(2) + "%) " + endOfStringMatch); 

    ctl.setSelectionRange(startPos, startPos); 


} // end of reCalcOrderStub 


// Get the number of shares from the order stub.
function getNumberOfShares()
{
    var finalNumShares = $("#amountSpending").val()/$("#entryPrice").val(); 

    var roundSharesOptionValue =  $("input[name=roundShares]:checked").val(); 

    var finalNumSharesRounded = (Math.round(finalNumShares/roundSharesOptionValue)*roundSharesOptionValue); 
    if (finalNumSharesRounded > finalNumShares)
    {
      finalNumSharesRounded -= roundSharesOptionValue; 
    }

    return finalNumSharesRounded; 

} // end of getNumberOfShares 

function saveEarnings(){

    var original_symbol = $.trim($("#quote_input").val()); 

    $.ajax({
        url: './save-earnings-stocks.php',
        type: 'POST', 
        data: {symbol: original_symbol},
        async: true, 
        dataType: 'html',
        success:  function (data) {

          var returnedObject = JSON.parse(data);
          alert(original_symbol + " written to file."); 

        },
        error: function (xhr, ajaxOptions, thrownError) {
          console.log("there was an error in calling save-earnings-stocks.php");
          alert("ERROR in writing " + original_symbol + " to file.");
        }

    });

}

function placeEtradeOrder(){

    var orderStub = $.trim($("#orderStub").val()); 

    $.ajax({
        url: './etrade-order-chat-gpt.php',
        type: 'POST', 
        data: { order_stub: orderStub },
        dataType: 'json',

        success: function(response) {

            console.log("Full backend response:", response);

            if (response.success === true) {
                alert("✅ Order placed successfully!");
            } else {
                alert("❌ Order failed at " + response.stage);
                console.error("E*TRADE error:", response);
            }
        },

        error: function(xhr, status, error) {
            console.error("HTTP Status:", xhr.status);
            console.error("Server response:", xhr.responseText);
            alert("❌ PHP error — check console.");
        }

    });
}



// a function to set a fixed decimal without rounding 

Number.prototype.toFixedDown = function(digits) {
    var re = new RegExp("(\\d+\\.\\d{" + digits + "})(\\d)"),
        m = this.toString().match(re);
    return m ? parseFloat(m[1]) : this.valueOf();
};

// init function initialize 

$(function() {

    if ($.trim($("#quote_input").val()) != ""){
    //  alert("not blank");
    }

//   setInterval(blink, 3000);

    var modal = document.getElementById('myModal');
    modal.style.display = "none";

    var notesModal = document.getElementById('notes-modal');
    notesModal.style.display = "none";

    // set the focus to the symbol input field
    $("#quote_input").focus();

    $("#copy_price_to_percentage").click(function(){
        var theNumber = parseFloat($("#calculatedPrice").html());
        if (theNumber > 1)
        {
            theNumber = theNumber.toFixedDown(2);
        }
        else if (theNumber < 1)
        {
            theNumber = theNumber.toFixedDown(4);
        }
        var str_theNumber = theNumber.toString().replace(/^0./g, ".");

        while ($("#entryPrice").val() != str_theNumber)
        {
        $("#entryPrice").val(str_theNumber);
        }
    });



    function closeAllWindows(){
      // close any open news windows

      var numWindowsOpen = $("#windowNumber").html();

      for (i = 1; i <= numWindowsOpen; i++) 
      { 
        switch(i)
        {
          case 1: 
            if (windowName1)
            {
              windowName1.close();
            }
          break; 

          case 2: 
            if (windowName2)
            {
              windowName2.close();
            }
          break; 

          case 3: 
            if (windowName3)
            {
              windowName3.close();
            }
          break; 

          case 4: 
            if (windowName4)
            {
              windowName4.close();
            }
          break; 
        
          case 5: 
            if (windowName5)
            {
              windowName5.close();
            }
          break; 

          case 6: 
            if (windowName6)
            {
              windowName6.close();
            }
          break; 

          case 7: 
            if (windowName7)
            {
              windowName7.close();
            }
          break; 

          case 8:  
            if (windowName8)
            {
              windowName8.close();
            }
          break; 

          case 9: 
            if (windowName9)
            {
              windowName9.close();
            }
          break; 

          case 10: 
            if (windowName10)
            {
              windowName10.close();
            }
          break; 
          }
        }

      $("#windowNumber").html("1"); 
    }

    function createSECCompanyName(companyName)
    {
        var companyName = companyName.toString();

        companyName = companyName.replace(/ INC.*/, '');
        companyName = companyName.replace(/ HLDG.*/, '');
        companyName = companyName.replace(/ COM.*/, '');
        companyName = companyName.replace(/ LTD.*/, '');
        companyName = companyName.replace(/ NEW.*/, '');
        companyName = companyName.replace(/ SHS.*/, '');
        companyName = companyName.replace(/ CORPORATION.*/, ' CORP'); 

        companyNameArray = companyName.split(" ");
        var arrayLength = companyNameArray.length;




        if (arrayLength == 1)
        {
            return companyName;
        }
        else
        {
            // build out the "outlook+theraputics"
            var returnCompanyName = "";
            for (var i = 0; i < arrayLength; i++) {
                returnCompanyName += companyNameArray[i];
                if (i + 1 < arrayLength)
                {
                   returnCompanyName += "+";
                }
            }



            return returnCompanyName; 
        }
    }



    function startProcess(){

          var original_symbol = $.trim($("#quote_input").val()); 
          var eTradeSymbol = original_symbol; 
          var symbol;
          var positionOfPeriod; 
          var yahooCompanyName = ""; 
          var secCompanyName = "";
          var yahoo10DayVolume = "";
          var totalVolume = "";
          var yesterdayVolume = ""; 
          var stockOrFund = ""; 
          var yesterdaysClose; 
          var google_keyword_string= "";
          var exchange = "";          
          var reverseStockSplit = false; 
          var varDelist = false;
          var foreignCountry = true; 
          var chineseStock = false;
          var yahooHtmlResults = "";
          var haltSymbolList; 
          var currentlyHaltedList; 
          var date = new Date(); 
          var currentMinutes = parseInt(date.getMinutes()); 
          var dayOneLow; 
          var dayOneRecovery; 
          var newStock = false; 
          var hasBeenHalted = false; 
          var numDaysTraded = 0; 
          var fiveDayAverageVolume; 
          var dividendCheckDate = 0; 
          var checkReportDate = 0; 
          var checkAnnouncementDate = 0; 
          var checkPresentationDate = 0; 
          var checkHighlightDate = 0; 
          var checkParticipationDate = 0; 
          var cikNumber = ""; 
          var descriptionRegex; 


          closeAllWindows();

          claudeDump = newClaudeDump(original_symbol);

          resetRedFlags();                          // empty red-flag panel for the new lookup
          fetchDelistingCheck(original_symbol);     // background - adds a pink box if the stock is being suspended/delisted
          runSpacCheck(original_symbol);            // background - pink box (+ modal if fresh) if it went public via a SPAC merger
          markBackgroundChecksPending(claudeDump);  // grey "Still checking: news text, SEC press release" until they finish

          $("#left_bottom_container").html("");
          $("#bigcharts_yest_close").html("");
          $("#right_top_container").html("");

          $("#left_bottom_container").css("background-color", "#F3F3FF");  
          $("#right_top_container").css("background-color", "#F3F3FF");            

          // first, clear all the DIVS to give the impression that it is refreshing 

          positionOfPeriod = original_symbol.indexOf(".");
          stringLength = original_symbol.length; 

          // set the volume checked variable to 0

          $("#volumeChecked").html("0");

          // take out the 5th "W/R/Z" for symbols like CBSTZ. 

              if (positionOfPeriod > -1)
              {
                // if any stocks have a ".PD" or a ".WS", etc... 
                symbol = original_symbol.substr(0, positionOfPeriod); 
              }
              else if (original_symbol.length == 5)
              {
                symbol = original_symbol.slice(0,-1); 
              }
              else
              {
              symbol = original_symbol;       
              }

              original_symbol = original_symbol.replace(/\.p\./gi, ".P"); 

              document.title = "Lookup - " + symbol; 

              // initialize everything

              $("#yestCloseText").val("");
              $("#eTradeLow").html("");
              $("#eTradeHigh").html("");
              $("#day5").html("");
              $("#day4").html("");
              $("#day3").html("");
              $("#day2").html("");
              $("#day1").html("");
              $("#entryPrice").val(""); 
              $("#entryPercentage").val("");  
              $("#amountSpending").val("700");
              $("#eTradeLowPercentage").html("");
              $("#orderStub").val("-----------------------"); 
              $("#foreign_country").html("");
              $("#chinese_stock").html("");
              $("#unlockNews").html("0"); 

              $("#day1").css("background-color", "#ffffff");

              $("#day1").css({'background-color' : 'white', 'font-size' : '15px'});
              $("#day1_low").css({'background-color' : 'white', 'font-size' : '15px'});

              $("#orderStub").css("background-color", "#ffffff");

              $("#roundShares_50").checked = true; 
              $("input[name=roundShares][value=50]").prop('checked', true);

              $("#yestCloseText").focus();

                // E*TRADE API data
              $("div#left_top_container").css("background-color", "#BBDDFF");

              $.ajax({
                  url: "yesterday_close.php",
                  data: {symbol: eTradeSymbol},
                  async: false, 
                  dataType: 'html',
                  success:  function (data) {

                          claudeDump.etrade.raw = data;

                          var hasPeriod = original_symbol.indexOf('.'); 
                          var length = original_symbol.length; 

                          if ((length == 5) || (hasPeriod != -1))  
                          {
                            $("#amountSpending").val("150");
                          }

                          returnData = data.match(/Caught exception/i); 
                          if (returnData || (data == '------') || (data == '------a') || (data == '------b'))
                          {
                            $("#yestCloseText").val("EXP");
                            claudeDump.etrade.error = data;
                          }
                          else
                          {
                          jsonObject = JSON.parse(data);
                          $.extend(claudeDump.etrade, jsonObject);
                          low = parseFloat(jsonObject.low);
                          bid = parseFloat(jsonObject.bid);
                          prev_close = parseFloat(jsonObject.prev_close); 
                          exchange = jsonObject.exchange;

                          if (exchange == "PK")
                          {
                            $("#amountSpending").val("150");
                          }


                          const currentTime = new Date(); // Get the current date and time

                          // Extract the hours and minutes in 24-hour format
                          const currentHours = currentTime.getHours(); // 0-23
                          const currentMinutes = currentTime.getMinutes(); // 0-59

                          // Define your comparison time: 1:00 PM in 24-hour format is 13:00
                          const comparisonHours = 13; // 1:00 PM
                          const comparisonMinutes = 0; // :00

                          // Compare the times
                          if (currentHours > comparisonHours || (currentHours === comparisonHours && currentMinutes > comparisonMinutes)) {
                              $("#yestCloseText").val(jsonObject.last_trade);
                          } else {
                              $("#yestCloseText").val(jsonObject.prev_close);
                          }

                          if (low > 1.00)
                          {  
                              $("#eTradeLow").html(low.toFixed(2));
                          }
                          else 
                          {
                              $("#eTradeLow").html(low.toFixed(4));
                          }
                          /* $("#eTradeHigh").html(jsonObject.high); */ 

                          yahooCompanyName = jsonObject.company_name;

                          secCompanyName = jsonObject.company_name;

                          secCompanyName = createSECCompanyName(secCompanyName);

                          console.log("SEC company name is *" + secCompanyName + "*");

                          yahoo10DayVolume = jsonObject.ten_day_volume; 
                          totalVolume = jsonObject.total_volume; 

                          defaultEntry = 0.0;

                          var bidCalculatedPercentage=((prev_close-bid)/prev_close)*100; 
                          var lowCalculatedPercentage=((prev_close-low)/prev_close)*100; 

                          var lowCalculatedPercentage=((prev_close-low)/prev_close)*100
                          $("#eTradeLowPercentage").html(lowCalculatedPercentage.toFixed(2)); 

                      }
                  },
              error: function (xhr, ajaxOptions, thrownError) {

              $("#yestCloseText").val(xhr.status);
              claudeDump.etrade.error = "HTTP " + xhr.status + " " + thrownError;
            }
            });  // End of AJAX to get E*TRADE API data 

            CopyToClipboard();

            function fetchMarketstackData(symbolToFetch) {
              $.ajax({
                url: "marketstack-api-historical-data.php",
                data: {symbol: symbolToFetch},
                async: false, 
                dataType: 'html',
                success:  function (data) {

                  claudeDump.marketstack.raw = data;
                  claudeDump.marketstack.symbol_used = symbolToFetch; 

                  var returnedObject = JSON.parse(data);

                  $.extend(claudeDump.marketstack, returnedObject);

                  var hasNoData = !returnedObject || !Array.isArray(returnedObject.ohlc) || returnedObject.ohlc.length === 0;

                  if (
                      hasNoData &&
                      exchange === "PK" &&
                      symbolToFetch.length === 5 &&
                      !symbol.includes(".")
                  ) {
                      var truncatedSymbol = symbolToFetch.slice(0, 4);
                      console.warn("No OHLC data for " + symbolToFetch + ", retrying with " + truncatedSymbol);
                      fetchMarketstackData(truncatedSymbol);
                      return;
                  }

                  numDaysTraded = returnedObject.count; 

                  yesterdayVolume = returnedObject.yest_volume; 
                  fiveDayAverageVolume = parseInt(returnedObject.five_day_average_volume); 

                  if (returnedObject.new_stock == true) 
                  {
                      newStock = true;
                  }

                  if (parseInt(returnedObject.day_1) > 24)
                  {
                      alert("Is there any news that explains the high-risk spike?  Also, 22% instead of 23%?");
                  }

                  if (returnedObject.penny_to_dollar == true)
                  {
                      alert("PENNY TO DOLLAR - WATCH OUT"); 
                  }

                  $("#day1").html(returnedObject.day_1);
                  $("#day2").html(returnedObject.day_2);
                  $("#day4").html(returnedObject.day_4);
                  $("#day3").html(returnedObject.day_3);
                  $("#day5").html(returnedObject.day_5);

                  $("#day1_low").html(returnedObject.day_1_low);
                  $("#day2_low").html(returnedObject.day_2_low);
                  $("#day4_low").html(returnedObject.day_4_low);
                  $("#day3_low").html(returnedObject.day_3_low);
                  $("#day5_low").html(returnedObject.day_5_low);
                  dayOneLow = parseFloat(returnedObject.day_1_low); 
                  $("#day_1_recovery").html("(" + returnedObject.day_1_recovery + "%)"); 
                  dayOneRecovery = parseFloat(returnedObject.day_1_recovery);
                  if ((dayOneRecovery < 5.00) || (dayOneLow > 10))
                  {
                      $("#day_1_recovery").css({'background-color' : 'red', 'font-size' : '18px'});
                      $("#day1_low").css({'background-color' : 'red'});
                      $("#day1_low").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
                      $("#day_1_recovery").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
                  }

                  $("#day1_volume").html(returnedObject.day_1_volume);
                  $("#day2_volume").html(returnedObject.day_2_volume);
                  $("#day4_volume").html(returnedObject.day_4_volume);
                  $("#day3_volume").html(returnedObject.day_3_volume);
                  $("#day5_volume").html(returnedObject.day_5_volume);

                  $("#day1_total_volume").html(returnedObject.day_1_total_volume);
                  $("#day2_total_volume").html(returnedObject.day_2_total_volume);
                  $("#day3_total_volume").html(returnedObject.day_3_total_volume);
                  $("#day4_total_volume").html(returnedObject.day_4_total_volume);
                  $("#day5_total_volume").html(returnedObject.day_5_total_volume); 


                  if (returnedObject.day_1_total_volume)
                  {
                      var day_one_volume = parseInt(returnedObject.day_1_total_volume.replace(/,/g, '')); 
                  }
                  if (returnedObject.day_2_total_volume)
                  {
                      var day_two_volume = parseInt(returnedObject.day_2_total_volume.replace(/,/g, '')); 
                  }
                  if (returnedObject.day_3_total_volume)
                  {
                      var day_three_volume = parseInt(returnedObject.day_3_total_volume.replace(/,/g, '')); 
                  }
                  if (returnedObject.day_4_total_volume)
                  {
                      var day_four_volume = parseInt(returnedObject.day_4_total_volume.replace(/,/g, '')); 
                  }
                  if (returnedObject.day_5_total_volume)
                  {
                      var day_five_volume = parseInt(returnedObject.day_5_total_volume.replace(/,/g, '')); 
                  }

                  if (day_one_volume < parseInt("100000"))
                  {
                      $("#day1_total_volume").css({'background-color' : '#ff8a8a', 'font-size' : '17px'});
                      $("#day1_total_volume").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
                      if (day_one_volume == parseInt("0")){
                        $("#day1_total_volume").html("0 (HALTED)"); 
                        alert("Stock was halted yesterday, stay away"); 
                      }
                  }


                  if (day_two_volume < parseInt("100000"))
                  {
                      $("#day2_total_volume").css({'background-color' : '#ff8a8a', 'font-size' : '17px'});
                      $("#day2_total_volume").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
                  }

                  if (day_three_volume < parseInt("100000"))
                  {
                      $("#day3_total_volume").css({'background-color' : '#ff8a8a', 'font-size' : '17px'});
                      $("#day3_total_volume").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
                  }

                  if (day_four_volume < parseInt("100000"))
                  {
                      $("#day4_total_volume").css({'background-color' : '#ff8a8a', 'font-size' : '17px'});
                      $("#day4_total_volume").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
                  }

                  if (day_five_volume < parseInt("100000"))
                  {
                      $("#day5_total_volume").css({'background-color' : '#ff8a8a', 'font-size' : '17px'});
                      $("#day5_total_volume").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
                  }

              },
                error: function (xhr, ajaxOptions, thrownError) {
                    claudeDump.marketstack.error = "HTTP " + xhr.status + " " + thrownError;
                    console.log("AJAX ERROR in calling marketstack-api-historical-data.php:");
                    console.log("Status:", xhr.status);
                    console.log("Response:", xhr.responseText);
                    console.log("Error:", thrownError);
                }

              });
            } // end fetchMarketstackData

            fetchMarketstackData(original_symbol);

            // ---------- Y. CLOSE FALLBACK ----------
            // No E*TRADE quote (expired OAuth token or an error)? Use Marketstack's daily close instead,
            // and colour the box orange so you know it didn't come from E*TRADE.
            $("#yestCloseText").css("background-color", "").attr("title", "");
            if (claudeDump.etrade.error || !(parseFloat($("#yestCloseText").val()) > 0)) {
                var msYmd    = function (b) { return new Date(b.x).toISOString().slice(0, 10); };
                var msToday  = cdNyParts(Date.now() / 1000).ymd;
                var msBars   = (claudeDump.marketstack && claudeDump.marketstack.ohlc) || [];
                var msNow    = new Date();
                var afterOne = msNow.getHours() > 13 || (msNow.getHours() === 13 && msNow.getMinutes() > 0);   // same 1 PM switch as the E*TRADE code
                var msBar    = null;

                $.each(msBars, function (i, b) {                  // newest first
                    if (!b || !(+b.c > 0)) return true;
                    var d = msYmd(b);
                    if (afterOne ? d <= msToday : d < msToday) { msBar = b; return false; }
                });

                if (msBar && (!afterOne || msYmd(msBar) === msToday || msNow.getDay() === 0 || msNow.getDay() === 6)) {   // weekends: the last bar is Friday's
                    $("#yestCloseText").val(+msBar.c < 1 ? (+msBar.c).toFixed(4) : (+msBar.c).toFixed(2))
                        .css("background-color", "orange")
                        .attr("title", "From Marketstack (" + msYmd(msBar) + " close) - E*TRADE quote not available");
                    claudeDump.etrade.yest_close_fallback = {source: "marketstack", day: msYmd(msBar), close: +msBar.c};
                }
            }

            $("div#left_top_container").css("background-color", "#F3F3FF");

            $("#entryPercentage").focus();     

            $("div#right_bottom_container").css("background-color", "#BBDDFF");
            $.ajax({
                url: "proxy.php",
                data: {symbol: original_symbol,
                    stockOrFund: stockOrFund, 
                    which_website: "bigcharts", 
                    host_name: "bigcharts.marketwatch.com"},
                async: false, 
                dataType: 'html',
                success:  function (data) {
                  console.log(data);
                  // the daily VIX, so you can see how the volatility goes throughout the day

                 var textArray = data.split("|"); 

                 var textArray = data.split("|"); 

                 claudeDump.bigcharts.raw        = data;                          
                 claudeDump.bigcharts.pct_change = $.trim(textArray[0] || "");    
                 claudeDump.bigcharts.price      = $.trim(textArray[1] || "");    
                 claudeDump.bigcharts.time       = $.trim(textArray[2] || "");    
                 claudeDump.bigcharts.day_low      = $.trim(textArray[3] || "");
                 claudeDump.bigcharts.day_low_time = $.trim(textArray[4] || "");
                 claudeDump.bigcharts.session_date = $.trim(textArray[5] || "");

                 if (/^(NF|ERR)/.test(claudeDump.bigcharts.pct_change)) {         
                     claudeDump.bigcharts.error = data;                           
                 }                                                                

                 yesterdaysClose = parseFloat($('#yestCloseText').val()); 
                 
                 var lastPercentage = textArray[0]; 
                 var lastValue = textArray[1]; 
                 var diffPrice = parseFloat(parseFloat(lastValue) - parseFloat(lastValue)*0.10); 
                 if (yesterdaysClose > 1.00)
                 {
                    diffPrice = diffPrice.toFixed(2); 
                 }
                 else
                 {
                    diffPrice = diffPrice.toFixed(4); 
                 } 

                 var time = textArray[2]; 

                 // Before 6:45 AM the 15-min-old candle is pre-market (thin, and can be an hour old) - meaningless for
                 // Jay's separation check, so leave the box empty. The value still goes into the Claude dump above.
                 if (getSystemTime() < 645)
                 {
                    $("#bigcharts_percent_change").text(""); 
                    $("#bigcharts_last").text(""); 
                    $("#bigcharts_diff").text(""); 
                    $("#td_bigcharts_change").css("background-color", "transparent");  
                 }
                 else
                 {
                    $("#bigcharts_percent_change").text(lastPercentage); 

                    $("#bigcharts_last").text(lastValue); 

                    if (parseFloat(lastPercentage).toFixed(2) < 6.00)
                    {
                      $("#td_bigcharts_change").css("background-color", "#00ff00");  
                    }
                    else 
                    {
                      $("#td_bigcharts_change").css("background-color", "transparent");  
                    }

                    $("#bigcharts_diff").text("10% Diff: $" + diffPrice); 
                 }

                },                                                                         
                    error: function (xhr, ajaxOptions, thrownError) {                          
                    claudeDump.bigcharts.error = "HTTP " + xhr.status + " " + thrownError; 
                }      





            });  // end of AJAX call to bigcharts   



            $("div#right_bottom_container").css("background-color", "#F3F3FF");                   

            // AJAX call to yahoo finance 

            $("div#right_top_container").css("background-color", "#BBDDFF");                
            $.ajax({
            url: "proxy.php",
            data: {symbol: symbol,
                 originalSymbol: original_symbol, 
                 which_website: "yahoo", 
                 host_name: "finance.yahoo.com",
                 company_name: yahooCompanyName,
                 ten_day_volume: yahoo10DayVolume, 
                 total_volume: totalVolume, 
                 yesterday_volume: yesterdayVolume
                 },  
            async: false, 
            dataType: 'html',
            success:  function (data) {

              $("#entryPercentage").focus();  

              claudeDump.yahoo.raw = data; 

              finalObject = JSON.parse(data); 

              // save everything Yahoo sent ----
              $.extend(claudeDump.yahoo, finalObject);

              // the halt lists arrive as JSON text inside the JSON - turn them into real lists
              try { claudeDump.yahoo.halt_symbol_list = JSON.parse(finalObject.halt_symbol_list || "[]"); } catch (e) {}
              try { claudeDump.yahoo.currently_halted = JSON.parse(finalObject.currently_halted || "{}"); } catch (e) {}
              try { claudeDump.yahoo.resuming_today   = JSON.parse(finalObject.resuming_today   || "{}"); } catch (e) {}

              // this ticker's own halt status
              var cdSym = original_symbol.toUpperCase();
              claudeDump.yahoo.halted_today            = $.inArray(cdSym, claudeDump.yahoo.halt_symbol_list || []) !== -1;
              claudeDump.yahoo.currently_halted_reason = (claudeDump.yahoo.currently_halted || {})[cdSym] || null;
              claudeDump.yahoo.resuming_today_reason   = (claudeDump.yahoo.resuming_today   || {})[cdSym] || null;
              fetchClaudeDumpSecDocs(claudeDump.yahoo.cik);     // background - doesn't slow the lookup

              redFlagsYahooDone = true;                                     // the pipeline/industry check has run
              if (finalObject.red_flags === true) addRedFlag(finalObject.red_flag_text);
              else renderRedFlags();                                        // shows NO RED FLAGS if nothing else has been added

              // the big red CEO box lit up (Asian-pattern surname / Asian country) - say so in the red flag box too
              var acFlag = finalObject.asian_check;
              if (acFlag && acFlag.ceo_box_red) {
                  var why = [];
                  if ((acFlag.executives_matched || []).length)
                      why.push("ASIAN-PATTERN SURNAMES: " + acFlag.executives_matched.join(", ") + " (of " + acFlag.executives_checked + " officers/directors)");
                  if (acFlag.country_is_asian)
                      why.push("BASED IN " + acFlag.country);
                  if ((acFlag.description_countries || []).length)
                      why.push("DESCRIPTION MENTIONS " + acFlag.description_countries.join(", ").toUpperCase());
                  addRedFlag("ASIAN CHECK: " + (why.length ? why.join(" \u00B7 ") : "CEO BOX IS RED"));
              }

              runBlowoffCheck(cdSym);                                       // yesterday's blow-off pattern (daily bar + halts)

              cikNumber = finalObject.cik; 

              $("#cik").html(cikNumber); 

              yahooHtmlResults = finalObject.final_return; 
              haltSymbolList = JSON.parse(finalObject.halt_symbol_list); 

              currentlyHaltedList = JSON.parse(finalObject.currently_halted);
              
              resumingTodayList = JSON.parse(finalObject.resuming_today);
              descriptionRegex = finalObject.descriptionRegex; 

                if (Object.keys(currentlyHaltedList).length > 0 || Object.keys(resumingTodayList).length > 0) {
                    playCheckTradeHalts();  
                }

              if (haltSymbolList.includes(original_symbol))
              {
                  hasBeenHalted = true; 
              }

              if (finalObject.dividendCheckDate == 1)
              {
                 dividendCheckDate = 1; 
              }
              if (finalObject.checkReportDate == 1)
              {
                checkReportDate = 1; 
              }
              if (finalObject.checkAnnouncementDate == 1)
              {
                checkAnnouncementDate = 1; 
              }
              if (finalObject.checkPresentationDate == 1)
              {
                checkPresentationDate = 1; 
              }
              if (finalObject.checkHighlightDate == 1)
              {
                checkHighlightDate = 1; 
              }
              if (finalObject.checkParticipationDate == 1)
              {
                checkParticipationDate = 1; 
              }
              


              yahooCompanyName = " " + finalObject.final_return.match(/<h1(.*?)h1>/g) + " "; 

              google_keyword_string = yahooCompanyName;
              google_keyword_string = $.trim(google_keyword_string); 
              google_keyword_string = google_keyword_string.replace(/<h1>/ig, "");
              google_keyword_string = google_keyword_string.replace(/<\/h1>/ig, "");
              google_keyword_string = google_keyword_string.replace(/\(/ig, "");
              google_keyword_string = google_keyword_string.replace(/\)/ig, "");
              google_keyword_string = google_keyword_string.replace(/\,/ig, "");
              google_keyword_string = google_keyword_string.replace(/ /ig, "+");
              google_keyword_string = google_keyword_string.replace(/&/ig, "");
              google_keyword_string = google_keyword_string.replace(/amp;/ig, "");
              google_keyword_string = google_keyword_string.replace(/.international/ig, "");
              google_keyword_string = google_keyword_string.replace(/inc\./ig, "");
              google_keyword_string = google_keyword_string.replace(/ltd\./ig, "");

              $("div#bigcharts_yest_close").html(
                    "<a href='https://www.google.com/search?q=stock+" + symbol + "&tbm=nws' target='blank'>GOOGLE</a> &nbsp; " +
                    "<a href='https://synapse.patsnap.com/homepage/search' target='blank'>DRUG PIPE</a> &nbsp; " +
                    "<button onclick='prepareNoNewsChatGPT(\"" + symbol + "\")'>NO-NEWS</button> &nbsp; " +
                    "<button onclick='prepareNumDaysTradedChatGPT(\"" + symbol + "\", " + numDaysTraded + ")'>NUM DAYS</button> &nbsp; " +
                    "<button onclick='chatGPTHalts(\"" + symbol + "\")'>HALTS</button> &nbsp; "   
                );

              var currentlyHaltedKeys = Object.keys(currentlyHaltedList);
              var resumingTodayKeys   = Object.keys(resumingTodayList);

              if (currentlyHaltedKeys.length > 0 || resumingTodayKeys.length > 0)
              {
                  $("div#bigcharts_yest_close").append(generateHaltedStocksTable(currentlyHaltedList, resumingTodayList));
              }

              $("div#bigcharts_yest_close").append(descriptionRegex); 

              if (
                (finalObject.final_return.search(/there is google news/gi) > 0)
                )
              {
                 $("div#bigcharts_yest_close").css("background-color", "#FFA1A1");
              }
              else 
              {
                 $("div#bigcharts_yest_close").css("background-color", "#f3f3ff");
              }

              $("div#right_top_container").html(finalObject.final_return);

              var currentVolumeText = document.getElementById("vol_current"); 
              var volumeSpanText = currentVolumeText.innerText || currentVolumeText.textContent;  
              var currentVolumeString = volumeSpanText.match(/\d[\d,]*/)[0];
              var currentVolume = parseInt(currentVolumeString.replace(/,/g, ''));

              // If the current volume has already surpassed the previous day's volume. 

              if (currentVolume > parseInt($("#day1_total_volume").html().replace(/,/g, '')))              
              {
                alert("VOLUME HAS ALREADY EXCEEDED PREVIOUS DAY'S VOLUME"); 
              }

              $("#entryPercentage").focus();   


              // check if it's a Chinese or foreign stock

              if (yahooHtmlResults.search(/>United States</) > 0)
              {
                  foreignCountry = false;
              }

              if ((yahooHtmlResults.search(/China/i) > 0) || (yahooHtmlResults.search(/Hong Kong/i) > 0) || (yahooHtmlResults.search(/Taiwan/i) > 0))
              {
                  chineseStock = true;
              }

//              data = data.replace('<span id="country">China', '<span id="country" style="font-size:300px; background-color:red"><br><br>China<br>');

              if (finalObject.final_return.toLowerCase().search("couldn't resolve host name") != -1)
              {
                  openPage("http://ec2-54-210-42-143.compute-1.amazonaws.com/newslookup/proxy.php?symbol=" + symbol + "&which_website=yahoo&host_name=finance.yahoo.com&company_name=" + yahooCompanyName + "&ten_day_volume=" + yahoo10DayVolume + "&total_volume=" + totalVolume + "&yesterday_volume=" + yesterdayVolume);
              }

              var country = document.getElementById('country').innerHTML; 

              document.getElementById('country').innerHTML = "<a target='_blank' href = 'https://seekingalpha.com/symbol/" + symbol + "'>" + document.getElementById('country').innerHTML + "</a>"

              if ((country.search(/United States/i) < 0) || (country.search(/ALPHA/) > 0))
              {
                  // foreign stock: one big rounded red pill, always on one line
                  document.getElementById('country').style.cssText =
                      "display: block; width: fit-content; max-width: 100%; box-sizing: border-box; height: auto; " +
                      "font-size: 40px; font-weight: bold; line-height: 1.15; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; " +
                      "background-color: red; border: 4px solid #ffff00; border-radius: 14px; padding: 4px 18px; margin: 4px 0;";
                  $("#country a").css("color", "black");
              }
              else 
              {
                  document.getElementById('country').style.fontSize = "20px"; 
                  document.getElementById('country').style.backgroundColor = "rgb(255, 138, 138)";
                  document.getElementById('country').style.height = "25px"; 
              }

              yesterdaysClose = " " + finalObject.final_return.match(/<h4(.*?)h4>/g) + " "; 
              yesterdaysClose = yesterdaysClose.replace(/ <h4>/ig, "");
              yesterdaysClose = yesterdaysClose.replace(/<\/h4> /ig, "");         

              etfStringLocation =  yahooCompanyName.search(/ etf /i);
              etnStringLocation =  yahooCompanyName.search(/ etn /i);

              // if it is an ETF then we need to tell the proxy server that, so when it 
              // searches for marketwatch information it can insert "fund" instead of "stock"
              // in the URl. 

              if ((etfStringLocation > -1) || (etnStringLocation  > -1))
              {           
                  stockOrFund = "stock";
              } 
            },  // yahoo success function                                              
                error: function (xhr, ajaxOptions, thrownError) {                      
                    claudeDump.yahoo.error = "HTTP " + xhr.status + " " + thrownError; 
            }                                                                          
        });  // yahoo ajax    

        $("div#right_top_container").css("background-color", "#F3F3FF");
        $("#entryPercentage").focus();   

            // AJAX call to marketwatch 

            (function(){

/*               var eTradeIFrame = '<br><iframe id="etrade_iframe" src="https://www.etrade.wallst.com/v1/stocks/news/search_results.asp?symbol=' + symbol + '&rsO=new#lastTradeTime" width="675px" height="500px"></iframe>';  */
/*               var streetInsiderIFrame = '<br><iframe src="https://www.streetinsider.com/stock_lookup.php?LookUp=Get+Quote&q=' + symbol + '#stock_pod_nav" width="675px" height="300px"></iframe>';   */
              var checkSec = $("#check-sec").is(":checked")?"1":"0";

              $("div#left_bottom_container").css("background-color", "#BBDDFF");
                $.ajax({
                    url: "proxy_sec_xml.php",
                    data: {symbol: symbol,
                           originalSymbol: original_symbol, 
                           secCompanyName : secCompanyName,
                           cikNumber: cikNumber, 
                           checkSec: checkSec},

                     async: false, 
                    dataType: 'html',
                    success:  function (data) {
                      $("#entryPercentage").focus();   

                      claudeDump.sec.raw = data;
                      finalObject = JSON.parse(data); 
                      $.extend(claudeDump.sec, finalObject);

                      if (finalObject.dividendCheckDate == 1)
                      {
                        dividendCheckDate = 1; 
                      }

                      if (finalObject.checkReportDate == 1)
                      {
                        checkReportDate = 1; 
                      }

                      if (finalObject.checkAnnouncementDate == 1)
                      {
                        checkAnnouncementDate = 1; 
                      }

                      if (finalObject.checkPresentationDate == 1)
                      {
                        checkPresentationDate = 1; 
                      }
                      if (finalObject.checkParticipationDate == 1)
                      {
                        checkParticipationDate = 1; 
                      }




                      if (dividendCheckDate == 1)
                      {
                        alert("CHECK DIVIDEND DATE!!!!"); 
                      }
                      if (checkReportDate == 1)
                      {
                        alert("CHECK REPORT DATE!!!!"); 
                      }
                      if (checkAnnouncementDate == 1)
                      {
                        alert("CHECK ANNOUNCEMENT DATE!!!!"); 
                      }
                      if (checkPresentationDate == 1)
                      {
                        alert("CHECK PRESENTATION DATE!!!!"); 
                      }
                      if (checkHighlightDate == 1)
                      {
                        alert("CHECK HIGHLIGHT DATE!!!!"); 
                      }
                      if (checkParticipationDate == 1)
                      {
                        alert("CHECK PARTICIPATION DATE!!!"); 
                      }


var corporateActionsStocks=
{
  "FULC": "REVERSE SPLIT IS HAPPENING TODAY!!!!!!!!!",
  "BGL": "REVERSE SPLIT IS HAPPENING TODAY!!!!!!!!!",
  "ZCMD": "REVERSE SPLIT 1 TRADING DAYS AGO!!!!!!!!!",
  "PCSA": "REVERSE SPLIT 1 TRADING DAYS AGO!!!!!!!!!",
  "OPTT": "REVERSE SPLIT 1 TRADING DAYS AGO!!!!!!!!!",
  "GMHS": "REVERSE SPLIT 1 TRADING DAYS AGO!!!!!!!!!",
  "FMND": "REVERSE SPLIT 1 TRADING DAYS AGO!!!!!!!!!",
  "FBLL": "WAS LISTED 7 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "DGNX": "REVERSE SPLIT 1 TRADING DAYS AGO!!!!!!!!!",
  "CENN": "REVERSE SPLIT 1 TRADING DAYS AGO!!!!!!!!!",
  "AASE": "SYMBOL CHANGE 1 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "MYSZ": "REVERSE SPLIT 2 TRADING DAYS AGO!!!!!!!!!",
  "JDZG": "REVERSE SPLIT 2 TRADING DAYS AGO!!!!!!!!!",
  "HPAI": "REVERSE SPLIT 2 TRADING DAYS AGO!!!!!!!!!",
  "CYPH": "REVERSE SPLIT 2 TRADING DAYS AGO!!!!!!!!!",
  "CETX": "REVERSE SPLIT 2 TRADING DAYS AGO!!!!!!!!!",
  "BLNK": "REVERSE SPLIT 2 TRADING DAYS AGO!!!!!!!!!",
  "NACB": "WAS LISTED 3 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "AIFC": "REVERSE SPLIT 3 TRADING DAYS AGO!!!!!!!!!",
  "TGE": "REVERSE SPLIT 4 TRADING DAYS AGO!!!!!!!!!",
  "PRZO": "REVERSE SPLIT 4 TRADING DAYS AGO!!!!!!!!!",
  "AOMC": "SYMBOL CHANGE 4 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "TRLN": "REVERSE SPLIT 11 TRADING DAYS AGO!!!!!!!!!",
  "RITR": "SYMBOL CHANGE 5 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "RC": "REVERSE SPLIT 5 TRADING DAYS AGO!!!!!!!!!",
  "APRE": "REVERSE SPLIT 5 TRADING DAYS AGO!!!!!!!!!",
  "ZYMX": "SYMBOL CHANGE 6 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "YMAT": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "VWAV": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "VIVS": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "TSGB": "REVERSE SPLIT 21 TRADING DAYS AGO!!!!!!!!!",
  "RYDE": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "OPNW": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "OMSW": "SYMBOL CHANGE 6 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "OGEN": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "MYND": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "LABT": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "FRSX": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "CIGL": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "ABTS": "REVERSE SPLIT 6 TRADING DAYS AGO!!!!!!!!!",
  "SSTO": "SYMBOL CHANGE 7 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "MDXH": "REVERSE SPLIT 7 TRADING DAYS AGO!!!!!!!!!",
  "INVZ": "REVERSE SPLIT 7 TRADING DAYS AGO!!!!!!!!!",
  "FDVS": "SYMBOL CHANGE 7 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "CAN": "REVERSE SPLIT 7 TRADING DAYS AGO!!!!!!!!!",
  "SUPA": "SYMBOL CHANGE 8 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "FCHL": "REVERSE SPLIT 8 TRADING DAYS AGO!!!!!!!!!",
  "CRMTQ": "SYMBOL CHANGE 8 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "CHSN": "REVERSE SPLIT 8 TRADING DAYS AGO!!!!!!!!!",
  "TOVX": "REVERSE SPLIT 9 TRADING DAYS AGO!!!!!!!!!",
  "TGHL": "REVERSE SPLIT 9 TRADING DAYS AGO!!!!!!!!!",
  "SXTP": "REVERSE SPLIT 9 TRADING DAYS AGO!!!!!!!!!",
  "RACV": "WAS LISTED 9 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "AGXI": "WAS LISTED 9 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "VIVK": "REVERSE SPLIT 10 TRADING DAYS AGO!!!!!!!!!",
  "TRUG": "REVERSE SPLIT 10 TRADING DAYS AGO!!!!!!!!!",
  "HXHX": "REVERSE SPLIT 10 TRADING DAYS AGO!!!!!!!!!",
  "CRIS": "REVERSE SPLIT 10 TRADING DAYS AGO!!!!!!!!!",
  "WHLR": "REVERSE SPLIT 11 TRADING DAYS AGO!!!!!!!!!",
  "VBIO": "REVERSE SPLIT 11 TRADING DAYS AGO!!!!!!!!!",
  "POWB": "REVERSE SPLIT 11 TRADING DAYS AGO!!!!!!!!!",
  "NIVF": "REVERSE SPLIT 11 TRADING DAYS AGO!!!!!!!!!",
  "MTEN": "REVERSE SPLIT 11 TRADING DAYS AGO!!!!!!!!!",
  "GDHG": "REVERSE SPLIT 11 TRADING DAYS AGO!!!!!!!!!",
  "DDC": "REVERSE SPLIT 11 TRADING DAYS AGO!!!!!!!!!",
  "CHAI": "REVERSE SPLIT 11 TRADING DAYS AGO!!!!!!!!!",
  "BFRG": "REVERSE SPLIT 11 TRADING DAYS AGO!!!!!!!!!",
  "YAAS": "REVERSE SPLIT 12 TRADING DAYS AGO!!!!!!!!!",
  "SPRC": "REVERSE SPLIT 12 TRADING DAYS AGO!!!!!!!!!",
  "SGLY": "REVERSE SPLIT 12 TRADING DAYS AGO!!!!!!!!!",
  "PFSA": "REVERSE SPLIT 12 TRADING DAYS AGO!!!!!!!!!",
  "INLF": "REVERSE SPLIT 12 TRADING DAYS AGO!!!!!!!!!",
  "INEO": "REVERSE SPLIT 12 TRADING DAYS AGO!!!!!!!!!",
  "HUDI": "REVERSE SPLIT 12 TRADING DAYS AGO!!!!!!!!!",
  "GMEX": "REVERSE SPLIT 12 TRADING DAYS AGO!!!!!!!!!",
  "RMTX": "REVERSE SPLIT 14 TRADING DAYS AGO!!!!!!!!!",
  "FNUC": "REVERSE SPLIT 14 TRADING DAYS AGO!!!!!!!!!",
  "BFLR": "SYMBOL CHANGE 14 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "RBNE": "REVERSE SPLIT 15 TRADING DAYS AGO!!!!!!!!!",
  "QSPC": "SYMBOL CHANGE 15 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "OBMT": "SYMBOL CHANGE 15 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "JAGX": "REVERSE SPLIT 15 TRADING DAYS AGO!!!!!!!!!",
  "ISPC": "REVERSE SPLIT 15 TRADING DAYS AGO!!!!!!!!!",
  "GFAI": "REVERSE SPLIT 15 TRADING DAYS AGO!!!!!!!!!",
  "CODX": "REVERSE SPLIT 15 TRADING DAYS AGO!!!!!!!!!",
  "CCTG": "REVERSE SPLIT 15 TRADING DAYS AGO!!!!!!!!!",
  "VESI": "SYMBOL CHANGE 16 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "TOPP": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "SRTM": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "SMTK": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "RIME": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "PARA": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "LSTA": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "ITP": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "IMCC": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "EVRL": "SYMBOL CHANGE 16 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "CYAB": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "CLYD": "WAS LISTED 16 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "BRNX": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "BIP": "WAS LISTED 16 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "AVZO": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "AUUD": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "AEI": "REVERSE SPLIT 16 TRADING DAYS AGO!!!!!!!!!",
  "SOS": "REVERSE SPLIT 17 TRADING DAYS AGO!!!!!!!!!",
  "SONN": "WAS LISTED 17 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "NTCL": "REVERSE SPLIT 17 TRADING DAYS AGO!!!!!!!!!",
  "NIXX": "REVERSE SPLIT 17 TRADING DAYS AGO!!!!!!!!!",
  "MERCQ": "SYMBOL CHANGE 17 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "LICN": "REVERSE SPLIT 17 TRADING DAYS AGO!!!!!!!!!",
  "GNS": "REVERSE SPLIT 17 TRADING DAYS AGO!!!!!!!!!",
  "CZZL": "WAS LISTED 17 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "YFOR": "REVERSE SPLIT 18 TRADING DAYS AGO!!!!!!!!!",
  "SNTI": "REVERSE SPLIT 18 TRADING DAYS AGO!!!!!!!!!",
  "SCNI": "REVERSE SPLIT 18 TRADING DAYS AGO!!!!!!!!!",
  "FMBM": "WAS LISTED 18 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "ANT": "WAS LISTED 18 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "ZOAR": "WAS LISTED 19 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "SPWR": "REVERSE SPLIT 19 TRADING DAYS AGO!!!!!!!!!",
  "MKDW": "REVERSE SPLIT 19 TRADING DAYS AGO!!!!!!!!!",
  "GUER": "WAS LISTED 19 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "VRSA": "SYMBOL CHANGE 20 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "TXR": "WAS LISTED 20 TRADING DAYS AGO!!! AT LEAST 38 PERCENT!!!",
  "SLQT": "REVERSE SPLIT 20 TRADING DAYS AGO!!!!!!!!!",
  "RCT": "REVERSE SPLIT 20 TRADING DAYS AGO!!!!!!!!!",
  "MOBX": "REVERSE SPLIT 20 TRADING DAYS AGO!!!!!!!!!",
  "LOBO": "REVERSE SPLIT 20 TRADING DAYS AGO!!!!!!!!!",
  "FCDH": "REVERSE SPLIT 20 TRADING DAYS AGO!!!!!!!!!",
  "EDBL": "REVERSE SPLIT 20 TRADING DAYS AGO!!!!!!!!!",
  "ACCH": "SYMBOL CHANGE 20 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "YMT": "REVERSE SPLIT 21 TRADING DAYS AGO!!!!!!!!!",
  "SGRX": "REVERSE SPLIT 21 TRADING DAYS AGO!!!!!!!!!",
  "PLCEQ": "SYMBOL CHANGE 21 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "NCT": "REVERSE SPLIT 21 TRADING DAYS AGO!!!!!!!!!",
  "KALA": "REVERSE SPLIT 21 TRADING DAYS AGO!!!!!!!!!",
  "HZN": "SYMBOL CHANGE 21 TRADING DAYS AGO!!! 38 PERCENT!!!",
  "DFSC": "REVERSE SPLIT 21 TRADING DAYS AGO!!!!!!!!!"
};

claudeDump.sec.corporate_action = corporateActionsStocks[symbol] || null;



if (corporateActionsStocks.hasOwnProperty(symbol))
{
  $("#corporate-actions-text").text(corporateActionsStocks[symbol]);
  document.getElementById('corporate-actions-modal').style.display = "block";
}

                      if ((parseInt(finalObject.industryCount) > 7) && (finalObject.industry != "Biotechnology"))
                      {
                        alert("Sector count is over 6, back off"); 
                      }

                      if (
                        (yahooHtmlResults.search(/reverse split|reverse stock split/gi) > 0) ||
                        (finalObject.html.search(/reverse split|reverse stock split/gi) > 0)
                        )
                      {
                          reverseStockSplit = true; 
                      }

                      if (
                        (yahooHtmlResults.search(/delist|de-list/gi) > 0) || 
                        (finalObject.html.search(/delist|de-list/gi) > 0)
                        )
                      {
                          varDelist = true;
                      }

                      if (varDelist == true)
                      {
                        playDelist();
                      }

                      if (dayOneLow < -10)
                      {
                          alert("DROPPED " + dayOneLow + "% YESTERDAY"); 
                      }

                      if (newStock == true)
                      {
                          alert("Stock has not traded a full month.  OHLC only shows " + numDaysTraded + " days traded."); 
                      }

                      if (hasBeenHalted == true)
                      {
                          alert("STOCK HAS BEEN HALTED!  If it's a news stock you can chase it, if no news then stay away.\n\nIf the company is being bought, check the new price of the shares."); 
                      }

                      $("div#left_bottom_container").html(finalObject.html);   /*streetInsiderIFrame + */
                      fetchClaudeDumpArticles();     // background - text of the NEW news articles (all news sources are in by now)

                  },   // end of sec success function
                  error: function (xhr, ajaxOptions, thrownError) {
                      claudeDump.sec.error = "HTTP " + xhr.status + " " + thrownError;
                  }

                });  // end of AJAX call to marketwatch    





              $("div#left_bottom_container").css("background-color", "#F3F3FF");   

            })(1);




        $("h1").css({"padding-top" : "0px", "margin-top" : "0px", "padding-bottom" : "0px", "margin-bottom" : "0px"}); 
        $("#entryPercentage").focus();

        var warningMessage = ""; 

        // any previous-day spike greater than 15% will be considered high-risk 
        var day1 = parseFloat($("#day1").html());
        var day2 = parseFloat($("#day2").html());
        var day3 = parseFloat($("#day3").html());
        var day4 = parseFloat($("#day4").html());
        var day5 = parseFloat($("#day5").html());

        var highRiskFlag = 0; 

        if (!isNaN(day1) && (day1 > 21)) 
        {
            highRiskFlag = 1; 
            warningMessage += " ** HIGH RISK STOCK!!! ** ";
            $("#day1").css({'background-color' : 'red', 'font-size' : '17px'});
            $("#day1").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
        }
        else if (!isNaN(day1) && (day1 < -15))
        {
            $("#day1").css({'background-color' : 'yellow', 'font-size' : '17px'});
            $("#day1").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
        }

        let spikePercent = parseFloat($("#day1").html().replace(/,/g, ''));
        let prevClose = parseFloat($("#yestCloseText").val());

        if (isNaN($("#day1").html()))
        {
            alert("ERROR IN PREVIOUS SPIKE NUMBER!!!"); 
        }

        if (!isNaN(spikePercent) && (spikePercent > 24)) {

            let priceType = "dollar";

            if (prevClose < 1.00 && prevClose >= 0.50)
                priceType = "penny";

            if (prevClose < 0.50)
                priceType = "subpenny";

            let flushTarget = expectedHighRiskPercentage(spikePercent, priceType);

            // Tooltip text
            let tooltipText =
                "Suggested Entry %: " + flushTarget + "%\n" +
                "Type: " + priceType;

            // Remove previous tooltip if any
            $("#day1").off("mouseenter").off("mouseleave");

            // Add hover event to show browser default tooltip
            $("#day1").attr("title", tooltipText);
        }

        if (!isNaN(day2) && (day2 > 15))
        {
            $("#day2").css({'background-color' : 'red', 'font-size' : '17px'});
        }
        else if (!isNaN(day2) && (day2 < -15))
        {
            $("#day2").css({'background-color' : 'yellow', 'font-size' : '17px'});
        }

        if (!isNaN(day3) && (day3 > 15))
        {
            $("#day3").css({'background-color' : 'red', 'font-size' : '17px'});
        }
        else if (!isNaN(day3) && (day3 < -15))
        {
            $("#day3").css({'background-color' : 'yellow', 'font-size' : '17px'});
        }
        var day1_volume = parseFloat($("#day1_volume").html().replace(/,/g, ""));

        if (!isNaN(day1_volume) && (day1_volume >= 5.0))
        {
            highRiskFlag = 1; 
            warningMessage += " ** HIGH RISK STOCK!!! ** ";
            $("#day1_volume").html($("#day1_volume").html() + "  VOL!!");
            $("#day1_volume").css({'background-color' : 'red', 'font-size' : '17px'});
            $("#day1_volume").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
            alert("VOLUME SPIKE!  HIGH RISK!"); 
        }

        if (highRiskFlag == 1)
        {
//             playHighRiskStock(); 
        }

        var day1_low = parseFloat($("#day1_low").html());
        var day2_low = parseFloat($("#day2_low").html());
        var day3_low = parseFloat($("#day3_low").html());

        if (!isNaN(day1_low) && (day1_low < -10))
        {
            warningMessage += " ** LOW DROP STOCK!!! ** ";
            $("#day1_low").css({'background-color' : 'red', 'font-size' : '19px'});
            $("#day1_low").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);
        }
        else if (!isNaN(day1_low) && (day1_low > 0))
        {
            $("#day1_low").css({'background-color' : '#00ff00', 'font-size' : '19px'});
        }  

        if (!isNaN(day2_low) && (day2_low < -10))
        {
            warningMessage += " ** LOW DROP STOCK!!! ** ";
            $("#day2_low").css({'background-color' : 'red', 'font-size' : '19px'});
        }
        else if (!isNaN(day2_low) && (day2_low > 0))
        {
            $("#day2_low").css({'background-color' : '#00ff00', 'font-size' : '19px'});
        }  

        if (!isNaN(day3_low) && (day3_low < -10))
        {
            warningMessage += " ** LOW DROP STOCK!!! ** ";
            $("#day3_low").css({'background-color' : 'red', 'font-size' : '19px'});
        }
        else if (!isNaN(day3_low) && (day3_low > 0))
        {
            $("#day3_low").css({'background-color' : '#00ff00', 'font-size' : '19px'});
        }  

        if (exchange == "PK")
        {
          $("#left_bottom_container").css("background-color", "#FFC0CB");  
          $("#right_top_container").css("background-color", "#FFC0CB");  
          alert("MAKE SURE THE PREVIOUS DAY'S CLOSING MATCHES WITH TMS!!!!!!"); 
        }

        if (chineseStock == true)
        {
//             playChineseStock(); 
            warningMessage += " ** CHINESE COMPANY - 58% ** ";   
            $("#right_top_container").css("background-color", "yellow");            
        }
        else if (foreignCountry == true)
        {
//            playForeignStock();
            warningMessage += " ** FOREIGN COMPANY ** ";
        }

        // check for any volume alerts

        $("#modal-symbol-dollar-drop").html(symbol);
        $("#dollar-drop-average").html(fiveDayAverageVolume.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ","));

        $("#modal-symbol-penny-drop").html(symbol);
        $("#penny-drop-average").html(fiveDayAverageVolume.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ","));


        if (fiveDayAverageVolume < 100000)
        {
          playLowVolumeStock();
          warningMessage += " ** LOW AVERAGE VOLUME ** ";
          $("#five-day-average-volume").css("background-color", "red"); 
          $("#five-day-average-volume").css("font-size", "25px"); 
        }

        if (warningMessage != "")
        {
//            alert(warningMessage);
        }

        var myIframe = document.getElementById('streetInsiderIFrame');
        if (myIframe != null)
        {
            myIframe.contentWindow.scrollTo(75, 100); 
        }

        $("#entryPercentage").focus();  

    } // end of function startProcess() end of startProcess

    // once the submit button is cl"pk"icked
   $("#submit_button").click(function(){

      startProcess();

    }); // End of click function 

    // Change the amount spending to the allotted Pink Sheet amount
   $("#changeAmountSpending").click(function(){

      $("#amountSpending").val("200");
      calcAll();
      CopyToClipboard();  
    }); // End of click function 

    // once the submit button is clicked
   $("#thirdAmountSpending").click(function(){
/*
      var amount = parseInt($("#amountSpending").val()); 
      amount = amount/3; 
      $("#amountSpending").val(amount);
*/
      $("#amountSpending").val("700.00"); 

      calcAll();
      CopyToClipboard();  
    }); // End of click function 

   $("#halfAmountSpending").click(function(){
/*
      var amount = parseInt($("#amountSpending").val()); 
      amount = amount/2; 
      $("#amountSpending").val(amount);
*/
      $("#amountSpending").val("300"); 

      calcAll();
      CopyToClipboard();  
    }); // End of click function 

   $("#minimalAmountSpending").click(function(){
/*
      var amount = parseInt($("#amountSpending").val()); 
      amount = amount/2; 
      $("#amountSpending").val(amount);
*/
      $("#amountSpending").val("250"); 

      calcAll();
      CopyToClipboard();  
    }); // End of click function 


   $("#entry_26").click(function(){

      $("#entryPercentage").val("26.00"); 
      $("#amountSpending").val("700.00"); 

      var yesterdaysClose = $('#yestCloseText').val(); 
      var newPrice = yesterdaysClose - (yesterdaysClose*26.00/100); 
      if (yesterdaysClose > 1.00){
        newPrice = newPrice.toFixed(2);         
      }
      else
      {
        newPrice = newPrice.toFixed(4); 
      }
      $('#entryPrice').val(newPrice);

      calcAll();
      CopyToClipboard();  
    }); // End of click function 

   $("#asian_stocks").click(function(){

      $("#entryPercentage").val("90"); 
      $("#amountSpending").val("120"); 

      var yesterdaysClose = $('#yestCloseText').val(); 
      var newPrice = yesterdaysClose - (yesterdaysClose*90/100); 
      if (yesterdaysClose > 1.00){
        newPrice = newPrice.toFixed(2);         
      }
      else
      {
        newPrice = newPrice.toFixed(4); 
      }
      $('#entryPrice').val(newPrice); 

      calcAll();
      CopyToClipboard();  
    }); // End of click function 

   $("#asian_early").click(function(){

      $("#entryPercentage").val("80.00"); 
      $("#amountSpending").val("120"); 

      var yesterdaysClose = $('#yestCloseText').val(); 
      var newPrice = yesterdaysClose - (yesterdaysClose*80.00/100); 
      if (yesterdaysClose > 1.00){
        newPrice = newPrice.toFixed(2);         
      }
      else
      {
        newPrice = newPrice.toFixed(4); 
      }
      $('#entryPrice').val(newPrice); 

      calcAll();
      CopyToClipboard();  
    }); // End of click function 

    $("#net_income").click(function(){
      $("#entryPercentage").val("40.00"); 
      $("#amountSpending").val("700.00"); 


      var yesterdaysClose = $('#yestCloseText').val(); 
      var newPrice = yesterdaysClose - (yesterdaysClose*40.00/100); 
      if (yesterdaysClose > 1.00){
        newPrice = newPrice.toFixed(2);         
      }
      else
      {
        newPrice = newPrice.toFixed(4); 
      }
      $('#entryPrice').val(newPrice); 
      calcAll();
      CopyToClipboard();  

    }); // End of click function 

    $("#net_income_penny").click(function(){
      $("#entryPercentage").val("50.00"); 
      $("#amountSpending").val("700.00"); 

      var yesterdaysClose = $('#yestCloseText').val(); 
      var newPrice = yesterdaysClose - (yesterdaysClose*50.00/100); 
      if (yesterdaysClose > 1.00){
        newPrice = newPrice.toFixed(2);         
      }
      else
      {
        newPrice = newPrice.toFixed(4); 
      }
      $('#entryPrice').val(newPrice); 
      calcAll();
      CopyToClipboard();  

    }); // End of click function 


    $("#net_loss").click(function(){
      $("#entryPercentage").val("52.5"); 
      $("#amountSpending").val("700.00"); 

      var yesterdaysClose = $('#yestCloseText').val(); 
      var newPrice = yesterdaysClose - (yesterdaysClose*52.5/100); 
      if (yesterdaysClose > 1.00){
        newPrice = newPrice.toFixed(2);         
      }
      else
      {
        newPrice = newPrice.toFixed(4); 
      }

      $('#entryPrice').val(newPrice); 
      calcAll();
      CopyToClipboard();  

    }); // End of click function 

    $("#net_loss_penny").click(function(){
      $("#entryPercentage").val("62.50"); 
      $("#amountSpending").val("700.00"); 

      var yesterdaysClose = $('#yestCloseText').val(); 
      var newPrice = yesterdaysClose - (yesterdaysClose*62.50/100); 
      if (yesterdaysClose > 1.00){
        newPrice = newPrice.toFixed(2);         
      }
      else
      {
        newPrice = newPrice.toFixed(4); 
      }
      $('#entryPrice').val(newPrice); 
      calcAll();
      CopyToClipboard();  

    }); // End of click function 

    $("#entry_31").click(function(){

      $("#entryPercentage").val("31.00"); 
      $("#amountSpending").val("700.00"); 

      var yesterdaysClose = $('#yestCloseText').val(); 
      var newPrice = yesterdaysClose - (yesterdaysClose*31.00/100); 
      if (yesterdaysClose > 1.00){
        newPrice = newPrice.toFixed(2);         
      }
      else
      {
        newPrice = newPrice.toFixed(4); 
      }

      $('#entryPrice').val(newPrice); 
      calcAll();
      CopyToClipboard();  

    }); // End of click function 

    $("#entry_35").click(function(){

      $("#entryPercentage").val("35.00"); 
      $("#amountSpending").val("700.00"); 

      var yesterdaysClose = $('#yestCloseText').val(); 
      var newPrice = yesterdaysClose - (yesterdaysClose*35.00/100); 
      if (yesterdaysClose > 1.00){
        newPrice = newPrice.toFixed(2);         
      }
      else
      {
        newPrice = newPrice.toFixed(4); 
      }

      $('#entryPrice').val(newPrice); 
      calcAll();
      CopyToClipboard();  

    }); // End of click function 

   $("#earnings_button").click(function(){

      saveEarnings();

    }); // End of click function 

   $("#etrade_order").click(function(){

      placeEtradeOrder();

    }); // End of click function 

    // email the trade to Jay 
    $("#email_trade").click(function(){
      
    var orderString = $("#orderStub").val();

    if ($('input#check_offering').is(':checked')) 
    {
      var yestClose = $('#yestCloseText').val();
      var yestCloseDecimal = yestClose.substr(yestClose.indexOf("."), yestClose.length - yestClose.indexOf("."));
      if (yestCloseDecimal.length == 2)
      {
        yestClose = yestClose + "0";
      }
      orderString = orderString.replace(")", " down from offer price of $" + yestClose + ")"); 
      $('input#check_offering').attr('checked', false);
    }   

      $.ajax({
          url: "email.php",
          data: {trade: orderString},
           async: false, 
          dataType: 'html',
          success:  function (data) {
            alert(data);
          }
      });  // end of AJAX call 

    }); // end of e-mail trade button 

    $('#quote_input').keypress(function(e){
          if(e.keyCode==13)
          $('#submit_button').click();
    	});

    $('#entryPercentage').keypress(function(e){

//          if ($("#right_top_container").is(":hidden") && ($("#left_bottom_container").is(":hidden")))

/*
          if ($('#unlockNews').html() == "0") 
          {
            $("#entryPercentage").val(""); 
             alert("- CHECK FOR L-BARS"); 
            $('#unlockNews').html("1"); 
            return; 
          }
*/ 

/*
          var volumeChecked = $("#volumeChecked").html();
          if (volumeChecked == "0")
          {
            var modal = document.getElementById('myModal');
            modal.style.display = "block";
            setTimeout(function(){ 
              var modal = document.getElementById('myModal');
              modal.style.display = "none";
            }, 750);

            $("#volumeChecked").html("1");
          }
*/
 
          if(e.keyCode==13)
          {
            calcAll(); 
            $('#copy_price_to_percentage').click();
            CopyToClipboard();  
            $("#entryPrice").focus();   
            var theLength = $("#entryPrice").val().length;
            var input = $("#entryPrice"); 
            input[0].setSelectionRange(theLength, theLength);   

            var eTradeLowPercentage = parseFloat($("#eTradeLowPercentage").html());
            var currentPercent = parseFloat($(this).val()); 

            if (currentPercent < eTradeLowPercentage)
            {
              $("#orderStub").css("background-color", "#FF0000");  
            }
            else
            {
              $("#orderStub").css("background-color", "#FFFFFF");  
            }

            $("#td_bigcharts_change").fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300).fadeOut(300).fadeIn(300);

            if(
             ( 
              ( parseInt($("#day1_total_volume").html().replace(/,/g, '')) < parseInt("50000")) || 
              ( parseInt($("#day2_total_volume").html().replace(/,/g, '')) < parseInt("50000")) || 
              ( parseInt($("#day3_total_volume").html().replace(/,/g, '')) < parseInt("50000")) || 
              ( parseInt($("#day4_total_volume").html().replace(/,/g, '')) < parseInt("50000")) || 
              ( parseInt($("#day5_total_volume").html().replace(/,/g, '')) < parseInt("50000"))
                )
              && 
              ( parseFloat($(this).val()) < parseFloat("25.00"))
              )
              {
                  setTimeout(function(){
                      alert("Low-volume alert.  Check volume"); 
                  }, 300);
              }

              // If it's high-risk and it spiked over 100%, just take 4.2%

             if(
                  (parseInt($("#day1").html().replace(/,/g, '')) > 100) && 
              (
                ( parseFloat($(this).val()) == parseFloat("23.00"))
              )

             )
              {
                  setTimeout(function(){
                      alert("It spiked over 100% the previous day, 1) Take 4.2% profit, 2) TWO-TIER, or 3) GO LOWER"); 
                  }, 300);

              }

             if(
                  (parseInt($("#day1").html().replace(/,/g, '')) > 100) && 
              (
                ( parseFloat($(this).val()) == parseFloat("28.00"))
              )

             )
              {
                  setTimeout(function(){
                      alert("It spiked over 100% the previous day, only take 5.5% profit, 2) TWO-TIER, or 3) GO LOWER"); 
                  }, 300);

              }


              var original_symbol = $.trim($("#quote_input").val()); 
              var hasPeriod = original_symbol.indexOf('.'); 
              var length = original_symbol.length; 

              if (
                  (parseFloat($(this).val()) < parseFloat("60.00")) && 
                  (
                    (hasPeriod != -1) ||
                    (length == 5)
                  )
                )
                {
                    setTimeout(function(){
                        alert("You can't chase secondary securities before 60%.  Set it to at least 60%"); 
                    }, 200);
                }

          } 

    });  // end of entryPercentage keypress function


    $("#notes").click(function () {
        var notesModal = document.getElementById('notes-modal');
            notesModal.style.display = "block"; 
      }); 

    $("#notes-modal").click(function(){
        var notesModal = document.getElementById('notes-modal');
            notesModal.style.display = "none"; 
    }); 

    $("#jays-notes").click(function(){
        var notesModal = document.getElementById('jays-notes-modal');
            notesModal.style.display = "block"; 
    });

    $("#jays-notes-modal").click(function(){
        var notesModal = document.getElementById('jays-notes-modal');
            notesModal.style.display = "none"; 
    });




    $("#low-volume-dollar-chart").click(function () {
        var chartModal = document.getElementById('low-volume-dollar-chart-modal');
            chartModal.style.display = "block"; 
      }); 

    $("#low-volume-dollar-chart-modal").click(function(){
        var notesModal = document.getElementById('low-volume-dollar-chart-modal');
            notesModal.style.display = "none"; 
    }); 

    $("#low-volume-penny-chart").click(function () {
        var chartModal = document.getElementById('low-volume-penny-chart-modal');
            chartModal.style.display = "block"; 
      }); 

    $("#low-volume-penny-chart-modal").click(function(){
        var notesModal = document.getElementById('low-volume-penny-chart-modal');
            notesModal.style.display = "none"; 
    }); 

    $("#check-for-l-bars").click(function(){
        var notesModal = document.getElementById('check-for-l-bars');
            notesModal.style.display = "none"; 
    }); 

    // Corporate actions modal: closes ONLY with its OK button (clicking elsewhere does nothing)
    $(document.body).on('click', '#corporate-actions-ok', function(){
        document.getElementById('corporate-actions-modal').style.display = "none";
    }); 

    // Blow-off modal: closes ONLY with its OK button (clicking elsewhere does nothing)
    $(document.body).on('click', '#blowoff-ok', function(){
        document.getElementById('blowoff-modal').style.display = "none";
    }); 

    // Bankruptcy modal: closes ONLY with its OK button
    $(document.body).on('click', '#bankruptcy-ok', function(){
        document.getElementById('bankruptcy-modal').style.display = "none";
    });

    // SPAC modal: closes ONLY with its OK button
    $(document.body).on('click', '#spac-ok', function(){
        document.getElementById('spac-modal').style.display = "none";
    }); 


    // ---------- YESTERDAY'S DROP vs ENTRY % ----------
    // If yesterday dropped more than my entry % (e.g. dropped 75%, I want in at 25%), warn me:
    // a stock that just fell 75% in a day can easily fall more than 25% today.
    function checkDropVsEntry() {
        var dayOneDrop = parseFloat($("#day1_low").text());          // e.g. -51.81
        var entryPct   = parseFloat($("#entryPercentage").val());    // e.g. 50
        if (isNaN(dayOneDrop) || isNaN(entryPct) || dayOneDrop >= 0) return;

        if (Math.abs(dayOneDrop) > entryPct) {
            $("#drop-vs-entry-text").html("Yesterday it dropped <b>" + Math.abs(dayOneDrop).toFixed(2) +
                                          "%</b><br>Your entry is only <b>" + entryPct.toFixed(2) + "%</b>");
            document.getElementById('drop-vs-entry-modal').style.display = "block";
        }
    }

    // Entry buttons - bound after their own click handlers, so the % is already filled in when this runs
    $("#asian_stocks, #asian_early, #net_loss_penny, #net_loss, #net_income_penny, #net_income, #entry_35, #entry_31, #entry_26").click(checkDropVsEntry);

    // Typed into the Percent box - fires on Enter / Tab / clicking away, not on every keystroke
    $("#entryPercentage").on('change', checkDropVsEntry);

    // Drop-vs-entry modal: closes ONLY with its OK button
    $(document.body).on('click', '#drop-vs-entry-ok', function(){
        document.getElementById('drop-vs-entry-modal').style.display = "none";
    });

    $(document.body).on('keyup', "#entryPercentage", function(){



    });  // end of entryPrice change function

    $(document.body).on('keyup', "#entryPrice", function(){
          calcAll(); 
          CopyToClipboard();
          $("#entryPrice").focus();
          calcBigChartsPercentage(); 
    });  // end of entryPrice change function


    $('#yestCloseText').keypress(function(e){

    });  // end of yestCloseText keypress function

    $(document.body).on('keyup', "#yestCloseText", function(e){
          calcAll(); 
    });  // when yesterday close changes 

    $(document.body).on('keyup', "#amountSpending", function(){

          // in case I accidentally type in more than I should be trading with
          var thisValue = parseInt($(this).val()); 
          if (thisValue > 700)
          {
            thisValue = 700;
            $(this).val(thisValue);
          }

          calcAll(); 
          CopyToClipboard();
          $("#amountSpending").focus();

    });  // when you change the amount you are putting down changes 

    $(document.body).on('change', "input[type=radio][name=roundShares]", function(){
          calcAll(); 
          CopyToClipboard();
         $("#roundShares").focus();
    });  // when one of the round-to-nearest radio buttons changes

    $(document.body).on('keyup', "#orderStub", function(){
           reCalcOrderStub(); 
    });  // when one of the round-to-nearest radio buttons changes


    $("#entryPrice").click(function(){
      var volumeChecked = $("#volumeChecked").html();
    });

    $("#red_flags_container").click(function(){
        $('#unlockNews').html("1"); 
        $("#entryPercentage").val(""); 
    });

    $("#yestCloseText").val("");
    $("#entryPrice").val("-----"); 
    $("#eTradeLow").html("");
    $("#eTradeHigh").html("");
    $("#day5").html("");
    $("#day4").html("");
    $("#day3").html("");
    $("#day2").html("");
    $("#day1").html("");
    $("#entryPercentage").val("-----");
    $("#amountSpending").val("-----");
    $("#orderStub").val("-----------------------");    
    $('input#check_offering').attr('checked', false);

    var tickerSymbol = $.trim($("#quote_input").val()); 
    if (tickerSymbol.toLowerCase().search("undefined index") == -1)
    {
        startProcess(); 
        CopyToClipboard(); 
    }

});  // End of the initial automatically called function

