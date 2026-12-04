<script setup lang="ts">
/**
 * Barra inferior del móvil: las áreas de uso diario con icono y nombre, al
 * alcance del pulgar. «Menú» abre el menú completo (las demás áreas, la
 * empresa y la cuenta).
 */
import { Link } from '@inertiajs/vue3';
import { Menu } from 'lucide-vue-next';
import { computed } from 'vue';
import PendingCount from '@/components/panel/PendingCount.vue';
import { useSidebar } from '@/components/ui/sidebar';
import { usePanelNavigation } from '@/composables/usePanelNavigation';

const { areas, activeArea, areaPending } = usePanelNavigation();
const { toggleSidebar, openMobile } = useSidebar();

const shortcuts = computed(() =>
    areas.value.filter((area) => area.primary).slice(0, 4),
);

/** Pendientes de las áreas que no caben en la barra: se avisan en «Menú». */
const menuPending = computed(() =>
    areas.value
        .filter(
            (area) => !shortcuts.value.some((item) => item.key === area.key),
        )
        .reduce((sum, area) => sum + areaPending(area), 0),
);

/** El área abierta no está en la barra: se marca «Menú». */
const inMenu = computed(
    () =>
        !!activeArea.value &&
        !shortcuts.value.some((area) => area.key === activeArea.value?.key),
);

const itemClass =
    'relative flex min-h-[3.75rem] min-w-0 flex-1 flex-col items-center justify-center gap-1 px-1 text-[11px] leading-none font-semibold focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-slate-500';
</script>

<template>
    <nav
        v-if="shortcuts.length"
        aria-label="Accesos principales"
        class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden dark:border-white/10 dark:bg-[#0a0a0a]/95"
    >
        <div class="flex items-stretch">
            <Link
                v-for="area in shortcuts"
                :key="area.key"
                :href="area.href"
                :aria-current="
                    area.key === activeArea?.key ? 'page' : undefined
                "
                :class="[
                    itemClass,
                    area.key === activeArea?.key
                        ? 'text-slate-950 dark:text-white'
                        : 'text-slate-600 dark:text-slate-400',
                ]"
            >
                <span
                    v-if="area.key === activeArea?.key"
                    class="absolute inset-x-5 top-0 h-[3px] rounded-b-full bg-[#F53003]"
                    aria-hidden="true"
                />
                <span class="relative">
                    <component
                        :is="area.icon"
                        class="size-6"
                        :class="
                            area.key === activeArea?.key ? 'text-[#E02A00]' : ''
                        "
                        aria-hidden="true"
                    />
                    <PendingCount
                        :count="areaPending(area)"
                        compact
                        class="absolute -top-1.5 left-3.5 ring-2 ring-white dark:ring-[#0a0a0a]"
                    />
                </span>
                <span class="max-w-full truncate">{{ area.short }}</span>
            </Link>

            <button
                type="button"
                :aria-expanded="openMobile"
                :aria-label="
                    menuPending
                        ? `Abrir el menú completo, ${menuPending} ${menuPending === 1 ? 'pendiente' : 'pendientes'}`
                        : 'Abrir el menú completo'
                "
                :class="[
                    itemClass,
                    inMenu
                        ? 'text-slate-950 dark:text-white'
                        : 'text-slate-600 dark:text-slate-400',
                ]"
                @click="toggleSidebar"
            >
                <span
                    v-if="inMenu"
                    class="absolute inset-x-5 top-0 h-[3px] rounded-b-full bg-[#F53003]"
                    aria-hidden="true"
                />
                <span class="relative">
                    <Menu
                        class="size-6"
                        :class="inMenu ? 'text-[#E02A00]' : ''"
                        aria-hidden="true"
                    />
                    <PendingCount
                        :count="menuPending"
                        compact
                        class="absolute -top-1.5 left-3.5 ring-2 ring-white dark:ring-[#0a0a0a]"
                    />
                </span>
                <span>Menú</span>
            </button>
        </div>
    </nav>
</template>
