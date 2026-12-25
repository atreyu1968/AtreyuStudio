"""Real local HTTP integration test against PHP; no API/network beyond localhost."""
import urllib.parse
import json, os, subprocess, tempfile, time, urllib.request, urllib.error, http.cookiejar, socket, zipfile, io, shutil
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
def free():
    with socket.socket() as s:s.bind(('127.0.0.1',0));return s.getsockname()[1]
def check(cond,label):
    if not cond: raise AssertionError(label)
    print('PASS',label)
def run(kind):
    with tempfile.TemporaryDirectory() as t:
        temp=Path(t);root=temp/'site';shutil.copytree(ROOT/'dist'/('web' if kind=='web' else 'Atreyu/estudio'),root)
        port=free();host=f'127.0.0.1:{port}';env=os.environ.copy();headers={}
        cmd=['php','-S',host,'-t',str(root)]
        if kind=='desktop':
            data=temp/'library';data.mkdir();sessions=temp/'sessions';sessions.mkdir();env.update(ATREYU_DIR=str(data),ATREYU_LOCAL_ACCESS='1',ATREYU_KEY='integration-test-secret',ATREYU_HOST=host,ATREYU_SESSION_DIR=str(sessions),ATREYU_SHARED='0');headers['X-Atreyu']='integration-test-secret';cmd.append(str(root/'router.php'))
        log=open(temp/'php.log','w+');server=subprocess.Popen(cmd,cwd=root,env=env,stdout=log,stderr=log)
        opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        csrf=''
        def req(action,b=None,form=False,expect=200,raw=False):
            url=f'http://{host}/api.php?action={action}'
            h=dict(headers);data=None
            if b is not None:
                if form:
                    data=urllib.parse.urlencode(b).encode();h['Content-Type']='application/x-www-form-urlencoded'
                else:data=json.dumps(b).encode();h['Content-Type']='application/json'
                if csrf:h['X-CSRF-Token']=csrf
            try:r=opener.open(urllib.request.Request(url,data=data,headers=h),timeout=15)
            except urllib.error.HTTPError as e:r=e
            body=r.read()
            if expect is not None and r.code!=expect:raise AssertionError((action,r.code,body[:500]))
            return body if raw else json.loads(body)
        try:
            for i in range(50):
                try:
                    status=req('status');break
                except (OSError,ValueError):time.sleep(.15)
            else:raise RuntimeError('No inicia PHP')
            if kind=='web':
                check(req('creative_list',{},expect=401)['ok']==False,'web requiere sesión')
                csrf=req('setup',{'username':'integration','password':'Strong-test-only-123'},form=True)['csrf']
            csrf=req('bootstrap')['csrf']
            check(req('creative_list',{})['ok'],kind+' acceso creativo')
            pid=req('creative_new',{'title':'Prueba ficticia','author':'Autor de prueba','target':2,'words':500})['id']
            def get():return req('creative_get',{'id':pid})['project']
            def mutate(action,b={},expect=200):
                return req(action,{'id':pid,'revision':get()['revision'],**b},expect=expect)
            check(get()['budget']==5,kind+' presupuesto')
            mutate('creative_plan',{'biblia':'Lisboa, 1943.','escaleta':'Dos capítulos.'})
            mutate('creative_approve_plan')
            text='## Capítulo 1\n\nLa llave de latón. '+('Escribió una carta. '*120)
            mutate('creative_chapter',{'chapter':1,'text':text,'min_words':100})
            bad=mutate('creative_fact',{'chapter':1,'fact':'Falso','quote':'No existe','kind':'pista'},expect=None)
            check(not bad['ok'],kind+' rechaza cita falsa')
            mutate('creative_memory',{'chapter':1,'facts':[{'kind':'pista','fact':'Llave de latón','quote':'La llave de latón.'}]})
            check(get()['chapters']['1']['memory_reviewed'],kind+' memoria contrastada')
            mutate('creative_chapter',{'chapter':2,'text':'## Capítulo 2\n\n'+('Una conversación nueva. '*120),'min_words':100})
            check(len(get()['chapters'])==2,kind+' persistencia')
            quote=req('creative_quote',{'id':pid,'provider':'openai','model':'test','prompt':'prueba','max_output':8192,'input_rate':1000,'output_rate':1000})
            check(not quote['quote']['allowed'],kind+' bloqueo presupuesto')
            check(not mutate('creative_run',{'provider':'openai','model':'test','prompt':'prueba','max_output':8192,'input_rate':1000,'output_rate':1000,'authorize':True},expect=None)['ok'],kind+' sin envío por presupuesto')
            check(not mutate('creative_budget',{'budget':5.01},expect=None)['ok'],kind+' rechaza presupuesto mayor de 5 EUR')
            check(not mutate('creative_approve',{'confirm':'APROBAR'},expect=None)['ok'],kind+' aprobación bloqueada sin memoria final')
            mutate('creative_memory',{'chapter':2,'facts':[],'confirmed':True})
            original2=get()['chapters']['2']['text']
            revised=text.replace('La llave de latón.','La llave de hierro.')
            mutate('creative_chapter',{'chapter':1,'text':revised,'min_words':100,'replace':True})
            project=get()
            check(project['chapters']['2']['continuity_stale'] and not project['chapters']['2']['memory_reviewed'],kind+' reescritura invalida dependencias')
            check(project['chapters']['2']['text']==original2 and project['chapters']['1']['versions'][0]['text']==text.strip(),kind+' conserva versiones y texto posterior')
            check(not project['facts'][0]['valid'],kind+' invalida cita eliminada')
            check(not mutate('creative_memory',{'chapter':2,'confirmed':True},expect=None)['ok'],kind+' revisión fuera de orden bloqueada')
            mutate('creative_memory',{'chapter':1,'facts':[{'kind':'pista','fact':'Llave de hierro','quote':'La llave de hierro.'}]})
            check(not mutate('creative_memory',{'chapter':2,'facts':[{'kind':'acontecimiento','fact':'Conversación nueva','quote':'Una conversación nueva.'}]},expect=None)['ok'],kind+' exige revisión humana de dependiente')
            mutate('creative_memory',{'chapter':2,'confirmed':True})
            check(not get()['chapters']['2']['continuity_stale'],kind+' desbloqueo por revisión humana')
            mutate('creative_approve',{'confirm':'APROBAR'})
            check(get()['approved'],kind+' congelación')
            mutate('creative_benchmark',{'test':'6','model':'modelo-ficticio-A','text':'Texto de prueba A','prompt':'Mismo prompt de prueba'})
            mutate('creative_benchmark',{'test':'6','model':'modelo-ficticio-B','text':'Texto de prueba B','prompt':'Mismo prompt de prueba'})
            candidates=get()['benchmark']
            check(all('model' not in x for x in candidates) and candidates[0]['prompt_sha256']==candidates[1]['prompt_sha256'],kind+' anonimización servidor y huella de prompt')
            check(not mutate('creative_reveal',{'confirm':'REVELAR'},expect=None)['ok'],kind+' revelación prematura bloqueada')
            for c in candidates:mutate('creative_score',{'code':c['code'],'scores':[8]*10})
            reveal=mutate('creative_reveal',{'confirm':'REVELAR'})['results']
            check({x['model'] for x in reveal}=={'modelo-ficticio-A','modelo-ficticio-B'},kind+' revelación expresa después de evaluar')
            preview=mutate('creative_bench_preview',{'strategy':'memory'})['preview']
            check(preview['evidence']==5 and preview['evidence_total']==5,kind+' synthetic benchmark preview')
            check(not mutate('creative_bench_local',{'provider':'openai','model':'test','strategy':'memory','authorize':True},expect=None)['ok'],kind+' remote benchmark forbidden')
            action='export_library_zip' if kind=='web' else 'backup_zip'
            data=req(action,raw=True)
            z=zipfile.ZipFile(io.BytesIO(data));db=json.loads(z.read('storage/database.json'))
            check(pid in db['creative_projects'] and db['admin'] is None,kind+' ZIP conserva novela y excluye credenciales')
            boundary='AtreyuTestBoundary123'
            form=(f'--{boundary}\r\nContent-Disposition: form-data; name="confirm"\r\n\r\nRESTAURAR\r\n--{boundary}\r\nContent-Disposition: form-data; name="backup"; filename="backup.zip"\r\nContent-Type: application/zip\r\n\r\n').encode()+data+f'\r\n--{boundary}--\r\n'.encode()
            a='restore_library_zip' if kind=='web' else 'restore_zip'
            rr=opener.open(urllib.request.Request(f'http://{host}/api.php?action={a}',data=form,headers={**headers,'X-CSRF-Token':csrf,'Content-Type':'multipart/form-data; boundary='+boundary}),timeout=20)
            check(json.loads(rr.read())['ok'] and get()['approved'],kind+' restauración ZIP conserva novela')
            def multipart(action,fields,key,name,content):
                boundary='AtreyuExportBoundary'
                body=b''.join((f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n').encode() for k,v in fields.items())
                body+=(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"; filename="{name}"\r\n\r\n').encode()+content+f'\r\n--{boundary}--\r\n'.encode()
                return opener.open(urllib.request.Request(f'http://{host}/api.php?action={action}',data=body,headers={**headers,'X-CSRF-Token':csrf,'Content-Type':'multipart/form-data; boundary='+boundary}),timeout=30).read()
            build=json.loads(multipart('generate',dict(title='Prueba',author_name='Autor',publisher_id='pub_atreyu',legal_notice_mode='fiction',mode='kdp'),'manuscript','book.md',b'# Prueba\n\n## Capitulo 1\n\nUn texto de prueba.'))['build']
            fields=dict(id=build['id'],format='epub',cover_mode='upload')
            check(not req('kindle_export',fields,form=True,expect=422)['ok'],kind+' rechaza falta de portada')
            original=req('download&id='+build['id'],raw=True)
            cover=(root/'assets/atreyu-logo.png').read_bytes()
            final=multipart('kindle_export',fields,'cover','cover.png',cover)
            with zipfile.ZipFile(io.BytesIO(final)) as z:
                check(z.read('OEBPS/images/cover.png')==cover,kind+' descarga con portada')
            fields['format']='azw3'
            azw=multipart('kindle_export',fields,'cover','cover.png',cover)
            bare=req('kindle_export',dict(fields,cover_mode='none'),form=True,raw=True)
            for book in [azw,bare]:
                start=int.from_bytes(book[78:82],'big')
                check(book[60:68]==b'BOOKMOBI' and book[start+16:start+20]==b'MOBI' and int.from_bytes(book[start+36:start+40],'big')==8,kind+' descarga KF8')
            check(azw.count(cover)==bare.count(cover)+1,kind+' imagen adicional en KF8')
            check(req('download&id='+build['id'],raw=True)==original,kind+' KDP intacto')

        except Exception:
            log.seek(0);print(log.read());raise
        finally:
            server.terminate();server.wait(timeout=10);log.close()
for kind in ['web','desktop']:run(kind)
