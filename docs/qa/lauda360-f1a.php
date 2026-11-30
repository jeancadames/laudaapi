<?php

declare(strict_types=1);

use App\Models\DiagnosisAssessment;
use App\Models\User;
use App\Services\Diagnosis\DiagnosisDraftRevision;
use App\Services\Diagnosis\Lauda360ScoringService;
use App\Services\Subscribers\PortalCompanySelection;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Bus, DB, Event, Http, Mail, Notification, Queue, Schema};
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

const MIG = '2026_11_29_230000_allow_multiple_companies_per_subscriber';
const F2_MIG = '2026_11_30_000001_add_adoption_context_to_diagnosis_assessments';
const UUID_DEV = '59fbd6ae-a5d5-11ee-9572-227890cb77b1';
const DOCS = ['diagnosis_expanded_reports','diagnosis_detailed_roadmaps','transformation_implementation_plans'];
const TABLES = ['audit_logs','diagnosis_access_requests','diagnosis_assessments','contact_requests','companies','subscriber_user','subscribers','users'];

function check($ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
function fileQA(string $name): string { return getenv('QA_DIR').'/'.$name; }
function saveQA(string $name, mixed $value): void {
    $tmp = fileQA($name.'.'.getmypid().'.tmp');
    check(file_put_contents($tmp, json_encode($value, JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)) !== false && rename($tmp,fileQA($name)), 'Guardar '.$name);
}
function readQA(string $name): array { return json_decode(file_get_contents(fileQA($name)),true,512,JSON_THROW_ON_ERROR); }
function recordId(string $table, int $id): void {
    check(in_array($table,TABLES,true) && $id>0,'Tabla o ID inesperado');
    check(file_put_contents(fileQA('ids.jsonl'),json_encode([$table,$id]).PHP_EOL,FILE_APPEND|LOCK_EX)!==false,'No se pudo registrar ID');
}
function digest(string $table, array $columns=['*']): array {
    $hash=hash_init('sha256'); $count=0;
    foreach(DB::table($table)->select($columns)->orderBy('id')->lazyById(250) as $row) {
        hash_update($hash,serialize((array)$row)); ++$count;
    }
    return [$count,hash_final($hash)];
}
function snapshot(): array {
    return DB::transaction(function () {
        $state=['indexes'=>Schema::getIndexes('companies'),'foreign'=>Schema::getForeignKeys('companies')];
        foreach(['companies','diagnosis_assessments',...DOCS] as $t) $state['data'][$t]=digest($t);
        return $state;
    });
}
function indexes(array $state, bool $before): void {
    $unique=[];$ordinary=false;
    foreach($state['indexes'] as $ix) {
        if ($ix['columns']===['subscriber_id'] && $ix['unique']) $unique[]=$ix;
        if ($ix['name']==='companies_subscriber_id_index') {
            check(!$ix['unique'] && $ix['columns']===['subscriber_id'],'Índice ordinario incompatible');
            $ordinary=true;
        }
    }
    check($ordinary && count($unique)===($before?1:0),'Estructura de índices inesperada');
    check(collect($state['foreign'])->contains(fn($fk)=>$fk['columns']===['subscriber_id'] && $fk['foreign_table']==='subscribers' && $fk['foreign_columns']===['id']), 'FK de suscriptor ausente');
}
function backup(): void {
    $state=snapshot(); indexes($state,true);
    check(!DB::table('migrations')->where('migration',MIG)->exists(),'La migración ya está registrada');
    check(!DB::table('companies as c')->leftJoin('subscribers as s','s.id','=','c.subscriber_id')->whereNotNull('c.subscriber_id')->whereNull('s.id')->exists(),'Empresas sin suscriptor válido');
    $state['backup_sha256']=backupTable('companies',$state['data']['companies']);
    saveQA('before.json',$state);
}
function backupTable(string $table, array $expected): string {
    check(in_array($table,['companies','diagnosis_assessments'],true),'Tabla de respaldo inválida');
    check(!file_exists(fileQA($table.'.sql')),'Usar un directorio nuevo para el respaldo');
    $pdo=DB::connection()->getPdo();
    $tmp=fileQA($table.'.sql.partial');
    $fh=fopen($tmp,'xb'); check($fh!==false,'Respaldo previo existente');
    $write=static function(string $line) use ($fh) {check(fwrite($fh,$line)===strlen($line),'Respaldo incompleto');};
    DB::transaction(function () use ($write,$pdo,$table,$expected) {
        $cols=collect(Schema::getColumns($table))->reject(fn($c)=>!empty($c['generation']))->pluck('name')->all();
        $names=implode(',',array_map(fn($c)=>DB::connection()->getQueryGrammar()->wrap($c),$cols));
        $ddl=(array)DB::selectOne("SHOW CREATE TABLE `$table`");
        $settings=DB::selectOne('SELECT @@session.sql_mode mode, @@session.time_zone tz, @@character_set_connection charset');
        check($settings->charset==='utf8mb4','Se requiere utf8mb4 para respaldo lógico');
        $write("SET NAMES utf8mb4;\nSET SESSION sql_mode=".$pdo->quote($settings->mode).";\nSET SESSION time_zone=".$pdo->quote($settings->tz).";\n".$ddl['Create Table'].";\n");
        // Los ciclos históricos pueden referenciar un sucesor con ID mayor.
        if ($table==='diagnosis_assessments') $write("SET @qa_old_fk=@@SESSION.foreign_key_checks; SET SESSION foreign_key_checks=0; START TRANSACTION;\n");
        foreach(DB::table($table)->select($cols)->lazyById(250) as $row) {
            $values=array_map(fn($v)=>$v===null?'NULL':$pdo->quote((string)$v),array_values((array)$row));
            $write("INSERT INTO `$table` ($names) VALUES (".implode(',',$values).");\n");
        }
        if ($table==='diagnosis_assessments') $write("COMMIT; SET SESSION foreign_key_checks=@qa_old_fk;\n");
        check(digest($table)===$expected,'La tabla cambió durante el respaldo');
    });
    check(fflush($fh) && fclose($fh) && rename($tmp,fileQA($table.'.sql')),'Cierre del respaldo');
    return hash_file('sha256',fileQA($table.'.sql'));
}

function phaseTwoState(): array {
    $table = 'diagnosis_assessments';
    $count = DB::table('migrations')->where('migration',F2_MIG)->count();
    $schema = Schema::getColumns($table);
    $names = array_column($schema,'name');
    $column = collect($schema)->firstWhere('name','adoption_context');
    check($count === ($column ? 1 : 0),'Estado parcial de F2: revisar columna y registro de migración');
    if ($column) check($column['type_name']==='json' && $column['nullable'],'Columna F2 incompatible');
    $legacy = array_values(array_diff($names,['adoption_context']));
    return ['applied'=>(bool)$count,'schema'=>$schema,'indexes'=>Schema::getIndexes($table),'foreign'=>Schema::getForeignKeys($table),
        'historical_rows'=>digest($table,$legacy),'all_rows'=>digest($table),
        'saved_contexts'=>$column ? DB::table($table)->whereNotNull('adoption_context')->count() : 0,
        'documents'=>array_map('digest',DOCS)];
}
function verifyPhaseTwoBackup(): array {
    $baseline = readQA('f2-before.json');
    check(hash_file('sha256',fileQA('diagnosis_assessments.sql'))===$baseline['sha256'],'Respaldo incompleto o alterado');
    $current = DB::transaction(fn()=>phaseTwoState());
    foreach (['historical_rows','saved_contexts','indexes','foreign','documents'] as $key) {
        check($current[$key]===$baseline[$key],"Cambió $key desde la inspección; revisar actividad concurrente");
    }
    if ($baseline['applied'] || !$current['applied']) {
        check($current['all_rows']===$baseline['all_rows'] && $current['schema']===$baseline['schema'],'Cambios de estructura o contenido desde el respaldo');
    } else {
        $legacy = array_values(array_filter($current['schema'],fn($c)=>$c['name']!=='adoption_context'));
        check($legacy===$baseline['schema'],'Estructura histórica diferente');
    }
    return $current;
}
function post(): void {
    $before=readQA('before.json'); $now=snapshot(); indexes($now,false);
    check(DB::table('migrations')->where('migration',MIG)->count()===1,'Migración pendiente o duplicada');
    $expected=array_values(array_filter($before['indexes'],fn($i)=>!($i['unique'] && $i['columns']===['subscriber_id'])));
    check($now['indexes']===$expected && $now['foreign']===$before['foreign'] && $now['data']===$before['data'],'Diferencia en índices, FK o datos');
    saveQA('after.json',$now);
}
function fixture(string $table,array $data): int {
    $id=DB::table($table)->insertGetId($data); recordId($table,$id); return $id;
}
function setup(): void {
    check(!file_exists(fileQA('run.json')) && !file_exists(fileQA('ids.jsonl')),'Usar un directorio nuevo');
    $tag='QA_LAUDA360_F1_'.bin2hex(random_bytes(10));
    saveQA('run.json',['tag'=>$tag]);
    DB::transaction(function () use ($tag) {
        $user=fixture('users',['name'=>$tag,'email'=>$tag.'@qa.invalid','password'=>password_hash(Str::random(48),PASSWORD_DEFAULT),'role'=>'subscriber','email_verified_at'=>now(),'must_change_password'=>false,'password_changed_at'=>now()]);
        $sub=fixture('subscribers',['name'=>$tag,'slug'=>strtolower($tag),'active'=>1]);
        fixture('subscriber_user',['subscriber_id'=>$sub,'user_id'=>$user,'role'=>'owner','active'=>1]);
        $companies=[];
        foreach(['a','b'] as $suffix) $companies[]=fixture('companies',['name'=>$tag.$suffix,'slug'=>strtolower($tag.$suffix),'subscriber_id'=>$sub,'owner_user_id'=>$user,'active'=>1]);
        saveQA('run.json',compact('tag','user','sub','companies'));
    });
}
function worker(string $action,int $slot): void {
    $f=readQA('run.json');
    $user=User::whereKey($f['user'])->where('name',$f['tag'])->sole();
    $company=$f['companies'][$action==='sister'?1:0];
    check(DB::table('companies')->where('id',$company)->where('owner_user_id',$user->id)->where('subscriber_id',$f['sub'])->exists(),'Empresa QA inválida');
    Event::listen('eloquent.created: *',function($event,$models){recordId($models[0]->getTable(),(int)$models[0]->getKey());});
    $session=app('session')->driver(); $session->start();
    $session->put(PortalCompanySelection::sessionKey($user),$company);
    $session->put(Auth::guard('web')->getName(),$user->id);
    $token=$session->token(); $session->save();
    $key=$session->getName(); $enc=app('encrypter');
    $cookie=$enc->encrypt(CookieValuePrefix::create($key,$enc->getKey()).$session->getId(),false);
    $method='POST'; $body=['company_id'=>$company]; $url=route('app.diagnosis.request',[],false);
    if ($action!=='start') {
        $cycle=DiagnosisAssessment::where('organization_id',$f['companies'][0])->where('user_id',$user->id)->sole();
        $answers=array_fill_keys(app(Lauda360ScoringService::class)->allQuestionIds(),5);
        check(count($answers)===51,'Metodología inesperada');
        $body=['answers'=>$answers,'notes'=>['STR-01'=>'QA sintética'],'current_step'=>2,'business_activity_type'=>'services','business_sector'=>'professional_services','customer_market'=>'b2b','sales_channels'=>['quotations'],'business_activity_description'=>'Servicios profesionales declarados para QA sintética.',
            'expected_revision'=>app(DiagnosisDraftRevision::class)->forAssessment($cycle)];
        if ($action==='draft') saveQA('draft.json',$body);
        if ($action==='stale') $body=readQA('draft.json');
        if ($action==='submit' && $slot===1) saveQA('submission.json',$body);
        if ($action==='replay') $body=readQA('submission.json');
        $method=in_array($action,['draft','stale'],true)?'PATCH':'POST';
        $url=route($method==='PATCH'?'diagnosis.update':'diagnosis.submit',$cycle,false);
    }
    $connection=(int)DB::selectOne('SELECT CONNECTION_ID() id')->id;
    if (in_array($action,['start','submit'],true)) {
        saveQA("$action-$slot.ready",['connection'=>$connection,'pid'=>getmypid()]);
        $deadline=microtime(true)+30;
        while(!file_exists(fileQA("$action.go"))) {check(microtime(true)<$deadline,'Timeout barrera');usleep(10000);}
    }
    $request=Request::create($url,$method,$body,[$key=>$cookie],[],['HTTP_ACCEPT'=>'application/json','HTTP_X_CSRF_TOKEN'=>$token]);
    $kernel=app(Illuminate\Contracts\Http\Kernel::class);
    $response=$kernel->handle($request); $kernel->terminate($request,$response);
    $code=$response->getStatusCode(); $expected=match($action){'sister'=>403,'stale'=>422,default=>302};
    saveQA("$action-$slot.json",['connection'=>$connection,'pid'=>getmypid(),'status'=>$code,'location'=>$response->headers->get('Location')]);
    check($code===$expected,"HTTP $action esperado $expected, recibido $code");
    if ($action==='stale') check(isset(json_decode($response->getContent(),true)['errors']['expected_revision']),'Rechazo distinto a revisión obsoleta');
}
function batch(string $action,bool $parallel=false): void {
    $processes=[];
    try {
        foreach(range(1,$parallel?2:1) as $slot) {
            $p=new Process([PHP_BINARY,__FILE__,'worker',$action,(string)$slot]); $p->setTimeout(90); $p->start(); $processes[]=$p;
        }
        if ($parallel) {
            $deadline=microtime(true)+35;
            while(!file_exists(fileQA("$action-1.ready")) || !file_exists(fileQA("$action-2.ready"))) {
                foreach($processes as $p) check($p->isRunning(),'Worker finalizó antes de la barrera: '.$p->getErrorOutput());
                check(microtime(true)<$deadline,'Timeout coordinador');usleep(10000);
            }
            check(readQA("$action-1.ready")['connection']!==readQA("$action-2.ready")['connection'],'Conexiones compartidas');
            saveQA("$action.go",['time'=>microtime(true)]);
        }
        foreach($processes as $p) check($p->wait()===0,'Worker '.$action.': '.$p->getErrorOutput());
    } finally {foreach($processes as $p) if($p->isRunning()) $p->stop(5);}
}
function scenario(): void {
    setup(); $f=readQA('run.json');
    batch('start',true);
    $query=DiagnosisAssessment::whereIn('organization_id',$f['companies']);
    $cycle=$query->sole(); check((int)$cycle->organization_id===$f['companies'][0] && (int)$cycle->user_id===$f['user'],'Titularidad inicial');
    foreach([1,2] as $i) check(parse_url(readQA("start-$i.json")['location'],PHP_URL_PATH)===route('diagnosis.show',$cycle,false),'Redirección de inicio');
    batch('draft'); $saved=$cycle->fresh()->getAttributes(); batch('stale'); batch('sister');
    check($saved===$cycle->fresh()->getAttributes(),'Mutación tras rechazo');
    batch('submit',true);
    foreach([1,2] as $i) check(parse_url(readQA("submit-$i.json")['location'],PHP_URL_PATH)===route('diagnosis.show',$cycle,false),'Redirección de publicación');
    $published=$cycle->fresh()->getAttributes(); batch('replay');
    $cycle=$query->sole();
    check($cycle->getAttributes()===$published && $cycle->status==='reviewed' && $cycle->published_at && (int)$cycle->maturity_score===100,'Resultado o replay incorrecto');
    check(DB::table('diagnosis_access_requests')->where('user_id',$f['user'])->count()===1,'Solicitudes duplicadas');
    check(DB::table('audit_logs')->where('event','diagnosis_result_published')->where('model_type',DiagnosisAssessment::class)->where('model_id',$cycle->id)->count()===1,'Publicación duplicada o ausente');
    foreach(DOCS as $t) check(!DB::table($t)->where('diagnosis_assessment_id',$cycle->id)->exists(),'Documento prematuro '.$t);
    saveQA('scenario.json',['result'=>'PASS','assessment'=>$cycle->id,'score'=>$cycle->maturity_score,'publication_events'=>1,'derived'=>0]);
}
function cleanup(): void {
    $run=readQA('run.json');
    if (!is_file(fileQA('ids.jsonl'))) return;
    $ids=[];
    foreach(file(fileQA('ids.jsonl'),FILE_IGNORE_NEW_LINES) as $line) {
        [$table,$id]=json_decode($line,true,512,JSON_THROW_ON_ERROR);
        check(in_array($table,TABLES,true) && is_int($id) && $id>0,'Manifiesto inválido');
        $ids[$table][$id]=$id;
    }
    $deleted=DB::transaction(function () use ($ids,$run) {
        $deleted=[];
        foreach(TABLES as $table) foreach($ids[$table]??[] as $id) {
            $q=DB::table($table)->where('id',$id);
            $r=$q->lockForUpdate()->first();
            if (!$r) continue; // Un intento transaccional pudo revertirse.
            $owned=match($table) {
                'users','subscribers'=>$r->name===$run['tag'],
                'companies'=>in_array($id,$run['companies'],true) && (int)$r->subscriber_id===$run['sub'],
                'subscriber_user'=>(int)$r->user_id===$run['user'] && (int)$r->subscriber_id===$run['sub'],
                'contact_requests'=>strtolower($r->email)===strtolower($run['tag'].'@qa.invalid'),
                'diagnosis_assessments'=>(int)$r->user_id===$run['user'] && in_array((int)$r->organization_id,$run['companies'],true),
                default=>(int)$r->user_id===$run['user'],
            };
            check($owned,"Titularidad no verificada: $table #$id");
            // Evitar incluso efectos implícitos CASCADE / SET NULL fuera del manifiesto.
            $refs=DB::select('SELECT TABLE_SCHEMA s,TABLE_NAME t,COLUMN_NAME c, REFERENCED_COLUMN_NAME parent_col FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?',[$table]);
            foreach($refs as $ref) {
                check($ref->s==='laudaapi_dev','Referencia entre esquemas: revisión manual');
                $v=$r->{$ref->parent_col};
                if($v!==null) check(!DB::table($ref->t)->where($ref->c,$v)->lockForUpdate()->first(),"Referencia pendiente: $ref->t.$ref->c a $table #$id");
            }
            check($q->delete()===1,"DELETE exacto: $table #$id"); $deleted[$table][]=$id;
        }
        return $deleted;
    });
    if ($deleted || !file_exists(fileQA('deleted.json'))) saveQA('deleted.json',$deleted);
    foreach($ids as $t=>$keys) check(!DB::table($t)->whereIntegerInRaw('id',$keys)->exists(),"Quedan fixtures: $t");
}
umask(0077);
try {
    check(PHP_SAPI==='cli','Se requiere PHP CLI');
    $root=dirname(__DIR__,2); $dir=getenv('QA_DIR'); $mode=$argv[1]??'';
    check(realpath($root)==='/home/laudaerp/laravel/laudaapi','Proyecto incorrecto');
    check($dir && realpath($dir)===$dir && is_dir($dir) && (fileperms($dir)&0077)===0,'QA_DIR debe ser absoluto, privado y existente');
    require $root.'/vendor/autoload.php';
    $app=require $root.'/bootstrap/app.php';
    $app->booting(function () use ($mode) {
        check(app()->environment('local') && config('app.env')==='local' && config('database.default')==='mysql','APP_ENV/driver incorrectos');
        $db=DB::connection();
        check(!$db->getConfig('read') && !$db->getConfig('write') && $db->getDatabaseName()==='laudaapi_dev','Conexión DEV única requerida');
        $info=$db->selectOne('SELECT DATABASE() db, @@hostname host, @@server_uuid uuid, VERSION() version, @@session.transaction_isolation isolation_level, CONNECTION_ID() connection_id');
        check($info->db==='laudaapi_dev' && $info->uuid===UUID_DEV && $info->isolation_level==='REPEATABLE-READ','Identidad/aislamiento incorrectos');
        if (str_starts_with($mode,'f2-') || str_starts_with($mode,'f3-')) check(preg_match('/^8\.0\.46(?:-|$)/',$info->version)===1,'Versión MySQL DEV inesperada');
        foreach([...TABLES,...DOCS,'migrations'] as $t) {
            check($db->selectOne('SELECT ENGINE engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t])?->engine==='InnoDB',"Motor inesperado: $t");
        }
        check(!DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA','laudaapi_dev')
            ->whereIn('EVENT_OBJECT_TABLE',[...TABLES,'migrations'])->exists(),'Hay triggers en las tablas afectadas; revisar sus efectos antes de utilizar este escenario');
        if($mode!=='worker') echo json_encode(['env'=>'local','driver'=>'mysql','engine'=>'InnoDB','server'=>$info]).PHP_EOL;
        Event::listen(ConnectionEstablished::class,fn($e)=>check($e->connection===$db,'Otra conexión no autorizada'));
        $db->setReconnector(fn()=>throw new RuntimeException('Reconexión cancelada; repetir verificación de identidad'));
        config(['session.driver'=>'array','cache.default'=>'array','queue.default'=>'sync','mail.default'=>'array','broadcasting.default'=>'null','telescope.enabled'=>false,'pulse.enabled'=>false,'nightwatch.enabled'=>false]);
        Mail::fake(); Notification::fake(); Queue::fake(); Bus::fake(); Http::preventStrayRequests();
        if($mode==='worker') {
            $db->beforeExecuting(function ($sql,$bindings) {
                if(preg_match('/^\s*(select|savepoint|release savepoint|rollback to savepoint)\b/i',$sql)) return;
                if(preg_match('/^insert into `(diagnosis_assessments|diagnosis_access_requests|audit_logs|contact_requests)` /i',$sql)) return;
                if(preg_match('/^update `(diagnosis_assessments|diagnosis_access_requests|contact_requests)` set .* where `id` = \?$/is',$sql,$m)) {
                    $needle=json_encode([$m[1],(int)end($bindings)]);
                    check(in_array($needle,file(fileQA('ids.jsonl'),FILE_IGNORE_NEW_LINES),true),'Actualización fuera del manifiesto'); return;
                }
                throw new RuntimeException('SQL de escritura fuera del alcance QA');
            });
        }
    });
    $app->make(Kernel::class)->bootstrap();
    $artisan=app(Kernel::class);
    switch($mode) {
        case 'f3-pre':
            check(!file_exists(fileQA('f3-before.json')),'Utilizar un directorio nuevo');
            $state = DB::transaction(fn()=>phaseTwoState());
            check($state['applied'],'Fase 2A pendiente');
            saveQA('f3-before.json',$state);
            break;
        case 'f3-post':
            $before = readQA('f3-before.json');
            $after = DB::transaction(fn()=>phaseTwoState());
            check($after===$before,'Cambios desde el control previo: revisar actividad concurrente');
            saveQA('f3-after.json',$after);
            break;
        case 'f2-pre':
            check(DB::table('migrations')->where('migration',MIG)->count()===1,'Fase 1A pendiente');
            $state = DB::transaction(fn()=>phaseTwoState());
            echo 'Migración '.F2_MIG.': '.($state['applied']?'ya aplicada':'pendiente').PHP_EOL;
            echo 'Columnas: '.implode(', ',array_column($state['schema'],'name')).PHP_EOL;
            $state['sha256'] = backupTable('diagnosis_assessments',$state['all_rows']);
            saveQA('f2-before.json',$state);
            break;
        case 'f2-post':
            $state = verifyPhaseTwoBackup();
            check($state['applied'],'Migración F2 pendiente');
            saveQA('f2-after.json',$state);
            break;
        case 'f2-migrate':
            verifyPhaseTwoBackup();
            $migration = F2_MIG;
            check(DB::table('migrations')->where('migration',MIG)->count()===1,'Fase 1A pendiente');
            $applied = DB::table('migrations')->where('migration',$migration)->exists();
            check($applied === Schema::hasColumn('diagnosis_assessments','adoption_context'),'Estado parcial de la migración; requiere revisión');
            if (!$applied) {
                check($artisan->call('migrate',['--database'=>'mysql','--path'=>'database/migrations/'.$migration.'.php','--force'=>true])===0,'Migración F2 fallida');
            }
            $column = DB::selectOne("SELECT DATA_TYPE kind, IS_NULLABLE nullable_flag FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='diagnosis_assessments' AND COLUMN_NAME='adoption_context'");
            check($column?->kind==='json' && $column->nullable_flag==='YES' && DB::table('migrations')->where('migration',$migration)->count()===1,'Columna o registro de migración inesperados');
            break;
        case 'pre':
            check($artisan->call('migrate:status')===0,'migrate:status'); echo $artisan->output();
            indexes($s=snapshot(),true);saveQA('inspection.json',$s);break;
        case 'backup': backup();break;
        case 'migrate':
            $s=readQA('before.json'); check(hash_file('sha256',fileQA('companies.sql'))===$s['backup_sha256'],'Checksum de respaldo');
            $now=snapshot(); foreach($now as $k=>$v) check($s[$k]===$v,'Cambios posteriores al respaldo');
            indexes($now,true);
            check(!DB::table('migrations')->where('migration',MIG)->exists(),'Migración ya registrada');
            check($artisan->call('migrate',['--database'=>'mysql','--path'=>'database/migrations/'.MIG.'.php','--force'=>true])===0,'Migración fallida'); echo $artisan->output(); break;
        case 'post': post();break;
        case 'qa':
            post();
            check(!file_exists(fileQA('run.json')),'Este directorio ya se utilizó para QA');
            try {scenario();} finally {if(file_exists(fileQA('run.json'))) cleanup();}
            post();break;
        case 'cleanup': cleanup();post();break;
        case 'worker':
            check(in_array($argv[2]??'',['start','draft','stale','sister','submit','replay'],true),'Worker inválido');
            worker($argv[2],(int)$argv[3]);break;
        default: throw new RuntimeException('Modo desconocido');
    }
    echo "PASS $mode\n";
} catch (Throwable $e) {
    // Evitar incluir bindings o credenciales de excepciones SQL en el informe.
    $detail=$e instanceof RuntimeException && get_class($e)===RuntimeException::class ? $e->getMessage() : get_class($e).' en '.basename($e->getFile()).':'.$e->getLine();
    fwrite(STDERR,"FAIL ".($mode??'')." — $detail\n");exit(1);
}
