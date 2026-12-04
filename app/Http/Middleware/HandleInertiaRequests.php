<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Models\Company;
use App\Models\CompanyTaxProfile;
use App\Models\DgiiCompanySetting;
use App\Models\DiagnosisAssessment;
use App\Models\Service;
use App\Models\TransformationCapabilityActivation;
use App\Services\BusinessIdentity\CentralMembership;
use App\Services\Dgii\DgiiCertificateRequirements;
use App\Services\Dgii\DgiiTokenManager;
use App\Services\Ecosystem\FiscalPortalTools;
use App\Services\Entitlements\SubscriberEntitlements;
use App\Services\Subscribers\CompanyContextResolver;
use App\Services\Subscribers\PortalCompanySelection;
use App\Services\Subscribers\SubscriberResolver;
use App\Services\Subscribers\TenantAccessService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        // Identity uses an explicit company and must not mutate the application's current context.
        if ($request->routeIs('business.identity.*')) {
            $identity = [...parent::share($request), 'name' => config('app.name'),
                'auth' => ['user' => $request->user()?->only(['id', 'name', 'email'])], 'flash' => []];

            if (! $request->routeIs('business.identity.index') || $request->user()?->role !== 'subscriber') {
                return $identity;
            }

            // El menú lateral es un complemento: si algún dato falla, la página
            // sigue funcionando con su marco propio.
            try {
                return [...$identity, ...$this->identityPortalShare($request)];
            } catch (\Throwable $exception) {
                report($exception);

                return $identity;
            }
        }

        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $user = $request->user();
        $isErp = str_starts_with($request->path(), 'erp');

        $resolvedSubscriberId = $user ? app(SubscriberResolver::class)->resolve($user) : null;
        $tenantAccess = $user
            ? app(TenantAccessService::class)->resolve($user, $resolvedSubscriberId)
            : null;

        // ✅ Instancia única (evita duplicidad nav + token)
        $entitlements = ($user && $isErp && $resolvedSubscriberId)
            ? app(SubscriberEntitlements::class)
            : null;

        $shared = parent::share($request);

        $user = $request->user();
        $company = null;

        if ($user?->role === 'subscriber' && $request->is('app', 'app/*', 'diagnostico/*', 'subscriber/*', 'erp/*')) {
            $company = app(CompanyContextResolver::class)->resolve($user, $resolvedSubscriberId);
        } elseif ($user?->company_id) {
            $company = Company::find($user->company_id);
        }

        $currency = $company?->currency ?? 'DOP';

        $dateFormat = match ($currency) {
            'USD', 'EUR' => 'MM/dd/yyyy',
            default => 'dd/MM/yyyy',
        };

        $locale = match ($currency) {
            'USD' => 'en-US',
            'EUR' => 'en-GB', // o el que tú quieras
            default => 'es-DO',
        };

        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'adminServiceCategories' => fn () => $user?->role === 'admin'
                ? Service::whereNull('parent_id')->orderBy('sort_order')->get(['slug', 'title'])
                    ->map(fn ($category) => ['title' => $category->title, 'href' => route('admin.services.index', $category->slug, false)])
                : [],
            'businessIdentityEnabled' => (bool) config('business_identity.enabled'),
            'canConfigureBusinessPackage' => function () use ($user, $tenantAccess) {
                if (! config('business_commercial.enabled') || $user?->role !== 'subscriber' || ! ($tenantAccess['can_manage_billing'] ?? false)) {
                    return false;
                }

                $company = app(CompanyContextResolver::class)->resolve($user);

                return $company && in_array(app(CentralMembership::class)->role($user, $company), ['owner', 'admin'], true);
            },
            'businessCommercialEnabled' => (bool) config('business_commercial.enabled'),
            'businessImplementationEnabled' => config('business_commercial.enabled') && config('business_commercial.checkout_enabled') && config('business_commercial.implementation_enabled'),

            'quote' => [
                'message' => trim($message),
                'author' => trim($author),
            ],

            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'warning' => fn () => $request->session()->get('warning'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
            ],

            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'subscriber_id' => $resolvedSubscriberId,
                    'tenant_access' => $tenantAccess,
                    'must_change_password' => (bool) $request->user()->must_change_password,
                    'password_changed_at' => $request->user()->password_changed_at,
                ] : null,
            ],

            'availableCompanies' => fn () => $user?->role === 'subscriber' && $user->hasVerifiedEmail()
                && $request->is('app', 'app/*', 'diagnostico/*', 'erp/*', 'subscriber/*') ? PortalCompanySelection::options($user) : [],
            'activeCompany' => function () use ($request) {
                $user = $request->user();

                if (! $user) {
                    return null;
                }

                if (! $request->is('subscriber*', 'erp*', 'app*', 'diagnostico/*')) {
                    return null;
                }

                $subscriberId = (int) (app(SubscriberResolver::class)->resolve($user) ?? 0);
                $preferredCompanyId = (int) $request->attributes->get('resolved_company_id', 0);

                $company = app(CompanyContextResolver::class)
                    ->resolve($user, $subscriberId, $preferredCompanyId);

                if (! $company || ($request->is('diagnostico/*') && ! app(CentralMembership::class)->role($user, $company))) {
                    return null;
                }

                $taxId = CompanyTaxProfile::query()
                    ->where('company_id', $company->id)
                    ->value('tax_id');

                return [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                    'ws_subdomain' => $company->ws_subdomain,
                    'tax_id' => $taxId,
                ];
            },

            'lauda360' => fn () => $this->lauda360Payload(
                $request,
                $user,
                $resolvedSubscriberId,
                $tenantAccess
            ),

            'menu' => ($user && $user->role === 'subscriber')
                ? fn () => $this->subscriberMenu($user)
                : null,

            // Puente del rediseño de paneles (Claude), pendiente de revisión de
            // Codex: pendientes por página para las insignias del menú.
            'panelPending' => $user?->role === 'admin'
                ? fn () => app(AdminDashboardController::class)->menuPending()
                : null,

            // ✅ Pasamos $entitlements para evitar re-instancia
            'nav' => fn () => $this->navPayload($request, $user, $resolvedSubscriberId, $entitlements),

            // ✅ Pasamos $entitlements para evitar re-instancia + queries duplicadas
            'dgiiToken' => fn () => $this->dgiiTokenPayload($request, $user, $resolvedSubscriberId, $entitlements),

            // ✅ NUEVO: requerido para el switch en el layout (badge header)
            'cert_requirements' => fn () => $this->certRequirementsPayload($request, $user, $resolvedSubscriberId),

            'sidebarOpen' => ! $request->hasCookie('sidebar_state')
                || $request->cookie('sidebar_state') === 'true',

            ...$shared,
            'appSettings' => [
                'currency' => $currency,
                'dateFormat' => $dateFormat,
                'locale' => $locale,
                'timezone' => $company?->timezone ?? 'America/Santo_Domingo',
            ],
        ]);
    }

    /**
     * «Conexiones Business» del cliente se muestra dentro del portal: solo lo que
     * necesita el menú lateral, con consultas de lectura y sin fijar empresa.
     *
     * Exige lo mismo que la lista de conexiones (correo verificado y membresía
     * activa en una empresa activa). Si no se cumple, no se comparte nada y la
     * página conserva su marco propio.
     */
    private function identityPortalShare(Request $request): array
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            return [];
        }

        $subscriberId = app(SubscriberResolver::class)->resolve($user);
        $company = $subscriberId
            ? app(CompanyContextResolver::class)->resolve($user, $subscriberId)
            : null;
        $membershipRole = $company ? app(CentralMembership::class)->role($user, $company) : null;
        if ($membershipRole === null) {
            return [];
        }

        $tenantAccess = app(TenantAccessService::class)->resolve($user, $subscriberId);
        $isTenantAdmin = ($tenantAccess['mode'] ?? null) === TenantAccessService::SUBSCRIBER_ADMIN;
        $commercial = (bool) config('business_commercial.enabled');

        return [
            'auth' => ['user' => [...$user->only(['id', 'name', 'email', 'role']), 'tenant_access' => ['mode' => $tenantAccess['mode'] ?? null]]],
            'availableCompanies' => fn () => PortalCompanySelection::options($user),
            // El menú muestra el nombre a todos y el RNC solo a quien administra la empresa.
            'activeCompany' => [
                'id' => $company->id,
                'name' => $company->name,
                ...($isTenantAdmin ? ['tax_id' => CompanyTaxProfile::query()->where('company_id', $company->id)->value('tax_id')] : []),
            ],
            // Mismas capacidades que el resto del portal (p. ej. «Branding e identidad»).
            'lauda360' => $this->identityLauda360($request, $user, $subscriberId, $tenantAccess),
            'businessIdentityEnabled' => (bool) config('business_identity.enabled'),
            'businessCommercialEnabled' => $commercial,
            'canConfigureBusinessPackage' => $commercial && ($tenantAccess['can_manage_billing'] ?? false)
                && in_array($membershipRole, ['owner', 'admin'], true),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** Si las capacidades no se pueden leer, el menú se muestra sin ese grupo opcional. */
    private function identityLauda360(Request $request, $user, ?int $subscriberId, array $tenantAccess): ?array
    {
        try {
            return $this->lauda360Payload($request, $user, $subscriberId, $tenantAccess);
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }

    private function lauda360Payload(
        Request $request,
        $user,
        ?int $resolvedSubscriberId,
        ?array $tenantAccess
    ): ?array {
        if (
            ! $user
            || ($user->role ?? null) !== 'subscriber'
            || ($tenantAccess['mode'] ?? null)
                !== TenantAccessService::SUBSCRIBER_ADMIN
            || ! (bool) ($tenantAccess['tenant_admin'] ?? false)
        ) {
            return null;
        }

        $subscriberId = (int) ($resolvedSubscriberId ?? 0);

        if ($subscriberId <= 0) {
            return null;
        }

        $preferredCompanyId = (int) $request->attributes->get(
            'resolved_company_id',
            0
        );

        $routeAssessment = $request->route('assessment');

        if (
            $preferredCompanyId <= 0
            && $routeAssessment instanceof DiagnosisAssessment
        ) {
            $preferredCompanyId = (int) (
                $routeAssessment->organization_id
                ?? 0
            );
        }

        $company = app(CompanyContextResolver::class)->resolve(
            $user,
            $subscriberId,
            $preferredCompanyId
        );

        if (! $company) {
            return null;
        }

        $activeCapabilities =
            TransformationCapabilityActivation::query()
                ->where('company_id', $company->id)
                ->where(
                    'status',
                    '!=',
                    TransformationCapabilityActivation::STATUS_CANCELLED
                )
                ->orderBy('capability_key')
                ->pluck('capability_key')
                ->unique()
                ->values()
                ->all();

        return [
            'company_id' => (int) $company->id,
            'active_capabilities' => $activeCapabilities,
        ];
    }

    private function navPayload(Request $request, $user, ?int $resolvedSubscriberId, ?SubscriberEntitlements $entitlements = null): array
    {
        if (! $user) {
            return ['erp' => []];
        }

        if (! str_starts_with($request->path(), 'erp')) {
            return ['erp' => []];
        }

        $subscriberId = (int) ($resolvedSubscriberId ?? 0);
        if ($subscriberId <= 0) {
            return ['erp' => []];
        }

        $entitlements ??= app(SubscriberEntitlements::class);

        $company = app(CompanyContextResolver::class)->resolve($user, $subscriberId);
        $role = $company ? app(CentralMembership::class)->role($user, $company) : null;

        return [
            'erp' => $entitlements->erpSidebarTree($subscriberId, FiscalPortalTools::canManageCertification($role)),
        ];
    }

    /**
     * ✅ Payload global: requisitos de certificados (solo /erp)
     * Esto evita que el layout dependa del controller de la vista actual.
     */
    private function certRequirementsPayload(Request $request, $user, ?int $resolvedSubscriberId): ?array
    {
        if (! $user) {
            return null;
        }

        if (! str_starts_with($request->path(), 'erp')) {
            return null;
        }

        $subscriberId = (int) ($resolvedSubscriberId ?? 0);
        if ($subscriberId <= 0) {
            return null;
        }

        $company = app(CompanyContextResolver::class)->resolve($user, $subscriberId);
        if (! $company) {
            return null;
        }

        /** @var DgiiCertificateRequirements $req */
        $req = app(DgiiCertificateRequirements::class);

        return $req->checkForCompany((int) $company->id);
    }

    /**
     * ✅ Payload para badge del token DGII (solo /erp)
     */
    private function dgiiTokenPayload(Request $request, $user, ?int $resolvedSubscriberId, ?SubscriberEntitlements $entitlements = null): ?array
    {
        if (! $user) {
            return null;
        }

        if (! str_starts_with($request->path(), 'erp')) {
            return null;
        }

        $subscriberId = (int) ($resolvedSubscriberId ?? 0);
        if ($subscriberId <= 0) {
            return null;
        }

        $entitlements ??= app(SubscriberEntitlements::class);

        $details = $entitlements->dgiiCapabilitiesDetails($subscriberId);

        if (! $details['enabled']) {
            return ['enabled' => false];
        }

        // ✅ bloquear el switch si está pending (PAGO)
        $company = app(CompanyContextResolver::class)->resolve($user, $subscriberId);
        if (! $company || ! FiscalPortalTools::canManageCertification(app(CentralMembership::class)->role($user, $company))) {
            return ['enabled' => false];
        }
        $canToggleAuto = ($details['enabled_by_item_status'] ?? null) !== 'pending';

        $base = [
            'enabled' => true,
            'enabled_by' => $details['enabled_by'],
            'enabled_services' => $details['enabled_services'],
            'enabled_by_item_status' => $details['enabled_by_item_status'],
            'can_toggle_auto' => $canToggleAuto,

            // ✅ si no hay setting, auto=false
            'auto' => false,

            'status' => 'expired',
            'secondsLeft' => 0,
            'expiresAt' => null,
            'lastError' => null,
            'lastRequestedAt' => null,
        ];

        $setting = DgiiCompanySetting::query()
            ->where('company_id', $company->id)
            ->first();

        if (! $setting) {
            return $base;
        }

        /** @var DgiiTokenManager $tm */
        $tm = app(DgiiTokenManager::class);

        $status = $tm->getTokenStatus($setting);

        // ✅ Fuente de verdad del modo auto
        $status['auto'] = (bool) $setting->dgii_token_auto;

        return array_merge(
            [
                'enabled' => true,
                'enabled_by' => $details['enabled_by'],
                'enabled_services' => $details['enabled_services'],
                'enabled_by_item_status' => $details['enabled_by_item_status'],
                'can_toggle_auto' => $canToggleAuto,
            ],
            $status
        );
    }

    private function subscriberMenu($user): array
    {
        $main = Service::query()
            ->whereNull('parent_id')
            ->where('active', true)
            ->whereJsonContains('roles', 'subscriber')
            ->orderBy('sort_order')
            ->get()
            ->map(function ($service) {
                return [
                    'title' => $service->title,
                    'href' => $service->href,
                    'icon' => $service->icon,
                    'badge' => $service->badge,
                    'children' => $service->children()
                        ->where('active', true)
                        ->whereJsonContains('roles', 'subscriber')
                        ->orderBy('sort_order')
                        ->get(['title', 'href', 'icon', 'badge'])
                        ->values(),
                ];
            })
            ->values();

        return [
            'main' => $main,
            'footer' => [
                [
                    'title' => 'Mi Suscripción',
                    'href' => '/subscriber/subscription',
                    'icon' => 'BadgeCheck',
                ],
            ],
        ];
    }
}
