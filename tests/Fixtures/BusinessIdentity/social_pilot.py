"""Exercise two disposable Laravel servers and the Social Business Identity pilot over loopback TLS."""
from pathlib import Path
from tempfile import TemporaryDirectory
from threading import Thread
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlsplit, parse_qs
import http.client, ssl, subprocess, os, json, time, socket, secrets, sqlite3, shutil

base = Path(__file__).resolve().parents[3].parent
for project in ('laudaapi', 'sociallaudaapi'):
    if not (base / project / 'bootstrap/app.php').is_file():
        raise SystemExit(f'El piloto requiere acceso local al repositorio {project}.')

with TemporaryDirectory(prefix='social-pilot-') as name:
    root = Path(name)
    cert, key = root/'cert.pem', root/'key.pem'
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-keyout',str(key),'-out',str(cert),'-subj','/CN=127.0.0.1','-addext','subjectAltName=IP:127.0.0.1'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=True)
    class Proxy(BaseHTTPRequestHandler):
        def log_message(self,*args): pass
        def forward(self):
            conn = http.client.HTTPConnection('127.0.0.1',self.server.target,timeout=10)
            headers={k:v for k,v in self.headers.items() if k.lower() not in ('connection','content-length')}
            try:
                conn.request(self.command,self.path,self.rfile.read(int(self.headers.get('Content-Length','0'))),headers)
                res=conn.getresponse(); data=res.read()
            except ConnectionRefusedError:
                conn.close()
                self.send_error(503, 'Backend de prueba no disponible')
                return
            self.send_response(res.status)
            for k,v in res.getheaders():
                if k.lower() not in ('content-length','transfer-encoding','connection'):
                    self.send_header(k,v)
            self.send_header('Content-Length',str(len(data))); self.end_headers(); self.wfile.write(data); conn.close()
        do_GET=do_POST=do_DELETE=forward
    def free_port():
        with socket.socket() as s:
            s.bind(('127.0.0.1',0)); return s.getsockname()[1]
    servers = [ThreadingHTTPServer(('127.0.0.1',0),Proxy) for _ in range(2)]
    for s in servers:
        s.target=free_port()
        ssl_ctx=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER); ssl_ctx.load_cert_chain(cert,key)
        s.socket=ssl_ctx.wrap_socket(s.socket,server_side=True)
    origins=[f'https://127.0.0.1:{s.server_port}' for s in servers]
    router=root/'router.php'
    router.write_text(r'''<?php
        require getcwd().'/vendor/autoload.php';
        $app = require getcwd().'/bootstrap/app.php';
        $_SERVER['HTTPS'] = 'on';
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        if (str_starts_with($path, '/build/') && !str_contains($path, '..') && is_file(getcwd().'/public'.$path)) {
            header('Content-Type: '.(str_ends_with($path, '.css') ? 'text/css' : 'text/javascript'));
            readfile(getcwd().'/public'.$path);
            return;
        }
        $app->handleRequest(\Illuminate\Http\Request::capture());
    ''')
    seed=root/'seed.php'
    seed.write_text(r'''<?php
        use Illuminate\Support\Facades\DB;
        use Illuminate\Support\Facades\Artisan;
        use Illuminate\Support\Facades\Hash;
        use Illuminate\Support\Facades\Auth;
        use Illuminate\Cookie\CookieValuePrefix;
        use Illuminate\Http\Request;
        require getcwd().'/vendor/autoload.php';
        $app = require getcwd().'/bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $central = getenv('PILOT_APP') === 'central';
        if ($central) {
            require getenv('PILOT_CENTRAL').'/tests/Support/BusinessIdentityApplication.php';
            \Tests\Support\BusinessIdentityApplication::registerSqliteFunctions();
            \Tests\Support\BusinessIdentityApplication::centralSchema();
        } else {
            Artisan::call('migrate', ['--force' => true]);
        }
        foreach ([1, 2] as $id) {
            DB::table('users')->insert(['id' => $id, 'name' => "Actor $id", 'email' => "actor$id@pilot.invalid",
                'email_verified_at' => now(), 'password' => Hash::make('synthetic')] + ($central ? ['role' => 'subscriber'] : ['is_active' => true, 'onboarding_completed' => true, 'tenant_status' => 'active']));
        }
        if ($central) {
            DB::table('services')->insert(['id' => 1, 'title' => 'Social', 'slug' => 'social', 'service_key' => 'social',
                'launch_mode' => 'external', 'external_url' => 'https://social.laudaapi.com', 'launch_path' => '/launch', 'active' => true]);
            foreach ([1, 2] as $id) {
                DB::table('subscribers')->insert(['id' => $id, 'name' => "Subscriber $id", 'slug' => "subscriber-$id", 'active' => true]);
                DB::table('companies')->insert(['id' => $id, 'subscriber_id' => $id, 'name' => "Empresa $id", 'slug' => "empresa-$id", 'active' => true, 'owner_user_id' => 1]);
                DB::table('subscriber_user')->insert(['subscriber_id' => $id, 'user_id' => 1, 'role' => 'owner', 'active' => true]);
                DB::table('subscriptions')->insert(['id' => $id, 'subscriber_id' => $id, 'status' => 'active']);
                DB::table('subscription_items')->insert(['subscription_id' => $id, 'service_id' => 1, 'status' => 'active']);
            }
            DB::table('subscriber_user')->insert(['subscriber_id' => 1, 'user_id' => 2, 'role' => 'member', 'active' => true]);
        } else {
            foreach ([1, 2] as $id) {
                DB::table('social_companies')->insert(['id' => $id, 'name' => "Empresa Social $id"]);
                DB::table('social_company_memberships')->insert(['social_company_id' => $id, 'user_id' => 1, 'role' => 'owner']);
            }
            DB::table('social_company_memberships')->insert(['social_company_id' => 1, 'user_id' => 2, 'role' => 'member']);
            DB::table('social_posts')->insert(['id' => 1, 'user_id' => 1, 'title' => 'Anterior', 'content' => 'Borrador anterior', 'status' => 'draft']);
            foreach ([[], ['--apply' => true], ['--apply' => true]] as $options) {
                if (Artisan::call('social:associate-draft', ['post' => 1, 'company' => 1, 'owner' => 1, ...$options]) !== 0) {
                    throw new RuntimeException('Falló la asociación del borrador.');
                }
                if (DB::table('social_company_drafts')->count() !== (int) isset($options['--apply'])) {
                    throw new RuntimeException('Resultado inesperado de la asociación.');
                }
            }
            if (! DB::table('social_posts')->where('id', 1)->exists() ||
                Artisan::call('social:associate-draft', ['post' => 1, 'company' => 2, 'owner' => 1, '--apply' => true]) !== 1) {
                throw new RuntimeException('No se preservó la asociación original.');
            }
        }
        $request = Request::create(config('app.url').'/business/identity');
        $app->instance('request', $request);
        $session = $app['session.store'];
        $session->start();
        $request->setLaravelSession($session);
        $auth = [];
        foreach ([1, 2] as $id) {
            $session->migrate(false);
            Auth::loginUsingId($id);
            $session->regenerateToken();
            $session->save();
            $cookie = $app['encrypter']->encrypt(CookieValuePrefix::create($session->getName(), $app['encrypter']->getKey()).$session->getId(), false);
            $auth[$id] = ['cookie' => $session->getName().'='.rawurlencode($cookie), 'csrf' => $session->token()];
        }
        echo json_encode($auth, JSON_THROW_ON_ERROR);
    ''')
    # FIELD is the single MySQL function used by the central access resolver.
    router.write_text(router.read_text().replace("$_SERVER['HTTPS']", """if (getenv('PILOT_APP') === 'central') {
        $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        require getenv('PILOT_CENTRAL').'/tests/Support/BusinessIdentityApplication.php';
        \\Tests\\Support\\BusinessIdentityApplication::registerSqliteFunctions();
    }
    $_SERVER['HTTPS']"""))
    procs=[]; auth=[]; logs=[]
    browser_mode = os.getenv('LAUDA_SOCIAL_PILOT_BROWSER') == '1'
    shared=secrets.token_hex(32)
    try:
        for idx,(repo,kind) in enumerate([('laudaapi','central'),('sociallaudaapi','social')]):
            src=base/repo; dst=root/kind; dst.mkdir()
            for part in ['vendor','app','config','routes','database','resources']:
                (dst/part).symlink_to(src/part,target_is_directory=True)
            for d in ['bootstrap/cache','storage/framework/views','storage/framework/cache/data','storage/framework/sessions','storage/logs','storage/app/private','storage/app/public','public']:
                (dst/d).mkdir(parents=True,exist_ok=True)
            for path in ['bootstrap/app.php','bootstrap/providers.php','composer.json']:
                (dst/path).write_bytes((src/path).read_bytes())
            db=dst/'database.sqlite'; db.touch()
            env={**os.environ,'NO_PROXY':'127.0.0.1,localhost','no_proxy':'127.0.0.1,localhost','SSL_CERT_FILE':str(cert),'CURL_CA_BUNDLE':str(cert),'PILOT_APP':kind,'PILOT_CENTRAL':str(base/'laudaapi'),'APP_ENV':'local-integration','APP_DEBUG':'false','APP_URL':origins[idx],
                 'DB_CONNECTION':'sqlite','DB_URL':'','DB_DATABASE':str(db),'APP_KEY':'base64:'+('YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE='),
                 'APP_BASE_PATH':str(dst),'SESSION_DRIVER':'file','SESSION_COOKIE':f'pilot_{kind}','SESSION_SECURE_COOKIE':'true',
                 'QUEUE_CONNECTION':'sync','CACHE_STORE':'array','MAIL_MAILER':'array','LOG_CHANNEL':'stderr','BCRYPT_ROUNDS':'4',
                 'LAUDA_BUSINESS_IDENTITY_ENABLED':'true','LAUDA_BUSINESS_ISSUER':origins[0],'LAUDA_BUSINESS_SOCIAL_URL':origins[1],
                 'LAUDA_BUSINESS_SOCIAL_SECRET':shared,'LAUDA_BUSINESS_SECRET':shared,'LAUDA_BUSINESS_SOCIAL_PILOT_COMPANIES':'1,2'}
            for part,file in [('CONFIG','config'),('ROUTES','routes'),('EVENTS','events'),('PACKAGES','packages'),('SERVICES','services')]:
                env['APP_'+part+'_CACHE']=str(dst/'bootstrap/cache'/f'{file}.php')
            if browser_mode and kind == 'social':
                (dst/'resources').unlink()
                shutil.copytree(src/'resources', dst/'resources')
                (dst/'node_modules').symlink_to(src/'node_modules',target_is_directory=True)
                for part in ['artisan','vite.config.ts','tsconfig.json','package.json']:
                    shutil.copyfile(src/part,dst/part)
                browser_node = os.getenv('LAUDA_PILOT_NODE', str(Path.home()/'.nvm/versions/node/v22.23.3/bin/node'))
                build = subprocess.run([browser_node, 'node_modules/vite/bin/vite.js','build'], cwd=dst,env=env,capture_output=True,text=True)
                if build.returncode:
                    raise RuntimeError(build.stdout[-3000:] + build.stderr[-3000:])
            auth.append(json.loads(subprocess.check_output(['php',str(seed)], cwd=dst,env=env,text=True)))
            log=dst/'server.log'; logs.append(log)
            with log.open('w') as out:
                procs.append(subprocess.Popen(['php','-d',f'curl.cainfo={cert}','-d',f'openssl.cafile={cert}','-S',f'127.0.0.1:{servers[idx].target}',str(router)],cwd=dst,env=env,stdout=out,stderr=out))
            Thread(target=servers[idx].serve_forever, daemon=True).start()
        time.sleep(.6)
        client_ctx=ssl.create_default_context(cafile=cert)
        def req(app, actor, method, path, payload=None, expected=200):
            s=servers[app]; session=auth[app][str(actor)]
            c=http.client.HTTPSConnection('127.0.0.1',s.server_port,context=client_ctx,timeout=15)
            headers={'Cookie':session['cookie'],'Accept':'application/json','X-CSRF-TOKEN':session['csrf'],'Content-Type':'application/json'}
            c.request(method,path,json.dumps(payload) if payload is not None else None,headers)
            result=c.getresponse(); body=result.read(); status=result.status; loc=result.getheader('Location'); c.close()
            assert status==expected,(app, actor, method,path,status,expected,body[:500])
            if status==302:
                return loc
            return json.loads(body) if body else None
        def link(c, actor, owner):
            start=req(0,actor,'POST',f'/business/identity/companies/{c}/social/requests',{'link_company':owner})
            proof=req(1,actor,'POST','/business/identity/proofs',{'company_id':c,'request_token':start['request_token']})
            activation=req(0,actor,'POST','/business/identity/social/confirm',{'proof_token':proof['proof_token']})
            ready=req(1,actor,'POST','/business/identity/activate',{'activation_token':activation['activation_token']})
            req(0,actor,'POST','/business/identity/social/ready',{'ready_token':ready['ready_token']})
        def open_company(c, actor):
            location=req(0,actor,'GET',f'/business/identity/companies/{c}/services/social/launch',expected=302)
            token=parse_qs(urlsplit(location).fragment)['token'][0]
            result=req(1,actor,'POST','/business/launch',{'token':token})
            assert result['destination']==f'/business/social/companies/{c}/drafts'
            return result['destination']
        req(0,2,'POST','/business/identity/companies/1/social/requests',{'link_company':True},403)
        link(1,1,True); link(2,1,True); link(1,2,False)
        a=open_company(1,1); b=open_company(2,1); open_company(1,2)
        req(1,1,'POST',a,{'content':'borrador A'},201)
        req(1,1,'POST',b,{'content':'borrador B'},201)
        assert [d['content'] for d in req(1,1,'GET',a)['drafts']['data']]==['borrador A','Borrador anterior']
        assert [d['content'] for d in req(1,1,'GET',b)['drafts']['data']]==['borrador B']
        assert [d['content'] for d in req(1,2,'GET',a)['drafts']['data']]==['borrador A','Borrador anterior']
        req(1,2,'GET',b,expected=403)
        if browser_mode:
            location=req(0,1,'GET','/business/identity/companies/2/services/social/launch',expected=302)
            browser_config=root/'browser.json'
            browser_config.write_text(json.dumps({'location':location,'drafts':origins[1]+b,'session':auth[1]['1']}))
            browser_config.chmod(0o600)
            subprocess.run([browser_node,str(Path(__file__).with_suffix('.mjs')),str(browser_config)],check=True)
        with sqlite3.connect(root/'central/database.sqlite') as db:
            db.execute('UPDATE subscriber_user SET active=0 WHERE subscriber_id=1 AND user_id=2')
        req(1,2,'GET',a,expected=403)
        req(1,1,'GET',a)
        with sqlite3.connect(root/'central/database.sqlite') as db:
            db.execute("UPDATE subscription_items SET status='cancelled' WHERE subscription_id=1")
        req(1,1,'GET',a,expected=403)
        req(0,1,'GET','/business/identity/companies/1/services/social/launch',expected=403)
        req(1,1,'GET',b)
        with sqlite3.connect(root/'central/database.sqlite') as db:
            db.execute("UPDATE subscription_items SET status='active' WHERE subscription_id=1")
        a=open_company(1,1)
        req(1,1,'GET',a)
        req(0,1,'DELETE','/business/identity/companies/1/social',{'whole_company':True})
        req(1,1,'GET',a,expected=403)
        req(1,2,'POST',a,{'content':'debe quedar bloqueado'},403)
        req(1,1,'GET',b)
        procs[0].terminate()
        procs[0].wait(timeout=5)
        req(1,1,'GET',b,expected=503)
        print('Piloto HTTP aprobado: vínculo de propietario y miembro, 2 empresas, borradores y revocación de sesiones.')
    except:
        for log in logs:
            print(log.read_text()[-2700:])
        raise
    finally:
        for p in procs: p.terminate()
        for p in procs: p.wait(timeout=5)
