<script setup lang="ts">
/**
 * Evaluaciones de Branding (administración). Las empresas que iniciaron su
 * evaluación de Branding e Identidad Digital: una fila por empresa, con
 * cuántas áreas van evaluadas, cuántas requieren atención y en qué estado
 * está. Toda la fila abre la evaluación.
 */
import { Head } from '@inertiajs/vue3';
import { Palette } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import ListCount from '@/components/panel/ListCount.vue';
import SearchField from '@/components/panel/SearchField.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import { type BreadcrumbItem } from '@/types';

type EvaluationRow = {
    id: number;
    company: {
        id: number;
        name: string;
    };
    status: string;
    status_label: string;
    activated_at: string | null;
    started_at: string | null;
    summary: {
        total: number;
        evaluated: number;
        pending: number;
        requires_attention: number;
        adequate: number;
        not_applicable: number;
        all_evaluated: boolean;
    };
    url: string;
};

const props = defineProps<{
    evaluations: EvaluationRow[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Branding', href: '/admin/branding-evaluations' },
];

/** Ámbar mientras la empresa espera que LAUDA empiece; verde cuando terminó. */
const statusTones: Record<string, PanelTone> = {
    activated: 'waiting',
    in_progress: 'info',
    ready_for_review: 'info',
    validated: 'good',
    completed: 'good',
};

// El servidor envía la lista completa; con muchas, se busca aquí mismo.
const search = ref('');
const rows = computed(() => {
    const text = search.value.trim().toLocaleLowerCase('es');

    return text
        ? props.evaluations.filter((row) =>
              row.company.name.toLocaleLowerCase('es').includes(text),
          )
        : props.evaluations;
});

/** Desde cuándo y cuánto va evaluado. */
function detail(row: EvaluationRow): string {
    const since = row.started_at ?? row.activated_at;

    return [
        since ? `Iniciada el ${formatDay(since)}` : null,
        row.summary.total
            ? `${row.summary.evaluated} de ${row.summary.total} áreas evaluadas`
            : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

const attention = (row: EvaluationRow) =>
    row.summary.requires_attention === 1
        ? '1 área requiere atención'
        : `${row.summary.requires_attention} áreas requieren atención`;
</script>

<template>
    <Head title="Evaluaciones de Branding" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Evaluaciones de Branding"
            description="Las empresas que iniciaron su evaluación de Branding e Identidad Digital. Toca una para evaluar sus áreas y anotar lo que requiere atención."
        >
            <div class="space-y-4">
                <SearchField
                    v-if="props.evaluations.length > 8"
                    v-model="search"
                    label="Buscar empresa"
                    placeholder="Nombre de la empresa"
                    class="sm:max-w-sm"
                />

                <ListCount
                    v-if="props.evaluations.length"
                    :total="rows.length"
                    one="evaluación"
                    many="evaluaciones"
                />

                <EmptyState
                    v-if="props.evaluations.length === 0"
                    :icon="Palette"
                    title="Todavía no hay evaluaciones de Branding"
                    text="Cuando una empresa inicie su evaluación de Branding e Identidad Digital, la verás aquí."
                />

                <EmptyState
                    v-else-if="rows.length === 0"
                    :icon="Palette"
                    title="No hay empresas con ese nombre"
                    text="Revisa cómo está escrito o borra la búsqueda."
                />

                <DataList v-else>
                    <DataRow v-for="row in rows" :key="row.id" :href="row.url">
                        <template #title>{{ row.company.name }}</template>
                        <template v-if="detail(row)" #meta>
                            {{ detail(row) }}
                        </template>
                        <template #aside>
                            <span
                                v-if="row.summary.requires_attention > 0"
                                class="text-sm font-semibold text-slate-800 dark:text-slate-200"
                            >
                                {{ attention(row) }}
                            </span>
                            <StatusPill
                                :tone="statusTones[row.status] ?? 'neutral'"
                            >
                                {{ row.status_label }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>
            </div>
        </PortalPage>
    </AppLayout>
</template>
