<script setup lang="ts">
/** Lista en una sola tarjeta: una fila por elemento, separadas por una línea. */
import { panelCard } from './ui';
</script>

<template>
    <ul
        :class="[
            panelCard,
            'divide-y divide-slate-200/80 dark:divide-slate-800',
        ]"
    >
        <slot />
    </ul>
</template>
