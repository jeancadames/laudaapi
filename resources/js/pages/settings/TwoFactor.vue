<script setup lang="ts">
/**
 * Mi cuenta · Verificación en dos pasos: activarla con la aplicación de
 * códigos del teléfono, ver los códigos de respaldo y desactivarla (con
 * confirmación, porque deja la cuenta solo con la contraseña).
 */
import { Form, Head } from '@inertiajs/vue3';
import { onUnmounted, ref } from 'vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import TwoFactorSetupModal from '@/components/TwoFactorSetupModal.vue';
import { useHomeCrumb } from '@/composables/useHomeCrumb';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import AppLayout from '@/layouts/AppLayout.vue';
import { disable, enable, show } from '@/routes/two-factor';
import type { BreadcrumbItem } from '@/types';

type Props = {
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

withDefaults(defineProps<Props>(), {
    requiresConfirmation: false,
    twoFactorEnabled: false,
});

const breadcrumbs: BreadcrumbItem[] = [
    useHomeCrumb(),
    { title: 'Verificación en dos pasos', href: show.url() },
];

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const showSetupModal = ref<boolean>(false);
const confirmingDisable = ref(false);

onUnmounted(() => {
    clearTwoFactorAuthData();
});
</script>

<template>
    <Head title="Verificación en dos pasos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Verificación en dos pasos"
            description="Una protección extra: al entrar, además de tu contraseña, se te pide un código que sale en tu teléfono."
            width="narrow"
        >
            <section
                aria-labelledby="two-factor-state"
                :class="[panelCard, 'space-y-4 px-5 py-5']"
            >
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <h2
                        id="two-factor-state"
                        class="text-lg font-bold text-slate-950 dark:text-white"
                    >
                        Estado
                    </h2>
                    <StatusPill :tone="twoFactorEnabled ? 'good' : 'neutral'">
                        {{ twoFactorEnabled ? 'Activada' : 'Desactivada' }}
                    </StatusPill>
                </div>

                <template v-if="!twoFactorEnabled">
                    <p
                        class="text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                    >
                        Para usarla necesitas en tu teléfono una aplicación de
                        códigos, como Google Authenticator o Microsoft
                        Authenticator. Al activarla verás un cuadro para
                        escanear con esa aplicación.
                    </p>

                    <button
                        v-if="hasSetupData"
                        type="button"
                        :class="panelButton.dark"
                        @click="showSetupModal = true"
                    >
                        Continuar la activación
                    </button>
                    <Form
                        v-else
                        v-bind="enable.form()"
                        @success="showSetupModal = true"
                        #default="{ processing }"
                    >
                        <button
                            type="submit"
                            :class="panelButton.dark"
                            :disabled="processing"
                        >
                            {{ processing ? 'Activando…' : 'Activar' }}
                        </button>
                    </Form>
                </template>

                <p
                    v-else
                    class="text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                >
                    Al entrar, después de tu contraseña, se te pide el código de
                    6 números que muestra la aplicación de códigos de tu
                    teléfono.
                </p>
            </section>

            <template v-if="twoFactorEnabled">
                <TwoFactorRecoveryCodes />

                <section
                    aria-labelledby="two-factor-disable"
                    :class="[panelCard, 'space-y-3 px-5 py-5']"
                >
                    <h2
                        id="two-factor-disable"
                        class="text-lg font-bold text-slate-950 dark:text-white"
                    >
                        Desactivar
                    </h2>
                    <p
                        class="text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                    >
                        Si la desactivas, tu cuenta queda protegida solo con la
                        contraseña.
                    </p>

                    <button
                        v-if="!confirmingDisable"
                        type="button"
                        :class="panelButton.secondary"
                        @click="confirmingDisable = true"
                    >
                        Desactivar
                    </button>
                    <Form
                        v-else
                        v-bind="disable.form()"
                        class="flex flex-wrap items-center gap-3"
                        @success="confirmingDisable = false"
                        #default="{ processing }"
                    >
                        <p
                            class="w-full text-[15px] font-semibold text-slate-950 dark:text-white"
                        >
                            ¿Desactivar la verificación en dos pasos?
                        </p>
                        <button
                            type="submit"
                            :class="panelButton.primary"
                            :disabled="processing"
                        >
                            {{
                                processing ? 'Desactivando…' : 'Sí, desactivar'
                            }}
                        </button>
                        <button
                            type="button"
                            :class="panelButton.secondary"
                            :disabled="processing"
                            @click="confirmingDisable = false"
                        >
                            No, dejarla activada
                        </button>
                    </Form>
                </section>
            </template>

            <TwoFactorSetupModal
                v-model:isOpen="showSetupModal"
                :requiresConfirmation="requiresConfirmation"
                :twoFactorEnabled="twoFactorEnabled"
            />
        </PortalPage>
    </AppLayout>
</template>
