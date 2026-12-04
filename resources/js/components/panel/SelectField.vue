<script setup lang="ts" generic="T extends string">
/** Filtro secundario de una lista: una lista desplegable con etiqueta visible. */
defineProps<{
    label: string;
    options: { value: T; label: string }[];
}>();

const model = defineModel<T>({ required: true });
</script>

<template>
    <label
        class="grid min-w-0 gap-1 text-sm font-semibold text-slate-700 dark:text-slate-300"
    >
        {{ label }}
        <select
            v-model="model"
            class="min-h-11 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 text-[15px] font-medium text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
        >
            <option
                v-for="option in options"
                :key="option.value"
                :value="option.value"
            >
                {{ option.label }}
            </option>
        </select>
    </label>
</template>
