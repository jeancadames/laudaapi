<?php

namespace Tests\Unit\Subscriber;

use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BusinessIdentityApplication;

final class PortalSupportHttpTest extends TestCase
{
    private string $runtime;

    public function createApplication()
    {
        $this->runtime = '/tmp/lauda-business-'.bin2hex(random_bytes(8));
        mkdir($this->runtime, 0700);
        file_put_contents($this->runtime.'/synthetic-only', 'Portal support tests only');

        $this->beforeApplicationDestroyed(BusinessIdentityApplication::restoreEnvironmentCallback());

        return BusinessIdentityApplication::create(dirname(__DIR__, 3), $this->runtime.'/central');
    }

    protected function setUp(): void
    {
        parent::setUp();
        BusinessIdentityApplication::centralSchema();
        foreach ([
            '2026_01_12_023204_create_audit_logs_table',
            '2026_01_24_123011_company_tax_profiles_table',
            '2026_02_02_004239_create_support_tables',
            '2026_08_30_190000_create_transformation_capability_activations_table',
        ] as $migration) {
            (require base_path('database/migrations/'.$migration.'.php'))->up();
        }

        $this->withoutVite();
        foreach ([1, 2] as $id) {
            DB::table('subscribers')->insert(['id' => $id, 'name' => 'Account '.$id, 'slug' => 'account-'.$id]);
            DB::table('companies')->insert(['id' => $id, 'subscriber_id' => $id, 'name' => 'Company '.$id, 'slug' => 'company-'.$id]);
        }
        foreach ([1 => 'owner', 2 => 'member', 3 => 'owner'] as $id => $role) {
            DB::table('users')->insert([
                'id' => $id, 'name' => 'Portal test '.$id, 'role' => 'subscriber',
                'email' => "support-$id@example.invalid", 'email_verified_at' => now(), 'password' => 'unused',
            ]);
            DB::table('subscriber_user')->insert(['subscriber_id' => $id === 3 ? 2 : 1, 'user_id' => $id, 'role' => $role, 'active' => true]);
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        (new Filesystem)->deleteDirectory($this->runtime);
    }

    private function asMember(int $id): void
    {
        $this->actingAs(User::findOrFail($id))->withSession(['_token' => 'support-csrf'])
            ->withHeaders(['Accept' => 'text/html', 'X-Inertia' => 'true', 'X-CSRF-TOKEN' => 'support-csrf']);
    }

    public function test_members_without_a_subscription_can_open_and_reply_to_company_tickets(): void
    {
        $this->asMember(1);
        $this->get('/subscriber/support')->assertRedirect('/app/soporte');
        $this->post('/subscriber/support/tickets', ['subject' => 'Company ticket', 'message' => 'Original message'])
            ->assertStatus(303)->assertRedirect('/app/soporte');
        $ticket = SupportTicket::sole();

        $this->asMember(2);
        $this->get('/erp/support')->assertRedirect('/app/soporte');
        $this->get('/app/soporte')->assertOk()->assertJsonPath('props.tickets.0.subject', 'Company ticket');
        $this->get("/erp/support/tickets/$ticket->id")->assertRedirect("/app/soporte/tickets/$ticket->id");
        $this->get("/app/soporte/tickets/$ticket->id")->assertOk()->assertJsonPath('props.messages.0.body', 'Original message');
        $this->post("/erp/support/tickets/$ticket->id/messages", ['body' => 'Member reply'])
            ->assertStatus(303)->assertRedirect("/app/soporte/tickets/$ticket->id");
        $this->assertDatabaseHas('support_ticket_messages', ['ticket_id' => $ticket->id, 'user_id' => 2, 'body' => 'Member reply']);
        $this->post('/app/soporte/tickets', ['subject' => 'Member ticket', 'message' => 'Request without plan'])->assertStatus(303);
        $this->assertDatabaseHas('support_tickets', ['company_id' => 1, 'user_id' => 2, 'subject' => 'Member ticket']);
    }

    public function test_support_hides_other_company_tickets_and_rejects_inactive_members(): void
    {
        $this->asMember(1);
        $this->post('/app/soporte/tickets', ['subject' => 'Private ticket', 'message' => 'Private message'])->assertStatus(303);
        $ticket = SupportTicket::sole();

        $this->asMember(3);
        $this->get("/app/soporte/tickets/$ticket->id")
            ->assertNotFound()->assertJsonPath('component', 'App/PortalError')->assertJsonPath('props.code', 'not_found');
        $this->post("/app/soporte/tickets/$ticket->id/messages", ['body' => 'Foreign reply'])->assertNotFound();
        $this->assertDatabaseCount('support_ticket_messages', 1);

        DB::table('subscriber_user')->where('user_id', 2)->update(['active' => false]);
        $this->asMember(2);
        $this->get('/app/soporte')->assertForbidden()->assertJsonPath('props.support_url', null);
        $this->post('/erp/support/tickets', ['subject' => 'Rejected ticket', 'message' => 'Inactive member'])->assertForbidden();
        $this->assertDatabaseCount('support_tickets', 1);
    }

    public function test_portal_errors_preserve_status_and_api_responses(): void
    {
        $this->asMember(2);
        $this->get('/erp/crm')->assertForbidden()->assertJsonPath('component', 'App/PortalError')
            ->assertJsonPath('props.code', 'subscription_required')->assertJsonPath('props.support_url', '/app/soporte');
        $this->getJson('/erp/crm')->assertForbidden()->assertJsonStructure(['message'])->assertJsonMissingPath('component');
        $this->get('/app/ruta-inexistente')->assertNotFound()->assertJsonPath('props.code', 'not_found');
        $this->get('/app/soporte/tickets/9999999999999999999999')->assertNotFound();
        $this->get('/ruta-publica-inexistente')->assertNotFound()->assertHeaderMissing('X-Inertia');

        $this->asMember(1);
        $this->get('/erp/crm')->assertRedirect('/subscriber/subscription');

        $this->asMember(2);
        DB::table('companies')->where('id', 1)->update(['active' => false]);
        $this->get('/app/soporte')->assertConflict()->assertJsonPath('props.status', 409)
            ->assertJsonPath('props.code', 'context_conflict')->assertJsonPath('props.home_url', '/')
            ->assertJsonPath('props.support_url', null);
    }

    public function test_an_inactive_company_stops_at_a_conflict_with_a_working_exit(): void
    {
        DB::table('companies')->where('id', 1)->update(['active' => false]);
        $this->asMember(2);

        foreach (['/app', '/app/control'] as $path) {
            $this->get($path)->assertConflict()->assertHeaderMissing('Location')
                ->assertJsonPath('component', 'App/PortalError')
                ->assertJsonPath('props.code', 'context_conflict')
                ->assertJsonPath('props.message', 'No pudimos identificar una empresa activa para tu cuenta.')
                ->assertJsonPath('props.home_url', '/')
                ->assertJsonPath('props.home_label', 'Ir a la portada')
                ->assertJsonPath('props.support_url', null);
        }

        $this->get('/onboarding')->assertRedirect('/app');
        $this->get('/')->assertOk()->assertJsonPath('component', 'Welcome');
    }

    public function test_switching_company_scopes_tickets_roles_and_the_list_of_choices(): void
    {
        DB::table('subscriber_user')->insert(['subscriber_id' => 2, 'user_id' => 1, 'role' => 'member', 'active' => true]);
        $this->asMember(1);
        $this->post('/app/empresa', ['company_id' => 1])->assertStatus(303)->assertRedirect('/app');
        $this->get('/app/soporte')->assertOk()
            ->assertJsonPath('props.activeCompany.id', 1)
            ->assertJsonPath('props.auth.user.tenant_access.mode', 'subscriber.admin')
            ->assertJsonPath('props.availableCompanies', [
                ['id' => 1, 'name' => 'Company 1', 'role' => 'owner'],
                ['id' => 2, 'name' => 'Company 2', 'role' => 'member'],
            ]);
        $this->post('/app/soporte/tickets', ['subject' => 'Ticket empresa uno', 'message' => 'Prueba de cambio'])->assertStatus(303);
        $ticket = SupportTicket::sole();
        $this->assertEquals(1, $ticket->company_id);
        $this->post('/app/empresa', ['company_id' => 2])->assertStatus(303);
        $this->get('/app/soporte')->assertOk()->assertJsonPath('props.tickets', [])
            ->assertJsonPath('props.activeCompany.id', 2)
            ->assertJsonPath('props.auth.user.tenant_access.mode', 'subscriber.user');
        $this->get("/app/soporte/tickets/$ticket->id")->assertNotFound();
        $this->post("/app/soporte/tickets/$ticket->id/messages", ['body' => 'Respuesta'])->assertNotFound();
        $this->get('/subscriber/users')->assertForbidden();
        $this->post('/app/empresa', ['company_id' => 9000])->assertNotFound();
        $this->get('/app/soporte')->assertOk()->assertJsonPath('props.activeCompany.id', 2);
    }

    public function test_revocation_blocks_writes_until_a_valid_company_is_selected(): void
    {
        DB::table('subscriber_user')->insert(['subscriber_id' => 2, 'user_id' => 1, 'role' => 'member', 'active' => true]);
        $this->asMember(1);
        $this->post('/app/empresa', ['company_id' => 2])->assertStatus(303);
        DB::table('subscriber_user')->where('user_id', 1)->where('subscriber_id', 2)->update(['active' => false]);
        $this->post('/app/soporte/tickets', ['subject' => 'Formulario anterior', 'message' => 'Empresa revocada'])
            ->assertConflict()->assertJsonPath('props.activeCompany', null)
            ->assertJsonCount(1, 'props.availableCompanies')->assertJsonPath('props.home_url', '/app');
        $this->assertDatabaseCount('support_tickets', 0);
        $this->post('/app/empresa', ['company_id' => 2])->assertNotFound();
        $this->get('/app')->assertOk()->assertJsonPath('props.company.id', 1);
        $this->get('/app/soporte')->assertOk()->assertJsonPath('props.activeCompany.id', 1);
        DB::table('subscribers')->where('id', 1)->update(['active' => false]);
        $this->get('/app')->assertConflict()->assertJsonPath('props.home_url', '/')
            ->assertJsonPath('props.availableCompanies', []);
    }

    public function test_hub_support_and_dgii_use_the_same_selected_company(): void
    {
        (require base_path('database/migrations/2026_02_10_044233_create_dgii_certificates_table.php'))->up();
        (require base_path('database/migrations/2026_02_10_231112_create_dgii_company_settings_table.php'))->up();
        DB::connection()->getPdo()->sqliteCreateFunction('FIELD', static fn ($value, ...$options) => array_search($value, $options, true) + 1, -1);
        DB::table('subscriber_user')->insert(['subscriber_id' => 2, 'user_id' => 1, 'role' => 'member', 'active' => true]);
        DB::table('services')->insert(['slug' => 'certificacion-emisor-electronico', 'title' => 'Certificación']);
        $service = DB::table('services')->insertGetId(['slug' => 'api-facturacion-electronica', 'title' => 'Facturación', 'active' => true]);
        foreach ([1, 2] as $id) {
            $subscription = DB::table('subscriptions')->insertGetId(['subscriber_id' => $id, 'status' => 'active']);
            DB::table('subscription_items')->insert(['subscription_id' => $subscription, 'service_id' => $service, 'status' => 'active']);
        }
        $this->asMember(1);
        foreach ([2, 1] as $id) {
            $this->post('/app/empresa', ['company_id' => $id])->assertStatus(303);
            foreach (['/app' => 'App/Home', '/app/soporte' => 'Subscriber/Support/Index',
                '/erp/services/api-facturacion' => 'LaudaERP/ApiFacturacion/Index'] as $url => $component) {
                $response = $this->get($url, ['X-Inertia-Partial-Component' => $component, 'X-Inertia-Partial-Data' => 'company,activeCompany']);
                $response->assertOk()->assertJsonPath('props.company.id', $id)->assertJsonPath('props.activeCompany.id', $id);
            }
            $home = $this->get('/app', ['X-Inertia-Partial-Component' => 'App/Home', 'X-Inertia-Partial-Data' => 'groups'])->assertOk();
            $tools = collect($home->json('props.groups'))->firstWhere('key', 'herramientas_fiscales')['solutions'];
            $urls = array_column($tools, 'launch_url', 'key');
            $this->assertSame('/erp/services/api-facturacion', $urls['facturacion']);
            if ($id === 2) {
                $this->assertArrayNotHasKey('certificacion', $urls);
                foreach (['', '/certificados', '/endpoints'] as $suffix) {
                    $this->get('/erp/services/certificacion-emisor'.$suffix)->assertForbidden();
                }
                $this->post('/erp/services/certificacion-emisor/token/generate')->assertForbidden();
                $this->put('/erp/services/certificacion-emisor/token/auto', ['enabled' => false])->assertForbidden();
                $this->assertDatabaseCount('dgii_company_settings', 0);

                continue;
            }
            $this->assertSame('/erp/services/certificacion-emisor', $urls['certificacion']);
            $this->put('/erp/services/certificacion-emisor/token/auto', ['enabled' => false])->assertRedirect();
            $this->assertDatabaseHas('dgii_company_settings', ['company_id' => $id, 'dgii_token_auto' => false]);
        }
    }

    public function test_fiscal_tools_open_from_home_and_recheck_role_and_entitlement_on_every_visit(): void
    {
        foreach ([
            '2026_02_10_044233_create_dgii_certificates_table',
            '2026_02_10_231112_create_dgii_company_settings_table',
            '2026_02_10_231201_create_dgii_endpoint_catalog_table',
            '2026_02_20_091446_create_tax_authorities_table',
            '2026_02_20_091812_create_compliance_obligation_templates_table',
            '2026_02_20_091853_create_company_compliance_settings_table',
            '2026_02_20_091927_create_tenant_obligations_table',
            '2026_02_20_092038_create_obligation_instances_table',
            '2026_02_20_092231_create_calendar_feeds_table',
        ] as $migration) {
            (require base_path('database/migrations/'.$migration.'.php'))->up();
        }
        Storage::fake('private');

        $subscription = DB::table('subscriptions')->insertGetId(['subscriber_id' => 1, 'status' => 'trialing']);
        foreach (['api-facturacion', 'certificacion-emisor-electronico', 'calendario-fiscal', 'cumplimiento-fiscal', 'erp-crm'] as $slug) {
            $service = DB::table('services')->insertGetId(['slug' => $slug, 'title' => $slug, 'active' => true]);
            DB::table('subscription_items')->insert(['subscription_id' => $subscription, 'service_id' => $service, 'status' => 'trialing']);
        }

        $this->asMember(2);
        $membership = DB::table('subscriber_user')->where('user_id', 2)->where('subscriber_id', 1);
        $membership->update(['role' => 'admin']);
        $readTools = function (): array {
            $response = $this->get('/app', ['X-Inertia-Partial-Component' => 'App/Home', 'X-Inertia-Partial-Data' => 'groups'])->assertOk();
            $group = collect($response->json('props.groups'))->firstWhere('key', 'herramientas_fiscales');

            return array_column($group['solutions'] ?? [], 'launch_url', 'key');
        };
        $urls = $readTools();
        $this->assertSame([
            'facturacion' => '/erp/services/api-facturacion/electronica',
            'certificacion' => '/erp/services/certificacion-emisor',
            'calendario' => '/erp/services/calendario-fiscal',
            'cumplimiento_fiscal' => '/erp/services/cumplimiento-fiscal',
        ], $urls);
        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertJsonPath('props.company.id', 1);
        }

        $membership->update(['role' => 'member']);
        $this->assertArrayNotHasKey('certificacion', $readTools());
        $this->get($urls['facturacion'])->assertOk()->assertJsonPath('props.dgiiToken.enabled', false);
        $this->post($urls['certificacion'].'/endpoints')->assertForbidden();
        $this->post($urls['certificacion'].'/certificados')->assertForbidden();

        DB::table('subscription_items')->where('subscription_id', $subscription)->update(['status' => 'pending']);
        $this->assertSame([], $readTools());
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/erp/services/api-facturacion/fiscal-documents')->assertForbidden();
    }

    public function test_another_company_cannot_be_selected_by_id(): void
    {
        $this->asMember(2);
        $this->post('/app/empresa', ['company_id' => 2])->assertNotFound();
        $this->postJson('/app/empresa', ['company_id' => 'invalid'])->assertUnprocessable();
        $this->get('/app/soporte')->assertOk()->assertJsonCount(1, 'props.availableCompanies')
            ->assertJsonPath('props.activeCompany.id', 1);
    }

    public function test_a_new_account_can_still_enter_onboarding(): void
    {
        foreach ([
            '2026_08_22_000001_create_diagnosis_assessments_table',
            '2026_08_22_000002_create_diagnosis_access_requests_table',
            '2026_08_30_213000_add_active_lifecycle_to_diagnosis_assessments_table',
        ] as $migration) {
            (require base_path('database/migrations/'.$migration.'.php'))->up();
        }

        DB::table('users')->insert([
            'id' => 4, 'name' => 'New account', 'role' => 'subscriber',
            'email' => 'new@example.invalid', 'email_verified_at' => now(), 'password' => 'unused',
        ]);
        $this->asMember(4);

        $this->get('/app')->assertRedirect('/onboarding');
        $this->get('/onboarding')->assertOk()->assertJsonPath('component', 'Onboarding/AppHub');
    }
}
