<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TransformationImplementationDefinition;
use App\Models\TransformationImplementationRequest;
use App\Services\Diagnosis\TransformationImplementationDefinitionAutogenerator;
use App\Services\Diagnosis\TransformationImplementationRequestContract;
use App\Services\Diagnosis\TransformationImplementationRequestDefinitionFunctionalClosureService;
use App\Services\Diagnosis\TransformationImplementationRequestDefinitionReviewService;
use App\Services\Diagnosis\TransformationImplementationRequestDefinitionRevisionService;
use App\Services\Diagnosis\TransformationImplementationRequestDefinitionService;
use App\Services\Diagnosis\TransformationImplementationRequestDefinitionTenantReviewService;
use App\Services\Diagnosis\TransformationImplementationRequestFunctionalProposalEngine;
use App\Services\Diagnosis\TransformationImplementationRequestReadyForCommercialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdminTransformationImplementationRequestDefinitionActionController extends Controller
{
    public function store(
        Request $request,
        TransformationImplementationRequest $implementationRequest,
        TransformationImplementationRequestDefinitionService $definitions,
        TransformationImplementationDefinitionAutogenerator $autogenerator
    ): RedirectResponse {
        $this->authorizeAdmin($request);

        // The request row serializes concurrent retries of the new BI one-click flow.
        // Other capabilities retain the preexisting create-only behavior.
        return DB::transaction(function () use (
            $request, $implementationRequest, $definitions, $autogenerator
        ): RedirectResponse {
            $locked = TransformationImplementationRequest::query()
                ->whereKey($implementationRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            $previous = TransformationImplementationDefinition::query()
                ->where('transformation_implementation_request_id', $locked->id)
                ->exists();
            $definition = $definitions->createOrGetDraftFromRequest(
                $locked, $request->user()
            );
            if (
                (string) $definition->capability_key === 'data_transformation_bi'
                && ! $previous
                && $definition->status === TransformationImplementationDefinition::STATUS_DRAFT
                && $definition->isEditable()
            ) {
                $autogenerator->generate($definition, $request->user()->id);

                return back()->with(
                    'success',
                    "Borrador del diagnóstico básico V{$definition->version} generado para revisión de LAUDA."
                );
            }

            return back()->with(
                'success',
                "Definición funcional V{$definition->version} creada o recuperada sin sobrescribir su contenido."
            );
        });
    }

    /**
     * Preparación explícita del contenido funcional.
     *
     * Crear la Definition y preparar su contenido son acciones
     * deliberadamente separadas.
     *
     * Este endpoint:
     * - NO cambia el estado del Request;
     * - NO envía la Definition al tenant;
     * - NO marca Definition ready;
     * - NO activa;
     * - NO inicia ejecución;
     * - NO inicia etapa comercial.
     */
    public function generate(
        Request $request,
        TransformationImplementationRequest $implementationRequest,
        TransformationImplementationDefinition $definition,
        TransformationImplementationDefinitionAutogenerator $autogenerator
    ): RedirectResponse {
        $this->authorizeAdmin(
            $request
        );

        $this->assertDefinitionContext(
            $implementationRequest,
            $definition
        );

        if (
            $implementationRequest->status
            !== TransformationImplementationRequestContract::STATUS_DEFINITION_PREPARATION
        ) {
            throw ValidationException::withMessages([
                'request' => [
                    'La solicitud debe estar en preparación de definición.',
                ],
            ]);
        }

        /*
         * Una vez empieza revisión humana, la Definition
         * jamás puede volver al autogenerador.
         *
         * isEditable() por sí solo no basta porque under_review
         * continúa siendo editable para nuevas revisiones humanas.
         */
        if (
            $definition->status
            !== TransformationImplementationDefinition::STATUS_DRAFT
        ) {
            throw ValidationException::withMessages([
                'definition' => [
                    'Solo una Definición en borrador puede preparar contenido autogenerado.',
                ],
            ]);
        }

        if (
            ! $definition->isEditable()
        ) {
            throw ValidationException::withMessages([
                'definition' => [
                    'Solo una Definición editable puede prepararse.',
                ],
            ]);
        }

        $reprepare =
            $request->boolean(
                'reprepare'
            );

        $contentPrepared =
            $this->contentPrepared(
                $definition
            );

        /*
         * El POST normal mantiene la idempotencia original.
         *
         * La repreparación es explícita y solo llega hasta aquí
         * si la Request sigue en definition_preparation y la
         * Definition continúa en draft y editable.
         */
        if (
            $contentPrepared
            && ! $reprepare
        ) {
            return back()->with(
                'info',
                'El contenido funcional de esta Definición ya está preparado.'
            );
        }

        if (
            $reprepare
            && ! $contentPrepared
        ) {
            throw ValidationException::withMessages([
                'definition' => [
                    'Solo puede volver a prepararse una Definición cuyo contenido ya fue preparado.',
                ],
            ]);
        }

        $definition =
            $autogenerator->generate(
                $definition,
                $request->user()->id
            );

        return back()->with(
            'success',
            $reprepare
                ? "Contenido funcional de la Definición V{$definition->version} preparado nuevamente para revisión de LAUDA."
                : "Contenido funcional de la Definición V{$definition->version} preparado para revisión de LAUDA."
        );
    }

    /**
     * Guarda revisión humana de la Definition request-scoped.
     *
     * No marca ready y no cambia el lifecycle del Request.
     */
    /**
     * BI13_T2 · La vista previa consulta SOLO información persistida.
     * No modifica Definition, Request ni el estado funcional.
     */
    public function previewFunctionalProposals(
        Request $request,
        TransformationImplementationRequest $implementationRequest,
        TransformationImplementationDefinition $definition
    ): JsonResponse {
        $this->authorizeAdmin($request);
        $this->assertDefinitionContext($implementationRequest, $definition);

        $isDataBi = trim((string) $implementationRequest->capability_key)
            === 'data_transformation_bi';
        $inPreparation = $implementationRequest->status
            === TransformationImplementationRequestContract::STATUS_DEFINITION_PREPARATION;
        $latest = TransformationImplementationDefinition::query()
            ->where('transformation_implementation_request_id', $implementationRequest->id)
            ->orderByDesc('version')
            ->first();

        if (
            ! $isDataBi || ! $inPreparation
            || ! $definition->isEditable()
            || $latest === null
            || (int) $latest->id !== (int) $definition->id
        ) {
            throw ValidationException::withMessages([
                'definition' => [
                    'La vista previa solo está disponible para la última definición BI editable en preparación.',
                ],
            ]);
        }

        $decode = static function (mixed $value): array {
            if (is_string($value)) {
                $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            }
            if (! is_array($value)) {
                throw ValidationException::withMessages([
                    'definition' => ['Los datos funcionales persistidos tienen una estructura inválida.'],
                ]);
            }

            return $value;
        };

        $snapshot = $decode($implementationRequest->source_snapshot);
        $scope = $decode($definition->implementation_scope);
        $deliverables = $decode($definition->deliverables);

        $preview = TransformationImplementationRequestFunctionalProposalEngine::preview(
            $snapshot,
            $scope,
            $deliverables
        );

        return response()->json($preview)
            ->header('Cache-Control', 'no-store, private');
    }

    public function review(
        Request $request,
        TransformationImplementationRequest $implementationRequest,
        TransformationImplementationDefinition $definition,
        TransformationImplementationRequestDefinitionReviewService $reviews
    ): RedirectResponse {
        $this->authorizeAdmin(
            $request
        );

        $validated =
            $request->validate([
                'implementation_scope' => ['sometimes', 'array'],

                'deliverables' => ['sometimes', 'array', 'min:1'],

                'dependencies' => ['sometimes', 'array'],

                'responsibility_model' => ['required', 'array'],

                'responsibility_model.assignments' => ['required', 'array'],

                'responsibility_model.assignments.*' => ['required', 'array'],

                'responsibility_model.assignments.*.initiative_id' => ['required', 'string', 'max:255'],

                'responsibility_model.assignments.*.initiative_title' => ['nullable', 'string', 'max:1000'],

                'responsibility_model.assignments.*.suggested_owner_role' => ['nullable', 'string', 'max:255'],

                'responsibility_model.assignments.*.responsible_party' => ['required', 'in:lauda,client,shared'],

                'readiness' => ['required', 'array'],

                'readiness.scope_confirmed' => ['required', 'boolean'],

                'readiness.deliverables_confirmed' => ['required', 'boolean'],

                'readiness.dependencies_confirmed' => ['required', 'boolean'],

                'readiness.responsibilities_confirmed' => ['required', 'boolean'],
            ]);

        $definition =
            $reviews->saveReview(
                $implementationRequest,
                $definition,
                $validated,
                $request->user()
            );

        return back()->with(
            'success',
            "Revisión humana de la Definition V{$definition->version} guardada."
        );
    }

    /**
     * Envía la Definition funcional revisada por LAUDA
     * al Tenant Admin para su revisión.
     *
     * No marca la Definition ready y no equivale
     * a aceptación del tenant.
     */
    public function submitForTenantReview(
        Request $request,
        TransformationImplementationRequest $implementationRequest,
        TransformationImplementationDefinition $definition,
        TransformationImplementationRequestDefinitionTenantReviewService $tenantReview
    ): RedirectResponse {
        $this->authorizeAdmin(
            $request
        );

        $validated =
            $request->validate([
                'notes' => ['nullable', 'string', 'max:4000'],
            ]);

        $transitioned =
            $tenantReview->submit(
                $implementationRequest,
                $definition,
                $request->user(),
                isset(
                    $validated['notes']
                )
                    ? trim(
                        (string) $validated['notes']
                    )
                    : null
            );

        return back()->with(
            'success',
            "Definition V{$definition->version} enviada a revisión de la empresa."
        );
    }

    /**
     * Crea explícitamente la siguiente versión request-scoped
     * después de que el tenant solicitó cambios.
     *
     * El navegador NO selecciona la Definition anterior:
     * siempre se resuelve la última versión desde servidor.
     */
    public function createRevision(
        Request $request,
        TransformationImplementationRequest $implementationRequest,
        TransformationImplementationRequestDefinitionRevisionService $revisions
    ): RedirectResponse {
        $this->authorizeAdmin(
            $request
        );

        if (
            $implementationRequest->status
            !== TransformationImplementationRequestContract::STATUS_CHANGES_REQUESTED
        ) {
            throw ValidationException::withMessages([
                'request' => [
                    'La solicitud debe tener cambios solicitados por la empresa antes de preparar una nueva versión.',
                ],
            ]);
        }

        $previousDefinition =
            TransformationImplementationDefinition::query()
                ->where(
                    'transformation_implementation_request_id',
                    $implementationRequest->id
                )
                ->where(
                    'company_id',
                    $implementationRequest->company_id
                )
                ->where(
                    'diagnosis_assessment_id',
                    $implementationRequest->diagnosis_assessment_id
                )
                ->where(
                    'transformation_implementation_plan_id',
                    $implementationRequest->transformation_implementation_plan_id
                )
                ->where(
                    'transformation_implementation_phase_capability_id',
                    $implementationRequest
                        ->transformation_implementation_phase_capability_id
                )
                ->where(
                    'capability_key',
                    $implementationRequest->capability_key
                )
                ->orderByDesc(
                    'version'
                )
                ->orderByDesc(
                    'id'
                )
                ->first();

        if (! $previousDefinition) {
            throw ValidationException::withMessages([
                'definition' => [
                    'No existe una Definition presentada que pueda usarse como base de revisión.',
                ],
            ]);
        }

        $revision =
            $revisions
                ->createRevision(
                    $implementationRequest,
                    $previousDefinition,
                    $request->user()
                );

        return back()->with(
            'success',
            "Definition V{$revision->version} preparada como nueva versión de trabajo. La versión anterior permanece preservada."
        );
    }

    /**
     * Finaliza funcionalmente la Definition exacta acordada
     * por el tenant.
     *
     * El navegador NO selecciona una Definition.
     * El dominio recupera la versión acordada desde
     * definition_agreed_by_tenant.
     *
     * Este endpoint:
     * - NO cambia Request a ready_for_commercial;
     * - NO activa;
     * - NO inicia ejecución;
     * - NO crea suscripción;
     * - NO representa aceptación comercial.
     */
    public function finalizeFunctional(
        Request $request,
        TransformationImplementationRequest $implementationRequest,
        TransformationImplementationRequestDefinitionFunctionalClosureService $functionalClosure
    ): RedirectResponse {
        $this->authorizeAdmin(
            $request
        );

        $definition =
            $functionalClosure
                ->finalize(
                    $implementationRequest,
                    $request->user()
                );

        return back()->with(
            'success',
            "Definition funcional V{$definition->version} finalizada. La solicitud permanece en Definition acordada; la etapa comercial requiere una acción separada."
        );
    }

    /**
     * Marca la solicitud como lista únicamente para que una etapa
     * comercial separada pueda iniciarse posteriormente.
     *
     * El navegador NO selecciona Definition.
     *
     * El dominio resuelve y valida:
     * - Definition exacta acordada por el tenant;
     * - cierre funcional exacto de esa Definition;
     * - Definition ready.
     *
     * No crea propuesta, pricing, contrato, factura, pago,
     * suscripción, activación ni ejecución.
     */
    public function readyForCommercial(
        Request $request,
        TransformationImplementationRequest $implementationRequest,
        TransformationImplementationRequestReadyForCommercialService $readyForCommercial
    ): RedirectResponse {
        $this->authorizeAdmin(
            $request
        );

        $readyForCommercial
            ->markReadyForCommercial(
                $implementationRequest,
                $request->user()
            );

        return back()->with(
            'success',
            'Ciclo funcional completado. La solicitud quedó lista únicamente para iniciar posteriormente una etapa comercial separada.'
        );
    }

    private function authorizeAdmin(
        Request $request
    ): void {
        if (
            ($request->user()?->role ?? null)
            !== 'admin'
        ) {
            abort(403);
        }
    }

    private function assertDefinitionContext(
        TransformationImplementationRequest $implementationRequest,
        TransformationImplementationDefinition $definition
    ): void {
        if (
            (int) $definition
                ->transformation_implementation_request_id
                !== (int) $implementationRequest->id

            || (int) $definition
                ->transformation_implementation_phase_capability_id
                !== (int) $implementationRequest
                    ->transformation_implementation_phase_capability_id

            || trim(
                (string) $definition->capability_key
            )
                !== trim(
                    (string) $implementationRequest
                        ->capability_key
                )
        ) {
            abort(404);
        }
    }

    private function contentPrepared(
        TransformationImplementationDefinition $definition
    ): bool {
        return
            is_array(
                $definition->deliverables
            )
            && is_array(
                $definition->dependencies
            )
            && is_array(
                $definition->responsibility_model
            )
            && is_array(
                $definition->readiness
            )
            && in_array(
                data_get(
                    $definition->readiness,
                    'state'
                ),
                [
                    'prepared_for_review',
                    'under_review',
                ],
                true
            );
    }
}
