<script setup lang="ts">
/**
 * Entradas del menú lateral: una por área, con letra y zona de toque
 * grandes. El área abierta se marca con fondo, barra roja y texto blanco.
 */
import { Link } from '@inertiajs/vue3';
import PendingCount from '@/components/panel/PendingCount.vue';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { usePanelNavigation } from '@/composables/usePanelNavigation';
import type { PanelArea } from '@/lib/panelAreas';

defineProps<{
    areas: PanelArea[];
    activeKey?: string | null;
    label: string;
}>();

const { areaPending } = usePanelNavigation();
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <nav :aria-label="label">
            <SidebarMenu class="gap-1">
                <SidebarMenuItem v-for="area in areas" :key="area.key">
                    <Link
                        :href="area.href"
                        :title="area.title"
                        :aria-current="
                            area.key === activeKey ? 'page' : undefined
                        "
                        class="group/area relative flex min-h-11 w-full items-center gap-3 rounded-xl px-3 text-[15px] font-semibold transition-colors duration-150 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-white/60"
                        :class="
                            area.key === activeKey
                                ? 'bg-white/12 text-white'
                                : 'text-white/75 hover:bg-white/8 hover:text-white'
                        "
                    >
                        <span
                            v-if="area.key === activeKey"
                            class="absolute inset-y-2 left-0 w-1 rounded-full bg-[#F53003] group-data-[collapsible=icon]:hidden"
                            aria-hidden="true"
                        />
                        <span class="relative shrink-0">
                            <component
                                :is="area.icon"
                                class="size-5"
                                :class="
                                    area.key === activeKey
                                        ? 'text-[#FF6A45]'
                                        : 'text-white/60 group-hover/area:text-white'
                                "
                                aria-hidden="true"
                            />
                            <!-- Menú contraído: un punto avisa de que hay pendientes. -->
                            <span
                                v-if="areaPending(area) > 0"
                                class="absolute -top-1 -right-1 hidden size-2.5 rounded-full bg-red-500 ring-2 ring-slate-900 group-data-[collapsible=icon]:block"
                                aria-hidden="true"
                            />
                        </span>
                        <span
                            class="min-w-0 flex-1 truncate group-data-[collapsible=icon]:hidden"
                        >
                            {{ area.title }}
                        </span>
                        <PendingCount
                            :count="areaPending(area)"
                            class="group-data-[collapsible=icon]:hidden"
                        />
                    </Link>
                </SidebarMenuItem>
            </SidebarMenu>
        </nav>
    </SidebarGroup>
</template>
