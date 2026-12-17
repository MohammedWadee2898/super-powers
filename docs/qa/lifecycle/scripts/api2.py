import json, urllib.request, uuid
H="http://alnoor.localhost:8000"
def call(method, path, body=None, token=None):
    h={'Accept':'application/json','Content-Type':'application/json'}
    if token: h['Authorization']='Bearer '+token
    req=urllib.request.Request(H+path, data=json.dumps(body).encode() if body is not None else None, headers=h, method=method)
    try:
        r=urllib.request.urlopen(req); return r.status, json.load(r)
    except urllib.error.HTTPError as e:
        raw=e.read()
        try: return e.code, json.loads(raw)
        except Exception: return e.code, {'raw': raw[:200].decode('utf8','replace')}
def login(u,p):
    c,r=call('POST','/api/v2/auth/login',{'username':u,'password':p,'device_name':'qa-'+u})
    return r.get('token'), r
