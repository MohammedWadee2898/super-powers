import json,urllib.request,urllib.error,uuid,time,threading
BASE='http://ma.localhost:8000/api/v2'
H={'X-App-Build':'100','X-App-Platform':'android','Accept':'application/json','Content-Type':'application/json'}
def call(m,p,tok=None,body=None,extra=None):
    h=dict(H); h.update(extra or {})
    if tok: h['Authorization']='Bearer '+tok
    r=urllib.request.Request(BASE+p,data=json.dumps(body).encode() if body is not None else None,method=m,headers=h)
    try: x=urllib.request.urlopen(r,timeout=60); c,t,hd=x.status,x.read().decode(),x.headers
    except urllib.error.HTTPError as e: c,t,hd=e.code,e.read().decode(),e.headers
    try: j=json.loads(t)
    except Exception: j=None
    return c,j,hd
def login(u,p='Demo#Pass123',dev='qa-dev'):
    c,j,_=call('POST','/auth/login',body={'username':u,'password':p,'device_id':dev,'device_name':'qa'}); return c,j
