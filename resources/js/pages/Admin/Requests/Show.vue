<script setup lang="ts">
/**
 * Detalle de una solicitud de activación (administración): en qué va, cómo
 * contactar a la persona, qué pidió y qué se puede hacer con ella (enviarle
 * un recordatorio o descartarla, según su estado).
 */
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FactList, { type Fact } from '@/components/panel/FactList.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    activationLabel,
    activationLink,
    activationMeaning,
    activationTone,
    type ActivationStatus,
} from '@/lib/activationRequests';
import { adminDateTime, endSentence } from '@/lib/adminLabels';
import { dashboard } from '@/routes';
import requests from '@/routes/admin/requests';
import { type BreadcrumbItem } from '@/types';

type ActivationRequest = {
    id: number;
    contact_request_id: number | null;
    user_id: number | null;
    name: string;
    company: string;
    role: string | null;
    email: string;
    phone: string | null;
    topic: string;
    other_topic: string | null;
    system: string | null;
    volume: string | null;
    message: string | null;
    terms: boolean;
    status: ActivationStatus;
    trial_starts_at: string | null;
    trial_ends_at: string | null;
    trial_days: number;
    metadata: Record<string, unknown> | null;
    created_at?: string;
};

const props = defineProps<{
    request: ActivationRequest;
}>();

const page = usePage();

/** Vuelve a la lista con el mismo filtro, búsqueda y página. */
const backUrl = computed(() => {
    const q = page.url.split('?')[1];
    const base = requests.index().url;

    return q ? `${base}?${q}` : base;
});

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Solicitudes de activación', href: backUrl.value },
    { title: props.request.name, href: page.url },
]);

const link = computed(() => activationLink(props.request.metadata));
const linkExpired = computed(
    () => props.request.status === 'pending' && link.value.expired,
);

const contact = computed<Fact[]>(() => [
    {
        label: 'Correo',
        value: props.request.email,
        href: `mailto:${props.request.email}`,
    },
    {
        label: 'Teléfono',
        value: props.request.phone,
        href: props.request.phone
            ? `tel:${props.request.phone.trim().replace(/[^\d+]/g, '')}`
            : null,
    },
    { label: 'Empresa', value: props.request.company },
    { label: 'Cargo', value: props.request.role },
]);

const asked = computed<Fact[]>(() => [
    { label: 'Le interesa', value: props.request.topic },
    { label: 'Otro interés', value: props.request.other_topic },
    { label: 'Sistema que usa hoy', value: props.request.system },
    { label: 'Volumen', value: props.request.volume },
    {
        label: 'Aceptó los términos',
        value: props.request.terms ? 'Sí' : 'No',
    },
    {
        label: 'Pidió la activación',
        value: props.request.created_at
            ? adminDateTime(props.request.created_at)
            : null,
    },
]);

const linkFacts = computed<Fact[]>(() => [
    {
        label: 'Se envió',
        value: link.value.sentAt ? adminDateTime(link.value.sentAt) : null,
    },
    {
        // Ya usado, el plazo del enlace solo es un dato; pendiente, es lo que importa.
        label:
            props.request.status !== 'pending'
                ? 'Era válido hasta'
                : link.value.expired
                  ? 'Venció'
                  : 'Vence',
        value: link.value.expiresAt
            ? adminDateTime(link.value.expiresAt)
            : null,
    },
    {
        label: 'Veces que se ha enviado',
        value: link.value.sendCount || null,
    },
]);

const trial = computed<Fact[]>(() =>
    props.request.trial_starts_at || props.request.trial_ends_at
        ? [
              {
                  label: 'Duración',
                  value: props.request.trial_days
                      ? `${props.request.trial_days} días`
                      : null,
              },
              {
                  label: 'Empezó',
                  value: props.request.trial_starts_at
                      ? adminDateTime(props.request.trial_starts_at)
                      : null,
              },
              {
                  label: 'Termina',
                  value: props.request.trial_ends_at
                      ? adminDateTime(props.request.trial_ends_at)
                      : null,
              },
          ]
        : [],
);

/** Lo que el servidor guarda además de lo que ya se muestra arriba. */
const SHOWN_META = [
    'activation_email_sent_at',
    'activation_email_expires_at',
    'activation_email_send_count',
    'reminder_sent_at',
    'reminder_count',
];
const technical = computed<Fact[]>(() =>
    Object.entries(props.request.metadata ?? {})
        .filter(([key]) => !SHOWN_META.includes(key))
        .map(([key, value]) => ({
            label: key,
            value:
                value !== null && typeof value === 'object'
                    ? JSON.stringify(value)
                    : String(value ?? ''),
            code: true,
        })),
);

// ----- Qué se puede hacer -----

/** El servidor solo recuerda a quien ya usó el enlace, y no más de una vez cada 12 horas. */
const canRemind = computed(() => props.request.status === 'accepted');
/** No se descarta a quien ya está en prueba o ya es cliente. */
const canDiscard = computed(
    () =>
        !['trialing', 'converted', 'discarded'].includes(props.request.status),
);

const lastReminder = computed(() => {
    const value = props.request.metadata?.reminder_sent_at;

    return typeof value === 'string' && value ? value : null;
});
const remindedRecently = computed(() => {
    if (!lastReminder.value) return false;
    const time = new Date(lastReminder.value).getTime();

    return !Number.isNaN(time) && Date.now() - time < 12 * 60 * 60 * 1000;
});

const busy = ref<'remind' | 'discard' | null>(null);
const confirmingDiscard = ref(false);

function send(action: 'remind' | 'discard') {
    if (busy.value) return;
    busy.value = action;

    router.post(
        `/admin/activations/${props.request.id}/${action}`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = null;
                confirmingDiscard.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="`Solicitud de ${props.request.name}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.request.company || 'Solicitud de activación'"
            :title="props.request.name"
            :description="activationMeaning(props.request.status)"
            :back="{ href: backUrl, label: 'Solicitudes de activación' }"
        >
            <template #actions>
                <StatusPill v-if="linkExpired" tone="bad">
                    Enlace vencido
                </StatusPill>
                <StatusPill :tone="activationTone(props.request.status)">
                    {{ activationLabel(props.request.status) }}
                </StatusPill>
            </template>

            <div class="grid max-w-3xl gap-5">
                <section
                    v-if="canRemind || canDiscard"
                    aria-labelledby="request-actions"
                    :class="[panelCard, 'space-y-4 p-5']"
                >
                    <h2
                        id="request-actions"
                        class="text-base font-semibold text-slate-950 dark:text-white"
                    >
                        Qué puedes hacer
                    </h2>

                    <p
                        v-if="linkExpired"
                        class="text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                    >
                        El enlace que se le envió ya venció y no lo usó. Con el
                        enlace vencido no puede activar su cuenta.
                    </p>

                    <div v-if="canRemind" class="space-y-2">
                        <p
                            class="text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                        >
                            <template v-if="remindedRecently && lastReminder">
                                Ya se le envió un recordatorio el
                                {{
                                    endSentence(adminDateTime(lastReminder))
                                }}
                                Se puede enviar otro 12 horas después.
                            </template>
                            <template v-else>
                                Envíale un correo de recordatorio a
                                {{ props.request.email }}.
                            </template>
                        </p>
                        <button
                            type="button"
                            :class="panelButton.dark"
                            :disabled="busy !== null || remindedRecently"
                            @click="send('remind')"
                        >
                            {{
                                busy === 'remind'
                                    ? 'Enviando…'
                                    : 'Enviar recordatorio'
                            }}
                        </button>
                    </div>

                    <div
                        v-if="canDiscard"
                        :class="
                            canRemind
                                ? 'border-t border-slate-200/80 pt-4 dark:border-slate-800'
                                : ''
                        "
                    >
                        <button
                            v-if="!confirmingDiscard"
                            type="button"
                            :class="panelButton.secondary"
                            :disabled="busy !== null"
                            @click="confirmingDiscard = true"
                        >
                            Descartar solicitud
                        </button>
                        <div v-else role="alert" class="space-y-3">
                            <p
                                class="text-[15px] leading-6 font-medium text-slate-950 dark:text-white"
                            >
                                ¿Descartar la solicitud de
                                {{ props.request.name }}? Quedará marcada como
                                descartada.
                            </p>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <button
                                    type="button"
                                    :class="panelButton.primary"
                                    :disabled="busy !== null"
                                    @click="send('discard')"
                                >
                                    {{
                                        busy === 'discard'
                                            ? 'Descartando…'
                                            : 'Sí, descartar'
                                    }}
                                </button>
                                <button
                                    type="button"
                                    :class="panelButton.secondary"
                                    :disabled="busy !== null"
                                    @click="confirmingDiscard = false"
                                >
                                    No, dejarla
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <FactList title="Cómo contactarle" :facts="contact" />
                <FactList title="Lo que pidió" :facts="asked" />

                <PortalSection
                    v-if="props.request.message"
                    heading-id="request-message"
                    title="Su mensaje"
                >
                    <p
                        :class="[
                            panelCard,
                            'p-5 text-[15px] leading-7 break-words whitespace-pre-wrap text-slate-900 dark:text-slate-100',
                        ]"
                    >
                        {{ props.request.message }}
                    </p>
                </PortalSection>

                <FactList title="Enlace de activación" :facts="linkFacts" />
                <FactList title="Periodo de prueba" :facts="trial" />

                <details v-if="technical.length" class="group">
                    <summary
                        class="inline-flex min-h-11 cursor-pointer items-center rounded-md text-[15px] font-semibold text-slate-700 underline decoration-slate-400 underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:text-slate-300"
                    >
                        Datos técnicos de la solicitud
                    </summary>
                    <FactList class="mt-3" :facts="technical" />
                </details>
            </div>
        </PortalPage>
    </AppLayout>
</template>
