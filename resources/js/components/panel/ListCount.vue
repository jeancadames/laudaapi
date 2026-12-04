<script setup lang="ts">
/** «12 facturas» bajo los filtros; mientras llega la respuesta dice «Buscando…». */
defineProps<{
    total: number;
    one: string;
    many: string;
    loading?: boolean;
}>();
</script>

<template>
    <p
        class="text-sm text-slate-600 dark:text-slate-400"
        role="status"
        aria-live="polite"
    >
        <template v-if="loading">Buscando…</template>
        <template v-else>{{ total }} {{ total === 1 ? one : many }}</template>
    </p>
</template>
