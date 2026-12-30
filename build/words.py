#!/usr/bin/env python3
"""python3 build/words.py <list file>... <codes, e.g. hi,mr>
Turns lists of translations into lang/<code>.json. A list holds one line for each phrase of lang/en.json, in the same
order, with the languages divided by | . A line "@phrase" says which phrase comes next, so a slip is found at once."""
import json, os, sys
os.chdir(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
*files, codes = sys.argv[1:]; codes = codes.split(',')
keys = list(json.load(open('lang/en.json', encoding='utf-8'))); i = 0; ok = True
out = {c: {} for c in codes}
for l in (l.rstrip('\n') for f in files for l in open(f, encoding='utf-8')):
    if l.startswith('@'):
        want = keys.index(l[1:])
        if i != want: ok = False; print(f'before "{l[1:]}": {i - want:+d} lines')
        i = want; continue
    v = l.split('|')
    if len(v) != len(codes): sys.exit(f'line for "{keys[i]}" has {len(v)} parts: {l}')
    for c, x in zip(codes, v): out[c][keys[i]] = x
    i += 1
if i != len(keys): ok = False; print(f'end: {i} of {len(keys)}')
if not ok: sys.exit('Nothing was written.')
for c in codes: json.dump(out[c], open(f'lang/{c}.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=0)
print('written:', *codes)
