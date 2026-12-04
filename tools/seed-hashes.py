#!/usr/bin/env python3
"""Regenerate lib/seed/old-versions.json: for every seed script, the hashes of every older version in git history,
normalized (Windows line endings, trailing spaces and blank lines ignored). The site uses it to tell "Duck hasn't
touched this since Claude's last version" from "Duck edited it", so unedited copies update on Pull latest by
themselves. Run after every seed edit: python3 -I tools/seed-hashes.py (from the repo root)."""
import subprocess, hashlib, json, os

def norm(t):
    t = t.replace('\r\n', '\n').replace('\r', '\n')
    return '\n'.join(l.rstrip() for l in t.split('\n') if l.strip() != '')

SKIP = {'episode-00', 'episode-02', 'episode-03'}  # recorded and published; never auto-update these
out = {}
for f in sorted(os.listdir('lib/seed')):
    if not f.endswith('.txt') or f[:-4] in SKIP:
        continue
    cur = norm(open('lib/seed/' + f, encoding='utf-8').read())
    revs = subprocess.run(['git', 'log', '--format=%H', '--', 'lib/seed/' + f], capture_output=True, text=True).stdout.split()
    hs = []
    for r in revs:
        p = subprocess.run(['git', 'show', f'{r}:lib/seed/{f}'], capture_output=True, text=True)
        if p.returncode != 0:
            continue
        n = norm(p.stdout)
        h = hashlib.sha1(n.encode()).hexdigest()
        if n != cur and h not in hs:
            hs.append(h)
    if hs:
        out[f[:-4]] = hs
json.dump(out, open('lib/seed/old-versions.json', 'w'), indent=0)
print(f'{len(out)} scripts, {sum(len(v) for v in out.values())} old versions')
