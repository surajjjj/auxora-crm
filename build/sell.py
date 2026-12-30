#!/usr/bin/env python3
"""python3 build/sell.py <product.zip> : the source code a buyer gets. No rent, no Control, no landing page, no data. app/licence.php keeps its marks: Auxora Market fills them."""
import re, sys, zipfile
from pathlib import Path
R = Path(__file__).resolve().parent.parent
OUT = {'app/rent.php', 'app/control.php', 'app/auxora-connect.php', 'public/auxora-connect.php', 'bin/demo.php', 'bin/kind.php', 'build/live.py', 'build/sell.py', 'build/market.py'}
files = {}
for d in ('app', 'bin', 'lang', 'public', 'ui', 'build'):
    for f in (R / d).rglob('*'):
        n = f.relative_to(R).as_posix()
        if f.is_file() and n not in OUT and not n.startswith(('public/site/', 'public/demo/', 'public/download/', 'build/node_modules/')) and '__pycache__' not in n: files[n] = f.read_bytes()
for n in ('licence.php', 'own.php'): files['app/' + n] = (R / 'sell' / n).read_bytes()
for n in ('index.html',): files['documentation/' + n] = (R / 'sell' / n).read_bytes()
for n in ('README.md', 'LICENSE.txt'): files[n] = (R / 'sell' / n).read_bytes()
files['documentation/API.md'] = re.sub(r'## Public demo server.*?(?=\n## )', '', (R / 'docs/API.md').read_text(), flags=re.S).encode()
c = (R / 'cron.php').read_text(); i = c.index("\n// Auxora's own address"); files['cron.php'] = c[:i].encode()
files['storage/config.sample.php'] = (R / 'sell/config.sample.php').read_bytes()
files['storage/.htaccess'] = files['app/.htaccess'] = b'Require all denied\n'
with zipfile.ZipFile(sys.argv[1], 'w', zipfile.ZIP_DEFLATED) as z:
    for n in sorted(files):
        i = zipfile.ZipInfo('auxora-crm/' + n, (2026, 12, 30, 0, 0, 0)); i.external_attr = 0o100644 << 16; i.compress_type = zipfile.ZIP_DEFLATED; z.writestr(i, files[n])
print(sys.argv[1], len(files), 'files', Path(sys.argv[1]).stat().st_size // 1024, 'KB')
