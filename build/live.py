#!/usr/bin/env python3
"""python3 build/live.py <out.zip> <film.mp4> : what goes on Auxora's server, never storage/. Landing page in public/site, browser demo in public/demo."""
import re, subprocess, sys, tempfile, zipfile
from pathlib import Path
root = Path(__file__).resolve().parent.parent
out, film = Path(sys.argv[1]), Path(sys.argv[2]).resolve()
files = {}
for d in ('app', 'bin', 'lang', 'public'):
    for f in (root / d).rglob('*'):
        n = f.relative_to(root).as_posix()
        if f.is_file() and n != 'bin/demo.php' and not n.startswith(('public/site/', 'public/demo/')): files[n] = f.read_bytes()
files['cron.php'] = (root / 'cron.php').read_bytes()
t = tempfile.mkdtemp()
subprocess.run(['sh', str(root / 'demo/build.sh'), t + '/demo'], check=True, stdout=subprocess.DEVNULL)
subprocess.run(['sh', str(root / 'landing/build.sh'), t + '/site', '/demo/', str(film)], check=True, stdout=subprocess.DEVNULL)
for f in Path(t).rglob('*'):
    if f.is_file(): files['public/' + f.relative_to(t).as_posix()] = f.read_bytes()
h = files['public/site/index.html'].decode()
h = re.sub(r'(src|href|poster)="(?=(?:screens/|photos/|fonts\.css|film\.mp4|trades\.js))', r'\1="/site/', h)
h = h.replace('<head>', '<head>\n<link rel="icon" href="/assets/icon.svg" type="image/svg+xml">\n<link rel="canonical" href="https://crm.auxorasystems.com/">', 1)
files['public/site/index.html'] = h.encode()
files['public/site/trades.js'] += b';window.LIVE=1;window.AT="/site/"'
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for n in sorted(files): z.writestr(n, files[n])
print(out, len(files), 'files', out.stat().st_size // 1024, 'KB')
