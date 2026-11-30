<?php

namespace App\Services\Ecosystem;

use App\Models\Company;
use App\Models\DiagnosisAssessment;
use App\Models\DiagnosisAccessRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SubscriberTransformation360DashboardService
{
    private const PROFESSIONAL_CAPABILITY_DETAIL_ROUTES = [
        'data_transformation_bi' => 'app.transformation.data_bi.show',
    ];

    private const PUBLIC_PLAN_STATUSES = [
        'presented',
        'accepted',
        'active',
        'completed',
    ];

    public function forCompany(
        Company $company,
        int $userId
    ): array {
        if (
            ! $this->schemaReady()
            || ! $this->canView($company, $userId)
        ) {
            return $this->emptyPayload(false);
        }

        $access = $this->latestAccessForCompany($company);
        $assessment = DiagnosisAssessment::forCompany($company)->toBase()
            ->where('is_active', true)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->first();

        if (! $assessment) {
            return $this->availablePayload($access, $company);
        }

        $expandedReport = DB::table('diagnosis_expanded_reports')
            ->where('diagnosis_assessment_id', $assessment->id)
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->first();

        $roadmap = DB::table('diagnosis_detailed_roadmaps')
            ->where('diagnosis_assessment_id', $assessment->id)
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->first();

        $plan = DB::table('transformation_implementation_plans')
            ->where('diagnosis_assessment_id', $assessment->id)
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->first();

        $diagnosisPublished = (string) $assessment->status === 'reviewed'
            && $assessment->published_at !== null;

        $planIsPublic = $plan
            && in_array((string) $plan->status, self::PUBLIC_PLAN_STATUSES, true)
            && $plan->presented_at !== null;

        $optionalCapabilities = $this->optionalCapabilities(
            $company,
            $assessment,
            $roadmap
        );

        $professionalCapabilities = $this->professionalCapabilities(
            $assessment,
            $roadmap,
            $plan
        );

        $stages = [
            [
                'key' => 'diagnosis',
                'label' => 'Diagnóstico 360',
                'state' => $diagnosisPublished ? 'completed' : 'current',
                'status_label' => $diagnosisPublished
                    ? 'Publicado'
                    : $this->diagnosisStatusLabel((string) $assessment->status),
                'description' => $diagnosisPublished
                    ? 'Resultado oficial del Diagnóstico 360 disponible.'
                    : 'El Diagnóstico 360 se encuentra en proceso.',
                'optional' => false,
                'url' => route('diagnosis.show', $assessment->id, false),
                'action_label' => 'Ver diagnóstico',
            ],
            [
                'key' => 'expanded_report',
                'label' => 'Informe Ampliado',
                'state' => $expandedReport
                    ? 'completed'
                    : ($diagnosisPublished ? 'available' : 'pending'),
                'status_label' => $expandedReport
                    ? 'Publicado'
                    : ($diagnosisPublished ? 'Continuación opcional' : 'Pendiente'),
                'description' => $expandedReport
                    ? 'Informe Ampliado gratuito publicado y disponible.'
                    : 'Entregable gratuito que profundiza hallazgos, riesgos y oportunidades.',
                'optional' => false,
                'url' => $expandedReport
                    ? route('diagnosis.expanded_report.show', $assessment->id, false)
                    : ($diagnosisPublished ? route('diagnosis.adoption', $assessment->id, false) : null),
                'action_label' => $expandedReport ? 'Ver informe' : ($diagnosisPublished ? 'Continuar a la ruta' : null),
            ],
            [
                'key' => 'roadmap',
                'label' => 'Roadmap Detallado',
                'state' => $roadmap
                    ? 'completed'
                    : ($expandedReport ? 'available' : 'pending'),
                'status_label' => $roadmap
                    ? 'Publicado'
                    : ($expandedReport ? 'En preparación' : 'Pendiente'),
                'description' => $roadmap
                    ? 'Roadmap Detallado gratuito publicado y disponible.'
                    : 'Entregable gratuito que organiza prioridades, fases e iniciativas.',
                'optional' => false,
                'url' => $roadmap
                    ? route('diagnosis.detailed_roadmap.show', $assessment->id, false)
                    : null,
                'action_label' => $roadmap ? 'Ver roadmap' : null,
            ],
            [
                'key' => 'implementation_plan',
                'label' => 'Plan de Implementación',
                'state' => $planIsPublic
                    ? (($plan->status ?? null) === 'completed' ? 'completed' : 'available')
                    : ($plan ? 'current' : 'pending'),
                'status_label' => $planIsPublic
                    ? (($plan->status ?? null) === 'completed' ? 'Completado' : 'Presentado')
                    : ($plan ? 'En preparación' : 'Pendiente'),
                'description' => $planIsPublic
                    ? 'Plan consultivo gratuito presentado para revisión.'
                    : 'Documento gratuito con fases, actividades, responsables, dependencias y entregables.',
                'optional' => false,
                'url' => $planIsPublic
                    ? route('diagnosis.implementation_plan.show', $assessment->id, false)
                    : null,
                'action_label' => $planIsPublic ? 'Ver Plan' : null,
            ],
        ];

        return [
            'visible' => true,
            'has_workflow' => true,
            'assessment_id' => (int) $assessment->id,
            'organization_name' => (string) (
                $assessment->organization_name ?: $company->name
            ),
            'current_label' => $this->currentLabel(
                $diagnosisPublished,
                (bool) $expandedReport,
                (bool) $roadmap,
                (bool) $planIsPublic
            ),
            'plan_public' => (bool) $planIsPublic,
            'optional_capabilities' => $optionalCapabilities,
            'professional_capabilities' => $professionalCapabilities,
            'stages' => $stages,
            'primary_action' => $this->primaryAction($stages),
        ];
    }

    private function canView(Company $company, int $userId): bool
    {
        if (! $company->active || ! $company->subscriber_id) {
            return false;
        }

        return DB::table('subscriber_user')
            ->join('subscribers', 'subscribers.id', '=', 'subscriber_user.subscriber_id')
            ->where('subscribers.active', true)
            ->where('subscriber_id', $company->subscriber_id)
            ->where('user_id', $userId)
            ->where('subscriber_user.active', 1)
            ->whereIn('role', ['owner', 'admin'])
            ->exists();
    }

    private function latestAccessForCompany(Company $company): ?object
    {
        return DiagnosisAccessRequest::where('meta->company_id', $company->id)
            ->where(fn ($query) => $query->whereNull('meta->subscriber_id')->orWhere('meta->subscriber_id', $company->subscriber_id))
            ->where(fn ($query) => $query->whereNull('diagnosis_assessment_id')
                ->orWhereHas('assessment', fn ($cycle) => $cycle->forCompany($company)))
            ->latest('id')->first();
    }

    private function currentLabel(
        bool $diagnosis,
        bool $expanded,
        bool $roadmap,
        bool $plan
    ): string {
        if ($plan) {
            return 'Plan de Implementación disponible';
        }
        if ($roadmap) {
            return 'Preparando Plan de Implementación';
        }
        if ($expanded) {
            return 'Preparando Roadmap Detallado';
        }
        if ($diagnosis) {
            return 'Diagnóstico publicado · Continuación opcional';
        }

        return 'Diagnóstico 360 en proceso';
    }

    private function primaryAction(array $stages): ?array
    {
        foreach (array_reverse($stages) as $stage) {
            if (! empty($stage['url']) && ! empty($stage['action_label'])) {
                return [
                    'url' => $stage['url'],
                    'label' => $stage['action_label'],
                ];
            }
        }

        return null;
    }

    private function diagnosisStatusLabel(string $status): string
    {
        return match ($status) {
            'draft', 'started' => 'En proceso',
            'submitted' => 'En revisión',
            'reviewed' => 'Revisado',
            default => 'Pendiente',
        };
    }

    private function availablePayload(?object $access, Company $company): array
    {
        return [
            'visible' => true,
            'has_workflow' => false,
            'assessment_id' => null,
            'organization_name' => $company->name,
            'current_label' => $access
                ? 'Preparando Diagnóstico 360'
                : 'Diagnóstico 360 disponible',
            'plan_public' => false,
            'optional_capabilities' => $this->optionalCapabilities(
                $company,
                null,
                null
            ),
            'professional_capabilities' => [],
            'stages' => [
                [
                    'key' => 'diagnosis',
                    'label' => 'Diagnóstico 360',
                    'state' => 'current',
                    'status_label' => $access ? 'En preparación' : 'Disponible',
                    'description' => 'Punto de partida del recorrido consultivo LAUDA 360.',
                    'optional' => false,
                    'url' => '/app/diagnostico-360',
                    'action_label' => $access ? 'Ver diagnóstico' : 'Iniciar diagnóstico',
                ],
                [
                    'key' => 'expanded_report',
                    'label' => 'Informe Ampliado',
                    'state' => 'pending',
                    'status_label' => 'Pendiente',
                    'description' => 'Entregable gratuito posterior al diagnóstico oficial.',
                    'optional' => false,
                    'url' => null,
                    'action_label' => null,
                ],
                [
                    'key' => 'roadmap',
                    'label' => 'Roadmap Detallado',
                    'state' => 'pending',
                    'status_label' => 'Pendiente',
                    'description' => 'Entregable gratuito de prioridades y fases.',
                    'optional' => false,
                    'url' => null,
                    'action_label' => null,
                ],
                [
                    'key' => 'implementation_plan',
                    'label' => 'Plan de Implementación',
                    'state' => 'pending',
                    'status_label' => 'Pendiente',
                    'description' => 'Entregable consultivo gratuito para organizar la transformación.',
                    'optional' => false,
                    'url' => null,
                    'action_label' => null,
                ],
            ],
            'primary_action' => [
                'url' => '/app/diagnostico-360',
                'label' => $access ? 'Ver diagnóstico' : 'Iniciar diagnóstico',
            ],
        ];
    }

    private function emptyPayload(bool $visible): array
    {
        return [
            'visible' => $visible,
            'has_workflow' => false,
            'assessment_id' => null,
            'organization_name' => null,
            'current_label' => null,
            'plan_public' => false,
            'optional_capabilities' => [],
            'professional_capabilities' => [],
            'stages' => [],
            'primary_action' => null,
        ];
    }

    private function optionalCapabilities(
        Company $company,
        ?object $assessment,
        ?object $roadmap
    ): array {
        $activation = null;

        if (Schema::hasTable('transformation_capability_activations')) {
            $activation = DB::table('transformation_capability_activations')
                ->where('company_id', $company->id)
                ->where('capability_key', 'branding_identity')
                ->where('status', '!=', 'cancelled')
                ->orderByDesc('activated_at')
                ->orderByDesc('id')
                ->first();
        }

        $content = [];

        if ($roadmap && isset($roadmap->roadmap)) {
            if (is_array($roadmap->roadmap)) {
                $content = $roadmap->roadmap;
            } elseif (is_string($roadmap->roadmap)) {
                $decoded = json_decode($roadmap->roadmap, true);
                $content = is_array($decoded) ? $decoded : [];
            }
        }

        $branding = data_get(
            $content,
            'transformation_capabilities.branding_identity',
            []
        );

        $branding = is_array($branding) ? $branding : [];
        $recommended = ($branding['recommended'] ?? false) === true;

        $decisionRecord = null;

        if (
            $assessment
            && Schema::hasTable('transformation_capability_decisions')
        ) {
            $decisionRecord = DB::table('transformation_capability_decisions')
                ->where('diagnosis_assessment_id', $assessment->id)
                ->where('capability_key', 'branding_identity')
                ->first();
        }

        $decision = $decisionRecord?->decision;

        if ($decision === null && $recommended) {
            $decision = 'pending';
        }

        $activated = $activation !== null;

        return [
            'branding_identity' => [
                'capability_key' => 'branding_identity',
                'title' => 'Branding e Identidad Digital',
                'optional' => true,
                'recommended' => $recommended,
                'recommendation_basis' => $branding['recommendation_basis'] ?? null,
                'decision' => $decision,
                'activated' => $activated,
                'status' => $activation?->status,
                'can_activate' => ! $activated,
                'activation_endpoint' => ! $activated
                    ? route(
                        'app.transformation.capabilities.branding_identity.activate',
                        [],
                        false
                    )
                    : null,
                'decline_endpoint' => ! $activated
                    && $assessment
                    && $recommended
                    && $decision !== 'declined'
                        ? route(
                            'diagnosis.capabilities.branding_identity.decline',
                            $assessment->id,
                            false
                        )
                        : null,
                'workspace_url' => $activated
                    ? route('app.branding.show', [], false)
                    : null,
                'roadmap_url' => $roadmap && $assessment
                    ? route(
                        'diagnosis.detailed_roadmap.show',
                        $assessment->id,
                        false
                    )
                    : null,
            ],
        ];
    }

    private function professionalCapabilities(
        ?object $assessment,
        ?object $roadmap,
        ?object $plan
    ): array {
        if (! $assessment || ! $roadmap) {
            return [];
        }

        $content = [];

        if (isset($roadmap->roadmap)) {
            if (is_array($roadmap->roadmap)) {
                $content = $roadmap->roadmap;
            } elseif (is_string($roadmap->roadmap)) {
                $decoded = json_decode(
                    $roadmap->roadmap,
                    true
                );

                $content = is_array($decoded)
                    ? $decoded
                    : [];
            }
        }

        $definitions = data_get(
            $content,
            'transformation_capabilities',
            []
        );

        if (! is_array($definitions)) {
            return [];
        }

        $result = [];

        foreach (
            $definitions as $capabilityKey => $definition
        ) {
            if (
                ! is_array($definition)
                || data_get(
                    $definition,
                    'activation_policy'
                ) !== 'implementation_only'
            ) {
                continue;
            }

            $planCapability = null;

            if (
                $plan
                && Schema::hasTable(
                    'transformation_implementation_phases'
                )
                && Schema::hasTable(
                    'transformation_implementation_phase_capabilities'
                )
            ) {
                $planCapability = DB::table(
                    'transformation_implementation_phase_capabilities as capability'
                )
                    ->join(
                        'transformation_implementation_phases as phase',
                        'phase.id',
                        '=',
                        'capability.transformation_implementation_phase_id'
                    )
                    ->where(
                        'phase.transformation_implementation_plan_id',
                        $plan->id
                    )
                    ->where(
                        'capability.capability_key',
                        $capabilityKey
                    )
                    ->select([
                        'capability.id',
                        'phase.sequence as phase_sequence',
                        'phase.name as phase_name',
                    ])
                    ->first();
            }

            $planIsPublic =
                $plan
                && in_array(
                    (string) $plan->status,
                    self::PUBLIC_PLAN_STATUSES,
                    true
                )
                && $plan->presented_at !== null;

            $result[$capabilityKey] = [
                'capability_key' => (string) $capabilityKey,

                'title' => (string) (
                    data_get(
                        $definition,
                        'title'
                    )
                    ?: $capabilityKey
                ),

                'kind' => (string) (
                    data_get(
                        $definition,
                        'type'
                    )
                    ?: 'professional_service'
                ),

                'recommended' => data_get(
                    $definition,
                    'recommended'
                ) === true,

                'recommendation_basis' => data_get(
                    $definition,
                    'recommendation_basis'
                ),

                'data_dimension_score' => data_get(
                    $definition,
                    'data_dimension_score'
                ),

                'data_priority' => data_get(
                    $definition,
                    'data_priority'
                ),

                'purpose' => data_get(
                    $definition,
                    'purpose'
                ),

                'includes' => is_array(
                    data_get(
                        $definition,
                        'includes'
                    )
                )
                        ? data_get(
                            $definition,
                            'includes'
                        )
                        : [],

                'activation_policy' => 'implementation_only',

                'commercial_note' => data_get(
                    $definition,
                    'commercial_note'
                ),

                'recommended_in_plan' => $planCapability !== null,

                'phase_sequence' => $planCapability
                        ? (int) $planCapability->phase_sequence
                        : null,

                'phase_name' => $planCapability?->phase_name,

                'roadmap_url' => route(
                    'diagnosis.detailed_roadmap.show',
                    $assessment->id,
                    false
                ),

                'plan_url' => $planIsPublic
                        ? route(
                            'diagnosis.implementation_plan.show',
                            $assessment->id,
                            false
                        )
                        : null,

                'detail_url' => $this->professionalCapabilityDetailUrl(
                    (string) $capabilityKey
                ),
            ];
        }

        return $result;
    }

    private function professionalCapabilityDetailUrl(
        string $capabilityKey
    ): ?string {
        $routeName =
            self::PROFESSIONAL_CAPABILITY_DETAIL_ROUTES[
                $capabilityKey
            ]
            ?? null;

        if (! $routeName) {
            return null;
        }

        return route(
            $routeName,
            [],
            false
        );
    }

    private function schemaReady(): bool
    {
        foreach ([
            'subscriber_user',
            'diagnosis_access_requests',
            'diagnosis_assessments',
            'diagnosis_expanded_reports',
            'diagnosis_detailed_roadmaps',
            'transformation_implementation_plans',
        ] as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }
}
