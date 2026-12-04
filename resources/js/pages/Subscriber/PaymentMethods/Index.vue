<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ChevronDown,
    Pencil,
    Plus,
    Trash2,
    WalletCards,
} from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FilterPills from '@/components/panel/FilterPills.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import { portalButton } from '@/components/portal/buttons';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { plainError } from '@/lib/portalErrors';
import type { BreadcrumbItem } from '@/types';

type CompanyPayload = {
    id: number;
    name: string;
    slug: string;
    currency: string;
    timezone: string;
    active?: boolean;
};

type PaymentMethod = {
    id: number;
    company_id: number;

    type: 'gateway' | 'bank_transfer' | 'cash' | 'check' | 'other';
    provider?: string | null;
    name: string;
    currency: string;

    status: 'active' | 'inactive';
    mode: 'test' | 'live';
    is_default: boolean;
    sort_order: number;

    // bank transfer fields
    bank_name?: string | null;
    bank_account_holder?: string | null;
    bank_account_number?: string | null;
    bank_account_type?: string | null;
    bank_branch?: string | null;
    bank_swift?: string | null;
    bank_iban?: string | null;

    config?: any | null;
    instructions?: string | null;

    created_at?: string;
    updated_at?: string;
};

const props = defineProps<{
    company: CompanyPayload;
    paymentMethods: PaymentMethod[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Métodos de pago', href: '/subscriber/payment-methods' },
];

const TYPES: { value: PaymentMethod['type']; label: string }[] = [
    { value: 'gateway', label: 'Pasarela de pago' },
    { value: 'bank_transfer', label: 'Transferencia' },
    { value: 'cash', label: 'Efectivo' },
    { value: 'check', label: 'Cheque' },
    { value: 'other', label: 'Otro' },
];

const providerPresets = [
    { value: 'azul', label: 'Banco Popular Azul' },
    { value: 'visanet', label: 'VisaNet' },
    { value: 'cardnet', label: 'CardNet' },
    { value: 'mio', label: 'MIO' },
    { value: 'stripe', label: 'Stripe' },
];

/** Opción del desplegable para escribir un proveedor que no está en la lista. */
const OTHER_PROVIDER = '__otro';
const providerChoice = ref('');

// -------------------------
// Filtros: solo aparecen cuando la lista es larga
// -------------------------
const q = ref('');
const fType = ref<'all' | PaymentMethod['type']>('all');

const allMethods = computed(() => props.paymentMethods ?? []);

const typeOptions = computed(() => {
    const present = TYPES.filter((type) =>
        allMethods.value.some((m) => m.type === type.value),
    );

    return [
        {
            value: 'all' as const,
            label: 'Todos',
            count: allMethods.value.length,
        },
        ...present.map((type) => ({
            value: type.value,
            label: type.label,
            count: allMethods.value.filter((m) => m.type === type.value).length,
        })),
    ];
});

const filtered = computed(() => {
    const term = q.value.trim().toLowerCase();
    return allMethods.value.filter((m) => {
        if (fType.value !== 'all' && m.type !== fType.value) return false;

        if (!term) return true;
        const hay = [
            m.name,
            m.type,
            m.provider ?? '',
            m.currency ?? '',
            m.bank_name ?? '',
            m.bank_account_holder ?? '',
            m.bank_account_number ?? '',
        ]
            .join(' ')
            .toLowerCase();

        return hay.includes(term);
    });
});

// -------------------------
// Form create/edit
// -------------------------
const isOpen = ref(false);
const editingId = ref<number | null>(null);

function openCreate() {
    editingId.value = null;
    form.reset();
    form.clearErrors();

    // defaults útiles
    form.type = 'gateway';
    form.currency = props.company?.currency ?? 'USD';
    form.status = 'active';
    form.mode = 'test';
    form.is_default = props.paymentMethods?.length ? false : true; // si es el primero, default
    form.sort_order = 0;
    form.name = '';
    form.provider = '';
    form.instructions = '';
    providerChoice.value = '';
    isOpen.value = true;
    focusForm();
}

function openEdit(m: PaymentMethod) {
    editingId.value = m.id;
    form.reset();
    form.clearErrors();

    form.type = m.type;
    form.provider = m.provider ?? '';
    form.name = m.name ?? '';
    form.currency = m.currency ?? props.company?.currency ?? 'USD';

    form.status = m.status;
    form.mode = m.mode;
    form.is_default = !!m.is_default;
    form.sort_order = Number.isFinite(Number(m.sort_order))
        ? Number(m.sort_order)
        : 0;

    // bank
    form.bank_name = m.bank_name ?? '';
    form.bank_account_holder = m.bank_account_holder ?? '';
    form.bank_account_number = m.bank_account_number ?? '';
    form.bank_account_type = m.bank_account_type ?? '';
    form.bank_branch = m.bank_branch ?? '';
    form.bank_swift = m.bank_swift ?? '';
    form.bank_iban = m.bank_iban ?? '';

    // misc
    form.instructions = m.instructions ?? '';
    form.config = m.config ?? null;

    providerChoice.value = providerPresets.some(
        (preset) => preset.value === (m.provider ?? ''),
    )
        ? (m.provider ?? '')
        : OTHER_PROVIDER;
    deletingId.value = null;
    isOpen.value = true;
    focusForm();
}

/** El formulario se abre en el lugar del método: se lleva la vista y el foco ahí. */
function focusForm() {
    nextTick(() => {
        const formElement = document.getElementById('payment-method-form');
        formElement?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        formElement?.querySelector<HTMLElement>('input, select')?.focus({
            preventScroll: true,
        });
    });
}

function closeForm() {
    isOpen.value = false;
    editingId.value = null;
    form.reset();
    form.clearErrors();
}

const form = useForm({
    type: 'gateway' as PaymentMethod['type'],
    provider: '' as string,
    name: '' as string,
    currency: (props.company?.currency ?? 'USD') as string,

    status: 'active' as PaymentMethod['status'],
    mode: 'test' as PaymentMethod['mode'],
    is_default: false as boolean,
    sort_order: 0 as number,

    // bank fields
    bank_name: '' as string,
    bank_account_holder: '' as string,
    bank_account_number: '' as string,
    bank_account_type: '' as string,
    bank_branch: '' as string,
    bank_swift: '' as string,
    bank_iban: '' as string,

    // config
    config: null as any,
    instructions: '' as string,
});

const isSaving = computed(() => form.processing);
const isBank = computed(() => form.type === 'bank_transfer');
const isGateway = computed(() => form.type === 'gateway');

/** Un error deja de mostrarse en cuanto la persona corrige ese dato. */
watch(
    () => form.data(),
    (now, before) => {
        for (const key of Object.keys(now) as Array<keyof typeof now>) {
            if (now[key] !== before[key] && form.errors[key]) {
                form.clearErrors(key);
            }
        }
    },
);

function fieldError(path: string): string | null {
    const message = (form.errors as Record<string, string | undefined>)[path];

    return message ? plainError(message) : null;
}

function submit() {
    const payload: any = {
        type: form.type,
        provider: form.provider || null,
        name: form.name,
        currency: form.currency,

        status: form.status,
        mode: form.mode,
        is_default: form.is_default,
        sort_order: form.sort_order,

        instructions: form.instructions || null,
        config: form.config ?? null,
    };

    if (form.type === 'bank_transfer') {
        payload.bank_name = form.bank_name || null;
        payload.bank_account_holder = form.bank_account_holder || null;
        payload.bank_account_number = form.bank_account_number || null;
        payload.bank_account_type = form.bank_account_type || null;
        payload.bank_branch = form.bank_branch || null;
        payload.bank_swift = form.bank_swift || null;
        payload.bank_iban = form.bank_iban || null;
    }

    // NOTA: credentials no lo estamos manejando aún por UI (por seguridad).
    // Cuando lo implementes, agrega campos y envía "credentials" como objeto.

    // Se envía con el formulario para que los errores del servidor lleguen
    // a `form.errors` y aparezcan junto a su campo.
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            closeForm();
        },
    };
    const request = form.transform(() => payload);

    if (editingId.value) {
        request.patch(
            `/subscriber/payment-methods/${editingId.value}`,
            options,
        );
    } else {
        request.post('/subscriber/payment-methods', options);
    }
}

/** Método cuya eliminación se está confirmando (la confirmación aparece en su tarjeta). */
const deletingId = ref<number | null>(null);

function destroyMethod(m: PaymentMethod) {
    if (deletingId.value !== m.id) {
        deletingId.value = m.id;
        return;
    }
    deletingId.value = null;

    router.delete(`/subscriber/payment-methods/${m.id}`, {
        preserveScroll: true,
    });
}

// -------------------------
// helpers UI
// -------------------------
function typeLabel(t: PaymentMethod['type']) {
    return TYPES.find((type) => type.value === t)?.label ?? 'Otro';
}

function providerLabel(provider?: string | null) {
    if (!provider) return '';

    return (
        providerPresets.find((preset) => preset.value === provider)?.label ??
        provider
    );
}

/** Lo que distingue al método, en una línea: tipo, proveedor o banco y moneda. */
function summaryLine(m: PaymentMethod) {
    const parts = [typeLabel(m.type)];
    if (m.provider) parts.push(providerLabel(m.provider));
    if (m.type === 'bank_transfer' && m.bank_name) parts.push(m.bank_name);
    if (m.currency && m.currency !== props.company.currency) {
        parts.push(`en ${m.currency}`);
    }

    return parts.join(' · ');
}

/** Lista con el formulario en su sitio: arriba al crear, en su fila al editar. */
const entries = computed(() => {
    const rows = filtered.value.map((method) => ({
        key: `method-${method.id}`,
        method,
        editing: isOpen.value && editingId.value === method.id,
    }));

    return isOpen.value && !editingId.value
        ? [{ key: 'new', method: null, editing: true }, ...rows]
        : rows;
});

/** «Activo» dicho como lo que es: si los clientes lo ven o no. */
const shown = computed({
    get: () => form.status === 'active',
    set: (value: boolean) => {
        form.status = value ? 'active' : 'inactive';
    },
});

const currencyOptions = computed(() => {
    const known = [
        { value: 'DOP', label: 'Pesos dominicanos (DOP)' },
        { value: 'USD', label: 'Dólares (USD)' },
        { value: 'EUR', label: 'Euros (EUR)' },
    ];
    const current = String(form.currency || '').toUpperCase();

    return current && !known.some((option) => option.value === current)
        ? [...known, { value: current, label: current }]
        : known;
});

function setProviderChoice(value: string) {
    providerChoice.value = value;
    form.provider = value === OTHER_PROVIDER ? '' : value;
}
</script>

<template>
    <Head title="Métodos de pago" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.company.name"
            title="Métodos de pago"
            description="Las formas en que tus clientes te pagan: pasarela de pago, transferencia u otras."
        >
            <template v-if="!isOpen && allMethods.length" #actions>
                <button
                    type="button"
                    :class="panelButton.dark"
                    @click="openCreate"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    Agregar método
                </button>
            </template>

            <div
                v-if="allMethods.length > 4"
                class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
            >
                <FilterPills
                    v-model="fType"
                    label="Filtrar por tipo"
                    :options="typeOptions"
                />
                <label class="panel-form w-full lg:w-72">
                    <span class="sr-only">Buscar un método</span>
                    <input
                        v-model="q"
                        type="search"
                        class="!mt-0"
                        placeholder="Buscar por nombre o banco"
                    />
                </label>
            </div>

            <EmptyState
                v-if="!allMethods.length && !isOpen"
                :icon="WalletCards"
                title="Todavía no tienes métodos de pago"
                text="Agrega la primera forma en que tus clientes pueden pagarte."
            >
                <button
                    type="button"
                    :class="panelButton.dark"
                    @click="openCreate"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    Agregar método
                </button>
            </EmptyState>

            <EmptyState
                v-else-if="!entries.length"
                :icon="WalletCards"
                title="No hay métodos así"
                text="Prueba con otro tipo o cambia la búsqueda."
            />

            <ul
                v-else
                :class="[
                    panelCard,
                    'divide-y divide-slate-200/80 dark:divide-slate-800',
                ]"
            >
                <li v-for="entry in entries" :key="entry.key">
                    <form
                        v-if="entry.editing"
                        id="payment-method-form"
                        aria-labelledby="payment-method-form-title"
                        class="panel-form space-y-6 bg-slate-50/70 p-5 sm:p-6 dark:bg-slate-900/40"
                        @submit.prevent="submit"
                    >
                        <div>
                            <h2
                                id="payment-method-form-title"
                                class="text-lg font-semibold text-slate-950 dark:text-white"
                            >
                                {{
                                    entry.method
                                        ? `Editar «${entry.method.name}»`
                                        : 'Nuevo método de pago'
                                }}
                            </h2>
                            <p class="hint mt-1">
                                Tus clientes lo verán con estos datos al momento
                                de pagar.
                            </p>
                        </div>

                        <fieldset>
                            <legend class="group-label">
                                ¿Cómo te pagan con este método?
                            </legend>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <label
                                    v-for="type in TYPES"
                                    :key="type.value"
                                    class="chip"
                                >
                                    <input
                                        v-model="form.type"
                                        type="radio"
                                        name="payment-method-type"
                                        :value="type.value"
                                        class="size-4 accent-[#F53003]"
                                    />
                                    {{ type.label }}
                                </label>
                            </div>
                            <p v-if="fieldError('type')" class="field-error">
                                {{ fieldError('type') }}
                            </p>
                        </fieldset>

                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label>
                                    Nombre
                                    <input
                                        v-model="form.name"
                                        type="text"
                                        placeholder="Ej. Tarjeta de crédito o débito"
                                    />
                                </label>
                                <p class="hint mt-1">
                                    Así lo verán tus clientes.
                                </p>
                                <p
                                    v-if="fieldError('name')"
                                    class="field-error"
                                >
                                    {{ fieldError('name') }}
                                </p>
                            </div>

                            <div>
                                <label>
                                    Moneda
                                    <select v-model="form.currency">
                                        <option
                                            v-for="option in currencyOptions"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </option>
                                    </select>
                                </label>
                                <p
                                    v-if="fieldError('currency')"
                                    class="field-error"
                                >
                                    {{ fieldError('currency') }}
                                </p>
                            </div>

                            <div v-if="isGateway">
                                <label>
                                    Empresa que procesa el pago
                                    <select
                                        :value="providerChoice"
                                        @change="
                                            setProviderChoice(
                                                (
                                                    $event.target as HTMLSelectElement
                                                ).value,
                                            )
                                        "
                                    >
                                        <option value="">Sin elegir</option>
                                        <option
                                            v-for="preset in providerPresets"
                                            :key="preset.value"
                                            :value="preset.value"
                                        >
                                            {{ preset.label }}
                                        </option>
                                        <option :value="OTHER_PROVIDER">
                                            Otra…
                                        </option>
                                    </select>
                                </label>
                                <p
                                    v-if="fieldError('provider')"
                                    class="field-error"
                                >
                                    {{ fieldError('provider') }}
                                </p>
                            </div>

                            <label
                                v-if="
                                    isGateway &&
                                    providerChoice === OTHER_PROVIDER
                                "
                            >
                                Nombre de esa empresa
                                <input
                                    v-model="form.provider"
                                    type="text"
                                    maxlength="50"
                                />
                            </label>
                        </div>

                        <fieldset v-if="isBank">
                            <legend class="group-label">
                                Cuenta donde recibes las transferencias
                            </legend>
                            <div class="mt-2 grid gap-4 md:grid-cols-2">
                                <div>
                                    <label>
                                        Banco
                                        <input
                                            v-model="form.bank_name"
                                            type="text"
                                        />
                                    </label>
                                    <p
                                        v-if="fieldError('bank_name')"
                                        class="field-error"
                                    >
                                        {{ fieldError('bank_name') }}
                                    </p>
                                </div>
                                <div>
                                    <label>
                                        Titular de la cuenta
                                        <input
                                            v-model="form.bank_account_holder"
                                            type="text"
                                        />
                                    </label>
                                    <p
                                        v-if="fieldError('bank_account_holder')"
                                        class="field-error"
                                    >
                                        {{ fieldError('bank_account_holder') }}
                                    </p>
                                </div>
                                <div>
                                    <label>
                                        Número de cuenta
                                        <input
                                            v-model="form.bank_account_number"
                                            type="text"
                                            inputmode="numeric"
                                        />
                                    </label>
                                    <p
                                        v-if="fieldError('bank_account_number')"
                                        class="field-error"
                                    >
                                        {{ fieldError('bank_account_number') }}
                                    </p>
                                </div>
                                <div>
                                    <label>
                                        Tipo de cuenta
                                        <input
                                            v-model="form.bank_account_type"
                                            type="text"
                                            placeholder="Ahorro o corriente"
                                        />
                                    </label>
                                    <p
                                        v-if="fieldError('bank_account_type')"
                                        class="field-error"
                                    >
                                        {{ fieldError('bank_account_type') }}
                                    </p>
                                </div>
                            </div>

                            <details
                                class="group mt-4"
                                :open="
                                    !!(
                                        form.bank_branch ||
                                        form.bank_swift ||
                                        form.bank_iban ||
                                        fieldError('bank_branch') ||
                                        fieldError('bank_swift') ||
                                        fieldError('bank_iban')
                                    )
                                "
                            >
                                <summary
                                    class="inline-flex min-h-11 cursor-pointer list-none items-center gap-2 text-[15px] font-semibold text-slate-800 underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:text-slate-200 [&::-webkit-details-marker]:hidden"
                                >
                                    <ChevronDown
                                        class="size-4 shrink-0 text-slate-500 transition-transform group-open:rotate-180"
                                        aria-hidden="true"
                                    />
                                    Agregar sucursal o datos para transferencias
                                    desde otro país (opcional)
                                </summary>
                                <div class="mt-2 grid gap-4 md:grid-cols-3">
                                    <div>
                                        <label>
                                            Sucursal
                                            <input
                                                v-model="form.bank_branch"
                                                type="text"
                                            />
                                        </label>
                                        <p
                                            v-if="fieldError('bank_branch')"
                                            class="field-error"
                                        >
                                            {{ fieldError('bank_branch') }}
                                        </p>
                                    </div>
                                    <div>
                                        <label>
                                            Código SWIFT
                                            <input
                                                v-model="form.bank_swift"
                                                type="text"
                                            />
                                        </label>
                                        <p
                                            v-if="fieldError('bank_swift')"
                                            class="field-error"
                                        >
                                            {{ fieldError('bank_swift') }}
                                        </p>
                                    </div>
                                    <div>
                                        <label>
                                            IBAN
                                            <input
                                                v-model="form.bank_iban"
                                                type="text"
                                            />
                                        </label>
                                        <p
                                            v-if="fieldError('bank_iban')"
                                            class="field-error"
                                        >
                                            {{ fieldError('bank_iban') }}
                                        </p>
                                    </div>
                                </div>
                            </details>
                        </fieldset>

                        <div>
                            <label>
                                Instrucciones para tu cliente (opcional)
                                <textarea
                                    v-model="form.instructions"
                                    rows="3"
                                    placeholder="Ej. Envía el comprobante de la transferencia a nuestro correo."
                                ></textarea>
                            </label>
                            <p
                                v-if="fieldError('instructions')"
                                class="field-error"
                            >
                                {{ fieldError('instructions') }}
                            </p>
                        </div>

                        <div class="grid gap-x-4 gap-y-3 md:grid-cols-2">
                            <div>
                                <label class="check">
                                    <input v-model="shown" type="checkbox" />
                                    Mostrarlo a mis clientes
                                </label>
                                <p
                                    v-if="fieldError('status')"
                                    class="field-error"
                                >
                                    {{ fieldError('status') }}
                                </p>
                            </div>
                            <div>
                                <label class="check">
                                    <input
                                        v-model="form.is_default"
                                        type="checkbox"
                                    />
                                    Usarlo como método principal
                                </label>
                                <p
                                    v-if="fieldError('is_default')"
                                    class="field-error"
                                >
                                    {{ fieldError('is_default') }}
                                </p>
                            </div>
                            <div>
                                <label>
                                    ¿Ya está listo para cobrar?
                                    <select v-model="form.mode">
                                        <option value="test">
                                            Todavía no: está en pruebas
                                        </option>
                                        <option value="live">
                                            Sí: cobra de verdad
                                        </option>
                                    </select>
                                </label>
                                <p
                                    v-if="fieldError('mode')"
                                    class="field-error"
                                >
                                    {{ fieldError('mode') }}
                                </p>
                            </div>
                            <div>
                                <label>
                                    Orden en la lista
                                    <input
                                        v-model="form.sort_order"
                                        type="number"
                                        min="0"
                                        step="1"
                                    />
                                </label>
                                <p class="hint mt-1">
                                    El número más bajo aparece primero.
                                </p>
                                <p
                                    v-if="fieldError('sort_order')"
                                    class="field-error"
                                >
                                    {{ fieldError('sort_order') }}
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-col gap-2 sm:flex-row">
                            <button
                                type="submit"
                                :disabled="isSaving"
                                :class="panelButton.dark"
                            >
                                {{
                                    isSaving
                                        ? 'Guardando…'
                                        : entry.method
                                          ? 'Guardar cambios'
                                          : 'Agregar método'
                                }}
                            </button>
                            <button
                                type="button"
                                :disabled="isSaving"
                                :class="panelButton.secondary"
                                @click="closeForm"
                            >
                                Cancelar
                            </button>
                        </div>
                    </form>

                    <article v-else-if="entry.method" class="px-4 py-4 sm:px-5">
                        <div
                            class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between lg:gap-6"
                        >
                            <div class="min-w-0">
                                <div
                                    class="flex flex-wrap items-center gap-x-2.5 gap-y-1.5"
                                >
                                    <h2
                                        class="text-base leading-6 font-semibold break-words text-slate-950 dark:text-white"
                                    >
                                        {{ entry.method.name }}
                                    </h2>
                                    <StatusPill
                                        v-if="entry.method.status !== 'active'"
                                        tone="neutral"
                                        >Oculto</StatusPill
                                    >
                                    <StatusPill
                                        v-else-if="entry.method.mode !== 'live'"
                                        tone="waiting"
                                        >En pruebas</StatusPill
                                    >
                                    <StatusPill v-else tone="good"
                                        >Activo</StatusPill
                                    >
                                    <span
                                        v-if="entry.method.is_default"
                                        class="rounded-full bg-slate-100 px-2.5 py-1 text-[13px] leading-none font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-300"
                                        >Principal</span
                                    >
                                </div>
                                <p
                                    class="mt-0.5 text-sm leading-6 text-slate-600 dark:text-slate-400"
                                >
                                    {{ summaryLine(entry.method) }}
                                </p>
                                <p
                                    v-if="
                                        entry.method.type === 'bank_transfer' &&
                                        (entry.method.bank_account_number ||
                                            entry.method.bank_account_holder)
                                    "
                                    class="text-sm leading-6 text-slate-600 dark:text-slate-400"
                                >
                                    <template
                                        v-if="entry.method.bank_account_number"
                                        >Cuenta
                                        {{
                                            entry.method.bank_account_number
                                        }}</template
                                    >
                                    <template
                                        v-if="
                                            entry.method.bank_account_number &&
                                            entry.method.bank_account_holder
                                        "
                                    >
                                        ·
                                    </template>
                                    <template
                                        v-if="entry.method.bank_account_holder"
                                        >a nombre de
                                        {{
                                            entry.method.bank_account_holder
                                        }}</template
                                    >
                                </p>
                                <p
                                    v-if="entry.method.instructions"
                                    class="mt-1 line-clamp-2 max-w-2xl text-sm leading-6 text-slate-600 dark:text-slate-400"
                                >
                                    {{ entry.method.instructions }}
                                </p>
                            </div>

                            <div
                                v-if="deletingId !== entry.method.id"
                                class="flex gap-2 lg:shrink-0"
                            >
                                <button
                                    type="button"
                                    :class="panelButton.secondary"
                                    @click="openEdit(entry.method)"
                                >
                                    <Pencil class="size-4" aria-hidden="true" />
                                    Editar
                                    <span class="sr-only">{{
                                        entry.method.name
                                    }}</span>
                                </button>
                                <button
                                    type="button"
                                    :class="panelButton.secondary"
                                    @click="destroyMethod(entry.method)"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                    Eliminar
                                    <span class="sr-only">{{
                                        entry.method.name
                                    }}</span>
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="deletingId === entry.method.id"
                            role="alert"
                            class="mt-3 flex flex-col gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900/60 dark:bg-amber-950/30"
                        >
                            <p
                                class="text-[15px] leading-6 text-slate-900 dark:text-slate-100"
                            >
                                ¿Eliminar «{{ entry.method.name }}»? Tus
                                clientes ya no lo verán.
                            </p>
                            <div
                                class="flex flex-col gap-2 sm:shrink-0 sm:flex-row"
                            >
                                <button
                                    type="button"
                                    :class="panelButton.dark"
                                    @click="destroyMethod(entry.method)"
                                >
                                    Sí, eliminar
                                </button>
                                <button
                                    type="button"
                                    :class="portalButton.link"
                                    @click="deletingId = null"
                                >
                                    Cancelar
                                </button>
                            </div>
                        </div>
                    </article>
                </li>
            </ul>
        </PortalPage>
    </AppLayout>
</template>
