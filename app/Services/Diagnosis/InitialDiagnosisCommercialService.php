<?php

namespace App\Services\Diagnosis;

use App\Models\Company;
use App\Models\CompanyDiagnosisSetting;
use App\Models\CompanyTaxProfile;
use App\Models\ContactRequest;
use App\Models\DiagnosisAccessRequest;
use App\Models\DiagnosisAssessment;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Companies\CentralCompanyProfileService;
use Illuminate\Validation\ValidationException;

/** Historical class/SOURCE retained for existing consumers; this flow only manages free access. */
final class InitialDiagnosisCommercialService
{
    public const SOURCE = 'lauda360_initial_diagnosis';

    public const INTENT = 'diagnosis_360';

    public function offer(): array
    {
        return [
            'code' => self::SOURCE,
            'name' => 'Diagnóstico Inicial LAUDA 360',
            'free' => true,
            'invoice_required' => false,
            'payment_required' => false,
            'subscription_required' => false,
            'modality_required' => false,
            'contract_required' => false,
            'manual_confirmation_required' => false,
        ];
    }

    /** @return array{0: Subscriber, 1: Company, 2: string} */
    public function tenantContext(User $user): array
    {
        [$subscriber, $company, $role] = app(CentralCompanyProfileService::class)->resolveEditableContext($user);
        abort_unless($user->hasVerifiedEmail() && $subscriber && $company && in_array($role, ['owner', 'admin'], true), 403);

        return [$subscriber, $company, (string) $role];
    }

    public function ensure(User $user, ?DiagnosisAccessRequest $intake = null): DiagnosisAccessRequest
    {
        return $this->start($user, null, null, $intake);
    }

    public function request(User $user, ?int $expectedCompanyId = null, ?int $previousAssessmentId = null): DiagnosisAccessRequest
    {
        return $this->start($user, $expectedCompanyId, $previousAssessmentId);
    }

    private function start(User $user, ?int $expectedCompanyId, ?int $previousAssessmentId, ?DiagnosisAccessRequest $intake = null): DiagnosisAccessRequest
    {
        [$subscriber, $company] = $this->tenantContext($user);
        abort_if($expectedCompanyId !== null && $expectedCompanyId !== (int) $company->id, 409, 'La empresa activa cambió.');

        return DiagnosisAssessment::writeTransaction(function () use ($user, $subscriber, $company, $previousAssessmentId, $intake) {
            $company = Company::query()->whereKey($company->id)->where('subscriber_id', $subscriber->id)
                ->where('active', true)->lockForUpdate()->firstOrFail();
            $official = $this->activeNativeWorkflowForCompany($company)
                ?? $this->activeHistoricalWorkflow($user, $company);
            $working = $this->workingNativeWorkflowForCompany($company);
            if ($working) {
                return $working;
            }
            if ($official && (! $previousAssessmentId || ! $official->assessment->published_at)) {
                return $official;
            }
            abort_if($previousAssessmentId && $previousAssessmentId !== (int) $official?->diagnosis_assessment_id,
                409, 'El ciclo vigente cambió. Actualiza el diagnóstico.');

            $control = CompanyDiagnosisSetting::where('company_id', $company->id)->first();
            if ($control?->new_requests_blocked) {
                throw ValidationException::withMessages(['diagnosis' => $control->block_reason ?: 'Las nuevas evaluaciones están bloqueadas.']);
            }

            $workflow = $this->pendingNativeWorkflowForCompany($company);
            if ($workflow) {
                // Administrative exceptions can change a pending request independently of the company lock.
                $workflow = DiagnosisAccessRequest::whereKey($workflow->id)->lockForUpdate()->firstOrFail();
                abort_if($workflow->diagnosis_assessment_id !== null || (int) data_get($workflow->meta, 'company_id') !== (int) $company->id,
                    409, 'La solicitud cambió. Actualiza el diagnóstico.');
            } elseif ($intake) {
                // Only the verified onboarding of a new company can bind its own Welcome intake.
                $workflow = DiagnosisAccessRequest::query()->whereKey($intake->id)
                    ->where('user_id', $user->id)->where('status', DiagnosisAccessRequest::STATUS_PENDING)
                    ->where('meta->source', self::SOURCE)->where('meta->intake->source', 'welcome')
                    ->whereNull('meta->company_id')->whereNull('meta->subscriber_id')->whereNull('diagnosis_assessment_id')
                    ->lockForUpdate()->first();
            }
            if ($workflow && isset($workflow->meta['subscriber_id']) && (int) $workflow->meta['subscriber_id'] !== (int) $subscriber->id) {
                throw ValidationException::withMessages(['diagnosis' => 'La titularidad de esta solicitud requiere revisión.']);
            }
            if ($workflow && $workflow->status !== DiagnosisAccessRequest::STATUS_PENDING) {
                throw ValidationException::withMessages(['diagnosis' => 'Esta solicitud tiene una revisión administrativa abierta.']);
            }

            $workflow ??= $this->createNativeWorkflow($user, $subscriber, $company, $previousAssessmentId);
            $assessment = DiagnosisAssessment::create([
                'user_id' => $workflow->user_id ?? $user->id,
                'organization_id' => $company->id,
                'organization_name' => $company->name,
                'methodology_version' => config('lauda360_diagnosis.version'),
                'status' => 'draft', 'current_step' => 1, 'answers' => [], 'notes' => [], 'is_active' => true,
            ]);
            $contact = $workflow->contactRequest;
            $contact->update(['metadata' => array_merge($contact->metadata ?? [], [
                'company_id' => $company->id, 'subscriber_id' => $subscriber->id, 'complimentary' => true,
            ])]);
            $workflow->update([
                'user_id' => $assessment->user_id,
                'status' => DiagnosisAccessRequest::STATUS_ACTIVE,
                'diagnosis_assessment_id' => $assessment->id,
                'meta' => array_merge($workflow->meta ?? [], [
                    'company_id' => $company->id, 'subscriber_id' => $subscriber->id,
                    'initial_diagnosis' => array_merge(
                        is_array($workflow->meta['initial_diagnosis'] ?? null) ? $workflow->meta['initial_diagnosis'] : [],
                        $this->offer(),
                        ['confirmation_status' => 'self_service', 'confirmed_at' => now()->toIso8601String()]
                    ),
                ]),
            ]);
            AuditService::log('diagnosis_self_service_started', $assessment, ['company_id' => $company->id, 'workflow_id' => $workflow->id], ['user_id' => $user->id]);

            return $workflow->setRelation('assessment', $assessment);
        });
    }

    private function createNativeWorkflow(
        User $user,
        Subscriber $subscriber,
        Company $company,
        ?int $supersedesAssessmentId
    ): DiagnosisAccessRequest {
        $profile = CompanyTaxProfile::query()
            ->where('company_id', $company->id)
            ->first();

        $isReassessment = $supersedesAssessmentId !== null;

        $contact = ContactRequest::query()->create([
            'name' => $user->name,
            'email' => strtolower(trim((string) $user->email)),
            'phone' => $profile?->billing_phone,
            'company' => $company->name,
            'topic' => 'Solicitud de acceso al Diagnóstico LAUDA 360',
            'message' => $isReassessment
                ? 'Solicitud de nueva evaluación iniciada desde app.laudaapi.com.'
                : 'Solicitud iniciada desde app.laudaapi.com.',
            'terms' => true,
            'metadata' => [
                'request_type' => 'digital_diagnosis_access_request',
                'source' => 'apphub_native',
                'apphub_user_id' => $user->id,
                'subscriber_id' => $subscriber->id,
                'company_id' => $company->id,
                'complimentary' => true,
                'reassessment' => $isReassessment,
                'supersedes_assessment_id' => $supersedesAssessmentId,
            ],
        ]);

        $workflow = DiagnosisAccessRequest::query()->create([
            'contact_request_id' => $contact->id,
            'user_id' => $user->id,
            'status' => DiagnosisAccessRequest::STATUS_PENDING,
            'meta' => [
                'source' => self::SOURCE,
                'apphub_native' => true,
                'subscriber_id' => $subscriber->id,
                'company_id' => $company->id,
                'requested_at' => now()->toIso8601String(),
                'reassessment' => $isReassessment,
                'supersedes_assessment_id' => $supersedesAssessmentId,
            ],
        ]);

        AuditService::log(
            $isReassessment
                ? 'diagnosis_reassessment_apphub_requested'
                : 'diagnosis_initial_apphub_requested',
            $workflow,
            [
                'user_id' => $user->id,
                'subscriber_id' => $subscriber->id,
                'company_id' => $company->id,
                'supersedes_assessment_id' => $supersedesAssessmentId,
            ],
            ['user_id' => $user->id]
        );

        return $workflow;
    }

    private function pendingNativeWorkflowForCompany(
        Company $company
    ): ?DiagnosisAccessRequest {
        return DiagnosisAccessRequest::query()
            ->where('meta->source', self::SOURCE)
            ->where('meta->company_id', $company->id)
            ->whereNull('diagnosis_assessment_id')
            ->whereNotIn('status', [
                DiagnosisAccessRequest::STATUS_ACTIVE,
                DiagnosisAccessRequest::STATUS_INACTIVE,
                DiagnosisAccessRequest::STATUS_REJECTED,
            ])
            ->with('assessment')
            ->latest('id')
            ->first();
    }

    private function activeNativeWorkflowForCompany(
        Company $company
    ): ?DiagnosisAccessRequest {
        /*
         * The official diagnosis is the latest accessible published
         * assessment. A newer draft reassessment must never hide it.
         */
        $published = DiagnosisAccessRequest::query()
            ->where('meta->source', self::SOURCE)
            ->where('meta->company_id', $company->id)
            ->whereNotNull('diagnosis_assessment_id')
            ->whereHas(
                'assessment',
                fn ($query) => $query
                    ->forCompany($company)->where('is_active', true)
                    ->whereNotNull('published_at')
            )
            ->with('assessment')
            ->get()
            ->sortByDesc(
                fn (DiagnosisAccessRequest $workflow) => $workflow->assessment?->published_at?->getTimestamp() ?? 0
            )
            ->first();

        if ($published) {
            return $published;
        }

        /*
         * First-cycle compatibility: before the tenant has ever
         * published a diagnosis, expose its accessible assessment so
         * onboarding and diagnosis completion continue to work.
         */
        return DiagnosisAccessRequest::query()
            ->where('meta->source', self::SOURCE)
            ->where('meta->company_id', $company->id)
            ->where(
                'status',
                '!=',
                DiagnosisAccessRequest::STATUS_INACTIVE
            )
            ->whereNotNull('diagnosis_assessment_id')
            ->whereHas(
                'assessment',
                fn ($query) => $query->forCompany($company)->where('is_active', true)
            )
            ->with('assessment')
            ->oldest('id')
            ->first();
    }

    private function workingNativeWorkflowForCompany(
        Company $company,
        ?DiagnosisAccessRequest $official = null
    ): ?DiagnosisAccessRequest {
        return DiagnosisAccessRequest::query()
            ->where('meta->source', self::SOURCE)
            ->where('meta->company_id', $company->id)
            ->where(
                'status',
                '!=',
                DiagnosisAccessRequest::STATUS_INACTIVE
            )
            ->whereNotNull('diagnosis_assessment_id')
            ->when(
                $official?->diagnosis_assessment_id,
                fn ($query, $assessmentId) => $query->where(
                    'diagnosis_assessment_id',
                    '!=',
                    $assessmentId
                )
            )
            ->whereHas(
                'assessment',
                fn ($query) => $query
                    ->forCompany($company)->where('is_active', true)
                    ->whereNull('published_at')
            )
            ->with('assessment')
            ->latest('id')
            ->first();
    }

    private function activeHistoricalWorkflow(
        User $user,
        Company $company
    ): ?DiagnosisAccessRequest {
        return DiagnosisAccessRequest::query()
            ->where('user_id', $user->id)
            ->whereNotNull('diagnosis_assessment_id')
            ->where(function ($query): void {
                $query->whereNull('meta->source')
                    ->orWhere('meta->source', '!=', self::SOURCE);
            })
            ->whereHas(
                'assessment',
                fn ($query) => $query->forCompany($company)->where('is_active', true)
            )
            ->with('assessment')
            ->latest('id')
            ->first();
    }

    public function nativeWorkflow(User $user): ?DiagnosisAccessRequest
    {
        return DiagnosisAccessRequest::query()
            ->where('user_id', $user->id)
            ->where('meta->source', self::SOURCE)
            ->with('assessment')
            ->latest('id')
            ->first();
    }

    public function historicalWorkflow(User $user): ?DiagnosisAccessRequest
    {
        return DiagnosisAccessRequest::query()
            ->where('user_id', $user->id)
            ->whereNotNull('diagnosis_assessment_id')
            ->whereHas(
                'assessment',
                fn ($query) => $query->where('is_active', true)
            )
            ->with('assessment')
            ->latest('id')
            ->first();
    }

    public function state(User $user, Company $company): array
    {
        $requestControl =
            CompanyDiagnosisSetting::query()
                ->where('company_id', $company->id)
                ->first();

        $requestBlocked =
            (bool) (
                $requestControl?->new_requests_blocked
                ?? false
            );

        $pending = $this->pendingNativeWorkflowForCompany($company);
        $activeWorkflow = $this->activeNativeWorkflowForCompany($company);
        $historical = false;

        if (! $activeWorkflow) {
            $activeWorkflow = $this->activeHistoricalWorkflow($user, $company);
            $historical = (bool) $activeWorkflow;
        }

        $assessment = $activeWorkflow?->assessment;

        $workingWorkflow = $this->workingNativeWorkflowForCompany(
            $company,
            $activeWorkflow
        );

        $workflow = $pending ?? $workingWorkflow ?? $activeWorkflow;
        $offer = $this->offer();

        if (! $workflow && ! $assessment) {
            return [
                'exists' => false,
                'historical' => false,
                'needs_initialization' => true,
                'can_request_new' => false,
                'request_blocked' => $requestBlocked,
                'request_block_reason' => $requestControl?->block_reason,
                'reassessment_pending' => false,
                'working_assessment' => null,
                'workflow' => null,
                'assessment' => null,
                'offer' => $offer,
            ];
        }

        $reassessmentPending =
            $assessment !== null
            && ($pending !== null || $workingWorkflow !== null);

        return [
            'exists' => true,
            'historical' => $historical,
            'needs_initialization' => false,
            'can_request_new' => $assessment?->published_at !== null
                && $pending === null
                && $workingWorkflow === null
                && ! $requestBlocked,
            'request_blocked' => $requestBlocked,
            'request_block_reason' => $requestControl?->block_reason,
            'reassessment_pending' => $reassessmentPending,
            'working_assessment' => $workingWorkflow?->assessment ? [
                'id' => $workingWorkflow->assessment->id,
                'status' => $workingWorkflow->assessment->status,
                'is_active' => (bool) $workingWorkflow->assessment->is_active,
                'current_step' => $workingWorkflow->assessment->current_step,
                'submitted_at' => $workingWorkflow->assessment
                    ->submitted_at?->toIso8601String(),
                'published_at' => $workingWorkflow->assessment
                    ->published_at?->toIso8601String(),
                'url' => route(
                    'diagnosis.show',
                    $workingWorkflow->assessment,
                    false
                ),
            ] : null,
            'workflow' => $workflow ? [
                'public_id' => $workflow->public_id,
                'status' => $workflow->status,
                'confirmation_status' => (string) data_get(
                    $workflow->meta,
                    'initial_diagnosis.confirmation_status',
                    $workflow->status === DiagnosisAccessRequest::STATUS_ACTIVE
                        ? 'confirmed'
                        : 'pending'
                ),
                'requested_at' => data_get($workflow->meta, 'requested_at'),
                'confirmed_at' => data_get(
                    $workflow->meta,
                    'initial_diagnosis.confirmed_at'
                ),
            ] : null,
            'assessment' => $assessment ? [
                'id' => $assessment->id,
                'status' => $assessment->status,
                'is_active' => (bool) $assessment->is_active,
                'current_step' => $assessment->current_step,
                'submitted_at' => $assessment->submitted_at?->toIso8601String(),
                'published_at' => $assessment->published_at?->toIso8601String(),
                'url' => route('diagnosis.show', $assessment, false),
            ] : null,
            'offer' => $offer,
        ];
    }
}
