<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { ChartNoAxesColumn } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FilterPills from '@/components/panel/FilterPills.vue';
import StatTile from '@/components/panel/StatTile.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay } from '@/lib/portalFormat';
import type { BreadcrumbItem } from '@/types';

type ServiceOpt = { id: number; title: string; slug?: string | null };

const props = defineProps<{
    company: { id: number; name: string; currency: string; timezone: string };
    subscription: null | {
        id: number;
        status: string;
        billing_cycle: string;
        currency: string;
        trial_ends_at_human?: string | null;
        period_end_human?: string | null;
    };
    filters: {
        from: string | null;
        to: string | null;
        service_id: number | null;
    };
    services: ServiceOpt[];
    summary: { total_records: number; total_quantity: string };

    by_service: Array<{
        service: { id: number; title: string; slug?: string | null };
        total_records: number;
        total_quantity: string;
        unit_name?: string | null;
    }>;

    rows: Array<{
        id: number;
        occurred_on: string;
        service: { id: number; title: string; slug?: string | null };
        quantity: string;
        unit_name?: string | null;
        meta?: any;
        created_at?: string;
    }>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Uso', href: '/subscriber/usage' },
];

// -------------------------
// Fechas: períodos con nombre en lugar de dos calendarios
// -------------------------
type RangeKey = '7' | '30' | 'month' | 'custom';

const rangeOptions: { value: RangeKey; label: string }[] = [
    { value: '7', label: 'Últimos 7 días' },
    { value: '30', label: 'Últimos 30 días' },
    { value: 'month', label: 'Este mes' },
    { value: 'custom', label: 'Otras fechas' },
];

const iso = (day: Date) =>
    `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}`;

/** Hoy en la zona horaria de la empresa. */
function today(): Date {
    try {
        const text = new Intl.DateTimeFormat('en-CA', {
            timeZone: props.company.timezone || undefined,
        }).format(new Date());
        return new Date(`${text}T12:00:00`);
    } catch {
        return new Date();
    }
}

function rangeDates(key: Exclude<RangeKey, 'custom'>) {
    const end = today();
    const start = new Date(end);
    if (key === 'month') start.setDate(1);
    else start.setDate(end.getDate() - (key === '7' ? 6 : 29));

    return { from: iso(start), to: iso(end) };
}

/** Sin fechas en la dirección, el servidor muestra los últimos 30 días. */
function detectRange(): RangeKey {
    if (!usePage().url.includes('from=')) return '30';

    for (const key of ['7', '30', 'month'] as const) {
        const dates = rangeDates(key);
        if (
            dates.from === props.filters.from &&
            dates.to === props.filters.to
        ) {
            return key;
        }
    }

    return 'custom';
}

const range = ref<RangeKey>(detectRange());
const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');
// «Todas» es la cadena vacía: un <select> no muestra bien la opción null.
const serviceId = ref<number | ''>(props.filters.service_id || '');

const hasSubscription = computed(() => !!props.subscription?.id);

function applyFilters() {
    router.get(
        '/subscriber/usage',
        {
            from: from.value || null,
            to: to.value || null,
            service_id: serviceId.value || null,
        },
        { preserveScroll: true, preserveState: true },
    );
}

function setRange(key: RangeKey) {
    range.value = key;
    if (key === 'custom') return; // se aplica con «Ver»

    const dates = rangeDates(key);
    from.value = dates.from;
    to.value = dates.to;
    applyFilters();
}

// -------------------------
// Helpers
// -------------------------
/** «1234.5000» → «1,234.5»; las cantidades se leen como números, no como columnas de base de datos. */
function qty(v: unknown): string {
    const n = Number(
        String(v ?? '')
            .replace(/,/g, '')
            .trim(),
    );
    return Number.isFinite(n)
        ? new Intl.NumberFormat('es-DO', { maximumFractionDigits: 2 }).format(n)
        : '—';
}

/**
 * Unidad de cada aplicación («ventas», «comprobantes»). Si el resumen no la
 * trae, se toma del primer registro que la tenga.
 */
const units = computed(() => {
    const map = new Map<number, string>();
    for (const summary of props.by_service) {
        const name = (summary.unit_name ?? '').trim();
        if (name) map.set(summary.service.id, name);
    }
    for (const row of props.rows) {
        const name = (row.unit_name ?? '').trim();
        if (name && !map.has(row.service.id)) map.set(row.service.id, name);
    }

    return map;
});

const unit = (serviceId: number) => units.value.get(serviceId) ?? '';

/** Una fila por día y una columna por aplicación: así se compara de un vistazo. */
const days = computed(() => {
    const byDay = new Map<string, Map<number, number>>();
    for (const row of props.rows) {
        const day = String(row.occurred_on).slice(0, 10);
        const amount = Number(row.quantity);
        if (!Number.isFinite(amount)) continue;

        const perApp = byDay.get(day) ?? new Map<number, number>();
        perApp.set(row.service.id, (perApp.get(row.service.id) ?? 0) + amount);
        byDay.set(day, perApp);
    }

    return [...byDay]
        .sort(([a], [b]) => b.localeCompare(a))
        .map(([day, perApp]) => ({ day, perApp }));
});
</script>

<template>
    <Head title="Uso" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.company.name"
            title="Uso"
            :description="
                props.subscription?.period_end_human
                    ? `Lo que tu empresa ha usado de cada aplicación. El período actual termina el ${formatDay(props.subscription.period_end_human)}.`
                    : 'Lo que tu empresa ha usado de cada aplicación.'
            "
        >
            <EmptyState
                v-if="!hasSubscription"
                :icon="ChartNoAxesColumn"
                title="Todavía no hay uso que mostrar"
                text="Cuando tengas una suscripción activa, aquí verás cuánto usas cada aplicación."
            />

            <template v-else>
                <div class="space-y-3">
                    <div
                        class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
                    >
                        <FilterPills
                            label="Fechas"
                            :options="rangeOptions"
                            :model-value="range"
                            @update:model-value="setRange"
                        />
                        <label
                            v-if="props.services.length > 1"
                            class="panel-form flex items-center gap-2 lg:shrink-0"
                        >
                            <span class="shrink-0">Aplicación</span>
                            <select
                                v-model="serviceId"
                                class="!mt-0 lg:w-56"
                                @change="applyFilters"
                            >
                                <option value="">Todas</option>
                                <option
                                    v-for="s in props.services"
                                    :key="s.id"
                                    :value="s.id"
                                >
                                    {{ s.title }}
                                </option>
                            </select>
                        </label>
                    </div>

                    <form
                        v-if="range === 'custom'"
                        :class="[
                            panelCard,
                            'panel-form grid gap-4 p-5 sm:grid-cols-[1fr_1fr_auto] sm:items-end',
                        ]"
                        @submit.prevent="applyFilters"
                    >
                        <label>
                            Desde
                            <input v-model="from" type="date" required />
                        </label>
                        <label>
                            Hasta
                            <input v-model="to" type="date" required />
                        </label>
                        <button type="submit" :class="panelButton.dark">
                            Ver
                        </button>
                    </form>

                    <p
                        v-if="props.filters.from && props.filters.to"
                        class="text-sm text-slate-600 dark:text-slate-400"
                    >
                        Del {{ formatDay(props.filters.from) }} al
                        {{ formatDay(props.filters.to) }}.
                    </p>
                </div>

                <EmptyState
                    v-if="props.by_service.length === 0"
                    :icon="ChartNoAxesColumn"
                    title="No hay uso en estas fechas"
                    text="Prueba con un período más largo."
                />

                <template v-else>
                    <PortalSection
                        heading-id="by-app-title"
                        title="Por aplicación"
                        description="El total de estas fechas."
                    >
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <StatTile
                                v-for="r in props.by_service"
                                :key="`svc-${r.service.id}`"
                                :label="r.service.title || 'Aplicación'"
                            >
                                {{ qty(r.total_quantity) }}
                                <span
                                    v-if="unit(r.service.id)"
                                    class="text-base font-medium tracking-normal text-slate-600 dark:text-slate-400"
                                    >{{ unit(r.service.id) }}</span
                                >
                            </StatTile>
                        </div>
                    </PortalSection>

                    <PortalSection
                        v-if="days.length"
                        heading-id="rows-title"
                        title="Día por día"
                        description="Del más reciente al más antiguo."
                    >
                        <!-- En el teléfono: una ficha por día, sin deslizar de lado. -->
                        <ul
                            :class="[
                                panelCard,
                                'divide-y divide-slate-200/80 sm:hidden dark:divide-slate-800',
                            ]"
                        >
                            <li
                                v-for="entry in days"
                                :key="`m-${entry.day}`"
                                class="px-4 py-4"
                            >
                                <p
                                    class="text-base font-semibold text-slate-950 dark:text-white"
                                >
                                    {{ formatDay(entry.day) }}
                                </p>
                                <dl class="mt-1.5 space-y-1 text-[15px]">
                                    <template
                                        v-for="r in props.by_service"
                                        :key="`m-${entry.day}-${r.service.id}`"
                                    >
                                        <div
                                            v-if="
                                                entry.perApp.has(r.service.id)
                                            "
                                            class="flex items-baseline justify-between gap-3"
                                        >
                                            <dt
                                                class="min-w-0 break-words text-slate-600 dark:text-slate-400"
                                            >
                                                {{
                                                    r.service.title ||
                                                    'Aplicación'
                                                }}
                                            </dt>
                                            <dd
                                                class="shrink-0 font-semibold text-slate-950 tabular-nums dark:text-white"
                                            >
                                                {{
                                                    qty(
                                                        entry.perApp.get(
                                                            r.service.id,
                                                        ),
                                                    )
                                                }}
                                                <span
                                                    v-if="unit(r.service.id)"
                                                    class="font-normal text-slate-600 dark:text-slate-400"
                                                    >{{
                                                        unit(r.service.id)
                                                    }}</span
                                                >
                                            </dd>
                                        </div>
                                    </template>
                                </dl>
                            </li>
                        </ul>

                        <div
                            :class="[
                                panelCard,
                                'panel-form hidden overflow-x-auto sm:block',
                            ]"
                        >
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Día</th>
                                        <th
                                            v-for="r in props.by_service"
                                            :key="`col-${r.service.id}`"
                                            scope="col"
                                            class="text-right"
                                        >
                                            {{
                                                r.service.title || 'Aplicación'
                                            }}
                                            <span
                                                v-if="unit(r.service.id)"
                                                class="block text-[13px] font-medium"
                                                >{{ unit(r.service.id) }}</span
                                            >
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="entry in days" :key="entry.day">
                                        <th
                                            scope="row"
                                            class="whitespace-nowrap"
                                        >
                                            {{ formatDay(entry.day) }}
                                        </th>
                                        <td
                                            v-for="r in props.by_service"
                                            :key="`cell-${entry.day}-${r.service.id}`"
                                            class="text-right tabular-nums"
                                            :class="
                                                entry.perApp.has(r.service.id)
                                                    ? 'text-slate-950 dark:text-white'
                                                    : 'text-slate-400'
                                            "
                                        >
                                            {{
                                                entry.perApp.has(r.service.id)
                                                    ? qty(
                                                          entry.perApp.get(
                                                              r.service.id,
                                                          ),
                                                      )
                                                    : '—'
                                            }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </PortalSection>
                </template>
            </template>
        </PortalPage>
    </AppLayout>
</template>
