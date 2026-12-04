<script setup lang="ts">
/** Un número con su nombre y una frase de contexto. Con `href`, lleva al detalle. */
import { Link } from '@inertiajs/vue3';
import { panelCard } from './ui';

defineProps<{
    label: string;
    hint?: string;
    href?: string;
}>();
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        :class="[
            panelCard,
            'block p-5',
            href
                ? 'transition hover:border-slate-300 hover:shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500'
                : '',
        ]"
    >
        <p class="text-sm font-semibold text-slate-600 dark:text-slate-400">
            {{ label }}
        </p>
        <div
            class="mt-1.5 text-[26px] leading-8 font-bold tracking-tight text-slate-950 tabular-nums dark:text-white"
        >
            <slot />
        </div>
        <p
            v-if="hint"
            class="mt-1 text-sm leading-5 text-slate-600 dark:text-slate-400"
        >
            {{ hint }}
        </p>
    </component>
</template>
