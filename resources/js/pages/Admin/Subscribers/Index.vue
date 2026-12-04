<script setup lang="ts">
/**
 * Suscriptores (administración). Los clientes de LAUDA: una fila por
 * suscriptor, con su país, su moneda y su estado. «Editar» abre los campos
 * debajo de la fila, de uno en uno; activar o desactivar se hace ahí mismo y
 * desactivar pide confirmación.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { CircleCheck, Pencil, UsersRound, X } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FilterPills from '@/components/panel/FilterPills.vue';
import ListCount from '@/components/panel/ListCount.vue';
import Pager from '@/components/panel/Pager.vue';
import SearchField from '@/components/panel/SearchField.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useServerFilters } from '@/composables/useServerFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { plainError } from '@/lib/portalErrors';
import { formatDay } from '@/lib/portalFormat';
import {
    COUNTRY_CHOICES,
    CURRENCY_CHOICES,
    TIMEZONE_CHOICES,
    countryName,
    currencyName,
    timezoneName,
    withSaved,
} from '@/lib/regionChoices';
import { dashboard } from '@/routes';
import subscribersRoutes from '@/routes/admin/subscribers';
import { type BreadcrumbItem } from '@/types';

type StatusFilter = 'all' | 'active' | 'inactive';

type Subscriber = {
    id: number;
    name: string;
    slug: string;
    country_code: string | null;
    currency: string | null;
    timezone: string | null;
    provider: string | null;
    provider_mode: 'live' | 'test' | null;
    provider_customer_id: string | null;
    active: boolean;
    created_at: string | null;
};

type Paginator<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const props = defineProps<{
    subscribers: Paginator<Subscriber>;
    filters: { search: string; status: string; provider: string };
    counts: { all: number; active: number; inactive: number };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Suscriptores', href: subscribersRoutes.index().url },
];

// ----- Filtros -----

const initialStatus: StatusFilter =
    props.filters.status === 'active' || props.filters.status === 'inactive'
        ? props.filters.status
        : 'all';

// `provider` solo llega por la dirección; se conserva al filtrar.
const { filters, isLoading, hasFilters, clear } = useServerFilters(
    '/admin/subscribers',
    {
        search: props.filters.search ?? '',
        status: initialStatus,
        provider: props.filters.provider || 'all',
    },
    () => props.subscribers.current_page,
);

const statusOptions = computed(() => [
    { value: 'all' as const, label: 'Todos', count: props.counts.all },
    { value: 'active' as const, label: 'Activos', count: props.counts.active },
    {
        value: 'inactive' as const,
        label: 'Inactivos',
        count: props.counts.inactive,
    },
]);

/** País, moneda y desde cuándo existe. */
function detail(s: Subscriber): string {
    return [
        countryName(s.country_code),
        s.currency ? `${currencyName(s.currency)} (${s.currency})` : null,
        s.created_at ? `Creado el ${formatDay(s.created_at)}` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

// ----- Editar (un suscriptor a la vez) -----

const form = useForm({
    name: '',
    slug: '',
    country_code: '',
    currency: '',
    timezone: '',
    provider: '',
    provider_mode: 'live' as 'live' | 'test',
    provider_customer_id: '',
});

const openId = ref<number | null>(null);
/** Activar o desactivar: cuál se está enviando, cuál pide confirmación y cuál falló. */
const busyId = ref<number | null>(null);
const confirmingId = ref<number | null>(null);
const toggleError = ref<number | null>(null);
/** Se intentó abrir otro suscriptor con cambios sin guardar en este. */
const blocked = ref(false);
const providerOpen = ref(false);
/** Lo último que se hizo, dicho en una frase sobre la lista. */
const notice = ref('');

const countryChoices = computed(() =>
    withSaved(COUNTRY_CHOICES, form.country_code, countryName),
);
const currencyChoices = computed(() =>
    withSaved(CURRENCY_CHOICES, form.currency, currencyName),
);
const timezoneChoices = computed(() =>
    withSaved(TIMEZONE_CHOICES, form.timezone, timezoneName),
);

function startEditing(s: Subscriber) {
    form.defaults({
        name: s.name ?? '',
        slug: s.slug ?? '',
        country_code: s.country_code ?? '',
        currency: s.currency ?? '',
        timezone: s.timezone ?? '',
        provider: s.provider ?? '',
        provider_mode: s.provider_mode === 'test' ? 'test' : 'live',
        provider_customer_id: s.provider_customer_id ?? '',
    });
    form.reset();
    form.clearErrors();
    openId.value = s.id;
    blocked.value = false;
    providerOpen.value = false;
    confirmingId.value = null;
}

function stopEditing() {
    openId.value = null;
    blocked.value = false;
    confirmingId.value = null;
    form.clearErrors();
}

function toggleEditing(s: Subscriber) {
    if (openId.value === s.id) {
        stopEditing();

        return;
    }

    // No se pierden cambios sin avisar: primero se guardan o se cancelan.
    if (openId.value !== null && form.isDirty) {
        blocked.value = true;
        nextTick(() =>
            document
                .getElementById(`subscriber-panel-${openId.value}`)
                ?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }),
        );

        return;
    }

    startEditing(s);
}

function save(s: Subscriber) {
    if (form.processing) return;
    notice.value = '';
    blocked.value = false;

    form.transform((data) => ({
        ...data,
        name: data.name.trim(),
        slug: data.slug.trim(),
        // El servidor guarda «sin proveedor» como vacío, no como texto en blanco.
        provider: data.provider.trim() || null,
        provider_customer_id: data.provider_customer_id.trim() || null,
    })).patch(`/admin/subscribers/${s.id}`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notice.value = `Se guardaron los cambios de ${form.name.trim()}.`;
            stopEditing();
            nextTick(() =>
                document.getElementById(`subscriber-edit-${s.id}`)?.focus(),
            );
        },
        onError: (errors) => {
            if (
                errors.provider ||
                errors.provider_mode ||
                errors.provider_customer_id
            ) {
                providerOpen.value = true;
            }
        },
    });
}

// ----- Activar y desactivar -----

function toggleActive(s: Subscriber) {
    if (busyId.value !== null) return;
    busyId.value = s.id;
    notice.value = '';
    toggleError.value = null;
    const wasActive = s.active;

    router.patch(
        `/admin/subscribers/toggle/${s.id}`,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                notice.value = wasActive
                    ? `${s.name} quedó inactivo.`
                    : `${s.name} quedó activo.`;
                confirmingId.value = null;
            },
            onError: () => (toggleError.value = s.id),
            onFinish: () => (busyId.value = null),
        },
    );
}

// Si el suscriptor abierto ya no está en la lista (otro filtro), se cierra.
watch(
    () => props.subscribers.data,
    (rows) => {
        if (
            openId.value !== null &&
            !rows.some((row) => row.id === openId.value)
        ) {
            stopEditing();
        }
    },
);

const saving = computed(() => form.processing || busyId.value !== null);

const fieldError = (key: keyof typeof form.errors) =>
    plainError(form.errors[key]);
</script>

<template>
    <Head title="Suscriptores" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Suscriptores"
            description="Los clientes de LAUDA. Cada suscriptor reúne a los usuarios y las empresas de un mismo cliente. Toca «Editar» para cambiar sus datos."
        >
            <div class="space-y-4">
                <div
                    class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between"
                >
                    <FilterPills
                        v-model="filters.status"
                        label="Filtrar por estado"
                        :options="statusOptions"
                    />
                    <SearchField
                        v-model="filters.search"
                        placeholder="Nombre o identificador"
                        class="lg:w-80"
                    />
                </div>

                <p
                    v-if="filters.provider !== 'all'"
                    class="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-slate-700 dark:text-slate-300"
                >
                    Viendo solo los suscriptores con el proveedor de pagos «{{
                        filters.provider
                    }}».
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center font-semibold text-slate-950 underline decoration-slate-400 underline-offset-4 dark:text-white"
                        @click="filters.provider = 'all'"
                    >
                        Ver todos
                    </button>
                </p>

                <ListCount
                    :total="props.subscribers.total"
                    one="suscriptor"
                    many="suscriptores"
                    :loading="isLoading && !saving"
                />

                <p
                    v-if="notice"
                    role="status"
                    class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-[15px] font-medium text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200"
                >
                    <CircleCheck class="size-5 shrink-0" aria-hidden="true" />
                    {{ notice }}
                </p>

                <EmptyState
                    v-if="props.subscribers.data.length === 0"
                    :icon="UsersRound"
                    :title="
                        hasFilters
                            ? 'No hay suscriptores con ese filtro'
                            : 'Todavía no hay suscriptores'
                    "
                    :text="
                        hasFilters
                            ? 'Prueba con otra búsqueda o quita los filtros.'
                            : 'Cuando LAUDA tenga clientes, aparecerán aquí.'
                    "
                >
                    <button
                        v-if="hasFilters"
                        type="button"
                        :class="panelButton.secondary"
                        @click="clear"
                    >
                        Quitar filtros
                    </button>
                </EmptyState>

                <ul
                    v-else
                    :class="[
                        panelCard,
                        'divide-y divide-slate-200/80 dark:divide-slate-800',
                    ]"
                >
                    <li v-for="s in props.subscribers.data" :key="s.id">
                        <div
                            class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6 sm:px-5"
                        >
                            <div class="min-w-0">
                                <h2
                                    class="text-base leading-6 font-semibold break-words text-slate-950 dark:text-white"
                                >
                                    {{ s.name }}
                                </h2>
                                <p
                                    v-if="detail(s)"
                                    class="mt-0.5 text-sm leading-6 break-words text-slate-600 dark:text-slate-400"
                                >
                                    {{ detail(s) }}
                                </p>
                            </div>
                            <div
                                class="flex shrink-0 flex-wrap items-center gap-3 sm:justify-end"
                            >
                                <StatusPill
                                    :tone="s.active ? 'good' : 'neutral'"
                                >
                                    {{ s.active ? 'Activo' : 'Inactivo' }}
                                </StatusPill>
                                <button
                                    :id="`subscriber-edit-${s.id}`"
                                    type="button"
                                    :class="panelButton.secondary"
                                    :aria-expanded="openId === s.id"
                                    :aria-controls="`subscriber-panel-${s.id}`"
                                    @click="toggleEditing(s)"
                                >
                                    <component
                                        :is="openId === s.id ? X : Pencil"
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    {{ openId === s.id ? 'Cerrar' : 'Editar' }}
                                    <span class="sr-only">a {{ s.name }}</span>
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="openId === s.id"
                            :id="`subscriber-panel-${s.id}`"
                            class="panel-form scroll-mt-4 border-t border-slate-200/80 bg-slate-50/70 dark:border-slate-800 dark:bg-slate-900/40"
                        >
                            <form
                                class="space-y-5 px-4 py-5 sm:px-5"
                                novalidate
                                @submit.prevent="save(s)"
                            >
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label>
                                            Nombre
                                            <input
                                                v-model="form.name"
                                                type="text"
                                                maxlength="255"
                                                autocomplete="off"
                                                :aria-invalid="
                                                    !!form.errors.name
                                                "
                                                @input="
                                                    form.clearErrors('name')
                                                "
                                            />
                                        </label>
                                        <p
                                            v-if="form.errors.name"
                                            class="field-error"
                                        >
                                            {{ fieldError('name') }}
                                        </p>
                                    </div>
                                    <div>
                                        <label>
                                            Identificador
                                            <input
                                                v-model="form.slug"
                                                type="text"
                                                maxlength="255"
                                                autocomplete="off"
                                                autocapitalize="none"
                                                spellcheck="false"
                                                :aria-invalid="
                                                    !!form.errors.slug
                                                "
                                                @input="
                                                    form.clearErrors('slug')
                                                "
                                            />
                                        </label>
                                        <p
                                            v-if="form.errors.slug"
                                            class="field-error"
                                        >
                                            {{ fieldError('slug') }}
                                        </p>
                                        <p v-else class="hint mt-1">
                                            Nombre corto para reconocer al
                                            suscriptor. No puede repetirse.
                                        </p>
                                    </div>
                                </div>

                                <div class="grid gap-4 sm:grid-cols-3">
                                    <div>
                                        <label>
                                            País
                                            <select
                                                v-model="form.country_code"
                                                :aria-invalid="
                                                    !!form.errors.country_code
                                                "
                                                @change="
                                                    form.clearErrors(
                                                        'country_code',
                                                    )
                                                "
                                            >
                                                <option
                                                    v-for="[
                                                        value,
                                                        label,
                                                    ] in countryChoices"
                                                    :key="value"
                                                    :value="value"
                                                >
                                                    {{ label }}
                                                </option>
                                            </select>
                                        </label>
                                        <p
                                            v-if="form.errors.country_code"
                                            class="field-error"
                                        >
                                            {{ fieldError('country_code') }}
                                        </p>
                                    </div>
                                    <div>
                                        <label>
                                            Moneda
                                            <select
                                                v-model="form.currency"
                                                :aria-invalid="
                                                    !!form.errors.currency
                                                "
                                                @change="
                                                    form.clearErrors('currency')
                                                "
                                            >
                                                <option
                                                    v-for="[
                                                        value,
                                                        label,
                                                    ] in currencyChoices"
                                                    :key="value"
                                                    :value="value"
                                                >
                                                    {{ label }} ({{ value }})
                                                </option>
                                            </select>
                                        </label>
                                        <p
                                            v-if="form.errors.currency"
                                            class="field-error"
                                        >
                                            {{ fieldError('currency') }}
                                        </p>
                                    </div>
                                    <div>
                                        <label>
                                            Zona horaria
                                            <select
                                                v-model="form.timezone"
                                                :aria-invalid="
                                                    !!form.errors.timezone
                                                "
                                                @change="
                                                    form.clearErrors('timezone')
                                                "
                                            >
                                                <option
                                                    v-for="[
                                                        value,
                                                        label,
                                                    ] in timezoneChoices"
                                                    :key="value"
                                                    :value="value"
                                                >
                                                    {{ label }}
                                                </option>
                                            </select>
                                        </label>
                                        <p
                                            v-if="form.errors.timezone"
                                            class="field-error"
                                        >
                                            {{ fieldError('timezone') }}
                                        </p>
                                    </div>
                                </div>
                                <p class="hint !mt-2">
                                    La moneda debe ser la misma que la de su
                                    empresa. Si no coincide, no podrá aceptar
                                    cotizaciones.
                                </p>

                                <details
                                    :open="providerOpen"
                                    @toggle="
                                        providerOpen = (
                                            $event.target as HTMLDetailsElement
                                        ).open
                                    "
                                >
                                    <summary
                                        class="inline-flex min-h-11 cursor-pointer items-center rounded-md text-[15px] font-semibold text-slate-700 underline decoration-slate-400 underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:text-slate-300"
                                    >
                                        Proveedor de pagos (datos técnicos)
                                    </summary>
                                    <p class="hint mt-1">
                                        Los datos de este suscriptor en el
                                        proveedor de pagos. Si no estás seguro,
                                        déjalos como están.
                                    </p>
                                    <div class="mt-3 grid gap-4 sm:grid-cols-3">
                                        <div>
                                            <label>
                                                Proveedor
                                                <input
                                                    v-model="form.provider"
                                                    type="text"
                                                    maxlength="50"
                                                    autocomplete="off"
                                                    autocapitalize="none"
                                                    spellcheck="false"
                                                    placeholder="Sin proveedor"
                                                    :aria-invalid="
                                                        !!form.errors.provider
                                                    "
                                                    @input="
                                                        form.clearErrors(
                                                            'provider',
                                                        )
                                                    "
                                                />
                                            </label>
                                            <p
                                                v-if="form.errors.provider"
                                                class="field-error"
                                            >
                                                {{ fieldError('provider') }}
                                            </p>
                                        </div>
                                        <div>
                                            <label>
                                                Modo
                                                <select
                                                    v-model="form.provider_mode"
                                                    :aria-invalid="
                                                        !!form.errors
                                                            .provider_mode
                                                    "
                                                    @change="
                                                        form.clearErrors(
                                                            'provider_mode',
                                                        )
                                                    "
                                                >
                                                    <option value="live">
                                                        Real
                                                    </option>
                                                    <option value="test">
                                                        De prueba
                                                    </option>
                                                </select>
                                            </label>
                                            <p
                                                v-if="form.errors.provider_mode"
                                                class="field-error"
                                            >
                                                {{
                                                    fieldError('provider_mode')
                                                }}
                                            </p>
                                        </div>
                                        <div>
                                            <label>
                                                Identificador en el proveedor
                                                <input
                                                    v-model="
                                                        form.provider_customer_id
                                                    "
                                                    type="text"
                                                    maxlength="255"
                                                    autocomplete="off"
                                                    autocapitalize="none"
                                                    spellcheck="false"
                                                    placeholder="Sin identificador"
                                                    :aria-invalid="
                                                        !!form.errors
                                                            .provider_customer_id
                                                    "
                                                    @input="
                                                        form.clearErrors(
                                                            'provider_customer_id',
                                                        )
                                                    "
                                                />
                                            </label>
                                            <p
                                                v-if="
                                                    form.errors
                                                        .provider_customer_id
                                                "
                                                class="field-error"
                                            >
                                                {{
                                                    fieldError(
                                                        'provider_customer_id',
                                                    )
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                </details>

                                <p
                                    v-if="blocked"
                                    role="alert"
                                    class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-[15px] font-medium text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100"
                                >
                                    Tienes cambios sin guardar en {{ s.name }}.
                                    Guárdalos o cancélalos antes de editar a
                                    otro suscriptor.
                                </p>

                                <div class="flex flex-col gap-2 sm:flex-row">
                                    <button
                                        type="submit"
                                        :class="panelButton.dark"
                                        :disabled="!form.isDirty || saving"
                                    >
                                        {{
                                            form.processing
                                                ? 'Guardando…'
                                                : 'Guardar cambios'
                                        }}
                                    </button>
                                    <button
                                        type="button"
                                        :class="panelButton.secondary"
                                        :disabled="form.processing"
                                        @click="stopEditing"
                                    >
                                        Cancelar
                                    </button>
                                </div>
                            </form>

                            <div
                                class="border-t border-slate-200/80 px-4 py-4 sm:px-5 dark:border-slate-800"
                            >
                                <div
                                    v-if="confirmingId !== s.id"
                                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div class="min-w-0">
                                        <p class="group-label">
                                            {{
                                                s.active
                                                    ? 'Desactivar a este suscriptor'
                                                    : 'Activar a este suscriptor'
                                            }}
                                        </p>
                                        <p class="hint">
                                            {{
                                                s.active
                                                    ? 'Mientras esté inactivo no podrá contratar servicios, aceptar cotizaciones ni escribir a soporte. Sus usuarios siguen entrando al portal. No se borra nada y sus suscripciones no se cancelan.'
                                                    : 'Podrá volver a contratar servicios, aceptar cotizaciones y escribir a soporte.'
                                            }}
                                        </p>
                                        <p
                                            v-if="toggleError === s.id"
                                            role="alert"
                                            class="field-error"
                                        >
                                            No se pudo cambiar el estado.
                                            Inténtalo otra vez.
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        class="sm:shrink-0"
                                        :class="
                                            s.active
                                                ? panelButton.secondary
                                                : panelButton.dark
                                        "
                                        :disabled="saving"
                                        @click="
                                            s.active
                                                ? (confirmingId = s.id)
                                                : toggleActive(s)
                                        "
                                    >
                                        {{
                                            s.active
                                                ? 'Desactivar'
                                                : busyId === s.id
                                                  ? 'Activando…'
                                                  : 'Activar'
                                        }}
                                    </button>
                                </div>
                                <div v-else role="alert" class="space-y-3">
                                    <p
                                        class="text-[15px] leading-6 font-medium text-slate-950 dark:text-white"
                                    >
                                        ¿Desactivar a {{ s.name }}? No podrá
                                        contratar servicios, aceptar
                                        cotizaciones ni escribir a soporte.
                                        Puedes volver a activarlo cuando
                                        quieras.
                                    </p>
                                    <div
                                        class="flex flex-col gap-2 sm:flex-row"
                                    >
                                        <button
                                            type="button"
                                            :class="panelButton.primary"
                                            :disabled="saving"
                                            @click="toggleActive(s)"
                                        >
                                            {{
                                                busyId === s.id
                                                    ? 'Desactivando…'
                                                    : 'Sí, desactivar'
                                            }}
                                        </button>
                                        <button
                                            type="button"
                                            :class="panelButton.secondary"
                                            :disabled="saving"
                                            @click="confirmingId = null"
                                        >
                                            No, dejarlo activo
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>

                <Pager
                    :current="props.subscribers.current_page"
                    :last="props.subscribers.last_page"
                    :prev-url="props.subscribers.prev_page_url"
                    :next-url="props.subscribers.next_page_url"
                />
            </div>
        </PortalPage>
    </AppLayout>
</template>
