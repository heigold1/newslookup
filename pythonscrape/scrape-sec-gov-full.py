#!/usr/bin/python3

import re
from datetime import datetime, timedelta
from dateutil import parser
import requests
import json
import sys
from zoneinfo import ZoneInfo

NY = ZoneInfo("America/New_York")

def to_ny(utc_date):
    # SEC's acceptanceDateTime is UTC (that's what the "Z" on the end means) - convert it to New York time
    return parser.isoparse(utc_date).astimezone(NY)


# ---------------------------------------------------------------------------
# Date/time helpers - unchanged from your RSS-based version
# ---------------------------------------------------------------------------

def days_back_date(days):
    today = datetime.now(NY)
    past_date = today - timedelta(days=days)
    return past_date.strftime('%Y-%m-%d')

def get_date_from_utc(utc_date):
    return to_ny(utc_date).strftime("%Y-%m-%d")

def get_ampm_time_from_utc(utc_date):
    dt = to_ny(utc_date)
    hour = dt.hour
    am_pm = "AM"

    if hour >= 12:
        am_pm = "PM"
        if hour > 12:
            hour -= 12
    elif hour == 0:
        hour = 12

    minute = dt.minute
    return f"{hour}:{minute:02d} {am_pm}"

def timestamp_is_safe(utc_date):
    dt = to_ny(utc_date)
    hour = dt.hour
    return hour <= 12

def get_today_trade_date():
    return datetime.now(NY).strftime('%Y-%m-%d')

def get_trade_date(days_ago):
    trade_date = datetime.now(NY) - timedelta(days=days_ago)
    return trade_date.strftime('%Y-%m-%d')


# ---------------------------------------------------------------------------
# form code -> description text.
#
# The old RSS/Atom feed handed you a ready-made "form-name" description
# straight from SEC (e.g. "Current report" for an 8-K). The JSON submissions
# API only gives you the raw form code (e.g. "8-K"), so this table rebuilds
# an equivalent description string -- specifically so the title regex rules
# below (which search for phrases like "annual report", "business
# combination", "offered to employees", etc.) keep firing the same way they
# did against the RSS feed.
#
# CONFIDENCE: the common forms below (8-K, 10-K, 10-Q, S-1/S-3/S-4/S-8,
# Form 3/4/5, SC 13D/G, 424B*, NT filings, D, 144, 6-K, 20-F, DEFA14A,
# Form 10, 8-A) are wording I'm confident matches SEC's own form-name text
# closely enough to keep tripping the same regexes. The three marked
# "unverified" below are my best guess at which form produces the phrase
# your regex is hunting for -- I could not confirm the exact EDGAR code/
# wording from here, so check those against a real filing before trusting
# the highlight.
# ---------------------------------------------------------------------------

FORM_NAME_DESCRIPTIONS = {
    '8-K': 'Current report',
    '8-K/A': 'Current report',
    '10-K': 'Annual report [Section 13 and 15(d), not S-K Item 405]',
    '10-K/A': 'Annual report [Section 13 and 15(d), not S-K Item 405]',
    '10-Q': 'Quarterly report [Sections 13 or 15(d)]',
    '10-Q/A': 'Quarterly report [Sections 13 or 15(d)]',
    '20-F': 'Annual report of a foreign private issuer [Sections 13 or 15(d)]',
    '20-F/A': 'Annual report of a foreign private issuer [Sections 13 or 15(d)]',
    '40-F': 'Annual report, Canadian issuer [Sections 13 or 15(d)]',
    '6-K': 'Report of foreign issuer [Rules 13a-16 and 15d-16]',
    'S-1': 'Registration statement [Section 5(a), Securities Act of 1933]',
    'S-1/A': 'Registration statement [Section 5(a), Securities Act of 1933] (amended)',
    'S-3': 'Registration statement [Section 5(a), Securities Act of 1933]',
    'S-3/A': 'Registration statement [Section 5(a), Securities Act of 1933] (amended)',
    'S-4': 'Registration statement for securities issued in business combination transactions',
    'S-4/A': 'Registration statement for securities issued in business combination transactions (amended)',
    'S-8': 'Initial registration of securities to be offered to employees pursuant to employee benefit plans',
    'S-8 POS': 'Post-effective amendment to registration of securities offered to employees',
    'S-11': 'Registration statement, real estate companies [Section 5(a), Securities Act of 1933]',
    'S-11/A': 'Registration statement, real estate companies [Section 5(a), Securities Act of 1933] (amended)',
    'F-1': 'Registration statement, foreign private issuer [Section 5(a), Securities Act of 1933]',
    'F-1/A': 'Registration statement, foreign private issuer [Section 5(a), Securities Act of 1933] (amended)',
    'F-3': 'Registration statement, foreign private issuer [Section 5(a), Securities Act of 1933]',
    'F-3/A': 'Registration statement, foreign private issuer [Section 5(a), Securities Act of 1933] (amended)',
    'F-4': 'Registration statement for securities issued in business combination transactions, foreign private issuer',
    'F-4/A': 'Registration statement for securities issued in business combination transactions, foreign private issuer (amended)',
    'POS AM': 'Post-effective amendment to a registration statement',
    '424B1': 'Prospectus [Rule 424(b)(1)]',
    '424B2': 'Prospectus [Rule 424(b)(2)]',
    '424B3': 'Prospectus [Rule 424(b)(3)]',
    '424B4': 'Prospectus [Rule 424(b)(4)]',
    '424B5': 'Prospectus [Rule 424(b)(5)]',
    '3': 'Initial statement of beneficial ownership of securities',
    '3/A': 'Initial statement of beneficial ownership of securities (amended)',
    '4': 'Statement of changes in beneficial ownership of securities',
    '4/A': 'Statement of changes in beneficial ownership of securities (amended)',
    '5': 'Annual statement of beneficial ownership of securities',
    '5/A': 'Annual statement of beneficial ownership of securities (amended)',
    'SC 13D': 'Schedule 13D - beneficial ownership',
    'SC 13D/A': 'Schedule 13D - beneficial ownership (amended)',
    'SC 13G': 'Schedule 13G - beneficial ownership',
    'SC 13G/A': 'Schedule 13G - beneficial ownership (amended)',
    'DEF 14A': 'Definitive proxy statement',
    'PRE 14A': 'Preliminary proxy statement',
    'DEFA14A': 'Additional definitive proxy soliciting materials',
    'NT 10-K': 'Notification of inability to timely file form 10-K [Rule 12b-25]',
    'NT 10-Q': 'Notification of inability to timely file form 10-Q [Rule 12b-25]',
    'NT 20-F': 'Notification of inability to timely file form 20-F [Rule 12b-25]',
    'D': 'Notice of exempt offering of securities',
    'D/A': 'Notice of exempt offering of securities (amended)',
    '8-A12B': 'Registration of securities [Section 12(b)]',
    '8-A12G': 'Registration of securities [Section 12(g)]',
    '10-12B': 'General form for registration of securities [Section 12(b)]',
    '10-12G': 'General form for registration of securities [Section 12(g)]',
    '144': 'Report of proposed sale of securities',
    '25': 'Notification of removal from listing',
    '25-NSE': 'Notification of removal from listing',
    'EFFECT': 'Notice of effectiveness',              # unverified
    'RW': 'Withdrawal of offering statement',         # unverified -- guessed code
    'CERT': 'Certification by an exchange',           # unverified -- guessed code
}


def get_form_name(form_type):
    return FORM_NAME_DESCRIPTIONS.get(form_type, form_type)


# ---------------------------------------------------------------------------
# SEC data access
# ---------------------------------------------------------------------------

def get_filings_json(cik_number):
    cik_padded = cik_number.zfill(10)
    url = f"https://data.sec.gov/submissions/CIK{cik_padded}.json"
    headers = {"User-Agent": "Brent Heigold brent@heigoldinvestments.com"}
    response = requests.get(url, headers=headers, timeout=10)
    response.raise_for_status()
    return response.json()


def build_doc_url(cik_number, accession_number, primary_document):
    cik_no_zeros = str(int(cik_number))
    accession_no_dashes = accession_number.replace('-', '')
    return f"https://www.sec.gov/Archives/edgar/data/{cik_no_zeros}/{accession_no_dashes}/{primary_document}"


def find_cik_via_full_text_search(query):
    """
    Fallback when no CIK was resolved upstream. Used twice below -- once
    with the ticker, once with the company name -- since SEC's EDGAR
    Full Text Search API (efts.sec.gov) resolves both the same way: the
    entityName parameter matches against the filer/company name field
    (which includes the ticker in parentheses, e.g. "Apple Inc. (AAPL)
    (CIK 0000320193)"), not full filing text. Real structured JSON in,
    real JSON out -- this replaces what used to be two separate
    browse-edgar HTML scrapes (find_cik_by_ticker / find_cik_by_company_name).

    This is a fuzzy, multi-term match rather than an exact phrase match,
    so for an oddly-worded or very generic query it's possible (though
    uncommon) for a closely related entity -- a co-filer, an affiliated
    company -- to outrank the one you meant. Taking only the single
    top-ranked hit's primary CIK keeps this about as reliable as the old
    scrape's "single unambiguous match" behavior, just without the HTML
    scraping.

    Returns the CIK as a string, or None if nothing matched.
    """
    headers = {
        "User-Agent": "Brent Heigold brent@heigoldinvestments.com",
    }
    params = {
        "entityName": query,
    }

    try:
        response = requests.get("https://efts.sec.gov/LATEST/search-index", headers=headers, params=params, timeout=10)
        response.raise_for_status()
        data = response.json()
    except (requests.exceptions.RequestException, ValueError):
        return None

    hits = data.get("hits", {}).get("hits", [])
    if not hits:
        return None

    ciks = hits[0].get("_source", {}).get("ciks", [])
    if not ciks:
        return None

    return ciks[0]


def clean_filing(form, form_name, items, accepted, href, recent=False):
    # untouched copy of one filing for the Claude dump. acceptanceDateTime is UTC - converted to New York time here.
    item = {"form": form, "form_name": form_name, "items": items,
            "accepted_raw": accepted, "link": href,
            "date_et": "", "time_et": "", "epoch": None,
            "recent": recent}     # True = counts as news by the date rule in build_filings_table (for the screener homework)
    try:
        dt = to_ny(accepted)
        item["date_et"] = dt.strftime("%a, %d %b %Y")
        item["time_et"] = dt.strftime("%I:%M %p %Z").lstrip("0")
        item["epoch"]   = int(dt.timestamp())     # seconds since 1970, for headline-age math
    except Exception:
        pass
    return item


# ---------------------------------------------------------------------------
# Table building - this is your original parse_xml(), with the per-entry
# data now coming from the JSON 'recent' filings arrays instead of RSS/Atom
# entries. Every highlighting rule below (dates, filing_type, title,
# item_description regex substitutions) is UNCHANGED from your version --
# only how filing_type/title/item_description/datestamp/time/href get
# built is different.
# ---------------------------------------------------------------------------

def build_filings_table(data, yesterday_days, symbol, cik_number):

    yesterday_days = int(yesterday_days)  # hoisted above the loop so this still works even with 0 filings

    recent = data['filings']['recent']
    forms = recent.get('form', [])
    num_entries = len(forms)

    accession_numbers = recent.get('accessionNumber', [])
    primary_documents = recent.get('primaryDocument', [])
    acceptance_datetimes = recent.get('acceptanceDateTime', [])
    items_list = recent.get('items', [''] * num_entries)

    sec_table_rows = []
    clean_filings = []      # untouched filings for the Claude dump (before any highlighting rules)
    sec_table_row_count = 0
    recent_news = False
    insider_skipped = 0     # Form 3/4/5 filings skipped (not news)

    for i in range(0, num_entries):
        if sec_table_row_count >= 9:      # 9 real filings shown - Form 3/4/5 (skipped below) no longer use up the 9 slots
            break

        updated = acceptance_datetimes[i]
        filing_recent = False   # this filing's own recent-news answer (same rule as recent_news below)
        datestamp = get_date_from_utc(updated)

        filing_type = forms[i]
        title = get_form_name(filing_type)
        item_description = items_list[i] if i < len(items_list) else ''

        time = get_ampm_time_from_utc(updated)

        href = build_doc_url(cik_number, accession_numbers[i], primary_documents[i])

        for j in range(yesterday_days, 0, -1):
            trade_date = get_trade_date(j)
            datestamp = re.sub(f'({trade_date})', r'<span style="font-size: 16px; background-color:#0747a1; border: 1px solid red; color:white">\1</span>', datestamp)
            if re.search(f'({trade_date})', datestamp):
                if j == yesterday_days:
                    if not timestamp_is_safe(updated):
                        recent_news = filing_recent = True
                    time = re.sub('AM', '<span style="background-color: lightgreen">AM</span>', time)
                else:
                    recent_news = filing_recent = True
                    time = re.sub('AM', '<span style="background-color: red">AM</span>', time)
                time = re.sub('PM', '<table><tr><td><span style="background-color: red; font-size: 25px;">PM CHECK</span></td></tr></table>', time)

        if re.search(f'({get_today_trade_date()})', datestamp):
            recent_news = filing_recent = True

        if re.search('beneficial ownership', title, re.IGNORECASE):
            insider_skipped += 1
            continue

        # untouched copy for the Claude dump - saved BEFORE the highlight rules below
        clean_filings.append(clean_filing(filing_type, title, item_description, updated, href, filing_recent))

        datestamp = re.sub(f'({get_today_trade_date()})', r'<span style="font-size: 16px; background-color:black;  border: 1px solid red; color:white">\1</span>', datestamp)

        filing_type = re.sub(r'PRE.*14A', '<span style="font-size: 15px; background-color:red; color:black">PRE 14A</span> &nbsp;', filing_type, flags=re.IGNORECASE)
        filing_type = re.sub(r'DEF.*14A', '<span style="font-size: 15px; background-color:red; color:black">DEF 14A</span> &nbsp;', filing_type, flags=re.IGNORECASE)

        title = re.sub('registration statement', '<span style="font-size: 16px; background-color:red; color:black"><b>&nbsp;Registration statement - OFFERING COMING OUT, HOLD OFF</span></b>&nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'beneficial ownership', '<span style="font-size: 16px; background-color:#00ff00; color:black"><b>&nbsp;beneficial ownership</span></b>&nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'statement of changes in beneficial ownership of securities', '<span style="font-size: 16px; background-color:#00ff00; color:black"><b>&nbsp;Statement of changes in beneficial ownership of securities - 18% early</span></b>&nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'inability to timely file form', '<span style="font-size: 16px; background-color:red; color:black"><b>&nbsp;inability to timely file form</span></b>&nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'exempt offering of securities', '<span style="font-size: 16px; background-color:red; color:black"><b>&nbsp;Exempt Offering of Securities - ask Jay if its just a change of ownership</span></b>&nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'1\.01', '<span style="font-size: 16px; background-color:red; color:black"><b>&nbsp;1.01 - Entry into a Material Definitive Agreement - OFFERING COMING! BACK OFF!</span></b>&nbsp;', title)
        title = re.sub(r'Current report', '<span style="font-size: 45px; background-color:red; color:black"><b><br>&nbsp;Current report</span></b>&nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'Registration of securities', '<span style="font-size: 40px; background-color:red; color:black"><b><br>&nbsp;Registration of securities</span></b>&nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'7\.01', '<span style="font-size: 16px; background-color:lightblue; color:black"><b>&nbsp;Regulation FD Disclosure</span></b>&nbsp;<br>', title)
        title = re.sub(r'8\.01', '<span style="font-size: 16px; background-color:lightblue; color:black"><b>&nbsp;Other Events</span></b>&nbsp;<br>', title)
        title = re.sub(r'9\.01', '<span style="font-size: 16px; background-color:lightblue; color:black"><b>&nbsp;Financial Statemtnes and Exhibits</span></b>&nbsp;<br>', title)
        title = re.sub(r'general form for registration of securities', '<span style="font-size: 35px; background-color:red; color:black"><b>&nbsp;General form for registration of securities</span></b>&nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r' business combination', '<span style="font-size: 40px; background-color:red; color:black"><br><br><b>&nbsp; BUSINESS<br><br> COMBINATION<br><br> - STAY<br><br>AWAY<br><br> </b></span> &nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'annual report', '<span style="font-size: 25px; background-color:red; color:black"><b>&nbsp; ANNUAL REPORT - CHECK IF IT HAS EARNINGS, IF NOT THEN 40%</b></span> &nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'424', '<span style="font-size: 45px; background-color:red; color:black"><b>&nbsp; 424 - OFFERING</b></span> &nbsp;', title)
        title = re.sub(r'425', '<span style="font-size: 55px; background-color:red; color:black"><br><br><b>&nbsp; 425 - BUSINESS<br><br> COMBINATION<br><br> - STAY<br><br>AWAY<br><br> </b></span> &nbsp;', title)
        title = re.sub(r'notice of effectiveness', '<span style="font-size: 30px; background-color:red; color:black"><b>NOTICE OF EFFECTIVENESS</b></span> &nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'additional definitive proxy soliciting materials', '<span style="font-size: 20px; background-color:red; color:black"><b>ADDITIONAL DEFINITIVE PROXY SOLICITING MATERIALS - CHECK WITH JAY ON THE MEETING MINUTES</b></span> &nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'offered to employees', '<span style="font-size: 20px; background-color:red; color:black"><b>OFFERED TO EMPLOYEES</b></span> &nbsp;', title, flags=re.IGNORECASE)
        title = re.sub(r'\[Rules (13a-16|15d-16).*?\]', '<b><span style="font-size: 40px; background-color:red; color:black">CHECK FOR OFFERING</span><span style="font-size: 15px; background-color:red; color:black">&nbsp; \\g<0> - AS WELL AS BANKRUPTCY, INSOLVENCY, RAISING EXTRA CASH, ETC...</b></span>', title, flags=re.IGNORECASE)
        title = re.sub(r'1\.01', r'<span style="font-size: 40px; background-color: red; color:black">CHECK FOR OFFERING</span><span style="font-size: 15px; background-color:red; color:black"><b>&nbsp; 1.01 - CHECK FOR BANKRUPTCY, INSOLVENCY, OFFERING, RAISING EXTRA CASH, ETC...</b></span>', title)
        title = re.sub(r'withdrawal of offering statement', r'<span style="font-size: 25px; background-color:red; color:black"><b>WITHDRAWAL OF OFFERING STATEMENT - 35-40%</b></span>', title, flags=re.IGNORECASE)
        title = re.sub(r'certification by an exchange', r'<span style="font-size: 25px; background-color:red; color:black"><b>CERTIFICATION BY AN EXCHANGE - 40%</b></span>', title, flags=re.IGNORECASE)

        # 13D / 13D/A = active holder report. Usually just a stake update,
        # but Item 4/5 can hold a takeover offer, activist demand or big sale -> yellow, not green.
        title = re.sub(r'\b(SCHEDULE|SC)\s+13D(/A)?\b',
                       r'<span style="font-size: 15px; background-color:yellow; color:black"><b>\g<0> (holder report - check Item 4 &amp; 5 for sales/proposals)</b></span>',
                       title, flags=re.IGNORECASE)
        filing_type = re.sub(r'\b(SCHEDULE|SC)\s+13D(/A)?\b',
                             r'<span style="font-size: 15px; background-color:yellow; color:black">\g<0></span> &nbsp;',
                             filing_type, flags=re.IGNORECASE)
        
        title = re.sub(r'\b(SCHEDULE|SC)\s+13G(/A)?\b',
                       r'<span style="font-size: 15px; background-color:#00ff00; color:black"><b>\g<0> (holder report, not news)</b></span>',
                       title, flags=re.IGNORECASE)
        filing_type = re.sub(r'\b(SCHEDULE|SC)\s+13G(/A)?\b',
                             r'<span style="font-size: 15px; background-color:#00ff00; color:black">\g<0></span> &nbsp;',
                             filing_type, flags=re.IGNORECASE)
        if filing_type == '144':
            title = re.sub(r'proposed sale of securities', r'<span style="font-size: 14px; background-color:#00ff00; color:black"><b>PROPOSED SALE OF SECURITIES (filing 144 is not news)</b></span>', title, flags=re.IGNORECASE)
            filing_type = re.sub(r'144', '<span style="font-size: 15px; background-color:#00ff00; color:black">144</span> &nbsp;', filing_type, flags=re.IGNORECASE)
        else:
            title = re.sub(r'proposed sale of securities', r'<span style="font-size: 30px; background-color:red; color:black"><b>PROPOSED SALE OF SECURITIES</b></span>', title, flags=re.IGNORECASE)

        if filing_type == 'S-8':
            title = '<span style="font-size: 20px; background-color:red; color:black"><b>&nbsp;S-8 - EMPLOYEE COMPENSATION / STOCK PLAN - CHECK SHARE COUNT VS FLOAT</b></span>&nbsp;'

        item_description = re.sub(r'\b3\.01\b', r'<span style="font-size: 45px; background-color:red; color:black"><b> 3.01 - DELISTING </b></span>', item_description, flags=re.IGNORECASE)
        item_description = re.sub(r'\b5\.07\b', r'<span style="font-size: 45px; background-color:red; color:black"><b> 5.07<br><br> - CHECK FOR OFFERING </b></span><span style="font-size: 25px; background-color:red; color:black"<b> Things like *Warrant Exercise Proposal*</b></span>', item_description, flags=re.IGNORECASE)

        if re.search('registration', title, re.IGNORECASE) or re.search('offering', title, re.IGNORECASE):
            registration_offering = " - REGISTRATION"
        else:
            registration_offering = ""

        sec_table_rows.append(f"<tr style='border: 1px solid black !important; height: 20px;'><td style='border: 1px solid black !important'>{filing_type}</td><td style='border: 1px solid black !important'><a target='_blank' href='{href}'>{title}, {item_description}</a><button onclick='prepareChatGPTQuestion(\"{symbol}\",\"{href}\")' style='margin-left: 5px;'>ChatGPT</button><button onclick='prepareChatGPTEarn(\"{href}\")' style='margin-left: 5px;'>EARN</button><br><br></td><td style='border: 1px solid black !important'>{datestamp}</td><td style='border: 1px solid black !important; font-size: 18px;'>{time}</td></tr>")
        sec_table_row_count += 1

    return_sec_html = "<table style='border: 1px solid black !important; background-color: #B1D4E0'>"
    sec_message = f" rowcount is {sec_table_row_count} "
    if sec_table_row_count == 0:
        sec_message = f"<a target='_blank' href='https://seekingalpha.com/symbol/{symbol}/sec-filings?filter=all'><span style='font-size: 50px; background-color: red'> - SEC ROWCOUNT IS 0 - CHECK STREET INSIDER</span></a>"
        if insider_skipped > 0:     # nothing but insider paperwork on file - say so instead of just "0"
            sec_message = f"<a target='_blank' href='https://seekingalpha.com/symbol/{symbol}/sec-filings?filter=all'><span style='font-size: 30px; background-color: orange'> - ONLY INSIDER FORMS 3/4/5 ON FILE ({insider_skipped}) - NO COMPANY FILINGS - CHECK STREET INSIDER</span></a>"



    return_sec_html += f"<tr><td>Type</td><td>Title{sec_message}</td><td>Date</td><td>Time</td></tr>"
    return_sec_html += "".join(sec_table_rows)
    return_sec_html += "</table>"

    for days_back_count in range(14, 6, -1):
        date_string = days_back_date(days_back_count)
        return_sec_html = re.sub(r'(' + re.escape(date_string) + r')', r'<span style="font-size: 12px; background-color: yellow; color:black">\1</span>', return_sec_html)

    for days_back_count in range(6, yesterday_days, -1):
        date_string = days_back_date(days_back_count)
        return_sec_html = re.sub(r'(' + re.escape(date_string) + r')', r'<span style="font-size: 12px; background-color:yellow; color:black">\1</span>', return_sec_html)

    result = {
        'found': True,
        'message': return_sec_html,
        'clean': clean_filings
    }

    print(json.dumps(result))


# ---------------------------------------------------------------------------
# Entry point
# ---------------------------------------------------------------------------

def looks_like_etf(company_name, symbol):
    """
    Cheap pre-filter so leveraged/inverse ETFs and plain ETFs don't burn a
    round trip through the whole CIK-resolution chain just to hit a dead
    end -- they either have no CIK your pipeline can find, or file fund
    forms (N-CSR, N-PORT, 497, etc.) that none of your highlighting rules
    know what to do with anyway.

    Checks company_name and symbol for "ETF"/"ETN", a leverage multiple
    like "2X"/"3X"/"4X"/"1.5X" (any digit(s), not just 2 and 3), or one of
    a handful of ETF-issuer brand names distinctive enough to be
    essentially zero-risk (iShares, ProShares, Direxion, SPDR,
    WisdomTree, VanEck).

    Deliberately NOT included: "Trust", "Fund", "Shares", "Bull", "Bear",
    "Daily" -- all common in ETF names, but also real words that show up
    in real small-cap operating companies (there's an actual OTC mining
    stock called Bear Creek Mining, for instance). Better to let a couple
    of ETFs slip through than silently skip a real name.
    """
    text = f"{company_name or ''} {symbol or ''}"

    if re.search(r'\bETFs?\b', text, re.IGNORECASE):
        return True
    if re.search(r'\bETNs?\b', text, re.IGNORECASE):
        return True
    if re.search(r'\b\d+(?:\.\d+)?X\b', text, re.IGNORECASE):
        return True
    if re.search(r'\b(iShares|ProShares|Direxion|SPDR|WisdomTree|VanEck)\b', text, re.IGNORECASE):
        return True

    return False


def get_sec_filings(symbol, original_symbol, yesterday_days, cik_number, company_name):

    if looks_like_etf(company_name, symbol):
        result = {
            'found': False,
            'message': '<div style="background-color: orange"><span style="font-size: 30px"><b>&nbsp;LOOKS LIKE AN ETF - DON\'T BOTHER</b></span></div>'
        }
        print(json.dumps(result))
        return

    if not cik_number or cik_number == "NOT_FOUND":
        resolved_cik = find_cik_via_full_text_search(symbol) if symbol else None
        if not resolved_cik and company_name:
            resolved_cik = find_cik_via_full_text_search(company_name)
        if not resolved_cik:
            result = {
                'found': False,
                'message': f'<a target="_blank" href="http://seekingalpha.com/symbol/{original_symbol}/sec-filings?filter=all"><div style="background-color: red"><span style="font-size: 45px">NO CIK ON FILE - CHECK SEEKING ALPHA</span></div></a>'
            }
            print(json.dumps(result))
            return
        cik_number = resolved_cik

    try:
        data = get_filings_json(cik_number)
        build_filings_table(data, yesterday_days, symbol, cik_number)
    except Exception:
        result = {
            'found': False,
            'message': f'<a target="_blank" href="http://seekingalpha.com/symbol/{original_symbol}/sec-filings?filter=all"><div style="background-color: red"><span style="font-size: 45px">SEC WEBSITE IS DOWN - CHECK SEEKING ALPHA</span></div></a>'
        }
        print(json.dumps(result))


def main():
    # Guaranteed to print SOMETHING no matter what goes wrong -- a missing
    # argv entry (e.g. company_name not passed through when it's unknown),
    # a surprise exception inside get_sec_filings, anything. Before this,
    # an uncaught crash here went to stderr, shell_exec() got back an empty
    # string, and the page silently showed nothing at all.
    try:
        symbol = sys.argv[1] if len(sys.argv) > 1 else ''
        original_symbol = sys.argv[2] if len(sys.argv) > 2 else symbol
        yesterday_days = sys.argv[3] if len(sys.argv) > 3 else '0'
        cik_number = sys.argv[4] if len(sys.argv) > 4 else ''
        company_name = sys.argv[5] if len(sys.argv) > 5 else ''

        get_sec_filings(symbol, original_symbol, yesterday_days, cik_number, company_name)
    except Exception:
        result = {
            'found': False,
            'message': '<div style="background-color: red"><span style="font-size: 45px">SEC LOOKUP FAILED - CHECK SEEKING ALPHA</span></div>'
        }
        print(json.dumps(result))


main()