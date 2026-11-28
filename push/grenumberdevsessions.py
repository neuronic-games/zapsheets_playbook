# grenumberdevsessions.py — change the session numbers of some sessions in a [Game] dev tab.
#
# Arg:  {sheet_id}|{base64_json}
# JSON: { "tab": "[Club K9] dev", "changes": [ {"date": "2026-11-27", "event": "Playtest", "old": "4", "new": "5"}, … ] }
# A session's header row is the one with that Date, Event and People (the session number); its People cell is set to "new".
# Returns {"ok": true, "updated": N} or {"error": "..."}

import gspread
import gretry  # retry temporary Google API errors (see gretry.py)
import sys, os, json, base64, socket

socket.setdefaulttimeout(30)
credFileName = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'credentials.json')

def out(d): print(json.dumps(d)); sys.exit(0)
def clean(v): return str(v if v is not None else '').strip().lstrip("'").strip()

try:
    sheet_id, enc = sys.argv[1].split('|', 1)
    data = json.loads(base64.b64decode(enc).decode('utf-8'))
except Exception as e:
    out({'error': f'Bad argument: {e}'})
tab, changes = str(data.get('tab') or ''), data.get('changes') or []
if not tab or not changes: out({'ok': True, 'updated': 0})
try:
    wb = gspread.service_account(filename=credFileName).open_by_key(sheet_id)
    ws = next((w for w in wb.worksheets() if w.title == tab), None)
    if ws is None: out({'error': f"Tab '{tab}' not found"})
    vals = ws.get_all_values()
except Exception as e:
    out({'error': f'Could not read the sheet: {e}'})
if not vals: out({'ok': True, 'updated': 0})
hdr = [clean(h).lower() for h in vals[0]]
def col(*names):
    for n in names:
        if n in hdr: return hdr.index(n)
    return -1
cD, cE, cP = col('date'), col('event'), col('people')
if min(cD, cE, cP) < 0: out({'error': 'The dev tab has no Date / Event / People columns'})
writes, used = [], set()
for ch in changes:
    d, e, o, n = clean(ch.get('date')), clean(ch.get('event')), clean(ch.get('old')), clean(ch.get('new'))
    if not n: continue
    for i, r in enumerate(vals[1:], start=2):
        if i in used: continue
        g = lambda c: clean(r[c]) if c < len(r) else ''
        if g(cD) == d and g(cE) == e and g(cP) == o:
            used.add(i)
            writes.append({'range': gspread.utils.rowcol_to_a1(i, cP + 1), 'values': [["'" + n]]})
            break
if writes:
    try: ws.batch_update(writes, value_input_option='USER_ENTERED')
    except Exception as e: out({'error': f'Could not write: {e}'})
out({'ok': True, 'updated': len(writes)})
