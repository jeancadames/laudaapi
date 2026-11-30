"""Exercise two disposable Laravel servers and the CRM Business Identity pilot over loopback TLS."""
from pathlib import Path
from tempfile import TemporaryDirectory
from threading import Thread
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlsplit, parse_qs
import http.client, ssl, subprocess, os, json, time, socket, secrets, sqlite3, shutil

with_social = os.getenv('LAUDA_SOCIAL_CRM_PILOT') == '1'

base = Path(__file__).resolve().parents[3].parent
projects = [('laudaapi', 'central'), ('crmlaudaapi', 'crm'), ('poslaudaapi', 'pos')]
if with_social:
    projects.append(('sociallaudaapi', 'social'))
for project, _ in projects:
    if not (base / project / 'bootstrap/app.php').is_file():
        raise SystemExit(f'El piloto requiere acceso local al repositorio {project}.')

with TemporaryDirectory(prefix='crm-pilot-') as name:
    root = Path(name)
    cert, key = root/'cert.pem', root/'key.pem'
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-keyout',str(key),'-out',str(cert),'-subj','/CN=127.0.0.1','-addext','subjectAltName=IP:127.0.0.1'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=True)
    class Proxy(BaseHTTPRequestHandler):
        def log_message(self,*args): pass
        def forward(self):
            if getattr(self.server, 'managed_leads_unavailable', False) and self.path == '/api/integrations/social/managed-leads':
                self.send_error(503)
                return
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
    servers = [ThreadingHTTPServer(('127.0.0.1',0),Proxy) for _ in projects]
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
        $project = getenv('PILOT_APP');
        $central = $project === 'central';
        if ($central) {
            require getenv('PILOT_CENTRAL').'/tests/Support/BusinessIdentityApplication.php';
            \Tests\Support\BusinessIdentityApplication::registerSqliteFunctions();
            \Tests\Support\BusinessIdentityApplication::centralSchema();
        } else {
            if ($project === 'pos') {
                DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', static fn (...$values) => max($values));
            }
            $options = ['--force' => true];
            if ($project === 'pos') {
                $options['--path'] = collect(glob(database_path('migrations/*.php')))
                    ->filter(fn ($path) => basename($path) <= '2026_07_31_190000_create_proposal_email_multitenant_tables.php')
                    ->map(fn ($path) => 'database/migrations/'.basename($path))->values()->all();
            }
            if (Artisan::call('migrate', $options) !== 0) {
                throw new RuntimeException('Could not migrate the disposable schema.');
            }
        }
        if ($project === 'pos') {
            $owner = App\Models\User::factory()->create();
            DB::table('companies')->insert(['id' => 1, 'owner_id' => $owner->id, 'name' => 'POS piloto']);
            DB::table('branches')->insert(['id' => 1, 'company_id' => 1, 'name' => 'Sucursal piloto']);
            $company = App\Models\Company::findOrFail(1);
            $branch = App\Models\Branch::findOrFail(1);
            $setting = App\Models\ProposalEmailSetting::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'inbound_enabled' => true, 'auto_create_draft' => true]);
            App\Models\ProposalInboundAddress::create([
                'id' => 1, 'company_id' => $company->id, 'branch_id' => $branch->id, 'proposal_email_setting_id' => $setting->id,
                'purpose' => 'new_request', 'status' => 'verified', 'public_address' => 'propuestas@pilot.invalid', 'token_hash' => hash('sha256', 'synthetic'),
            ]);
            echo '{}';
            return;
        }
        foreach ([1, 2] as $id) {
            DB::table('users')->insert(['id' => $id, 'name' => "Actor $id", 'email' => "actor$id@pilot.invalid",
                'email_verified_at' => now(), 'password' => Hash::make('synthetic')] + ($central ? ['role' => 'subscriber'] : ['is_active' => true, 'onboarding_completed' => true, 'tenant_status' => 'active']));
        }
        if ($central) {
            DB::table('services')->insert(['id' => 1, 'title' => 'CRM', 'slug' => 'crm', 'service_key' => 'crm',
                'launch_mode' => 'external', 'external_url' => 'https://crm.laudaapi.com', 'launch_path' => '/launch', 'active' => true]);
            foreach ([1, 2] as $id) {
                DB::table('subscribers')->insert(['id' => $id, 'name' => "Subscriber $id", 'slug' => "subscriber-$id", 'active' => true]);
                DB::table('companies')->insert(['id' => $id, 'subscriber_id' => $id, 'name' => "Empresa $id", 'slug' => "empresa-$id", 'active' => true, 'owner_user_id' => 1]);
                DB::table('subscriber_user')->insert(['subscriber_id' => $id, 'user_id' => 1, 'role' => 'owner', 'active' => true]);
                DB::table('subscriptions')->insert(['id' => $id, 'subscriber_id' => $id, 'status' => 'active']);
                DB::table('subscription_items')->insert(['subscription_id' => $id, 'service_id' => 1, 'status' => 'active']);
            }
            DB::table('subscriber_user')->insert(['subscriber_id' => 1, 'user_id' => 2, 'role' => 'member', 'active' => true]);
            if (getenv('PILOT_WITH_SOCIAL')) {
                DB::table('services')->insert(['id' => 2, 'title' => 'Social', 'slug' => 'social', 'service_key' => 'social',
                    'launch_mode' => 'external', 'external_url' => 'https://social.laudaapi.com', 'launch_path' => '/launch', 'active' => true]);
                foreach ([1, 2] as $id) {
                    DB::table('subscription_items')->insert(['subscription_id' => $id, 'service_id' => 2, 'status' => 'active']);
                }
            }
        } elseif ($project === 'social') {
            foreach ([1, 2] as $id) {
                DB::table('social_companies')->insert(['id' => $id, 'name' => "Social Team $id"]);
                DB::table('social_company_memberships')->insert(['social_company_id' => $id, 'user_id' => 1, 'role' => 'owner']);
            }
        } else {
            foreach ([1, 2] as $id) {
                $team = App\Models\Team::create(['name' => 'CRM Team '.$id]);
                $team->members()->attach(1, ['role' => 'owner']);
                $customer = App\Models\CrmCustomer::create(['team_id' => $team->id, 'user_id' => 1, 'name' => 'Customer '.$id, 'customer_type' => 'business', 'status' => 'active', 'email' => "customer$id@pilot.invalid"]);
                App\Models\CrmOpportunity::create(['team_id' => $team->id, 'user_id' => 1, 'crm_customer_id' => $customer->id, 'title' => "Oportunidad $id", 'stage' => 'proposal', 'status' => 'open', 'priority' => 'medium', 'currency' => 'DOP']);
            }
            App\Models\Team::findOrFail(1)->members()->attach(2, ['role' => 'member']);
            DB::table('users')->update(['current_team_id' => 1]);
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
    shared=secrets.token_hex(32)
    social_secret=secrets.token_hex(32)
    try:
        for idx,(repo,kind) in enumerate(projects):
            src=base/repo; dst=root/kind; dst.mkdir()
            for part in ['vendor','app','config','routes','database','resources']:
                (dst/part).symlink_to(src/part,target_is_directory=True)
            for d in ['bootstrap/cache','storage/framework/views','storage/framework/cache/data','storage/framework/sessions','storage/logs','storage/app/private','storage/app/public','public']:
                (dst/d).mkdir(parents=True,exist_ok=True)
            for path in ['bootstrap/app.php','bootstrap/providers.php','composer.json']:
                (dst/path).write_bytes((src/path).read_bytes())
            if kind == 'crm':
                (dst/'database').unlink()
                (dst/'database').mkdir()
                for part in ['factories', 'seeders']:
                    (dst/'database'/part).symlink_to(src/'database'/part, target_is_directory=True)
                shutil.copytree(src/'database/migrations', dst/'database/migrations')
                migration = dst/'database/migrations/2026_07_04_150506_add_team_tenancy_to_crm_tables.php'
                text = migration.read_text()
                start = text.index('                DB::statement(')
                end = text.index('");', start) + 3
                # This historical UPDATE JOIN backfills preexisting rows. The isolated fixture starts empty.
                assert 'INNER JOIN users' in text[start:end]
                migration.write_text(text[:start] + "                if (DB::table($crmTable)->exists()) { throw new RuntimeException('The SQLite fixture must start empty.'); }" + text[end:])
            db=dst/'database.sqlite'; db.touch()
            env={**os.environ,'NO_PROXY':'127.0.0.1,localhost','no_proxy':'127.0.0.1,localhost','SSL_CERT_FILE':str(cert),'CURL_CA_BUNDLE':str(cert),'PILOT_APP':kind,'PILOT_CENTRAL':str(base/'laudaapi'),'APP_ENV':'local-integration','APP_DEBUG':'false','APP_URL':origins[idx],
                 'DB_CONNECTION':'sqlite','DB_URL':'','DB_DATABASE':str(db),'APP_KEY':'base64:'+('YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE='),
                 'APP_BASE_PATH':str(dst),'SESSION_DRIVER':'file','SESSION_COOKIE':f'pilot_{kind}','SESSION_SECURE_COOKIE':'true',
                 'QUEUE_CONNECTION':'sync','CACHE_STORE':'array','MAIL_MAILER':'array','LOG_CHANNEL':'stderr','BCRYPT_ROUNDS':'4',
                 'LAUDA_BUSINESS_IDENTITY_ENABLED':'true','LAUDA_BUSINESS_ISSUER':origins[0],'LAUDA_BUSINESS_CRM_URL':origins[1],
                 'LAUDA_BUSINESS_CRM_SECRET':shared,'LAUDA_BUSINESS_SECRET':social_secret if kind == 'social' else shared,'LAUDA_BUSINESS_CRM_PILOT_COMPANIES':'1,2',
                 'CRMLAUDAAPI_BASE_URL':origins[1],'POSLAUDAAPI_BASE_URL':origins[2],
                 'CRMLAUDAAPI_INTEGRATION_KEY':'pilot-key','POSLAUDAAPI_INTEGRATION_KEY':'pilot-key',
                 'CRMLAUDAAPI_INTEGRATION_SECRET':shared,'POSLAUDAAPI_INTEGRATION_SECRET':shared,
                 'CRMLAUDAAPI_PILOT_ADDRESSES':'{"1":1}'}
            if with_social:
                env.update(PILOT_WITH_SOCIAL='1', LAUDA_BUSINESS_SOCIAL_PILOT_COMPANIES='1,2',
                           LAUDA_BUSINESS_SOCIAL_SECRET=social_secret, LAUDA_BUSINESS_SOCIAL_URL=origins[3])
            for part,file in [('CONFIG','config'),('ROUTES','routes'),('EVENTS','events'),('PACKAGES','packages'),('SERVICES','services')]:
                env['APP_'+part+'_CACHE']=str(dst/'bootstrap/cache'/f'{file}.php')
            if kind == 'pos':
                pos_env=env
            seeded = subprocess.run(['php',str(seed)], cwd=dst,env=env,text=True,capture_output=True,timeout=180)
            try:
                auth.append(json.loads(seeded.stdout))
            except json.JSONDecodeError:
                raise RuntimeError(f'{kind}: {seeded.stdout.strip()[:450]}') from None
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
        def link(c, actor, owner, peer='crm', app=1):
            start=req(0,actor,'POST',f'/business/identity/companies/{c}/{peer}/requests',{'link_company':owner})
            proof=req(app,actor,'POST','/business/identity/proofs',{'company_id':c,'request_token':start['request_token']})
            activation=req(0,actor,'POST',f'/business/identity/{peer}/confirm',{'proof_token':proof['proof_token']})
            ready=req(app,actor,'POST','/business/identity/activate',{'activation_token':activation['activation_token']})
            req(0,actor,'POST',f'/business/identity/{peer}/ready',{'ready_token':ready['ready_token']})
        def open_company(c, actor):
            location=req(0,actor,'GET',f'/business/identity/companies/{c}/services/crm/launch',expected=302)
            token=parse_qs(urlsplit(location).fragment)['token'][0]
            result=req(1,actor,'POST','/business/launch',{'token':token})
            assert result['destination'] == '/dashboard'
        req(0,2,'POST','/business/identity/companies/1/crm/requests',{'link_company':True},403)
        link(1,1,True); link(2,1,True); link(1,2,False)
        open_company(1,1); open_company(1,2)
        req(1,1,'POST','/opportunities/2/request-proposal',expected=404)
        req(1,1,'POST','/opportunities/1/request-proposal',expected=302)
        req(1,1,'POST','/opportunities/1/request-proposal',expected=302)
        with sqlite3.connect(root/'pos/database.sqlite') as db:
            rows=db.execute('SELECT id, company_id, branch_id FROM proposal_requests').fetchall()
            assert len(rows) == 1 and rows[0][1] and rows[0][2],rows
            proposal_id=rows[0][0]
        event=root/'event.php'
        event.write_text(r'''<?php
            require getcwd().'/vendor/autoload.php';
            $app = require getcwd().'/bootstrap/app.php';
            $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $draft = App\Models\ProposalDraft::firstOrFail();
            $event = App\Models\ProposalEmailEvent::create([
                'proposal_draft_id' => $draft->id, 'proposal_request_id' => $draft->proposal_request_id,
                'direction' => 'outbound', 'event_type' => 'proposal_sent', 'status' => 'sent',
                'provider' => 'array', 'from_email' => 'pos@pilot.invalid', 'to_email' => 'customer1@pilot.invalid',
                'subject' => 'Propuesta piloto', 'body_text' => 'Propuesta de prueba', 'occurred_at' => now(),
            ]);
            $sync = app(App\Services\Integrations\Crm\CrmProposalEventSyncService::class);
            $sync->notifyProposalSent($draft, $event);
            $sync->notifyProposalSent($draft, $event);
        ''')
        subprocess.run(['php','-d',f'curl.cainfo={cert}','-d',f'openssl.cafile={cert}',str(event)],cwd=root/'pos',env=pos_env,check=True)
        with sqlite3.connect(root/'crm/database.sqlite') as db:
            sent=db.execute("SELECT team_id, crm_opportunity_id, json_extract(payload, '$.pos_response.proposal_request_id') FROM crm_integration_events WHERE source_app='crmlaudaapi'").fetchall()
            returned=db.execute("SELECT team_id, crm_opportunity_id FROM crm_integration_events WHERE source_app='poslaudaapi'").fetchall()
            assert sent==[(1,1,proposal_id)] and returned==[(1,1)], (sent,returned)
            assert db.execute("SELECT count(*) FROM crm_activities WHERE team_id=1 AND title='Propuesta enviada por POS'").fetchone()==(1,)
        if with_social:
            for company_id in (1, 2):
                link(company_id,1,True,'social',3)
                location=req(0,1,'GET',f'/business/identity/companies/{company_id}/services/social/launch',expected=302)
                token=parse_qs(urlsplit(location).fragment)['token'][0]
                req(3,1,'POST','/business/launch',{'token':token})
            a='/business/social/companies/1/leads'
            b='/business/social/companies/2/leads'
            assert req(3,1,'POST',a,{},422)['errors']['name'] == ['Escribe el nombre del lead.']
            first=req(3,1,'POST',a,{'name':'Lead Social A','email':'a@example.invalid'},201)['id']
            second=req(3,1,'POST',b,{'name':'Lead Social B'},201)['id']
            listed=req(3,1,'GET',a)
            assert listed['hub_url'] == origins[0]+'/app'
            assert listed['connect_url'] == origins[0]+'/business/identity?company=1'
            assert req(3,1,'GET',b)['connect_url'].endswith('?company=2')
            assert listed['leads']['data'][0]['crm_status'] == 'pending'
            req(3,1,'POST',f'{b}/{first}/send',expected=404)
            receipt=req(3,1,'POST',f'{a}/{first}/send')
            assert receipt['crm_status']=='sent' and receipt['crm_lead_id'] and receipt['crm_url'].startswith(origins[0]+'/business/identity/companies/1/'),receipt
            location=req(0,1,'GET',urlsplit(receipt['crm_url']).path+'?'+urlsplit(receipt['crm_url']).query,expected=302)
            token=parse_qs(urlsplit(location).fragment)['token'][0]
            assert req(1,1,'POST','/business/launch',{'token':token})['destination']==f"/leads/{receipt['crm_lead_id']}"
            with sqlite3.connect(root/'social/database.sqlite') as db:
                db.execute('UPDATE social_company_leads SET crm_lead_id=NULL, crm_url=NULL WHERE id=?', (first,))
            retried=req(3,1,'POST',f'{a}/{first}/send')
            assert receipt['crm_lead_id']==retried['crm_lead_id']
            servers[1].managed_leads_unavailable = True
            unavailable=req(3,1,'POST',f'{b}/{second}/send',expected=409)
            servers[1].managed_leads_unavailable = False
            assert unavailable['crm_status']=='unavailable' and not unavailable['crm_lead_id']
            with sqlite3.connect(root/'social/database.sqlite') as db:
                db.execute("UPDATE social_company_leads SET crm_status=NULL, crm_error='CRM rechazó este lead.' WHERE id=?", (second,))
            assert req(3,1,'GET',b)['leads']['data'][0]['crm_status']=='rejected'
            with sqlite3.connect(root/'central/database.sqlite') as db:
                db.execute("UPDATE subscription_items SET status='canceled' WHERE subscription_id=2 AND service_id=1")
            rejected=req(3,1,'POST',f'{b}/{second}/send',expected=409)
            assert rejected['crm_status']=='rejected' and not rejected['crm_lead_id']
            with sqlite3.connect(root/'central/database.sqlite') as db:
                db.execute("UPDATE subscription_items SET status='active' WHERE subscription_id=2 AND service_id=1")
            req(0,1,'DELETE','/business/identity/companies/2/crm',{'whole_company':True})
            blocked=req(3,1,'POST',f'{b}/{second}/send',expected=409)
            assert blocked['crm_status']=='needs_link' and blocked['crm_error'] and not blocked['crm_lead_id']
            link(2,1,True)
            req(3,1,'POST',f'{b}/{second}/send')
            assert req(3,1,'GET',b)['leads']['data'][0]['crm_lead_id']
            with sqlite3.connect(root/'crm/database.sqlite') as db:
                assert db.execute("SELECT team_id,name FROM crm_leads WHERE source_app='sociallaudaapi_business' ORDER BY team_id").fetchall()==[(1,'Lead Social A'),(2,'Lead Social B')]
            with sqlite3.connect(root/'crm/database.sqlite') as db:
                db.execute('UPDATE crm_leads SET deleted_at=CURRENT_TIMESTAMP WHERE id=?', (receipt['crm_lead_id'],))
            with sqlite3.connect(root/'social/database.sqlite') as db:
                db.execute('UPDATE social_company_leads SET crm_lead_id=NULL, crm_url=NULL WHERE id=?', (first,))
            deleted=req(3,1,'POST',f'{a}/{first}/send',expected=409)
            assert deleted['crm_status']=='deleted_in_crm' and not deleted['crm_url'],deleted
            assert req(3,1,'GET',a)['leads']['data'][0]['crm_status']=='deleted_in_crm'
            with sqlite3.connect(root/'crm/database.sqlite') as db:
                assert db.execute("SELECT COUNT(*) FROM crm_leads WHERE source_app='sociallaudaapi_business' AND team_id=1").fetchone()==(1,)
            print('Social → CRM HTTP aprobado: dos empresas, entrega, reintento tras pérdida del acuse, vínculo revocado y lead eliminado sin duplicados.')
        with sqlite3.connect(root/'central/database.sqlite') as db:
            db.execute('UPDATE subscriber_user SET active=0 WHERE subscriber_id=1 AND user_id=2')
        req(1,2,'POST','/opportunities/1/request-proposal',expected=403)
        req(0,1,'DELETE','/business/identity/companies/1/crm',{'whole_company':True})
        req(1,1,'POST','/opportunities/1/request-proposal',expected=403)
        open_company(2,1)
        req(1,1,'POST','/opportunities/1/request-proposal',expected=404)
        print('CRM HTTP aprobado: Hub, dos equipos, borrador POS, retorno de evento, idempotencia y revocación.')
    except:
        for log in logs:
            print(log.read_text()[-2700:])
        raise
    finally:
        for p in procs: p.terminate()
        for p in procs: p.wait(timeout=5)
