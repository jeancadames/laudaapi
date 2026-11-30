<?php

use Illuminate\Support\Facades\Route;

require __DIR__.'/admin_business.php';

/** Admin Dashboard Controllers */

use App\Http\Controllers\ActivationController;
use App\Http\Controllers\Admin\AdminActivationController;
use App\Http\Controllers\Admin\AdminActivationRequestController;
use App\Http\Controllers\Admin\AdminAuditLogController;
use App\Http\Controllers\Admin\AdminBrandingEvaluationController;
use App\Http\Controllers\Admin\AdminCompanyController;
use App\Http\Controllers\Admin\AdminContactRequestController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminDataBiImplementationCandidateController;
use App\Http\Controllers\Admin\AdminDataBiInformationRequirementsDraftController;
use App\Http\Controllers\Admin\AdminDataBiInformationRequirementsPreviewController;
use App\Http\Controllers\Admin\AdminDataBiInformationRequirementsSendController;
/** Contact, ActivationControllers */

use App\Http\Controllers\Admin\AdminDataBiTenantDeclarationsController;
use App\Http\Controllers\Admin\AdminDataTransformationBiCanonicalModelController;
use App\Http\Controllers\Admin\AdminDataTransformationBiEvaluationController;
use App\Http\Controllers\Admin\AdminDataTransformationBiImplementationMaterializationController;
use App\Http\Controllers\Admin\AdminDataTransformationBiIntakeV2Controller;
use App\Http\Controllers\Admin\AdminDiagnosisAccessRequestController;
use App\Http\Controllers\Admin\AdminDiagnosisDetailedRoadmapController;
use App\Http\Controllers\Admin\AdminDiagnosisExpandedReportController;
use App\Http\Controllers\Admin\AdminErrorLogController;
use App\Http\Controllers\Admin\AdminInvoiceController;
use App\Http\Controllers\Admin\AdminPaymentController;
use App\Http\Controllers\Admin\AdminServiceController;
use App\Http\Controllers\Admin\AdminSubscribersController;
use App\Http\Controllers\Admin\AdminSubscriptionsController;
use App\Http\Controllers\Admin\AdminTransformation360OverviewController;
use App\Http\Controllers\Admin\AdminTransformationImplementationCommercialEngagementController;
use App\Http\Controllers\Admin\AdminTransformationImplementationCommercialSettingsController;
use App\Http\Controllers\Admin\AdminTransformationImplementationDefinitionController;
use App\Http\Controllers\Admin\AdminTransformationImplementationExecutionController;
use App\Http\Controllers\Admin\AdminTransformationImplementationPlanController;
use App\Http\Controllers\Admin\AdminTransformationImplementationRequestController;
use App\Http\Controllers\Admin\AdminTransformationImplementationRequestDefinitionActionController;
use App\Http\Controllers\DataBiDeclarativeReviewController;
use App\Http\Middleware\AdminDataBiDeclarationJson;
use App\Http\Middleware\DataBiDeclarativeReviewAudience;
use App\Http\Middleware\DataBiDeclarativeReviewJson;
use App\Http\Middleware\HandleInertiaRequests;

/*
|--------------------------------------------------------------------------
| Admin (dashboard global)
|--------------------------------------------------------------------------
| Importante: name('dashboard') debe existir para Wayfinder => export `dashboard()`
*/

Route::middleware(['auth', 'verified', 'role:admin'])->group(function () {
    Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');
});

/*
|--------------------------------------------------------------------------
| Admin Panel
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        /*
        |----------------------------------------------------------------------
        | Activations (admin view)
        |----------------------------------------------------------------------
        */
        Route::get('/activations/{activation}', [ActivationController::class, 'show'])
            ->name('activations.show');

        /*
        |----------------------------------------------------------------------
        | Contacts
        |----------------------------------------------------------------------
        */
        Route::get('/contacts', [AdminContactRequestController::class, 'index'])->name('contacts.index');
        Route::get('/contacts/{contact}', [AdminContactRequestController::class, 'show'])->name('contacts.show');
        Route::post('/contacts/{contact}/read', [AdminContactRequestController::class, 'markAsRead'])->name('contacts.read');
        Route::post('/contacts/read-all', [AdminContactRequestController::class, 'markAllAsRead'])->name('contacts.readAll');

        /*
        |----------------------------------------------------------------------
        | Activation Requests
        |----------------------------------------------------------------------
        */
        Route::get('/requests', [AdminActivationRequestController::class, 'index'])->name('requests.index');
        Route::get('/requests/{activationRequest}', [AdminActivationRequestController::class, 'show'])->name('requests.show');

        Route::post('/activations/{activation}/discard', [AdminActivationController::class, 'discard'])->name('activations.discard');
        Route::post('/activations/{activation}/remind', [AdminActivationController::class, 'remind'])->name('activations.remind');

        /*
        |----------------------------------------------------------------------
        | Subscriptions & Subscribers
        |----------------------------------------------------------------------
        */
        Route::get('/subscriptions', [AdminSubscriptionsController::class, 'index'])->name('subscriptions.index');

        Route::get('/subscribers', [AdminSubscribersController::class, 'index'])->name('subscribers.index');
        Route::patch('/subscribers/toggle/{subscriber}', [AdminSubscribersController::class, 'toggleActive'])->name('subscribers.toggle');
        Route::patch('/subscribers/{subscriber}', [AdminSubscribersController::class, 'update'])->name('subscribers.update');

        /*
        |----------------------------------------------------------------------
        | Services catalog (admin)
        |----------------------------------------------------------------------
        */
        Route::prefix('services')->name('services.')->group(function () {
            Route::get('/{parent:slug}', [AdminServiceController::class, 'index'])->name('index');
            Route::patch('/toggle/{service}', [AdminServiceController::class, 'toggleActive'])->name('toggle');
            Route::patch('/{service}', [AdminServiceController::class, 'update'])->name('update');
            Route::post('/{parent:slug}', [AdminServiceController::class, 'storeChild'])->name('storeChild');
        });

        /*
        |----------------------------------------------------------------------
        | Company / Invoices / Payments
        |----------------------------------------------------------------------
        */
        Route::get('/company', [AdminCompanyController::class, 'index'])->name('company.index');
        Route::get('/company/{company}/tax-profile', [AdminCompanyController::class, 'taxProfile'])->name('company.tax_profile.show');
        Route::get('/company/{company}/transactions', [AdminCompanyController::class, 'transactions'])->name('company.transactions.index');

        Route::get('/invoices', [AdminInvoiceController::class, 'index'])->name('invoices.index');
        Route::get('/invoices/{invoice}', [AdminInvoiceController::class, 'show'])->name('invoices.show');

        Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments.index');
        Route::get('/payments/{payment}', [AdminPaymentController::class, 'show'])->name('payments.show');

        /*
        |----------------------------------------------------------------------
        | Audit / Error logs
        |----------------------------------------------------------------------
        */
        Route::get('/auditlog', [AdminAuditLogController::class, 'index'])->name('auditlog.index');
        Route::get('/auditlog/{auditLog}', [AdminAuditLogController::class, 'show'])->name('auditlog.show');

        Route::get('/errorlog', [AdminErrorLogController::class, 'index'])->name('errorlog.index');
        Route::get('/errorlog/{errorLog}', [AdminErrorLogController::class, 'show'])->name('errorlog.show');
    });

// BEGIN LAUDA360 DIAGNOSIS ADMIN ROUTES
Route::middleware(['auth', 'verified', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get(
            '/diagnosis-requests',
            [AdminDiagnosisAccessRequestController::class, 'index']
        )->name('diagnosis_requests.index');

        Route::get(
            '/diagnosis-requests/{contact}',
            [AdminDiagnosisAccessRequestController::class, 'show']
        )->name('diagnosis_requests.show');

        Route::post(
            '/diagnosis-requests/{contact}/status',
            [AdminDiagnosisAccessRequestController::class, 'updateStatus']
        )->name('diagnosis_requests.status');

        Route::delete(
            '/diagnosis-requests/{contact}/assessment',
            [AdminDiagnosisAccessRequestController::class, 'deleteAssessment']
        )->name('diagnosis_requests.assessment.delete');

        Route::post(
            '/diagnosis-requests/{contact}/inactivate',
            [AdminDiagnosisAccessRequestController::class, 'inactivateAssessment']
        )->name('diagnosis_requests.inactivate');

        Route::post(
            '/diagnosis-requests/{contact}/reactivate',
            [AdminDiagnosisAccessRequestController::class, 'reactivateAssessment']
        )->name('diagnosis_requests.reactivate');

        Route::post(
            '/diagnosis-requests/{contact}/request/inactivate',
            [AdminDiagnosisAccessRequestController::class, 'inactivateRequest']
        )->name('diagnosis_requests.request.inactivate');

        Route::post(
            '/diagnosis-requests/{contact}/request/reactivate',
            [AdminDiagnosisAccessRequestController::class, 'reactivateRequest']
        )->name('diagnosis_requests.request.reactivate');

        Route::post(
            '/diagnosis-requests/{contact}/company/block-new-requests',
            [AdminDiagnosisAccessRequestController::class, 'blockNewDiagnosisRequests']
        )->name('diagnosis_requests.company.block_new_requests');

        Route::post(
            '/diagnosis-requests/{contact}/company/unblock-new-requests',
            [AdminDiagnosisAccessRequestController::class, 'unblockNewDiagnosisRequests']
        )->name('diagnosis_requests.company.unblock_new_requests');

        Route::post(
            '/diagnosis-requests/{contact}/approve',
            [AdminDiagnosisAccessRequestController::class, 'approve']
        )->name('diagnosis_requests.approve');

        Route::post(
            '/diagnosis-requests/{contact}/resend',
            [AdminDiagnosisAccessRequestController::class, 'resend']
        )->name('diagnosis_requests.resend');

        Route::post(
            '/diagnosis-requests/{contact}/reject',
            [AdminDiagnosisAccessRequestController::class, 'reject']
        )->name('diagnosis_requests.reject');
        Route::post(
            '/diagnosis-requests/{contact}/save-review',
            [AdminDiagnosisAccessRequestController::class, 'saveReview']
        )->name('diagnosis_requests.save_review');

        Route::post(
            '/diagnosis-requests/{contact}/publish-result',
            [AdminDiagnosisAccessRequestController::class, 'publishResult']
        )->name('diagnosis_requests.publish_result');

        Route::get(
            '/diagnosis-requests/{contact}/expanded-report',
            [AdminDiagnosisExpandedReportController::class, 'show']
        )->name('diagnosis_requests.expanded_report.show');

        Route::post(
            '/diagnosis-requests/{contact}/expanded-report/generate',
            [AdminDiagnosisExpandedReportController::class, 'generate']
        )->name('diagnosis_requests.expanded_report.generate');

        Route::patch(
            '/diagnosis-requests/{contact}/expanded-report/{report}/review-notes',
            [AdminDiagnosisExpandedReportController::class, 'saveReview']
        )->name('diagnosis_requests.expanded_report.save_review');

        Route::post(
            '/diagnosis-requests/{contact}/expanded-report/{report}/review',
            [AdminDiagnosisExpandedReportController::class, 'review']
        )->name('diagnosis_requests.expanded_report.review');

        Route::post(
            '/diagnosis-requests/{contact}/expanded-report/{report}/regenerate',
            [AdminDiagnosisExpandedReportController::class, 'regenerate']
        )->name('diagnosis_requests.expanded_report.regenerate');

        Route::post(
            '/diagnosis-requests/{contact}/expanded-report/{report}/publish',
            [AdminDiagnosisExpandedReportController::class, 'publish']
        )->name('diagnosis_requests.expanded_report.publish');

        Route::get(
            '/diagnosis-requests/{contact}/detailed-roadmap',
            [AdminDiagnosisDetailedRoadmapController::class, 'show']
        )->name('diagnosis_requests.detailed_roadmap.show');

        Route::post(
            '/diagnosis-requests/{contact}/detailed-roadmap/generate',
            [AdminDiagnosisDetailedRoadmapController::class, 'generate']
        )->name('diagnosis_requests.detailed_roadmap.generate');

        Route::patch(
            '/diagnosis-requests/{contact}/detailed-roadmap/{roadmap}/review-notes',
            [AdminDiagnosisDetailedRoadmapController::class, 'saveReview']
        )->name('diagnosis_requests.detailed_roadmap.save_review');

        Route::post(
            '/diagnosis-requests/{contact}/detailed-roadmap/{roadmap}/review',
            [AdminDiagnosisDetailedRoadmapController::class, 'review']
        )->name('diagnosis_requests.detailed_roadmap.review');

        Route::post(
            '/diagnosis-requests/{contact}/detailed-roadmap/{roadmap}/regenerate',
            [AdminDiagnosisDetailedRoadmapController::class, 'regenerate']
        )->name('diagnosis_requests.detailed_roadmap.regenerate');

        Route::post(
            '/diagnosis-requests/{contact}/detailed-roadmap/{roadmap}/publish',
            [AdminDiagnosisDetailedRoadmapController::class, 'publish']
        )->name('diagnosis_requests.detailed_roadmap.publish');

        /*
        |--------------------------------------------------------------------------
        | Transformación 360 · Supervisor funcional
        |--------------------------------------------------------------------------
        |
        | Superficie administrativa transversal.
        | Termina en Definición de Implementación.
        |
        */

        Route::get(
            '/transformation-360',
            [
                AdminTransformation360OverviewController::class,
                'index',
            ]
        )->name(
            'transformation360.index'
        );

        Route::get(
            '/transformation-360/data-bi',
            [
                AdminTransformation360OverviewController::class,
                'dataBi',
            ]
        )->name(
            'transformation360.data_bi'
        );

        /*
        |--------------------------------------------------------------------------
        | Transformación 360 · Solicitudes de Implementación
        |--------------------------------------------------------------------------
        |
        | F4B: bandeja y detalle read-only.
        | Las mutaciones de estado se incorporan en F4C.
        |
        */
        Route::get(
            '/transformation-360/implementation-requests',
            [
                AdminTransformationImplementationRequestController::class,
                'index',
            ]
        )->name(
            'transformation360.implementation_requests.index'
        );

        /* D2F-T2A · Admin LAUDA · preview declarativo (GET de solo lectura). */
        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/information-requirements/preview',
            [
                AdminDataBiInformationRequirementsPreviewController::class,
                'show',
            ]
        )->name('transformation360.implementation_requests.information_requirements.preview');

        /* D2F-T2C3 · Borrador declarativo LAUDA (sin envío al Tenant). */
        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/information-requirements/draft',
            [AdminDataBiInformationRequirementsDraftController::class, 'show']
        )->whereNumber('implementationRequest')
            ->name('transformation360.implementation_requests.information_requirements.draft.show');
        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/information-requirements/draft',
            [AdminDataBiInformationRequirementsDraftController::class, 'save']
        )->whereNumber('implementationRequest')
            ->name('transformation360.implementation_requests.information_requirements.draft.save');

        /* D2F-T3C1 · Solo QA MySQL DEV; no entrega al Tenant. */
        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/information-requirements/send',
            [AdminDataBiInformationRequirementsSendController::class, 'send']
        )->whereNumber('implementationRequest')
            ->name('transformation360.implementation_requests.information_requirements.send');

        /* D2F-T4F-B3 · Flujo HTTP aditivo; conserva el GET T4F-A sin modificaciones. */
        Route::prefix('/transformation-360/implementation-requests/{implementationRequest}/declarative-review')
            ->whereNumber(['implementationRequest', 'clarification'])
            ->name('transformation360.implementation_requests.declarative_review.')
            ->middleware([DataBiDeclarativeReviewJson::class, DataBiDeclarativeReviewAudience::class.':admin'])
            ->withoutMiddleware(HandleInertiaRequests::class)
            ->controller(DataBiDeclarativeReviewController::class)
            ->group(function (): void {
                Route::get('/', 'adminShow')->name('show');
                Route::post('/clarifications', 'requestClarification')->name('clarifications.request');
                Route::post('/clarifications/{clarification}/resolve', 'resolveClarification')->name('clarifications.resolve');
                Route::post('/clarifications/{clarification}/cancel', 'cancelClarification')->name('clarifications.cancel');
                Route::post('/close', 'closeReview')->name('close');
            });

        /* D2F-T4F-A · Recepción administrativa de entregas declarativas; solo lectura. */
        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/information-requirements/tenant-declarations',
            [AdminDataBiTenantDeclarationsController::class, 'show']
        )->whereNumber('implementationRequest')
            ->middleware(AdminDataBiDeclarationJson::class)
            ->withoutMiddleware(HandleInertiaRequests::class)
            ->name('transformation360.implementation_requests.information_requirements.tenant_declarations.show');

        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}',
            [
                AdminTransformationImplementationRequestController::class,
                'show',
            ]
        )->name(
            'transformation360.implementation_requests.show'
        );

        /*
        |--------------------------------------------------------------------------
        | Data BI · Plantillas estándar de intake
        |--------------------------------------------------------------------------
        |
        | Descargas reutilizables. No contienen datos del tenant,
        | no escriben DB y no requieren conexión al sistema fuente.
        |
        */
        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-template/xlsx',
            [
                AdminTransformationImplementationRequestController::class,
                'downloadStandardIntakeXlsx',
            ]
        )->name(
            'transformation360.implementation_requests.standard_intake_template.xlsx'
        );

        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-template/csv',
            [
                AdminTransformationImplementationRequestController::class,
                'downloadStandardIntakeCsv',
            ]
        )->name(
            'transformation360.implementation_requests.standard_intake_template.csv'
        );

        /*
        |--------------------------------------------------------------------------
        | Data BI · Validación temporal de intake
        |--------------------------------------------------------------------------
        |
        | Recibe XLSX o el paquete ZIP de CSV de LAUDA.
        | El archivo se valida desde el temporal de PHP:
        | no se persiste y no modifica la Definition.
        |
        */
        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake/validate',
            [
                AdminTransformationImplementationRequestController::class,
                'validateStandardIntakeUpload',
            ]
        )->name(
            'transformation360.implementation_requests.standard_intake.validate'
        );

        /*
        |--------------------------------------------------------------------------
        | Data BI · Ingestión controlada a staging
        |--------------------------------------------------------------------------
        |
        | Acción explícita separada de la validación temporal.
        | Revalida el archivo antes de persistirlo en almacenamiento privado
        | y en staging canónico. No avanza lifecycle ni crea modelo BI final.
        |
        */
        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake/ingest',
            [
                AdminTransformationImplementationRequestController::class,
                'ingestStandardIntakeUpload',
            ]
        )->name(
            'transformation360.implementation_requests.standard_intake.ingest'
        );

        /*
         * Data BI post-staging processing remains explicitly controlled:
         * profiling/quality first, normalization second.
         */
        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake/profile',
            [
                AdminTransformationImplementationRequestController::class,
                'profileStandardIntakeBatch',
            ]
        )->name(
            'transformation360.implementation_requests.standard_intake.profile'
        );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake/normalize',
            [
                AdminTransformationImplementationRequestController::class,
                'normalizeStandardIntakeProcessingRun',
            ]
        )->name(
            'transformation360.implementation_requests.standard_intake.normalize'
        );

        /*
        |--------------------------------------------------------------------------
        | Data BI · Intake v2 por dominios
        |--------------------------------------------------------------------------
        |
        | D15_INTAKE_V2_HTTP_ROUTES
        |
        | Intake session and domain decisions happen before canonical staging.
        | Existing post-staging profile/normalize endpoints remain unchanged.
        |
        */

        /*
        | D15E_DOMAIN_TEMPLATE_ROUTES
        | Plantillas individuales Intake v2.
        */
        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/templates/{domain}/csv',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'downloadDomainCsvTemplate',
            ]
        )->name(
            'transformation360.implementation_requests.standard_intake_v2.templates.csv'
        );

        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/templates/{domain}/xlsx',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'downloadDomainXlsxTemplate',
            ]
        )->name(
            'transformation360.implementation_requests.standard_intake_v2.templates.xlsx'
        );

        /*
        |--------------------------------------------------------------------------
        | Data BI · Dynamic source assets
        |--------------------------------------------------------------------------
        |
        | Client-native sources are independent from canonical LAUDA domains.
        |
        */

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/source-assets/{sourceAssetId}/profile',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'profileSourceAsset',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.source_assets.profile'
            );

        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/source-assets/{sourceAssetId}/profile-status',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'profileSourceAssetStatus',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.source_assets.profile.status'
            );

        /*
        |--------------------------------------------------------------------------
        | Data BI · Admin LAUDA · Diagnostic evaluation
        |--------------------------------------------------------------------------
        |
        | Evaluation belongs to the complete submitted intake session.
        | GET workspace is strictly read-only.
        | Every draft/finding/lifecycle mutation is an explicit endpoint.
        |
        */

        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/workspace',
            [
                AdminDataTransformationBiEvaluationController::class,
                'workspace',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.workspace'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/prepare',
            [
                AdminDataTransformationBiEvaluationController::class,
                'prepare',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.prepare'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/findings',
            [
                AdminDataTransformationBiEvaluationController::class,
                'createFinding',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.findings.create'
            );

        Route::put(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/findings/{findingId}',
            [
                AdminDataTransformationBiEvaluationController::class,
                'updateFinding',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('findingId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.findings.update'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/findings/{findingId}/reconfirm',
            [
                AdminDataTransformationBiEvaluationController::class,
                'reconfirmFinding',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('findingId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.findings.reconfirm'
            );

        Route::delete(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/findings/{findingId}',
            [
                AdminDataTransformationBiEvaluationController::class,
                'deleteFinding',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('findingId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.findings.delete'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/implementation-challenges',
            [
                AdminDataTransformationBiEvaluationController::class,
                'createImplementationChallenge',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.implementation_challenges.create'
            );
        Route::put(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/implementation-challenges/{challengeId}',
            [
                AdminDataTransformationBiEvaluationController::class,
                'updateImplementationChallenge',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('challengeId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.implementation_challenges.update'
            );
        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/implementation-challenges/{challengeId}/reconfirm',
            [
                AdminDataTransformationBiEvaluationController::class,
                'reconfirmImplementationChallenge',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('challengeId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.implementation_challenges.reconfirm'
            );
        Route::delete(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/implementation-challenges/{challengeId}',
            [
                AdminDataTransformationBiEvaluationController::class,
                'deleteImplementationChallenge',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('challengeId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.implementation_challenges.delete'
            );

        /* H1-C · selección explícita Admin LAUDA, fuera del flujo comercial. */
        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/data-bi-candidates',
            [AdminDataBiImplementationCandidateController::class, 'index']
        )->name('transformation360.implementation_requests.data_bi_candidates.index');

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/data-bi-candidates/{challengeId}/select',
            [AdminDataBiImplementationCandidateController::class, 'store']
        )->whereNumber('challengeId')
            ->name('transformation360.implementation_requests.data_bi_candidates.select');

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/ready-for-review',
            [
                AdminDataTransformationBiEvaluationController::class,
                'readyForReview',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.ready_for_review'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/evaluation/publish',
            [
                AdminDataTransformationBiEvaluationController::class,
                'publish',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.evaluation.publish'
            );

        /*
        |--------------------------------------------------------------------------
        | Data BI · Admin LAUDA · Canonical Registry V2
        |--------------------------------------------------------------------------
        |
        | Company-owned dynamic semantic model.
        |
        | GET is strictly read-only.
        | Every draft/model mutation requires an explicit write endpoint.
        | Registry scope belongs to Company; implementationRequest provides
        | the authorized Data BI operational context only.
        |
        */

        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/canonical-model',
            [
                AdminDataTransformationBiCanonicalModelController::class,
                'workspace',
            ]
        )->name(
            'transformation360.implementation_requests.canonical_model.workspace'
        );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/canonical-model/prepare',
            [
                AdminDataTransformationBiCanonicalModelController::class,
                'prepareDraft',
            ]
        )->name(
            'transformation360.implementation_requests.canonical_model.prepare'
        );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/canonical-model/registries/{registryId}/entities',
            [
                AdminDataTransformationBiCanonicalModelController::class,
                'createEntity',
            ]
        )
            ->whereNumber('registryId')
            ->name(
                'transformation360.implementation_requests.canonical_model.entities.create'
            );

        Route::put(
            '/transformation-360/implementation-requests/{implementationRequest}/canonical-model/registries/{registryId}/entities/{entityId}/fields',
            [
                AdminDataTransformationBiCanonicalModelController::class,
                'replaceFields',
            ]
        )
            ->whereNumber('registryId')
            ->whereNumber('entityId')
            ->name(
                'transformation360.implementation_requests.canonical_model.entities.fields.replace'
            );

        Route::put(
            '/transformation-360/implementation-requests/{implementationRequest}/canonical-model/registries/{registryId}/relationships',
            [
                AdminDataTransformationBiCanonicalModelController::class,
                'replaceRelationships',
            ]
        )
            ->whereNumber('registryId')
            ->name(
                'transformation360.implementation_requests.canonical_model.relationships.replace'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/canonical-model/registries/{registryId}/publish',
            [
                AdminDataTransformationBiCanonicalModelController::class,
                'publish',
            ]
        )
            ->whereNumber('registryId')
            ->name(
                'transformation360.implementation_requests.canonical_model.publish'
            );

        /*
        |--------------------------------------------------------------------------
        | Data BI · Admin LAUDA · Source-centric canonical mapping
        |--------------------------------------------------------------------------
        |
        | GET is strictly read-only.
        | Draft creation/resume and field decisions require explicit writes.
        |
        */

        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/source-assets/{sourceAssetId}/mapping-workspace',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'sourceAssetMappingWorkspace',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.source_assets.mapping.workspace'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/source-assets/{sourceAssetId}/mappings',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'startSourceAssetMapping',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.source_assets.mappings.start'
            );

        Route::put(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/source-assets/{sourceAssetId}/mappings/{mappingId}/fields',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'replaceSourceAssetMappingFields',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->whereNumber('mappingId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.source_assets.mappings.fields.replace'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/source-assets/{sourceAssetId}/mappings/{mappingId}/ready',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'markSourceAssetMappingReady',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->whereNumber('mappingId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.source_assets.mappings.ready'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/source-assets/{sourceAssetId}/mappings/{mappingId}/validate',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'validateSourceAssetMapping',
            ]
        )
            ->whereNumber('sessionId')
            ->whereNumber('sourceAssetId')
            ->whereNumber('mappingId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.source_assets.mappings.validate'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/domains/{domain}/sql-server-extraction/preview',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'previewSqlServerExtraction',
            ]
        )
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.domain.sql_server_extraction.preview'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/domains/{domain}/upload',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'uploadDomain',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.domain.upload'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/domains/{domain}/no-data',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'noDataDomain',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.domain.no_data'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/domains/{domain}/carry-forward',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'carryForwardDomain',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.domain.carry_forward'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/resolve',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'resolveSession',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.resolve'
            );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/materialize',
            [
                AdminDataTransformationBiIntakeV2Controller::class,
                'materializeSession',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.materialize'
            );

        /*
        |--------------------------------------------------------------------------
        | Data BI · Modern implementation dataset materialization
        |--------------------------------------------------------------------------
        |
        | This boundary is deliberately separate from the historical
        | standard-intake-v2 /materialize endpoint, which continues to own
        | canonical staging.
        |
        | POST reserves/enqueues one modern session materialization run.
        | GET polls one exact run UUID.
        |
        */

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/implementation-datasets/materialize',
            [
                AdminDataTransformationBiImplementationMaterializationController::class,
                'store',
            ]
        )
            ->whereNumber('sessionId')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.implementation_datasets.materialize'
            );

        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/standard-intake-v2/sessions/{sessionId}/implementation-datasets/materialization-runs/{runUuid}',
            [
                AdminDataTransformationBiImplementationMaterializationController::class,
                'show',
            ]
        )
            ->whereNumber('sessionId')
            ->whereUuid('runUuid')
            ->name(
                'transformation360.implementation_requests.standard_intake_v2.implementation_datasets.materialization_runs.show'
            );

        Route::patch(
            '/transformation-360/implementation-requests/{implementationRequest}/assign',
            [
                AdminTransformationImplementationRequestController::class,
                'assign',
            ]
        )->name(
            'transformation360.implementation_requests.assign'
        );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/transition',
            [
                AdminTransformationImplementationRequestController::class,
                'transition',
            ]
        )->name(
            'transformation360.implementation_requests.transition'
        );

        /*
        |--------------------------------------------------------------------------
        | Solicitud de implementación · Definition request-scoped
        |--------------------------------------------------------------------------
        |
        | Acción explícita de Admin LAUDA.
        | No autogenera contenido y no cambia el lifecycle del Request.
        |
        */

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/definition',
            [
                AdminTransformationImplementationRequestDefinitionActionController::class,
                'store',
            ]
        )->name(
            'transformation360.implementation_requests.definition.create'
        );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/definition/{definition}/generate',
            [
                AdminTransformationImplementationRequestDefinitionActionController::class,
                'generate',
            ]
        )->name(
            'transformation360.implementation_requests.definition.generate'
        );

        /* BI13_T2 · Vista previa sin escrituras ni transiciones. */
        Route::get(
            '/transformation-360/implementation-requests/{implementationRequest}/definition/{definition}/functional-proposals/preview',
            [
                AdminTransformationImplementationRequestDefinitionActionController::class,
                'previewFunctionalProposals',
            ]
        )->name(
            'transformation360.implementation_requests.definition.functional_proposals.preview'
        );

        Route::patch(
            '/transformation-360/implementation-requests/{implementationRequest}/definition/{definition}/review',
            [
                AdminTransformationImplementationRequestDefinitionActionController::class,
                'review',
            ]
        )->name(
            'transformation360.implementation_requests.definition.review'
        );

        /*
        |--------------------------------------------------------------------------
        | Request-scoped Definition → Tenant review
        |--------------------------------------------------------------------------
        |
        | Endpoint dedicado: no se habilita la transición genérica
        | definition_preparation → awaiting_tenant_review.
        |
        */
        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/definition/{definition}/submit-tenant-review',
            [
                AdminTransformationImplementationRequestDefinitionActionController::class,
                'submitForTenantReview',
            ]
        )->name(
            'transformation360.implementation_requests.definition.submit_tenant_review'
        );

        /*
        |--------------------------------------------------------------------------
        | Request-scoped Definition · nueva versión por cambios del tenant
        |--------------------------------------------------------------------------
        |
        | El navegador no selecciona la Definition anterior.
        | El controller resuelve la última versión request-scoped.
        |
        */
        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/definition/revision',
            [
                AdminTransformationImplementationRequestDefinitionActionController::class,
                'createRevision',
            ]
        )->name(
            'transformation360.implementation_requests.definition.revision.create'
        );

        /*
        |--------------------------------------------------------------------------
        | Definition acordada · cierre funcional explícito LAUDA
        |--------------------------------------------------------------------------
        |
        | Request-only. El navegador no selecciona Definition.
        | La versión exacta acordada se recupera desde el evento
        | definition_agreed_by_tenant.
        |
        */
        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/definition/finalize-functional',
            [
                AdminTransformationImplementationRequestDefinitionActionController::class,
                'finalizeFunctional',
            ]
        )->name(
            'transformation360.implementation_requests.definition.functional_finalize'
        );

        /*
        |--------------------------------------------------------------------------
        | Cierre de ciclo funcional · listo para etapa comercial
        |--------------------------------------------------------------------------
        |
        | Request-only.
        |
        | Este gate NO crea ni acepta elementos comerciales.
        | Solo marca que la Definition funcional acordada ya terminó.
        |
        */
        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/ready-for-commercial',
            [
                AdminTransformationImplementationRequestDefinitionActionController::class,
                'readyForCommercial',
            ]
        )->name(
            'transformation360.implementation_requests.ready_for_commercial'
        );

        /*
        |--------------------------------------------------------------------------
        | Modern commercial engagement · Data BI
        |--------------------------------------------------------------------------
        |
        | Explicit boundaries:
        | draft -> presented -> tenant accepted -> LAUDA authorized.
        |
        | None of these routes starts historical execution.
        |
        */

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/commercial-engagements',
            [
                AdminTransformationImplementationCommercialEngagementController::class,
                'store',
            ]
        )->name(
            'transformation360.implementation_requests.commercial_engagements.store'
        );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/commercial-engagements/{engagement}/present',
            [
                AdminTransformationImplementationCommercialEngagementController::class,
                'present',
            ]
        )->name(
            'transformation360.implementation_requests.commercial_engagements.present'
        );

        Route::post(
            '/transformation-360/implementation-requests/{implementationRequest}/commercial-engagements/{engagement}/authorize',
            [
                AdminTransformationImplementationCommercialEngagementController::class,
                'authorizeImplementation',
            ]
        )->name(
            'transformation360.implementation_requests.commercial_engagements.authorize'
        );

        /*
        |--------------------------------------------------------------------------
        | Transformación 360 · Matriz comercial de implementación
        |--------------------------------------------------------------------------
        |
        | Configuración global. No corresponde al pricing recurrente
        | de Services / ServicePlans.
        |
        */
        Route::get(
            '/transformation-360/commercial-settings',
            [
                AdminTransformationImplementationCommercialSettingsController::class,
                'show',
            ]
        )->name(
            'transformation360.commercial_settings.show'
        );

        Route::patch(
            '/transformation-360/commercial-settings',
            [
                AdminTransformationImplementationCommercialSettingsController::class,
                'update',
            ]
        )->name(
            'transformation360.commercial_settings.update'
        );

        Route::get(
            '/diagnosis-requests/{contact}/implementation-plan',
            [AdminTransformationImplementationPlanController::class, 'show']
        )->name('diagnosis_requests.implementation_plan.show');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan',
            [AdminTransformationImplementationPlanController::class, 'create']
        )->name('diagnosis_requests.implementation_plan.create');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/regenerate',
            [
                AdminTransformationImplementationPlanController::class,
                'regenerateStructure',
            ]
        )->name(
            'diagnosis_requests.implementation_plan.regenerate'
        );

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/phases',
            [AdminTransformationImplementationPlanController::class, 'storePhase']
        )->name('diagnosis_requests.implementation_plan.phase.store');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/present',
            [AdminTransformationImplementationPlanController::class, 'present']
        )->name('diagnosis_requests.implementation_plan.present');

        /*
        |--------------------------------------------------------------------------
        | LAUDA 360 · Definición funcional/técnica de Implementación
        |--------------------------------------------------------------------------
        |
        | Esta capa NO inicia ejecución y NO contiene pricing/comercial.
        |
        */

        Route::get(
            '/diagnosis-requests/{contact}/implementation-plan/{plan}/definition',
            [
                AdminTransformationImplementationDefinitionController::class,
                'show',
            ]
        )->name(
            'diagnosis_requests.implementation_definition.show'
        );

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/{plan}/definition',
            [
                AdminTransformationImplementationDefinitionController::class,
                'create',
            ]
        )->name(
            'diagnosis_requests.implementation_definition.create'
        );

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/{plan}/definition/{definition}/regenerate',
            [
                AdminTransformationImplementationDefinitionController::class,
                'regenerate',
            ]
        )->name(
            'diagnosis_requests.implementation_definition.regenerate'
        );

        Route::patch(
            '/diagnosis-requests/{contact}/implementation-plan/{plan}/definition/{definition}/review',
            [
                AdminTransformationImplementationDefinitionController::class,
                'review',
            ]
        )->name(
            'diagnosis_requests.implementation_definition.review'
        );

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/{plan}/definition/{definition}/ready',
            [
                AdminTransformationImplementationDefinitionController::class,
                'ready',
            ]
        )->name(
            'diagnosis_requests.implementation_definition.ready'
        );

        Route::get(
            '/diagnosis-requests/{contact}/implementation-plan/execution',
            [AdminTransformationImplementationExecutionController::class, 'show']
        )->name('diagnosis_requests.implementation_execution.show');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/execution/phases/{phase}/initialize',
            [AdminTransformationImplementationExecutionController::class, 'initializePhase']
        )->name('diagnosis_requests.implementation_execution.phase.initialize');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/execution/capabilities/{capability}/start',
            [AdminTransformationImplementationExecutionController::class, 'startCapability']
        )->name('diagnosis_requests.implementation_execution.capability.start');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/execution/capabilities/{capability}/progress',
            [AdminTransformationImplementationExecutionController::class, 'updateProgress']
        )->name('diagnosis_requests.implementation_execution.capability.progress');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/execution/capabilities/{capability}/complete',
            [AdminTransformationImplementationExecutionController::class, 'completeCapability']
        )->name('diagnosis_requests.implementation_execution.capability.complete');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/execution/capabilities/{capability}/go-live',
            [AdminTransformationImplementationExecutionController::class, 'createGoLive']
        )->name('diagnosis_requests.implementation_execution.go_live.create');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/execution/go-lives/{goLive}/ready',
            [AdminTransformationImplementationExecutionController::class, 'markGoLiveReady']
        )->name('diagnosis_requests.implementation_execution.go_live.ready');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/execution/go-lives/{goLive}/live',
            [AdminTransformationImplementationExecutionController::class, 'goLive']
        )->name('diagnosis_requests.implementation_execution.go_live.live');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/execution/go-lives/{goLive}/subscription',
            [AdminTransformationImplementationExecutionController::class, 'activateSubscription']
        )->name('diagnosis_requests.implementation_execution.subscription.activate');

        Route::post(
            '/diagnosis-requests/{contact}/implementation-plan/execution/go-lives/{goLive}/service',
            [AdminTransformationImplementationExecutionController::class, 'activateService']
        )->name('diagnosis_requests.implementation_execution.service.activate');

        /*
        |--------------------------------------------------------------------------
        | Branding e Identidad Digital · Evaluación Admin
        |--------------------------------------------------------------------------
        */
        Route::get(
            '/branding-evaluations',
            [
                AdminBrandingEvaluationController::class,
                'index',
            ]
        )->name(
            'branding_evaluations.index'
        );

        Route::get(
            '/branding-evaluations/{activation}',
            [
                AdminBrandingEvaluationController::class,
                'show',
            ]
        )->name(
            'branding_evaluations.show'
        );

        Route::patch(
            '/branding-evaluations/{activation}/areas/{need}',
            [
                AdminBrandingEvaluationController::class,
                'evaluateNeed',
            ]
        )->name(
            'branding_evaluations.needs.evaluate'
        );

        Route::delete(
            '/branding-evaluations/{activation}/areas/{need}/reset',
            [
                AdminBrandingEvaluationController::class,
                'resetNeed',
            ]
        )->name(
            'branding_evaluations.needs.reset'
        );

        Route::post(
            '/branding-evaluations/{activation}/generate-drafts',
            [
                AdminBrandingEvaluationController::class,
                'generateDrafts',
            ]
        )->name(
            'branding_evaluations.generate_drafts'
        );

        Route::post(
            '/branding-evaluations/{activation}/summary/generate',
            [
                AdminBrandingEvaluationController::class,
                'generateSummary',
            ]
        )->name(
            'branding_evaluations.summary.generate'
        );

        Route::post(
            '/branding-evaluations/{activation}/ready-for-review',
            [
                AdminBrandingEvaluationController::class,
                'markReadyForReview',
            ]
        )->name(
            'branding_evaluations.ready_for_review'
        );

        Route::patch(
            '/branding-evaluations/{activation}/summary/review',
            [
                AdminBrandingEvaluationController::class,
                'reviewSummary',
            ]
        )->name(
            'branding_evaluations.summary.review'
        );

        Route::post(
            '/branding-evaluations/{activation}/validate',
            [
                AdminBrandingEvaluationController::class,
                'validateEvaluation',
            ]
        )->name(
            'branding_evaluations.validate'
        );

        Route::post(
            '/branding-evaluations/{activation}/complete',
            [
                AdminBrandingEvaluationController::class,
                'completeEvaluation',
            ]
        )->name(
            'branding_evaluations.complete'
        );

    });
// END LAUDA360 DIAGNOSIS ADMIN ROUTES
