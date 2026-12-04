<script setup lang="ts">
/**
 * Datos fiscales de una empresa (administración), solo para consultar: los
 * que el cliente registró en su portal y con los que se le factura.
 */
import { Head, Link } from '@inertiajs/vue3';
import { FileText } from 'lucide-vue-next';
import { computed } from 'vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FactList, { type Fact } from '@/components/panel/FactList.vue';
import { panelButton } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import adminCompany from '@/routes/admin/company';
import type { BreadcrumbItem } from '@/types';

type TaxProfile = {
    exists: boolean;
    legal_name?: string | null;
    trade_name?: string | null;
    country_code?: string | null;
    tax_id?: string | null;
    tax_id_type?: string | null;
    address_line1?: string | null;
    address_line2?: string | null;
    city?: string | null;
    state?: string | null;
    postal_code?: string | null;
    billing_email?: string | null;
    billing_phone?: string | null;
    billing_contact_name?: string | null;
    tax_exempt?: boolean;
    default_itbis_rate?: string | null;
    updated_at?: string | null;
};

const props = defineProps<{
    company: { id: number; name: string };
    taxProfile: TaxProfile;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Empresas', href: adminCompany.index().url },
    {
        title: props.company.name,
        href: `/admin/company/${props.company.id}/transactions`,
    },
    {
        title: 'Datos fiscales',
        href: `/admin/company/${props.company.id}/tax-profile`,
    },
];

const countries: Record<string, string> = {
    DO: 'República Dominicana',
    US: 'Estados Unidos',
    PR: 'Puerto Rico',
    ES: 'España',
    MX: 'México',
    CO: 'Colombia',
    PA: 'Panamá',
};

const tax = computed(() => props.taxProfile);

const identity = computed<Fact[]>(() => [
    { label: 'Razón social', value: tax.value.legal_name },
    { label: 'Nombre comercial', value: tax.value.trade_name },
    { label: tax.value.tax_id_type || 'RNC', value: tax.value.tax_id },
    {
        label: 'País',
        value: tax.value.country_code
            ? (countries[tax.value.country_code.toUpperCase()] ??
              tax.value.country_code)
            : null,
    },
]);

const address = computed<Fact[]>(() => [
    {
        label: 'Dirección',
        value: [tax.value.address_line1, tax.value.address_line2]
            .filter(Boolean)
            .join(', '),
    },
    { label: 'Ciudad', value: tax.value.city },
    { label: 'Provincia', value: tax.value.state },
    { label: 'Código postal', value: tax.value.postal_code },
]);

const billing = computed<Fact[]>(() => [
    { label: 'Persona de contacto', value: tax.value.billing_contact_name },
    {
        label: 'Correo',
        value: tax.value.billing_email,
        href: tax.value.billing_email
            ? `mailto:${tax.value.billing_email}`
            : null,
    },
    {
        label: 'Teléfono',
        value: tax.value.billing_phone,
        href: tax.value.billing_phone
            ? `tel:${tax.value.billing_phone.replace(/[^\d+]/g, '')}`
            : null,
    },
]);

const taxes = computed<Fact[]>(() => {
    const rate = Number(tax.value.default_itbis_rate);

    return [
        {
            label: 'ITBIS',
            value: tax.value.tax_exempt
                ? 'Exenta: no se le cobra ITBIS'
                : Number.isFinite(rate)
                  ? `Se le cobra el ${rate.toLocaleString('es-DO')} %`
                  : null,
        },
    ];
});

const description = computed(() =>
    tax.value.exists && tax.value.updated_at
        ? `Los datos con los que se le factura. Último cambio: ${formatDay(tax.value.updated_at)}.`
        : 'Los datos con los que se le factura.',
);
</script>

<template>
    <Head :title="`${props.company.name} · Datos fiscales`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            eyebrow="Datos fiscales"
            :title="props.company.name"
            :description="description"
            :back="{ href: adminCompany.index().url, label: 'Empresas' }"
        >
            <template #actions>
                <Link
                    :href="`/admin/company/${props.company.id}/transactions`"
                    :class="panelButton.secondary"
                >
                    Ver facturas y pagos
                </Link>
            </template>

            <EmptyState
                v-if="!tax.exists"
                :icon="FileText"
                title="Esta empresa aún no ha registrado sus datos fiscales"
                text="El cliente los completa desde su portal, en «Datos de la empresa»."
            />

            <div v-else class="grid max-w-3xl gap-5">
                <FactList title="Identificación" :facts="identity" />
                <FactList title="Dirección" :facts="address" />
                <FactList title="Contacto de facturación" :facts="billing" />
                <FactList title="Impuestos" :facts="taxes" />
            </div>
        </PortalPage>
    </AppLayout>
</template>
