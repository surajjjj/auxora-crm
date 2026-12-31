#!/usr/bin/env python3
"""python3 build/build.py [--release]
Bundles the screens, collects every phrase into lang/en.json and checks the other languages.
--release stops when one of the 20 languages is missing or not complete."""
import json, os, re, shutil, subprocess, sys
R = os.path.dirname(os.path.dirname(os.path.abspath(__file__))); os.chdir(R)
LANGS = 'en hi mr gu pa bn ta te kn ml ar es fr de pt ru id tr zh ja'.split()
S = r"""(?:'((?:[^'\\\n]|\\.)*)'|"((?:[^"\\\n]|\\.)*)")"""
found = {}
for d in ('app', 'ui', 'public'):
    for root, _, fs in os.walk(d):
        if 'assets' in root: continue
        for f in fs:
            if not f.endswith(('.php', '.jsx')): continue
            s = open(os.path.join(root, f), encoding='utf-8').read()
            for m in re.finditer(r'(?<![\w$])(?:t|L)\(\s*' + S, s):
                found[(m[1] if m[1] is not None else m[2]).replace("\\'", "'").replace('\\"', '"')] = 1
            for m in re.finditer(r'(?<![\w$])t\(', s):  # t(a ? 'x' : b || 'y'): the first argument up to its comma
                deep, quote, j = 1, '', m.end()
                while deep and j < len(s):
                    c = s[j]
                    if quote:
                        if c == '\\': j += 1
                        elif c == quote: quote = ''
                    elif c in '\'"`': quote = c
                    elif c in '([{': deep += 1
                    elif c in ')]}': deep -= 1
                    elif c == ',' and deep == 1: break
                    j += 1
                for x in re.finditer(r"(?:[?:]|\|\|)\s*" + S, s[m.end():j]): found[(x[1] if x[1] is not None else x[2]).replace("\\'", "'")] = 1
found.update({m[1]: 1 for m in re.finditer(r"(?<![\w$])t\('((?:[^'\\\n]|\\.)*)'", open('cron.php', encoding='utf-8').read())})
found = {k: k for k in sorted(found) if k.strip() and re.search('[A-Za-z]', k)}
json.dump(found, open('lang/en.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=0)
bad = 0
for l in LANGS[1:]:
    p = f'lang/{l}.json'
    if not os.path.exists(p): print(f'{l}: not there yet'); bad += 1; continue
    w = json.load(open(p, encoding='utf-8')); miss = [k for k in found if not w.get(k)]
    hole = [k for k in found if w.get(k) and sorted(re.findall(r'\{\w+\}', k)) != sorted(re.findall(r'\{\w+\}', w[k]))]
    if miss or hole: bad += 1; print(f'{l}: {len(miss)} missing, {len(hole)} with wrong {{marks}}', (miss + hole)[:5])
print(f'{len(found)} phrases, {20 - bad} of 20 languages complete')
if bad and '--release' in sys.argv: sys.exit('Release stopped: languages are not complete.')
# fonts: one family, each script loads only when its letters are on the page
N = 'build/node_modules/@fontsource-variable'; css = ''
os.makedirs('public/assets/fonts', exist_ok=True)
for pack in ('latin', 'devanagari', 'gujarati', 'gurmukhi', 'bangla', 'tamil', 'telugu', 'kannada', 'malayalam'):
    src = open(f'{N}/anek-{pack}/index.css').read()
    for face in re.findall(r'@font-face \{.*?\}', src, re.S):
        f = re.search(r'files/([\w-]+\.woff2)', face)[1]; sub = f.replace(f'anek-{pack}-', '').replace('-wght-normal.woff2', '')
        if sub in ('extra', 'vietnamese') or (pack != 'latin' and sub.startswith('latin')): continue
        shutil.copy(f'{N}/anek-{pack}/files/{f}', 'public/assets/fonts/'); css += re.sub(r"'Anek [\w ]+'", "'Anek'", face).replace('./files/', 'fonts/') + '\n'
open('public/assets/fonts.css', 'w').write(css)
subprocess.run(['build/node_modules/.bin/esbuild', 'ui/main.jsx', '--bundle', '--minify', '--legal-comments=linked', '--jsx=automatic', '--define:process.env.NODE_ENV="production"', '--outfile=public/assets/app.js', '--log-level=warning'], check=True, env={**os.environ, 'NODE_PATH': 'build/node_modules'})
subprocess.run(['build/node_modules/.bin/esbuild', 'ui/app.css', '--minify', '--outfile=public/assets/app.css', '--log-level=warning'], check=True)
print('app.js', os.path.getsize('public/assets/app.js') // 1024, 'KB')
