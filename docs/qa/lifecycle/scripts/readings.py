import sys, json, subprocess, uuid
sys.path.insert(0,'.')
from api2 import *
def q(sql):
    out=subprocess.run(['mysql','-usp','-psp','tenantalnoor','-N','-B','-e',sql],capture_output=True,text=True).stdout
    return [l.split('\t') for l in out.strip().split('\n') if l]
subs=q("select id,branch_id,coalesce(initial_reading,0),legacy_number is not null,accounting_type from subscriptions order by id")
plan={}
log=[]
for uname,branch in [('huda',1),('rami',2)]:
    tok,_=login(uname,'<password>')
    mine=[s for s in subs if int(s[1])==branch]
    for k,s in enumerate(mine):
        sid=int(s[0]); prev=float(s[2]); imported=s[3]=='1'
        if k in (5,20): log.append((uname,sid,'MISSING')); continue
        if k%11==0: cons=0.0; kind='zero'
        elif k==7: cons=3000.0; kind='outlier'
        elif imported and k==12: cons=0.0; prev=0; kind='imported-big'; cons=8425.0
        else: cons=float(25+(k*13)%120); kind='normal'
        cur=prev+cons
        body={'operation_id':str(uuid.uuid4()),'mobile_operation_id':None,'subscription_id':sid,'week_start':'2026-12-11','current_reading':round(cur,2)}
        body.pop('mobile_operation_id')
        c,r=call('POST','/api/v2/readings',body,tok)
        log.append((uname,sid,kind,prev,cur,c,json.dumps(r,ensure_ascii=False)[:150] if c>=300 else 'ok'))
for l in log: print(l)
