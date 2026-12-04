<script setup lang="ts">
/**
 * Inicio del panel de administración.
 *
 * Responde, en este orden: qué tengo que atender hoy (Pendientes), cómo va
 * la operación (Resumen) y cómo avanza LAUDA 360 (diagnósticos). `overview`
 * llega del servidor como conteos; los textos y destinos se ponen aquí.
 */
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Building2,
    ClipboardList,
    Compass,
    FileCheck2,
    MessageSquare,
    ReceiptText,
    TriangleAlert,
    UserPlus,
} from 'lucide-vue-next';
import { computed } from 'vue';

import AttentionList, {
    type AttentionItem,
} from '@/components/panel/AttentionList.vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import StatTile from '@/components/panel/StatTile.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard, type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay, formatMoney } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type DashboardStats = {
    requests: {
        total: number;
        pending: number;
        under_review: number;
        more_info_required: number;
        rejected: number;
        review_queue: number;
    };
    access: {
        approved: number;
        invited: number;
        active: number;
        invitation_pipeline: number;
    };
    assessments: {
        draft: number;
        in_progress: number;
        submitted: number;
        reviewed: number;
        completed: number;
        results_to_review: number;
    };
};

type RecentRequest = {
    id: number;
    name: string;
    company: string;
    email: string;
    status: string;
    assessment_status: string | null;
    maturity_score: number | null;
    created_at: string | null;
    href: string;
};

type CurrencyTotal = { currency: string; count: number; total: string };

type Overview = {
    attention: {
        transfer_proofs: number;
        activation_requests: number;
        unread_contacts: number;
        overdue_invoices: number;
        errors_today: number;
    };
    summary: {
        active_companies: number;
        receivable: CurrencyTotal[];
        collected_month: CurrencyTotal[];
    };
};

const props = defineProps<{
    stats: DashboardStats;
    recentRequests: RecentRequest[];
    /** Opcional: sin él, la pantalla muestra solo lo de LAUDA 360. */
    overview?: Overview | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
];

const page = usePage();
const firstName = computed(() => {
    const name = String(
        (page.props.auth as { user?: { name?: string } } | undefined)?.user
            ?.name ?? '',
    ).trim();

    return name.split(/\s+/)[0] ?? '';
});

const monthName = new Intl.DateTimeFormat('es-DO', { month: 'long' }).format(
    new Date(),
);

/** «1 mensaje sin leer» / «3 mensajes sin leer». */
const count = (n: number, one: string, many: string) =>
    `${n} ${n === 1 ? one : many}`;

const attention = computed<AttentionItem[]>(() => {
    const a = props.overview?.attention;
    const items: AttentionItem[] = [];

    if (a && a.transfer_proofs > 0)
        items.push({
            key: 'transfer_proofs',
            tone: 'urgent',
            icon: FileCheck2,
            title: count(
                a.transfer_proofs,
                'comprobante de pago por revisar',
                'comprobantes de pago por revisar',
            ),
            text: 'Clientes que pagaron por transferencia y esperan tu confirmación.',
            action: { label: 'Revisar', href: '/admin/payments' },
        });

    if (a && a.activation_requests > 0)
        items.push({
            key: 'activation_requests',
            tone: 'todo',
            icon: UserPlus,
            title: count(
                a.activation_requests,
                'solicitud de activación por atender',
                'solicitudes de activación por atender',
            ),
            text: 'Empresas que pidieron empezar a usar LAUDA.',
            action: { label: 'Ver solicitudes', href: '/admin/requests' },
        });

    if (props.stats.requests.review_queue > 0)
        items.push({
            key: 'diagnosis_queue',
            tone: 'todo',
            icon: ClipboardList,
            title: count(
                props.stats.requests.review_queue,
                'solicitud de diagnóstico por gestionar',
                'solicitudes de diagnóstico por gestionar',
            ),
            text: 'Pendientes, en revisión o esperando información.',
            action: { label: 'Gestionar', href: '/admin/diagnosis-requests' },
        });

    if (props.stats.assessments.results_to_review > 0)
        items.push({
            key: 'diagnosis_results',
            tone: 'todo',
            icon: Compass,
            title: count(
                props.stats.assessments.results_to_review,
                'diagnóstico terminado por revisar',
                'diagnósticos terminados por revisar',
            ),
            text: 'El cliente terminó el cuestionario; falta tu revisión.',
            action: { label: 'Revisar', href: '/admin/diagnosis-requests' },
        });

    if (a && a.unread_contacts > 0)
        items.push({
            key: 'unread_contacts',
            tone: 'todo',
            icon: MessageSquare,
            title: count(
                a.unread_contacts,
                'mensaje de contacto sin leer',
                'mensajes de contacto sin leer',
            ),
            text: 'Consultas que llegaron desde el sitio web.',
            action: { label: 'Leer mensajes', href: '/admin/contacts' },
        });

    if (a && a.overdue_invoices > 0)
        items.push({
            key: 'overdue_invoices',
            tone: 'todo',
            icon: ReceiptText,
            title: count(
                a.overdue_invoices,
                'factura vencida sin pagar',
                'facturas vencidas sin pagar',
            ),
            text: 'Clientes con un pago atrasado.',
            action: { label: 'Ver facturas', href: '/admin/invoices' },
        });

    if (a && a.errors_today > 0)
        items.push({
            key: 'errors_today',
            tone: 'todo',
            icon: TriangleAlert,
            title: count(
                a.errors_today,
                'error del sistema hoy',
                'errores del sistema hoy',
            ),
            text: 'Fallos registrados en la plataforma desde esta mañana.',
            action: { label: 'Ver errores', href: '/admin/errorlog' },
        });

    return items;
});

const receivableCount = computed(() =>
    (props.overview?.summary.receivable ?? []).reduce(
        (total, row) => total + row.count,
        0,
    ),
);

const diagnosisSteps = computed(() => [
    {
        label: 'Solicitudes',
        hint: 'Recibidas',
        value: props.stats.requests.total,
    },
    {
        label: 'Por gestionar',
        hint: 'Pendientes o en revisión',
        value: props.stats.requests.review_queue,
    },
    {
        label: 'Invitaciones',
        hint: 'Aprobadas o enviadas',
        value: props.stats.access.invitation_pipeline,
    },
    {
        label: 'Con acceso',
        hint: 'Ya entraron',
        value: props.stats.access.active,
    },
    {
        label: 'Terminados',
        hint: 'Enviados o revisados',
        value: props.stats.assessments.completed,
    },
]);

function accessLabel(status: string): string {
    return (
        {
            pending: 'Pendiente',
            under_review: 'En revisión',
            more_info_required: 'Falta información',
            approved: 'Aprobada',
            invited: 'Invitación enviada',
            active: 'Con acceso',
            rejected: 'Rechazada',
        }[status] ?? status
    );
}

function accessTone(status: string): PanelTone {
    if (status === 'active') return 'good';
    if (status === 'rejected') return 'bad';
    if (status === 'invited' || status === 'approved') return 'info';
    if (
        status === 'pending' ||
        status === 'under_review' ||
        status === 'more_info_required'
    )
        return 'waiting';

    return 'neutral';
}

function assessmentLabel(status: string | null): string {
    if (!status) return 'Sin diagnóstico';

    return (
        {
            draft: 'Diagnóstico sin iniciar',
            in_progress: 'Diagnóstico en curso',
            submitted: 'Diagnóstico enviado',
            reviewed: 'Diagnóstico revisado',
        }[status] ?? status
    );
}
</script>

<template>
    <Head title="Inicio" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            eyebrow="Administración de LAUDA"
            :title="firstName ? `Hola, ${firstName}` : 'Inicio'"
            description="Esto es lo que necesita tu atención hoy."
        >
            <PortalSection
                heading-id="admin-attention-title"
                title="Pendientes"
                :count="attention.length || null"
            >
                <AttentionList
                    :items="attention"
                    done-text="No hay comprobantes, solicitudes ni mensajes esperando por ti."
                />
            </PortalSection>

            <PortalSection
                v-if="props.overview"
                heading-id="admin-summary-title"
                title="Resumen"
                description="Toca un cuadro para ver el detalle."
            >
                <div class="grid gap-4 sm:grid-cols-3">
                    <StatTile
                        label="Clientes activos"
                        hint="Empresas con su cuenta activa."
                        href="/admin/company"
                    >
                        {{ props.overview.summary.active_companies }}
                    </StatTile>

                    <StatTile
                        label="Por cobrar"
                        :hint="
                            receivableCount
                                ? count(
                                      receivableCount,
                                      'factura sin pagar.',
                                      'facturas sin pagar.',
                                  )
                                : 'No hay facturas pendientes.'
                        "
                        href="/admin/invoices"
                    >
                        <template
                            v-if="props.overview.summary.receivable.length"
                        >
                            <span
                                v-for="row in props.overview.summary.receivable"
                                :key="row.currency"
                                class="block"
                            >
                                {{ formatMoney(row.total, row.currency) }}
                            </span>
                        </template>
                        <template v-else>{{ formatMoney(0, 'DOP') }}</template>
                    </StatTile>

                    <StatTile
                        :label="`Cobrado en ${monthName}`"
                        hint="Pagos recibidos este mes."
                        href="/admin/payments"
                    >
                        <template
                            v-if="props.overview.summary.collected_month.length"
                        >
                            <span
                                v-for="row in props.overview.summary
                                    .collected_month"
                                :key="row.currency"
                                class="block"
                            >
                                {{ formatMoney(row.total, row.currency) }}
                            </span>
                        </template>
                        <template v-else>{{ formatMoney(0, 'DOP') }}</template>
                    </StatTile>
                </div>
            </PortalSection>

            <PortalSection
                heading-id="admin-diagnosis-title"
                title="Diagnósticos LAUDA 360"
                description="El recorrido de cada empresa, de la solicitud al resultado."
            >
                <template #aside>
                    <Link
                        href="/admin/diagnosis-requests"
                        :class="panelButton.secondary"
                    >
                        Ver todos los diagnósticos
                    </Link>
                </template>

                <ol
                    :class="[
                        panelCard,
                        'grid grid-cols-2 gap-px bg-slate-200/80 sm:grid-cols-3 lg:grid-cols-5 dark:bg-slate-800',
                    ]"
                >
                    <li
                        v-for="(step, index) in diagnosisSteps"
                        :key="step.label"
                        class="bg-white p-4 last:col-span-2 sm:p-5 sm:last:col-span-1 dark:bg-slate-950"
                    >
                        <p
                            class="text-sm font-semibold text-slate-600 dark:text-slate-400"
                        >
                            <span class="tabular-nums">{{ index + 1 }}.</span>
                            {{ step.label }}
                        </p>
                        <p
                            class="mt-1 text-[26px] leading-8 font-bold tracking-tight text-slate-950 tabular-nums dark:text-white"
                        >
                            {{ step.value }}
                        </p>
                        <p
                            class="mt-0.5 text-sm text-slate-600 dark:text-slate-400"
                        >
                            {{ step.hint }}
                        </p>
                    </li>
                </ol>
            </PortalSection>

            <PortalSection
                heading-id="admin-recent-title"
                title="Últimas solicitudes de diagnóstico"
            >
                <EmptyState
                    v-if="props.recentRequests.length === 0"
                    :icon="Building2"
                    title="Aún no hay solicitudes de diagnóstico"
                    text="Cuando una empresa lo solicite desde el sitio web, aparecerá aquí."
                />

                <DataList v-else>
                    <DataRow
                        v-for="item in props.recentRequests"
                        :key="item.id"
                        :href="item.href"
                    >
                        <template #title>
                            {{ item.company || 'Empresa por definir' }}
                        </template>
                        <template #meta>
                            {{ item.name }} · {{ item.email }}
                        </template>
                        <template #aside>
                            <span
                                class="text-sm text-slate-600 dark:text-slate-400"
                            >
                                {{ assessmentLabel(item.assessment_status) }}
                                <template v-if="item.maturity_score !== null">
                                    ·
                                    <strong
                                        class="font-semibold text-slate-950 tabular-nums dark:text-white"
                                        >{{
                                            item.maturity_score.toFixed(0)
                                        }}/100</strong
                                    >
                                </template>
                            </span>
                            <span
                                class="text-sm text-slate-600 tabular-nums dark:text-slate-400"
                            >
                                {{ formatDay(item.created_at) }}
                            </span>
                            <StatusPill :tone="accessTone(item.status)">
                                {{ accessLabel(item.status) }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>
            </PortalSection>
        </PortalPage>
    </AppLayout>
</template>
