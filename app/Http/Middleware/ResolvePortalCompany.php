<?php

namespace App\Http\Middleware;

use App\Services\Subscribers\PortalCompanySelection;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolvePortalCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('app', 'app/*', 'diagnostico/*', 'mi-diagnostico', 'erp', 'erp/*', 'subscriber', 'subscriber/*', 'business/identity')
            || ! $request->hasSession()) {
            return $next($request);
        }

        $user = $request->user();
        if ($user?->role !== 'subscriber' || ! $user->hasVerifiedEmail()) {
            return $next($request);
        }

        $key = PortalCompanySelection::sessionKey($user);
        $companyId = $request->session()->get($key);
        if ($companyId === null) {
            return $next($request);
        }

        $company = PortalCompanySelection::companies($user)->find($companyId);
        if (! $company) {
            $request->attributes->set('portal_company_unavailable', true);
            if ($request->routeIs('app.company.select')) {
                return $next($request);
            }

            // A stale form must never run against an alternative company.
            abort_unless($request->routeIs('app.gateway') && $request->isMethod('GET'), 409, 'El acceso a la empresa seleccionada cambió.');
            $company = PortalCompanySelection::companies($user)->orderByDesc('subscriber_user.id')->first();
            abort_unless($company, 409, 'No hay una empresa activa disponible.');
            $request->session()->put($key, $company->id);
            $request->attributes->remove('portal_company_unavailable');
        }

        $request->attributes->set('portal_company_user', (int) $user->id);
        $request->attributes->set('portal_company_id', (int) $company->id);
        $request->attributes->set('portal_subscriber_id', (int) $company->subscriber_id);

        return $next($request);
    }
}
