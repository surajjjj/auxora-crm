#!/usr/bin/env python3
"""python3 build/live.py <out.zip> <film.mp4> [folder with the apk] : what goes on Auxora's server, never storage/. Landing page in public/site, browser demo in public/demo."""
import hashlib, json, re, subprocess, sys, tempfile, zipfile
from pathlib import Path
root = Path(__file__).resolve().parent.parent
out, film = Path(sys.argv[1]), Path(sys.argv[2]).resolve()
files = {}
for d in ('app', 'bin', 'lang', 'public'):
    for f in (root / d).rglob('*'):
        n = f.relative_to(root).as_posix()
        if f.is_file() and not n.startswith(('public/site/', 'public/demo/', 'public/download/')): files[n] = f.read_bytes()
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
if len(sys.argv) > 3:
    apk = max(Path(sys.argv[3]).glob('*.apk'), key=lambda f: f.stat().st_mtime)
    b = apk.read_bytes(); v = re.search(r'\d+\.\d+\.\d+', apk.name)
    files['public/download/auxora-crm.apk'] = b
    files['public/download/app.json'] = json.dumps({'version': v[0] if v else '', 'size': len(b), 'sha256': hashlib.sha256(b).hexdigest()}).encode()
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for n in sorted(files):
        i = zipfile.ZipInfo(n, (2026, 1, 1, 0, 0, 0)); i.external_attr = 0o100644 << 16; i.compress_type = zipfile.ZIP_DEFLATED  # the web server must be able to read them
        z.writestr(i, files[n])
print(out, len(files), 'files', out.stat().st_size // 1024, 'KB')
