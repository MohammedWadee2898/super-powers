import json,re,subprocess,sys,uuid
S='/tmp/qa'
mode=sys.argv[1]; roles=sys.argv[2].split(','); base='http://alpha.superpowers.test:8000'
r=json.load(open(S+'/routes.json'))
for x in r:
    if x.get('domain') or not x['uri'].startswith('api') or 'logout' in x['uri'] or x['uri'].startswith('api/mobile/') and not x['uri'].startswith('api/mobile/v1'): continue
    m=x['method'].split('|')[0]
    if (mode=='get')!=(m=='GET'): continue
    uri=re.sub(r'\{[^}]+\}','1',x['uri'])
    row=[]
    for role in roles:
        t=open(f'{S}/j/tok_a_{role}').read().strip()
        cmd=['curl','-s','-o','/dev/null','-w','%{http_code}','-m','30','-X',m,'-H','Authorization: Bearer '+t,'-H','X-App-Build: 20','-H','Accept: application/json',base+'/'+uri]
        if m!='GET': cmd+=['-H','Content-Type: application/json','-H','Idempotency-Key: '+str(uuid.uuid4()),'-d',json.dumps({'operation_id':str(uuid.uuid4())})]
        row.append(subprocess.run(cmd,capture_output=True,text=True).stdout)
    print(' '.join(row), m, x['uri'])
