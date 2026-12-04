<script setup lang="ts">
/**
 * Mi cuenta · Apariencia: panel claro, oscuro o como el dispositivo.
 */
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import { panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useHomeCrumb } from '@/composables/useHomeCrumb';
import AppLayout from '@/layouts/AppLayout.vue';
import { edit } from '@/routes/appearance';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    useHomeCrumb(),
    { title: 'Apariencia', href: edit().url },
];
</script>

<template>
    <Head title="Apariencia" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Apariencia"
            description="Elige cómo quieres ver el panel. Cambia al tocar y queda guardado en este navegador."
            width="narrow"
        >
            <div :class="[panelCard, 'px-5 py-5']">
                <AppearanceTabs />
            </div>
        </PortalPage>
    </AppLayout>
</template>
