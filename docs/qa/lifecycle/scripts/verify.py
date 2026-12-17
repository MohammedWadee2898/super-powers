import subprocess, collections, json
from decimal import Decimal as D, ROUND_HALF_UP
def q(sql):
    out=subprocess.run(['mysql','-usp','-psp','tenantalnoor','-N','-B','-e',sql],capture_output=True,text=True).stdout
    return [l.split('\t') for l in out.strip().split('\n') if l]
r2=lambda x: x.quantize(D('0.01'),rounding=ROUND_HALF_UP)
rate={int(a):D(b) for a,b in q("select id,rate from tariffs")}
subs={int(r[0]):dict(branch=int(r[1]),tariff=int(r[2]),min=D(r[3]),fee=D(r[4] or 0),legacy=r[5]) for r in q("select id,branch_id,tariff_id,coalesce(minimum_charge,0),coalesce(subscription_fee,0),coalesce(legacy_number,'') from subscriptions")}
reads={int(r[0]):(D(r[1]),D(r[2]),r[3]) for r in q("select subscription_id,previous_reading,current_reading,status from meter_readings")}
tx=collections.defaultdict(list)
for r in q("select subscription_id,type,amount,status,coalesce(balance_after,'NULL'),source_key,id from subscription_transactions order by id"):
    tx[int(r[0])].append(dict(type=r[1],amount=D(r[2]),status=r[3],bal=r[4],key=r[5],id=int(r[6])))
bad=[]; tot=collections.defaultdict(lambda: collections.defaultdict(D))
for sid,s in subs.items():
    exp_charge=D(0)
    if sid in reads:
        p,c,st=reads[sid]; cons=c-p
        exp_charge=max(r2(cons*rate[s['tariff']]),s['min'])
        got=[t['amount'] for t in tx[sid] if t['type']=='meter_reading' and t['status']=='active']
        if st=='approved' and got!=[exp_charge]: bad.append(('CHARGE',sid,str(exp_charge),[str(g) for g in got]))
    s_sum=sum((t['amount'] for t in tx[sid] if t['status']=='active'),D(0))
    # running balance chain check
    run=D(0)
    for t in tx[sid]:
        if t['status']!='active': continue
        run+=t['amount']
        if t['bal']!='NULL' and D(t['bal'])!=run: bad.append(('CHAIN',sid,t['id'],str(run),t['bal']))
    b=s['branch']
    tot[b]['billed']+=sum((t['amount'] for t in tx[sid] if t['type']=='meter_reading' and t['status']=='active'),D(0))
    tot[b]['fees']+=sum((t['amount'] for t in tx[sid] if t['type']=='subscription_fee' and t['status']=='active'),D(0))
    tot[b]['opening']+=sum((t['amount'] for t in tx[sid] if t['key'].startswith('import:') and t['status']=='active'),D(0))
    tot[b]['paid']+=-sum((t['amount'] for t in tx[sid] if t['type']=='payment' and t['status']=='active'),D(0))
    tot[b]['balance']+=s_sum
    tot[b]['exp_charges']+=exp_charge if sid in reads and reads[sid][2]=='approved' else D(0)
print('mismatches:',len(bad)); [print(x) for x in bad[:15]]
for b in sorted(tot): print('branch',b,{k:str(v) for k,v in tot[b].items()}, 'check balance=opening+fees+billed-paid ->', tot[b]['opening']+tot[b]['fees']+tot[b]['billed']-tot[b]['paid']==tot[b]['balance'])
