<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

import NavUser from '@/components/NavUser.vue';
import NavAreas from '@/components/panel/NavAreas.vue';
import CompanySwitcher from '@/components/portal/CompanySwitcher.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import {
    publishPanelNavigation,
    usePanelNavigation,
} from '@/composables/usePanelNavigation';
import { navigationByRole } from '@/config/navigationByRole';
import { buildPanelAreas, type PanelLane } from '@/lib/panelAreas';
import type { NavItem } from '@/types';
import { mapToNavItems } from '@/utils/mapToNavItems';

type ActiveCompany = {
    id: number;
    name: string;
    slug: string;
    ws_subdomain: string | null;
    tax_id: number | null;
} | null;

type TenantAccess = {
    mode?: 'platform.admin' | 'subscriber.admin' | 'subscriber.user';
    pivot_role?: string | null;
    tenant_admin?: boolean;
    can_browse_store?: boolean;
    can_manage_billing?: boolean;
    can_launch_apps?: boolean;
};

type Lauda360Context = {
    company_id: number;
    active_capabilities: string[];
} | null;

type SidebarSection = {
    title?: string;
    items: NavItem[];
};

const page = usePage();
const user = computed(() => (page.props as any)?.auth?.user ?? null);
const role = computed(() => String(user.value?.role ?? '').toLowerCase());
const isAdmin = computed(() => role.value === 'admin');

const tenantAccess = computed<TenantAccess>(
    () => (user.value?.tenant_access ?? {}) as TenantAccess,
);

const tenantMode = computed(() =>
    String(tenantAccess.value?.mode ?? 'subscriber.user'),
);

const activeCompany = computed(
    () => (page.props as any)?.activeCompany as ActiveCompany,
);

const companyName = computed(() => activeCompany.value?.name ?? '');
const companyTaxId = computed(() => activeCompany.value?.tax_id ?? '');

const lauda360 = computed(
    () => ((page.props as any)?.lauda360 ?? null) as Lauda360Context,
);

const hasActiveCapability = (capabilityKey: string): boolean =>
    (lauda360.value?.active_capabilities ?? []).includes(capabilityKey);

const adminMain: NavItem[] = mapToNavItems(navigationByRole.admin.main);
const adminFooter: NavItem[] = mapToNavItems(navigationByRole.admin.footer);
const tenantAdminMain: NavItem[] = mapToNavItems(
    navigationByRole.subscriber_admin.main,
);
const tenantAdminFooter: NavItem[] = mapToNavItems(
    navigationByRole.subscriber_admin.footer,
);
const tenantUserMain: NavItem[] = mapToNavItems(
    navigationByRole.subscriber_user.main,
);
const tenantUserFooter: NavItem[] = mapToNavItems(
    navigationByRole.subscriber_user.footer,
);

function byHrefs(items: NavItem[], hrefs: string[]): NavItem[] {
    return hrefs
        .map((href) => items.find((item) => String(item.href) === href))
        .filter((item): item is NavItem => Boolean(item));
}

const adminSections = computed<SidebarSection[]>(() => [
    { items: byHrefs(adminMain, ['/dashboard']) },
    {
        title: 'Business',
        items: byHrefs(adminMain, [
            '/admin/business-catalog',
            ...(page.props.businessImplementationEnabled ? ['/admin/business-implementations'] : []),
            '/admin/payments',
            '/admin/invoices',
        ]),
    },
    {
        title: 'Servicios',
        items: (page.props.adminServiceCategories ?? []) as NavItem[],
    },
    {
        title: 'Administración',
        items: byHrefs(adminMain, [
            '/admin/company', '/admin/subscribers', '/admin/subscriptions',
            '/admin/requests', '/admin/contacts', '/admin/auditlog', '/admin/errorlog',
        ]),
    },
    {
        title: 'LAUDA 360',
        items: byHrefs(adminMain, [
            '/admin/diagnosis-requests',
            '/admin/transformation-360/implementation-requests',
            '/admin/transformation-360',
            '/admin/transformation-360/data-bi',
            '/admin/branding-evaluations',
        ]),
    },
]);

const tenantAdminSections = computed<SidebarSection[]>(() => {
    const lauda360Hrefs = [
        '/app/diagnostico-360',
        '/app/transformacion-360',
    ];

    if (hasActiveCapability('branding_identity')) {
        lauda360Hrefs.push('/app/branding-identidad');
    }

    lauda360Hrefs.push(
        '/app/transformacion-360/datos-bi',
    );

    // Ordenado por tarea: usar las apps, armar y pagar el paquete, administrar la empresa.
    return [
        {
            items: byHrefs(tenantAdminMain, [
                '/app',
                '/app/control',
                ...(page.props.businessIdentityEnabled ? ['/business/identity'] : []),
            ]),
        },
        {
            title: 'Mi paquete',
            items: byHrefs(tenantAdminMain, [
                ...(page.props.canConfigureBusinessPackage ? ['/app/business/self-service'] : []),
                ...(page.props.businessCommercialEnabled ? ['/app/business/quotes'] : []),
                '/subscriber/subscription',
                '/subscriber/services/my',
                '/subscriber/usage',
            ]),
        },
        {
            title: 'Pagos',
            items: byHrefs(tenantAdminMain, [
                '/subscriber/invoices',
                '/subscriber/payments',
                '/subscriber/payment-methods',
            ]),
        },
        {
            title: 'Mi empresa',
            items: byHrefs(tenantAdminMain, [
                '/subscriber/company',
                '/subscriber/users',
                '/subscriber/security',
            ]),
        },
        {
            title: 'LAUDA 360',
            items: byHrefs(tenantAdminMain, lauda360Hrefs),
        },
    ];
});

const tenantUserSections = computed<SidebarSection[]>(() => [
    {
        items: byHrefs(tenantUserMain, ['/app']),
    },
    ...(page.props.businessIdentityEnabled ? [{
        title: 'Business',
        items: byHrefs(tenantAdminMain, ['/business/identity']),
    }] : []),
]);

const sections = computed<SidebarSection[]>(() => {
    if (isAdmin.value) return adminSections.value;
    if (tenantMode.value === 'subscriber.admin')
        return tenantAdminSections.value;
    return tenantUserSections.value;
});

const footerNavItems = computed<NavItem[]>(() => {
    if (isAdmin.value) return adminFooter;
    if (tenantMode.value === 'subscriber.admin') return tenantAdminFooter;
    return tenantUserFooter;
});

const homeHref = computed(() => (isAdmin.value ? '/dashboard' : '/app'));

const brandCaption = computed(() => {
    if (isAdmin.value) return 'ADMINISTRACIÓN';
    return 'MI EMPRESA';
});

/*
 * El menú muestra áreas, no páginas sueltas. Las páginas que ve cada persona
 * siguen saliendo de `sections` (arriba); aquí solo se agrupan y se publican
 * para las pestañas de cada área y la barra inferior del móvil.
 */
const lane = computed<PanelLane>(() => {
    if (isAdmin.value) return 'admin';
    return tenantMode.value === 'subscriber.admin'
        ? 'tenant_admin'
        : 'tenant_user';
});

const areas = computed(() =>
    buildPanelAreas(lane.value, sections.value, footerNavItems.value),
);

watch(areas, (value) => publishPanelNavigation(lane.value, value), {
    immediate: true,
    flush: 'sync',
});

const { mainAreas, footerAreas, activeArea } = usePanelNavigation();
</script>

<template>
    <Sidebar
        collapsible="icon"
        variant="inset"
        class="border-r border-white/5 bg-slate-900 text-white"
    >
        <SidebarHeader class="bg-slate-900 text-white">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child class="h-auto py-2">
                        <Link
                            :href="homeHref"
                            class="flex w-full items-center gap-2 group-data-[collapsible=icon]:justify-center"
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                viewBox="0 0 30 30"
                                class="h-5 w-5 shrink-0 text-[#F53003] group-data-[collapsible=icon]:mx-auto"
                                fill="currentColor"
                                aria-hidden="true"
                            >
                                <defs>
                                    <clipPath id="clip-laudaapi-sidebar">
                                        <path
                                            d="M 1.964844 5 L 28.027344 5 L 28.027344 29.03125 L 1.964844 29.03125 Z M 1.964844 5"
                                        />
                                    </clipPath>
                                </defs>
                                <g clip-path="url(#clip-laudaapi-sidebar)">
                                    <path
                                        d="M 10.90625 7.480469 C 5.839844 8.390625 1.964844 12.847656 1.964844 18.167969 C 1.964844 24.140625 6.851562 29.027344 12.824219 29.027344 L 28.027344 29.027344 L 23.683594 24.683594 L 12.824219 24.683594 C 9.242188 24.683594 6.308594 21.75 6.308594 18.167969 C 6.308594 14.585938 9.242188 11.652344 12.824219 11.652344 L 14.996094 11.652344 L 14.996094 5.019531 L 10.652344 7.527344 C 10.738281 7.511719 10.820312 7.496094 10.90625 7.480469 Z"
                                    />
                                </g>
                                <path
                                    d="M 19.339844 7.308594 C 19.339844 10.203125 19.339844 13.101562 19.339844 15.996094 L 12.824219 15.996094 C 11.628906 15.996094 10.652344 16.972656 10.652344 18.167969 C 10.652344 19.363281 11.628906 20.339844 12.824219 20.339844 L 23.683594 20.339844 C 23.683594 15.996094 23.683594 11.652344 23.683594 7.308594 L 23.683594 0.00390625 L 19.339844 2.511719 Z"
                                />
                            </svg>

                            <div
                                class="flex min-w-0 flex-1 flex-col leading-tight group-data-[collapsible=icon]:hidden"
                            >
                                <span
                                    class="text-base font-black tracking-tight text-white"
                                >
                                    LAUDA
                                </span>
                                <span
                                    class="truncate text-[9px] font-bold tracking-[0.16em] text-red-400"
                                >
                                    {{ brandCaption }}
                                </span>
                            </div>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>

            <div
                v-if="!isAdmin && companyName"
                class="mx-1 mb-1 rounded-lg border border-white/5 bg-white/5 px-3 py-2 group-data-[collapsible=icon]:hidden"
            >
                <p
                    class="text-[10px] font-semibold tracking-[0.12em] text-white/50 uppercase"
                >
                    Empresa
                </p>
                <p
                    class="mt-0.5 text-sm font-semibold break-words text-white/95"
                >
                    {{ companyName }}
                </p>

                <p
                    v-if="tenantMode !== 'subscriber.admin'"
                    class="mt-1 text-[11px] text-white/60"
                >
                    Entras con acceso de usuario
                </p>

                <div
                    v-if="tenantMode === 'subscriber.admin'"
                    class="mt-2 inline-flex max-w-full items-center rounded-md bg-white/5 px-2 py-1 text-[10px] text-white/65"
                >
                    <span class="mr-1 font-semibold text-white/50">RNC ·</span>
                    <span v-if="companyTaxId" class="truncate font-mono">
                        {{ companyTaxId }}
                    </span>
                    <Link
                        v-else
                        href="/subscriber/company"
                        class="font-bold text-red-400 transition hover:text-red-300"
                    >
                        Agregar
                    </Link>
                </div>

                <CompanySwitcher />
            </div>
        </SidebarHeader>

        <SidebarContent
            class="bg-slate-900 text-white group-data-[collapsible=icon]:overflow-y-auto [&::-webkit-scrollbar]:w-1 [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-thumb]:bg-white/10 hover:[&::-webkit-scrollbar-thumb]:bg-white/20 [&::-webkit-scrollbar-track]:bg-transparent"
        >
            <NavAreas
                class="mt-2"
                :areas="mainAreas"
                :active-key="activeArea?.key"
                label="Menú principal"
            />
        </SidebarContent>

        <SidebarFooter class="bg-slate-900 text-white">
            <NavAreas
                v-if="footerAreas.length"
                :areas="footerAreas"
                :active-key="activeArea?.key"
                label="Ayuda"
                class="px-0"
            />
            <NavUser />
        </SidebarFooter>
    </Sidebar>

    <slot />
</template>
