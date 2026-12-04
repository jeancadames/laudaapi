<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Building2, ChevronDown, ChevronLeft } from 'lucide-vue-next';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger, useSidebar } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

const props = withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    { breadcrumbs: () => [] },
);

/** En móvil las migas no caben: queda un «‹ nivel anterior». */
const parentCrumb = computed(() =>
    props.breadcrumbs.length > 1
        ? props.breadcrumbs[props.breadcrumbs.length - 2]
        : null,
);

const page = usePage();
const { isMobile, state, toggleSidebar } = useSidebar();

/** Con varias empresas, la etiqueta abre el menú, donde está el selector. */
const canSwitch = computed(
    () =>
        ((page.props.availableCompanies as unknown[] | undefined) ?? [])
            .length > 1,
);

/**
 * La empresa activa se ve siempre: en la tarjeta del menú lateral y, cuando
 * ese menú está oculto (móvil) o contraído, aquí en la barra.
 */
const companyName = computed(
    () =>
        ((page.props as { activeCompany?: { name?: string } | null })
            .activeCompany?.name ?? '') as string,
);
const showCompany = computed(
    () =>
        !!companyName.value && (isMobile.value || state.value === 'collapsed'),
);
</script>

<template>
    <header
        class="flex h-14 shrink-0 items-center gap-2 border-b border-black/5 bg-white/95 px-4 backdrop-blur-sm sm:px-6 lg:px-8 dark:border-white/5 dark:bg-[#0a0a0a]/95"
    >
        <SidebarTrigger
            class="-ml-2 hidden size-10 text-slate-600 hover:text-slate-950 md:inline-flex dark:text-slate-300 dark:hover:text-white [&_svg]:size-5"
            aria-label="Abrir o cerrar el menú"
        />

        <div class="flex shrink-0 items-center gap-1.5 md:hidden">
            <svg
                xmlns="http://www.w3.org/2000/svg"
                viewBox="0 0 30 30"
                class="h-5 w-5 text-[#F53003]"
                fill="currentColor"
                aria-hidden="true"
            >
                <defs>
                    <clipPath id="clip-laudaapi-topbar">
                        <path
                            d="M 1.964844 5 L 28.027344 5 L 28.027344 29.03125 L 1.964844 29.03125 Z"
                        />
                    </clipPath>
                </defs>
                <g clip-path="url(#clip-laudaapi-topbar)">
                    <path
                        d="M 10.90625 7.480469 C 5.839844 8.390625 1.964844 12.847656 1.964844 18.167969 C 1.964844 24.140625 6.851562 29.027344 12.824219 29.027344 L 28.027344 29.027344 L 23.683594 24.683594 L 12.824219 24.683594 C 9.242188 24.683594 6.308594 21.75 6.308594 18.167969 C 6.308594 14.585938 9.242188 11.652344 12.824219 11.652344 L 14.996094 11.652344 L 14.996094 5.019531 L 10.652344 7.527344 Z"
                    />
                </g>
                <path
                    d="M 19.339844 7.308594 C 19.339844 10.203125 19.339844 13.101562 19.339844 15.996094 L 12.824219 15.996094 C 11.628906 15.996094 10.652344 16.972656 10.652344 18.167969 C 10.652344 19.363281 11.628906 20.339844 12.824219 20.339844 L 23.683594 20.339844 C 23.683594 15.996094 23.683594 11.652344 23.683594 7.308594 L 23.683594 0.00390625 L 19.339844 2.511719 Z"
                />
            </svg>
        </div>

        <template v-if="breadcrumbs && breadcrumbs.length > 0">
            <span
                class="hidden text-slate-200 sm:inline dark:text-slate-700"
                aria-hidden="true"
                >/</span
            >
            <div class="hidden min-w-0 sm:block">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </div>
            <Link
                v-if="parentCrumb"
                :href="parentCrumb.href"
                class="flex min-h-9 min-w-0 items-center gap-1 rounded-md text-sm font-medium text-slate-600 hover:text-slate-950 focus-visible:outline-2 focus-visible:outline-slate-400 sm:hidden dark:text-slate-300"
            >
                <ChevronLeft class="h-4 w-4 shrink-0" aria-hidden="true" />
                <span class="truncate">{{ parentCrumb.title }}</span>
            </Link>
        </template>

        <div class="ml-auto flex min-w-0 items-center gap-2">
            <component
                :is="canSwitch ? 'button' : 'p'"
                v-if="showCompany"
                :type="canSwitch ? 'button' : undefined"
                :aria-label="
                    canSwitch
                        ? `Empresa: ${companyName}. Cambiar de empresa`
                        : undefined
                "
                class="flex min-w-0 items-center gap-1.5 rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200"
                :class="
                    canSwitch
                        ? 'min-h-9 hover:bg-slate-200 focus-visible:outline-2 focus-visible:outline-slate-400 dark:hover:bg-slate-700'
                        : ''
                "
                @click="canSwitch && toggleSidebar()"
            >
                <Building2 class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                <span class="sr-only">Empresa:</span>
                <span class="truncate">{{ companyName }}</span>
                <ChevronDown
                    v-if="canSwitch"
                    class="h-3.5 w-3.5 shrink-0"
                    aria-hidden="true"
                />
            </component>
            <slot name="actions" />
        </div>
    </header>
</template>
