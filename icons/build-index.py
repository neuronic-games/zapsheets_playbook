# build-index.py — make icons/index.json from the folders here (one per license holder) and license.txt.
# Run after adding icons: python3 icons/build-index.py
import os, re, json
root = os.path.dirname(os.path.abspath(__file__))
lic = open(os.path.join(root, 'license.txt'), encoding='utf-8').read()
names = {}
for line in lic.splitlines():
    m = re.match(r'^- ([^,]+?)(?:,\s*(\S+))?(?:\s*-\s*(CC0))?\s*$', line.strip())
    if not m: continue
    nm = m.group(1).strip(); url = (m.group(2) or '').strip(' -'); cc0 = bool(m.group(3)) or line.strip().endswith('CC0')
    names[re.sub(r'[^a-z0-9]', '', nm.lower())] = {'name': nm, 'url': url, 'cc0': cc0}
libs = []
for d in sorted(os.listdir(root)):
    p = os.path.join(root, d)
    if not os.path.isdir(p): continue
    icons = sorted(f[:-4] for f in os.listdir(p) if f.endswith('.svg'))
    key = re.sub(r'[^a-z0-9]', '', d.lower())
    info = names.get(key) or next((v for k, v in names.items() if key.startswith(k) or k.startswith(key)), None)
    libs.append({'id': d, 'name': info['name'] if info else ' '.join(w.capitalize() for w in d.split('-')),
                 'url': (info or {}).get('url', ''), 'license': 'CC0' if info and info['cc0'] else 'CC BY 3.0', 'icons': icons})
json.dump({'source': 'https://game-icons.net', 'libs': libs}, open(os.path.join(root, 'index.json'), 'w'), separators=(',', ':'))
print(len(libs), 'libraries,', sum(len(l['icons']) for l in libs), 'icons')
