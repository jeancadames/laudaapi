<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard, type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { SUPPORT_PATH } from '@/lib/portalApps';
import { plainError } from '@/lib/portalErrors';
import { formatDay } from '@/lib/portalFormat';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    company: { id: number; name: string; currency: string; timezone: string };
    ticket: {
        id: number;
        number: string;
        subject: string;
        status: string;
        priority: string;
        channel: string;
        created_at?: string;
        last_reply_at?: string;
    };
    messages: Array<{
        id: number;
        user_id?: number | null;
        is_staff: boolean;
        body: string;
        created_at?: string;
    }>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Soporte', href: SUPPORT_PATH },
    {
        title: props.ticket.subject,
        href: `${SUPPORT_PATH}/tickets/${props.ticket.id}`,
    },
];

const form = useForm({ body: '' });
const isSaving = computed(() => form.processing);

function send() {
    form.post(`${SUPPORT_PATH}/tickets/${props.ticket.id}/messages`, {
        preserveScroll: true,
        // Sin esto el texto enviado se queda en el cuadro y se puede mandar dos veces.
        onSuccess: () => form.reset(),
    });
}

/** «Abierta» y «pendiente» son lo mismo para quien escribe: espera respuesta. */
const status = (st: string) =>
    ({
        answered: 'Respondida',
        closed: 'Cerrada',
    })[st] ?? 'Esperando respuesta';
const statusTone = (st: string): PanelTone =>
    st === 'answered' ? 'good' : st === 'closed' ? 'neutral' : 'waiting';
const closed = computed(() => props.ticket.status === 'closed');
</script>

<template>
    <Head :title="props.ticket.subject" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="`Solicitud ${props.ticket.number}`"
            :title="props.ticket.subject"
            :description="
                props.ticket.created_at
                    ? `Enviada el ${formatDay(props.ticket.created_at)}`
                    : null
            "
            width="narrow"
            :back="{ href: SUPPORT_PATH, label: 'Volver a soporte' }"
        >
            <template #actions>
                <StatusPill :tone="statusTone(props.ticket.status)">
                    {{ status(props.ticket.status) }}
                </StatusPill>
            </template>

            <ol class="space-y-3" aria-label="Conversación">
                <li
                    v-for="m in props.messages"
                    :key="m.id"
                    class="max-w-[90%] rounded-2xl border px-4 py-3.5 shadow-sm"
                    :class="
                        m.is_staff
                            ? 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950'
                            : 'ml-auto border-slate-900 bg-slate-900 text-white dark:border-slate-700 dark:bg-slate-800'
                    "
                >
                    <p
                        class="mb-1 text-[13px] font-semibold"
                        :class="
                            m.is_staff
                                ? 'text-slate-600 dark:text-slate-400'
                                : 'text-white/70'
                        "
                    >
                        {{ m.is_staff ? 'Soporte LAUDA' : 'Tú' }}
                        <template v-if="m.created_at">
                            · {{ formatDay(m.created_at) }}</template
                        >
                    </p>
                    <p class="text-[15px] leading-7 whitespace-pre-wrap">
                        {{ m.body }}
                    </p>
                </li>
            </ol>

            <form
                v-if="!closed"
                :class="[panelCard, 'panel-form space-y-4 p-5']"
                @submit.prevent="send"
            >
                <label>
                    Tu respuesta
                    <textarea v-model="form.body" rows="4"></textarea>
                </label>
                <p v-if="form.errors.body" class="field-error">
                    {{ plainError(form.errors.body) }}
                </p>
                <button
                    type="submit"
                    :disabled="isSaving || !form.body.trim()"
                    :class="panelButton.dark"
                >
                    {{ isSaving ? 'Enviando…' : 'Enviar' }}
                </button>
            </form>
            <p
                v-else
                class="rounded-2xl border border-dashed border-slate-300 p-5 text-center text-[15px] leading-6 text-slate-700 dark:border-slate-700 dark:text-slate-300"
            >
                Esta solicitud está cerrada. Si necesitas algo más, escribe una
                nueva desde Soporte.
            </p>
        </PortalPage>
    </AppLayout>
</template>
