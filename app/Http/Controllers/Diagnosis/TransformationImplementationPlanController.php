<?php

namespace App\Http\Controllers\Diagnosis;

use App\Http\Controllers\Controller;
use App\Models\DiagnosisAssessment;
use App\Models\TransformationImplementationPlan;
use App\Services\Diagnosis\DiagnosisDeliverableValidationService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TransformationImplementationPlanController extends Controller
{
    public function show(
        DiagnosisAssessment $assessment,
        DiagnosisDeliverableValidationService $validations
    ): Response {
        Gate::authorize('view', $assessment);

        $plan = TransformationImplementationPlan::query()
            ->where('diagnosis_assessment_id', $assessment->id)
            ->whereIn('status', [
                TransformationImplementationPlan::STATUS_PRESENTED,
                TransformationImplementationPlan::STATUS_ACCEPTED,
                TransformationImplementationPlan::STATUS_ACTIVE,
                TransformationImplementationPlan::STATUS_COMPLETED,
            ])
            ->whereNotNull('presented_at')
            ->with([
                'phases' => fn ($query) => $query->orderBy('sequence'),
                'phases.capabilities' => fn ($query) => $query->orderBy('sequence'),
            ])
            ->orderByDesc('version')
            ->firstOrFail();

        if (isset($plan->source_snapshot['adoption_steps'])) {
            $documents = app(\App\Services\Diagnosis\DiagnosisDocument::class);
            return Inertia::render('Diagnosis/AdoptionDocument', [
                'title' => $documents::TITLES['plan'], 'company' => $assessment->organization_name,
                'lines' => $documents->lines($documents->sections($assessment,'plan',$plan->version)),
                'back' => route('diagnosis.show',$assessment,false),
                'download' => route('diagnosis.pdf',[$assessment,'plan',$plan->version],false),
            ]);
        }

        $phases = \App\Services\Diagnosis\DiagnosisDocument::publicPlanPhases($plan);

        return Inertia::render(
            'Diagnosis/ImplementationPlan',
            [
                'assessment' => [
                    'id' => $assessment->id,
                    'organization_name' => $assessment->organization_name,
                ],
                'plan' => [
                    'id' => $plan->id,
                    'version' => $plan->version,
                    'status' => $plan->status,
                    'presented_at' => $plan->presented_at?->toISOString(),
                    'phases' => $phases,
                ],
                'validation' => $validations->stateFor($plan),
                'validation_endpoints' => [
                    'review' => route(
                        'diagnosis.deliverable.review',
                        [$assessment, 'implementation-plan']
                    ),
                    'validate' => route(
                        'diagnosis.deliverable.validate',
                        [$assessment, 'implementation-plan']
                    ),
                    'request_adjustment' => route(
                        'diagnosis.deliverable.adjustment',
                        [$assessment, 'implementation-plan']
                    ),
                ],
                'roadmap_url' => $plan->diagnosis_detailed_roadmap_id
                    ? route(
                        'diagnosis.detailed_roadmap.show',
                        $assessment
                    )
                    : null,
                'diagnosis_url' => route(
                    'diagnosis.show',
                    $assessment
                ),
            ]
        );
    }
}
