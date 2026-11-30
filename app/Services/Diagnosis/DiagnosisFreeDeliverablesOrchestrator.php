<?php

namespace App\Services\Diagnosis;

use App\Models\DiagnosisAssessment;
use App\Models\DiagnosisDetailedRoadmap;
use App\Models\DiagnosisExpandedReport;
use App\Models\TransformationImplementationPlan;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DiagnosisFreeDeliverablesOrchestrator
{
    public function __construct(
        private readonly DiagnosisExpandedReportService $expandedReports,
        private readonly DiagnosisDetailedRoadmapService $roadmaps,
        private readonly TransformationImplementationPlanService $plans,
        private readonly TransformationImplementationPlanAutogenerator $autogenerator
    ) {}

    /** El solicitante mantiene bloqueada la evaluación durante toda la publicación. */
    public function publishAdoption(DiagnosisAssessment $assessment, User $actor, array $input, array $matches): void
    {
        $base = app(DiagnosisExpandedReportGenerator::class)->generate($assessment);
        $systems = [];
        foreach ($input['systems'] as $row) {
            $covered = $row['state'] === 'covered' && $row['intent'] !== 'replace';
            $systems[] = implode(' · ', array_filter([DiagnosisAdoption::AREAS[$row['area']], $row['name'] ?? null,
                DiagnosisAdoption::STATES[$row['state']], $row['state'] === 'na' ? null : DiagnosisAdoption::INTENTS[$row['intent']], $row['need'] ?? null,
                $covered ? 'Adopción: No necesaria actualmente' : null]));
        }
        $sections = array_intersect_key($base['sections'], array_flip(['executive_summary','business_context']));
        $sections['systems'] = ['title' => 'Sistemas, capacidades y necesidades', 'items' => $systems];
        $sections['goals'] = ['title' => 'Objetivos en orden de prioridad', 'items' => $input['goals']];
        $sections['information'] = ['title' => 'Información e indicadores de interés', 'items' => array_values(array_filter([
            $input['information'] ?? null, $input['indicators'] ?? null,
        ]))];
        $publication = ['status' => 'published', 'published_at' => now(), 'methodology_version' => $assessment->methodology_version,
            'generated_by_user_id' => $actor->id];
        $report = $assessment->expandedReports()->create($publication + [
            'version' => 1 + $assessment->expandedReports()->max('version'), 'sections' => $sections,
            'source_snapshot' => $base['source_snapshot'] + ['adoption' => $input],
        ]);
        $route = app(DiagnosisDetailedRoadmapGenerator::class)->adoptionRoadmap($matches,$assessment);
        $roadmap = $assessment->detailedRoadmaps()->create($publication + [
            'version' => 1 + $assessment->detailedRoadmaps()->max('version'), 'source_expanded_report_id' => $report->id,
            'roadmap' => $route, 'source_snapshot' => ['adoption_report_version' => $report->version],
        ]);
        $plans = TransformationImplementationPlan::where('diagnosis_assessment_id', $assessment->id);
        $plan = new TransformationImplementationPlan([
            'diagnosis_assessment_id' => $assessment->id, 'diagnosis_detailed_roadmap_id' => $roadmap->id,
            'version' => 1 + $plans->max('version'), 'created_by_user_id' => $actor->id, 'status' => 'presented', 'presented_at' => now(),
            'source_snapshot' => ['source_type' => 'published_roadmap', 'published_roadmap' => $route],
        ]);
        $steps = [];
        foreach ($this->autogenerator->preview($plan)['phases'] as $phase) {
            $items = [];
            foreach ($phase['initiatives'] as $initiative) {
                $items = collect($initiative['recommendations'])->pluck('prerequisite')->filter()->unique()->values()->all();
                $items[] = 'Revisar con el responsable del área los permisos y la configuración para '.$phase['name'].'.';
                $items[] = 'Practicar con el equipo un caso representativo antes de extender el uso.';
                $items[] = 'Resultado esperado: '.$phase['objective'].'. Validar el cambio con la empresa.';
            }
            $steps[] = ['title' => $phase['name'], 'items' => $items ?: ['Reevaluar cuando cambien las necesidades o la disponibilidad del catálogo.']];
        }
        $plan->source_snapshot = $plan->source_snapshot + ['adoption_steps' => $steps];
        $plan->save();
    }

    public function generateAndPresent(
        DiagnosisAssessment $assessment,
        User $actor
    ): array {
        return DB::transaction(function () use ($assessment, $actor): array {
            $locked = DiagnosisAssessment::query()
                ->whereKey($assessment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $locked->status !== 'reviewed'
                || $locked->published_at === null
            ) {
                throw ValidationException::withMessages([
                    'assessment' => [
                        'Los entregables gratuitos requieren un Diagnóstico oficial publicado.',
                    ],
                ]);
            }

            $report = DiagnosisExpandedReport::query()
                ->where('diagnosis_assessment_id', $locked->id)
                ->where('status', DiagnosisExpandedReport::STATUS_PUBLISHED)
                ->whereNotNull('published_at')
                ->orderByDesc('version')
                ->first();

            if (! $report) {
                $report = $this->expandedReports->createOrGetDraft(
                    $locked,
                    $actor
                );

                if (! $report->isPublished()) {
                    $report = $this->expandedReports->publish(
                        $report,
                        $actor
                    );
                }
            }

            $roadmap = DiagnosisDetailedRoadmap::query()
                ->where('diagnosis_assessment_id', $locked->id)
                ->where('status', DiagnosisDetailedRoadmap::STATUS_PUBLISHED)
                ->whereNotNull('published_at')
                ->orderByDesc('version')
                ->first();

            if (! $roadmap) {
                $roadmap = $this->roadmaps->createOrGetDraft(
                    $locked,
                    $actor
                );

                if (! $roadmap->isPublished()) {
                    $roadmap = $this->roadmaps->publish(
                        $roadmap,
                        $actor
                    );
                }
            }

            $plan = $this->plans->latestForAssessment($locked);

            if (
                ! $plan
                || in_array(
                    $plan->status,
                    [
                        TransformationImplementationPlan::STATUS_COMPLETED,
                        TransformationImplementationPlan::STATUS_CANCELLED,
                    ],
                    true
                )
            ) {
                $plan = $this->plans->createDraftFromPublishedRoadmap(
                    $roadmap,
                    $actor
                );
            }

            if (
                $plan->status === TransformationImplementationPlan::STATUS_DRAFT
                && ! $plan->phases()->exists()
            ) {
                $plan = $this->autogenerator->generate(
                    $plan,
                    $actor->id
                );
            }

            if ($plan->status === TransformationImplementationPlan::STATUS_DRAFT) {
                $plan = $this->plans->markPresented(
                    $plan,
                    $actor
                );
            }

            AuditService::log(
                'diagnosis_free_deliverables_generated_and_presented',
                $locked,
                [
                    'assessment_id' => $locked->id,
                    'expanded_report_id' => $report->id,
                    'expanded_report_version' => $report->version,
                    'roadmap_id' => $roadmap->id,
                    'roadmap_version' => $roadmap->version,
                    'implementation_plan_id' => $plan->id,
                    'implementation_plan_version' => $plan->version,
                    'implementation_plan_status' => $plan->status,
                    'actor_user_id' => $actor->id,
                    'purchase_required' => false,
                    'payment_required' => false,
                    'modality_required' => false,
                    'subscription_created' => false,
                ]
            );

            return [
                'expanded_report' => $report,
                'roadmap' => $roadmap,
                'implementation_plan' => $plan,
            ];
        }, 3);
    }
}
