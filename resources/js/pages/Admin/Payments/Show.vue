<script setup lang="ts">
/**
 * Detalle de un pago (administración): cuánto, de quién, cómo y cuándo se
 * pagó, y la factura que cubre.
 */
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import FactList, { type Fact } from '@/components/panel/FactList.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    adminDateTime,
    adminLabel,
    adminPillTone,
    endSentence,
} from '@/lib/adminLabels';
import { formatMoney } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import payments from '@/routes/admin/payments';
import type { BreadcrumbItem } from '@/types';

type PaymentShow = {
    id: number;
    method: string;
    currency: string;
    amount: string | number;
    paid_at: string | null;
    reference: string | null;
    meta: Record<string, unknown> | null;
    company: { id: number; name: string } | null;
    invoice: {
        id: number;
        number: string;
        status: string;
        total: string | number | null;
        currency: string;
    } | null;
    created_at: string | null;
    updated_at: string | null;
};

const props = defineProps<{
    payment: PaymentShow;
    back: { href: string };
}>();

const amount = computed(() =>
    formatMoney(props.payment.amount, props.payment.currency),
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Pagos', href: payments.index().url },
    {
        title: props.payment.reference ?? `Pago n.º ${props.payment.id}`,
        href: payments.show({ payment: props.payment.id }).url,
    },
];

const description = computed(() =>
    props.payment.paid_at
        ? `Recibido el ${endSentence(adminDateTime(props.payment.paid_at))}`
        : 'Todavía no está confirmado.',
);

const facts = computed<Fact[]>(() => [
    { label: 'Monto', value: amount.value },
    { label: 'Cliente', value: props.payment.company?.name },
    { label: 'Forma de pago', value: adminLabel(props.payment.method) },
    { label: 'Referencia', value: props.payment.reference, code: true },
    {
        label: 'Fecha del pago',
        value: props.payment.paid_at
            ? adminDateTime(props.payment.paid_at)
            : null,
    },
    {
        label: 'Se registró',
        value: props.payment.created_at
            ? adminDateTime(props.payment.created_at)
            : null,
    },
    {
        label: 'Último cambio',
        value:
            props.payment.updated_at &&
            props.payment.updated_at !== props.payment.created_at
                ? adminDateTime(props.payment.updated_at)
                : null,
    },
]);

/** Lo que el pago guarda aparte, con el nombre que entiende una persona. */
const META_LABELS: Record<string, string> = {
    bank: 'Banco',
    account_last4: 'Cuenta terminada en',
    note: 'Nota',
};

const asText = (value: unknown) =>
    value !== null && typeof value === 'object'
        ? JSON.stringify(value, null, 2)
        : String(value ?? '');

const meta = computed(() =>
    props.payment.meta &&
    typeof props.payment.meta === 'object' &&
    !Array.isArray(props.payment.meta)
        ? Object.entries(props.payment.meta)
        : [],
);

const extra = computed<Fact[]>(() =>
    meta.value
        .filter(([key]) => key in META_LABELS)
        .map(([key, value]) => ({
            label: META_LABELS[key],
            value: asText(value),
        })),
);

const technical = computed<Fact[]>(() =>
    meta.value
        .filter(([key]) => !(key in META_LABELS))
        .map(([key, value]) => ({
            label: key,
            value: asText(value),
            code: true,
        })),
);
</script>

<template>
    <Head :title="`Pago de ${amount}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.payment.company?.name ?? 'Pago'"
            :title="`Pago de ${amount}`"
            :description="description"
            :back="{
                href: props.back?.href ?? '/admin/payments',
                label: 'Pagos',
            }"
        >
            <template #actions>
                <StatusPill :tone="props.payment.paid_at ? 'good' : 'waiting'">
                    {{ props.payment.paid_at ? 'Recibido' : 'Sin confirmar' }}
                </StatusPill>
            </template>

            <div class="grid max-w-3xl gap-5">
                <FactList title="Datos del pago" :facts="facts" />
                <FactList title="Más sobre este pago" :facts="extra" />

                <PortalSection
                    v-if="props.payment.invoice"
                    heading-id="payment-invoice"
                    title="Factura que paga"
                >
                    <DataList>
                        <DataRow
                            :href="`/admin/invoices/${props.payment.invoice.id}`"
                        >
                            <template #title>
                                Factura {{ props.payment.invoice.number }}
                            </template>
                            <template #meta>
                                Total de
                                {{
                                    formatMoney(
                                        props.payment.invoice.total,
                                        props.payment.invoice.currency,
                                    )
                                }}
                            </template>
                            <template #aside>
                                <StatusPill
                                    :tone="
                                        adminPillTone(
                                            props.payment.invoice.status,
                                        )
                                    "
                                >
                                    {{
                                        adminLabel(props.payment.invoice.status)
                                    }}
                                </StatusPill>
                            </template>
                        </DataRow>
                    </DataList>
                </PortalSection>

                <details v-if="technical.length">
                    <summary
                        class="inline-flex min-h-11 cursor-pointer items-center rounded-md text-[15px] font-semibold text-slate-700 underline decoration-slate-400 underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:text-slate-300"
                    >
                        Datos técnicos del pago
                    </summary>
                    <FactList class="mt-3" :facts="technical" />
                </details>
            </div>
        </PortalPage>
    </AppLayout>
</template>
