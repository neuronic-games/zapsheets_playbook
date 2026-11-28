# gupdatedevsession.py — replace all rows of a session in a [GameName] dev tab.
#
# Finds the session header row by matching orig_date + orig_event, deletes all
# rows of that session, then inserts the replacement rows at the same position.
#
# Arg: {sheet_id}|{tab_name}|{base64_json}
# JSON: {
#   "orig_date":  "2026-08-31",   ← used to locate the existing session
#   "orig_event": "Playtest 6",
#   "rows": [                     ← replacement rows (header + testers + obs)
#     ["2026-08-31", "Playtest 6", "Local", ""],
#     ["", "", "Alice",  "alice@example.com"],
#     ["", "", "Cool",   "Yes"]
#   ]
# }

import gspread
import gretry  # retry temporary Google API errors (see gretry.py)
import sys, os, json, base64, socket

socket.setdefaulttimeout(30)

credFileName = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'credentials.json')

def safe_str(v):
    """Prefix non-empty strings with ' to prevent Google Sheets formula interpretation.
    Exception: =IMAGE() formulas are passed through so they render as images in the sheet."""
    s = (str(v) if v is not None else '').strip()
    if not s:
        return ''
    if s.upper().startswith('=IMAGE('):
        return s
    return "'" + s

def clean(v):
    """Strip the safe_str apostrophe prefix if present (returned by get_all_values)."""
    if v is None or v == '' or v == 0:
        return ''
    return str(v).strip().lstrip("'").strip()

def norm_date(v):
    """A Date cell as YYYY-MM-DD. Read with FORMULA rendering, a real date comes back as a serial number (46266);
    typed text may be 9/1/2026 or 2026-09-01."""
    import datetime, re as _re
    t = clean(v)
    if _re.fullmatch(r'\d{4,6}(\.\d+)?', t):
        n = float(t)
        if 20000 < n < 80000: return (datetime.date(1899, 12, 30) + datetime.timedelta(days=int(n))).isoformat()
    m = _re.fullmatch(r'(\d{1,2})/(\d{1,2})/(\d{4})', t)
    if m: return '%s-%02d-%02d' % (m.group(3), int(m.group(1)), int(m.group(2)))
    m = _re.fullmatch(r'(\d{4})-(\d{1,2})-(\d{1,2})', t)
    if m: return '%s-%02d-%02d' % (m.group(1), int(m.group(2)), int(m.group(3)))
    return t

if not os.path.exists(credFileName):
    print(json.dumps({"error": "credentials.json not found"}))
    sys.exit(1)

try:
    sa = gspread.service_account(filename=credFileName)
except Exception as e:
    print(json.dumps({"error": f"Could not authenticate: {str(e)}"}))
    sys.exit(1)

raw = sys.argv[1] if len(sys.argv) > 1 else ''
parts = raw.split('|', 2)
if len(parts) < 3:
    print(json.dumps({"error": "Expected argument: sheet_id|tab_name|base64_json"}))
    sys.exit(1)

sheet_id = parts[0].strip()
tab_name = parts[1].strip()
try:
    data = json.loads(base64.b64decode(parts[2]).decode('utf-8'))
except Exception as e:
    print(json.dumps({"error": f"Could not decode payload: {str(e)}"}))
    sys.exit(1)

orig_date        = norm_date(data.get('orig_date', ''))   # the same form as the sheet's dates are read in
orig_event       = data.get('orig_event',       '').strip()
orig_session_num = data.get('orig_session_num', '').strip()
new_rows         = data.get('rows', [])   # list of [date, event, people, observation, solution]
note_rows        = data.get('note_rows', [])  # [[index into rows, "TODO" | "DONE"], ...] → note on the Solution cell

try:
    wb = sa.open_by_key(sheet_id)
except Exception as e:
    print(json.dumps({"error": f"Could not open spreadsheet: {str(e)}"}))
    sys.exit(1)

existing_tabs = {w.title: w for w in wb.worksheets()}
if tab_name not in existing_tabs:
    print(json.dumps({"error": f"Tab '{tab_name}' not found"}))
    sys.exit(1)

ws = existing_tabs[tab_name]

try:
    try:
        all_values = ws.get_all_values(value_render_option='FORMULA')
    except TypeError:
        all_values = ws.get_all_values()
except Exception as e:
    print(json.dumps({"error": f"Could not read sheet: {str(e)}"}))
    sys.exit(1)

if len(all_values) < 2:
    print(json.dumps({"error": "Sheet has no data rows"}))
    sys.exit(1)

def find_header(all_values, loose=False):   # loose: also a lone session on that date (last resort)
    # Find the session header row.
    # all_values[0] = sheet row 1 (header). Data rows start at all_values[1] = sheet row 2.
    # enumerate(..., start=2) maps list index i → sheet row i (1-indexed).
    header_sheet_row = None
    for i, row in enumerate(all_values[1:], start=2):
        row_date       = norm_date(row[0] if len(row) > 0 else '')
        row_event      = clean(row[1] if len(row) > 1 else '')
        row_people     = clean(row[2] if len(row) > 2 else '')
        if row_date == orig_date:
            # New schema: Event = type, People = number
            if row_event == orig_event:
                if not orig_session_num or row_people == orig_session_num:
                    header_sheet_row = i
                    break
            # Legacy schema: Event = "Playtest 2", People = blank
            elif orig_session_num and row_event == (orig_event + ' ' + orig_session_num):
                header_sheet_row = i
                break

    if header_sheet_row is None and loose:
        # Last-resort: match on date alone when there is exactly one session on that date.
        # This handles cases where the Event or People column was stored in a different
        # format than the lookup keys (e.g. old schema, manual edits, date-format drift).
        date_matches = []
        for i, row in enumerate(all_values[1:], start=2):
            rd = norm_date(row[0] if len(row) > 0 else '')
            re = clean(row[1] if len(row) > 1 else '')
            if rd == orig_date and (rd or re):
                date_matches.append(i)
        if len(date_matches) == 1:
            header_sheet_row = date_matches[0]


    return header_sheet_row

header_sheet_row = find_header(all_values)
# A session added a moment ago is written to the sheet in the background (addDevRows): if it isn't there yet,
# wait for it — read again every few seconds for up to half a minute
import time
for _try in range(10):
    if header_sheet_row is not None: break
    time.sleep(3)
    try:
        try: all_values = ws.get_all_values(value_render_option='FORMULA')
        except TypeError: all_values = ws.get_all_values()
    except Exception:
        continue
    header_sheet_row = find_header(all_values)
if header_sheet_row is None:
    header_sheet_row = find_header(all_values, True)   # still not there: the old last resort

if header_sheet_row is None:
    # Still not found — collect all header rows to show in the error message
    candidates = []
    for row in all_values[1:]:
        rd = norm_date(row[0] if len(row) > 0 else '')
        if rd:
            candidates.append(f"{rd}|{clean(row[1] if len(row) > 1 else '')}|{clean(row[2] if len(row) > 2 else '')}")
    hint = ('; sheet has: ' + ', '.join(candidates[:10])) if candidates else ' (no header rows found)'
    print(json.dumps({"error": f"Session not found: date={orig_date!r} event={orig_event!r} session_num={orig_session_num!r}{hint}"}))
    sys.exit(1)

# Find the end of the session: first subsequent row with non-empty date or event.
# all_values[header_sheet_row] = sheet row (header_sheet_row + 1), i.e. the first row after.
end_sheet_row = len(all_values) + 1   # exclusive; default = one past last row
for i, row in enumerate(all_values[header_sheet_row:], start=header_sheet_row + 1):
    row_date  = clean(row[0] if len(row) > 0 else '')
    row_event = clean(row[1] if len(row) > 1 else '')
    if row_date or row_event:
        end_sheet_row = i
        break

session_row_count = end_sheet_row - header_sheet_row

# Delete old session rows (gspread delete_rows: 1-indexed, inclusive on both ends).
try:
    ws.delete_rows(header_sheet_row, end_sheet_row - 1)
except Exception as e:
    print(json.dumps({"error": f"Could not delete rows: {str(e)}"}))
    sys.exit(1)

# Insert replacement rows at the original header position.
if new_rows:
    values_to_insert = [[safe_str(cell) for cell in row] for row in new_rows]
    try:
        ws.insert_rows(
            values_to_insert,
            row=header_sheet_row,
            value_input_option='USER_ENTERED'
        )
    except Exception as e:
        print(json.dumps({"error": f"Could not insert rows: {str(e)}"}))
        sys.exit(1)

    # Reset background and row heights for all inserted rows, then bump image rows.
    # (insert_rows inherits the height of the row above, so we must reset explicitly.)
    format_reqs = [
        # Clear direct background colour
        {
            'repeatCell': {
                'range': {
                    'sheetId': ws.id,
                    'startRowIndex': header_sheet_row - 1,
                    'endRowIndex':   header_sheet_row - 1 + len(new_rows),
                    'startColumnIndex': 0,
                    'endColumnIndex':   5,
                },
                'cell': {
                    'userEnteredFormat': {
                        'backgroundColor': {'red': 1, 'green': 1, 'blue': 1}
                    }
                },
                'fields': 'userEnteredFormat.backgroundColor',
            }
        },
        # Reset ALL inserted rows to default height (21px)
        {
            'updateDimensionProperties': {
                'range': {
                    'sheetId':    ws.id,
                    'dimension':  'ROWS',
                    'startIndex': header_sheet_row - 1,
                    'endIndex':   header_sheet_row - 1 + len(new_rows),
                },
                'properties': {'pixelSize': 21},
                'fields': 'pixelSize',
            }
        },
    ]
    # "TODO" / "DONE" notes on the Solution cell (column E) of flagged rows
    for i, note in note_rows:
        if isinstance(i, int) and 0 <= i < len(new_rows):
            format_reqs.append({
                'updateCells': {
                    'range': {
                        'sheetId': ws.id,
                        'startRowIndex': header_sheet_row - 1 + i, 'endRowIndex': header_sheet_row + i,
                        'startColumnIndex': 4, 'endColumnIndex': 5,
                    },
                    'rows': [{'values': [{'note': str(note)}]}],
                    'fields': 'note',
                }
            })
    # Bump image rows to 150px so the image is visible
    for i, row in enumerate(new_rows):
        for cell in row:
            if isinstance(cell, str) and cell.strip().upper().startswith('=IMAGE('):
                format_reqs.append({
                    'updateDimensionProperties': {
                        'range': {
                            'sheetId':    ws.id,
                            'dimension':  'ROWS',
                            'startIndex': header_sheet_row - 1 + i,
                            'endIndex':   header_sheet_row     + i,
                        },
                        'properties': {'pixelSize': 150},
                        'fields': 'pixelSize',
                    }
                })
                break
    try:
        wb.batch_update({'requests': format_reqs})
    except Exception:
        pass  # Non-fatal — values are correct even if formatting fails

print(json.dumps({
    "ok": True,
    "header_row":     header_sheet_row,
    "deleted":        session_row_count,
    "rows_written":   len(new_rows),
}))
