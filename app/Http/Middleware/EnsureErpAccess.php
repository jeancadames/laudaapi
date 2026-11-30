<?php

namespace App\Http\Middleware;

use App\Models\Subscription;
use App\Services\Subscribers\CompanyContextResolver;
use App\Services\Subscribers\SubscriberResolver;
use App\Services\Subscribers\TenantAccessService;
use Closure;
use Illuminate\Http\Request;

class EnsureErpAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        // ✅ Resolver subscriber real (pivot/company)
        $subscriberId = app(SubscriberResolver::class)->resolve($user);

        if (! $subscriberId) {
            $msg = 'No tienes acceso al ERP. Tu usuario no está asociado a un subscriber.';

            // ✅ Inertia/XHR: no redirects
            if ($request->expectsJson()) {
                abort(403, $msg);
            }

            return redirect('/')->with('error', $msg);
        }

        // ✅ Exigir suscripción activa/trialing (alineado a tu Entitlements)
        $hasSubscription = Subscription::query()
            ->where('subscriber_id', $subscriberId)
            ->whereIn('status', ['active', 'trialing'])
            ->exists();

        if (! $hasSubscription) {
            $msg = 'Tu suscripción no está activa. Verifica tu plan para acceder al ERP.';

            $access = app(TenantAccessService::class)->resolve($user, (int) $subscriberId);
            if ($request->expectsJson() || ! $access['can_manage_billing']) {
                $request->attributes->set('portal_error_reason', 'subscription_required');
                abort(403, $msg);
            }

            return redirect('/subscriber/subscription')->with('error', $msg);
        }

        $preferredCompanyId = (int) $request->attributes->get('resolved_company_id', 0);

        $company = app(CompanyContextResolver::class)
            ->resolve($user, (int) $subscriberId, $preferredCompanyId);

        if (! $company) {
            $msg = 'No se pudo resolver una empresa activa de forma inequívoca.';

            if ($request->expectsJson()) {
                abort(409, $msg);
            }

            return redirect()->route('app.gateway')->with('error', $msg);
        }

        $request->attributes->set('resolved_company_id', (int) $company->id);
        app()->instance('currentCompany', $company);

        // ✅ Útil para controllers (evita recalcular resolver)
        $request->attributes->set('resolved_subscriber_id', $subscriberId);

        return $next($request);
    }
}
