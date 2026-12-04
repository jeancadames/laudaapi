<script setup lang="ts">
/**
 * Elegir cómo se ve el panel: claro, oscuro o como el dispositivo. El
 * cambio se aplica al tocar y queda guardado en ese navegador.
 */
import { Check, Monitor, Moon, Sun } from 'lucide-vue-next';
import { useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();

const options = [
    { value: 'light', icon: Sun, label: 'Claro', hint: 'Fondo blanco.' },
    { value: 'dark', icon: Moon, label: 'Oscuro', hint: 'Fondo negro.' },
    {
        value: 'system',
        icon: Monitor,
        label: 'Igual que tu dispositivo',
        hint: 'Claro u oscuro, según lo tengas en tu teléfono o computadora.',
    },
] as const;
</script>

<template>
    <div role="group" aria-label="Cómo se ve el panel" class="grid gap-3">
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            :aria-pressed="appearance === option.value"
            class="flex min-h-16 w-full items-center gap-3 rounded-2xl border px-4 py-3 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-950 dark:focus-visible:outline-white"
            :class="
                appearance === option.value
                    ? 'border-slate-950 bg-slate-50 dark:border-white dark:bg-white/10'
                    : 'border-slate-300 bg-white hover:border-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:hover:border-slate-500'
            "
            @click="updateAppearance(option.value)"
        >
            <component
                :is="option.icon"
                class="size-5 shrink-0 text-slate-700 dark:text-slate-300"
                aria-hidden="true"
            />
            <span class="min-w-0 flex-1">
                <span
                    class="block text-[15px] font-semibold text-slate-950 dark:text-white"
                >
                    {{ option.label }}
                </span>
                <span
                    class="block text-sm leading-6 text-slate-600 dark:text-slate-400"
                >
                    {{ option.hint }}
                </span>
            </span>
            <Check
                v-if="appearance === option.value"
                class="size-5 shrink-0 text-slate-950 dark:text-white"
                aria-hidden="true"
            />
        </button>
    </div>
</template>
