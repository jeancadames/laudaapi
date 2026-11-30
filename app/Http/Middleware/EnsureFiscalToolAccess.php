<?php

namespace App\Http\Middleware;

use App\Services\Ecosystem\FiscalPortalTools;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureFiscalToolAccess
{
    public function handle(Request $request, Closure $next, string $tool): Response
    {
        // EnsureErpAccess has resolved the company for this request.
        $tools = app(FiscalPortalTools::class)->available($request->user(), app('currentCompany'));
        abort_unless(isset($tools[$tool]), 403);

        return $next($request);
    }
}
