<script setup lang="ts">
/**
 * Mi cuenta · Contraseña: cambiarla escribiendo la actual y la nueva dos
 * veces. Si algo falla, lo escrito se conserva y el cursor va al dato con
 * el problema.
 */
import { Head, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import PasswordController from '@/actions/App/Http/Controllers/Settings/PasswordController';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useHomeCrumb } from '@/composables/useHomeCrumb';
import AppLayout from '@/layouts/AppLayout.vue';
import { plainError } from '@/lib/portalErrors';
import { edit } from '@/routes/user-password';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    useHomeCrumb(),
    { title: 'Contraseña', href: edit().url },
];

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const fields = [
    {
        key: 'current_password',
        label: 'Contraseña actual',
        autocomplete: 'current-password',
    },
    {
        key: 'password',
        label: 'Contraseña nueva',
        autocomplete: 'new-password',
        hint: 'Usa al menos 12 caracteres, con mayúsculas, minúsculas, números y un símbolo.',
    },
    {
        key: 'password_confirmation',
        label: 'Repite la contraseña nueva',
        autocomplete: 'new-password',
    },
] as const;

/** Ver lo escrito evita errores al teclear tres contraseñas. */
const visible = ref(false);

function save() {
    form.put(PasswordController.update().url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () =>
            nextTick(() =>
                document
                    .querySelector<HTMLElement>(
                        '.panel-form [aria-invalid="true"]',
                    )
                    ?.focus(),
            ),
    });
}
</script>

<template>
    <Head title="Contraseña" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Contraseña"
            description="Cambia la contraseña con la que entras al panel."
            width="narrow"
        >
            <form class="panel-form" novalidate @submit.prevent="save">
                <div :class="[panelCard, 'space-y-5 px-5 py-5']">
                    <div v-for="field in fields" :key="field.key">
                        <label :for="field.key">{{ field.label }}</label>
                        <input
                            :id="field.key"
                            v-model="form[field.key]"
                            :type="visible ? 'text' : 'password'"
                            :name="field.key"
                            :autocomplete="field.autocomplete"
                            autocapitalize="none"
                            spellcheck="false"
                            required
                            :aria-invalid="
                                form.errors[field.key] ? 'true' : undefined
                            "
                            :aria-describedby="
                                [
                                    form.errors[field.key]
                                        ? `${field.key}-error`
                                        : '',
                                    'hint' in field ? `${field.key}-hint` : '',
                                ]
                                    .filter(Boolean)
                                    .join(' ') || undefined
                            "
                        />
                        <p
                            v-if="form.errors[field.key]"
                            :id="`${field.key}-error`"
                            class="field-error"
                        >
                            {{ plainError(form.errors[field.key]) }}
                        </p>
                        <p
                            v-if="'hint' in field"
                            :id="`${field.key}-hint`"
                            class="hint mt-1"
                        >
                            {{ field.hint }}
                        </p>
                    </div>

                    <label class="check">
                        <input v-model="visible" type="checkbox" />
                        Mostrar lo que escribo
                    </label>

                    <div
                        class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-slate-200/80 pt-4 dark:border-slate-800"
                    >
                        <button
                            type="submit"
                            :class="panelButton.dark"
                            :disabled="form.processing || !form.isDirty"
                            data-test="update-password-button"
                        >
                            {{
                                form.processing
                                    ? 'Guardando…'
                                    : 'Cambiar contraseña'
                            }}
                        </button>
                        <p
                            role="status"
                            class="text-[15px] font-semibold text-emerald-800 dark:text-emerald-300"
                        >
                            {{
                                form.recentlySuccessful
                                    ? 'Contraseña cambiada.'
                                    : ''
                            }}
                        </p>
                    </div>
                </div>
            </form>
        </PortalPage>
    </AppLayout>
</template>
