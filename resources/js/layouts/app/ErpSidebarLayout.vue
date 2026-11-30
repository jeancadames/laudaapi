<script setup lang="ts">
/**
 * Herramientas internas (/erp/*): mismo marco que el portal —menú lateral,
 * empresa activa y migas desde Inicio—, sin el menú propio del antiguo
 * LaudaERP. El estado DGII solo aparece en las herramientas fiscales.
 */
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import DgiiTokenBadge from '@/components/erp/DgiiTokenBadge.vue';
import { TooltipProvider } from '@/components/ui/tooltip';
import AppSidebarLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItem } from '@/types';

type Props = { breadcrumbs?: BreadcrumbItem[] };
withDefaults(defineProps<Props>(), { breadcrumbs: () => [] });

const page = usePage();

const showDgii = computed(() =>
    /^\/erp\/services\/(certificacion-emisor|api-facturacion)(\/|\?|$)/.test(
        page.url,
    ),
);
</script>

<template>
    <TooltipProvider>
        <AppSidebarLayout :breadcrumbs="breadcrumbs">
            <template #header-actions>
                <DgiiTokenBadge v-if="showDgii" />
            </template>
            <slot />
        </AppSidebarLayout>
    </TooltipProvider>
</template>
