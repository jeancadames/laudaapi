<?php

namespace App\Services\Ecosystem;

use App\Models\Company;
use App\Models\User;
use App\Services\BusinessIdentity\CentralMembership;
use App\Services\Entitlements\SubscriberEntitlements;

final class FiscalPortalTools
{
    private const TOOLS = [
        'facturacion' => ['Facturación electrónica', 'Consulta los comprobantes electrónicos recibidos y su procesamiento.', [
            'api-facturacion-electronica' => 'api-facturacion.index',
            'api-facturacion' => 'api-facturacion.electronica',
        ]],
        'certificacion' => ['Certificación de emisor DGII', 'Configura certificados, ambiente y pruebas de emisión ante la DGII.', [
            'certificacion-emisor-electronico' => 'certificacion-emisor.index',
            'api-facturacion-electronica' => 'certificacion-emisor.index',
        ]],
        'calendario' => ['Calendario fiscal', 'Consulta las fechas de declaraciones y pagos de tu empresa.', ['calendario-fiscal' => 'calendario-fiscal.index']],
        'cumplimiento_fiscal' => ['Seguimiento de obligaciones fiscales', 'Consulta el estado de las obligaciones fiscales por período.', ['cumplimiento-fiscal' => 'cumplimiento-fiscal.index']],
    ];

    public static function canManageCertification(?string $role): bool
    {
        return in_array($role, ['owner', 'admin'], true);
    }

    public function available(User $user, Company $company): array
    {
        $role = app(CentralMembership::class)->role($user, $company);
        if ($role === null) {
            return [];
        }

        $services = app(SubscriberEntitlements::class)->erpServicesForSubscriber($company->subscriber_id)->keyBy('slug');
        $tools = [];
        foreach (self::TOOLS as $key => [$title, $description, $destinations]) {
            if ($key === 'certificacion' && ! self::canManageCertification($role)) {
                continue;
            }

            foreach ($destinations as $slug => $route) {
                if ($service = $services->get($slug)) {
                    $tools[$key] = [
                        'key' => $key, 'title' => $title, 'description' => $description,
                        'service_key' => $key, 'service_id' => $service->id, 'first_wave' => false,
                        'integration' => 'internal', 'integration_ready' => true, 'entitled' => true,
                        'state' => 'active', 'connection_state' => 'not_required', 'connection_action' => 'open',
                        'launch_url' => route('erp.services.'.$route, absolute: false), 'connect_url' => null, 'target_url' => null,
                    ];
                    break;
                }
            }
        }

        return $tools;
    }
}
