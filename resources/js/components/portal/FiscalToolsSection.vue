<script setup lang="ts">
/**
 * Herramientas fiscales del portal (contrato C5/C9: grupo
 * `herramientas_fiscales`, `integration: internal`, `connection_action: open`).
 *
 * Se muestran aparte de las aplicaciones: se abren dentro del portal (sin
 * icono de enlace externo) y sus nombres se parecen a los de e-CF o
 * Cumplimiento, así que cada una lleva una línea que dice para qué sirve.
 * El servidor decide quién ve cada herramienta (Certificación solo para
 * quien administra) y vuelve a comprobarlo al abrir.
 */
import {
    BadgeCheck,
    CalendarDays,
    ClipboardCheck,
    FileText,
    Wrench,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import PortalSection from '@/components/portal/PortalSection.vue';

type Tool = {
    key: string;
    title: string;
    description?: string | null;
    launch_url: string | null;
};

defineProps<{ tools: Tool[] }>();

const icons: Record<string, Component> = {
    facturacion: FileText,
    certificacion: BadgeCheck,
    calendario: CalendarDays,
    cumplimiento_fiscal: ClipboardCheck,
};

const iconFor = (key: string) => icons[key] ?? Wrench;
</script>

<template>
    <PortalSection
        v-if="tools.length"
        heading-id="fiscal-tools-title"
        title="Herramientas fiscales"
        :count="tools.length"
        description="Se abren aquí, dentro de tu portal."
    >
        <DataList>
            <DataRow
                v-for="tool in tools"
                :key="tool.key"
                :href="tool.launch_url"
            >
                <template #lead>
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"
                    >
                        <component
                            :is="iconFor(tool.key)"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                </template>
                <template #title>{{ tool.title }}</template>
                <template v-if="tool.description" #meta>{{
                    tool.description
                }}</template>
            </DataRow>
        </DataList>
    </PortalSection>
</template>
