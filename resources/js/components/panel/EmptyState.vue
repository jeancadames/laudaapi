<script setup lang="ts">
/** Lista vacía: qué pasa y, si aplica, qué hacer. */
import type { Component } from 'vue';

defineProps<{
    icon: Component;
    title: string;
    text?: string;
}>();
</script>

<template>
    <div
        class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-10 text-center dark:border-slate-700 dark:bg-slate-950"
    >
        <span
            class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300"
        >
            <component :is="icon" class="size-6" aria-hidden="true" />
        </span>
        <p class="mt-3 text-base font-semibold text-slate-950 dark:text-white">
            {{ title }}
        </p>
        <p
            v-if="text"
            class="mx-auto mt-1 max-w-md text-sm leading-6 text-slate-600 dark:text-slate-400"
        >
            {{ text }}
        </p>
        <div v-if="$slots.default" class="mt-5 flex justify-center">
            <slot />
        </div>
    </div>
</template>
