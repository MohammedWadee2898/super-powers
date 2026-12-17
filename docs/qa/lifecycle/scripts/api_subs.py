import json, urllib.request, uuid, sys
H="http://alnoor.localhost:8000"
tok=open('admin.token').read().strip()
first=['أحمد','محمد','خالد','يوسف','عمر','سامر','وائل','ماهر','إبراهيم','نبيل','فادي','رائد','حسن','علي','باسل','طارق','زياد','جمال','ناصر','سليم','هاني','مروان','أسامة','بلال']
fam=['الريس','الشاعر','أبو سالم','النجار','الحداد','العلي','حمدان','الخطيب','مصطفى','الكفارنة','أبو زيد','البطش','الأغا','عيد','سلامة','شحادة','قديح','ياسين','المصري','دغمش']
def person(i): return f"{first[i%24]} {first[(i*7+3)%24]} {fam[(i*3)%20]}"
def post(path, body, token=tok):
    req=urllib.request.Request(H+path, data=json.dumps(body).encode(), headers={'Authorization':'Bearer '+token,'Accept':'application/json','Content-Type':'application/json'})
    try:
        r=urllib.request.urlopen(req); return r.status, json.load(r)
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b'{}')
if __name__=='__main__':
    mins={1:5,2:9,3:16}; 
    for i in range(6,12):
        body={'operation_id':str(uuid.uuid4()),'full_name':person(i),'national_id':str(400100000+i*137),'phone':'05900011%02d'%(10+i),
              'status':'active','accounting_type':'weekly','tariff_id':2 if i%5==4 else 1,'circuit_breaker_id':[1,2,3][i%3],'minimum_charge':[5,9,16][i%3],
              'branch_id':2,'meter_box_id':3 if i%2==0 else 4,'initial_reading':1000+i*50,'subscription_date':'2026-12-17'}
        if i==11: body['accounting_type']='monthly'
        code,res=post('/api/v2/subscriptions',body)
        print(i,code,json.dumps(res,ensure_ascii=False)[:200])
