<script setup lang="ts">
/**
 * «Pendientes»: lo que la persona tiene que hacer hoy, una frase y un botón
 * por cada cosa. Sin pendientes, lo dice claramente («Todo al día»).
 */
import { Link } from '@inertiajs/vue3';
import { CircleCheck } from 'lucide-vue-next';
import type { Component } from 'vue';
import { panelButton, panelCard } from './ui';

export type AttentionItem = {
    key: string;
    /** `urgent` se pinta en rojo; `todo`, en ámbar. */
    tone: 'urgent' | 'todo';
    icon: Component;
    title: string;
    text?: string;
    action: { label: string; href: string; external?: boolean };
};

defineProps<{
    items: AttentionItem[];
    doneTitle?: string;
    doneText?: string;
}>();
</script>

<template>
    <div :class="panelCard">
        <ul
            v-if="items.length"
            class="divide-y divide-slate-200/80 dark:divide-slate-800"
        >
            <li
                v-for="item in items"
                :key="item.key"
                class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:gap-4 sm:px-5"
            >
                <div class="flex min-w-0 flex-1 items-start gap-3">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl"
                        :class="
                            item.tone === 'urgent'
                                ? 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300'
                                : 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200'
                        "
                    >
                        <component
                            :is="item.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <div class="min-w-0 pt-0.5">
                        <p
                            class="text-base leading-6 font-semibold text-slate-950 dark:text-white"
                        >
                            {{ item.title }}
                        </p>
                        <p
                            v-if="item.text"
                            class="mt-0.5 text-sm leading-6 text-slate-600 dark:text-slate-400"
                        >
                            {{ item.text }}
                        </p>
                    </div>
                </div>
                <component
                    :is="item.action.external ? 'a' : Link"
                    :href="item.action.href"
                    class="w-full shrink-0 sm:w-auto"
                    :class="
                        item.tone === 'urgent'
                            ? panelButton.primary
                            : panelButton.dark
                    "
                >
                    {{ item.action.label }}
                </component>
            </li>
        </ul>

        <div v-else class="flex items-start gap-3 px-4 py-5 sm:px-5">
            <span
                class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300"
            >
                <CircleCheck class="size-5" aria-hidden="true" />
            </span>
            <div class="min-w-0 pt-0.5">
                <p
                    class="text-base leading-6 font-semibold text-slate-950 dark:text-white"
                >
                    {{ doneTitle ?? 'Todo al día' }}
                </p>
                <p
                    class="mt-0.5 text-sm leading-6 text-slate-600 dark:text-slate-400"
                >
                    {{ doneText ?? 'No tienes nada pendiente por ahora.' }}
                </p>
            </div>
        </div>
    </div>
</template>
