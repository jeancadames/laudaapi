<script setup lang="ts">
/**
 * Detalle de una solicitud de contacto (administración): primero el mensaje,
 * después cómo responderle y lo demás que contó en el formulario.
 */
import { Head, router, usePage } from '@inertiajs/vue3';
import { Check } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import FactList, { type Fact } from '@/components/panel/FactList.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminDateTime, endSentence } from '@/lib/adminLabels';
import { dashboard } from '@/routes';
import contacts from '@/routes/admin/contacts';
import { type BreadcrumbItem } from '@/types';

type ContactRequest = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    company: string | null;
    topic: string | null;
    message: string | null;
    terms: boolean;
    metadata: Record<string, unknown> | null;
    read_at: string | null;
    created_at?: string;
};

const props = defineProps<{ contact: ContactRequest }>();

const page = usePage();

/** Vuelve a la lista con el mismo filtro, búsqueda y página. */
const backUrl = computed(() => {
    const q = page.url.split('?')[1];
    const base = contacts.index().url;

    return q ? `${base}?${q}` : base;
});

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Solicitudes de contacto', href: backUrl.value },
    { title: props.contact.name, href: page.url },
]);

const description = computed(() => {
    const wrote = props.contact.created_at
        ? `Escribió el ${endSentence(adminDateTime(props.contact.created_at))}`
        : '';
    const read = props.contact.read_at
        ? ` Se marcó como leída el ${endSentence(adminDateTime(props.contact.read_at))}`
        : '';

    return `${wrote}${read}`.trim() || null;
});

const reach = computed<Fact[]>(() => [
    {
        label: 'Correo',
        value: props.contact.email,
        href: `mailto:${props.contact.email}`,
    },
    {
        label: 'Teléfono',
        value: props.contact.phone,
        href: props.contact.phone
            ? `tel:${props.contact.phone.trim().replace(/[^\d+]/g, '')}`
            : null,
    },
    { label: 'Empresa', value: props.contact.company },
    { label: 'Asunto', value: props.contact.topic },
    {
        label: 'Aceptó los términos',
        value: props.contact.terms ? 'Sí' : 'No',
    },
]);

/** Lo que el formulario guarda aparte, con el nombre que entiende una persona. */
const META_LABELS: Record<string, string> = {
    rnc: 'RNC',
    company_size: 'Tamaño de la empresa',
    main_challenge: 'Su principal reto',
    assistance_level: 'Acompañamiento que busca',
};

const asText = (value: unknown) =>
    value !== null && typeof value === 'object'
        ? JSON.stringify(value)
        : String(value ?? '');

const extra = computed<Fact[]>(() =>
    Object.entries(props.contact.metadata ?? {})
        .filter(([key]) => key in META_LABELS)
        .map(([key, value]) => ({
            label: META_LABELS[key],
            value: asText(value),
        })),
);

const technical = computed<Fact[]>(() =>
    Object.entries(props.contact.metadata ?? {})
        .filter(([key]) => !(key in META_LABELS))
        .map(([key, value]) => ({
            label: key,
            value: asText(value),
            code: true,
        })),
);

const isMarking = ref(false);

function markAsRead() {
    if (isMarking.value) return;
    isMarking.value = true;

    // El servidor responde con `back()`: la pantalla se recarga ya como leída.
    router.post(
        `/admin/contacts/${props.contact.id}/read`,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (isMarking.value = false),
        },
    );
}
</script>

<template>
    <Head :title="`Contacto de ${props.contact.name}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.contact.company || 'Solicitud de contacto'"
            :title="props.contact.name"
            :description="description"
            :back="{ href: backUrl, label: 'Solicitudes de contacto' }"
        >
            <template #actions>
                <StatusPill
                    :tone="props.contact.read_at ? 'neutral' : 'waiting'"
                >
                    {{ props.contact.read_at ? 'Leída' : 'Sin leer' }}
                </StatusPill>
                <button
                    v-if="!props.contact.read_at"
                    type="button"
                    :class="panelButton.dark"
                    :disabled="isMarking"
                    @click="markAsRead"
                >
                    <Check class="size-4" aria-hidden="true" />
                    {{ isMarking ? 'Marcando…' : 'Marcar como leída' }}
                </button>
            </template>

            <div class="grid max-w-3xl gap-5">
                <PortalSection heading-id="contact-message" title="Su mensaje">
                    <p
                        :class="[
                            panelCard,
                            'p-5 text-[15px] leading-7 break-words whitespace-pre-wrap text-slate-900 dark:text-slate-100',
                        ]"
                    >
                        {{
                            props.contact.message ||
                            'No escribió ningún mensaje.'
                        }}
                    </p>
                </PortalSection>

                <FactList title="Cómo responderle" :facts="reach" />
                <FactList title="Más sobre su solicitud" :facts="extra" />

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
