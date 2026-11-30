<?php

use App\Http\Middleware\AdminDataBiDeclarationJson;
use App\Http\Middleware\BusinessIdentityResponse;
use App\Http\Middleware\DataBiDeclarativeReviewAudience;
use App\Http\Middleware\DataBiDeclarativeReviewJson;
use App\Http\Middleware\DataBiTenantDeclarationJson;
use App\Http\Middleware\EnsureActivationAccepted;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\EnsureAppHubOnboarded;
use App\Http\Middleware\EnsureErpAccess;
use App\Http\Middleware\EnsureServiceEntitled;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveCompanyFromHost;
use App\Http\Middleware\ResolveCompanyFromSubdomain;
use App\Http\Middleware\ResolvePortalCompany;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Responses\DataBiDeclarativeReviewErrors;
use App\Http\Responses\PortalErrorResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * ✅ OpenSSL Legacy Provider (OpenSSL 3.x)
 * - Dotenv llena $_ENV/$_SERVER, pero NO siempre getenv()
 * - OpenSSL usa getenv()/env real => forzamos putenv si existe en dotenv
 *
 * Requisito:
 *   .env => OPENSSL_CONF=/etc/ssl/openssl-legacy.cnf
 */

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/erp.php',
            __DIR__.'/../routes/admin.php',
            __DIR__.'/../routes/subscriber.php',
            __DIR__.'/../routes/portal_support.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('api')->group(base_path('routes/business_commercial_api.php'));
            // ✅ DGII WS: sin prefix /api, pero con middleware 'api' (stateless)
            Route::middleware('api')
                ->group(base_path('routes/dgii_ws.php'));

            Route::middleware('web')
                ->get('/{portalPath}', fn () => abort(404))
                ->where('portalPath', '(?:app|erp|subscriber)(?:/.*)?')
                ->fallback();
        },
    )

    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToPriorityList(EncryptCookies::class, BusinessIdentityResponse::class);

        // T4F-B3: errores JSON antes de web; canal autorizado antes de resolver IDs.
        $middleware->prependToPriorityList(
            EncryptCookies::class,
            DataBiDeclarativeReviewJson::class
        );
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            DataBiDeclarativeReviewAudience::class
        );

        // T4F-A: JSON y no-store también en errores auth/role/binding del GET Admin.
        $middleware->prependToPriorityList(
            EncryptCookies::class,
            AdminDataBiDeclarationJson::class
        );

        // T4D: envolver web/CSRF/auth/binding solo cuando la ruta registra este middleware.
        $middleware->prependToPriorityList(
            EncryptCookies::class,
            DataBiTenantDeclarationJson::class
        );

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'role' => RoleMiddleware::class,

            // ✅ acceso subscriber solo con activation aceptada
            'activation.accepted' => EnsureActivationAccepted::class,
            'apphub.onboarded' => EnsureAppHubOnboarded::class,

            // ✅ solo features con suscripción activa
            'subscription.active' => EnsureActiveSubscription::class,

            'entitled' => EnsureServiceEntitled::class,

            // ✅ agrega el nuevo (más claro)
            'service.entitled' => EnsureServiceEntitled::class,

            'erp.access' => EnsureErpAccess::class,

            'dgii.tenant' => ResolveCompanyFromHost::class,

            'tenant' => ResolveCompanyFromSubdomain::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            ResolvePortalCompany::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            return app(PortalErrorResponse::class)->respond($request, $response);
        });

        // B3 únicamente: también sanitizar fallos de BD durante auth/binding, antes del controlador.
        $exceptions->render(function (QueryException $error, Request $request) {
            if (! in_array(DataBiDeclarativeReviewJson::class, $request->route()?->middleware() ?? [], true)) {
                return null;
            }
            [$code, $message, $status] = DataBiDeclarativeReviewErrors::infrastructure($error);

            return DataBiDeclarativeReviewJson::error($code, $message, $status);
        });
    })->create();
