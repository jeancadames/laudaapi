<script setup lang="ts">
/**
 * Precios de una oferta, un cuadro por nivel: lo que paga el cliente al mes
 * y, si se fijó, al año. Sin precio se dice con palabras, nunca con un cero.
 */
import type { Capacity, Offer } from '@/types/businessCatalog';

defineProps<{
    offer: Offer;
    capacities: Record<string, Capacity>;
}>();

const money = (cents: number) =>
    new Intl.NumberFormat('es-DO', {
        style: 'currency',
        currency: 'DOP',
    }).format(cents / 100);
</script>

<template>
    <dl class="grid grid-cols-[repeat(auto-fit,minmax(10.5rem,1fr))] gap-3">
        <div
            v-for="(price, level) in offer.levels"
            :key="level"
            class="rounded-xl border px-4 py-3"
            :class="
                price.enabled
                    ? 'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-950'
                    : 'border-dashed border-slate-300 bg-transparent dark:border-slate-700'
            "
        >
            <dt
                class="text-sm font-semibold text-slate-600 dark:text-slate-400"
            >
                {{ capacities[level]?.name ?? level }}
            </dt>
            <dd class="mt-1">
                <p
                    v-if="!price.enabled"
                    class="text-[15px] text-slate-600 dark:text-slate-400"
                >
                    No se ofrece
                </p>
                <p
                    v-else-if="offer.pricing_method === 'sum'"
                    class="text-[15px] font-medium text-slate-800 dark:text-slate-200"
                >
                    Suma de sus productos
                </p>
                <p
                    v-else-if="price.monthly_cents === null"
                    class="text-[15px] font-semibold text-amber-800 dark:text-amber-300"
                >
                    Precio pendiente
                </p>
                <p
                    v-else
                    class="text-xl leading-7 font-bold text-slate-950 tabular-nums dark:text-white"
                >
                    {{ money(price.monthly_cents) }}
                    <span
                        class="text-sm font-medium text-slate-600 dark:text-slate-400"
                        >al mes</span
                    >
                </p>
                <p
                    v-if="price.enabled && price.annual_cents !== null"
                    class="mt-0.5 text-sm text-slate-700 tabular-nums dark:text-slate-300"
                >
                    {{ money(price.annual_cents) }} al año
                </p>
            </dd>
        </div>
    </dl>
</template>
