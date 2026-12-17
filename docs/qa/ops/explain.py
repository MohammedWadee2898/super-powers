#!/usr/bin/env python3
"""EXPLAIN the distinct slow statements captured by QaProfiler against a company database (sandbox)."""
import json, os, subprocess, sys, hashlib

db, prof = sys.argv[1], sys.argv[2]
seen = {}
for l in open(prof):
    d = json.loads(l)
    for s in d['slow']:
        k = hashlib.md5(s['sql'].encode()).hexdigest()
        if k not in seen or seen[k][0] < s['ms']:
            seen[k] = (s['ms'], d['uri'], s)

def fill(sql, b):
    out, i = [], 0
    for ch in sql:
        if ch == '?' and i < len(b):
            v = b[i]; i += 1
            out.append('NULL' if v is None else str(int(v)) if isinstance(v, bool) else str(v) if isinstance(v, (int, float)) else "'" + str(v).replace("'", "''") + "'")
        else:
            out.append(ch)
    return ''.join(out)

rows = []
for ms, uri, s in sorted(seen.values(), key=lambda x: -x[0])[:int(sys.argv[3]) if len(sys.argv) > 3 else 12]:
    sql = fill(s['sql'], s['bindings'])
    r = subprocess.run(['mysql', '-u'+os.environ.get('QA_DB_USER','root'), '-p'+os.environ.get('QA_DB_PASSWORD',''), db, '-e', 'EXPLAIN ' + sql], capture_output=True, text=True)
    rows.append({'ms': ms, 'uri': uri, 'sql': sql[:700], 'explain': r.stdout.strip() or r.stderr.strip()[:300]})
json.dump(rows, open(sys.argv[4] if len(sys.argv) > 4 else '/dev/stdout', 'w'), ensure_ascii=False, indent=1)
for r in rows:
    print(f"--- {r['ms']}ms {r['uri']}\n{r['sql'][:260]}\n{r['explain']}\n")
