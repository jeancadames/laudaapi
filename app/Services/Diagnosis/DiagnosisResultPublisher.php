<?php

namespace App\Services\Diagnosis;

use App\Models\Company;
use App\Models\DiagnosisAccessRequest;
use App\Models\DiagnosisAssessment;
use App\Models\DiagnosisDetailedRoadmap;
use App\Models\DiagnosisExpandedReport;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DiagnosisResultPublisher
{
    public function __construct(
        private readonly DiagnosisDeliverableValidationService $validations,
        private readonly DiagnosisAssessmentCompletenessService $completeness
    ) {}

    public function saveDraft(
        DiagnosisAssessment $assessment,
        User $reviewer,
        array $data
    ): DiagnosisAssessment {
        return DB::transaction(function () use (
            $assessment,
            $reviewer,
            $data
        ): DiagnosisAssessment {
            $locked = DiagnosisAssessment::query()
                ->whereKey($assessment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages([
                    'assessment' => [
                        'Solo puede guardarse como borrador un diagnóstico enviado y todavía no publicado.',
                    ],
                ]);
            }

            $locked->forceFill([
                'reviewed_by_user_id' => $reviewer->id,
                'review_summary' => isset($data['review_summary'])
                    ? trim((string) $data['review_summary'])
                    : null,
                'review_priorities' => array_values(
                    $data['review_priorities'] ?? []
                ),
            ])->save();

            AuditService::log('diagnosis_result_review_saved', $locked, [
                'assessment_id' => $locked->id,
                'reviewed_by_user_id' => $reviewer->id,
                'commercial_modality_changed' => false,
            ]);

            return $locked->fresh(['user', 'reviewedBy']);
        });
    }

    public function publish(
        DiagnosisAssessment $assessment,
        User $reviewer,
        array $data
    ): DiagnosisAssessment {
        if (! $reviewer->isAdmin()) {
            throw new AuthorizationException('Solo Admin LAUDA puede publicar resultados.');
        }

        return $this->publishInitial($assessment, $reviewer, $data, true);
    }

    /** Called inside the locked submission transaction after the official calculation. */
    public function publishSubmission(DiagnosisAssessment $assessment, User $actor): DiagnosisAssessment
    {
        if ($assessment->status !== 'submitted' || ! $actor->can('view', $assessment)) {
            throw new AuthorizationException;
        }

        return $this->publishInitial($assessment, $actor, [
            'review_summary' => $assessment->review_summary,
            'review_priorities' => $assessment->review_priorities ?? [],
        ], false);
    }

    private function publishInitial(DiagnosisAssessment $assessment, User $actor, array $data, bool $humanReview): DiagnosisAssessment
    {
        return DB::transaction(function () use ($assessment, $actor, $data, $humanReview): DiagnosisAssessment {
            $locked = DiagnosisAssessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            $conclusionsChanged = $locked->review_summary !== trim((string) $data['review_summary'])
                || array_values($locked->review_priorities ?? []) !== array_values($data['review_priorities']);

            if ($locked->published_at !== null && ! $conclusionsChanged) {
                return $locked;
            }

            if (! $locked->is_active) {
                throw ValidationException::withMessages(['assessment' => 'El ciclo histórico está archivado.']);
            }

            if ($conclusionsChanged) {
                $this->assertNoPublishedDependencies($locked);
            }

            $this->validations->assertAssessmentOpenForPublication(
                $locked
            );

            /*
             * Defensive publication gate.
             *
             * Even if an assessment reaches the administrative review
             * through an unexpected path, it cannot become official or
             * generate deliverables without its vital business profile.
             */
            $this->completeness->assertComplete($locked);

            if (! in_array($locked->status, ['submitted', 'reviewed'], true)) {
                throw ValidationException::withMessages([
                    'assessment' => [
                        'El diagnóstico debe estar enviado antes de publicar un resultado.',
                    ],
                ]);
            }

            $firstPublication = $locked->published_at === null;
            $locked->forceFill([
                'status' => 'reviewed',
                'is_active' => true,
                'inactivated_at' => null,
                'superseded_by_assessment_id' => null,
                'reviewed_by_user_id' => $humanReview ? $actor->id : $locked->reviewed_by_user_id,
                'review_summary' => trim((string) $data['review_summary']),
                'review_priorities' => array_values($data['review_priorities']),
                'reviewed_at' => $humanReview ? now() : $locked->reviewed_at,
                'published_at' => $locked->published_at ?? now(),
            ])->save();

            // Archive native cycles only when the publishing cycle itself has the same explicit ownership.
            $tenantAssessmentIds = DiagnosisAccessRequest::query()
                ->where(
                    'meta->source',
                    InitialDiagnosisCommercialService::SOURCE
                )
                ->where(
                    'meta->company_id',
                    $locked->organization_id
                )
                ->whereNotNull('diagnosis_assessment_id')
                ->pluck('diagnosis_assessment_id')
                ->map(fn ($id): int => (int) $id)
                ->filter()
                ->unique()
                ->values();

            if (! $firstPublication || ! $locked->organization_id || ! $tenantAssessmentIds->contains((int) $locked->id)) {
                $tenantAssessmentIds = collect();
            }

            $company = $tenantAssessmentIds->isNotEmpty() ? Company::find($locked->organization_id) : null;
            $unambiguous = $company && DiagnosisAssessment::forCompany($company)->whereKey($locked->id)->exists();
            $superseded = DiagnosisAssessment::query()
                ->when($unambiguous, fn ($query) => $query->forCompany($company))
                ->whereIn('id', $unambiguous ? $tenantAssessmentIds->all() : [])
                ->whereKeyNot($locked->id)
                ->where('organization_id', $locked->organization_id)
                ->where('is_active', true)
                ->whereNotNull('published_at')
                ->lockForUpdate()
                ->get();

            foreach ($superseded as $priorAssessment) {
                $priorAssessment->forceFill([
                    'is_active' => false,
                    'inactivated_at' => now(),
                    'superseded_by_assessment_id' => $locked->id,
                ])->save();
            }

            if ($superseded->isNotEmpty()) {
                AuditService::log(
                    'diagnosis_assessment_superseded',
                    $locked,
                    [
                        'organization_id' => $locked->organization_id,
                        'new_assessment_id' => $locked->id,
                        'superseded_assessment_ids' => $superseded
                            ->pluck('id')
                            ->map(fn ($id): int => (int) $id)
                            ->values()
                            ->all(),
                        'superseded_at_publication' => true,
                    ],
                    ['user_id' => $actor->id]
                );
            }

            AuditService::log('diagnosis_result_published', $locked, [
                'assessment_id' => $locked->id,
                'company_id' => $locked->organization_id,
                'commercial_modality_required' => false,
                'publication_mode' => $humanReview ? 'administrative' : 'self_service',
                'review_required' => (bool) $locked->review_required,
            ], ['user_id' => $actor->id]);

            return $locked->load(['user', 'reviewedBy']);
        });
    }

    private function assertNoPublishedDependencies(DiagnosisAssessment $assessment): void
    {
        // Current locking reads, including drafts: a concurrent publication
        // cannot flip a candidate's status until this transaction finishes.
        // Creation already serializes on the assessment locked by publish().
        $reports = DiagnosisExpandedReport::query()
            ->where('diagnosis_assessment_id', $assessment->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'status', 'published_at']);

        $roadmaps = DiagnosisDetailedRoadmap::query()
            ->where(function ($query) use ($assessment, $reports): void {
                $query->where('diagnosis_assessment_id', $assessment->id);
                if ($reports->isNotEmpty()) {
                    $query->orWhereIn('source_expanded_report_id', $reports->modelKeys());
                }
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'status', 'published_at']);

        // Either publication marker protects history, including inconsistent
        // legacy states. Tenant validation alone is not a publication marker.
        $protected = fn ($deliverable): bool => $deliverable->status === 'published'
            || $deliverable->published_at !== null;

        if ($reports->contains($protected) || $roadmaps->contains($protected)) {
            throw ValidationException::withMessages([
                'assessment' => [
                    'No se puede republicar el Diagnóstico Inicial con cambios porque existe un Informe Ampliado o Roadmap dependiente publicado o con registro de publicación. El ciclo histórico se conserva. Tramita los cambios mediante un nuevo ciclo de diagnóstico; no se creará automáticamente.',
                ],
            ]);
        }
    }
}
