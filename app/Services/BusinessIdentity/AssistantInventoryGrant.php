<?php

namespace App\Services\BusinessIdentity;

use App\Models\Company;
use App\Models\Service;
use App\Models\User;
use App\Services\LaudaErp\ServiceAccessResolver;
use Illuminate\Support\Facades\DB;

final class AssistantInventoryGrant
{
    public function __construct(private ManagedPilotAccess $access, private IdentityRegistry $registry) {}

    public function issue(string $token): array
    {
        $source = $this->access->verify('asistente', $token, 'assist-stock-send');
        $sku = $source['sku'] ?? null;
        $branch = $source['pos_branch_id'] ?? null;
        $mappedCompany = $source['pos_company_id'] ?? null;
        abort_unless(is_string($sku) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $sku)
            && is_int($branch) && $branch > 0 && is_int($mappedCompany) && $mappedCompany > 0, 422);

        $company = Company::findOrFail($source['central_company_id']);
        $user = User::findOrFail($source['central_user_id']);
        $pos = Service::where('service_key', 'pos')->firstOrFail();
        abort_unless(app(ServiceAccessResolver::class)->userCanAccess($user, $company, $pos), 403);
        $binding = $this->registry->binding('pos', $company->id, $user->id);
        abort_unless($binding['central_subscriber_id'] === $source['central_subscriber_id']
            && $binding['local_company_id'] === $mappedCompany
            && DB::table('business_identity_members')->where('link_id', $binding['link_id'])
                ->where('central_user_id', $user->id)->whereNotNull('ready_at')->exists(), 403);

        $peer = app(CentralIdentityService::class)->peer('pos');

        return [
            'url' => $peer['url'].'/api/integrations/assistant/pilot-inventory',
            'token' => (new IdentityToken($peer['secret']))->encode(
                (string) config('business_identity.issuer'), 'pos', 'assist-stock-read',
                [...$binding, 'pos_branch_id' => $branch, 'sku' => $sku], now()->timestamp, 30,
            ),
        ];
    }
}
