<?php

namespace App\Services\Diagnosis;

use App\Models\DiagnosisAssessment;
use App\Models\TransformationImplementationPlan;
use Illuminate\Support\Arr;

final class DiagnosisDocument
{
    public const TITLES = ['diagnostico' => 'Informe de Diagnóstico', 'ampliado' => 'Informe Ampliado', 'roadmap' => 'Roadmap Detallado', 'plan' => 'Plan de Implementación'];

    private function published(DiagnosisAssessment $assessment, string $type)
    {
        return match ($type) {
            'ampliado' => $assessment->expandedReports()->where('status', 'published')->whereNotNull('published_at'),
            'roadmap' => $assessment->detailedRoadmaps()->where('status', 'published')->whereNotNull('published_at'),
            'plan' => TransformationImplementationPlan::where('diagnosis_assessment_id', $assessment->id)
                ->whereIn('status', ['presented', 'accepted', 'active', 'completed'])->whereNotNull('presented_at'),
            default => abort(404),
        };
    }

    public function versions(DiagnosisAssessment $assessment): array
    {
        $versions = ['diagnostico' => [1]];
        foreach (['ampliado', 'roadmap', 'plan'] as $type) {
            $versions[$type] = $this->published($assessment, $type)->orderByDesc('version')->pluck('version')->all();
        }

        return $versions;
    }

    public function sections(DiagnosisAssessment $assessment, string $type, int $version): array
    {
        if ($type === 'diagnostico') {
            abort_unless($version === 1, 404);
            $sections = app(DiagnosisExpandedReportGenerator::class)->generate($assessment)['sections'];
            if (filled($assessment->review_summary)) $sections['executive_summary']['body'] = $assessment->review_summary;
            $sections['maturity_interpretation']['maturity']['level'] = $assessment->maturity_level;
            $sections['maturity_interpretation']['urgency']['level'] = $assessment->urgency_level;

            return Arr::only($sections, ['executive_summary', 'business_context', 'maturity_interpretation', 'dimension_analysis', 'critical_gaps', 'improvement_opportunities', 'relative_strengths'])
                + ['priorities' => ['title' => 'Prioridades del diagnóstico', 'items' => $assessment->review_priorities ?? []]];
        }
        $document = $this->published($assessment, $type)->where('version', $version)->firstOrFail();
        if ($type === 'ampliado') {
            return $document->sections;
        }
        if ($type === 'plan') {
            if (isset($document->source_snapshot['adoption_steps'])) {
                return $document->source_snapshot['adoption_steps'];
            }
            $document->load(['phases' => fn ($query) => $query->orderBy('sequence'),
                'phases.capabilities' => fn ($query) => $query->orderBy('sequence')]);
            return self::publicPlanPhases($document)->toArray();
        }
        if (! isset($document->source_snapshot['adoption_report_version'])) {
            return Arr::only($document->roadmap, ['executive_direction', 'planning_principles', 'horizons', 'phases', 'initiatives', 'governance', 'success_framework', 'scope_note']);
        }
        $sections = [];
        foreach ($document->roadmap['initiatives'] as $step) {
            $items = [];
            foreach ($step['recommendations'] as $row) {
                $items[] = $row['priority'].' · '.$row['availability'];
                $items[] = 'Necesidad: '.$row['need'];
                $items[] = 'Objetivo: '.$row['goal'];
                $items[] = $row['reason'];
                if (!empty($row['includes'])) $items[] = 'Incluye: '.implode(', ', $row['includes']);
                if ($row['prerequisite']) $items[] = 'Preparación: '.$row['prerequisite'];
            }
            $sections[] = ['title' => $step['title'], 'items' => $items];
        }

        return $sections ?: [['title' => 'Sin adopciones recomendadas actualmente', 'body' => 'Las necesidades declaradas no requieren una solución disponible del catálogo.']];
    }

    public static function publicPlanPhases(TransformationImplementationPlan $plan): \Illuminate\Support\Collection
    {
        return $plan->phases
            ->map(function ($phase): array {
                $initiatives = collect(
                    data_get($phase->source_snapshot, 'initiatives', [])
                )->map(fn ($initiative): array => [
                    'id' => data_get($initiative, 'id'),
                    'priority' => data_get($initiative, 'priority'),
                    'title' => data_get($initiative, 'title'),
                    'objective' => data_get($initiative, 'objective'),
                    'actions' => data_get($initiative, 'actions', []),
                    'owner_role' => data_get($initiative, 'owner_role'),
                    'dependencies' => data_get($initiative, 'dependencies', []),
                    'success_metrics' => data_get($initiative, 'success_metrics', []),
                ])->values();

                $capabilities = $phase->capabilities
                    ->filter(function ($capability): bool {
                        $kind = data_get(
                            $capability->source_snapshot,
                            'kind'
                        );
                        $subscriptionCandidate = (bool) data_get(
                            $capability->source_snapshot,
                            'subscription_candidate',
                            false
                        );

                        return $kind !== 'subscription_service'
                            && ! $subscriptionCandidate;
                    })
                    ->map(fn ($capability): array => [
                        'id' => $capability->id,
                        'sequence' => $capability->sequence,
                        'capability_key' => $capability->capability_key,
                        'capability_label' => $capability->capability_label,
                        'summary' => $capability->capability_summary,
                        'kind' => 'professional_service',
                        'includes' => data_get(
                            $capability->source_snapshot,
                            'includes',
                            []
                        ),
                        'requires_lauda_review' => (bool) data_get(
                            $capability->source_snapshot,
                            'requires_lauda_review',
                            false
                        ),
                        'commercial_readiness' => data_get(
                            $capability->source_snapshot,
                            'commercial_readiness'
                        ),
                        'activation_policy' => data_get(
                            $capability->source_snapshot,
                            'activation_policy'
                        ),
                        'recommendation_basis' => data_get(
                            $capability->source_snapshot,
                            'recommendation_basis'
                        ),
                    ])
                    ->values();

                return [
                    'id' => $phase->id,
                    'sequence' => $phase->sequence,
                    'name' => $phase->name,
                    'objective' => $phase->objective,
                    'horizon' => data_get(
                        $phase->source_snapshot,
                        'horizon'
                    ),
                    'initiative_ids' => data_get(
                        $phase->source_snapshot,
                        'initiative_ids',
                        []
                    ),
                    'initiatives' => $initiatives,
                    'dependencies' => data_get(
                        $phase->source_snapshot,
                        'dependencies',
                        []
                    ),
                    'deliverables' => data_get(
                        $phase->source_snapshot,
                        'deliverables',
                        []
                    ),
                    'capabilities' => $capabilities,
                ];
            })
            ->values();
    }

    /** Only public document sections are received here, never model attributes or source snapshots. */
    public function lines(array $sections): array
    {
        $lines = [];
        $walk = function ($values) use (&$walk, &$lines) {
            if (isset($values['question_id'])) {
                $answer = isset($values['answer']) ? $values['answer'].'/5' : 'Sin respuesta';
                $lines[] = trim($values['question_id'].' · '.$answer.' '.($values['note'] ?? ''));
                return;
            }
            foreach ($values as $key => $value) {
                if (in_array($key, ['source_snapshot', 'internal_notes', 'key', 'id', 'empty_message', 'classification'], true)) {
                    continue;
                }
                if (is_array($value)) {
                    $walk($value);
                } elseif (is_scalar($value) && ! is_bool($value) && (string) $value !== '') {
                    $label = ['score' => 'Puntuación', 'activity_type' => 'Actividad', 'sector' => 'Sector', 'customer_market' => 'Mercado', 'objective' => 'Objetivo'][$key] ?? null;
                    $lines[] = ($label ? $label.': ' : '').$value;
                }
            }
        };
        foreach ($sections as $section) {
            if (is_array($section) && isset($section['title'])) {
                $lines[] = $section['title'];
                unset($section['title']);
            }
            if (is_array($section) && isset($section['empty_message']) && empty($section['items'])) {
                $lines[] = $section['empty_message'];
            }
            $walk(is_array($section) ? $section : [$section]);
            $lines[] = '';
        }

        return $lines;
    }
}
