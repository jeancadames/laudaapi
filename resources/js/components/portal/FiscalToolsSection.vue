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
import { Link } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarDays,
    ChevronRight,
    ClipboardCheck,
    FileText,
    Wrench,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import { portalButton } from '@/components/portal/buttons';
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
        <ul
            class="divide-y divide-slate-200/80 rounded-2xl border border-slate-200/80 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-950"
        >
            <li
                v-for="tool in tools"
                :key="tool.key"
                class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5"
            >
                <div class="flex min-w-0 items-start gap-3">
                    <span
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"
                    >
                        <component
                            :is="iconFor(tool.key)"
                            class="h-5 w-5"
                            aria-hidden="true"
                        />
                    </span>
                    <span class="min-w-0">
                        <span
                            class="block font-semibold break-words text-slate-950 dark:text-white"
                        >
                            {{ tool.title }}
                        </span>
                        <span
                            v-if="tool.description"
                            class="block text-sm leading-6 text-slate-600 dark:text-slate-400"
                        >
                            {{ tool.description }}
                        </span>
                    </span>
                </div>
                <Link
                    v-if="tool.launch_url"
                    :href="tool.launch_url"
                    class="w-full shrink-0 sm:w-auto"
                    :class="portalButton.secondary"
                    :aria-label="`Abrir ${tool.title}`"
                >
                    Abrir
                    <ChevronRight class="h-4 w-4" aria-hidden="true" />
                </Link>
            </li>
        </ul>
    </PortalSection>
</template>
