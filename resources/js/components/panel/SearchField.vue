<script setup lang="ts">
/** Campo de búsqueda de una lista: etiqueta visible, lupa y 44 px de alto. */
import { Search } from 'lucide-vue-next';

withDefaults(defineProps<{ label?: string; placeholder?: string }>(), {
    label: 'Buscar',
    placeholder: '',
});

const model = defineModel<string>({ default: '' });
</script>

<template>
    <label
        class="grid gap-1 text-sm font-semibold text-slate-700 dark:text-slate-300"
    >
        {{ label }}
        <span class="relative block">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-500"
                aria-hidden="true"
            />
            <input
                v-model="model"
                type="search"
                :placeholder="placeholder"
                class="min-h-11 w-full rounded-xl border border-slate-300 bg-white pr-3 pl-9 text-[15px] font-medium text-slate-900 placeholder:font-normal placeholder:text-slate-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 sm:w-72 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            />
        </span>
    </label>
</template>
