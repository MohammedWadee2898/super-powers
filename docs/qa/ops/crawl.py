#!/usr/bin/env python3
"""Sandbox page timing: logs in to a company on the local server, then GETs each URL (1 warm-up + 3 timed)
and joins each request with the line QaProfiler wrote (query count, DB ms, peak MB, slow statements)."""
import json, os, subprocess, sys, statistics, urllib.parse

HOST, PROF, JAR = sys.argv[1], sys.argv[2], '/tmp/qa-jar'
URLS = [l.strip() for l in open(sys.argv[3]) if l.strip() and not l.startswith('#')]

def curl(path, extra=()):
    out = subprocess.run(['curl', '-s', '-o', '/tmp/qa-body', '-w', '%{http_code} %{time_total} %{size_download}', '-b', JAR, '-c', JAR,
                          '-H', f'Host: {HOST}', *extra, f'http://127.0.0.1:8000{path}'], capture_output=True, text=True, timeout=300).stdout.split()
    return int(out[0]), float(out[1]) * 1000, int(out[2])

def token():
    for l in open(JAR):
        if 'XSRF-TOKEN' in l: return urllib.parse.unquote(l.split('\t')[-1].strip())

def lastprof(n):
    lines = open(PROF).read().splitlines()
    return [json.loads(x) for x in lines[n:]]

if os.path.exists(JAR): os.remove(JAR)
curl('/login')
print('token', (token() or 'NONE')[:8])
subprocess.run(['curl', '-s', '-o', '/dev/null', '-b', JAR, '-c', JAR, '-H', f'Host: {HOST}', '-H', f'X-XSRF-TOKEN: {token()}', '-H', 'Accept: text/html', '-d', 'username=admin&password='+os.environ.get('QA_PASSWORD','')+'', f'http://127.0.0.1:8000/login'])
res = []
for u in URLS:
    code, _, _ = curl(u)  # warm-up
    times, profs = [], []
    for _ in range(3):
        n = len(open(PROF).read().splitlines()) if os.path.exists(PROF) else 0
        code, ms, size = curl(u)
        times.append(ms)
        p = lastprof(n)
        if p: profs.append(p[-1])
    last = profs[-1] if profs else {}
    res.append({'url': u, 'status': code, 'size_kb': round(size / 1024, 1), 'wall_ms_med': round(statistics.median(times)), 'wall_ms_max': round(max(times)),
                'queries': last.get('queries'), 'db_ms': last.get('db_ms'), 'peak_mb': last.get('peak_mb'),
                'slow': last.get('slow', []), 'top_repeat': last.get('top_repeat', [])})
    r = res[-1]
    print(f"{r['status']} {r['wall_ms_med']:>6}ms q={r['queries']} db={r['db_ms']} mem={r['peak_mb']}MB {r['size_kb']}KB {u}", flush=True)
json.dump(res, open(sys.argv[4], 'w'), ensure_ascii=False, indent=1)
