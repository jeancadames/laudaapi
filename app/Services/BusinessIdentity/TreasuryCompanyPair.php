<?php

namespace App\Services\BusinessIdentity;

use App\Models\Company;
use App\Models\Service;
use App\Models\User;
use App\Services\LaudaErp\ServiceAccessResolver;
use Illuminate\Support\Facades\DB;

final class TreasuryCompanyPair
{
    public function authorize(string $token): void
    {
        $peer = app(CentralIdentityService::class)->peer('tesoreria');
        try {
            $data = (new IdentityToken($peer['secret']))->decode(
                $token, 'tesoreria', (string) config('business_identity.issuer'), 'treasury-company-pair', now()->timestamp,
            )['data'];
        } catch (\InvalidArgumentException) {
            abort(403);
        }
        foreach (['central_company_id', 'bys_company_id', 'treasury_company_id', 'treasury_actor_id'] as $key) {
            abort_unless(is_int($data[$key] ?? null) && $data[$key] > 0, 403);
        }
        $company = Company::findOrFail($data['central_company_id']);
        abort_unless($company->active && ManagedPilotAccess::includes($company, 'tesoreria'), 403);

        $links = DB::table('business_identity_links')->where('central_company_id', $company->id)
            ->where('central_subscriber_id', $company->subscriber_id)->where('active', true);
        abort_unless((clone $links)->where('service', 'bys')->where('local_company_id', $data['bys_company_id'])->exists(), 403);
        $treasuryLink = $links->where('service', 'tesoreria')->where('local_company_id', $data['treasury_company_id'])->value('id');
        abort_unless($treasuryLink, 403);
        $centralUserId = DB::table('business_identity_members')->where('link_id', $treasuryLink)->where('local_user_id', $data['treasury_actor_id'])
            ->where('active', true)->whereNotNull('ready_at')->value('central_user_id');
        $actor = $centralUserId ? User::find($centralUserId) : null;
        $bys = Service::where('service_key', 'bys')->first();
        abort_unless($actor && $bys && app(ServiceAccessResolver::class)->userCanAccess($actor, $company, $bys), 403);
        app(ManagedPilotAccess::class)->authorize($actor, $company, 'tesoreria');
    }
}
