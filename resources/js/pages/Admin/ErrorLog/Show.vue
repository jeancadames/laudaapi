<script setup lang="ts">
/**
 * Detalle de un error (administración): el mensaje, dónde pasó, a quién y
 * cuándo. Lo que solo sirve a quien programa (contexto y rastro) queda
 * plegado al final.
 */
import { Head, usePage } from '@inertiajs/vue3';
import { Check, Copy } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import FactList, { type Fact } from '@/components/panel/FactList.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminDateTime, endSentence } from '@/lib/adminLabels';
import { errorLevelLabel, errorLevelTone } from '@/lib/errorLevels';
import { dashboard } from '@/routes';
import errorlog from '@/routes/admin/errorlog';
import { type BreadcrumbItem } from '@/types';

type ErrorLog = {
    id: number;
    level: string;
    type: string | null;
    fingerprint: string;
    message: string;
    file: string | null;
    line: number | null;
    code: string | null;
    trace: string | null;
    method: string | null;
    url: string | null;
    route: string | null;
    request_id: string | null;
    status_code: number | null;
    user_id: number | null;
    ip: string | null;
    user_agent: string | null;
    context: Record<string, unknown> | null;
    tags: string[] | null;
    occurrences: number;
    first_seen_at: string;
    last_seen_at: string;
    user?: { id: number; name: string; email: string } | null;
};

const props = defineProps<{
    log: ErrorLog;
}>();

const page = usePage();

/** Vuelve a la lista con los mismos filtros y página. */
const backUrl = computed(() => {
    const q = page.url.split('?')[1];
    const base = errorlog.index().url;

    return q ? `${base}?${q}` : base;
});

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Registro de errores', href: backUrl.value },
    { title: `Error n.º ${props.log.id}`, href: page.url },
]);

const description = computed(() =>
    props.log.occurrences > 1
        ? `Ha pasado ${props.log.occurrences} veces. La última, el ${endSentence(adminDateTime(props.log.last_seen_at))}`
        : `Pasó una vez, el ${endSentence(adminDateTime(props.log.last_seen_at || props.log.first_seen_at))}`,
);

const where = computed<Fact[]>(() => [
    {
        label: 'Pantalla',
        value: [props.log.method, props.log.url].filter(Boolean).join(' '),
        code: true,
    },
    { label: 'Ruta', value: props.log.route, code: true },
    { label: 'Respuesta del servidor', value: props.log.status_code },
    {
        label: 'Archivo',
        value: props.log.file
            ? `${props.log.file}${props.log.line ? `:${props.log.line}` : ''}`
            : null,
        code: true,
    },
    { label: 'Tipo de error', value: props.log.type, code: true },
    {
        label: 'Código',
        value: props.log.code && props.log.code !== '0' ? props.log.code : null,
        code: true,
    },
]);

const who = computed<Fact[]>(() => [
    {
        label: 'Usuario',
        value: props.log.user
            ? `${props.log.user.name} (${props.log.user.email})`
            : props.log.user_id
              ? `Usuario ${props.log.user_id}`
              : 'Sin usuario identificado',
    },
    { label: 'Dirección IP', value: props.log.ip, code: true },
    { label: 'Navegador', value: props.log.user_agent, code: true },
]);

const when = computed<Fact[]>(() => [
    { label: 'Primera vez', value: adminDateTime(props.log.first_seen_at) },
    { label: 'Última vez', value: adminDateTime(props.log.last_seen_at) },
    { label: 'Veces', value: props.log.occurrences },
]);

const support = computed<Fact[]>(() => [
    { label: 'Identificador', value: props.log.fingerprint, code: true },
    { label: 'Petición', value: props.log.request_id, code: true },
    { label: 'Etiquetas', value: (props.log.tags ?? []).join(', ') },
]);

const contextText = computed(() => {
    if (!props.log.context || !Object.keys(props.log.context).length) return '';
    try {
        return JSON.stringify(props.log.context, null, 2);
    } catch {
        return String(props.log.context);
    }
});

const copied = ref(false);
let copiedTimer: number | null = null;

/** Copia el identificador para pasárselo a quien revise el error. */
async function copyFingerprint() {
    try {
        await navigator.clipboard.writeText(props.log.fingerprint);
        copied.value = true;
        if (copiedTimer) window.clearTimeout(copiedTimer);
        copiedTimer = window.setTimeout(() => (copied.value = false), 2500);
    } catch {
        copied.value = false;
    }
}

const foldable =
    'inline-flex min-h-11 cursor-pointer items-center rounded-md text-[15px] font-semibold text-slate-700 underline decoration-slate-400 underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:text-slate-300';
const codeBlock = [
    panelCard,
    'mt-3 max-h-[28rem] overflow-auto p-4 font-mono text-[13px] leading-6 whitespace-pre text-slate-900 dark:text-slate-100',
];
</script>

<template>
    <Head :title="`Error n.º ${props.log.id}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            eyebrow="Registro de errores"
            :title="`Error n.º ${props.log.id}`"
            :description="description"
            :back="{ href: backUrl, label: 'Registro de errores' }"
        >
            <template #actions>
                <StatusPill :tone="errorLevelTone(props.log.level)">
                    {{ errorLevelLabel(props.log.level) }}
                </StatusPill>
                <button
                    type="button"
                    :class="panelButton.secondary"
                    @click="copyFingerprint"
                >
                    <component
                        :is="copied ? Check : Copy"
                        class="size-4"
                        aria-hidden="true"
                    />
                    <span aria-live="polite">
                        {{ copied ? 'Copiado' : 'Copiar identificador' }}
                    </span>
                </button>
            </template>

            <div class="grid max-w-3xl min-w-0 gap-5">
                <PortalSection heading-id="error-message" title="Mensaje">
                    <p
                        :class="[
                            panelCard,
                            'p-5 text-[15px] leading-7 font-medium break-words whitespace-pre-wrap text-slate-950 dark:text-white',
                        ]"
                    >
                        {{ props.log.message }}
                    </p>
                </PortalSection>

                <FactList title="Dónde pasó" :facts="where" />
                <FactList title="A quién le pasó" :facts="who" />
                <FactList title="Cuándo" :facts="when" />
                <FactList title="Para soporte técnico" :facts="support" />

                <details v-if="contextText" class="min-w-0">
                    <summary :class="foldable">Contexto del error</summary>
                    <pre :class="codeBlock" tabindex="0">{{ contextText }}</pre>
                </details>

                <details v-if="props.log.trace" class="min-w-0">
                    <summary :class="foldable">
                        Rastro del error (para quien programa)
                    </summary>
                    <pre :class="codeBlock" tabindex="0">{{
                        props.log.trace
                    }}</pre>
                </details>
            </div>
        </PortalPage>
    </AppLayout>
</template>
