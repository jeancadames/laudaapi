<script setup lang="ts">
/**
 * Códigos de respaldo de la verificación en dos pasos: sirven para entrar
 * cuando no se tiene el teléfono. Están ocultos hasta que la persona los
 * pide.
 */
import { Form } from '@inertiajs/vue3';
import { nextTick, onMounted, ref, useTemplateRef } from 'vue';
import AlertError from '@/components/AlertError.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

const { recoveryCodesList, fetchRecoveryCodes, errors } = useTwoFactorAuth();
const isRecoveryCodesVisible = ref<boolean>(false);
const recoveryCodeSectionRef = useTemplateRef('recoveryCodeSectionRef');

const toggleRecoveryCodesVisibility = async () => {
    if (!isRecoveryCodesVisible.value && !recoveryCodesList.value.length) {
        await fetchRecoveryCodes();
    }

    isRecoveryCodesVisible.value = !isRecoveryCodesVisible.value;

    if (isRecoveryCodesVisible.value) {
        await nextTick();
        recoveryCodeSectionRef.value?.scrollIntoView({
            behavior: 'smooth',
            block: 'nearest',
        });
    }
};

onMounted(async () => {
    if (!recoveryCodesList.value.length) {
        await fetchRecoveryCodes();
    }
});
</script>

<template>
    <section
        aria-labelledby="recovery-codes-title"
        :class="[panelCard, 'space-y-3 px-5 py-5']"
    >
        <h2
            id="recovery-codes-title"
            class="text-lg font-bold text-slate-950 dark:text-white"
        >
            Códigos de respaldo
        </h2>
        <p class="text-[15px] leading-6 text-slate-700 dark:text-slate-300">
            Si pierdes el teléfono, puedes entrar con uno de estos códigos. Cada
            código sirve una sola vez. Guárdalos en un lugar seguro.
        </p>

        <div class="flex flex-wrap items-center gap-3">
            <button
                type="button"
                :class="panelButton.dark"
                :aria-expanded="isRecoveryCodesVisible"
                aria-controls="recovery-codes-list"
                @click="toggleRecoveryCodesVisibility"
            >
                {{ isRecoveryCodesVisible ? 'Ocultar códigos' : 'Ver códigos' }}
            </button>

            <Form
                v-if="isRecoveryCodesVisible && recoveryCodesList.length"
                v-bind="regenerateRecoveryCodes.form()"
                method="post"
                :options="{ preserveScroll: true }"
                @success="fetchRecoveryCodes"
                #default="{ processing }"
            >
                <button
                    type="submit"
                    :class="panelButton.secondary"
                    :disabled="processing"
                >
                    {{ processing ? 'Creando…' : 'Crear códigos nuevos' }}
                </button>
            </Form>
        </div>

        <div v-show="isRecoveryCodesVisible" id="recovery-codes-list">
            <AlertError v-if="errors?.length" :errors="errors" />
            <div v-else class="space-y-3">
                <ul
                    ref="recoveryCodeSectionRef"
                    class="grid gap-1.5 rounded-xl bg-slate-100 p-4 font-mono text-[15px] text-slate-950 sm:grid-cols-2 dark:bg-slate-900 dark:text-white"
                >
                    <template v-if="!recoveryCodesList.length">
                        <li
                            v-for="n in 8"
                            :key="n"
                            class="h-5 animate-pulse rounded bg-slate-300/70 dark:bg-slate-700"
                            aria-hidden="true"
                        />
                    </template>
                    <template v-else>
                        <li
                            v-for="(code, index) in recoveryCodesList"
                            :key="index"
                            class="break-all"
                        >
                            {{ code }}
                        </li>
                    </template>
                </ul>
                <p class="text-sm leading-6 text-slate-600 dark:text-slate-400">
                    Un código usado deja de servir. Si creas códigos nuevos,
                    todos los anteriores dejan de servir.
                </p>
            </div>
        </div>
    </section>
</template>
