<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Package } from 'lucide-vue-next';
import { computed } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard, type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay } from '@/lib/portalFormat';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    company: { id: number; name: string; currency: string; timezone: string };
    subscription: null | {
        id: number;
        status: string;
        billing_cycle: string;
        currency: string;
        trial_ends_at_human?: string | null;
        period_start_human?: string | null;
        period_end_human?: string | null;
        starts_at_human?: string | null;
        ends_at_human?: string | null;
    };
    items: Array<any>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Mi suscripción', href: '/subscriber/subscription' },
];

const norm = (status: unknown) =>
    String(status ?? '')
        .toLowerCase()
        .trim();

const WAITING = ['trialing', 'trial', 'past_due', 'pending', 'pending_payment'];

function label(status: string) {
    const s = norm(status);
    if (s === 'trialing' || s === 'trial') return 'En prueba';
    if (s === 'active') return 'Activa';
    if (s === 'past_due') return 'Pago pendiente';
    if (s === 'pending' || s === 'pending_payment') return 'Pendiente de pago';
    if (s === 'cancelled' || s === 'canceled') return 'Cancelada';
    if (s === 'expired') return 'Vencida';
    if (s === 'suspended' || s === 'paused') return 'En pausa';
    // Las aplicaciones de un paquete Business llegan con su propia frase.
    if (s === 'incluido en business') return 'Incluida';
    if (s.startsWith('business:')) return 'Por revisar';
    return 'Sin estado';
}

/** Verde = activa · ámbar = en prueba o pendiente · gris = terminada. */
function tone(status: string): PanelTone {
    const s = norm(status);
    if (s === 'active' || s === 'incluido en business') return 'good';
    if (WAITING.includes(s) || s.startsWith('business:')) return 'waiting';
    return 'neutral';
}

/** El estado dicho en una frase, para leerlo sin interpretar una etiqueta. */
const headline = computed(() => {
    const s = norm(props.subscription?.status);
    if (s === 'active') return 'Tu suscripción está activa';
    if (s === 'trialing' || s === 'trial') return 'Estás en período de prueba';
    if (s === 'past_due') return 'Tienes un pago pendiente';
    if (s === 'pending' || s === 'pending_payment')
        return 'Tu suscripción está pendiente de pago';
    if (s === 'cancelled' || s === 'canceled')
        return 'Tu suscripción está cancelada';
    if (s === 'expired') return 'Tu suscripción venció';
    if (s === 'suspended' || s === 'paused')
        return 'Tu suscripción está en pausa';
    return 'Tu suscripción';
});

const owesPayment = computed(() =>
    ['past_due', 'pending', 'pending_payment'].includes(
        norm(props.subscription?.status),
    ),
);

/** Solo los datos que existen: nunca una raya en lugar de una fecha. */
const facts = computed(() => {
    const sub = props.subscription;
    if (!sub) return [];

    const list: { label: string; value: string }[] = [];
    const cycle = {
        monthly: 'Cada mes',
        yearly: 'Cada año',
        annual: 'Cada año',
    }[norm(sub.billing_cycle)];
    if (cycle) list.push({ label: 'Se cobra', value: cycle });

    if (sub.trial_ends_at_human) {
        list.push({
            label: 'La prueba termina',
            value: formatDay(sub.trial_ends_at_human),
        });
    } else if (sub.period_start_human && sub.period_end_human) {
        list.push({
            label: 'Período actual',
            value: `${formatDay(sub.period_start_human)} al ${formatDay(sub.period_end_human)}`,
        });
    } else if (sub.period_end_human) {
        list.push({
            label: 'Este período termina',
            value: formatDay(sub.period_end_human),
        });
    }

    if (sub.ends_at_human) {
        list.push({ label: 'Termina', value: formatDay(sub.ends_at_human) });
    } else if (sub.starts_at_human) {
        list.push({
            label: 'Empezó',
            value: formatDay(sub.starts_at_human),
        });
    }

    return list;
});
</script>

<template>
    <Head title="Mi suscripción" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.company.name"
            title="Mi suscripción"
            description="El estado de tu suscripción y las aplicaciones que incluye."
        >
            <EmptyState
                v-if="!props.subscription"
                :icon="Package"
                title="Todavía no tienes una suscripción"
                text="Arma tu paquete con las aplicaciones que necesitas y verás el precio antes de contratar."
            >
                <Link
                    href="/app/business/self-service"
                    :class="panelButton.primary"
                    >Armar mi paquete</Link
                >
            </EmptyState>

            <section
                v-else
                aria-labelledby="subscription-state"
                :class="[panelCard, 'p-5 sm:p-6']"
            >
                <div
                    class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
                >
                    <div class="min-w-0">
                        <div
                            class="flex flex-wrap items-center gap-x-3 gap-y-2"
                        >
                            <h2
                                id="subscription-state"
                                class="text-xl leading-7 font-bold text-slate-950 dark:text-white"
                            >
                                {{ headline }}
                            </h2>
                            <StatusPill :tone="tone(props.subscription.status)">
                                {{ label(props.subscription.status) }}
                            </StatusPill>
                        </div>
                        <p
                            v-if="owesPayment"
                            class="mt-1.5 text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                        >
                            Paga la factura pendiente para seguir usando tus
                            aplicaciones sin interrupciones.
                        </p>
                    </div>
                    <Link
                        :href="
                            owesPayment
                                ? '/subscriber/invoices?status=issued'
                                : '/subscriber/invoices'
                        "
                        class="w-full shrink-0 sm:w-auto"
                        :class="
                            owesPayment
                                ? panelButton.primary
                                : panelButton.secondary
                        "
                    >
                        {{
                            owesPayment
                                ? 'Ver facturas por pagar'
                                : 'Ver facturas'
                        }}
                    </Link>
                </div>

                <dl
                    v-if="facts.length"
                    class="mt-5 grid gap-x-10 gap-y-4 border-t border-slate-200/80 pt-5 sm:grid-cols-2 lg:grid-cols-3 dark:border-slate-800"
                >
                    <div v-for="fact in facts" :key="fact.label">
                        <dt
                            class="text-sm font-semibold text-slate-600 dark:text-slate-400"
                        >
                            {{ fact.label }}
                        </dt>
                        <dd
                            class="mt-0.5 text-base font-semibold text-slate-950 dark:text-white"
                        >
                            {{ fact.value }}
                        </dd>
                    </div>
                </dl>
            </section>

            <PortalSection
                v-if="props.subscription"
                heading-id="items-title"
                title="Incluye"
                :count="props.items.length"
                description="Las aplicaciones de tu suscripción."
            >
                <EmptyState
                    v-if="props.items.length === 0"
                    :icon="Package"
                    title="Tu suscripción todavía no tiene aplicaciones"
                />
                <DataList v-else>
                    <DataRow v-for="it in props.items" :key="it.id">
                        <template #title>{{
                            it.service?.title ?? 'Aplicación'
                        }}</template>
                        <template
                            v-if="
                                it.service?.short_description ||
                                (it.quantity ?? 1) > 1
                            "
                            #meta
                        >
                            {{ it.service?.short_description }}
                            <template v-if="(it.quantity ?? 1) > 1">
                                <template v-if="it.service?.short_description">
                                    ·
                                </template>
                                Cantidad: {{ it.quantity }}
                            </template>
                        </template>
                        <template v-if="it.status" #aside>
                            <StatusPill :tone="tone(it.status)">
                                {{ label(it.status) }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>
            </PortalSection>
        </PortalPage>
    </AppLayout>
</template>
