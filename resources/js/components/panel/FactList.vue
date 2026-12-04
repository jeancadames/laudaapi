<script setup lang="ts">
/**
 * Ficha de solo lectura: un dato por línea, con su nombre a la izquierda y el
 * valor a la derecha (en el teléfono, uno debajo del otro). Los datos vacíos
 * no se muestran: una ficha llena de rayas no dice nada.
 */
import { computed } from 'vue';
import { panelCard } from './ui';

export type Fact = {
    label: string;
    value?: string | number | null;
    /** Con `href`, el valor es un enlace (correo, teléfono, otra pantalla). */
    href?: string | null;
    /** Para códigos y referencias que se copian tal cual. */
    code?: boolean;
};

const props = defineProps<{ facts: Fact[]; title?: string }>();

const shown = computed(() =>
    props.facts.filter(
        (fact) =>
            fact.value !== null &&
            fact.value !== undefined &&
            String(fact.value).trim() !== '',
    ),
);
</script>

<template>
    <section v-if="shown.length" :class="panelCard">
        <h3
            v-if="title"
            class="border-b border-slate-200/80 px-5 py-3.5 text-base font-semibold text-slate-950 dark:border-slate-800 dark:text-white"
        >
            {{ title }}
        </h3>
        <dl class="divide-y divide-slate-200/80 dark:divide-slate-800">
            <div
                v-for="fact in shown"
                :key="fact.label"
                class="grid gap-x-6 gap-y-0.5 px-5 py-3.5 sm:grid-cols-[13rem_minmax(0,1fr)]"
            >
                <dt
                    class="text-sm leading-6 text-slate-600 dark:text-slate-400"
                >
                    {{ fact.label }}
                </dt>
                <dd
                    class="text-[15px] leading-6 font-medium break-words text-slate-950 dark:text-white"
                    :class="
                        fact.code
                            ? 'font-mono text-sm break-all whitespace-pre-wrap'
                            : ''
                    "
                >
                    <a
                        v-if="fact.href"
                        :href="fact.href"
                        class="-my-2.5 inline-flex min-h-11 items-center rounded underline decoration-slate-400 underline-offset-4 hover:decoration-slate-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:hover:decoration-white"
                        >{{ fact.value }}</a
                    >
                    <template v-else>{{ fact.value }}</template>
                </dd>
            </div>
        </dl>
    </section>
</template>
