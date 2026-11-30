<?php

use App\Models\Branch;
use App\Models\Channel;
use App\Models\ChannelAccount;
use App\Models\Company;
use App\Models\User;
use App\Services\Integrations\Pos\PosIntegrationMapping;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\BusinessIdentityApplication;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$kind = getenv('PILOT_APP');
if ($kind === 'central') {
    require getenv('PILOT_CENTRAL').'/tests/Support/BusinessIdentityApplication.php';
    BusinessIdentityApplication::registerSqliteFunctions();
    BusinessIdentityApplication::centralSchema();
    DB::table('users')->insert(['id' => 1, 'name' => 'Actor piloto', 'email' => 'actor@pilot.invalid',
        'email_verified_at' => now(), 'password' => Hash::make('synthetic'), 'role' => 'subscriber']);
    DB::table('subscribers')->insert(['id' => 1, 'name' => 'Empresa piloto', 'slug' => 'piloto', 'active' => true]);
    DB::table('companies')->insert(['id' => 1, 'subscriber_id' => 1, 'name' => 'Empresa piloto', 'slug' => 'piloto', 'owner_user_id' => 1, 'active' => true]);
    DB::table('subscriber_user')->insert(['subscriber_id' => 1, 'user_id' => 1, 'role' => 'owner', 'active' => true]);
    DB::table('subscriptions')->insert(['id' => 1, 'subscriber_id' => 1, 'status' => 'active']);
    foreach (['pos', 'asistente'] as $service) {
        $id = DB::table('services')->insertGetId(['title' => $service, 'slug' => $service, 'service_key' => $service,
            'launch_mode' => 'external', 'external_url' => "https://{$service}.laudaapi.com", 'launch_path' => '/launch', 'active' => true]);
        DB::table('subscription_items')->insert(['subscription_id' => 1, 'service_id' => $id, 'status' => 'active']);
    }
} else {
    $options = ['--force' => true];
    if ($kind === 'pos') {
        DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', static fn (...$values) => max($values));
        $options['--path'] = collect(glob(database_path('migrations/*.php')))
            ->filter(fn ($path) => basename($path) <= '2026_07_31_190000_create_proposal_email_multitenant_tables.php'
                || str_contains(basename($path), 'business_identity'))
            ->map(fn ($path) => 'database/migrations/'.basename($path))->values()->all();
    }
    if (Artisan::call('migrate', $options) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
    User::factory()->create(['id' => 1, 'is_active' => true, 'is_admin' => false, 'role' => 'owner']);
    DB::table('companies')->insert([['id' => 1, 'owner_id' => 1, 'name' => 'Empresa piloto', 'is_active' => true],
        ['id' => 2, 'owner_id' => 1, 'name' => 'Empresa ajena', 'is_active' => true]]);
    DB::table('branches')->insert([['id' => 1, 'company_id' => 1, 'name' => 'Sucursal piloto', 'is_active' => true],
        ['id' => 2, 'company_id' => 2, 'name' => 'Sucursal ajena', 'is_active' => true]]);
    DB::table('branch_user')->insert(['branch_id' => 1, 'user_id' => 1, 'role' => 'owner', 'is_active' => true]);
    DB::table('users')->where('id', 1)->update(['current_company_id' => 1, 'current_branch_id' => 1]);
    if ($kind === 'pos') {
        foreach ([1, 2] as $id) {
            DB::table('products')->insert(['id' => $id, 'company_id' => $id, 'sku' => 'PILOTO-01', 'name' => 'Producto piloto',
                'is_active' => true, 'stock_tracking_mode' => 'product']);
            DB::table('warehouses')->insert(['id' => $id, 'company_id' => $id, 'branch_id' => $id, 'name' => 'Almacén piloto',
                'code' => 'A'.$id, 'type' => 'main', 'is_available_for_sale' => true, 'is_visible_to_sellers' => true, 'is_active' => true]);
            DB::table('warehouse_product_stocks')->insert(['company_id' => $id, 'branch_id' => $id, 'warehouse_id' => $id,
                'product_id' => $id, 'quantity_on_hand' => 6, 'quantity_available' => 6]);
        }
    } else {
        $channel = Channel::firstOrCreate(['channel_key' => 'whatsapp'], ['name' => 'WhatsApp', 'is_active' => true]);
        ChannelAccount::create(['channel_id' => $channel->id, 'company_id' => 1, 'branch_id' => 1,
            'name' => 'WhatsApp piloto', 'department_key' => 'sales', 'status' => 'active',
            'external_account_id' => '100000001', 'credential_source' => 'environment']);
        $mapping = app(PosIntegrationMapping::class);
        $company = Company::findOrFail(1);
        $branch = Branch::withoutGlobalScope('company')->findOrFail(1);
        $integration = $mapping->ensureIntegration($company);
        $integration->update(['status' => 'connected']);
        $mapping->linkCompany($integration, $company, 1);
        $mapping->linkBranch($integration, $branch, 1);
    }
}

$request = Request::create(config('app.url').'/business/identity');
$app->instance('request', $request);
$session = app('session.store');
$session->start();
$request->setLaravelSession($session);
Auth::loginUsingId(1);
$session->regenerateToken();
$session->save();
$encrypter = app('encrypter');
$cookie = $encrypter->encrypt(CookieValuePrefix::create($session->getName(), $encrypter->getKey()).$session->getId(), false);
echo json_encode(['cookie' => $session->getName().'='.rawurlencode($cookie), 'csrf' => $session->token()], JSON_THROW_ON_ERROR);
