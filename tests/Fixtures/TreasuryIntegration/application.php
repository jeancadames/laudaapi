<?php

use App\Enums\Treasury\Role;
use App\Models\Bys\BysAccountsPayableDocument;
use App\Models\Bys\BysAccountsPayablePayment;
use App\Models\Treasury\Access;
use App\Models\Treasury\BankAccount;
use App\Models\Treasury\Company;
use App\Models\Treasury\InboundReceipt;
use App\Models\Treasury\PaymentAttempt;
use App\Models\Treasury\PaymentConfirmation;
use App\Models\Treasury\RequestReservation;
use App\Models\User;
use App\Services\Bys\BysAccountsPayableDocumentService;
use App\Services\Bys\BysCompanyService;
use App\Services\Bys\BysPurchaseDocumentApprovalService;
use App\Services\Bys\BysPurchaseDocumentService;
use App\Services\Bys\BysPurchaseDocumentValidationService;
use App\Services\Bys\BysSupplierService;
use App\Services\Bys\BysTreasuryPayableService;
use App\Services\Treasury\IntegrationConnectionService;
use App\Services\Treasury\Integrations\CredentialService;
use App\Services\Treasury\PaymentAttemptService;
use App\Services\Treasury\PaymentConfirmationService;
use App\Services\Treasury\PaymentReturnService;
use App\Services\Treasury\RequestApprovalService;
use App\Services\Treasury\RequestFundService;
use App\Services\Treasury\RequestService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\ApprovalFixture;
use Tests\Support\BusinessIdentityApplication;
use Tests\Support\IntegrationFixture;
use Tests\Support\PartialPaymentFixture;
use Tests\Support\PaymentAttemptFixture;
use Tests\Support\PaymentReturnFixture;
use Tests\Support\ReceiptFixture;
use Tests\Support\RequestFundFixture;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function sessionCredentials($actor): array
{
    $request = Request::create(config('app.url').'/business/identity');
    app()->instance('request', $request);
    $session = app('session.store');
    $session->start();
    $request->setLaravelSession($session);
    Auth::loginUsingId($actor->id);
    $session->regenerateToken();
    $session->save();
    $key = app('encrypter')->getKey();
    $cookie = app('encrypter')->encrypt(CookieValuePrefix::create($session->getName(), $key).$session->getId(), false);

    return ['cookie' => $session->getName().'='.rawurlencode($cookie), 'csrf' => $session->token()];
}

$project = getenv('PILOT_APP');
$stage = $argv[1];
if ($stage === 'seed') {
    if ($project === 'central') {
        require getenv('PILOT_CENTRAL').'/tests/Support/BusinessIdentityApplication.php';
        BusinessIdentityApplication::registerSqliteFunctions();
        BusinessIdentityApplication::centralSchema();
        DB::table('users')->insert(['id' => 1, 'role' => 'subscriber', 'email' => 'owner@pilot.invalid', 'name' => 'Propietario piloto',
            'email_verified_at' => now(), 'password' => Hash::make('synthetic')]);
        $actor = User::findOrFail(1);
        DB::table('subscribers')->insert(['id' => 1, 'name' => 'Empresa piloto', 'slug' => 'piloto', 'active' => true]);
        DB::table('companies')->insert(['id' => 1, 'subscriber_id' => 1, 'name' => 'Empresa piloto', 'slug' => 'piloto', 'active' => true, 'owner_user_id' => 1]);
        DB::table('subscriber_user')->insert(['subscriber_id' => 1, 'user_id' => 1, 'role' => 'owner', 'active' => true]);
        DB::table('subscriptions')->insert(['id' => 1, 'subscriber_id' => 1, 'status' => 'active']);
        foreach (['bys' => 'ByS', 'tesoreria' => 'Tesorería'] as $slug => $title) {
            $id = DB::table('services')->insertGetId(['title' => $title, 'slug' => $slug, 'service_key' => $slug,
                'launch_mode' => 'external', 'external_url' => "https://{$slug}.laudaapi.com", 'launch_path' => '/launch', 'active' => true]);
            DB::table('subscription_items')->insert(['subscription_id' => 1, 'service_id' => $id, 'status' => 'active']);
        }
        $data = [];
    } else {
        if (Artisan::call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException('Migration failed for '.$project);
        }
        if ($project === 'bys') {
            $actor = User::factory()->withBysAccess()->create();
            $company = app(BysCompanyService::class)->primaryForOwner($actor->id);
            $supplier = app(BysSupplierService::class)->create($actor->id, $actor->id, [
                'name' => 'Proveedor de prueba', 'rnc' => '101000001', 'currencies' => ['DOP'],
            ]);
            $purchase = app(BysPurchaseDocumentService::class)->create($actor->id, $actor->id, [
                'supplier_id' => $supplier->id, 'document_type' => 'commercial_invoice', 'purchase_kind' => 'service',
                'supplier_invoice_number' => 'PILOTO-01', 'currency' => 'DOP', 'is_credit' => true, 'requires_accounts_payable' => true,
                'issue_date' => now()->toDateString(), 'lines' => [['description' => 'Servicio', 'quantity' => 1, 'unit_price_original' => 100, 'tax_rate' => 0]],
            ]);
            $purchase = app(BysPurchaseDocumentValidationService::class)->validate($purchase, $actor->id);
            $purchase = app(BysPurchaseDocumentApprovalService::class)->approve($purchase, $actor->id);
            $payable = app(BysAccountsPayableDocumentService::class)->createFromPurchaseDocument($purchase, $actor->id);
            $other = User::factory()->withBysAccess()->create();
            $otherCompany = app(BysCompanyService::class)->primaryForOwner($other->id);
            $data = ['company' => $company->id, 'other_company' => $otherCompany->id, 'payable' => $payable->id, 'supplier' => $supplier->id];
        } else {
            $f = RequestFundFixture::create();
            $actor = $f['actor'];
            $company = $f['company'];
            $connection = app(IntegrationConnectionService::class)->register($actor, $company,
                [...ReceiptFixture::connectionInput(), 'source_company_reference' => 'LAUDA-BYS-'.$argv[2], 'operations' => ['transfer']]);
            $key = app(CredentialService::class)->issue($actor, $company, $connection->reference, IntegrationFixture::key());
            $data = ['company' => $company->user_id, 'token' => $key['token'], 'reference' => $connection->reference];
        }
    }
    echo json_encode([...$data, ...sessionCredentials($actor)], JSON_THROW_ON_ERROR);
    exit;
}

if ($project === 'bys' && $stage === 'pull') {
    echo app(BysTreasuryPayableService::class)->pull((int) $argv[2]);
    exit;
}

if ($project === 'bys' && $stage === 'assert') {
    $payable = BysAccountsPayableDocument::findOrFail($argv[2]);
    $expected = $argv[3];
    foreach ([$payable->balance_original_amount, $payable->balance_base_amount, $payable->purchaseDocument->balance_original,
        $payable->supplierAccount->current_balance_original, $payable->supplier->current_balance_base] as $balance) {
        if ($balance !== $expected) {
            throw new RuntimeException("Expected balance {$expected}, got {$balance}");
        }
    }
    if (BysAccountsPayablePayment::count() !== (int) $argv[4]) {
        throw new RuntimeException('Unexpected number of payments');
    }
    exit;
}

if ($project !== 'treasury') {
    throw new RuntimeException('Unexpected scenario stage');
}
$receipt = InboundReceipt::sole();
$company = Company::where('user_id', $receipt->user_id)->sole();
$actor = User::findOrFail($company->created_by);
$accounts = BankAccount::where('user_id', $company->user_id)->get();
$f = ['company' => $company, 'actor' => $actor, 'date' => now()->toDateString(),
    'dop' => $accounts->firstWhere('currency', 'DOP')];
if ($stage === 'approve') {
    $reviewer = Access::where('user_id', $company->user_id)->where('role', Role::Analyst->value)->firstOrFail();
    $f['reviewer'] = User::findOrFail($reviewer->actor_user_id);
    $approvers = Access::where('user_id', $company->user_id)->where('role', Role::Approver->value)->orderBy('id')->pluck('actor_user_id');
    $f['first'] = User::findOrFail($approvers[0]);
    $f['second'] = User::findOrFail($approvers[1]);
    $revision = app(RequestService::class)->materialize($actor, $company, $receipt->reference,
        ['bank_id' => $f['dop']->bank_id, 'needed_on' => $f['date'], 'reason' => 'Preparación piloto']);
    ApprovalFixture::review($f, $revision);
    foreach (['first', 'second'] as $index => $approver) {
        app(RequestApprovalService::class)->decide($f[$approver], $company, $revision->request_id, ApprovalFixture::command($index + 1));
    }
    $f['revision'] = $revision;
    $schedule = app(RequestFundService::class)->planAndReserve($actor, $company, $revision->request_id, RequestFundFixture::command($f));
    $f['reservation'] = RequestReservation::where('schedule_id', $schedule->id)->sole();
    app(PaymentAttemptService::class)->start($actor, $company, $revision->request_id, PaymentAttemptFixture::command($f, $receipt->amount));
} elseif ($stage === 'confirm') {
    $attempt = PaymentAttempt::sole();
    $input = PartialPaymentFixture::confirmation($f, $attempt, $argv[2], (int) $argv[3]);
    app(PaymentConfirmationService::class)->confirmPart($actor, $company, $attempt->id, $input);
} elseif ($stage === 'return') {
    $confirmation = PaymentConfirmation::oldest('sequence')->firstOrFail();
    app(PaymentReturnService::class)->record($actor, $company, $confirmation->id,
        PaymentReturnFixture::command($f, $confirmation, $argv[2], (int) $argv[3]));
} else {
    throw new RuntimeException('Unknown stage '.$stage);
}
