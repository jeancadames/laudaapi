<script setup lang="ts">
/**
 * Detalle de un registro de auditoría (administración): qué pasó, quién lo
 * hizo, sobre qué y desde dónde, más los datos que el sistema anotó.
 */
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import FactList, { type Fact } from '@/components/panel/FactList.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminDateTime } from '@/lib/adminLabels';
import {
    auditEventFailed,
    auditEventLabel,
    auditModelLabel,
} from '@/lib/auditEvents';
import { dashboard } from '@/routes';
import auditlog from '@/routes/admin/auditlog';
import { type BreadcrumbItem } from '@/types';

type UserLite = { id: number; name: string; email: string };

type AuditLog = {
    id: number;
    event: string;
    model_type: string | null;
    model_id: number | null;
    data: Record<string, unknown> | null;
    ip: string | null;
    user_agent: string | null;
    user_id: number | null;
    created_at: string;
    user?: UserLite | null;
};

const props = defineProps<{ log: AuditLog }>();

const page = usePage();

/** Vuelve a la lista con los mismos filtros y página. */
const backUrl = computed(() => {
    const q = page.url.split('?')[1];
    const base = auditlog.index().url;

    return q ? `${base}?${q}` : base;
});

const title = computed(() => auditEventLabel(props.log.event));

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Auditoría', href: backUrl.value },
    { title: title.value, href: page.url },
]);

const what = computed<Fact[]>(() => {
    const about = auditModelLabel(props.log.model_type);

    return [
        { label: 'Cuándo', value: adminDateTime(props.log.created_at) },
        {
            label: 'Quién',
            value: props.log.user
                ? `${props.log.user.name} (${props.log.user.email})`
                : props.log.user_id
                  ? `Usuario ${props.log.user_id}`
                  : 'Sin usuario identificado',
        },
        {
            label: 'Sobre qué',
            value: about
                ? props.log.model_id
                    ? `${about} n.º ${props.log.model_id}`
                    : about
                : null,
        },
    ];
});

const asText = (value: unknown) =>
    value !== null && typeof value === 'object'
        ? JSON.stringify(value, null, 2)
        : String(value ?? '');

/** Lo que el sistema anotó junto al hecho, tal como lo guardó. */
const recorded = computed<Fact[]>(() =>
    Object.entries(props.log.data ?? {}).map(([key, value]) => ({
        label: key,
        value: asText(value),
        code: true,
    })),
);

const origin = computed<Fact[]>(() => [
    { label: 'Dirección IP', value: props.log.ip, code: true },
    { label: 'Navegador', value: props.log.user_agent, code: true },
]);

const technical = computed<Fact[]>(() => [
    { label: 'Registro n.º', value: props.log.id },
    { label: 'Código del hecho', value: props.log.event, code: true },
    { label: 'Tipo de registro', value: props.log.model_type, code: true },
]);
</script>

<template>
    <Head :title="`Auditoría · ${title}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            eyebrow="Auditoría"
            :title="title"
            :description="adminDateTime(props.log.created_at)"
            :back="{ href: backUrl, label: 'Auditoría' }"
        >
            <template v-if="auditEventFailed(props.log.event)" #actions>
                <StatusPill tone="bad">Falló</StatusPill>
            </template>

            <div class="grid max-w-3xl gap-5">
                <FactList title="Qué pasó" :facts="what" />
                <FactList title="Datos anotados" :facts="recorded" />
                <FactList title="Desde dónde" :facts="origin" />
                <FactList title="Para soporte técnico" :facts="technical" />
            </div>
        </PortalPage>
    </AppLayout>
</template>
