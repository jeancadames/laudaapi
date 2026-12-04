<script setup lang="ts">
/**
 * Pestañas del área abierta: las páginas hermanas, siempre en el mismo sitio
 * (debajo de la barra superior). Solo aparecen cuando el área tiene más de
 * una página. En móvil se desplazan de lado y la pestaña abierta queda a la
 * vista; en pantallas anchas, si no caben en una línea, ocupan dos.
 */
import { Link } from '@inertiajs/vue3';
import { nextTick, onMounted, ref, watch } from 'vue';
import PendingCount from '@/components/panel/PendingCount.vue';
import { usePanelNavigation } from '@/composables/usePanelNavigation';

const { activeArea, activeTab, tabPending } = usePanelNavigation();
const strip = ref<HTMLElement | null>(null);

async function revealActive() {
    await nextTick();
    const current = strip.value?.querySelector<HTMLElement>(
        '[aria-current="page"]',
    );
    const container = strip.value;
    if (!current || !container) return;

    // Solo se mueve la tira, nunca la página.
    const offset =
        current.offsetLeft - (container.clientWidth - current.offsetWidth) / 2;
    container.scrollLeft = Math.max(0, offset);
}

onMounted(revealActive);
watch(() => activeTab.value?.href, revealActive);
</script>

<template>
    <nav
        v-if="activeArea && activeArea.tabs.length > 1"
        :aria-label="`Páginas de ${activeArea.title}`"
        class="border-b border-slate-200/80 bg-white dark:border-white/5 dark:bg-[#0a0a0a]"
    >
        <div
            ref="strip"
            class="mx-auto flex w-full max-w-6xl items-center gap-1.5 overflow-x-auto px-4 py-2.5 [scrollbar-width:none] sm:px-6 md:flex-wrap md:overflow-visible lg:px-8 [&::-webkit-scrollbar]:hidden"
        >
            <Link
                v-for="tab in activeArea.tabs"
                :key="tab.href"
                :href="tab.href"
                :aria-current="
                    tab.href === activeTab?.href ? 'page' : undefined
                "
                class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[15px] font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 md:min-h-10"
                :class="
                    tab.href === activeTab?.href
                        ? 'bg-slate-950 text-white dark:bg-white dark:text-slate-950'
                        : 'text-slate-700 hover:bg-slate-100 hover:text-slate-950 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white'
                "
            >
                {{ tab.title }}
                <PendingCount
                    :count="tabPending(tab.href)"
                    compact
                    class="-mr-1.5 ml-2"
                />
            </Link>
        </div>
    </nav>
</template>
