<script setup lang="ts">
/** Paginación con palabras: «Página 1 de 3», Anterior y Siguiente. */
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { panelButton } from './ui';

defineProps<{
    current: number;
    last: number;
    prevUrl: string | null;
    nextUrl: string | null;
}>();
</script>

<template>
    <nav
        v-if="last > 1"
        aria-label="Páginas"
        class="flex flex-wrap items-center justify-between gap-3"
    >
        <p class="text-sm font-medium text-slate-600 dark:text-slate-400">
            Página {{ current }} de {{ last }}
        </p>
        <div class="flex gap-2">
            <component
                :is="prevUrl ? Link : 'span'"
                :href="prevUrl ?? undefined"
                preserve-scroll
                :aria-disabled="!prevUrl || undefined"
                :class="[
                    panelButton.secondary,
                    prevUrl ? '' : 'pointer-events-none opacity-45',
                ]"
            >
                <ChevronLeft class="size-4" aria-hidden="true" />
                Anterior
            </component>
            <component
                :is="nextUrl ? Link : 'span'"
                :href="nextUrl ?? undefined"
                preserve-scroll
                :aria-disabled="!nextUrl || undefined"
                :class="[
                    panelButton.secondary,
                    nextUrl ? '' : 'pointer-events-none opacity-45',
                ]"
            >
                Siguiente
                <ChevronRight class="size-4" aria-hidden="true" />
            </component>
        </div>
    </nav>
</template>
