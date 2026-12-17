import json,re,subprocess,sys,urllib.parse
S='/tmp/qa'
mode=sys.argv[1]  # get | write
roles=sys.argv[2].split(',')
base='http://alpha.superpowers.test:8000'
r=json.load(open(S+'/routes.json'))
def xsrf(j):
    v=''
    for l in open(j):
        if '\tXSRF-TOKEN\t' in l: v=urllib.parse.unquote(l.split('\t')[6].strip())
    return v
out=[]
for x in r:
    if x.get('domain') or x['uri'].startswith('api') or x['uri'] in ('logout','up','health'): continue
    m=x['method'].split('|')[0]
    if (mode=='get')!=(m=='GET'): continue
    uri=re.sub(r'\{[^}]+\}','1',x['uri'])
    row=[m,x['uri'],x.get('name') or '']
    for role in roles:
        j=f'{S}/j/a_{role}'
        cmd=['curl','-s','-o','/dev/null','-w','%{http_code}','-m','30','-X',m,'-b',j,'-H','X-XSRF-TOKEN: '+xsrf(j),'-H','X-Requested-With: XMLHttpRequest','-H','Accept: application/json, text/html',base+'/'+uri.lstrip('/')]
        if m!='GET': cmd+=['-H','Content-Type: application/json','-d','{}']
        row.append(subprocess.run(cmd,capture_output=True,text=True).stdout)
    out.append(row)
json.dump(out,open(f'{S}/sweep_{mode}.json','w'))
for row in out: print(' '.join(row[3:]), row[0], row[1])
