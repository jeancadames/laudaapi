<script setup lang="ts">
/**
 * Mi cuenta · Mis datos: el nombre y el correo con los que la persona entra.
 */
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useHomeCrumb } from '@/composables/useHomeCrumb';
import AppLayout from '@/layouts/AppLayout.vue';
import { plainError } from '@/lib/portalErrors';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';
import { type BreadcrumbItem } from '@/types';

const props = defineProps<{
    mustVerifyEmail: boolean;
    status?: string;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);

const breadcrumbs: BreadcrumbItem[] = [
    useHomeCrumb(),
    { title: 'Mis datos', href: edit().url },
];

const form = useForm({
    name: user.value.name,
    email: user.value.email,
});

/**
 * El aviso de correo sin confirmar solo sale cuando el servidor lo dice.
 * Hoy no envía ese dato junto con la persona, así que no aparece: antes se
 * le mostraba a todo el mundo, también a quien ya lo había confirmado.
 */
const emailUnverified = computed(
    () =>
        props.mustVerifyEmail &&
        'email_verified_at' in user.value &&
        !user.value.email_verified_at,
);

function save() {
    form.patch(ProfileController.update().url, { preserveScroll: true });
}
</script>

<template>
    <Head title="Mis datos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Mis datos"
            description="El nombre y el correo con los que entras al panel."
            width="narrow"
        >
            <form class="panel-form" novalidate @submit.prevent="save">
                <div :class="[panelCard, 'space-y-5 px-5 py-5']">
                    <div>
                        <label for="name">Nombre</label>
                        <input
                            id="name"
                            v-model="form.name"
                            type="text"
                            name="name"
                            autocomplete="name"
                            required
                            :aria-invalid="
                                form.errors.name ? 'true' : undefined
                            "
                            :aria-describedby="
                                form.errors.name ? 'name-error' : undefined
                            "
                        />
                        <p
                            v-if="form.errors.name"
                            id="name-error"
                            class="field-error"
                        >
                            {{ plainError(form.errors.name) }}
                        </p>
                    </div>

                    <div>
                        <label for="email">Correo</label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            name="email"
                            inputmode="email"
                            autocomplete="username"
                            required
                            :aria-invalid="
                                form.errors.email ? 'true' : undefined
                            "
                            :aria-describedby="
                                form.errors.email
                                    ? 'email-error email-hint'
                                    : 'email-hint'
                            "
                        />
                        <p
                            v-if="form.errors.email"
                            id="email-error"
                            class="field-error"
                        >
                            {{ plainError(form.errors.email) }}
                        </p>
                        <p id="email-hint" class="hint mt-1">
                            Con este correo entras. Si lo cambias, el panel te
                            pedirá confirmar el correo nuevo.
                        </p>
                    </div>

                    <div
                        v-if="emailUnverified"
                        class="rounded-xl bg-amber-50 px-4 py-3 text-[15px] leading-6 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100"
                    >
                        <p>Todavía no has confirmado tu correo.</p>
                        <Link
                            :href="send()"
                            as="button"
                            class="mt-1 inline-flex min-h-11 items-center font-semibold underline underline-offset-4"
                        >
                            Enviarme el enlace de confirmación
                        </Link>
                        <p
                            v-if="status === 'verification-link-sent'"
                            role="status"
                            class="font-semibold"
                        >
                            Te enviamos un enlace nuevo a tu correo.
                        </p>
                    </div>

                    <div
                        class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-slate-200/80 pt-4 dark:border-slate-800"
                    >
                        <button
                            type="submit"
                            :class="panelButton.dark"
                            :disabled="form.processing || !form.isDirty"
                            data-test="update-profile-button"
                        >
                            {{ form.processing ? 'Guardando…' : 'Guardar' }}
                        </button>
                        <p
                            role="status"
                            class="text-[15px] font-semibold text-emerald-800 dark:text-emerald-300"
                        >
                            {{ form.recentlySuccessful ? 'Guardado.' : '' }}
                        </p>
                    </div>
                </div>
            </form>
        </PortalPage>
    </AppLayout>
</template>
