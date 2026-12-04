<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    ChevronDown,
    Mail,
    ShieldAlert,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import TransformationProgressChecklist from '@/components/diagnosis/TransformationProgressChecklist.vue';
import TransformationQuickActions from '@/components/diagnosis/TransformationQuickActions.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { type PanelTone } from '@/components/panel/ui';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    internalCapacityQuestions,
    maturityDimensions,
    urgencyQuestions,
} from '@/lib/diagnostico-lauda360-v1';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type Assessment = {
    id: number;
    organization_name: string;

    business_activity_type: string | null;
    business_sector: string | null;
    business_sector_other: string | null;
    customer_market: string | null;
    sales_channels: string[];
    sales_channel_other: string | null;
    logistics_operation_types: string[];
    logistics_operation_other: string | null;
    business_activity_description: string | null;
    business_profile_completed_at: string | null;
    business_profile_complete: boolean;
    status: string;
    current_step: number;
    answers: Record<string, number>;
    notes: Record<string, string>;
    maturity_score: number | null;
    capacity_score: number | null;
    urgency_score: number | null;
    dimension_scores: Record<string, number>;
    maturity_level: string | null;
    urgency_level: string | null;
    review_required: boolean;
    review_summary: string | null;
    review_priorities: string[];
    submitted_at: string | null;
    reviewed_at: string | null;
    published_at: string | null;
    reviewed_by: {
        id: number;
        name: string;
        email: string;
    } | null;
};

type BusinessProfileOptions = {
    activity_types: Record<string, string>;
    sectors: Record<string, string>;
    customer_markets: Record<string, string>;
    sales_channels: Record<string, string>;
    logistics_operation_types: Record<string, string>;
};

type Workflow = {
    public_id: string;
    status: string;
    inactivated_at: string | null;
    inactivated_by_user_id: number | null;
    inactivation_reason: string | null;
    status_before_inactivation: string | null;
    review_notes: string | null;
    rejection_reason: string | null;
    approved_at: string | null;
    invitation_sent_at: string | null;
    invitation_expires_at: string | null;
    invitation_accepted_at: string | null;
    rejected_at: string | null;
    user: {
        id: number;
        name: string;
        email: string;
        role: string;
        must_change_password: boolean;
    } | null;
    assessment: Assessment | null;
};

const props = defineProps<{
    contact: {
        id: number;
        name: string;
        company: string | null;
        email: string;
        phone: string | null;
        topic: string;
        message: string | null;
        metadata: Record<string, any> | null;
        created_at: string | null;
    };
    workflow: Workflow | null;
    statuses: string[];
    diagnosis_request_control: {
        company_id: number;
        company_name: string;
        new_requests_blocked: boolean;
        blocked_at: string | null;
        blocked_by_user_id: number | null;
        block_reason: string | null;
    } | null;
    businessProfileOptions: BusinessProfileOptions;
    transformation_progress: Record<string, any> | null;
    document_closure: {
        all_validated: boolean;
        closed_at: string | null;
    } | null;

}>();

const page = usePage();

/** Vuelve a la lista con el mismo filtro, búsqueda y página. */
const backUrl = computed(() => {
    const q = page.url.split('?')[1];

    return q ? `/admin/diagnosis-requests?${q}` : '/admin/diagnosis-requests';
});

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Diagnósticos', href: backUrl.value },
    {
        title: props.contact.company || props.contact.name,
        href: page.url,
    },
]);

/** Ámbar donde la empresa espera a LAUDA; lo demás, informativo o cerrado. */
const accessTones: Record<string, PanelTone> = {
    pending: 'waiting',
    under_review: 'info',
    more_info_required: 'info',
    approved: 'info',
    invited: 'info',
    active: 'good',
    inactive: 'neutral',
    rejected: 'neutral',
};

const assessment = computed(() => props.workflow?.assessment ?? null);

// DIAGNOSIS_ADMIN_LIFECYCLE_UI
type AssessmentLifecycle = Assessment & {
    is_active?: boolean;
    inactivated_at?: string | null;
    superseded_by_assessment_id?: number | null;
};

const assessmentLifecycle = computed(
    () => assessment.value as AssessmentLifecycle | null,
);

const lifecycleBusy = ref<
    'inactivate' | 'reactivate' | 'delete' | null
>(null);

const requestLifecycleBusy = ref<
    'inactivate' | 'reactivate' | null
>(null);

const companyRequestBusy = ref<
    'block' | 'unblock' | null
>(null);

const documentCycleClosed = computed(
    () => props.document_closure?.all_validated === true,
);

const invitationExpired = computed(() => {
    if (
        !props.workflow?.invitation_expires_at ||
        props.workflow.invitation_accepted_at
    ) {
        return false;
    }

    const expiresAt = Date.parse(props.workflow.invitation_expires_at);

    return Number.isFinite(expiresAt) && expiresAt <= Date.now();
});

function formatInvitationDate(value: string | null): string {
    if (!value) return '—';

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('es-DO', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
}

const statusForm = useForm({
    status: props.workflow?.status ?? 'pending',
    review_notes: props.workflow?.review_notes ?? '',
});

const approveForm = useForm({});
const resendForm = useForm({});
const rejectForm = useForm({
    reason: '',
});

const publishForm = useForm({
    review_summary: assessment.value?.review_summary ?? '',
    review_priorities: assessment.value?.review_priorities?.join('\n') ?? '',
});

const reviewSubmitting = ref(false);
const publicationError = ref('');


const canPublish = computed(() =>
    ['submitted', 'reviewed'].includes(assessment.value?.status ?? ''),
);

const groups = computed(() => [
    ...maturityDimensions.map((dimension) => ({
        id: dimension.id,
        title: dimension.title,
        score: assessment.value?.dimension_scores?.[dimension.id] ?? null,
        questions: dimension.questions,
    })),
    {
        id: 'capacity',
        title: 'Capacidad interna',
        score: assessment.value?.capacity_score ?? null,
        questions: internalCapacityQuestions,
    },
    {
        id: 'urgency',
        title: 'Urgencia',
        score: assessment.value?.urgency_score ?? null,
        questions: urgencyQuestions,
    },
]);

function answerLabel(question: any, score: number | undefined): string {
    if (!score) return 'Sin respuesta';
    return (
        question.choices.find((choice: any) => choice.score === score)?.label ??
        `Nivel ${score}`
    );
}

function statusLabel(status: string): string {
    return (
        {
            pending: 'Pendiente',
            under_review: 'En revisión',
            more_info_required: 'Requiere información',
            approved: 'Aprobada',
            invited: 'Invitación enviada',
            active: 'Acceso activo',
            inactive: 'Solicitud inactiva',
            rejected: 'Rechazada',
        }[status] ?? status
    );
}

function businessProfileLabel(
    group: keyof BusinessProfileOptions,
    value: string | null,
): string {
    if (!value) return '—';

    return props.businessProfileOptions[group]?.[value] ?? value;
}

function businessProfileLabels(
    group: keyof BusinessProfileOptions,
    values: string[] | null | undefined,
): string {
    if (!values?.length) return '—';

    return values.map((value) => businessProfileLabel(group, value)).join(', ');
}

function assessmentStatusLabel(status: string): string {
    return (
        {
            draft: 'No iniciado',
            in_progress: 'En progreso',
            submitted: 'Enviado · pendiente de revisión',
            reviewed: 'Revisado · resultado publicado',
        }[status] ?? status
    );
}

function postStatus() {
    statusForm.post(`/admin/diagnosis-requests/${props.contact.id}/status`, {
        preserveScroll: true,
    });
}

function approve() {
    approveForm.post(`/admin/diagnosis-requests/${props.contact.id}/approve`, {
        preserveScroll: true,
    });
}

function resend() {
    resendForm.post(`/admin/diagnosis-requests/${props.contact.id}/resend`, {
        preserveScroll: true,
    });
}

function reject() {
    rejectForm.post(`/admin/diagnosis-requests/${props.contact.id}/reject`, {
        preserveScroll: true,
    });
}

function inactivateRequest() {
    if (
        !props.workflow
        || props.workflow.status === 'inactive'
    ) {
        return;
    }

    const reason = window.prompt(
        'Motivo de inactivación de la solicitud. Se conservará en el historial administrativo.',
        '',
    );

    if (reason === null) return;

    router.post(
        `/admin/diagnosis-requests/${props.contact.id}/request/inactivate`,
        {
            reason: reason.trim() || null,
        },
        {
            preserveScroll: true,
            onStart: () => {
                requestLifecycleBusy.value = 'inactivate';
            },
            onFinish: () => {
                requestLifecycleBusy.value = null;
            },
        },
    );
}

function reactivateRequest() {
    if (
        !props.workflow
        || props.workflow.status !== 'inactive'
    ) {
        return;
    }

    const confirmed = window.confirm(
        '¿Deseas reactivar esta solicitud administrativa? Si ya no tiene diagnóstico asociado, volverá como solicitud pendiente.',
    );

    if (!confirmed) return;

    router.post(
        `/admin/diagnosis-requests/${props.contact.id}/request/reactivate`,
        {},
        {
            preserveScroll: true,
            onStart: () => {
                requestLifecycleBusy.value = 'reactivate';
            },
            onFinish: () => {
                requestLifecycleBusy.value = null;
            },
        },
    );
}

function blockNewDiagnosisRequests() {
    if (
        !props.diagnosis_request_control
        || props.diagnosis_request_control.new_requests_blocked
    ) {
        return;
    }

    const reason = window.prompt(
        'Motivo del bloqueo de nuevas solicitudes de Diagnóstico 360 para esta empresa.',
        '',
    );

    if (reason === null) return;

    router.post(
        `/admin/diagnosis-requests/${props.contact.id}/company/block-new-requests`,
        {
            reason: reason.trim() || null,
        },
        {
            preserveScroll: true,
            onStart: () => {
                companyRequestBusy.value = 'block';
            },
            onFinish: () => {
                companyRequestBusy.value = null;
            },
        },
    );
}

function unblockNewDiagnosisRequests() {
    if (
        !props.diagnosis_request_control
        || !props.diagnosis_request_control.new_requests_blocked
    ) {
        return;
    }

    const confirmed = window.confirm(
        '¿Deseas permitir nuevamente que esta empresa solicite una nueva evaluación?',
    );

    if (!confirmed) return;

    router.post(
        `/admin/diagnosis-requests/${props.contact.id}/company/unblock-new-requests`,
        {},
        {
            preserveScroll: true,
            onStart: () => {
                companyRequestBusy.value = 'unblock';
            },
            onFinish: () => {
                companyRequestBusy.value = null;
            },
        },
    );
}

function inactivateAssessment() {
    if (!assessmentLifecycle.value?.is_active) return;

    const confirmed = window.confirm(
        '¿Deseas inactivar este diagnóstico? El tenant dejará de poder acceder a él, pero su historial se conservará.',
    );

    if (!confirmed) return;

    router.post(
        `/admin/diagnosis-requests/${props.contact.id}/inactivate`,
        {},
        {
            preserveScroll: true,
            onStart: () => {
                lifecycleBusy.value = 'inactivate';
            },
            onFinish: () => {
                lifecycleBusy.value = null;
            },
        },
    );
}

function reactivateAssessment() {
    if (assessmentLifecycle.value?.is_active) return;

    if (
        assessmentLifecycle.value
            ?.superseded_by_assessment_id !== null
        && assessmentLifecycle.value
            ?.superseded_by_assessment_id !== undefined
    ) {
        window.alert(
            'Este diagnóstico fue sustituido por uno posterior y no puede reactivarse.',
        );

        return;
    }

    const confirmed = window.confirm(
        '¿Deseas reactivar este diagnóstico para el tenant?',
    );

    if (!confirmed) return;

    router.post(
        `/admin/diagnosis-requests/${props.contact.id}/reactivate`,
        {},
        {
            preserveScroll: true,
            onStart: () => {
                lifecycleBusy.value = 'reactivate';
            },
            onFinish: () => {
                lifecycleBusy.value = null;
            },
        },
    );
}

function deleteAssessment() {
    if (!assessment.value) return;

    const confirmed = window.confirm(
        '¿Eliminar este diagnóstico borrador? Solo se eliminará si no tiene publicación, envío, revisión ni dependencias históricas. La solicitud administrativa se conservará para auditoría.',
    );

    if (!confirmed) return;

    router.delete(
        `/admin/diagnosis-requests/${props.contact.id}/assessment`,
        {
            preserveScroll: true,
            onStart: () => {
                lifecycleBusy.value = 'delete';
            },
            onFinish: () => {
                lifecycleBusy.value = null;
            },
        },
    );
}

function reviewPayload() {
    return {
        review_summary: publishForm.review_summary.trim(),
        review_priorities: publishForm.review_priorities
            .split(/\r?\n/)
            .map((item) => item.trim())
            .filter(Boolean),
    };
}

function submitReview(endpoint: 'save-review' | 'publish-result') {
    publishForm.clearErrors();
    publicationError.value = '';
    reviewSubmitting.value = true;

    router.post(
        `/admin/diagnosis-requests/${props.contact.id}/${endpoint}`,
        reviewPayload(),
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                publicationError.value = errors.assessment ?? '';
                publishForm.setError(errors);
            },
            onFinish: () => {
                reviewSubmitting.value = false;
            },
        },
    );
}

function saveReviewDraft() {
    if (assessment.value?.status !== 'submitted') return;

    submitReview('save-review');
}

function publish() {
    if (documentCycleClosed.value) return;

    const action =
        assessment.value?.status === 'reviewed'
            ? 'actualizar y republicar'
            : 'publicar';

    const confirmed = window.confirm(
        `¿Desea ${action} este resultado? El cliente podrá verlo y se enviará una notificación por correo.`,
    );

    if (!confirmed) return;

    submitReview('publish-result');
}
</script>

<template>
    <Head title="Revisión Diagnóstico 360" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-[1600px] space-y-6 p-4 md:p-6">
            <header
                class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between"
            >
                <div class="min-w-0">
                    <Link
                        :href="backUrl"
                        class="mb-2 inline-flex min-h-10 items-center gap-1.5 rounded-md text-sm font-medium text-slate-600 hover:text-slate-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:text-slate-400 dark:hover:text-white"
                    >
                        <ArrowLeft class="size-4" aria-hidden="true" />
                        Diagnósticos
                    </Link>
                    <h1
                        class="text-2xl font-bold tracking-tight break-words text-slate-950 sm:text-[28px] dark:text-white"
                    >
                        {{ contact.company || 'Empresa no indicada' }}
                    </h1>
                    <p
                        class="mt-1.5 text-[15px] leading-6 break-words text-slate-600 dark:text-slate-400"
                    >
                        {{ contact.name }} · {{ contact.email }}
                    </p>
                </div>

                <div
                    class="flex flex-wrap items-center gap-2 md:shrink-0 md:justify-end"
                >
                    <StatusPill
                        :tone="
                            accessTones[workflow?.status ?? 'pending'] ??
                            'neutral'
                        "
                    >
                        Solicitud:
                        {{ statusLabel(workflow?.status ?? 'pending') }}
                    </StatusPill>
                    <StatusPill v-if="assessment" tone="neutral">
                        Diagnóstico:
                        {{ assessmentStatusLabel(assessment.status) }}
                    </StatusPill>
                </div>
            </header>

            <!-- DIAGNOSIS360_ADMIN_QUICK_ACTIONS_TOP -->
            <TransformationQuickActions
                mode="admin"
                :contact-id="contact.id"
                :progress="transformation_progress"
            />

            <!-- DIAGNOSIS360_ADMIN_TWO_COLUMN_LAYOUT -->
            <div
                class="grid items-start gap-6"
                :class="
                    transformation_progress
                        ? 'lg:grid-cols-[minmax(340px,0.8fr)_minmax(0,1.2fr)]'
                        : 'max-w-3xl'
                "
            >
                <!-- DIAGNOSIS360_ADMIN_CHECKLIST_LEFT -->
                <aside
                    v-if="transformation_progress"
                    class="min-w-0 lg:sticky lg:top-6"
                >
                    <TransformationProgressChecklist
                        :progress="transformation_progress"
                        :admin="true"
                    />
                </aside>

                <!-- DIAGNOSIS360_ADMIN_RIGHT_COLUMN -->
                <div class="min-w-0 space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Solicitud y acceso</CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <div class="grid gap-3 text-sm">
                                <div>
                                    <p class="text-[13px] text-muted-foreground">
                                        Empresa
                                    </p>
                                    <p class="font-semibold">
                                        {{ contact.company || '—' }}
                                    </p>
                                </div>
                                <div>
                                    <p class="text-[13px] text-muted-foreground">
                                        Contacto
                                    </p>
                                    <p class="font-semibold">
                                        {{ contact.name }}
                                    </p>
                                    <p class="text-muted-foreground">
                                        {{ contact.email }}
                                    </p>
                                    <p class="text-muted-foreground">
                                        {{ contact.phone || '—' }}
                                    </p>
                                </div>
                                <div v-if="contact.message">
                                    <p class="text-[13px] text-muted-foreground">
                                        Mensaje
                                    </p>
                                    <p class="leading-6">
                                        {{ contact.message }}
                                    </p>
                                </div>
                            </div>

                            <template
                                v-if="
                                    !workflow ||
                                    [
                                        'pending',
                                        'under_review',
                                        'more_info_required',
                                    ].includes(workflow.status)
                                "
                            >
                                <div class="border-t pt-4">
                                    <label
                                        for="diagnosis-review-status"
                                        class="text-[13px] font-bold"
                                    >
                                        Estado de revisión
                                    </label>
                                    <select
                                        id="diagnosis-review-status"
                                        v-model="statusForm.status"
                                        class="mt-2 h-10 w-full rounded-xl border bg-background px-3 text-sm"
                                    >
                                        <option value="pending">
                                            Pendiente
                                        </option>
                                        <option value="under_review">
                                            En revisión
                                        </option>
                                        <option value="more_info_required">
                                            Requiere información
                                        </option>
                                    </select>

                                    <label
                                        for="diagnosis-review-notes"
                                        class="mt-3 block text-[13px] font-bold"
                                    >
                                        Notas internas
                                    </label>
                                    <textarea
                                        id="diagnosis-review-notes"
                                        v-model="statusForm.review_notes"
                                        rows="4"
                                        class="mt-2 w-full rounded-xl border bg-background p-3 text-sm"
                                    />

                                    <Button
                                        class="mt-3 min-h-11 w-full"
                                        variant="outline"
                                        :disabled="statusForm.processing"
                                        @click="postStatus"
                                    >
                                        Guardar estado
                                    </Button>
                                </div>

                                <Button
                                    class="min-h-11 w-full bg-[#F53003] text-white hover:bg-[#D92A03]"
                                    :disabled="approveForm.processing"
                                    @click="approve"
                                >
                                    Aprobar y dar acceso al diagnóstico
                                </Button>
                            </template>

                            <div
                                v-if="workflow?.invitation_sent_at"
                                class="space-y-2 rounded-xl border bg-muted/20 p-3 text-[13px]"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <span class="font-bold"
                                        >Invitación privada</span
                                    >

                                    <Badge
                                        v-if="workflow.invitation_accepted_at"
                                        class="bg-emerald-600 text-[13px] text-white"
                                    >
                                        Cuenta activada
                                    </Badge>

                                    <Badge
                                        v-else-if="invitationExpired"
                                        variant="destructive"
                                        class="text-[13px]"
                                    >
                                        Enlace expirado
                                    </Badge>

                                    <Badge v-else variant="outline" class="text-[13px]">
                                        Vigente · 72h
                                    </Badge>
                                </div>

                                <p class="text-muted-foreground">
                                    Enviada:
                                    {{
                                        formatInvitationDate(
                                            workflow.invitation_sent_at,
                                        )
                                    }}
                                </p>

                                <p
                                    v-if="workflow.invitation_expires_at"
                                    class="text-muted-foreground"
                                >
                                    Vencimiento del enlace:
                                    {{
                                        formatInvitationDate(
                                            workflow.invitation_expires_at,
                                        )
                                    }}
                                </p>

                                <p
                                    v-if="workflow.invitation_accepted_at"
                                    class="font-semibold text-emerald-700 dark:text-emerald-300"
                                >
                                    La cuenta ya está activa. El vencimiento del
                                    enlace no limita el acceso por Iniciar
                                    sesión.
                                </p>

                                <p
                                    v-else-if="invitationExpired"
                                    class="font-semibold text-destructive"
                                >
                                    Reenvíe la invitación para generar un nuevo
                                    enlace con 72 horas de vigencia.
                                </p>

                                <p v-else class="text-muted-foreground">
                                    Este enlace solo se necesita para activar el
                                    acceso inicial.
                                </p>
                            </div>

                            <Button
                                v-if="
                                    workflow &&
                                    ['approved', 'invited', 'active'].includes(
                                        workflow.status,
                                    )
                                "
                                class="min-h-11 w-full"
                                variant="outline"
                                :disabled="resendForm.processing"
                                @click="resend"
                            >
                                <Mail class="mr-2 h-4 w-4" />
                                Reenviar invitación
                            </Button>

                            <div
                                v-if="
                                    workflow &&
                                    workflow.status !== 'active' &&
                                    workflow.status !== 'rejected'
                                "
                                class="border-t pt-4"
                            >
                                <label
                                    for="diagnosis-reject-reason"
                                    class="text-[13px] font-bold text-destructive"
                                >
                                    Motivo de rechazo
                                </label>
                                <textarea
                                    id="diagnosis-reject-reason"
                                    v-model="rejectForm.reason"
                                    rows="3"
                                    class="mt-2 w-full rounded-xl border bg-background p-3 text-sm"
                                />
                                <Button
                                    class="mt-3 min-h-11 w-full"
                                    variant="destructive"
                                    :disabled="
                                        rejectForm.processing ||
                                        !rejectForm.reason.trim()
                                    "
                                    @click="reject"
                                >
                                    Rechazar solicitud
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <Card v-if="workflow?.user">
                        <CardHeader>
                            <CardTitle>Acceso del cliente</CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-2 text-sm">
                            <p class="font-semibold">
                                {{ workflow.user.name }}
                            </p>
                            <p class="text-muted-foreground">
                                {{ workflow.user.email }}
                            </p>
                            <p class="text-[13px] text-muted-foreground">
                                Rol: {{ workflow.user.role }}
                            </p>
                        </CardContent>
                    </Card>

                    <!-- DIAGNOSIS_REQUEST_ADMIN_LIFECYCLE_UI -->
                    <Card v-if="workflow">
                        <CardHeader>
                            <div
                                class="flex flex-wrap items-center justify-between gap-3"
                            >
                                <div>
                                    <CardTitle>
                                        Estado administrativo de la solicitud
                                    </CardTitle>
                                    <p
                                        class="mt-1 text-[13px] text-muted-foreground"
                                    >
                                        Este estado controla la solicitud
                                        administrativa. No modifica por sí solo
                                        la vigencia del diagnóstico publicado.
                                    </p>
                                </div>

                                <StatusPill
                                    :tone="
                                        accessTones[workflow.status] ??
                                        'neutral'
                                    "
                                >
                                    {{
                                        workflow.status === 'inactive'
                                            ? 'Inactiva'
                                            : statusLabel(workflow.status)
                                    }}
                                </StatusPill>
                            </div>
                        </CardHeader>

                        <CardContent class="space-y-4">
                            <div
                                v-if="workflow.inactivated_at"
                                class="rounded-xl border bg-muted/20 p-3 text-[13px] text-muted-foreground"
                            >
                                <p>
                                    Inactivada:
                                    {{
                                        formatInvitationDate(
                                            workflow.inactivated_at,
                                        )
                                    }}
                                </p>

                                <p
                                    v-if="workflow.inactivation_reason"
                                    class="mt-2"
                                >
                                    <span class="font-bold">Motivo:</span>
                                    {{ workflow.inactivation_reason }}
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <Button
                                    v-if="workflow.status !== 'inactive'"
                                    variant="outline"
                                    :disabled="
                                        requestLifecycleBusy !== null
                                    "
                                    class="min-h-11"
                                    @click="inactivateRequest"
                                >
                                    {{
                                        requestLifecycleBusy === 'inactivate'
                                            ? 'Inactivando...'
                                            : 'Inactivar solicitud'
                                    }}
                                </Button>

                                <Button
                                    v-else
                                    variant="outline"
                                    :disabled="
                                        requestLifecycleBusy !== null
                                    "
                                    class="min-h-11"
                                    @click="reactivateRequest"
                                >
                                    {{
                                        requestLifecycleBusy === 'reactivate'
                                            ? 'Reactivando...'
                                            : 'Reactivar solicitud'
                                    }}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- DIAGNOSIS_COMPANY_REQUEST_CONTROL_UI -->
                    <Card v-if="diagnosis_request_control">
                        <CardHeader>
                            <div
                                class="flex flex-wrap items-center justify-between gap-3"
                            >
                                <div>
                                    <CardTitle>
                                        Nuevas solicitudes del tenant
                                    </CardTitle>
                                    <p
                                        class="mt-1 text-[13px] text-muted-foreground"
                                    >
                                        Control comercial a nivel de empresa.
                                        El diagnóstico vigente permanece
                                        accesible aunque nuevas solicitudes
                                        estén bloqueadas.
                                    </p>
                                </div>

                                <Badge
                                    :class="
                                        diagnosis_request_control
                                            .new_requests_blocked
                                            ? 'bg-amber-600 text-white'
                                            : 'bg-emerald-600 text-white'
                                    "
                                >
                                    {{
                                        diagnosis_request_control
                                            .new_requests_blocked
                                            ? 'Bloqueadas'
                                            : 'Habilitadas'
                                    }}
                                </Badge>
                            </div>
                        </CardHeader>

                        <CardContent class="space-y-4">
                            <div
                                v-if="
                                    diagnosis_request_control
                                        .new_requests_blocked
                                "
                                class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-[13px] text-amber-800 dark:border-amber-900 dark:bg-amber-950/20 dark:text-amber-300"
                            >
                                <p
                                    v-if="
                                        diagnosis_request_control.blocked_at
                                    "
                                >
                                    Bloqueadas:
                                    {{
                                        formatInvitationDate(
                                            diagnosis_request_control
                                                .blocked_at,
                                        )
                                    }}
                                </p>

                                <p
                                    v-if="
                                        diagnosis_request_control.block_reason
                                    "
                                    class="mt-2"
                                >
                                    <span class="font-bold">Motivo:</span>
                                    {{
                                        diagnosis_request_control
                                            .block_reason
                                    }}
                                </p>
                            </div>

                            <Button
                                v-if="
                                    !diagnosis_request_control
                                        .new_requests_blocked
                                "
                                variant="outline"
                                :disabled="companyRequestBusy !== null"
                                @click="blockNewDiagnosisRequests"
                            >
                                {{
                                    companyRequestBusy === 'block'
                                        ? 'Bloqueando...'
                                        : 'Bloquear nuevas solicitudes'
                                }}
                            </Button>

                            <Button
                                v-else
                                variant="outline"
                                :disabled="companyRequestBusy !== null"
                                @click="unblockNewDiagnosisRequests"
                            >
                                {{
                                    companyRequestBusy === 'unblock'
                                        ? 'Habilitando...'
                                        : 'Habilitar nuevas solicitudes'
                                }}
                            </Button>
                        </CardContent>
                    </Card>

                    <!-- DIAGNOSIS_ADMIN_LIFECYCLE_UI -->
                    <Card v-if="assessment">
                        <CardHeader>
                            <div
                                class="flex flex-wrap items-center justify-between gap-3"
                            >
                                <div>
                                    <CardTitle>
                                        Vigencia del diagnóstico
                                    </CardTitle>
                                    <p
                                        class="mt-1 text-[13px] text-muted-foreground"
                                    >
                                        Control administrativo del acceso del
                                        tenant a este diagnóstico.
                                    </p>
                                </div>

                                <Badge
                                    :class="
                                        assessmentLifecycle?.is_active
                                            ? 'bg-emerald-600 text-white'
                                            : 'bg-slate-600 text-white'
                                    "
                                >
                                    {{
                                        assessmentLifecycle?.is_active
                                            ? 'Activa'
                                            : 'Inactiva'
                                    }}
                                </Badge>
                            </div>
                        </CardHeader>

                        <CardContent class="space-y-4">
                            <div
                                v-if="
                                    assessmentLifecycle?.inactivated_at
                                "
                                class="rounded-xl border bg-muted/20 p-3 text-[13px] text-muted-foreground"
                            >
                                Inactivada:
                                {{
                                    formatInvitationDate(
                                        assessmentLifecycle.inactivated_at,
                                    )
                                }}
                            </div>

                            <div
                                v-if="
                                    assessmentLifecycle
                                        ?.superseded_by_assessment_id
                                "
                                class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-[13px] text-amber-800"
                            >
                                Sustituida por diagnóstico
                                #{{
                                    assessmentLifecycle
                                        .superseded_by_assessment_id
                                }}.
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <Button
                                    v-if="
                                        assessmentLifecycle?.is_active
                                    "
                                    variant="outline"
                                    :disabled="
                                        lifecycleBusy !== null
                                    "
                                    @click="inactivateAssessment"
                                >
                                    {{
                                        lifecycleBusy === 'inactivate'
                                            ? 'Inactivando...'
                                            : 'Inactivar diagnóstico'
                                    }}
                                </Button>

                                <Button
                                    v-else
                                    variant="outline"
                                    :disabled="
                                        lifecycleBusy !== null ||
                                        !!assessmentLifecycle
                                            ?.superseded_by_assessment_id
                                    "
                                    @click="reactivateAssessment"
                                >
                                    {{
                                        lifecycleBusy === 'reactivate'
                                            ? 'Reactivando...'
                                            : 'Reactivar diagnóstico'
                                    }}
                                </Button>

                                <Button
                                    variant="destructive"
                                    :disabled="
                                        lifecycleBusy !== null
                                    "
                                    @click="deleteAssessment"
                                >
                                    {{
                                        lifecycleBusy === 'delete'
                                            ? 'Eliminando...'
                                            : 'Eliminar diagnóstico borrador'
                                    }}
                                </Button>
                            </div>

                            <p
                                class="text-[13px] leading-5 text-muted-foreground"
                            >
                                La eliminación está protegida por el backend.
                                Si el diagnóstico ya tiene historial,
                                entregables, activaciones o implementación,
                                deberá conservarse e inactivarse.
                            </p>
                        </CardContent>
                    </Card>

                    <Card v-if="!assessment">
                        <CardContent class="p-6 text-sm text-muted-foreground">
                            El diagnóstico todavía no ha sido creado. Se genera
                            al aprobar la solicitud.
                        </CardContent>
                    </Card>

                    <template v-else>
                        <Card>
                            <CardHeader>
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <CardTitle>Resultado calculado</CardTitle>
                                    <Badge
                                        v-if="assessment.review_required"
                                        class="bg-amber-500 text-white"
                                    >
                                        <ShieldAlert class="mr-1 h-3.5 w-3.5" />
                                        Revisión obligatoria
                                    </Badge>
                                </div>
                            </CardHeader>
                            <CardContent>
                                <div class="grid gap-4 sm:grid-cols-3">
                                    <div class="rounded-2xl border p-4">
                                        <p
                                            class="text-[13px] font-bold tracking-wide text-muted-foreground uppercase"
                                        >
                                            Madurez
                                        </p>
                                        <p class="mt-2 text-3xl font-black">
                                            {{
                                                assessment.maturity_score ?? '—'
                                            }}
                                        </p>
                                        <p
                                            class="mt-1 text-[13px] text-muted-foreground"
                                        >
                                            {{
                                                assessment.maturity_level || '—'
                                            }}
                                        </p>
                                    </div>

                                    <div class="rounded-2xl border p-4">
                                        <p
                                            class="text-[13px] font-bold tracking-wide text-muted-foreground uppercase"
                                        >
                                            Capacidad
                                        </p>
                                        <p class="mt-2 text-3xl font-black">
                                            {{
                                                assessment.capacity_score ?? '—'
                                            }}
                                        </p>
                                        <p
                                            class="mt-1 text-[13px] text-muted-foreground"
                                        >
                                            /100
                                        </p>
                                    </div>

                                    <div class="rounded-2xl border p-4">
                                        <p
                                            class="text-[13px] font-bold tracking-wide text-muted-foreground uppercase"
                                        >
                                            Urgencia
                                        </p>
                                        <p class="mt-2 text-3xl font-black">
                                            {{
                                                assessment.urgency_score ?? '—'
                                            }}
                                        </p>
                                        <p
                                            class="mt-1 text-[13px] text-muted-foreground"
                                        >
                                            {{
                                                assessment.urgency_level || '—'
                                            }}
                                        </p>
                                    </div>
                                </div>

                                <div
                                    class="mt-4 rounded-2xl border bg-muted/20 p-4"
                                >
                                    <p
                                        class="text-[13px] font-bold text-muted-foreground"
                                    >
                                        Lectura de capacidad
                                    </p>
                                    <p class="mt-1 text-sm leading-6 text-muted-foreground">
                                        Use capacidad, urgencia, brechas y prioridades
                                        para revisar el resultado. La modalidad comercial
                                        se define fuera del Diagnóstico 360.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        <Card
                            v-if="assessment"
                        >
                            <CardHeader>
                                <CardTitle> Perfil comercial </CardTitle>
                                <Badge :variant="assessment.business_profile_complete ? 'default' : 'secondary'">
                                    {{ assessment.business_profile_complete ? 'Completo' : 'Incompleto' }}
                                </Badge>
                                <p
                                    class="text-[13px] leading-5 text-muted-foreground"
                                >
                                    Contexto declarado por el cliente. No forma
                                    parte de la puntuación del diagnóstico.
                                </p>
                            </CardHeader>

                            <CardContent class="space-y-4">
                                <div
                                    class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                                >
                                    <div class="rounded-xl border p-3">
                                        <p
                                            class="text-[13px] font-bold tracking-wide text-muted-foreground uppercase"
                                        >
                                            Actividad
                                        </p>
                                        <p class="mt-1 text-sm font-bold">
                                            {{
                                                businessProfileLabel(
                                                    'activity_types',
                                                    assessment.business_activity_type,
                                                )
                                            }}
                                        </p>
                                    </div>

                                    <div class="rounded-xl border p-3">
                                        <p
                                            class="text-[13px] font-bold tracking-wide text-muted-foreground uppercase"
                                        >
                                            Sector
                                        </p>
                                        <p class="mt-1 text-sm font-bold">
                                            {{
                                                assessment.business_sector ===
                                                'other'
                                                    ? assessment.business_sector_other ||
                                                      'Otro'
                                                    : businessProfileLabel(
                                                          'sectors',
                                                          assessment.business_sector,
                                                      )
                                            }}
                                        </p>
                                    </div>

                                    <div class="rounded-xl border p-3">
                                        <p
                                            class="text-[13px] font-bold tracking-wide text-muted-foreground uppercase"
                                        >
                                            Mercado
                                        </p>
                                        <p class="mt-1 text-sm font-bold">
                                            {{
                                                businessProfileLabel(
                                                    'customer_markets',
                                                    assessment.customer_market,
                                                )
                                            }}
                                        </p>
                                    </div>
                                </div>

                                <div>
                                    <p
                                        class="text-[13px] font-black tracking-widest text-muted-foreground uppercase"
                                    >
                                        Canales comerciales
                                    </p>

                                    <p class="mt-1 text-sm leading-6">
                                        {{
                                            businessProfileLabels(
                                                'sales_channels',
                                                assessment.sales_channels,
                                            )
                                        }}

                                        <span
                                            v-if="
                                                assessment.sales_channels?.includes(
                                                    'other',
                                                ) &&
                                                assessment.sales_channel_other
                                            "
                                        >
                                            ·
                                            {{ assessment.sales_channel_other }}
                                        </span>
                                    </p>
                                </div>

                                <div
                                    v-if="
                                        assessment.business_sector ===
                                        'logistics'
                                    "
                                    class="rounded-xl border bg-muted/20 p-3"
                                >
                                    <p
                                        class="text-[13px] font-black tracking-widest text-muted-foreground uppercase"
                                    >
                                        Operación logística
                                    </p>

                                    <p class="mt-1 text-sm leading-6">
                                        {{
                                            businessProfileLabels(
                                                'logistics_operation_types',
                                                assessment.logistics_operation_types,
                                            )
                                        }}

                                        <span
                                            v-if="
                                                assessment.logistics_operation_types?.includes(
                                                    'other',
                                                ) &&
                                                assessment.logistics_operation_other
                                            "
                                        >
                                            ·
                                            {{
                                                assessment.logistics_operation_other
                                            }}
                                        </span>
                                    </p>
                                </div>

                                <div>
                                    <p
                                        class="text-[13px] font-black tracking-widest text-muted-foreground uppercase"
                                    >
                                        Actividad principal
                                    </p>

                                    <p
                                        class="mt-1 text-sm leading-6 whitespace-pre-line"
                                    >
                                        {{
                                            assessment.business_activity_description ||
                                            '—'
                                        }}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        <Card v-if="canPublish">
                            <CardHeader>
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
<!-- UX04_T1_ADMIN_COMPACT -->

                                    <CardTitle>
                                        Revisión LAUDA y publicación
                                    </CardTitle>
                                    <Badge
                                        v-if="assessment.status === 'reviewed'"
                                        class="bg-emerald-600 text-white"
                                    >
                                        <CheckCircle2
                                            class="mr-1 h-3.5 w-3.5"
                                        />
                                        Publicado
                                    </Badge>
                                </div>
                            </CardHeader>
                            <CardContent
                                class="space-y-4"
                                id="informe-diagnostico"
                            >
                                <p
                                    v-if="publicationError"
                                    role="alert"
                                    class="text-sm leading-6 text-destructive"
                                >
                                    {{ publicationError }}
                                </p>
                                <p v-if="assessment.published_at" class="text-sm leading-6 text-muted-foreground">
                                    Si ya existe un Informe Ampliado o Roadmap publicado, los cambios requieren un nuevo ciclo de diagnóstico. La republicación no sustituye los entregables históricos ni crea otra evaluación automáticamente.
                                </p>
                                <div
                                    v-if="documentCycleClosed"
                                    class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900"
                                >
                                    <p class="font-black">
                                        Ciclo documental validado por el tenant
                                    </p>
                                    <p class="mt-1 leading-5">
                                        Informe Ampliado, Roadmap Detallado y Plan de Implementación están validados. La republicación del Diagnóstico queda bloqueada. Los cambios en sus conclusiones requieren un nuevo ciclo de diagnóstico, conservando el historial.
                                    </p>
                                </div>
                                <div>
                                    <label class="text-[13px] font-bold">
                                        Conclusión ejecutiva
                                    </label>
                                    <textarea
                                        v-model="publishForm.review_summary"
                                        rows="6"
                                        class="mt-2 w-full rounded-xl border bg-background p-3 text-sm leading-6"
                                        placeholder="Explique qué significa el resultado para la empresa, sus principales brechas y el enfoque recomendado."
                                    />
                                    <p
                                        v-if="publishForm.errors.review_summary"
                                        class="mt-1 text-[13px] text-destructive"
                                    >
                                        {{ publishForm.errors.review_summary }}
                                    </p>
                                </div>

                                <div>
                                    <label class="text-[13px] font-bold">
                                        Prioridades
                                    </label>
                                    <textarea
                                        v-model="publishForm.review_priorities"
                                        rows="6"
                                        class="mt-2 w-full rounded-xl border bg-background p-3 text-sm leading-6"
                                        placeholder="Una prioridad por línea. Máximo 5."
                                    />
                                    <p
                                        class="mt-1 text-[13px] text-muted-foreground"
                                    >
                                        Una prioridad por línea; el cliente las
                                        verá en este mismo orden.
                                    </p>
                                    <p
                                        v-if="
                                            publishForm.errors.review_priorities
                                        "
                                        class="mt-1 text-[13px] text-destructive"
                                    >
                                        {{
                                            publishForm.errors.review_priorities
                                        }}
                                    </p>
                                </div>

                                <div
                                    v-if="assessment.published_at"
                                    class="rounded-xl border bg-muted/20 p-3 text-[13px] text-muted-foreground"
                                >
                                    Publicado por
                                    <strong>
                                        {{
                                            assessment.reviewed_by?.name ||
                                            'LAUDA'
                                        }}
                                    </strong>
                                    · {{ assessment.published_at }}
                                </div>

                                <div class="grid gap-2 sm:grid-cols-2">
                                    <Button
                                        v-if="assessment.status === 'submitted'"
                                        variant="outline"
                                        :disabled="
                                            reviewSubmitting ||
                                            publishForm.processing
                                        "
                                        @click="saveReviewDraft"
                                        type="button"
                                    >
                                        Guardar borrador
                                    </Button>

                                    <Button
                                        v-if="!documentCycleClosed"
                                        :class="[
                                            'bg-[#F53003] text-white hover:bg-[#D92A03]',
                                            assessment.status === 'reviewed'
                                                ? 'sm:col-span-2'
                                                : '',
                                        ]"
                                        :disabled="
                                            reviewSubmitting ||
                                            publishForm.processing
                                        "
                                        @click="publish"
                                        type="button"
                                    >
                                        {{
                                            assessment.status === 'reviewed'
                                                ? 'Actualizar y republicar resultado'
                                                : 'Publicar resultado al cliente'
                                        }}
                                    </Button>
                                </div>

                                <p
                                    v-if="assessment.status === 'submitted'"
                                    class="text-[13px] leading-5 text-muted-foreground"
                                >
                                    Guardar borrador no cambia el estado del
                                    diagnóstico, no muestra el resultado al
                                    cliente y no envía correos.
                                </p>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Detalle de respuestas</CardTitle>
                                <p
                                    class="text-[13px] leading-5 text-muted-foreground"
                                >
                                    Abra solo la dimensión que necesite revisar.
                                    Los resultados permanecen visibles sin
                                    cargar las 51 respuestas a la vez.
                                </p>
                            </CardHeader>
                            <CardContent class="space-y-2">
                                <details
                                    v-for="group in groups"
                                    :key="group.id"
                                    class="group overflow-hidden rounded-2xl border bg-background"
                                >
                                    <summary
                                        class="flex cursor-pointer list-none items-center justify-between gap-3 p-4 transition-colors hover:bg-muted/40 [&::-webkit-details-marker]:hidden"
                                    >
                                        <div class="min-w-0">
                                            <p class="font-black">
                                                {{ group.title }}
                                            </p>
                                            <p
                                                class="mt-1 text-[13px] text-muted-foreground"
                                            >
                                                {{ group.questions.length }}
                                                preguntas
                                            </p>
                                        </div>

                                        <div
                                            class="flex shrink-0 items-center gap-2"
                                        >
                                            <Badge variant="outline">
                                                {{ group.score ?? '—' }}/100
                                            </Badge>
                                            <ChevronDown
                                                class="h-4 w-4 text-muted-foreground transition-transform group-open:rotate-180"
                                            />
                                        </div>
                                    </summary>

                                    <div class="border-t px-4">
                                        <div
                                            v-for="question in group.questions"
                                            :key="question.id"
                                            class="border-b py-4 last:border-b-0"
                                        >
                                            <p
                                                class="text-sm leading-6 font-semibold"
                                            >
                                                {{ question.text }}
                                            </p>
                                            <p
                                                class="mt-1 text-[13px] font-bold text-[#F53003]"
                                            >
                                                Nivel
                                                {{
                                                    assessment.answers?.[
                                                        question.id
                                                    ] ?? '—'
                                                }}
                                            </p>
                                            <p
                                                class="mt-1 text-[13px] leading-5 text-muted-foreground"
                                            >
                                                {{
                                                    answerLabel(
                                                        question,
                                                        assessment.answers?.[
                                                            question.id
                                                        ],
                                                    )
                                                }}
                                            </p>
                                            <p
                                                v-if="
                                                    assessment.notes?.[
                                                        question.id
                                                    ]
                                                "
                                                class="mt-2 rounded-lg bg-muted/40 p-2 text-[13px]"
                                            >
                                                Nota del cliente:
                                                {{
                                                    assessment.notes[
                                                        question.id
                                                    ]
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                </details>
                            </CardContent>
                        </Card>
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
