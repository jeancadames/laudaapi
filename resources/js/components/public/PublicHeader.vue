<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Menu, X } from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import BrandLogo from '@/components/BrandLogo.vue';
import { requestContact, scrollToSection } from '@/lib/publicRequests';
import { publicButton } from './publicUi';

const page = usePage();

const isLoggedIn = computed(
    () => !!(page.props.auth as { user?: unknown } | undefined)?.user,
);
const path = computed(() => page.url.split(/[?#]/)[0] || '/');

const open = ref(false);
const toggle = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);

type NavItem = {
    label: string;
    href: string;
    section?: string;
    active: boolean;
};

const items = computed<NavItem[]>(() => [
    {
        label: 'Soluciones',
        href: '/servicios',
        active: path.value.startsWith('/servicios'),
    },
    {
        label: 'Diagnóstico LAUDA 360',
        href: '/#diagnostico',
        section: path.value === '/' ? 'diagnostico' : undefined,
        active: false,
    },
    {
        label: 'Contacto',
        href: '#contacto',
        section: 'contacto',
        active: false,
    },
]);

function close(returnFocus = false) {
    open.value = false;

    if (returnFocus) toggle.value?.focus();
}

function goTo(event: MouseEvent, item: NavItem) {
    if (!item.section) {
        close();

        return;
    }

    event.preventDefault();
    close();

    if (item.section === 'contacto') {
        requestContact('consulta');

        return;
    }

    scrollToSection(item.section);
}

function askDemo(event: MouseEvent) {
    event.preventDefault();
    close();
    requestContact('demo');
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape' && open.value) close(true);
}

watch(open, async (value) => {
    if (!value) return;

    await nextTick();
    panel.value?.querySelector<HTMLElement>('a, button')?.focus();
});

watch(path, () => close());

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <header
        class="sticky top-0 z-40 border-b border-slate-200/80 bg-[#F7F7F5]/90 backdrop-blur-md supports-[backdrop-filter]:bg-[#F7F7F5]/80"
    >
        <a
            href="#contenido"
            class="sr-only rounded-lg bg-white px-3 py-2 text-sm font-semibold focus:not-sr-only focus:absolute focus:top-3 focus:left-3"
        >
            Saltar al contenido
        </a>

        <div
            class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-4 px-4 sm:px-6"
        >
            <Link
                href="/"
                class="flex shrink-0 items-center gap-2.5 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-slate-500"
                aria-label="LAUDAAPI, ir a la portada"
            >
                <span
                    class="flex h-9 w-9 items-center justify-center rounded-xl bg-red-600 text-white"
                >
                    <BrandLogo class="h-5 w-5" />
                </span>
                <span
                    class="text-[15px] font-semibold tracking-tight text-slate-950"
                >
                    LAUDAAPI
                </span>
            </Link>

            <nav aria-label="Principal" class="hidden lg:block">
                <ul class="flex items-center gap-1">
                    <li v-for="item in items" :key="item.label">
                        <component
                            :is="item.section ? 'a' : Link"
                            :href="item.href"
                            :aria-current="item.active ? 'page' : undefined"
                            :class="[
                                'inline-flex min-h-10 items-center rounded-lg px-3 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500',
                                item.active
                                    ? 'bg-white text-slate-950 shadow-[inset_0_0_0_1px_rgb(226_232_240)]'
                                    : 'text-slate-700 hover:bg-white hover:text-slate-950',
                            ]"
                            @click="goTo($event, item)"
                        >
                            {{ item.label }}
                        </component>
                    </li>
                </ul>
            </nav>

            <div class="flex items-center gap-2">
                <template v-if="isLoggedIn">
                    <Link
                        href="/app"
                        :class="[publicButton.dark, 'min-h-10 px-4']"
                    >
                        Ir a mi portal
                    </Link>
                </template>
                <template v-else>
                    <Link
                        href="/login"
                        class="hidden min-h-10 items-center rounded-lg px-3 text-sm font-medium text-slate-800 hover:bg-white hover:text-slate-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 sm:inline-flex"
                    >
                        Iniciar sesión
                    </Link>
                    <a
                        href="#contacto"
                        :class="[publicButton.primary, 'min-h-10 px-4']"
                        @click="askDemo"
                    >
                        Solicitar demo
                    </a>
                </template>

                <button
                    ref="toggle"
                    type="button"
                    class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 lg:hidden"
                    :aria-expanded="open"
                    aria-controls="menu-publico"
                    :aria-label="open ? 'Cerrar menú' : 'Abrir menú'"
                    @click="open = !open"
                >
                    <X v-if="open" class="h-5 w-5" aria-hidden="true" />
                    <Menu v-else class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>
        </div>

        <div
            v-show="open"
            id="menu-publico"
            ref="panel"
            class="border-t border-slate-200 bg-[#F7F7F5] lg:hidden"
        >
            <nav
                aria-label="Principal en móvil"
                class="mx-auto max-w-6xl px-4 pt-2 pb-5 sm:px-6"
            >
                <ul class="divide-y divide-slate-200">
                    <li v-for="item in items" :key="item.label">
                        <component
                            :is="item.section ? 'a' : Link"
                            :href="item.href"
                            :aria-current="item.active ? 'page' : undefined"
                            class="flex min-h-12 items-center justify-between text-base font-medium text-slate-900"
                            @click="goTo($event, item)"
                        >
                            {{ item.label }}
                            <span
                                v-if="item.active"
                                class="h-2 w-2 rounded-full bg-red-600"
                                aria-hidden="true"
                            />
                        </component>
                    </li>
                </ul>

                <!-- Con sesión, «Ir a mi portal» ya está en la barra. -->
                <div v-if="!isLoggedIn" class="mt-4">
                    <Link
                        href="/login"
                        :class="[publicButton.secondary, 'w-full']"
                        @click="close()"
                    >
                        Iniciar sesión
                    </Link>
                </div>
            </nav>
        </div>
    </header>
</template>
