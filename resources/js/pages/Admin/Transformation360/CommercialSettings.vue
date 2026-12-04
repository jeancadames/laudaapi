<script setup lang="ts">
/**
 * Tarifas de implementación (administración). Precio y duración de cada
 * parte de la implementación de un plan, por modalidad: una fila por nivel
 * de esfuerzo de las iniciativas y una por servicio profesional. Se guarda
 * todo junto. Hoy el panel no calcula cotizaciones con estas tarifas (el
 * cálculo está reservado en el servidor y nada lo llama), y la pantalla lo
 * dice así.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick } from 'vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { currencyName } from '@/lib/regionChoices';
import { dashboard } from '@/routes';
import { type BreadcrumbItem } from '@/types';

type RateValue = {
    price_amount: number | string | null;
    duration_days: number | string | null;
};

type ModalityMatrix = {
    initiative_effort: Record<string, RateValue>;
    professional_capabilities: Record<string, RateValue>;
};

type Matrix = {
    version: string;
    currency: string;
    duration_unit: string;
    modalities: Record<string, ModalityMatrix>;
};

const props = defineProps<{
    matrix: Matrix;
    readiness: {
        ready: boolean;
        version: string | null;
        currency: string;
        missing: string[];
        missing_count: number;
    };
    modality_options: Array<{
        key: string;
        label: string;
        summary: string | null;
    }>;
    effort_labels: Record<string, string>;
    professional_labels: Record<string, string>;
    endpoints: {
        update: string;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Transformación', href: '/admin/transformation-360' },
    {
        title: 'Tarifas de implementación',
        href: '/admin/transformation-360/commercial-settings',
    },
];

const clone = (value: Record<string, ModalityMatrix>) =>
    JSON.parse(JSON.stringify(value)) as Record<string, ModalityMatrix>;

const form = useForm({
    modalities: clone(props.matrix.modalities),
});

/** Los dos grupos de filas de cada modalidad, con el nombre de cada fila. */
const groups = computed(() => [
    {
        key: 'initiative_effort' as const,
        title: 'Iniciativas',
        hint: 'Lo que suma cada iniciativa del roadmap, según el esfuerzo que requiere.',
        rows: ['low', 'medium', 'high'].map((key) => ({
            key,
            label: props.effort_labels[key] ?? key,
        })),
    },
    {
        key: 'professional_capabilities' as const,
        title: 'Servicios profesionales',
        hint: 'Solo se suman cuando el plan los incluye.',
        rows: ['procedures_guide', 'branding_identity'].map((key) => ({
            key,
            label: props.professional_labels[key] ?? key,
        })),
    },
]);

const path = (modality: string, group: string, row: string) =>
    `modalities.${modality}.${group}.${row}`;

/** Cuántos datos le faltan a una modalidad, según el servidor. */
const missingIn = (modality: string) =>
    props.readiness.missing.filter((item) =>
        item.startsWith(`modalities.${modality}.`),
    ).length;

const missingLabel = (count: number) =>
    count === 1 ? 'Falta 1 dato' : `Faltan ${count} datos`;

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);
const hasErrors = computed(() => Object.keys(form.errors).length > 0);

/** El error de una fila: del par, del precio o de la duración. */
const rowError = (key: string) =>
    errors.value[key] ??
    errors.value[`${key}.price_amount`] ??
    errors.value[`${key}.duration_days`];

function save() {
    form.patch(props.endpoints.update, {
        preserveScroll: true,
        onSuccess: () => {
            // El servidor redondea los precios: se vuelve a leer lo guardado.
            form.defaults({ modalities: clone(props.matrix.modalities) });
            form.reset();
        },
        onError: () =>
            nextTick(() =>
                document
                    .querySelector('[data-row-error]')
                    ?.scrollIntoView({ block: 'center' }),
            ),
    });
}
</script>

<template>
    <Head title="Tarifas de implementación" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Tarifas de implementación"
            description="Precio y duración de cada parte de la implementación de un plan, según quién haga el trabajo."
            :back="{
                href: '/admin/transformation-360',
                label: 'Transformación',
            }"
        >
            <form
                class="panel-form space-y-6"
                novalidate
                @submit.prevent="save"
            >
                <div :class="[panelCard, 'space-y-3 px-5 py-4']">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <StatusPill
                            :tone="props.readiness.ready ? 'good' : 'waiting'"
                        >
                            {{
                                props.readiness.ready
                                    ? 'Completas'
                                    : missingLabel(
                                          props.readiness.missing_count,
                                      )
                            }}
                        </StatusPill>
                        <p class="hint">
                            {{
                                props.readiness.ready
                                    ? 'Están todos los precios y duraciones.'
                                    : 'Cada fila lleva su precio y su duración, o los dos vacíos.'
                            }}
                            Los precios van en
                            {{ currencyName(props.matrix.currency) }} ({{
                                props.matrix.currency
                            }}).
                        </p>
                    </div>
                    <p class="hint">
                        Por ahora estas tarifas solo quedan guardadas: el panel
                        todavía no calcula cotizaciones de implementación con
                        ellas. Las mensualidades y anualidades de las
                        aplicaciones (Social, CRM, POS, ECF y demás) no van
                        aquí; están en
                        <Link
                            href="/admin/business-catalog"
                            class="font-semibold text-slate-950 underline decoration-slate-400 underline-offset-4 hover:decoration-slate-950 dark:text-white"
                        >
                            Catálogo, Tarifas</Link
                        >.
                    </p>
                </div>

                <section
                    v-for="option in props.modality_options"
                    :key="option.key"
                    :aria-labelledby="`modality-${option.key}`"
                    :class="panelCard"
                >
                    <div
                        class="flex flex-col gap-2 border-b border-slate-200/80 px-5 py-4 sm:flex-row sm:items-start sm:justify-between sm:gap-6 dark:border-slate-800"
                    >
                        <div class="min-w-0">
                            <h2
                                :id="`modality-${option.key}`"
                                class="text-lg font-bold text-slate-950 dark:text-white"
                            >
                                {{ option.label }}
                            </h2>
                            <p v-if="option.summary" class="hint mt-0.5">
                                {{ option.summary }}
                            </p>
                        </div>
                        <StatusPill
                            :tone="missingIn(option.key) ? 'waiting' : 'good'"
                            class="shrink-0 self-start"
                        >
                            {{
                                missingIn(option.key)
                                    ? missingLabel(missingIn(option.key))
                                    : 'Completa'
                            }}
                        </StatusPill>
                    </div>

                    <template v-if="form.modalities[option.key]">
                        <div
                            v-for="group in groups"
                            :key="group.key"
                            class="border-b border-slate-200/80 pb-3 last:border-b-0 dark:border-slate-800"
                        >
                            <div
                                class="grid grid-cols-2 gap-x-4 px-5 pt-4 sm:grid-cols-[minmax(0,1fr)_11rem_9rem]"
                            >
                                <div class="col-span-2 sm:col-span-1">
                                    <h3
                                        class="text-[15px] font-bold text-slate-950 dark:text-white"
                                    >
                                        {{ group.title }}
                                    </h3>
                                    <p class="hint">{{ group.hint }}</p>
                                </div>
                                <p
                                    class="group-label hidden self-end sm:block"
                                    aria-hidden="true"
                                >
                                    Precio ({{ props.matrix.currency }})
                                </p>
                                <p
                                    class="group-label hidden self-end sm:block"
                                    aria-hidden="true"
                                >
                                    Duración (días)
                                </p>
                            </div>

                            <div
                                v-for="row in group.rows"
                                :key="row.key"
                                role="group"
                                :aria-labelledby="`row-${option.key}-${group.key}-${row.key}`"
                                class="grid grid-cols-2 gap-x-4 px-5 py-3 sm:grid-cols-[minmax(0,1fr)_11rem_9rem] sm:items-center"
                            >
                                <p
                                    :id="`row-${option.key}-${group.key}-${row.key}`"
                                    class="col-span-2 text-[15px] font-semibold text-slate-950 sm:col-span-1 dark:text-white"
                                >
                                    {{ row.label }}
                                </p>
                                <label class="mt-1.5 sm:mt-0">
                                    <span class="sm:sr-only">
                                        Precio ({{ props.matrix.currency }})
                                    </span>
                                    <input
                                        v-model="
                                            form.modalities[option.key][
                                                group.key
                                            ][row.key].price_amount
                                        "
                                        type="number"
                                        inputmode="decimal"
                                        min="0"
                                        step="0.01"
                                        class="tabular-nums sm:mt-0"
                                        :aria-invalid="
                                            rowError(
                                                path(
                                                    option.key,
                                                    group.key,
                                                    row.key,
                                                ),
                                            )
                                                ? 'true'
                                                : undefined
                                        "
                                    />
                                </label>
                                <label class="mt-1.5 sm:mt-0">
                                    <span class="sm:sr-only">
                                        Duración (días)
                                    </span>
                                    <input
                                        v-model="
                                            form.modalities[option.key][
                                                group.key
                                            ][row.key].duration_days
                                        "
                                        type="number"
                                        inputmode="numeric"
                                        min="1"
                                        step="1"
                                        class="tabular-nums sm:mt-0"
                                        :aria-invalid="
                                            rowError(
                                                path(
                                                    option.key,
                                                    group.key,
                                                    row.key,
                                                ),
                                            )
                                                ? 'true'
                                                : undefined
                                        "
                                    />
                                </label>
                                <p
                                    v-if="
                                        rowError(
                                            path(
                                                option.key,
                                                group.key,
                                                row.key,
                                            ),
                                        )
                                    "
                                    data-row-error
                                    class="field-error col-span-2 sm:col-span-3"
                                >
                                    {{
                                        rowError(
                                            path(
                                                option.key,
                                                group.key,
                                                row.key,
                                            ),
                                        )
                                    }}
                                </p>
                            </div>
                        </div>
                    </template>
                </section>

                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <p
                        v-if="hasErrors"
                        role="alert"
                        class="field-error text-[15px]"
                    >
                        {{
                            errors.commercial_matrix ??
                            'No se guardó nada. Corrige la fila marcada y vuelve a guardar.'
                        }}
                    </p>
                    <p v-else class="hint">
                        Se guardan todas las modalidades a la vez.
                    </p>
                    <button
                        type="submit"
                        :class="[panelButton.dark, 'shrink-0']"
                        :disabled="form.processing || !form.isDirty"
                    >
                        {{ form.processing ? 'Guardando…' : 'Guardar tarifas' }}
                    </button>
                </div>

                <details class="hint">
                    <summary
                        class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-slate-700 dark:text-slate-300"
                    >
                        Datos técnicos
                    </summary>
                    <p>
                        Versión de la tabla: {{ props.matrix.version }} ·
                        Moneda: {{ props.matrix.currency }}
                    </p>
                </details>
            </form>
        </PortalPage>
    </AppLayout>
</template>
