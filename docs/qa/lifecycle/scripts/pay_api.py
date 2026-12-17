import sys, json, subprocess, uuid, random
sys.path.insert(0,'.')
from api2 import *
def q(sql):
    out=subprocess.run(['mysql','-usp','-psp','tenantalnoor','-N','-B','-e',sql],capture_output=True,text=True).stdout
    return [l.split('\t') for l in out.strip().split('\n') if l]
bal={int(r[0]):float(r[1]) for r in q("select subscription_id,sum(amount) from subscription_transactions where status='active' group by 1")}
open_bal={int(r[0]):float(r[1]) for r in q("select subscription_id,sum(amount) from subscription_transactions where source_key like 'import:%' group by 1")}
branch={int(r[0]):int(r[1]) for r in q("select id,branch_id from subscriptions")}
toks={1:login('yaser','<password>')[0],2:login('mona','<password>')[0]}
random.seed(7)
log=[]
for sid in range(5,61):
    b=bal.get(sid,0.0)
    k=sid%20
    t=toks[branch[sid]]
    if b<=0: log.append((sid,'nothing due',b)); continue
    body={'operation_id':str(uuid.uuid4()),'currency':'ILS','collector_confirmed':True}
    if k in (0,1,2,3,4,5,6,7): amt=b; kind='full-cash'; body.update(payment_method='cash',amount=f'{amt:.2f}')
    elif k in (8,9,10,11): amt=b; kind='full-transfer'; body.update(payment_method='bank_transfer',amount=f'{amt:.2f}',bank_name='بنك فلسطين',reference_number=f'TRX-{90000+sid}',sender_name='صاحب الحساب')
    elif k in (12,13,14): amt=round(b/2,2); kind='partial-cash'; body.update(payment_method='cash',amount=f'{amt:.2f}')
    elif k==15 and sid in open_bal and open_bal[sid]>0: amt=open_bal[sid]; kind='older-debt-only'; body.update(payment_method='cash',amount=f'{amt:.2f}')
    elif k==16: amt=b+20; kind='overpay-cash'; body.update(payment_method='cash',amount=f'{amt:.2f}',confirm_overpayment=True)
    else: log.append((sid,'unpaid',b)); continue
    c,r=call('POST',f'/api/v2/subscriptions/{sid}/payments',body,t)
    log.append((sid,kind,b,amt,c,'' if c<300 else json.dumps(r,ensure_ascii=False)[:200]))
for l in log: print(l)
