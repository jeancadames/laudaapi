<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy, ScanLine } from 'lucide-vue-next';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import { panelButton } from '@/components/panel/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { useAppearance } from '@/composables/useAppearance';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { plainError } from '@/lib/portalErrors';
import { confirm } from '@/routes/two-factor';
import type { TwoFactorConfigContent } from '@/types';

type Props = {
    requiresConfirmation: boolean;
    twoFactorEnabled: boolean;
};

const { resolvedAppearance } = useAppearance();

const props = defineProps<Props>();
const isOpen = defineModel<boolean>('isOpen');

const { copy, copied } = useClipboard();
const { qrCodeSvg, manualSetupKey, clearSetupData, fetchSetupData, errors } =
    useTwoFactorAuth();

const showVerificationStep = ref(false);
const code = ref<string>('');

/** El servidor devuelve el error del código dentro de un grupo propio. */
const codeError = (formErrors: Record<string, unknown>): string => {
    const group = formErrors?.confirmTwoFactorAuthentication;

    return plainError(
        typeof group === 'object' && group !== null
            ? (group as { code?: string }).code
            : (group as string | undefined),
    );
};

const pinInputContainerRef = useTemplateRef('pinInputContainerRef');

const modalConfig = computed<TwoFactorConfigContent>(() => {
    if (props.twoFactorEnabled) {
        return {
            title: 'Verificación en dos pasos activada',
            description:
                'Ya está activada. Escanea este cuadro con tu aplicación de códigos o escribe en ella la clave de abajo.',
            buttonText: 'Cerrar',
        };
    }

    if (showVerificationStep.value) {
        return {
            title: 'Escribe el código',
            description:
                'Escribe el código de 6 números que muestra ahora tu aplicación de códigos.',
            buttonText: 'Continuar',
        };
    }

    return {
        title: 'Activar la verificación en dos pasos',
        description:
            'Abre la aplicación de códigos en tu teléfono y escanea este cuadro con ella. Si no puedes escanearlo, escribe en la aplicación la clave de abajo.',
        buttonText: 'Continuar',
    };
});

const handleModalNextStep = () => {
    if (props.requiresConfirmation) {
        showVerificationStep.value = true;

        nextTick(() => {
            pinInputContainerRef.value?.querySelector('input')?.focus();
        });

        return;
    }

    clearSetupData();
    isOpen.value = false;
};

const resetModalState = () => {
    if (props.twoFactorEnabled) {
        clearSetupData();
    }

    showVerificationStep.value = false;
    code.value = '';
};

watch(
    () => isOpen.value,
    async (isOpen) => {
        if (!isOpen) {
            resetModalState();
            return;
        }

        if (!qrCodeSvg.value) {
            await fetchSetupData();
        }
    },
);
</script>

<template>
    <Dialog :open="isOpen" @update:open="isOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader class="flex items-center justify-center">
                <div
                    class="mb-3 w-auto rounded-full border border-border bg-card p-0.5 shadow-sm"
                >
                    <div
                        class="relative overflow-hidden rounded-full border border-border bg-muted p-2.5"
                    >
                        <div
                            class="absolute inset-0 grid grid-cols-5 opacity-50"
                        >
                            <div
                                v-for="i in 5"
                                :key="`col-${i}`"
                                class="border-r border-border last:border-r-0"
                            />
                        </div>
                        <div
                            class="absolute inset-0 grid grid-rows-5 opacity-50"
                        >
                            <div
                                v-for="i in 5"
                                :key="`row-${i}`"
                                class="border-b border-border last:border-b-0"
                            />
                        </div>
                        <ScanLine
                            class="relative z-20 size-6 text-foreground"
                        />
                    </div>
                </div>
                <DialogTitle>{{ modalConfig.title }}</DialogTitle>
                <DialogDescription class="text-center">
                    {{ modalConfig.description }}
                </DialogDescription>
            </DialogHeader>

            <div
                class="relative flex w-auto flex-col items-center justify-center space-y-5"
            >
                <template v-if="!showVerificationStep">
                    <AlertError v-if="errors?.length" :errors="errors" />
                    <template v-else>
                        <div
                            class="relative mx-auto flex max-w-md items-center overflow-hidden"
                        >
                            <div
                                class="relative mx-auto aspect-square w-64 overflow-hidden rounded-lg border border-border"
                            >
                                <div
                                    v-if="!qrCodeSvg"
                                    class="absolute inset-0 z-10 flex aspect-square h-auto w-full animate-pulse items-center justify-center bg-background"
                                >
                                    <Spinner class="size-6" />
                                </div>
                                <div
                                    v-else
                                    class="relative z-10 overflow-hidden border p-5"
                                >
                                    <div
                                        v-html="qrCodeSvg"
                                        class="flex aspect-square size-full items-center justify-center"
                                        :style="{
                                            filter:
                                                resolvedAppearance === 'dark'
                                                    ? 'invert(1) brightness(1.5)'
                                                    : undefined,
                                        }"
                                    />
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            :class="[panelButton.dark, 'w-full']"
                            @click="handleModalNextStep"
                        >
                            {{ modalConfig.buttonText }}
                        </button>

                        <div
                            class="relative flex w-full items-center justify-center"
                        >
                            <div
                                class="absolute inset-0 top-1/2 h-px w-full bg-border"
                            />
                            <span
                                class="relative bg-background px-2 py-1 text-sm text-slate-600 dark:text-slate-400"
                                >o escribe esta clave en la aplicación</span
                            >
                        </div>

                        <div
                            class="flex w-full items-center justify-center space-x-2"
                        >
                            <div
                                class="flex w-full items-stretch overflow-hidden rounded-xl border border-border"
                            >
                                <div
                                    v-if="!manualSetupKey"
                                    class="flex h-full w-full items-center justify-center bg-muted p-3"
                                >
                                    <Spinner />
                                </div>
                                <template v-else>
                                    <input
                                        type="text"
                                        readonly
                                        aria-label="Clave para escribir en la aplicación"
                                        :value="manualSetupKey"
                                        class="h-full min-h-11 w-full min-w-0 bg-background p-3 font-mono text-[15px] text-foreground"
                                    />
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 shrink-0 items-center gap-1.5 border-l border-border px-3 text-sm font-semibold hover:bg-muted"
                                        @click="copy(manualSetupKey || '')"
                                    >
                                        <Check
                                            v-if="copied"
                                            class="size-4 text-emerald-700 dark:text-emerald-300"
                                            aria-hidden="true"
                                        />
                                        <Copy
                                            v-else
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        <span aria-live="polite">{{
                                            copied ? 'Copiada' : 'Copiar'
                                        }}</span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>
                </template>

                <template v-else>
                    <Form
                        v-bind="confirm.form()"
                        reset-on-error
                        @finish="code = ''"
                        @success="isOpen = false"
                        v-slot="{ errors, processing }"
                    >
                        <input type="hidden" name="code" :value="code" />
                        <div
                            ref="pinInputContainerRef"
                            class="relative w-full space-y-3"
                        >
                            <div
                                class="flex w-full flex-col items-center justify-center space-y-3 py-2"
                            >
                                <InputOTP
                                    id="otp"
                                    v-model="code"
                                    :maxlength="6"
                                    :disabled="processing"
                                >
                                    <InputOTPGroup>
                                        <InputOTPSlot
                                            v-for="index in 6"
                                            :key="index"
                                            :index="index - 1"
                                        />
                                    </InputOTPGroup>
                                </InputOTP>
                                <InputError :message="codeError(errors)" />
                            </div>

                            <div class="flex w-full items-center space-x-5">
                                <button
                                    type="button"
                                    :class="[
                                        panelButton.secondary,
                                        'w-auto flex-1',
                                    ]"
                                    :disabled="processing"
                                    @click="showVerificationStep = false"
                                >
                                    Volver
                                </button>
                                <button
                                    type="submit"
                                    :class="[panelButton.dark, 'w-auto flex-1']"
                                    :disabled="processing || code.length < 6"
                                >
                                    {{ processing ? 'Activando…' : 'Activar' }}
                                </button>
                            </div>
                        </div>
                    </Form>
                </template>
            </div>
        </DialogContent>
    </Dialog>
</template>
