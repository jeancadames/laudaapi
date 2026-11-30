<?php

namespace App\Http\Controllers\Diagnosis;

use App\Http\Controllers\Controller;
use App\Http\Requests\Diagnosis\SubmitDiagnosisAssessmentRequest;
use App\Http\Requests\Diagnosis\UpdateDiagnosisAssessmentRequest;
use App\Models\DiagnosisAssessment;
use App\Models\DiagnosisExpandedReport;
use App\Models\TransformationImplementationPlan;
use App\Services\Diagnosis\DiagnosisAssessmentCompletenessService;
use App\Services\Diagnosis\DiagnosisBusinessProfileService;
use App\Services\Diagnosis\DiagnosisDraftRevision;
use App\Services\Diagnosis\DiagnosisExecutiveSummaryGenerator;
use App\Services\Diagnosis\DiagnosisInterpretation;
use App\Services\Diagnosis\DiagnosisResultPublisher;
use App\Services\Diagnosis\DiagnosisTransformationProgressService;
use App\Services\Diagnosis\Lauda360ScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DigitalDiagnosisController extends Controller
{
    public function show(
        DiagnosisAssessment $assessment,
        DiagnosisBusinessProfileService $businessProfile,
        DiagnosisTransformationProgressService $progressService,
        DiagnosisDraftRevision $revision
    ): Response {
        Gate::authorize('view', $assessment);

        $published = $assessment->status === 'reviewed'
            && $assessment->published_at !== null;

        $implementationPlan = TransformationImplementationPlan::query()
            ->where('diagnosis_assessment_id', $assessment->id)
            ->whereIn('status', [
                TransformationImplementationPlan::STATUS_PRESENTED,
                TransformationImplementationPlan::STATUS_ACCEPTED,
                TransformationImplementationPlan::STATUS_ACTIVE,
                TransformationImplementationPlan::STATUS_COMPLETED,
            ])
            ->whereNotNull('presented_at')
            ->orderByDesc('version')
            ->first();

        return Inertia::render('Diagnosis/Show', [
            'assessment' => [
                'id' => $assessment->id,
                'revision' => $revision->forAssessment($assessment),
                'can_edit' => Gate::allows('update', $assessment),
                'can_publish_submitted' => $assessment->status === 'submitted' && Gate::allows('submit', $assessment),
                'status' => $assessment->status,
                'current_step' => $assessment->current_step,
                'answers' => $assessment->answers ?? [],
                'notes' => $assessment->notes ?? [],
                'business_activity_type' => $assessment->business_activity_type,
                'business_sector' => $assessment->business_sector,
                'business_sector_other' => $assessment->business_sector_other,
                'customer_market' => $assessment->customer_market,
                'sales_channels' => $assessment->sales_channels ?? [],
                'sales_channel_other' => $assessment->sales_channel_other,
                'logistics_operation_types' => $assessment->logistics_operation_types ?? [],
                'logistics_operation_other' => $assessment->logistics_operation_other,
                'business_activity_description' => $assessment->business_activity_description,
                'business_profile_completed_at' => $assessment->business_profile_completed_at
                    ?->toIso8601String(),
                'started_at' => $assessment->started_at?->toIso8601String(),
                'submitted_at' => $assessment->submitted_at?->toIso8601String(),
                'reviewed_at' => $assessment->reviewed_at?->toIso8601String(),
                'updated_at' => $assessment->updated_at?->toIso8601String(),
            ],
            'organization' => [
                'id' => $assessment->organization_id,
                'name' => $assessment->organization_name,
            ],
            'interpretationBands' => (new DiagnosisInterpretation)->bands(),
            'businessProfileOptions' => $businessProfile->options(),
            'transformation_progress' => $progressService->forAssessment(
                $assessment,
                false
            ),
            'result' => $published ? [
            'maturity_score' => $assessment->maturity_score,
            'maturity_level' => $assessment->maturity_level,
            'capacity_score' => $assessment->capacity_score,
            'capacity_level' => (new DiagnosisInterpretation)->level('capacity', $assessment->capacity_score),
            'urgency_score' => $assessment->urgency_score,
            'urgency_level' => $assessment->urgency_level,
            'dimension_scores' => $assessment->dimension_scores ?? [],
            'summary' => $assessment->review_summary,
            'priorities' => $assessment->review_priorities ?? [],
            'published_at' => $assessment->published_at
                ?->toIso8601String(),
            ] : null,
            'expanded_report' => $published
                    ? $assessment->expandedReports()
                        ->where(
                            'status',
                            DiagnosisExpandedReport::STATUS_PUBLISHED
                        )
                        ->whereNotNull('published_at')
                        ->orderByDesc('version')
                        ->first()
                        ?->only([
                            'id',
                            'version',
                            'published_at',
                        ])
                    : null,
            'endpoints' => [
                'adoption_label' => !empty($assessment->adoption_context['completed_at']) ? 'Consultar mi ruta y documentos'
                    : ($assessment->adoption_context ? 'Retomar mi ruta guardada' : 'Continuar a la Ruta de Transformación'),
                'adoption' => $published && Gate::allows('adopt', $assessment) ? route('diagnosis.adoption', $assessment, false) : null,
                'transformation' => $published && $assessment->organization_id && request()->user()?->role === 'subscriber'
                    ? route('app.transformation.show', [], false) : null,
                'update' => route('diagnosis.update', $assessment),
                'submit' => route('diagnosis.submit', $assessment),
                'implementation_plan_url' => $implementationPlan
                        ? route(
                            'diagnosis.implementation_plan.show',
                            $assessment
                        )
                        : null,
                'back' => url('/'),
            ],
        ]);
    }

    public function update(
        UpdateDiagnosisAssessmentRequest $request,
        DiagnosisAssessment $assessment,
        DiagnosisBusinessProfileService $businessProfile,
        DiagnosisDraftRevision $revision
    ): RedirectResponse {
        Gate::authorize('update', $assessment);

        $validated = $request->validated();

        $profile = $businessProfile->extract(
            $validated
        );

        DiagnosisAssessment::writeTransaction(
            function () use (
                $assessment,
                $validated,
                $profile,
                $revision
            ): void {
                $assessment = DiagnosisAssessment::query()
                    ->whereKey($assessment->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                Gate::authorize('update', $assessment);
                $revision->assertCurrent($assessment, $validated['expected_revision']);

                $assessment->fill([
                    'answers' => $validated['answers'] ?? [],
                    'notes' => $validated['notes'] ?? [],
                    'current_step' => (int) $validated['current_step'],
                    ...$profile,
                    'business_profile_completed_at' => $assessment->business_profile_completed_at
                        ?? now(),
                ]);

                if ($assessment->status === 'draft') {
                    $assessment->status = 'in_progress';
                    $assessment->started_at ??= now();
                }

                $assessment->save();
            }
        );

        return back()->with(
            'success',
            'Diagnóstico y perfil comercial guardados.'
        );
    }

    public function submit(
        SubmitDiagnosisAssessmentRequest $request,
        DiagnosisAssessment $assessment,
        Lauda360ScoringService $scoring,
        DiagnosisBusinessProfileService $businessProfile,
        DiagnosisExecutiveSummaryGenerator $executiveSummary,
        DiagnosisAssessmentCompletenessService $completeness,
        DiagnosisDraftRevision $revision,
        DiagnosisResultPublisher $publisher
    ): RedirectResponse {
        Gate::authorize('submit', $assessment);

        $validated = $request->validated();
        $answers = $validated['answers'];
        $notes = $validated['notes'] ?? [];
        $profile = $businessProfile->extract(
            $validated
        );

        DiagnosisAssessment::writeTransaction(
            function () use (
                $assessment,
                $answers,
                $notes,
                $profile,
                $validated,
                $scoring,
                $executiveSummary,
                $completeness,
                $revision,
                $publisher,
                $businessProfile,
                $request
            ): void {
                $assessment = DiagnosisAssessment::query()
                    ->whereKey($assessment->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                Gate::authorize('submit', $assessment);
                if ($assessment->published_at !== null || $assessment->status === 'submitted') {
                    $savedNotes = $assessment->notes ?? [];
                    ksort($savedNotes);
                    ksort($notes);
                    if ($assessment->answers != $answers || $savedNotes !== $notes
                        || $businessProfile->extract($assessment->only(DiagnosisBusinessProfileService::FIELDS)) !== $profile) {
                        throw ValidationException::withMessages(['expected_revision' => 'Las respuestas enviadas ya están cerradas.']);
                    }
                    if ($assessment->published_at === null) {
                        $revision->assertCurrent($assessment, $validated['expected_revision']);
                        if ($assessment->maturity_score === null || $assessment->capacity_score === null
                            || $assessment->urgency_score === null || blank($assessment->review_summary)) {
                            throw ValidationException::withMessages(['assessment' => 'El resultado histórico está incompleto y requiere revisión.']);
                        }
                        $publisher->publishSubmission($assessment, $request->user());
                    }

                    return;
                }
                $revision->assertCurrent($assessment, $validated['expected_revision']);

                // Validate and score the exact submitted state, against the locked row.
                $candidate = clone $assessment;
                $candidate->fill(['answers' => $answers, ...$profile]);
                $completeness->assertComplete($candidate);
                $result = $scoring->calculate($answers);
                $suggestion = $executiveSummary->generate($result, $profile, $answers, $notes);

                $assessment->fill([
                    'answers' => $answers,
                    'notes' => $notes,
                    ...$profile,
                    'business_profile_completed_at' => $assessment->business_profile_completed_at
                        ?? now(),
                    'current_step' => (int) config(
                        'lauda360_diagnosis.steps',
                        11
                    ),
                    'status' => 'submitted',
                    'started_at' => $assessment->started_at ?? now(),
                    'submitted_at' => now(),
                    ...$result,
                ]);

                if (blank($assessment->review_summary)) {
                    $assessment->review_summary =
                        $suggestion['summary'];
                }

                if (
                    empty($assessment->review_priorities)
                ) {
                    $assessment->review_priorities =
                        $suggestion['priorities'];
                }

                $assessment->save();
                $publisher->publishSubmission($assessment, $request->user());
            }
        );

        return redirect()
            ->route('diagnosis.show', $assessment)
            ->with(
                'success',
                'Tu diagnóstico está publicado.'
            );
    }
}
