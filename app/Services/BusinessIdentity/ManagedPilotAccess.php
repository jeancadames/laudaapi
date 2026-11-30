<?php

namespace App\Services\BusinessIdentity;

use App\Models\Company;
use App\Models\Service;
use App\Models\User;
use App\Services\LaudaErp\ServiceAccessResolver;
use Illuminate\Support\Facades\DB;

final class ManagedPilotAccess
{
    public const SERVICES = ['social', 'crm', 'tesoreria', 'rrhh', 'asistente'];

    public static function includes(Company $company, string $service): bool
    {
        return in_array((int) $company->id, config('business_identity.'.$service.'_pilot_company_ids', []), true);
    }

    public function authorize(User $user, Company $company, string $key): void
    {
        $role = app(CentralMembership::class)->role($user, $company);
        $service = Service::where('service_key', $key)->first();

        abort_unless(config('business_identity.enabled') && self::includes($company, $key)
            && in_array($role, ['owner', 'admin', 'member'], true)
            && $service && app(ServiceAccessResolver::class)->userCanAccess($user, $company, $service), 403);
    }

    public function verify(string $key, string $token, ?string $purpose = null): array
    {
        $peer = app(CentralIdentityService::class)->peer($key);
        $issuer = (string) config('business_identity.issuer');

        try {
            $claims = (new IdentityToken($peer['secret']))->decode($token, $key, $issuer, $purpose ?? $key.'-access', now()->timestamp);
            $data = $claims['data'];
            IdentityToken::assertBinding($data);
        } catch (\InvalidArgumentException) {
            abort(403);
        }

        abort_unless($data['service'] === $key, 403);
        $company = Company::find($data['central_company_id']);
        $user = User::find($data['central_user_id']);
        abort_unless($company && $user && (int) $company->subscriber_id === $data['central_subscriber_id'], 403);
        $this->authorize($user, $company, $key);
        app(IdentityRegistry::class)->assertCurrent($data);
        abort_unless(DB::table('business_identity_members')->where('link_id', $data['link_id'])
            ->where('central_user_id', $user->id)->whereNotNull('ready_at')->exists(), 403);

        return $data;
    }
}
