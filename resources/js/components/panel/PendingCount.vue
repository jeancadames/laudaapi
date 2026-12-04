<script setup lang="ts">
/**
 * Insignia de pendientes: cuántas cosas esperan en un área del menú o en una
 * pestaña. Va en rojo porque hay alguien esperando; sin pendientes no se
 * dibuja. Quien usa lector de pantalla oye «3 pendientes».
 */
defineProps<{
    count: number;
    /** Sobre un icono (barra inferior, menú contraído). */
    compact?: boolean;
}>();
</script>

<template>
    <span
        v-if="count > 0"
        data-pending-count
        class="inline-flex shrink-0 items-center justify-center rounded-full bg-red-600 text-[13px] leading-none font-bold text-white tabular-nums"
        :class="compact ? 'h-5 min-w-5 px-1' : 'h-6 min-w-6 px-1.5'"
    >
        {{ count > 99 ? '99+' : count }}
        <span class="sr-only">
            {{ count === 1 ? 'pendiente' : 'pendientes' }}
        </span>
    </span>
</template>
