<?php

namespace Tests\Feature\Diagnosis;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Company;
use App\Models\CompanyTaxProfile;
use App\Models\ContactRequest;
use App\Models\DiagnosisAccessRequest;
use App\Models\DiagnosisAssessment;
use App\Models\DiagnosisDetailedRoadmap;
use App\Models\DiagnosisExpandedReport;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\TransformationImplementationPlan;
use App\Models\User;
use App\Services\Diagnosis\DiagnosisBusinessProfileService;
use App\Services\Diagnosis\DiagnosisAdoption;
use App\Services\Diagnosis\DiagnosisDraftRevision;
use App\Services\Diagnosis\Lauda360ScoringService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\TestCase;

/** One opt-in HTTP/MySQL scenario using Laravel's existing connection; no schema/seed commands. */
#[Group('lauda360-f1-dev-rollback')]
final class Lauda360PhaseOneDevTest extends TestCase
{
    use PhaseThreeCatalog;

    private const DATABASE = 'laudaapi_dev';

    // Trusted DEV identity recorded in F1-P2A-Q2-R4; never inferred from the connection under test.
    private const SERVER_UUID = '59fbd6ae-a5d5-11ee-9572-227890cb77b1';

    private Connection $connection;

    private ?PDO $pdo = null;

    private int $sessionId = 0;

    private array $created = [];

    private array $checkedTables = [];

    private ?int $adoptionFixture = null;

    private string $csrf;

    public function createApplication()
    {
        $base = dirname(__DIR__, 3);
        $mode = getenv('LAUDA360_F1_P3_QA');
        if ($mode === 'disposable') {
            $root = realpath((string) getenv('LAUDA360_QA_ROOT'));
            self::assertIsString($root);
            self::assertSame(realpath(sys_get_temp_dir()), dirname($root));
            self::assertStringStartsWith('lauda360-qa-', basename($root));
            $base = $root.'/site';
            self::assertSame($base, realpath($base));
        } elseif ($mode !== 'rollback-only') {
            self::markTestSkipped('MYSQL_HTTP_QA=PENDING: run the explicit SSH command; no application/configuration was loaded.');
        }

        // Standard kernel/bootstrap, with DEV checks before provider boot can perform effects.
        $app = require $base.'/bootstrap/app.php';
        $this->traitsUsedByTest = array_flip(class_uses_recursive(self::class));
        $app->booting(fn () => $this->prepareDevRuntime());
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_complete_free_diagnosis_cycle_on_dev_and_roll_every_fixture_back(): void
    {
        self::assertSame(0, $this->connection->transactionLevel());
        foreach (['show' => 'GET', 'update' => 'PATCH', 'submit' => 'POST'] as $name => $method) {
            $route = app('router')->getRoutes()->getByName('diagnosis.'.$name);
            self::assertNotNull($route);
            self::assertContains($method, $route->methods());
            self::assertContains('auth', $route->gatherMiddleware());
            self::assertContains('verified', $route->gatherMiddleware());
        }
        $this->withoutVite();
        $this->csrf = Str::random(40);
        $run = 'f1p3-'.Str::lower(Str::random(16));

        $this->connection->beginTransaction();
        try {
            $phaseTwo = getenv('LAUDA360_F2_QA') === '1';
            if ($phaseTwo && $this->connection->getDriverName() === 'sqlite') {
                // Only in the explicitly isolated existing F1 fixture, rolled back with the scenario.
                if (!\Illuminate\Support\Facades\Schema::hasColumn('diagnosis_assessments', 'adoption_context')) {
                    (require database_path('migrations/2026_11_30_000001_add_adoption_context_to_diagnosis_assessments.php'))->up();
                }
                if (getenv('LAUDA360_F3_QA')!=='1' && !\Illuminate\Support\Facades\Schema::hasTable('service_catalogs')) {
                    config(['business_commercial.enabled'=>true]);
                    DB::statement('CREATE TABLE service_catalogs (id integer primary key, code text)');
                    DB::statement('CREATE TABLE service_catalog_versions (id integer primary key, service_catalog_id integer, published_at text, effective_at text, status text, version integer, payload text)');
                    $pos = \App\Models\Service::forceCreate(['title'=>'POS sintético','slug'=>'qa-pos','service_key'=>'pos','active'=>true,'billable'=>true]);
                    DB::table('service_catalogs')->insert(['id'=>1,'code'=>'business']);
                    $payload = \Database\Seeders\BusinessCatalogSeeder::initialPayload();
                    $payload['products']['pos']['service_id'] = $pos->id;
                    DB::table('service_catalog_versions')->insert(['service_catalog_id'=>1,'status'=>'published','version'=>1,
                        'published_at'=>'2020-01-01','effective_at'=>'2020-01-01','payload'=>json_encode($payload)]);
                }
            }
            if (getenv('LAUDA360_F3_QA')==='1') {
                $this->get('/servicios')->assertOk();
                $password = Str::random(30).'!a9';
                $email = $run.'-owner@qa.invalid';
                $session = ['_token'=>$this->csrf];
                $this->withSession($session)->postJson('/register',['_token'=>$this->csrf,'name'=>$run.'-owner','email'=>$email,
                    'password'=>$password,'password_confirmation'=>$password,'terms'=>true])->assertCreated();
                $tenant = User::where('email',$email)->sole();
                $this->assertAuthenticatedAs($tenant);
                $this->withSession($session)->post('/logout',['_token'=>$this->csrf]);
                $this->withSession($session)->postJson('/login',['_token'=>$this->csrf,'email'=>$email,'password'=>$password])->assertOk();
                $this->assertAuthenticatedAs($tenant);
                $verify = \Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify',now()->addMinutes(5),
                    ['id'=>$tenant->id,'hash'=>sha1($email)]);
                $this->get($verify)->assertRedirect();
                self::assertTrue($tenant->refresh()->hasVerifiedEmail());
            } else {
                $tenant = $this->newUser($run.'-owner', 'user');
            }
            $admin = $this->newUser($run.'-admin', 'admin');
            $outsider = $this->newUser($run.'-other', 'subscriber');
            $invited = $this->newUser($run.'-invited', 'user');

            $intakeContact = ContactRequest::create(['name' => $tenant->name, 'email' => $tenant->email,
                'company' => $run, 'topic' => 'Solicitud de acceso al Diagnóstico LAUDA 360', 'terms' => true,
                'metadata' => ['request_type' => 'digital_diagnosis_access_request']]);
            $intake = DiagnosisAccessRequest::create(['contact_request_id' => $intakeContact->id, 'user_id' => $tenant->id,
                'status' => 'pending', 'meta' => ['source' => \App\Services\Diagnosis\InitialDiagnosisCommercialService::SOURCE,
                    'intake' => ['source' => 'welcome']]]);
            $this->requestAs($tenant, 'POST', route('app.onboarding.store', absolute: false), [
                'name' => $tenant->name, 'company_name' => $run, 'legal_name' => null, 'tax_id' => null,
                'country_code' => 'DO', 'currency' => 'DOP', 'timezone' => 'America/Santo_Domingo',
                'company_size' => '1-10', 'billing_email' => $tenant->email,
            ])->assertRedirect();
            $company = Company::query()->where('owner_user_id', $tenant->id)->sole();
            self::assertNull(CompanyTaxProfile::query()->where('company_id', $company->id)->sole()->legal_name);
            $this->assertFree($company);

            self::assertSame($company->id, $intake->fresh()->assessment->organization_id);
            $startUrl = route('app.diagnosis.request', absolute: false);
            $this->requestAs($tenant, 'POST', $startUrl, ['company_id' => $company->id])->assertRedirect();
            $workflow = DiagnosisAccessRequest::where('user_id', $tenant->id)->sole();
            $assessment = $workflow->assessment;
            $contact = $workflow->contactRequest;
            self::assertNull($workflow->approved_at);
            self::assertSame('self_service', data_get($workflow->meta, 'initial_diagnosis.confirmation_status'));
            $this->requestAs($tenant, 'POST', $startUrl, ['company_id' => $company->id])
                ->assertRedirect(route('diagnosis.show', $assessment));
            self::assertSame(1, DiagnosisAssessment::where('organization_id', $company->id)->count());
            self::assertNotNull($assessment);
            self::assertTrue($assessment->is_active);
            $this->assertFree($company);

            $url = route('diagnosis.show', $assessment, false);
            $this->requestAs($outsider, 'GET', $url)->assertForbidden();
            $this->requestAs($admin, 'GET', $url)->assertOk();
            $this->requestAs($tenant, 'GET', $url)->assertOk()
                ->assertJsonPath('props.interpretationBands.capacity.1.min', 40);
            $this->actingAs($tenant->fresh(), 'web')->withSession(['_token' => $this->csrf])
                ->json('PATCH', route('diagnosis.update', $assessment, false), [], ['X-CSRF-TOKEN' => 'invalid-qa-token'])
                ->assertStatus(419);
            $this->assertHistoricalInvitation($invited, $company, $run);

            $ids = app(Lauda360ScoringService::class)->allQuestionIds();
            self::assertCount(51, $ids);
            $profile = $this->businessProfile();
            $revision = app(DiagnosisDraftRevision::class)->forAssessment($assessment->fresh());
            $draft = ['answers' => array_fill_keys($ids, 1), 'notes' => ['STR-01' => 'Borrador anterior'],
                'current_step' => 2, 'expected_revision' => $revision, ...$profile];
            $this->requestAs($tenant, 'PATCH', route('diagnosis.update', $assessment, false), $draft)->assertRedirect();
            $assessment->refresh();
            self::assertSame(2, $assessment->current_step);
            self::assertSame('Borrador anterior', $assessment->notes['STR-01']);
            $saved = $assessment->getAttributes();
            $this->requestAs($tenant, 'PATCH', route('diagnosis.update', $assessment, false), [...$draft, 'current_step' => 3])
                ->assertUnprocessable()->assertJsonStructure(['errors' => ['expected_revision']]);
            self::assertSame($saved, $assessment->fresh()->getAttributes());

            DB::table('subscriber_user')->where('subscriber_id', $company->subscriber_id)->where('user_id', $tenant->id)->update(['active' => false]);
            $this->requestAs($tenant, 'GET', $url)->assertForbidden();
            DB::table('subscriber_user')->where('subscriber_id', $company->subscriber_id)->where('user_id', $tenant->id)->update(['active' => true]);

            $submit = ['answers' => array_fill_keys($ids, 5), 'notes' => ['STR-01' => 'Declaración final de QA'],
                'expected_revision' => app(DiagnosisDraftRevision::class)->forAssessment($assessment->fresh()), ...$profile];
            $submitUrl = route('diagnosis.submit', $assessment, false);
            $this->requestAs($tenant, 'POST', $submitUrl, $submit)->assertRedirect();
            $assessment->refresh();
            self::assertSame('reviewed', $assessment->status);
            self::assertNotNull($assessment->published_at);
            self::assertNull($assessment->reviewed_by_user_id);
            $history = $assessment->getAttributes();
            $this->requestAs($tenant, 'POST', $submitUrl, $submit)->assertRedirect();
            $this->requestAs($tenant, 'POST', $submitUrl, [...$submit, 'notes' => []])->assertUnprocessable();
            self::assertSame($history, $assessment->fresh()->getAttributes());
            self::assertSame(100, $assessment->maturity_score);
            self::assertSame('Crítica', $assessment->urgency_level);
            self::assertStringContainsString('STR-01=5/5', implode(' ', $assessment->review_priorities));
            self::assertStringNotContainsString('Borrador anterior', implode(' ', $assessment->review_priorities));

            $adminView = $this->requestAs($admin, 'GET', route('admin.diagnosis_requests.show', $contact, false))->assertOk();
            foreach (DiagnosisBusinessProfileService::FIELDS as $field) {
                $adminView->assertJsonPath('props.workflow.assessment.'.$field, $assessment->{$field});
            }
            $adminView->assertJsonPath('props.workflow.assessment.business_profile_complete', true);
            $publish = ['review_summary' => $assessment->review_summary, 'review_priorities' => $assessment->review_priorities];
            $publishUrl = route('admin.diagnosis_requests.publish_result', $contact, false);
            $this->requestAs($tenant, 'POST', $publishUrl, $publish)->assertForbidden();
            $this->requestAs($admin, 'POST', $publishUrl, $publish)->assertRedirect();

            $this->requestAs($tenant, 'GET', $url)->assertOk()->assertJsonPath('props.result.maturity_score', 100)
                ->assertJsonPath('props.endpoints.transformation', route('app.transformation.show', [], false));
            $this->requestAs($tenant, 'GET', route('app.transformation.show', [], false))->assertOk();
            foreach ([DiagnosisExpandedReport::class, DiagnosisDetailedRoadmap::class, TransformationImplementationPlan::class] as $model) {
                self::assertFalse($model::where('diagnosis_assessment_id', $assessment->id)->exists());
            }

            $snapshot = ['historical' => true, 'score' => 100];
            $version = ['diagnosis_assessment_id' => $assessment->id, 'version' => 2,
                'source_snapshot' => $snapshot, 'status' => 'published', 'published_at' => now()];
            $report = DiagnosisExpandedReport::forceCreate([...$version, 'sections' => $snapshot]);
            $roadmap = DiagnosisDetailedRoadmap::forceCreate([...$version, 'roadmap' => $snapshot, 'source_expanded_report_id' => $report->id]);
            $plan = TransformationImplementationPlan::forceCreate(['diagnosis_assessment_id' => $assessment->id,
                'diagnosis_detailed_roadmap_id' => $roadmap->id, 'version' => 2, 'source_snapshot' => $snapshot,
                'status' => 'presented', 'presented_at' => now()]);
            $documents = [$report->fresh()->getAttributes(), $roadmap->fresh()->getAttributes(), $plan->fresh()->getAttributes()];
            $this->requestAs($admin, 'POST', $publishUrl, [...$publish, 'review_summary' => $publish['review_summary'].' Cambio.'])
                ->assertUnprocessable();

            if ($phaseTwo) {
                $this->adoptionFixture = (int)$assessment->id;
                try {
                    $scenario = fn()=>$this->assertVoluntaryAdoption($tenant,$outsider,$assessment);
                    if (getenv('LAUDA360_F3_QA')==='1') {
                        $this->withPhaseThreeCatalog($company,$tenant,$scenario);
                    } else {
                        $scenario();
                    }
                } finally {
                    $this->adoptionFixture = null;
                }
                $afterAdoption = $assessment->fresh()->getAttributes();
                $changed = array_keys(array_diff_assoc($afterAdoption,$history));
                self::assertSame([],array_diff($changed,['adoption_context','updated_at']));
                $history = $afterAdoption;
            }
            $sister = Company::create(['name' => $run.' B', 'slug' => $run.'-b', 'subscriber_id' => $company->subscriber_id,
                'owner_user_id' => $tenant->id, 'active' => true]);
            $selection = \App\Services\Subscribers\PortalCompanySelection::sessionKey($tenant);
            $this->requestAs($tenant, 'POST', route('app.company.select', [], false), ['company_id' => $sister->id])
                ->assertRedirect()->assertSessionHas($selection, $sister->id);
            if ($phaseTwo) {
                $this->requestAs($tenant,'GET',$url.'/ruta')->assertForbidden();
                $this->requestAs($tenant,'POST',$url.'/ruta')->assertForbidden();
                foreach (['diagnostico'=>1,'ampliado'=>3,'roadmap'=>3,'plan'=>3] as $type=>$v) {
                    $this->requestAs($tenant,'GET',"$url/documentos/$type/$v/pdf")->assertForbidden();
                }
            }
            if (getenv('LAUDA360_F3_QA')==='1') {
                self::assertFalse(DiagnosisAssessment::forCompany($sister)->exists());
                $this->withPhaseThreeCatalog($sister,$tenant,function() use ($tenant) {
                    $direct = $this->requestAs($tenant,'GET',route('business.package.build',[],false))
                        ->assertOk()->assertJsonPath('component','Business/Package/Build')
                        ->assertJsonPath('props.configurator.availability','available');
                    self::assertNotEmpty($direct->json('props.configurator.catalog.products'));
                });
                self::assertFalse(DiagnosisAssessment::forCompany($sister)->exists());
            }
            $this->requestAs($tenant, 'POST', $startUrl, ['company_id' => $company->id])->assertStatus(409);
            $this->requestAs($tenant, 'GET', $url)->assertForbidden();
            $this->requestAs($tenant, 'PATCH', route('diagnosis.update', $assessment, false), $draft)->assertForbidden();
            $this->requestAs($tenant, 'POST', $submitUrl, $submit)->assertForbidden();
            $this->requestAs($tenant, 'GET', route('app.diagnosis.show', [], false))->assertOk()
                ->assertJsonPath('props.company.id', $sister->id)->assertJsonPath('props.state.assessment', null);
            foreach (['diagnosis.expanded_report.show', 'diagnosis.detailed_roadmap.show', 'diagnosis.implementation_plan.show'] as $name) {
                $this->requestAs($tenant, 'GET', route($name, $assessment, false))->assertForbidden();
            }
            $this->requestAs($tenant, 'GET', route('app.transformation.show', [], false))->assertOk()
                ->assertJsonPath('props.transformation360.assessment_id', null);
            $panel = app(\App\Services\Ecosystem\TransformationControlPanelService::class);
            self::assertSame(0, $panel->forCompany($sister, $tenant->fresh())['summary']['plan_count']);
            self::assertSame($phaseTwo ? 2 : 1, $panel->forCompany($company, $tenant->fresh())['summary']['plan_count']);
            self::assertSame(0, $panel->forCompany($company, $outsider)['summary']['plan_count']);
            $hold = \App\Models\CompanyDiagnosisSetting::forceCreate(['company_id' => $sister->id,
                'new_requests_blocked' => true, 'block_reason' => 'Excepción de QA']);
            $this->requestAs($tenant, 'POST', $startUrl, ['company_id' => $sister->id])->assertUnprocessable();
            self::assertSame(0, DiagnosisAssessment::where('organization_id', $sister->id)->count());
            $hold->update(['new_requests_blocked' => false]);
            $this->requestAs($tenant, 'POST', $startUrl, ['company_id' => $sister->id])->assertRedirect();
            $siblingCycle = DiagnosisAssessment::where('organization_id', $sister->id)->sole();
            $this->requestAs($tenant, 'POST', route('diagnosis.submit', $siblingCycle, false), [
                ...$submit, 'expected_revision' => app(DiagnosisDraftRevision::class)->forAssessment($siblingCycle),
            ])->assertRedirect();
            self::assertSame($history, $assessment->fresh()->getAttributes());
            $this->withSession([$selection => $company->id]);
            $this->requestAs($tenant, 'GET', route('diagnosis.show', $siblingCycle, false))->assertForbidden();
            $this->requestAs($tenant, 'GET', $url)->assertOk()->assertJsonPath('props.result.maturity_score', 100);
            self::assertSame($documents, [$report->fresh()->getAttributes(), $roadmap->fresh()->getAttributes(), $plan->fresh()->getAttributes()]);

            // A migrated submitted cycle uses its stored score, even when present-day calculation differs.
            $legacyUser = $this->newUser($run.'-legacy', 'user');
            $legacy = $assessment->replicate()->forceFill(['user_id' => $legacyUser->id, 'organization_id' => null,
                'status' => 'submitted', 'published_at' => null, 'maturity_score' => 73]);
            $legacy->save();
            $this->requestAs($legacyUser, 'POST', route('diagnosis.submit', $legacy, false), [
                ...$submit, 'expected_revision' => app(DiagnosisDraftRevision::class)->forAssessment($legacy->fresh()),
            ])->assertRedirect();
            self::assertSame(73, $legacy->fresh()->maturity_score);
            self::assertSame($assessment->methodology_version, $legacy->fresh()->methodology_version);

            // A conflict in historical native ownership must stay out of both company portals.
            $ambiguous = $siblingCycle->replicate()->forceFill(['organization_id' => $company->id]);
            $ambiguous->save();
            $conflict = $workflow->replicate()->forceFill(['public_id' => (string) Str::ulid(),
                'contact_request_id' => ContactRequest::create(['name' => $run, 'email' => $tenant->email,
                    'topic' => 'Diagnóstico QA', 'terms' => true])->id,
                'diagnosis_assessment_id' => $ambiguous->id, 'meta' => [
                    'source' => \App\Services\Diagnosis\InitialDiagnosisCommercialService::SOURCE,
                    'company_id' => $sister->id, 'subscriber_id' => $sister->subscriber_id,
                ]]);
            $conflict->save();
            $this->requestAs($tenant, 'GET', route('diagnosis.show', $ambiguous, false))->assertForbidden();
            $this->withSession([$selection => $sister->id]);
            $this->requestAs($tenant, 'GET', route('diagnosis.show', $ambiguous, false))->assertForbidden();
            self::assertSame($company->id, $ambiguous->fresh()->organization_id);
            self::assertNull(CompanyTaxProfile::query()->where('company_id', $company->id)->sole()->legal_name);
            $this->assertFree($company);
            self::assertSame(1, $this->connection->transactionLevel());
        } finally {
            // Always roll back the outer transaction, including HTTP/service savepoints.
            if ($this->connection->transactionLevel() > 0) {
                $this->connection->rollBack(0);
            }
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            self::assertFalse($this->pdo->inTransaction());
            self::assertSame(0, $this->connection->transactionLevel());
            foreach ($this->created as $table => $ids) {
                self::assertSame(0, $this->connection->table($table)->whereIn('id', array_keys($ids))->count(), 'Rollback left synthetic rows in '.$table);
            }
        }
    }

    private function assertVoluntaryAdoption(User $owner,User $outsider,DiagnosisAssessment $assessment): void
    {
        $base = route('diagnosis.show',$assessment,false);
        $url = $base.'/ruta';
        $catalog = app(DiagnosisAdoption::class)->catalog(Company::findOrFail($assessment->organization_id),$owner);
        $areas = ['pos'=>'shop','ecf'=>'fiscal','bys'=>'buy','cumplimiento'=>'compliance','tesoreria'=>'cash',
            'crm'=>'crm','rrhh'=>'hr','asistente'=>'support','social'=>'social'];
        $key = collect(array_keys($areas))->first(fn($code)=>isset($catalog[$code]));
        $area = $areas[$key] ?? 'shop';
        $goal = $area === 'shop' ? 'Vender en línea' : 'Automatizar el área declarada';
        $coveredArea = $area === 'fiscal' ? 'sales' : 'fiscal';
        $data = ['goals'=>[$goal,'Conservar los sistemas satisfactorios'],'systems'=>[
            ['area'=>$area,'state'=>'limited','intent'=>(getenv('LAUDA360_F3_QA')==='1' ? 'replace' : 'explore'),'goal'=>$goal,'need'=>'Operación con pasos manuales'],
            ['area'=>$coveredArea,'state'=>'covered','intent'=>'keep','goal'=>'Conservar los sistemas satisfactorios','name'=>'Sistema QA satisfactorio']],
            'information'=>'Ventas por canal','indicators'=>'Pedidos confirmados','revision'=>0,'finish'=>false];
        $this->requestAs($owner,'GET',$base.'/documentos/diagnostico/1/pdf')->assertOk()->assertHeader('content-type','application/pdf');
        $this->requestAs($outsider,'POST',$url,$data)->assertForbidden();
        $this->requestAs($owner,'GET',$url)->assertOk()->assertJsonPath('props.activity',$assessment->business_activity_description);
        $this->requestAs($owner,'POST',$url,$data)->assertRedirect();
        $this->requestAs($owner,'GET',$url)->assertOk()->assertJsonPath('props.context.input.goals.0',$goal)
            ->assertJsonPath('props.context.input.goals.1',$data['goals'][1])
            ->assertJsonPath('props.context.input.systems.0.need',$data['systems'][0]['need'])
            ->assertJsonPath('props.context.input.systems.1.intent','keep')
            ->assertJsonPath('props.context.input.systems.0.area',$area)->assertJsonPath('props.context.revision',1);
        $this->requestAs($owner,'POST',$url,$data)->assertUnprocessable();
        $this->requestAs($owner,'GET',$base.'/documentos/plan/3/pdf')->assertNotFound();
        $finish = [...$data,'finish'=>true,'revision'=>1];
        $this->requestAs($owner,'POST',$url,[...$finish,'goals'=>[]])->assertUnprocessable();
        $this->requestAs($owner,'POST',$url,$finish)->assertRedirect();
        $this->requestAs($owner,'POST',$url,$finish)->assertRedirect();
        $assessment->refresh();
        $this->requestAs($owner,'GET',$url)->assertOk();
        self::assertSame(2,$assessment->adoption_context['revision']);
        self::assertSame(100,$assessment->maturity_score);
        $matches = $assessment->adoption_context['recommendations'];
        self::assertCount($key === null ? 0 : 1,$matches);
        if ($key !== null) {
            self::assertSame($key,$matches[0]['key']);
            self::assertSame($goal,$matches[0]['goal']);
            self::assertSame('Prioritaria',$matches[0]['priority']);
            self::assertSame($catalog[$key]['name'],$matches[0]['solution']);
        }
        self::assertNotContains(DiagnosisAdoption::AREAS[$coveredArea],array_column($matches,'area'));
        fwrite(STDOUT, PHP_EOL.($key === null ? 'Catálogo DEV sin oferta aplicable: ruta sin recomendaciones comerciales.' : 'Solución elegible verificada: '.$key).PHP_EOL);
        $routeData = $assessment->detailedRoadmaps()->where('version',3)->sole()->roadmap;
        if (getenv('LAUDA360_F3_QA')==='1') {
            self::assertNotNull($key);
            $row = $routeData['initiatives'][0]['recommendations'][0];
            self::assertSame($matches[0]['solution'],$row['solution']);
            self::assertSame('Prioritaria',$row['priority']);
            self::assertStringContainsString('Preferencia declarada',$row['reason']);
            self::assertStringContainsString('migrar',$row['prerequisite']);
            $steps = TransformationImplementationPlan::where('diagnosis_assessment_id',$assessment->id)->where('version',3)->sole()->source_snapshot['adoption_steps'];
            self::assertSame($row['solution'],$steps[0]['title']);
        }
        self::assertArrayHasKey('branding_identity',$routeData['transformation_capabilities']);
        self::assertArrayHasKey('data_transformation_bi',$routeData['transformation_capabilities']);
        foreach (['diagnosis.expanded_report.show','diagnosis.detailed_roadmap.show','diagnosis.implementation_plan.show'] as $route) {
            $this->requestAs($owner,'GET',route($route,$assessment,false))->assertOk()->assertJsonPath('component','Diagnosis/AdoptionDocument');
        }
        foreach (['diagnostico'=>1,'ampliado'=>3,'roadmap'=>3,'plan'=>3] as $type=>$v) {
            $pdf = $this->requestAs($owner,'GET',"$base/documentos/$type/$v/pdf")->assertOk()->assertHeader('content-type','application/pdf');
            self::assertStringStartsWith('%PDF-1.4',$pdf->getContent());
            self::assertStringContainsString('LAUDA 360',$pdf->getContent());
            if ($this->connection->getDriverName()==='sqlite' && getenv('LAUDA360_F2_PDF_EXAMPLES') === '1') {
                $path = realpath(getenv('LAUDA360_QA_ROOT')).'/f2-'.$type.'.pdf';
                self::assertSame(strlen($pdf->getContent()),file_put_contents($path,$pdf->getContent()));
            }
            $this->requestAs($outsider,'GET',"$base/documentos/$type/$v/pdf")->assertForbidden();
            $this->requestAs($owner,'GET',"$base/documentos/$type/4/pdf")->assertNotFound();
        }
        foreach ([DiagnosisExpandedReport::class,DiagnosisDetailedRoadmap::class,TransformationImplementationPlan::class] as $model) {
            self::assertSame([2,3],$model::where('diagnosis_assessment_id',$assessment->id)->orderBy('version')->pluck('version')->map(fn($v)=>(int)$v)->all());
        }
    }

    private function prepareDevRuntime(): void
    {
        // These checks precede PDO acquisition and every fixture mutation.
        self::assertSame('local', config('app.env'), 'QA is limited to the existing local DEV application.');
        self::assertSame('local', app()->environment());
        if (getenv('LAUDA360_F1_P3_QA') === 'disposable') {
            $root = realpath(getenv('LAUDA360_QA_ROOT'));
            $this->connection = DB::connection();
            if ($this->connection->getDriverName() === 'sqlite') {
                self::assertSame($root.'/isolated.sqlite', realpath($this->connection->getDatabaseName()));
            } else {
                self::assertSame('mysql', $this->connection->getDriverName());
                self::assertSame('lauda360_test', $this->connection->getDatabaseName());
                self::assertSame($root, dirname($this->connection->getConfig('unix_socket')));
                $server = $this->connection->selectOne('SELECT DATABASE() db, @@datadir dir, @@skip_networking isolated');
                self::assertSame('lauda360_test', $server->db);
                self::assertSame(1, (int) $server->isolated);
                self::assertSame($root, dirname(realpath($server->dir)));
            }
            $this->pdo = $this->connection->getPdo();
        } else {
            self::assertSame('mysql', config('database.default'));
            $this->connection = DB::connection();
            self::assertSame('mysql', $this->connection->getName());
            self::assertSame('mysql', $this->connection->getDriverName());
            self::assertSame(self::DATABASE, $this->connection->getDatabaseName());
            self::assertEmpty($this->connection->getConfig('read'), 'Use the single existing DEV session.');
            self::assertEmpty($this->connection->getConfig('write'));
            self::assertSame(0, $this->connection->transactionLevel());
            $this->installRollbackGuards();
            $this->assertDevIdentity();
        }
        self::assertFalse($this->pdo->inTransaction());

        config(['cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'sync',
            'broadcasting.default' => 'null', 'mail.default' => 'array', 'telescope.enabled' => false, 'pulse.enabled' => false, 'nightwatch.enabled' => false]);
        Mail::fake();
        Notification::fake();
        Bus::fake();
        \Illuminate\Support\Facades\Queue::fake();
        Http::preventStrayRequests();
        foreach (DB::getConnections() as $connection) {
            self::assertSame($this->connection, $connection, 'Only the existing DEV connection is permitted.');
        }
    }

    private function assertDevIdentity(): void
    {
        self::assertSame('local', config('app.env'));
        self::assertSame('local', app()->environment());
        self::assertSame('mysql', config('database.default'));
        self::assertSame($this->connection, DB::connection());
        self::assertSame(self::DATABASE, $this->connection->getDatabaseName());
        $pdo = $this->connection->getPdo();
        $identity = $this->connection->selectOne('SELECT DATABASE() AS db, @@server_uuid AS server_uuid, CONNECTION_ID() AS session_id');
        self::assertSame(self::DATABASE, $identity->db);
        self::assertSame(self::SERVER_UUID, $identity->server_uuid);
        if ($this->pdo !== null) {
            self::assertSame($this->pdo, $pdo);
            self::assertSame($this->sessionId, (int) $identity->session_id);
        } else {
            $this->pdo = $pdo;
            $this->sessionId = (int) $identity->session_id;
        }
    }

    private function installRollbackGuards(): void
    {
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            self::assertSame($this->connection, $event->connection, 'QA cannot open another connection.');
        });
        Event::listen(TransactionCommitting::class, function (TransactionCommitting $event): void {
            if ($event->connection === $this->connection && $event->connection->transactionLevel() === 1) {
                throw new RuntimeException('QA is rollback-only: committing the outer transaction is forbidden.');
            }
        });
        Event::listen('eloquent.created: *', function (string $event, array $models): void {
            $model = $models[0];
            if ($model instanceof Model && $model->getKey() !== null) {
                $this->created[$model->getTable()][$model->getKey()] = true;
            }
        });
        Event::listen('eloquent.updating: *', function (string $event, array $models): void {
            $model = $models[0];
            self::assertTrue(isset($this->created[$model->getTable()][$model->getKey()]), 'QA cannot update an existing model.');
        });
        $this->connection->beforeExecuting(function (string $sql, array $bindings): void {
            if (preg_match('/^\s*(?:alter|create|drop|truncate|rename|grant|revoke|commit|use)\b/i', $sql)) {
                throw new RuntimeException('Schema/administrative/commit SQL is forbidden in this QA.');
            }
            if (! preg_match('/^\s*(?:insert(?:\s+ignore)?\s+into|update|delete\s+from)\s+`?([a-z0-9_]+)`?/i', $sql, $match)) {
                return;
            }
            self::assertNotNull($this->pdo, 'DEV identity must be verified before any mutation.');
            $this->assertDevIdentity();
            self::assertGreaterThanOrEqual(1, $this->connection->transactionLevel());
            self::assertTrue($this->pdo->inTransaction());
            $table = $match[1];
            if ($this->adoptionFixture !== null) {
                if ($table === 'diagnosis_assessments') {
                    self::assertMatchesRegularExpression('/^update `diagnosis_assessments` set .* where `id` = \?$/is',$sql);
                    self::assertSame($this->adoptionFixture,(int)end($bindings));
                } else {
                    self::assertContains($table,['diagnosis_expanded_reports','diagnosis_detailed_roadmaps','transformation_implementation_plans']);
                    self::assertSame(1,preg_match('/^insert into `[a-z_]+` \(([^)]+)\) values \([?, ]+\)$/i',$sql,$insert));
                    $fields = array_map(fn($field)=>trim($field,' `'),explode(',',$insert[1]));
                    $owner = array_search('diagnosis_assessment_id',$fields,true);
                    self::assertNotFalse($owner);
                    self::assertSame($this->adoptionFixture,(int)$bindings[$owner]);
                }
            }
            self::assertNotContains($table, ['invoices', 'invoice_items', 'payments', 'subscriptions', 'migrations']);
            if (! isset($this->checkedTables[$table])) {
                self::assertFalse($this->connection->table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA',self::DATABASE)
                    ->where('EVENT_OBJECT_TABLE',$table)->exists(),'Revisar triggers antes de escribir fixtures.');
                $engine = $this->connection->selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [self::DATABASE, $table]);
                self::assertSame('InnoDB', $engine?->engine, 'Rollback requires transactional fixture tables.');
                $this->checkedTables[$table] = true;
            }
        });
    }

    private function requestAs(User $actor, string $method, string $url, array $data = []): TestResponse
    {
        $headers = ['X-CSRF-TOKEN' => $this->csrf];
        if ($method === 'GET') {
            $headers['X-Inertia'] = 'true';
            $headers['X-Inertia-Version'] = (new HandleInertiaRequests)->version(Request::create($url)) ?? '';
        }

        $response = $this->actingAs($actor->fresh(), 'web')->withSession(['_token' => $this->csrf])
            ->json($method, $url, ['_token' => $this->csrf, ...$data], $headers);
        if (getenv('LAUDA360_F3_VISUAL')==='1' && $this->connection->getDriverName()==='sqlite' && $method==='GET' && $response->isOk()) {
            $page = json_decode($response->getContent(),true);
            if (is_array($page) && in_array($page['component'] ?? '', ['Diagnosis/Adoption','Diagnosis/Show','App/Diagnosis360'],true)) {
                $stage = match($page['component']) {
                    'Diagnosis/Adoption'=>empty($page['props']['context']['completed_at']) ? 'draft' : 'route',
                    'Diagnosis/Show'=>empty($page['props']['result']) ? 'wizard' : 'result',
                    default=>'portal',
                };
                $path = realpath(getenv('LAUDA360_QA_ROOT')).'/f3-'.$stage.'.json';
                if ($stage!=='result' || !empty($page['props']['endpoints']['adoption'])) file_put_contents($path,json_encode($page,JSON_THROW_ON_ERROR));
            }
        }
        return $response;
    }

    private function newUser(string $name, string $role): User
    {
        return User::query()->forceCreate(['name' => $name, 'email' => $name.'@qa.invalid', 'password' => Hash::make(Str::random(32)),
            'role' => $role, 'email_verified_at' => now(), 'must_change_password' => false, 'password_changed_at' => now()]);
    }

    private function businessProfile(): array
    {
        return app(DiagnosisBusinessProfileService::class)->normalize([
            'business_activity_type' => 'services', 'business_sector' => 'professional_services', 'customer_market' => 'b2b',
            'sales_channels' => ['quotations'], 'business_activity_description' => 'Servicios profesionales declarados para QA sintética.',
        ]);
    }

    private function assertHistoricalInvitation(User $invited, Company $company, string $run): void
    {
        $historical = DiagnosisAssessment::query()->create(['user_id' => $invited->id, 'organization_id' => $company->id,
            'organization_name' => $run.' invitación', 'is_active' => true, 'status' => 'draft', 'current_step' => 1,
            'methodology_version' => config('lauda360_diagnosis.version'), 'answers' => [], 'notes' => []]);
        $contact = ContactRequest::query()->create(['name' => $invited->name, 'email' => $invited->email,
            'company' => $run, 'topic' => 'Solicitud de acceso al Diagnóstico LAUDA 360', 'message' => 'Invitación sintética de QA', 'terms' => true,
            'metadata' => ['request_type' => 'digital_diagnosis_access_request']]);
        DiagnosisAccessRequest::query()->create(['public_id' => (string) Str::ulid(), 'contact_request_id' => $contact->id,
            'user_id' => $invited->id, 'diagnosis_assessment_id' => $historical->id, 'status' => 'invited', 'invitation_sent_at' => now(),
            'meta' => ['source' => 'historical_invitation_qa']]);
        $this->requestAs($invited, 'GET', route('diagnosis.show', $historical, false))->assertOk();
    }

    private function assertFree(Company $company): void
    {
        self::assertSame(0, Invoice::query()->where('company_id', $company->id)->count());
        self::assertSame(0, InvoiceItem::query()->whereHas('invoice', fn ($query) => $query->where('company_id', $company->id))->count());
        self::assertSame(0, Payment::query()->where('company_id', $company->id)->count());
        self::assertSame(0, Subscription::query()->where('subscriber_id', $company->subscriber_id)->count());
    }
}
