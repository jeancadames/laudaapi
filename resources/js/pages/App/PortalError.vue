<script setup lang="ts">
/**
 * Error dentro del portal (403, 404 y 409 de /app, /erp y /subscriber).
 * Contrato: App\Http\Responses\PortalErrorResponse. El servidor decide el
 * motivo (`code`), el título y la frase; aquí se añade qué puede hacer esta
 * persona según su rol, sin repetir lo que ya dice el mensaje.
 */
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Building2,
    CreditCard,
    LifeBuoy,
    SearchX,
    ShieldAlert,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import { portalButton } from '@/components/portal/buttons';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

type Code =
    | 'access_denied'
    | 'subscription_required'
    | 'not_found'
    | 'context_conflict';

const props = defineProps<{
    status: 403 | 404 | 409;
    code: Code;
    title: string;
    message: string;
    home_url: string;
    home_label: string;
    support_url: string | null;
}>();

const page = usePage();

const isTenantAdmin = computed(
    () =>
        (page.props.auth as { user?: { tenant_access?: { mode?: string } } })
            ?.user?.tenant_access?.mode === 'subscriber.admin',
);
const companyName = computed(
    () => (page.props.activeCompany as { name?: string } | null)?.name ?? null,
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: props.home_url },
];

const icon = computed(
    () =>
        ({
            access_denied: ShieldAlert,
            subscription_required: CreditCard,
            not_found: SearchX,
            context_conflict: Building2,
        })[props.code] ?? ShieldAlert,
);

/** Qué puede hacer esta persona, además de lo que dice el servidor. */
const guidance = computed<string | null>(() => {
    if (props.code === 'access_denied') {
        return isTenantAdmin.value
            ? 'Puedes revisar las aplicaciones disponibles para tu empresa desde el Panel de control.'
            : `Pídele acceso a quien administra la cuenta${companyName.value ? ` de ${companyName.value}` : ''}.`;
    }

    if (props.code === 'subscription_required' && isTenantAdmin.value) {
        return 'Revisa el estado del plan de tu empresa en Mi suscripción.';
    }

    if (props.code === 'context_conflict') {
        return `Si al volver sigue igual, pídele ayuda a quien administra la cuenta${companyName.value ? ` de ${companyName.value}` : ''}.`;
    }

    if (props.code === 'not_found') {
        return 'Si llegaste desde un enlace guardado, búscalo de nuevo desde Inicio.';
    }

    return null;
});

/** Acción principal según el caso y el rol; el resto queda como secundaria. */
const primary = computed(() => {
    if (props.code === 'access_denied' && isTenantAdmin.value) {
        return { href: '/app/control', label: 'Ir al Panel de control' };
    }

    if (props.code === 'subscription_required' && isTenantAdmin.value) {
        return {
            href: '/subscriber/subscription',
            label: 'Ver mi suscripción',
        };
    }

    return { href: props.home_url, label: props.home_label };
});

const showHomeAsSecondary = computed(
    () => primary.value.href !== props.home_url,
);

// «Volver atrás» solo cuando hay una página anterior en esta pestaña.
const canGoBack = ref(false);
onMounted(() => {
    canGoBack.value = window.history.length > 1 && document.referrer !== '';
});

function goBack() {
    window.history.back();
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head :title="title" />
        <PortalPage width="narrow">
            <section
                aria-labelledby="portal-error-title"
                class="rounded-2xl border border-slate-200/80 bg-white p-6 sm:p-8 dark:border-slate-800 dark:bg-slate-950"
            >
                <span
                    class="flex h-12 w-12 items-center justify-center rounded-2xl"
                    :class="
                        code === 'not_found'
                            ? 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200'
                            : 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-200'
                    "
                >
                    <component :is="icon" class="h-6 w-6" aria-hidden="true" />
                </span>

                <h1
                    id="portal-error-title"
                    class="mt-5 text-2xl font-bold tracking-tight text-slate-950 sm:text-[28px] dark:text-white"
                >
                    {{ title }}
                </h1>
                <p
                    class="mt-2 text-[15px] leading-6 text-slate-600 dark:text-slate-400"
                >
                    {{ message }}
                </p>
                <p
                    v-if="guidance"
                    class="mt-3 text-[15px] leading-6 text-slate-800 dark:text-slate-200"
                >
                    {{ guidance }}
                </p>

                <div
                    class="mt-6 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center"
                >
                    <Link :href="primary.href" :class="portalButton.dark">
                        {{ primary.label }}
                    </Link>
                    <Link
                        v-if="showHomeAsSecondary"
                        :href="home_url"
                        :class="portalButton.secondary"
                    >
                        {{ home_label }}
                    </Link>
                    <Link
                        v-if="support_url"
                        :href="support_url"
                        :class="portalButton.secondary"
                    >
                        <LifeBuoy class="h-4 w-4" aria-hidden="true" />
                        Escribir a Soporte
                    </Link>
                    <button
                        v-if="canGoBack && code === 'not_found'"
                        type="button"
                        :class="portalButton.link"
                        @click="goBack"
                    >
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        Volver atrás
                    </button>
                </div>
            </section>
        </PortalPage>
    </AppLayout>
</template>
