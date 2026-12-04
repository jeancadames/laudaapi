<script setup lang="ts">
/**
 * Ficha que se lee primero y se edita después. Cerrada muestra el resumen
 * (`#summary`); con «Editar» abre los campos (ranura por defecto). Así una
 * lista de elementos se puede recorrer sin leer formularios.
 */
import { Pencil, X } from 'lucide-vue-next';
import { panelButton, panelCard } from './ui';

defineProps<{
    title: string;
    /** Línea pequeña bajo el título, p. ej. el código interno. */
    caption?: string | null;
    editable?: boolean;
    open?: boolean;
}>();

defineEmits<{ toggle: [] }>();
</script>

<template>
    <article :class="panelCard">
        <header
            class="flex flex-wrap items-start justify-between gap-x-4 gap-y-3 px-5 pt-5"
            :class="open || $slots.summary ? 'pb-4' : 'pb-5'"
        >
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <h3
                        class="text-lg leading-7 font-semibold break-words text-slate-950 dark:text-white"
                    >
                        {{ title }}
                    </h3>
                    <slot name="pill" />
                </div>
                <p
                    v-if="caption"
                    class="mt-0.5 text-sm text-slate-600 dark:text-slate-400"
                >
                    {{ caption }}
                </p>
            </div>
            <button
                v-if="editable"
                type="button"
                :aria-expanded="open"
                :class="[panelButton.secondary, 'shrink-0']"
                @click="$emit('toggle')"
            >
                <component
                    :is="open ? X : Pencil"
                    class="size-4"
                    aria-hidden="true"
                />
                {{ open ? 'Cerrar' : 'Editar' }}
                <span class="sr-only">{{ title }}</span>
            </button>
        </header>

        <div v-if="$slots.summary && !open" class="px-5 pb-5">
            <slot name="summary" />
        </div>

        <div
            v-if="open"
            class="space-y-5 border-t border-slate-200/80 bg-slate-50/70 p-5 dark:border-slate-800 dark:bg-slate-900/40"
        >
            <slot />
        </div>
    </article>
</template>
