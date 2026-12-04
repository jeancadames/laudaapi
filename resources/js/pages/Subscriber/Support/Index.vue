<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ChevronDown, LifeBuoy, MessageSquare } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FilterPills from '@/components/panel/FilterPills.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard, type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import { useToast } from '@/components/ui/toast/use-toast';
import AppLayout from '@/layouts/AppLayout.vue';
import { SUPPORT_PATH } from '@/lib/portalApps';
import { plainError } from '@/lib/portalErrors';
import { formatDay } from '@/lib/portalFormat';
import type { BreadcrumbItem } from '@/types';

const { toast } = useToast();

/**
 * Tipos
 */
type TicketStatus = 'open' | 'pending' | 'answered' | 'closed';
type TicketPriority = 'low' | 'normal' | 'high' | 'urgent';

type SupportTicket = {
    id: number;
    subject: string;
    status: TicketStatus;
    priority?: TicketPriority | null;
    last_reply_at?: string | null;
    created_at?: string | null;
};

type FaqItem = {
    id: number;
    question: string;
    answer: string;
    category?: { title?: string | null } | null;
    // útil si luego quieres destacar
    featured?: boolean;
};

const props = defineProps<{
    company?: { id: number; name: string } | null;
    /** Laravel la envía como `faq` (SubscriberSupportController). */
    faq: FaqItem[];
    tickets: SupportTicket[];
}>();

/**
 * Breadcrumbs
 */

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Soporte', href: SUPPORT_PATH },
];

/**
 * Estados en palabras del cliente. «Abierta» y «pendiente» significan lo
 * mismo para quien escribe: todavía espera la respuesta de LAUDA.
 */
type TicketGroup = 'waiting' | 'answered' | 'closed';

function groupOf(st: TicketStatus): TicketGroup {
    if (st === 'answered') return 'answered';
    if (st === 'closed') return 'closed';
    return 'waiting';
}

const GROUP_LABEL: Record<TicketGroup, string> = {
    waiting: 'Esperando respuesta',
    answered: 'Respondida',
    closed: 'Cerrada',
};

/** Ámbar = espera respuesta de soporte · verde = respondida · gris = cerrada. */
const GROUP_TONE: Record<TicketGroup, PanelTone> = {
    waiting: 'waiting',
    answered: 'good',
    closed: 'neutral',
};

/**
 * Filtros: todo se filtra aquí mismo, sin recargar la página.
 */
const q = ref('');
const status = ref<TicketGroup | 'all'>('all');

const allTickets = computed(() => props.tickets ?? []);

const statusOptions = computed(() => {
    const count = (group: TicketGroup) =>
        allTickets.value.filter((t) => groupOf(t.status) === group).length;

    return [
        {
            value: 'all' as const,
            label: 'Todas',
            count: allTickets.value.length,
        },
        {
            value: 'waiting' as const,
            label: 'Esperando respuesta',
            count: count('waiting'),
        },
        {
            value: 'answered' as const,
            label: 'Respondidas',
            count: count('answered'),
        },
        { value: 'closed' as const, label: 'Cerradas', count: count('closed') },
    ];
});

const searching = computed(() => !!q.value.trim());

const filteredFaqs = computed(() => {
    const term = q.value.trim().toLowerCase();
    if (!term) return props.faq ?? [];
    return (props.faq ?? []).filter((f) => {
        const hay =
            `${f.question} ${f.answer} ${f.category?.title ?? ''}`.toLowerCase();
        return hay.includes(term);
    });
});

const filteredTickets = computed(() => {
    const term = q.value.trim().toLowerCase();
    return allTickets.value.filter((t) => {
        const matchesStatus =
            status.value === 'all' || groupOf(t.status) === status.value;
        const matchesQ = !term || t.subject.toLowerCase().includes(term);
        return matchesStatus && matchesQ;
    });
});

/**
 * Nueva solicitud
 */
const showNew = ref(false);

const form = useForm({
    subject: '',
    priority: 'normal' as TicketPriority,
    message: '',
});

const isSaving = computed(() => form.processing);

function createTicket() {
    if (!form.subject.trim() || !form.message.trim()) {
        toast({
            title: 'Faltan datos',
            description: 'Escribe el asunto y el mensaje.',
            variant: 'destructive',
        });
        return;
    }

    form.post(`${SUPPORT_PATH}/tickets`, {
        preserveScroll: true,
        onSuccess: () => {
            showNew.value = false;
            form.reset();
        },
    });
}
</script>

<template>
    <Head title="Soporte" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.company?.name ?? null"
            title="Soporte"
            description="Busca una respuesta rápida o escríbenos. Te respondemos aquí mismo."
        >
            <template v-if="!showNew" #actions>
                <button
                    type="button"
                    :class="panelButton.dark"
                    @click="showNew = true"
                >
                    <MessageSquare class="size-4" aria-hidden="true" />
                    Escribir a soporte
                </button>
            </template>

            <form
                v-if="showNew"
                aria-labelledby="new-ticket-title"
                :class="[panelCard, 'panel-form space-y-5 p-5 sm:p-6']"
                @submit.prevent="createTicket"
            >
                <div>
                    <h2
                        id="new-ticket-title"
                        class="text-lg font-semibold text-slate-950 dark:text-white"
                    >
                        Escribir a soporte
                    </h2>
                    <p class="hint mt-1">
                        Cuéntanos qué necesitas. Te respondemos en esta misma
                        página.
                    </p>
                </div>
                <div>
                    <label>
                        Asunto
                        <input
                            v-model="form.subject"
                            type="text"
                            placeholder="Ej. No puedo abrir una aplicación"
                        />
                    </label>
                    <p v-if="form.errors.subject" class="field-error">
                        {{ plainError(form.errors.subject) }}
                    </p>
                </div>
                <div>
                    <label>
                        Mensaje
                        <textarea
                            v-model="form.message"
                            rows="5"
                            placeholder="Cuéntanos qué pasó y qué esperabas que pasara."
                        ></textarea>
                    </label>
                    <p v-if="form.errors.message" class="field-error">
                        {{ plainError(form.errors.message) }}
                    </p>
                </div>
                <div class="sm:max-w-xs">
                    <label>
                        ¿Qué tan urgente es?
                        <select v-model="form.priority">
                            <option value="low">Puede esperar</option>
                            <option value="normal">Normal</option>
                            <option value="high">Me afecta el trabajo</option>
                            <option value="urgent">No puedo trabajar</option>
                        </select>
                    </label>
                    <p v-if="form.errors.priority" class="field-error">
                        {{ plainError(form.errors.priority) }}
                    </p>
                </div>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <button
                        type="submit"
                        :disabled="isSaving"
                        :class="panelButton.dark"
                    >
                        {{ isSaving ? 'Enviando…' : 'Enviar' }}
                    </button>
                    <button
                        type="button"
                        :disabled="isSaving"
                        :class="panelButton.secondary"
                        @click="showNew = false"
                    >
                        Cancelar
                    </button>
                </div>
            </form>

            <label
                v-if="allTickets.length || (props.faq ?? []).length"
                class="panel-form block max-w-xl"
            >
                <span class="sr-only">Buscar en preguntas y solicitudes</span>
                <input
                    v-model="q"
                    type="search"
                    class="!mt-0 !min-h-12 !px-4 !text-base"
                    placeholder="Buscar en tus solicitudes y en las preguntas frecuentes"
                />
            </label>

            <PortalSection
                heading-id="tickets-title"
                title="Tus solicitudes"
                :count="allTickets.length"
            >
                <FilterPills
                    v-if="allTickets.length > 1"
                    v-model="status"
                    label="Filtrar por estado"
                    :options="statusOptions"
                />
                <EmptyState
                    v-if="filteredTickets.length === 0"
                    :icon="LifeBuoy"
                    :title="
                        allTickets.length
                            ? 'No hay solicitudes así'
                            : 'Todavía no nos has escrito'
                    "
                    :text="
                        allTickets.length
                            ? 'Prueba con otro estado o cambia la búsqueda.'
                            : 'Si necesitas ayuda, pulsa «Escribir a soporte».'
                    "
                />
                <DataList v-else>
                    <DataRow
                        v-for="t in filteredTickets"
                        :key="t.id"
                        :href="`${SUPPORT_PATH}/tickets/${t.id}`"
                    >
                        <template #title>{{ t.subject }}</template>
                        <template #meta>
                            <template v-if="t.last_reply_at">
                                Último mensaje el
                                {{ formatDay(t.last_reply_at) }}
                            </template>
                            <template v-else-if="t.created_at">
                                Enviada el {{ formatDay(t.created_at) }}
                            </template>
                            <template
                                v-if="
                                    t.priority === 'high' ||
                                    t.priority === 'urgent'
                                "
                            >
                                ·
                                {{
                                    t.priority === 'urgent'
                                        ? 'Urgente'
                                        : 'Afecta el trabajo'
                                }}
                            </template>
                        </template>
                        <template #aside>
                            <StatusPill :tone="GROUP_TONE[groupOf(t.status)]">
                                {{ GROUP_LABEL[groupOf(t.status)] }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>
            </PortalSection>

            <PortalSection
                v-if="(props.faq ?? []).length"
                heading-id="faq-title"
                title="Preguntas frecuentes"
                :count="searching ? filteredFaqs.length : null"
            >
                <EmptyState
                    v-if="filteredFaqs.length === 0"
                    :icon="LifeBuoy"
                    title="No encontramos preguntas con esa búsqueda"
                    text="Escríbenos y te ayudamos."
                />
                <div
                    v-else
                    :class="[
                        panelCard,
                        'divide-y divide-slate-200/80 dark:divide-slate-800',
                    ]"
                >
                    <details
                        v-for="f in filteredFaqs"
                        :key="f.id"
                        class="group"
                    >
                        <summary
                            class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-base font-semibold text-slate-950 hover:bg-slate-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-slate-500 sm:px-5 dark:text-white dark:hover:bg-slate-900 [&::-webkit-details-marker]:hidden"
                        >
                            {{ f.question }}
                            <ChevronDown
                                class="size-5 shrink-0 text-slate-500 transition-transform group-open:rotate-180"
                                aria-hidden="true"
                            />
                        </summary>
                        <p
                            class="px-4 pb-4 text-[15px] leading-7 whitespace-pre-wrap text-slate-700 sm:px-5 dark:text-slate-300"
                        >
                            {{ f.answer }}
                        </p>
                    </details>
                </div>
            </PortalSection>
        </PortalPage>
    </AppLayout>
</template>
