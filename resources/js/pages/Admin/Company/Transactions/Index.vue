<script setup lang="ts">
/**
 * Facturas y pagos de una empresa (administración). Lo último que se le
 * facturó y lo último que pagó; cada fila abre su detalle.
 */
import { Head, Link } from '@inertiajs/vue3';
import { Banknote, ReceiptText } from 'lucide-vue-next';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminLabel, adminPillTone } from '@/lib/adminLabels';
import { formatDay, formatMoney } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import adminCompany from '@/routes/admin/company';
import type { BreadcrumbItem } from '@/types';

type InvoiceRow = {
    id: number;
    number: string | null;
    status: string | null;
    total: string | number | null;
    currency?: string | null;
    created_at: string | null;
};

type PaymentRow = {
    id: number;
    status: string | null;
    amount: string | number | null;
    currency?: string | null;
    provider: string | null;
    created_at: string | null;
};

const props = defineProps<{
    company: { id: number; name: string };
    invoices: InvoiceRow[];
    payments: PaymentRow[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Empresas', href: adminCompany.index().url },
    {
        title: props.company.name,
        href: `/admin/company/${props.company.id}/transactions`,
    },
];

/**
 * El servidor aún no envía la moneda de cada fila: si llega se usa; si no,
 * se muestra el número solo para no afirmar una moneda que no consta.
 */
function amount(
    value: string | number | null,
    currency?: string | null,
): string {
    if (currency) return formatMoney(value, currency);

    const number = Number(value);
    if (value === null || !Number.isFinite(number)) return '—';

    return new Intl.NumberFormat('es-DO', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(number);
}
</script>

<template>
    <Head :title="`${props.company.name} · Facturas y pagos`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            eyebrow="Empresa"
            :title="props.company.name"
            description="Sus facturas y pagos más recientes."
            :back="{ href: adminCompany.index().url, label: 'Empresas' }"
        >
            <template #actions>
                <Link
                    :href="`/admin/company/${props.company.id}/tax-profile`"
                    :class="panelButton.secondary"
                >
                    Ver datos fiscales
                </Link>
            </template>

            <PortalSection
                heading-id="company-invoices"
                title="Facturas"
                :count="props.invoices.length || null"
            >
                <EmptyState
                    v-if="props.invoices.length === 0"
                    :icon="ReceiptText"
                    title="Esta empresa no tiene facturas"
                    text="Cuando se le emita una, aparecerá aquí."
                />
                <DataList v-else>
                    <DataRow
                        v-for="inv in props.invoices"
                        :key="inv.id"
                        :href="`/admin/invoices/${inv.id}`"
                    >
                        <template #title>
                            {{ inv.number ?? `Factura ${inv.id}` }}
                        </template>
                        <template #meta>
                            Creada el {{ formatDay(inv.created_at) }}
                        </template>
                        <template #aside>
                            <strong
                                class="text-base font-bold text-slate-950 tabular-nums dark:text-white"
                            >
                                {{ amount(inv.total, inv.currency) }}
                            </strong>
                            <StatusPill :tone="adminPillTone(inv.status)">
                                {{ adminLabel(inv.status) }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>
            </PortalSection>

            <PortalSection
                heading-id="company-payments"
                title="Pagos"
                :count="props.payments.length || null"
            >
                <EmptyState
                    v-if="props.payments.length === 0"
                    :icon="Banknote"
                    title="Esta empresa no ha hecho pagos"
                    text="Cuando pague una factura, el pago aparecerá aquí."
                />
                <DataList v-else>
                    <DataRow
                        v-for="p in props.payments"
                        :key="p.id"
                        :href="`/admin/payments/${p.id}`"
                    >
                        <template #title>
                            Pago del {{ formatDay(p.created_at) }}
                        </template>
                        <template v-if="p.provider" #meta>
                            {{ adminLabel(p.provider) }}
                        </template>
                        <template #aside>
                            <strong
                                class="text-base font-bold text-slate-950 tabular-nums dark:text-white"
                            >
                                {{ amount(p.amount, p.currency) }}
                            </strong>
                            <StatusPill
                                v-if="p.status"
                                :tone="adminPillTone(p.status)"
                            >
                                {{ adminLabel(p.status) }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>
            </PortalSection>
        </PortalPage>
    </AppLayout>
</template>
