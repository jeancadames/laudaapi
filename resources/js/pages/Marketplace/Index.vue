<script setup lang="ts">
/**
 * Catálogo público y ficha de cada solución. Las anclas del catálogo
 * siguen disponibles en /servicios.
 */
import { Head } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, ArrowUpRight, Check, Compass } from 'lucide-vue-next';
import { computed } from 'vue';
import { publicButton, surface } from '@/components/public/publicUi';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { formatMoney } from '@/lib/portalFormat';
import { requestContact } from '@/lib/publicRequests';
import {
    sectorSolutions,
    solutionAreas,
    solutionByKey,
    solutionHref,
    solutionsInArea,
} from '@/lib/publicSolutions';

const props = withDefaults(
    defineProps<{
        canRegister?: boolean;
        /** Catálogo histórico de Laravel. */
        catalog?: unknown[];
        selectedSolution?: { key: string; visibility: 'main' | 'on_request' };
        publicPrices?: {
            currency: string;
            products: Record<
                string,
                {
                    name: string;
                    tiers: {
                        name: string;
                        monthly: number;
                        yearly: number | null;
                        setup: number | null;
                    }[];
                }
            >;
        } | null;
    }>(),
    { canRegister: true, catalog: () => [] },
);

const mainSolution = computed(() =>
    props.selectedSolution?.visibility === 'main'
        ? solutionByKey(props.selectedSolution.key)
        : undefined,
);
const onRequestSolution = computed(() =>
    props.selectedSolution?.visibility === 'on_request'
        ? sectorSolutions.find((solution) => solution.id === props.selectedSolution?.key)
        : undefined,
);
const detail = computed(() => mainSolution.value ?? onRequestSolution.value);
const pricedProducts = computed(() => {
    const products = props.publicPrices?.products ?? {};
    return Object.entries(products).filter(
        ([key]) =>
            !props.selectedSolution ||
            key === props.selectedSolution.key ||
            (props.selectedSolution.key === 'ecf' && key === 'facil'),
    );
});
const visibleAreas = computed(() =>
    props.selectedSolution
        ? solutionAreas.filter((area) => area.key === mainSolution.value?.area)
        : solutionAreas,
);
const visibleSectors = computed(() =>
    props.selectedSolution
        ? onRequestSolution.value ? [onRequestSolution.value] : []
        : sectorSolutions,
);

function visibleSolutions(area: string) {
    return mainSolution.value ? [mainSolution.value] : solutionsInArea(area);
}

function askDemo(event: MouseEvent, key: string) {
    event.preventDefault();
    requestContact('demo', key);
}

function askInfo(event: MouseEvent, key: string) {
    event.preventDefault();
    requestContact('consulta', key);
}
</script>

<template>
    <Head :title="detail?.name ?? 'Soluciones'">
        <meta
            name="description"
            :content="detail?.description ?? 'Catálogo de soluciones LAUDA: Social, CRM, POS, BYS, facturación electrónica e-CF y Cumplimiento. Pide una demo o una consulta.'"
        />
    </Head>

    <PublicLayout :can-register="canRegister">
        <section class="pt-10 pb-10 sm:pt-14">
            <div :class="surface.container">
                <a
                    v-if="selectedSolution"
                    href="/servicios"
                    :class="publicButton.link"
                >
                    <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                    Ver todas las soluciones
                </a>
                <p v-else :class="surface.eyebrow">Catálogo</p>
                <h1
                    class="mt-2 text-4xl font-semibold tracking-tight text-balance text-slate-950 sm:text-5xl"
                >
                    {{ detail?.name ?? 'Soluciones LAUDA' }}
                </h1>
                <p v-if="!selectedSolution" :class="[surface.lead, 'mt-4 max-w-2xl text-lg']">
                    Elige por área lo que tu empresa necesita. Cada solución
                    funciona por sí sola, se conecta con las demás y se
                    administra desde tu portal.
                </p>

                <nav v-if="!selectedSolution" aria-label="Áreas del catálogo" class="mt-8">
                    <ul class="flex flex-wrap gap-2">
                        <li v-for="area in solutionAreas" :key="area.key">
                            <a
                                :href="`#${area.key}`"
                                class="inline-flex min-h-10 items-center rounded-full border border-slate-300 bg-white px-4 text-sm font-medium text-slate-800 transition-colors hover:border-slate-500 hover:text-slate-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500"
                            >
                                {{ area.title }}
                            </a>
                        </li>
                        <li>
                            <a
                                href="#bajo-solicitud"
                                class="inline-flex min-h-10 items-center rounded-full border border-slate-300 bg-white px-4 text-sm font-medium text-slate-800 transition-colors hover:border-slate-500 hover:text-slate-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500"
                            >
                                Bajo solicitud
                            </a>
                        </li>
                        <li v-if="pricedProducts.length">
                            <a
                                href="#precios"
                                class="inline-flex min-h-10 items-center rounded-full border border-slate-300 bg-white px-4 text-sm font-medium text-slate-800 transition-colors hover:border-slate-500 hover:text-slate-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500"
                            >
                                Precios
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        </section>

        <section
            v-if="pricedProducts.length"
            id="precios"
            aria-labelledby="precios-titulo"
            class="scroll-mt-20 py-8 sm:py-10"
        >
            <div :class="surface.container">
                <div class="border-b border-slate-200 pb-4">
                    <h2
                        id="precios-titulo"
                        class="text-xl font-semibold text-slate-950 sm:text-2xl"
                    >
                        Precios
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Por empresa, antes de impuestos. Las anualidades se pagan por adelantado.
                    </p>
                </div>
                <div class="divide-y divide-slate-200">
                    <div
                        v-for="[key, product] in pricedProducts"
                        :key="key"
                        class="grid gap-3 py-5 sm:grid-cols-[minmax(9rem,1fr)_2fr] sm:gap-6"
                    >
                        <h3 class="text-base font-semibold text-slate-950">
                            {{ product.name }}
                        </h3>
                        <ul class="space-y-3">
                            <li
                                v-for="tier in product.tiers"
                                :key="tier.name"
                                class="text-sm"
                            >
                                <p class="text-slate-800">{{ tier.name }}</p>
                                <p class="mt-0.5 flex flex-wrap gap-x-3 gap-y-1 tabular-nums">
                                    <span class="font-semibold text-slate-950">
                                        {{
                                            tier.monthly === 0
                                                ? 'Gratis'
                                                : `${formatMoney(tier.monthly, publicPrices?.currency)} / mes`
                                        }}
                                    </span>
                                    <span v-if="tier.yearly" class="text-slate-600">
                                        {{ formatMoney(tier.yearly, publicPrices?.currency) }} / año
                                    </span>
                                    <span v-if="tier.setup" class="text-slate-600">
                                        Puesta en marcha {{ formatMoney(tier.setup, publicPrices?.currency) }}
                                    </span>
                                </p>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section
            v-for="area in visibleAreas"
            :id="area.key"
            :key="area.key"
            :aria-labelledby="`${area.key}-titulo`"
            class="scroll-mt-20 py-8 sm:py-10"
        >
            <div :class="surface.container">
                <div
                    class="flex flex-col gap-1 border-b border-slate-200 pb-4 sm:flex-row sm:items-baseline sm:justify-between"
                >
                    <h2
                        :id="`${area.key}-titulo`"
                        class="text-xl font-semibold text-slate-950 sm:text-2xl"
                    >
                        {{ area.title }}
                    </h2>
                    <p class="text-base text-slate-600">{{ area.summary }}</p>
                </div>

                <div class="mt-6 grid gap-4">
                    <article
                        v-for="solution in visibleSolutions(area.key)"
                        :id="solution.key"
                        :key="solution.key"
                        :aria-labelledby="`${solution.key}-nombre`"
                        class="scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-6 transition-shadow target:shadow-[0_0_0_3px_rgb(220_38_38/0.25)] sm:p-8"
                    >
                        <div
                            class="grid gap-6 lg:grid-cols-[1.1fr_1fr] lg:gap-10"
                        >
                            <div class="flex flex-col">
                                <div class="flex items-center gap-3">
                                    <span
                                        :class="[
                                            'flex h-11 w-11 items-center justify-center rounded-xl',
                                            solution.accentSoft,
                                        ]"
                                    >
                                        <component
                                            :is="solution.icon"
                                            class="h-5 w-5"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <div>
                                        <h3
                                            :id="`${solution.key}-nombre`"
                                            class="text-xl font-semibold text-slate-950"
                                        >
                                            <a v-if="!selectedSolution" :href="solutionHref(solution.key)" class="hover:underline">
                                                {{ solution.name }}
                                            </a>
                                            <template v-else>{{ solution.name }}</template>
                                        </h3>
                                        <p class="text-sm text-slate-600">
                                            {{ solution.summary }}
                                        </p>
                                    </div>
                                </div>

                                <p
                                    class="mt-5 text-base leading-relaxed text-slate-700"
                                >
                                    {{ solution.description }}
                                </p>

                                <div
                                    class="mt-6 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center lg:mt-auto lg:pt-6"
                                >
                                    <a
                                        href="#contacto"
                                        :class="publicButton.primary"
                                        @click="askDemo($event, solution.key)"
                                    >
                                        Solicitar demo de {{ solution.name }}
                                    </a>
                                    <a
                                        :href="solution.site"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        :class="[
                                            publicButton.link,
                                            'justify-center sm:ml-2',
                                        ]"
                                    >
                                        Sitio de {{ solution.name }}
                                        <ArrowUpRight
                                            class="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                        <span class="sr-only"
                                            >(se abre en otra pestaña)</span
                                        >
                                    </a>
                                </div>
                            </div>

                            <div
                                class="grid content-start gap-6 border-t border-slate-200 pt-6 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-10"
                            >
                                <div>
                                    <h4
                                        class="text-sm font-semibold text-slate-950"
                                    >
                                        Incluye
                                    </h4>
                                    <ul
                                        class="mt-3 grid gap-2.5 sm:grid-cols-2"
                                    >
                                        <li
                                            v-for="item in solution.includes"
                                            :key="item"
                                            class="flex items-start gap-2.5 text-sm text-slate-700"
                                        >
                                            <Check
                                                class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600"
                                                aria-hidden="true"
                                            />
                                            {{ item }}
                                        </li>
                                    </ul>
                                </div>

                                <div>
                                    <h4
                                        class="text-sm font-semibold text-slate-950"
                                    >
                                        Se conecta con
                                    </h4>
                                    <ul class="mt-3 flex flex-wrap gap-2">
                                        <li
                                            v-for="key in solution.connects"
                                            :key="key"
                                        >
                                            <a
                                                :href="solutionHref(key)"
                                                class="inline-flex min-h-9 items-center gap-2 rounded-full border border-slate-200 bg-[#F7F7F5] px-3 text-sm font-medium text-slate-900 hover:border-slate-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500"
                                            >
                                                <span
                                                    :class="[
                                                        'h-2 w-2 rounded-full',
                                                        solutionByKey(key)
                                                            ?.accent,
                                                    ]"
                                                    aria-hidden="true"
                                                />
                                                {{ solutionByKey(key)?.name }}
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <section
            v-if="visibleSectors.length"
            id="bajo-solicitud"
            aria-labelledby="bajo-solicitud-titulo"
            class="scroll-mt-20 py-8 sm:py-10"
        >
            <div :class="surface.container">
                <div
                    class="flex flex-col gap-1 border-b border-slate-200 pb-4 sm:flex-row sm:items-baseline sm:justify-between"
                >
                    <h2
                        id="bajo-solicitud-titulo"
                        class="text-xl font-semibold text-slate-950 sm:text-2xl"
                    >
                        Bajo solicitud
                    </h2>
                    <p class="text-base text-slate-600">
                        Para necesidades internas o sectores concretos.
                    </p>
                </div>

                <ul class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li
                        v-for="item in visibleSectors"
                        :id="item.id"
                        :key="item.id"
                        class="flex scroll-mt-24 flex-col rounded-2xl border border-slate-200 bg-white p-5 target:shadow-[0_0_0_3px_rgb(220_38_38/0.25)]"
                    >
                        <div class="flex items-center gap-3">
                            <component
                                :is="item.icon"
                                class="h-5 w-5 text-slate-500"
                                aria-hidden="true"
                            />
                            <h3 class="text-base font-semibold text-slate-950">
                                <a v-if="!selectedSolution" :href="solutionHref(item.id)" class="hover:underline">
                                    {{ item.name }}
                                </a>
                                <template v-else>{{ item.name }}</template>
                            </h3>
                        </div>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ item.category }}
                        </p>
                        <p
                            class="mt-3 flex-1 text-sm leading-relaxed text-slate-700"
                        >
                            {{ item.description }}
                        </p>
                        <a
                            href="#contacto"
                            :class="[publicButton.secondary, 'mt-4 w-full']"
                            @click="askInfo($event, item.id)"
                        >
                            Pedir información
                        </a>
                    </li>
                </ul>
            </div>
        </section>

        <section
            v-if="!selectedSolution"
            aria-labelledby="catalogo-360-titulo"
            class="pt-8 pb-4 sm:pt-10"
        >
            <div :class="surface.container">
                <div
                    class="flex flex-col gap-6 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8 md:flex-row md:items-center md:justify-between"
                >
                    <div class="flex items-start gap-4">
                        <span
                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700"
                        >
                            <Compass class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div>
                            <h2
                                id="catalogo-360-titulo"
                                class="text-lg font-semibold text-slate-950"
                            >
                                ¿No sabes qué necesitas?
                            </h2>
                            <p class="mt-1 max-w-xl text-base text-slate-600">
                                Con el Diagnóstico LAUDA 360 revisamos tu
                                empresa y te recomendamos por dónde empezar.
                                Solicitarlo no tiene costo.
                            </p>
                        </div>
                    </div>
                    <a
                        href="/#diagnostico"
                        :class="[publicButton.dark, 'shrink-0']"
                    >
                        Pedir el diagnóstico
                        <ArrowRight class="h-4 w-4" aria-hidden="true" />
                    </a>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
