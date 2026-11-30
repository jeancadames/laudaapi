<?php

require __DIR__.'/business_identity.php';
require __DIR__.'/business_quotes.php';

use App\Http\Controllers\ActivationController;
use App\Http\Controllers\ActivationRequestController;
use App\Http\Controllers\AppGatewayController;
use App\Http\Controllers\AppHubBrandingActivationController;
use App\Http\Controllers\AppHubBrandingController;
use App\Http\Controllers\AppHubBrandingLifecycleController;
use App\Http\Controllers\AppHubDataBiInformationRequirementsController;
use App\Http\Controllers\AppHubDataBiTenantDeclarationController;
use App\Http\Controllers\AppHubDataTransformationBiCommercialEngagementController;
use App\Http\Controllers\AppHubDataTransformationBiController;
use App\Http\Controllers\AppHubDataTransformationBiDefinitionReviewController;
use App\Http\Controllers\AppHubDataTransformationBiRequestController;
use App\Http\Controllers\AppHubDataTransformationBiSourceWorkspaceController;
use App\Http\Controllers\AppHubDiagnosisController;
use App\Http\Controllers\AppHubOnboardingController;
use App\Http\Controllers\AppHubTransformationController;
use App\Http\Controllers\ContactRequestController;
use App\Http\Controllers\DataBiDeclarativeReviewController;
use App\Http\Controllers\Diagnosis\BrandingIdentityActivationController;
use App\Http\Controllers\Diagnosis\BrandingIdentityDecisionController;
use App\Http\Controllers\Diagnosis\DiagnosisDeliverableValidationController;
use App\Http\Controllers\Diagnosis\DiagnosisDetailedRoadmapController;
use App\Http\Controllers\Diagnosis\DiagnosisExpandedReportController;
use App\Http\Controllers\Diagnosis\DiagnosisInvitationController;
use App\Http\Controllers\Diagnosis\DigitalDiagnosisController;
use App\Http\Controllers\Diagnosis\AdoptionController;
use App\Http\Controllers\Diagnosis\TransformationImplementationPlanController;
use App\Http\Controllers\Marketing\ServiceCatalogController;
use App\Http\Controllers\PortalCompanyController;
use App\Http\Middleware\DataBiDeclarativeReviewAudience;
use App\Http\Middleware\DataBiDeclarativeReviewJson;
use App\Http\Middleware\DataBiTenantDeclarationJson;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Public / Marketing
|--------------------------------------------------------------------------
| Landing + formularios públicos (sin auth).
*/

// Landing principal LaudaAPI
Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

Route::middleware(['auth', 'verified'])
    ->prefix('diagnostico')
    ->name('diagnosis.')
    ->group(function (): void {
        Route::get('/{assessment}', [DigitalDiagnosisController::class, 'show'])
            ->name('show');

        Route::get('/{assessment}/ruta', [AdoptionController::class, 'show'])->name('adoption');
        Route::post('/{assessment}/ruta', [AdoptionController::class, 'save'])->name('adoption.save');
        Route::get('/{assessment}/documentos/{type}/{version}/pdf', [AdoptionController::class, 'download'])
            ->whereIn('type', ['diagnostico', 'ampliado', 'roadmap', 'plan'])->whereNumber('version')->name('pdf');

        Route::patch('/{assessment}', [DigitalDiagnosisController::class, 'update'])
            ->name('update');

        Route::post('/{assessment}/submit', [DigitalDiagnosisController::class, 'submit'])
            ->name('submit');
    });

// Catálogo público de soluciones
Route::get('/servicios', ServiceCatalogController::class)->name('services.index');
Route::get('/servicios/{clave}', [ServiceCatalogController::class, 'show'])
    ->where('clave', '[a-z0-9-]+')->name('services.show');

/** Contact request route público */
Route::post('/contact', [ContactRequestController::class, 'store'])->name('contact.store');

/** Activation 30 days free request route público */
Route::post('/activation', [ActivationRequestController::class, 'store'])->name('activation.store');

/*
|--------------------------------------------------------------------------
| Legal pages público
|--------------------------------------------------------------------------
*/
Route::get('/legal', fn () => Inertia::render('Legal/Index'))->name('legal.index');
Route::get('/legal/terminos', fn () => Inertia::render('Legal/Terms'))->name('legal.terms');
Route::get('/legal/privacidad', fn () => Inertia::render('Legal/Privacy'))->name('legal.privacy');

/*
|--------------------------------------------------------------------------
| Activation link signed
|--------------------------------------------------------------------------
| Link firmado para aceptar activación público, protegido por signed.
*/
Route::get('/activations/{activation}/accept', [ActivationController::class, 'accept'])
    ->name('activations.accept')
    ->middleware('signed');

/*
|--------------------------------------------------------------------------
| Authenticated sin rol
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::get('/activation-requests/{activation}', [ActivationRequestController::class, 'show'])
        ->name('activation.show');
});

require __DIR__.'/settings.php';

// BEGIN LAUDA360 DIAGNOSIS ROUTES
Route::middleware(['auth'])
    ->prefix('diagnostico')
    ->name('diagnosis.')
    ->group(function (): void {
        Route::get(
            '/{assessment}/informe-ampliado',
            [DiagnosisExpandedReportController::class, 'show']
        )->name('expanded_report.show');

        Route::get(
            '/{assessment}/roadmap-detallado',
            [DiagnosisDetailedRoadmapController::class, 'show']
        )->name('detailed_roadmap.show');

        Route::post(
            '/{assessment}/capacidades/branding-identidad/activar',
            [BrandingIdentityActivationController::class, 'store']
        )->name('capabilities.branding_identity.activate');

        Route::post(
            '/{assessment}/capacidades/branding-identidad/ahora-no',
            [BrandingIdentityDecisionController::class, 'decline']
        )->name('capabilities.branding_identity.decline');

        Route::get(
            '/{assessment}/plan-implementacion',
            [TransformationImplementationPlanController::class, 'show']
        )->name('implementation_plan.show');

        Route::post(
            '/{assessment}/entregables/{deliverable}/revisar',
            [DiagnosisDeliverableValidationController::class, 'review']
        )->name('deliverable.review');

        Route::post(
            '/{assessment}/entregables/{deliverable}/validar',
            [DiagnosisDeliverableValidationController::class, 'validateDocument']
        )->name('deliverable.validate');

        Route::post(
            '/{assessment}/entregables/{deliverable}/solicitar-ajuste',
            [DiagnosisDeliverableValidationController::class, 'requestAdjustment']
        )->name('deliverable.adjustment');

    });
// END LAUDA360 DIAGNOSIS ROUTES

// BEGIN LAUDA360 DIAGNOSIS ACCESS ROUTES
Route::get(
    '/diagnostico-invitacion/{access}',
    [DiagnosisInvitationController::class, 'accept']
)
    ->name('diagnosis.invitation.accept');

Route::middleware(['auth', 'verified'])
    ->group(function () {
        Route::get(
            '/diagnostico-acceso/{access}/password',
            [DiagnosisInvitationController::class, 'password']
        )->name('diagnosis.access.password.show');

        Route::post(
            '/diagnostico-acceso/{access}/password',
            [DiagnosisInvitationController::class, 'storePassword']
        )->name('diagnosis.access.password.store');

        Route::get(
            '/mi-diagnostico',
            [DiagnosisInvitationController::class, 'resume']
        )->name('diagnosis.resume');
    });
// END LAUDA360 DIAGNOSIS ACCESS ROUTES

// BEGIN APP HUB S10-F4.6 V6
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/onboarding', [AppHubOnboardingController::class, 'show'])
        ->name('app.onboarding.show');
    Route::post('/onboarding', [AppHubOnboardingController::class, 'store'])
        ->name('app.onboarding.store');
});
// END APP HUB S10-F4.6 V6

Route::post('/app/empresa', PortalCompanyController::class)
    ->middleware(['auth', 'verified', 'role:subscriber'])->name('app.company.select');

/* LAUDA 360 · gateway post-Go-Live */
Route::middleware(['auth', 'verified'])
    ->get('/app', AppGatewayController::class)
    ->name('app.gateway');

Route::middleware(['auth', 'verified'])
    ->get('/app/control', AppGatewayController::class)
    ->name('app.control');

Route::middleware(['auth', 'verified'])
    ->get(
        '/app/transformacion-360',
        AppHubTransformationController::class
    )
    ->name('app.transformation.show');

Route::middleware(['auth', 'verified'])
    ->get(
        '/app/transformacion-360/datos-bi',
        AppHubDataTransformationBiController::class
    )
    ->name('app.transformation.data_bi.show');

/* D2F-T3D2 · Cuestionario declarativo de solo lectura */
Route::middleware(['auth', 'verified'])
    ->get(
        '/app/transformacion-360/datos-bi/requerimientos/{implementationRequest}',
        AppHubDataBiInformationRequirementsController::class
    )
    ->whereNumber('implementationRequest')
    ->name('app.transformation.data_bi.information_requirements.show');

/* D2F-T4F-B3 · Consulta/respuesta de aclaraciones del Tenant. */
Route::middleware([DataBiDeclarativeReviewJson::class, 'auth', 'verified',
    DataBiDeclarativeReviewAudience::class.':tenant'])
    ->withoutMiddleware(HandleInertiaRequests::class)
    ->prefix('/app/transformacion-360/datos-bi/requerimientos/{implementationRequest}/aclaraciones')
    ->whereNumber(['implementationRequest', 'clarification'])
    ->name('app.transformation.data_bi.information_requirements.clarifications.')
    ->controller(DataBiDeclarativeReviewController::class)
    ->group(function (): void {
        Route::get('/', 'tenantShow')->name('show');
        Route::post('/{clarification}/responder', 'answerClarification')->name('answer');
    });

/* D2F-T4D · Declaraciones del Admin Tenant; sin integración de formulario T4E. */
Route::middleware([DataBiTenantDeclarationJson::class, 'auth', 'verified'])
    ->withoutMiddleware(HandleInertiaRequests::class)
    ->prefix('/app/transformacion-360/datos-bi/requerimientos/{implementationRequest}/declaracion')
    ->whereNumber('implementationRequest')
    ->name('app.transformation.data_bi.information_requirements.declaration.')
    ->controller(AppHubDataBiTenantDeclarationController::class)
    ->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::post('/borrador', 'saveDraft')->name('save_draft');
        Route::post('/enviar', 'submit')->name('submit');
    });

Route::middleware(['auth', 'verified'])
    ->post(
        '/app/transformacion-360/datos-bi/solicitar-implementacion',
        AppHubDataTransformationBiRequestController::class
    )
    ->name('app.transformation.data_bi.request');

/*
|--------------------------------------------------------------------------
| Tenant Data BI · client-owned source workspace
|--------------------------------------------------------------------------
|
| Company and implementation request are always resolved server-side.
| The browser may identify only a session/source inside that already
| authorized tenant context.
|
*/
Route::middleware(['auth', 'verified'])
    ->prefix('/app/transformacion-360/datos-bi/fuentes')
    ->name('app.transformation.data_bi.sources.')
    ->controller(
        AppHubDataTransformationBiSourceWorkspaceController::class
    )
    ->group(function (): void {
        Route::post(
            '/preparar',
            'prepareWorkspace'
        )
            ->name('prepare');

        Route::post(
            '/sesiones/{sessionId}/enviar-evaluacion',
            'submitForEvaluation'
        )
            ->whereNumber('sessionId')
            ->name('submit_for_evaluation');

        Route::post(
            '/sesiones/{sessionId}/fuentes',
            'createSourceAsset'
        )
            ->whereNumber('sessionId')
            ->name('create');

        Route::patch(
            '/sesiones/{sessionId}/fuentes/reordenar',
            'reorderSourceAssets'
        )
            ->whereNumber('sessionId')
            ->name('reorder');

        Route::patch(
            '/sesiones/{sessionId}/fuentes/{sourceAssetId}',
            'updateSourceAsset'
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->name('update');

        Route::patch(
            '/sesiones/{sessionId}/fuentes/{sourceAssetId}/archivar',
            'archiveSourceAsset'
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->name('archive');

        Route::patch(
            '/sesiones/{sessionId}/fuentes/{sourceAssetId}/estructura',
            'updateSourceAssetStructure'
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->name('structure');

        Route::post(
            '/sesiones/{sessionId}/fuentes/{sourceAssetId}/archivo',
            'uploadSourceAssetData'
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->name('data_file.upload');

        Route::post(
            '/sesiones/{sessionId}/fuentes/{sourceAssetId}/extraccion-sql-server/previsualizar',
            'previewSourceAssetSqlServerExtraction'
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->name('sql_server_extraction.preview');
    });

/*
    |--------------------------------------------------------------------------
    | Tenant Definition review · solicitar cambios
    |--------------------------------------------------------------------------
    |
    | Request y Definition se resuelven server-side.
    | El navegador solo envía la razón.
    |
    */
Route::middleware(['auth', 'verified'])
    ->post(
        '/app/transformacion-360/datos-bi/definition/solicitar-cambios',
        [
            AppHubDataTransformationBiDefinitionReviewController::class,
            'requestChanges',
        ]
    )
    ->name(
        'app.transformation.data_bi.definition.request_changes'
    );

Route::middleware(['auth', 'verified'])
    ->group(function (): void {
        Route::post(
            '/app/transformacion-360/datos-bi/definition/acordar',
            [
                AppHubDataTransformationBiDefinitionReviewController::class,
                'agree',
            ]
        )
            ->name(
                'app.transformation.data_bi.definition.agree'
            );
    });

/*
|--------------------------------------------------------------------------
| Tenant Data BI · aceptación comercial moderna
|--------------------------------------------------------------------------
|
| El browser no selecciona Company, Request ni Engagement.
| El contexto comercial se resuelve server-side.
|
*/
Route::middleware(['auth', 'verified'])
    ->post(
        '/app/transformacion-360/datos-bi/propuesta-comercial/aceptar',
        [
            AppHubDataTransformationBiCommercialEngagementController::class,
            'accept',
        ]
    )
    ->name(
        'app.transformation.data_bi.commercial_engagement.accept'
    );

Route::middleware(['auth', 'verified'])
    ->post(
        '/app/transformacion-360/capacidades/branding-identidad/activar',
        [AppHubBrandingActivationController::class, 'store']
    )
    ->name('app.transformation.capabilities.branding_identity.activate');

Route::middleware(['auth', 'verified'])
    ->get(
        '/app/branding-identidad',
        AppHubBrandingController::class
    )
    ->name('app.branding.show');

Route::middleware(['auth', 'verified'])
    ->post(
        '/app/branding-identidad/iniciar',
        [AppHubBrandingLifecycleController::class, 'start']
    )
    ->name('app.branding.start');

/*
|--------------------------------------------------------------------------
| S10-F4.12-C · Diagnóstico 360 nativo en App Hub
|--------------------------------------------------------------------------
*/
Route::get(
    '/app/diagnostico-360/entrada',
    [AppHubDiagnosisController::class, 'entry']
)->name('app.diagnosis.entry');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get(
        '/app/diagnostico-360',
        [AppHubDiagnosisController::class, 'show']
    )->name('app.diagnosis.show');

    Route::post(
        '/app/diagnostico-360/solicitar',
        [AppHubDiagnosisController::class, 'store']
    )->name('app.diagnosis.request');
});
