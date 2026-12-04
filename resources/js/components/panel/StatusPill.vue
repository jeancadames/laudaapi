<script setup lang="ts">
/**
 * Estado en una palabra, con icono y color: verde = listo, ámbar = en espera,
 * rojo = requiere atención, azul = informativo, gris = sin novedad. El icono
 * acompaña al color para quien no lo distingue.
 */
import {
    CircleAlert,
    CircleCheck,
    CircleDashed,
    Clock3,
    Info,
} from 'lucide-vue-next';
import { computed } from 'vue';
import type { PanelTone } from './ui';

const props = withDefaults(defineProps<{ tone?: PanelTone }>(), {
    tone: 'neutral',
});

const look = computed(
    () =>
        ({
            good: {
                icon: CircleCheck,
                class: 'bg-emerald-50 text-emerald-800 ring-emerald-600/20 dark:bg-emerald-950/40 dark:text-emerald-300',
            },
            waiting: {
                icon: Clock3,
                class: 'bg-amber-50 text-amber-900 ring-amber-600/25 dark:bg-amber-950/40 dark:text-amber-200',
            },
            bad: {
                icon: CircleAlert,
                class: 'bg-red-50 text-red-800 ring-red-600/20 dark:bg-red-950/40 dark:text-red-300',
            },
            info: {
                icon: Info,
                class: 'bg-sky-50 text-sky-900 ring-sky-600/20 dark:bg-sky-950/40 dark:text-sky-200',
            },
            neutral: {
                icon: CircleDashed,
                class: 'bg-slate-100 text-slate-700 ring-slate-500/15 dark:bg-slate-800 dark:text-slate-300',
            },
        })[props.tone],
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[13px] leading-none font-semibold whitespace-nowrap ring-1 ring-inset"
        :class="look.class"
    >
        <component :is="look.icon" class="size-3.5" aria-hidden="true" />
        <slot />
    </span>
</template>
