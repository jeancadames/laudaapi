<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { LayoutGrid } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useToast } from '@/components/ui/toast/use-toast';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney } from '@/lib/portalFormat';
import servicesRoutes from '@/routes/subscriber/services';
import type { BreadcrumbItem } from '@/types';

const { toast } = useToast();

const props = defineProps<{
    company: null | {
        id: number;
        name: string;
        currency: string;
        timezone: string;
    };
    activation_request: null | { id: number; status: string };
    subscription_status: string | null;
    can_select_services: boolean;
    can_select_services_reason?: string | null;

    category: {
        id: number;
        title: string;
        slug: string;
        short_description?: string | null;
        description?: string | null;
        icon?: string | null;
    };

    services: Array<{
        id: number;
        title: string;
        slug: string;
        short_description?: string | null;
        description?: string | null;
        badge?: string | null;

        type: string;
        billable: boolean;
        billing_model: string;
        currency: string;
        monthly_price: string | number | null;
        yearly_price: string | number | null;

        requested: boolean;
        request_status?: string | null;
        active: boolean;
    }>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Mis servicios', href: '/subscriber/services/my' },
    {
        title: props.category.title,
        href: servicesRoutes.category(props.category.slug).url,
    },
];

const canSelect = computed(() => !!props.can_select_services);

function toggleService(serviceId: number) {
    if (!canSelect.value) {
        toast({
            title: 'No disponible',
            description:
                props.can_select_services_reason ??
                'No puedes solicitar servicios en este momento.',
            variant: 'destructive',
        });
        return;
    }

    if (!props.activation_request) {
        toast({
            title: 'Primero activa tu cuenta',
            description:
                'Cuando tu cuenta esté activa podrás pedir aplicaciones.',
            variant: 'destructive',
        });
        return;
    }

    router.post(
        '/subscriber/services/request',
        { service_id: serviceId },
        { preserveScroll: true },
    );
}

function priceLabel(s: any) {
    if (!s.billable) return 'Incluido';
    const m = s.monthly_price
        ? `${formatMoney(s.monthly_price, s.currency)} al mes`
        : null;
    const y = s.yearly_price
        ? `${formatMoney(s.yearly_price, s.currency)} al año`
        : null;
    return [m, y].filter(Boolean).join(' · ') || 'Precio a consultar';
}

/**
 * ✅ NORMALIZACIÓN para catálogo:
 * - cancelled => se considera "Disponible" (no lo pintes rojo)
 * - active => Activo
 * - pending/pending_payment => solicitado/pendiente
 */
function statusLabel(s: any) {
    if (s.active) return 'Activa';

    const st = String(s.request_status ?? '').toLowerCase();

    // ✅ si está cancelled, para el catálogo es como "no solicitado"
    if (st === 'cancelled') return 'Disponible';

    if (!s.requested) return 'Disponible';
    if (st === 'pending_payment') return 'Por pagar';

    return 'Solicitada';
}

const headerDescription = computed(() => {
    return (
        props.category.short_description?.trim() ||
        props.category.description?.trim() ||
        'Lo que puedes sumar a tu suscripción en esta categoría.'
    );
});

/** Verde = activa · ámbar = solicitada o por pagar · gris = disponible. */
function statusTone(s: any): PanelTone {
    const st = statusLabel(s);
    if (st === 'Activa') return 'good';
    if (st === 'Disponible') return 'neutral';

    return 'waiting';
}

/**
 * ✅ Regla de UI para el botón:
 * - active => deshabilitado y dice "Activo"
 * - si no puede seleccionar => deshabilitado
 * - si request_status es cancelled => debe permitir "Solicitar" (no "Quitar")
 */
function isCancelledRequest(s: any) {
    return String(s.request_status ?? '').toLowerCase() === 'cancelled';
}

function canToggle(s: any) {
    if (!props.activation_request) return false;
    if (!canSelect.value) return false;
    if (s.active) return false;
    return true;
}

/** «Quitar» solo cuando ya está pedida; en los demás casos se pide. */
function isRemoving(s: any) {
    return !!s.requested && !isCancelledRequest(s);
}

function buttonLabel(s: any) {
    return isRemoving(s) ? 'Quitar solicitud' : 'Solicitar';
}

/** Por qué no se puede pedir ahora; una sola nota para toda la lista. */
const blockedReason = computed(() => {
    // Si todo lo de la categoría ya está activo, no hay nada que pedir.
    if (!props.services.some((service) => !service.active)) return null;

    if (!props.activation_request)
        return 'Para pedir aplicaciones, primero activa tu cuenta.';
    if (!canSelect.value)
        return (
            props.can_select_services_reason ??
            'Por ahora no puedes pedir aplicaciones desde aquí.'
        );

    return null;
});

// búsqueda opcional
const q = ref('');
const filtered = computed(() => {
    const term = q.value.trim().toLowerCase();
    if (!term) return props.services;
    return props.services.filter((s) => {
        const t = (s.title ?? '').toLowerCase();
        const sd = (s.short_description ?? '').toLowerCase();
        const d = (s.description ?? '').toLowerCase();
        return t.includes(term) || sd.includes(term) || d.includes(term);
    });
});
</script>

<template>
    <Head :title="props.category.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.company?.name ?? null"
            :title="props.category.title"
            :description="headerDescription"
            :back="{
                href: '/subscriber/services/my',
                label: 'Volver a mis servicios',
            }"
        >
            <p
                v-if="blockedReason"
                role="status"
                class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-[15px] leading-6 text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-100"
            >
                {{ blockedReason }}
            </p>

            <label
                v-if="props.services.length > 6"
                class="panel-form block max-w-md"
            >
                <span class="sr-only">Buscar aplicación</span>
                <input
                    v-model="q"
                    type="search"
                    class="!mt-0"
                    placeholder="Buscar aplicación"
                />
            </label>

            <EmptyState
                v-if="props.services.length === 0"
                :icon="LayoutGrid"
                title="Todavía no hay nada en esta categoría"
                text="Cuando haya aplicaciones para sumar, aparecerán aquí."
            />
            <EmptyState
                v-else-if="filtered.length === 0"
                :icon="LayoutGrid"
                title="No encontramos esa aplicación"
                text="Prueba con otra palabra."
            />

            <DataList v-else>
                <DataRow v-for="s in filtered" :key="s.id">
                    <template #title>{{ s.title }}</template>
                    <template #meta>
                        <span
                            v-if="s.short_description || s.description"
                            class="line-clamp-2"
                        >
                            {{ s.short_description || s.description }}
                        </span>
                        <span
                            class="block font-medium text-slate-800 dark:text-slate-200"
                        >
                            {{ priceLabel(s)
                            }}<template v-if="s.badge">
                                · {{ s.badge }}</template
                            >
                        </span>
                    </template>
                    <template #aside>
                        <StatusPill :tone="statusTone(s)">
                            {{ statusLabel(s) }}
                        </StatusPill>
                        <button
                            v-if="canToggle(s)"
                            type="button"
                            :class="
                                isRemoving(s)
                                    ? panelButton.secondary
                                    : panelButton.dark
                            "
                            :aria-label="`${buttonLabel(s)}: ${s.title}`"
                            @click="toggleService(s.id)"
                        >
                            {{ buttonLabel(s) }}
                        </button>
                    </template>
                </DataRow>
            </DataList>
        </PortalPage>
    </AppLayout>
</template>
