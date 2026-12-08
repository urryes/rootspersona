"""Exercise actual authenticated file delivery and native Media Library AJAX on isolated WordPress."""
import os, json, subprocess, tempfile, time, urllib.request, urllib.error, urllib.parse, hashlib, re, socket
from pathlib import Path
repo=Path(r'C:\1-M\rootspersona\trunk')
php=r'C:\Users\urr\AppData\Roaming\Local\lightning-services\php-8.4.16+1\bin\win64\php.exe'
wp=r'C:\1-M\rp-validation\wp'
base=[php,'-n','-d',f'extension_dir={Path(php).parent / "ext"}','-d','extension=mysqli','-d','extension=mbstring','-d','memory_limit=512M']
cli=base+[r'C:\Users\urr\bin\wp-cli.phar',f'--path={wp}','--skip-themes','eval-file',str(repo/'dev/tests/private-media-http-fixture.php')]
env=os.environ.copy(); env['RP_PRIVATE_HTTP_STATE']=str(Path(tempfile.gettempdir())/'rp-private-http-state.json')
state=Path(env['RP_PRIVATE_HTTP_STATE']); assert not state.exists(),'Previous fixture needs cleanup'
port=18990; root=f'http://127.0.0.1:{port}'; count=0
def check(ok,label):
    global count
    assert ok,label
    count+=1; print('PASS',label,flush=True)
def req(url,role=None,method='GET',fields=None):
    p=urllib.parse.urlsplit(url); target=root+p.path+('?' + p.query if p.query else '')
    headers={'Cookie':data['cookies'][role]} if role else {}
    body=urllib.parse.urlencode(fields).encode() if fields is not None else None
    try:
        with urllib.request.urlopen(urllib.request.Request(target,data=body,headers=headers,method=method),timeout=15) as r: return r.status,r.read(),r.headers
    except urllib.error.HTTPError as e: return e.code,e.read(),e.headers
log=open(Path(tempfile.gettempdir())/'rp-private-http-server.log','w')
server=None
try:
    subprocess.run(cli,env=env,check=True,capture_output=True)
    data=json.loads(state.read_text())
    server=subprocess.Popen(base+['-S',f'127.0.0.1:{port}','-t',wp],stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(50):
        try:
            with socket.create_connection(('127.0.0.1',port),timeout=1): pass
            break
        except Exception: time.sleep(.1)
    for name,item in data['items'].items():
        if name=='public': continue
        for role in [None,'member','editor','admin']:
            allowed=role=='admin' or name=='members' and role in ['member','editor']
            s,body,h=req(item['url'],role)
            label=f'{name}: {role or "guest"}'
            check(s==(200 if allowed else 404),label+' receives expected file status')
            check('no-store' in h.get('Cache-Control','') and h.get('X-Content-Type-Options')=='nosniff',label+' file response forbids shared caching and sniffing')
            if allowed: check(hashlib.sha256(body).hexdigest()==item['hash'],label+' receives exact original bytes')
            else: check(body==b'',label+' receives no protected bytes')
        for url in item['variants']:
            check(req(url)[0]==404 and req(url,'admin')[0]==200,name+' protected variant checks authorization')
        check(req(item['old'])[0]==404,name+' former static original is gone')
        p=urllib.parse.urlsplit(item['old']); oldthumb=p.path.rsplit('.',1)[0]+'-150x150.png'
        check(req(oldthumb)[0]==404,name+' former static thumbnail is gone')
        check(req(item['url'],'admin','HEAD')[0]==200 and req(item['url'],'admin','HEAD')[1]==b'',name+' HEAD has no body')
        check(req(item['url'],'admin','POST')[0]==405,name+' disallows mutation through delivery URL')
        check(req(root+f'/?rp_private_media={item["id"]}&rp_variant=not-a-file','admin')[0]==404,name+' unknown variant is neutral 404')
    check(req(data['items']['public']['old'])[0]==200,'unmarked public control remains accessible')
    item=data['items']['public']; aid=item['id']
    s,b,h=req(root+'/wp-admin/admin-ajax.php','admin','POST',{'action':'get-attachment','id':aid})
    payload=json.loads(b); check(s==200 and payload['success'],'native Media Library loads attachment details')
    attachment=payload['data']; html=attachment['compat']['item']
    nonce=re.search(r'name="attachments\['+str(aid)+r'\]\[rp_nonce\]" value="([^"]+)"',html).group(1)
    s,b,h=req(root+'/wp-admin/admin-ajax.php','admin','POST',{'action':'save-attachment-compat','id':aid,'nonce':attachment['nonces']['update'],f'attachments[{aid}][present]':'1',f'attachments[{aid}][closed]':'1',f'attachments[{aid}][access]':'admins',f'attachments[{aid}][rp_nonce]':nonce})
    changed=json.loads(b); check(s==200 and changed['success'] and 'rp_private_media=' in changed['data']['url'],'native Media Library checkbox saves protected state through AJAX')
    check(req(item['old'])[0]==404 and req(changed['data']['url'])[0]==404 and req(changed['data']['url'],'admin')[0]==200,'AJAX mark protects the actual static file and new URL')
    # Native attachment editor must render the independent sidebar control as well.
    s,b,h=req(root+f'/wp-admin/post.php?post={aid}&action=edit','admin')
    check(s==200 and b'id="rp-private-material"' in b and b'name="rp_private[closed]"' in b,'Edit Media page includes private-material sidebar controls')
    print(f'PRIVATE MEDIA HTTP: {count} checks passed')
finally:
    if server: server.terminate(); server.wait(timeout=10)
    log.close()
    if state.exists():
        env['RP_PRIVATE_HTTP_MODE']='cleanup'; subprocess.run(cli,env=env,check=True,capture_output=True)
