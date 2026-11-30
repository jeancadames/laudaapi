<?php

namespace App\Services\BusinessIdentity;

use App\Models\Company;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class SocialLeadDestination
{
    public function __construct(private ManagedPilotAccess $access, private IdentityRegistry $registry) {}

    public function authorize(string $token): array
    {
        $source = $this->access->verify('social', $token, 'social-lead-dispatch');
        $reference = $source['lead_reference'] ?? null;
        $lead = $source['lead'] ?? null;
        abort_unless(is_string($reference) && Str::isUuid($reference) && is_array($lead), 422);

        $company = Company::findOrFail($source['central_company_id']);
        $user = User::findOrFail($source['central_user_id']);
        $this->access->authorize($user, $company, 'crm');
        try {
            $destination = $this->registry->binding('crm', $company->id, $user->id);
        } catch (HttpExceptionInterface $exception) {
            if (! in_array($exception->getStatusCode(), [403, 409], true)) {
                throw $exception;
            }

            $this->requireCrmLink($exception->getStatusCode());
        }

        abort_unless($destination['central_subscriber_id'] === $source['central_subscriber_id'], 409);
        if (! DB::table('business_identity_members')->where('link_id', $destination['link_id'])
            ->where('central_user_id', $user->id)->whereNotNull('ready_at')->exists()) {
            $this->requireCrmLink(409);
        }

        $peer = app(CentralIdentityService::class)->peer('crm');
        $token = (new IdentityToken($peer['secret']))->encode(
            config('business_identity.issuer'), 'crm', 'social-lead-intake',
            [...$destination, 'lead_reference' => $reference, 'lead' => $lead], now()->timestamp, 30,
        );

        $service = Service::where('service_key', 'crm')->firstOrFail();

        return [
            'url' => $peer['url'].'/api/integrations/social/managed-leads',
            'token' => $token,
            'launch_url' => IdentityFlow::origin(config('business_identity.issuer'))
                .route('business.identity.launch', ['company' => $company, 'service' => $service->slug], false),
        ];
    }

    private function requireCrmLink(int $status): never
    {
        throw new HttpResponseException(response()->json([
            'code' => 'needs_link',
            'message' => 'Vincula CRM con esta empresa en LAUDA.',
        ], $status)->header('Cache-Control', 'private, no-store'));
    }
}
