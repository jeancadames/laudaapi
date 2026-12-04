<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ShieldAlert } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { plainError } from '@/lib/portalErrors';
import { type BreadcrumbItem } from '@/types';

const props = defineProps<{
    mustChangePassword?: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Seguridad', href: '/subscriber/security' },
];

const page = usePage();
const companyName = computed(
    () =>
        (page.props.activeCompany as { name?: string | null } | null)?.name ??
        null,
);
const accountEmail = computed(
    () =>
        (page.props.auth as { user?: { email?: string | null } | null })?.user
            ?.email ?? null,
);

const form = useForm({
    password: '',
    password_confirmation: '',
});

/** Ver lo que se escribe evita equivocarse dos veces sin saber dónde. */
const visible = ref(false);

const isSubmitDisabled = computed(() => {
    return form.processing || !form.password || !form.password_confirmation;
});

function submit() {
    form.put('/subscriber/security/password', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('password', 'password_confirmation');
        },
        onError: () => {
            form.reset('password', 'password_confirmation');
        },
    });
}
</script>

<template>
    <Head title="Cambiar contraseña" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="companyName"
            title="Seguridad"
            description="Cambia la contraseña con la que entras a LAUDA."
        >
            <div class="max-w-2xl space-y-6">
                <div
                    v-if="props.mustChangePassword"
                    role="alert"
                    class="flex items-start gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-5 dark:border-amber-900/60 dark:bg-amber-950/30"
                >
                    <ShieldAlert
                        class="mt-0.5 size-5 shrink-0 text-amber-700 dark:text-amber-300"
                        aria-hidden="true"
                    />
                    <div>
                        <p
                            class="text-base font-semibold text-slate-950 dark:text-white"
                        >
                            Elige tu propia contraseña para continuar
                        </p>
                        <p
                            class="mt-1 text-[15px] leading-6 text-slate-800 dark:text-slate-200"
                        >
                            Entraste con una contraseña temporal. Por tu
                            seguridad, cámbiala ahora por una que solo tú
                            conozcas.
                        </p>
                    </div>
                </div>

                <form
                    :class="[panelCard, 'panel-form space-y-5 p-5 sm:p-6']"
                    @submit.prevent="submit"
                >
                    <div>
                        <h2
                            class="text-lg font-semibold text-slate-950 dark:text-white"
                        >
                            Nueva contraseña
                        </h2>
                        <p class="hint mt-1">
                            Usa al menos 12 caracteres, con mayúsculas,
                            minúsculas, números y símbolos.
                            <template v-if="accountEmail">
                                Es la contraseña de {{ accountEmail }}.
                            </template>
                        </p>
                    </div>

                    <div>
                        <label for="password">
                            Nueva contraseña
                            <input
                                id="password"
                                v-model="form.password"
                                :type="visible ? 'text' : 'password'"
                                autocomplete="new-password"
                                :aria-invalid="
                                    !!form.errors.password || undefined
                                "
                            />
                        </label>
                        <p v-if="form.errors.password" class="field-error">
                            {{ plainError(form.errors.password) }}
                        </p>
                    </div>

                    <div>
                        <label for="password_confirmation">
                            Escríbela otra vez
                            <input
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                :type="visible ? 'text' : 'password'"
                                autocomplete="new-password"
                                :aria-invalid="
                                    !!form.errors.password_confirmation ||
                                    undefined
                                "
                            />
                        </label>
                        <p
                            v-if="form.errors.password_confirmation"
                            class="field-error"
                        >
                            {{ plainError(form.errors.password_confirmation) }}
                        </p>
                    </div>

                    <label class="check">
                        <input v-model="visible" type="checkbox" />
                        Mostrar lo que escribo
                    </label>

                    <div
                        class="flex flex-col gap-3 border-t border-slate-200/80 pt-5 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800"
                    >
                        <p class="hint">
                            {{
                                props.mustChangePassword
                                    ? 'Al guardar, la contraseña temporal deja de funcionar.'
                                    : 'Al guardar, usarás la nueva contraseña la próxima vez que entres.'
                            }}
                        </p>

                        <button
                            type="submit"
                            :disabled="isSubmitDisabled"
                            class="w-full shrink-0 sm:w-auto"
                            :class="panelButton.primary"
                        >
                            {{
                                form.processing
                                    ? 'Guardando…'
                                    : 'Cambiar contraseña'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </PortalPage>
    </AppLayout>
</template>
