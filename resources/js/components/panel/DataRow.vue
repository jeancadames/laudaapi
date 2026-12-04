<script setup lang="ts">
/**
 * Fila de una lista: a la izquierda qué es (título y una línea de detalle);
 * a la derecha lo que se compara de un vistazo (monto, fecha, estado). Con
 * `href`, toda la fila abre el detalle.
 */
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';

defineProps<{ href?: string | null }>();
</script>

<template>
    <li>
        <component
            :is="href ? Link : 'div'"
            :href="href || undefined"
            class="group flex items-center gap-3 px-4 py-4 sm:px-5"
            :class="
                href
                    ? 'transition-colors hover:bg-slate-50 focus-visible:bg-slate-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-slate-500 dark:hover:bg-slate-900 dark:focus-visible:bg-slate-900'
                    : ''
            "
        >
            <slot name="lead" />
            <div
                class="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-6"
            >
                <div class="min-w-0">
                    <p
                        class="text-base leading-6 font-semibold break-words text-slate-950 dark:text-white"
                    >
                        <slot name="title" />
                    </p>
                    <p
                        v-if="$slots.meta"
                        class="mt-0.5 text-sm leading-6 break-words text-slate-600 dark:text-slate-400"
                    >
                        <slot name="meta" />
                    </p>
                </div>
                <div
                    v-if="$slots.aside"
                    class="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-1.5 sm:justify-end"
                >
                    <slot name="aside" />
                </div>
            </div>
            <ChevronRight
                v-if="href"
                class="size-5 shrink-0 text-slate-400 transition-transform group-hover:translate-x-0.5"
                aria-hidden="true"
            />
        </component>
    </li>
</template>
