<script setup lang="ts">
/**
 * Transformación (administración). El recorrido de cada empresa en LAUDA
 * 360: en qué etapa va, si ya tiene plan y definición, y un enlace a cada
 * documento. Solo sirve para seguir el avance; aquí no se cambia nada.
 */
import { Head, Link } from '@inertiajs/vue3';
import { Compass } from 'lucide-vue-next';
import EmptyState from '@/components/panel/EmptyState.vue';
import StatTile from '@/components/panel/StatTile.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelCard, type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type Capability = {
    key: string;
    label: string;
};

type Row = {
    contact_id: number;
    assessment_id: number;
    company: string;
    contact: {
        name: string;
        email: string;
    };
    assessment_status: string | null;
    plan: {
        id: number;
        version: number;
        status: string;
    } | null;
    definition: {
        id: number;
        version: number;
        status: string;
    } | null;
    capabilities: Capability[];
    bi_present: boolean;
    current_stage: string;
    urls: {
        diagnosis: string;
        expanded_report: string;
        detailed_roadmap: string;
        implementation_plan: string;
        definition: string | null;
    };
};

const props = defineProps<{
    rows: Row[];
    stats: {
        total: number;
        with_plan: number;
        with_definition: number;
        definitions_ready: number;
        bi: number;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Transformación', href: '/admin/transformation-360' },
];

const planStatus: Record<string, string> = {
    draft: 'en preparación',
    under_review: 'en revisión',
    presented: 'presentado',
    accepted: 'aceptado',
    active: 'activo',
    completed: 'completado',
    cancelled: 'cancelado',
};

const definitionStatus: Record<string, string> = {
    draft: 'en borrador',
    under_review: 'en revisión',
    ready: 'lista',
};

function planLabel(row: Row): string {
    if (!row.plan) return 'Sin plan';

    return `Plan versión ${row.plan.version}, ${
        planStatus[row.plan.status] ?? row.plan.status
    }`;
}

function definitionLabel(row: Row): string {
    if (!row.definition) return 'Sin definición';

    return `Definición versión ${row.definition.version}, ${
        definitionStatus[row.definition.status] ?? row.definition.status
    }`;
}

/** Verde cuando la definición está lista; ámbar cuando el diagnóstico espera revisión. */
function stageTone(row: Row): PanelTone {
    if (row.definition?.status === 'ready') return 'good';
    if (!row.plan && row.assessment_status === 'submitted') return 'waiting';

    return 'info';
}

/** Los documentos de la empresa, en el orden en que se producen. */
function documents(row: Row): { label: string; href: string }[] {
    return [
        { label: 'Diagnóstico', href: row.urls.diagnosis },
        { label: 'Informe ampliado', href: row.urls.expanded_report },
        { label: 'Roadmap', href: row.urls.detailed_roadmap },
        { label: 'Plan', href: row.urls.implementation_plan },
        ...(row.urls.definition
            ? [{ label: 'Definición', href: row.urls.definition }]
            : []),
    ];
}

const linkClass =
    'inline-flex min-h-11 items-center rounded-md text-[15px] font-semibold text-slate-950 underline decoration-slate-400 underline-offset-4 hover:decoration-slate-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:text-white dark:hover:decoration-white';
</script>

<template>
    <Head title="Transformación" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Transformación"
            description="El recorrido de cada empresa en LAUDA 360: diagnóstico, informe ampliado, roadmap, plan y definición de la implementación."
        >
            <div class="space-y-6">
                <div
                    class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5"
                >
                    <StatTile label="Empresas">
                        {{ props.stats.total }}
                    </StatTile>
                    <StatTile label="Con plan">
                        {{ props.stats.with_plan }}
                    </StatTile>
                    <StatTile label="Con definición">
                        {{ props.stats.with_definition }}
                    </StatTile>
                    <StatTile label="Definición lista">
                        {{ props.stats.definitions_ready }}
                    </StatTile>
                    <StatTile label="Con Datos y BI">
                        {{ props.stats.bi }}
                    </StatTile>
                </div>

                <PortalSection
                    heading-id="transformation-companies"
                    title="Empresas"
                    :count="props.rows.length"
                >
                    <EmptyState
                        v-if="props.rows.length === 0"
                        :icon="Compass"
                        title="Todavía no hay empresas en LAUDA 360"
                        text="Cuando una empresa tenga su diagnóstico, aparecerá aquí con su avance."
                    />

                    <ul
                        v-else
                        :class="[
                            panelCard,
                            'divide-y divide-slate-200/80 dark:divide-slate-800',
                        ]"
                    >
                        <li
                            v-for="row in props.rows"
                            :key="row.assessment_id"
                            class="px-4 py-4 sm:px-5"
                        >
                            <div
                                class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-6"
                            >
                                <div class="min-w-0">
                                    <h3
                                        class="text-base leading-6 font-semibold break-words text-slate-950 dark:text-white"
                                    >
                                        {{ row.company }}
                                    </h3>
                                    <p
                                        class="mt-0.5 text-sm leading-6 break-words text-slate-600 dark:text-slate-400"
                                    >
                                        {{ row.contact.name }} ·
                                        {{ row.contact.email }}
                                    </p>
                                    <p
                                        class="text-sm leading-6 break-words text-slate-600 dark:text-slate-400"
                                    >
                                        {{ planLabel(row) }} ·
                                        {{ definitionLabel(row) }}
                                    </p>
                                    <p
                                        v-if="row.capabilities.length"
                                        class="text-sm leading-6 break-words text-slate-600 dark:text-slate-400"
                                    >
                                        Incluye:
                                        {{
                                            row.capabilities
                                                .map((item) => item.label)
                                                .join(', ')
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="flex shrink-0 flex-wrap items-center gap-2 sm:justify-end"
                                >
                                    <StatusPill
                                        v-if="row.bi_present"
                                        tone="neutral"
                                    >
                                        Datos y BI
                                    </StatusPill>
                                    <StatusPill :tone="stageTone(row)">
                                        {{ row.current_stage }}
                                    </StatusPill>
                                </div>
                            </div>
                            <nav
                                :aria-label="`Documentos de ${row.company}`"
                                class="mt-1 flex flex-wrap items-center gap-x-5"
                            >
                                <Link
                                    v-for="item in documents(row)"
                                    :key="item.label"
                                    :href="item.href"
                                    :class="linkClass"
                                >
                                    {{ item.label }}
                                </Link>
                            </nav>
                        </li>
                    </ul>
                </PortalSection>
            </div>
        </PortalPage>
    </AppLayout>
</template>
