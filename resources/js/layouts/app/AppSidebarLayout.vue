<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import BottomNav from '@/components/panel/BottomNav.vue';
import SectionTabs from '@/components/panel/SectionTabs.vue';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent
            variant="sidebar"
            class="lauda-app-surface overflow-x-hidden border-l border-slate-200/80 bg-white shadow-[-4px_0_24px_rgba(0,0,0,0.06)] dark:border-white/5 dark:bg-[#0a0a0a] dark:shadow-[-4px_0_24px_rgba(0,0,0,0.3)]"
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs">
                <template #actions>
                    <slot name="header-actions" />
                </template>
            </AppSidebarHeader>
            <SectionTabs />
            <slot />
            <!-- Hueco para que la barra inferior del móvil no tape el final. -->
            <div
                class="h-[calc(3.75rem+env(safe-area-inset-bottom))] shrink-0 md:hidden"
                aria-hidden="true"
            />
            <BottomNav />
        </AppContent>
    </AppShell>
</template>
