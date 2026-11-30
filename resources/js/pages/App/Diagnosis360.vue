<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    Building2,
    CheckCircle2,
    FileText,
    Gift,
    Hourglass,
    ShieldAlert,
    ShieldCheck,
    Sparkles,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

type State = {
    exists: boolean;
    historical: boolean;
    needs_initialization: boolean;
    can_request_new: boolean;
    request_blocked: boolean;
    request_block_reason: string | null;
    reassessment_pending: boolean;
    working_assessment: {
        id: number;
        status: string;
        is_active: boolean;
        current_step: number | null;
        submitted_at: string | null;
        published_at: string | null;
        url: string;
    } | null;
    workflow: {
        public_id: string;
        status: string;
        confirmation_status: string;
        requested_at: string | null;
        confirmed_at: string | null;
    } | null;
    assessment: {
        id: number;
        status: string;
        is_active: boolean;
        current_step: number | null;
        submitted_at: string | null;
        published_at: string | null;
        url: string;
    } | null;
    offer: {
        code: string;
        name: string;
        free: boolean;
        invoice_required: boolean;
        payment_required: boolean;
        subscription_required: boolean;
        modality_required: boolean;
        contract_required: boolean;
        manual_confirmation_required: boolean;
    };
};

const props = defineProps<{
    company: {
        id: number;
        name: string;
        subscriber_id: number;
    };
    state: State;
    auto_start: boolean;
    endpoints: {
        request: string;
        company: string;
        home: string;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Diagnóstico 360', href: '/app/diagnostico-360' },
];

const sending = ref(false);
const requestError = ref('');
const startedAutomatically = ref(false);

const isActive = computed(
    () => !!props.state.assessment && props.state.assessment.is_active,
);

const isPending = computed(
    () =>
        !!props.state.workflow
        && props.state.workflow.status !== 'active',
);

const stateLabel = computed(() => {
    if (props.state.reassessment_pending) {
        return 'Nuevo ciclo en curso';
    }

    if (isActive.value) {
        if (props.state.assessment?.status === 'submitted') {
            return 'Enviado';
        }

        if (props.state.assessment?.status === 'reviewed') {
            return 'Resultado disponible';
        }

        return 'Habilitado';
    }

    if (isPending.value) return 'Solicitud en revisión';

    return 'Disponible';
});

function requestDiagnosis(newCycle = false) {
    if (
        sending.value
        || props.state.request_blocked
    ) {
        return;
    }

    requestError.value = '';
    sending.value = true;

    router.post(
        props.endpoints.request,
        { company_id: props.company.id, previous_assessment_id: newCycle ? props.state.assessment?.id : null },
        {
            preserveScroll: true,
            onError: (errors) => { requestError.value = Object.values(errors)[0] ?? 'No se pudo iniciar la evaluación.'; },
            onFinish: () => {
                sending.value = false;
            },
        },
    );
}

onMounted(() => {
    if (
        props.auto_start
        && props.state.needs_initialization
        && !props.state.request_blocked
        && !startedAutomatically.value
    ) {
        startedAutomatically.value = true;
        requestDiagnosis();
    }
});
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Diagnóstico 360" />

        <div class="min-h-full bg-slate-50/60 py-6 dark:bg-slate-950/40">
            <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 sm:px-6 lg:px-8">
                <header class="overflow-hidden rounded-[2rem] border border-slate-200/70 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-950">
                    <div class="grid gap-6 p-6 sm:p-8 lg:grid-cols-[1fr_auto] lg:items-end">
                        <div>
                            <div class="mb-3 inline-flex items-center gap-2 rounded-full border border-red-100 bg-red-50 px-3 py-1 text-xs font-semibold text-red-700 dark:border-red-950 dark:bg-red-950/40 dark:text-red-300">
                                <Sparkles class="h-3.5 w-3.5" />
                                LAUDA 360
                            </div>

                            <h1 class="text-2xl font-black tracking-tight text-slate-950 sm:text-3xl dark:text-white">
                                LAUDA 360 — Diagnóstico y Transformación Digital
                            </h1>

                            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500 sm:text-base dark:text-slate-400">
                                Evalúa la madurez digital de {{ props.company.name }}. Descarga el resultado y decide si quieres continuar hacia una ruta de adopción.
                            </p>
                        </div>

                        <span class="inline-flex h-10 items-center justify-center rounded-xl bg-slate-950 px-4 text-sm font-bold text-white dark:bg-white dark:text-slate-950">
                            {{ stateLabel }}
                        </span>
                    </div>
                </header>

                <section class="grid gap-4 md:grid-cols-3">
                    <article class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-950">
                        <Gift class="h-6 w-6 text-red-600" />
                        <p class="mt-3 text-sm font-black text-slate-950 dark:text-white">
                            Evaluación sin costo
                        </p>
                        <p class="mt-1 text-sm leading-6 text-slate-500">
                            El Diagnóstico LAUDA 360 es completamente gratuito, desde la evaluación inicial hasta la revisión y validación de sus resultados.
                        </p>
                    </article>

                    <article class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-950">
                        <FileText class="h-6 w-6 text-slate-700 dark:text-slate-200" />
                        <p class="mt-3 text-sm font-black text-slate-950 dark:text-white">
                            Informe de Diagnóstico
                        </p>
                        <p class="mt-1 text-sm leading-6 text-slate-500">
                            Consulta tu situación actual y tus prioridades al finalizar la evaluación.
                        </p>
                    </article>

                    <article class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-950">
                        <ShieldCheck class="h-6 w-6 text-emerald-600" />
                        <p class="mt-3 text-sm font-black text-slate-950 dark:text-white">
                            Acceso desde tu empresa
                        </p>
                        <p class="mt-1 text-sm leading-6 text-slate-500">
                            Puedes comenzar y retomar el cuestionario desde tu cuenta.
                        </p>
                    </article>
                </section>

                <p v-if="requestError" role="alert" class="text-sm text-destructive">{{ requestError }}</p>

                <!-- DIAGNOSIS_REQUEST_BLOCKED_NOTICE -->
                <section
                    v-if="props.state.request_blocked"
                    class="rounded-[1.75rem] border border-amber-200 bg-amber-50/70 p-6 dark:border-amber-900/60 dark:bg-amber-950/20"
                >
                    <div class="flex items-start gap-4">
                        <div
                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white text-amber-700 shadow-sm dark:bg-slate-950 dark:text-amber-300"
                        >
                            <ShieldAlert class="h-5 w-5" />
                        </div>

                        <div class="min-w-0 flex-1">
                            <h2
                                class="font-black text-slate-950 dark:text-white"
                            >
                                Nuevas evaluaciones temporalmente bloqueadas
                            </h2>

                            <p
                                class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300"
                            >
                                LAUDA ha deshabilitado temporalmente nuevas
                                solicitudes de Diagnóstico 360 para esta
                                empresa. Tu diagnóstico vigente, si existe,
                                continúa disponible.
                            </p>

                            <p
                                v-if="props.state.request_block_reason"
                                class="mt-3 rounded-xl border border-amber-200/70 bg-white p-3 text-sm text-slate-700 dark:border-amber-900/50 dark:bg-slate-950 dark:text-slate-200"
                            >
                                <span class="font-bold">Motivo:</span>
                                {{ props.state.request_block_reason }}
                            </p>
                        </div>
                    </div>
                </section>

                <section
                    v-if="!props.state.exists || props.state.workflow?.status === 'pending'"
                    class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-950"
                >
                    <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-lg font-black text-slate-950 dark:text-white">
                                Comienza tu evaluación
                            </p>
                            <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500">
                                Tu progreso se guarda al avanzar entre pasos.
                            </p>
                        </div>

                        <button
                            v-if="!props.state.request_blocked"
                            type="button"
                            :disabled="sending"
                            class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-red-600 px-5 text-sm font-bold text-white transition hover:bg-red-700 disabled:opacity-60"
                            @click="requestDiagnosis(props.state.reassessment_pending)"
                        >
                            {{ sending ? 'Registrando…' : 'Comenzar diagnóstico' }}
                            <ArrowRight class="h-4 w-4" />
                        </button>
                    </div>
                </section>

                <section
                    v-if="isPending && props.state.workflow?.status !== 'pending'"
                    class="rounded-[1.75rem] border border-amber-200 bg-amber-50/70 p-6 dark:border-amber-900/60 dark:bg-amber-950/20"
                >
                    <div class="flex items-start gap-4">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white text-amber-700 shadow-sm dark:bg-slate-950 dark:text-amber-300">
                            <Hourglass class="h-5 w-5" />
                        </div>

                        <div class="min-w-0 flex-1">
                            <h2 class="font-black text-slate-950 dark:text-white">
                                Solicitud en revisión
                            </h2>
                            <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">
                                <template v-if="props.state.reassessment_pending">
                                    Tu evaluación actual continúa activa mientras se revisa la incidencia del nuevo ciclo.
                                </template>
                                <template v-else>
                                    Puedes consultar el estado de esta incidencia con el equipo de LAUDA.
                                </template>
                            </p>
                        </div>
                    </div>
                </section>

                <section
                    v-if="isActive"
                    class="rounded-[1.75rem] border border-emerald-200 bg-emerald-50/60 p-6 dark:border-emerald-900/60 dark:bg-emerald-950/20"
                >
                    <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex items-start gap-4">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white text-emerald-700 shadow-sm dark:bg-slate-950 dark:text-emerald-300">
                                <CheckCircle2 class="h-5 w-5" />
                            </div>

                            <div>
                                <h2 class="font-black text-slate-950 dark:text-white">
                                    {{ props.state.assessment?.published_at ? 'Diagnóstico publicado' : 'Diagnóstico en curso' }}
                                </h2>
                                <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">
                                    <span v-if="props.state.historical">Evaluación histórica vinculada a esta empresa.</span>
                                    Abre el diagnóstico de tu empresa para consultar su progreso o resultado.
                                </p>
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-col gap-2 sm:flex-row">
                            <button
                                v-if="props.state.can_request_new"
                                type="button"
                                :disabled="sending"
                                class="inline-flex h-11 items-center justify-center rounded-xl border border-slate-300 px-5 text-sm font-bold text-slate-800 transition hover:bg-white disabled:opacity-60 dark:border-slate-700 dark:text-slate-100 dark:hover:bg-slate-900"
                                @click="requestDiagnosis(true)"
                            >
                                {{ sending ? 'Registrando…' : 'Iniciar nueva evaluación' }}
                            </button>

                            <a
                                v-if="props.state.working_assessment"
                                :href="props.state.working_assessment.url"
                                class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-red-600 px-5 text-sm font-bold text-white transition hover:bg-red-700"
                            >
                                Continuar nueva evaluación
                                <ArrowRight class="h-4 w-4" />
                            </a>

                            <a
                                :href="props.state.assessment!.url"
                                class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-slate-950 px-5 text-sm font-bold text-white transition hover:bg-slate-800 dark:bg-white dark:text-slate-950"
                            >
                                {{
                                    props.state.assessment?.published_at
                                        ? 'Ver diagnóstico actual'
                                        : 'Abrir diagnóstico'
                                }}
                                <ArrowRight class="h-4 w-4" />
                            </a>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-950">
                    <p class="font-black text-slate-950 dark:text-white">
                        Tu empresa conserva un perfil centralizado
                    </p>

                    <p class="mt-2 text-sm leading-6 text-slate-500">
                        La implementación del Ecosistema LAUDA es una etapa posterior e independiente,
                        con costo según los servicios y la modalidad Guiado, Asistido o Gestionado.
                        La recomendación del diagnóstico no implica contratación ni autoriza ejecución.
                    </p>

                    <div class="mt-4 flex flex-wrap gap-3">
                        <a
                            :href="props.endpoints.company"
                            class="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 px-4 text-sm font-bold dark:border-slate-800"
                        >
                            <Building2 class="h-4 w-4" />
                            Perfil de Empresa
                        </a>
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
