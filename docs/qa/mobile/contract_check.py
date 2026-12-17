#!/usr/bin/env python3
"""API v2 contract check against docs/saas/api-v2/openapi.yaml.

For every operation: call it as each role (and anonymously) with a request that
should NOT mutate (GETs with plausible ids; writes with an empty body), then
verify (a) the status code is documented, (b) 2xx JSON bodies match the schema
(required keys, types, enums, nested). Demo data only.

usage: contract_check.py BASE_URL HOST USER:PASS ... > report.json
"""
import json, re, sys, urllib.request, urllib.error, yaml

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
urllib.request.install_opener(urllib.request.build_opener(NoRedirect))

BASE, HOST = sys.argv[1], sys.argv[2]
CREDS = dict(a.split(':', 1) for a in sys.argv[3:])
SPEC = yaml.safe_load(open('docs/saas/api-v2/openapi.yaml'))
HDR = {'X-App-Build': '100', 'X-App-Platform': 'android', 'Accept': 'application/json',
       'Content-Type': 'application/json', 'Host': HOST}

def call(method, path, token=None, body=None, extra=None):
    h = dict(HDR); h.update(extra or {})
    if token: h['Authorization'] = 'Bearer ' + token
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(BASE + path, data=data, method=method, headers=h)
    try:
        r = urllib.request.urlopen(req, timeout=30); code, txt, hd = r.status, r.read().decode(), r.headers
    except urllib.error.HTTPError as e:
        code, txt, hd = e.code, e.read().decode(), e.headers
    try: js = json.loads(txt) if txt else None
    except Exception: js = None
    return code, js, txt, hd

def resolve(s):
    while isinstance(s, dict) and '$ref' in s:
        node = SPEC
        for p in s['$ref'][2:].split('/'): node = node[p]
        s = node
    return s

def validate(val, schema, path='$', errs=None, depth=0):
    errs = [] if errs is None else errs
    schema = resolve(schema)
    if not isinstance(schema, dict) or depth > 8: return errs
    for sub in schema.get('allOf', []): validate(val, sub, path, errs, depth + 1)
    if 'oneOf' in schema or 'anyOf' in schema:
        opts = schema.get('oneOf') or schema.get('anyOf')
        if not any(not validate(val, o, path, [], depth + 1) for o in opts): errs.append(f'{path}: matches no oneOf/anyOf branch')
        return errs
    t = schema.get('type'); types = t if isinstance(t, list) else ([t] if t else [])
    if val is None:
        if types and 'null' not in types and not schema.get('nullable'): errs.append(f'{path}: null not allowed')
        return errs
    py = {'string': str, 'integer': int, 'number': (int, float), 'boolean': bool, 'array': list, 'object': dict}
    if types and not any(isinstance(val, py[x]) and not (x in ('integer', 'number') and isinstance(val, bool)) for x in types if x in py):
        errs.append(f'{path}: type {type(val).__name__} not in {types}'); return errs
    if 'enum' in schema and val not in schema['enum']: errs.append(f'{path}: {val!r} not in enum')
    if isinstance(val, dict):
        for k in schema.get('required', []):
            if k not in val: errs.append(f'{path}: missing required "{k}"')
        for k, sub in (schema.get('properties') or {}).items():
            if k in val: validate(val[k], sub, f'{path}.{k}', errs, depth + 1)
    if isinstance(val, list) and 'items' in schema:
        for i, it in enumerate(val[:3]): validate(it, schema['items'], f'{path}[{i}]', errs, depth + 1)
    return errs

tokens = {}
for role, cred in CREDS.items():
    u, p = cred.split('/', 1)
    c, js, _, _ = call('POST', '/api/v2/auth/login', body={'username': u, 'password': p, 'device_id': 'contract-' + role, 'device_name': 'contract'})
    tokens[role] = js['token'] if c == 200 else None
    print(f'login {role}: {c}', file=sys.stderr)

PARAM = {'subscription': 1, 'transaction': 1, 'readingCycle': 1, 'reading_cycle': 1, 'readingSubmission': 1, 'branch': 1, 'box': 1, 'cashBox': 1,
         'note': 1, 'entry': 1, 'disconnectionList': 1, 'tariff_segment': 1, 'action': 'deposit'}
results = []
for path, item in SPEC['paths'].items():
    for method, op in item.items():
        if method not in ('get', 'post', 'put', 'patch', 'delete'): continue
        documented = {str(c) for c in (op.get('responses') or {})}
        url = re.sub(r'\{(\w+)\}', lambda m: str(PARAM.get(m.group(1), 1)), '/api/v2' + path)
        public = path in ('/app/version', '/brand', '/auth/login', '/tenants/resolve', '/password')
        if path == '/tenants/resolve': url += '?code=ma'
        if path.startswith('/auth/logout'): continue  # don't burn the tokens
        for role in (['anon'] if public else []) + list(tokens) + ([] if public else ['anon']):
            tok = None if role == 'anon' else tokens[role]
            body = {} if method in ('post', 'put', 'patch') else None
            code, js, txt, hd = call(method.upper(), url, tok, body)
            row = {'op': f'{method.upper()} {path}', 'role': role, 'status': code, 'documented': str(code) in documented or 'default' in documented}
            issues = []
            if not row['documented']: issues.append(f'status {code} not documented ({sorted(documented)})')
            if code >= 500: issues.append('server error: ' + (txt or '')[:160])
            if 200 <= code < 300 and js is not None:
                rsp = resolve((op.get('responses') or {}).get(str(code), {}))
                sch = ((rsp.get('content') or {}).get('application/json') or {}).get('schema')
                if sch: issues += validate(js, sch)[:6]
            if code >= 400 and code != 404 and isinstance(js, dict):
                if 'message' not in js: issues.append('error body has no "message"')
                if 'code' not in js and code not in (401, 403, 422, 429): issues.append('error body has no "code"')
            if code == 404 and isinstance(js, dict) and 'App\\Models' in (js.get('message') or ''): issues.append('404 leaks model name')
            row['issues'] = issues
            results.append(row)
bad = [r for r in results if r['issues']]
print(json.dumps({'calls': len(results), 'with_issues': len(bad), 'results': results}, ensure_ascii=False, indent=1))
