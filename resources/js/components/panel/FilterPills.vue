<script setup lang="ts" generic="T extends string">
/**
 * Filtro a la vista: todas las opciones como botones con su conteo, en lugar
 * de un menú que hay que abrir. La elegida queda en negro.
 */
defineProps<{
    label: string;
    options: { value: T; label: string; count?: number | null }[];
}>();

const model = defineModel<T>({ required: true });
</script>

<template>
    <div
        role="group"
        :aria-label="label"
        class="flex flex-wrap items-center gap-2"
    >
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            :aria-pressed="model === option.value"
            class="inline-flex min-h-10 items-center gap-2 rounded-full border px-4 text-[15px] font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500"
            :class="
                model === option.value
                    ? 'border-slate-950 bg-slate-950 text-white dark:border-white dark:bg-white dark:text-slate-950'
                    : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200 dark:hover:bg-slate-900'
            "
            @click="model = option.value"
        >
            {{ option.label }}
            <span
                v-if="option.count !== null && option.count !== undefined"
                class="rounded-full px-1.5 py-0.5 text-[13px] leading-4 tabular-nums"
                :class="
                    model === option.value
                        ? 'bg-white/20 dark:bg-slate-950/15'
                        : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'
                "
            >
                {{ option.count }}
            </span>
        </button>
    </div>
</template>
