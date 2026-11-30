<?php

namespace App\Http\Responses;

use App\Http\Middleware\HandleInertiaRequests;
use App\Services\BusinessIdentity\CentralMembership;
use App\Services\Subscribers\CompanyContextResolver;
use App\Services\Subscribers\PortalCompanySelection;
use App\Services\Subscribers\TenantAccessService;
use Illuminate\Http\Request;
use Inertia\ResponseFactory;
use Symfony\Component\HttpFoundation\Response;

final class PortalErrorResponse
{
    public function respond(Request $request, Response $response): Response
    {
        $status = $response->getStatusCode();

        if (! $request->is('app', 'app/*', 'diagnostico/*', 'mi-diagnostico', 'erp', 'erp/*', 'subscriber', 'subscriber/*')
            || $request->expectsJson()
            || str_contains((string) $response->headers->get('Content-Type'), 'json')
            || $response->headers->has('X-Inertia-Location')
            || ! in_array($status, [403, 404, 409], true)) {
            return $response;
        }

        $user = $request->user();
        if ($user?->role !== 'subscriber') {
            return $response;
        }

        [$code, $title, $message] = match ($status) {
            403 => ['access_denied', 'Acceso no disponible', 'Tu cuenta no tiene acceso a esta página.'],
            404 => ['not_found', 'Página no disponible', 'El enlace puede haber cambiado o el recurso ya no está disponible.'],
            409 => ['context_conflict', 'Revisa el acceso a tu empresa', 'No pudimos completar esta acción. Vuelve al portal para continuar.'],
        };

        if ($status === 403 && $request->attributes->get('portal_error_reason') === 'subscription_required') {
            [$code, $title, $message] = [
                'subscription_required',
                'Se necesita un plan activo',
                'Pide a la persona que administra tu empresa que revise el plan, o escribe a Soporte.',
            ];
        }

        $options = $user->hasVerifiedEmail() ? PortalCompanySelection::options($user) : [];
        $company = $request->attributes->get('portal_company_unavailable') ? null : app(CompanyContextResolver::class)->resolve($user);
        $membershipRole = $company ? app(CentralMembership::class)->role($user, $company) : null;

        $companyUnavailable = $status === 409 && $membershipRole === null;
        if ($companyUnavailable && $options === []) {
            $message = 'No pudimos identificar una empresa activa para tu cuenta.';
        }

        // Use only the layout context so request-specific shared props cannot mask the error.
        $inertia = new ResponseFactory;
        $inertia->version(fn () => app(HandleInertiaRequests::class)->version($request));
        $error = $inertia->render('App/PortalError', [
            'auth' => ['user' => [
                ...$user->only(['id', 'name', 'email', 'role']),
                'tenant_access' => [
                    'mode' => in_array($membershipRole, ['owner', 'admin'], true)
                        ? TenantAccessService::SUBSCRIBER_ADMIN
                        : TenantAccessService::SUBSCRIBER_USER,
                ],
            ]],
            'availableCompanies' => $options,
            'activeCompany' => $membershipRole === null ? null : $company->only(['id', 'name']),
            'errors' => (object) [],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'status' => $status,
            'code' => $code,
            'title' => $title,
            'message' => $message,
            'home_url' => route($companyUnavailable && $options === [] ? 'home' : 'app.gateway', absolute: false),
            'home_label' => $companyUnavailable && $options === [] ? 'Ir a la portada' : 'Volver al portal',
            'support_url' => $membershipRole === null ? null : route('app.support.index', absolute: false),
        ])->toResponse($request);
        $error->setStatusCode($status);
        $error->headers->set('Cache-Control', 'private, no-store');
        $error->setVary('X-Inertia', false);

        return $error;
    }
}
