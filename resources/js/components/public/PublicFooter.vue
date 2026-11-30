<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import BrandLogo from '@/components/BrandLogo.vue';
import { solutionHref, solutions } from '@/lib/publicSolutions';

withDefaults(defineProps<{ canRegister?: boolean }>(), { canRegister: true });

const page = usePage();
const isLoggedIn = computed(
    () => !!(page.props.auth as { user?: unknown } | undefined)?.user,
);
const year = new Date().getFullYear();

const linkClass =
    'inline-flex min-h-9 items-center text-sm text-slate-600 hover:text-slate-950 hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500';
const headingClass = 'text-sm font-semibold text-slate-950';
</script>

<template>
    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto w-full max-w-6xl px-4 py-12 sm:px-6">
            <div class="grid gap-10 lg:grid-cols-[1.3fr_repeat(3,1fr)]">
                <div class="max-w-xs">
                    <Link href="/" class="inline-flex items-center gap-2.5">
                        <span
                            class="flex h-9 w-9 items-center justify-center rounded-xl bg-red-600 text-white"
                        >
                            <BrandLogo class="h-5 w-5" />
                        </span>
                        <span class="text-[15px] font-semibold tracking-tight"
                            >LAUDAAPI</span
                        >
                    </Link>
                    <p class="mt-4 text-sm leading-relaxed text-slate-600">
                        Soluciones para vender, facturar y cumplir, y
                        acompañamiento para transformar tu empresa. República
                        Dominicana.
                    </p>
                </div>

                <div
                    class="grid grid-cols-2 gap-8 sm:grid-cols-3 lg:col-span-3"
                >
                    <nav aria-labelledby="pie-soluciones">
                        <h2 id="pie-soluciones" :class="headingClass">
                            Soluciones
                        </h2>
                        <ul class="mt-3">
                            <li
                                v-for="solution in solutions"
                                :key="solution.key"
                            >
                                <a
                                    :href="solutionHref(solution.key)"
                                    :class="linkClass"
                                >
                                    {{ solution.name }}
                                </a>
                            </li>
                            <li>
                                <Link
                                    href="/servicios"
                                    :class="[
                                        linkClass,
                                        'font-medium text-slate-900',
                                    ]"
                                >
                                    Ver catálogo
                                </Link>
                            </li>
                        </ul>
                    </nav>

                    <nav aria-labelledby="pie-lauda">
                        <h2 id="pie-lauda" :class="headingClass">
                            Acompañamiento
                        </h2>
                        <ul class="mt-3">
                            <li>
                                <a href="/#diagnostico" :class="linkClass"
                                    >Diagnóstico LAUDA 360</a
                                >
                            </li>
                            <li>
                                <a href="/#transformacion" :class="linkClass"
                                    >Transformación 360</a
                                >
                            </li>
                            <li>
                                <a href="#contacto" :class="linkClass"
                                    >Contacto</a
                                >
                            </li>
                            <li>
                                <a
                                    href="mailto:contacto@laudaapi.com"
                                    :class="linkClass"
                                >
                                    contacto@laudaapi.com
                                </a>
                            </li>
                        </ul>
                    </nav>

                    <nav
                        aria-labelledby="pie-cuenta"
                        class="col-span-2 sm:col-span-1"
                    >
                        <h2 id="pie-cuenta" :class="headingClass">Tu cuenta</h2>
                        <ul class="mt-3">
                            <template v-if="isLoggedIn">
                                <li>
                                    <Link href="/app" :class="linkClass"
                                        >Ir a mi portal</Link
                                    >
                                </li>
                            </template>
                            <template v-else>
                                <li>
                                    <Link href="/login" :class="linkClass"
                                        >Iniciar sesión</Link
                                    >
                                </li>
                                <li v-if="canRegister">
                                    <Link href="/register" :class="linkClass"
                                        >Crear cuenta</Link
                                    >
                                </li>
                            </template>
                            <li>
                                <a
                                    href="https://status.laudaapi.com"
                                    :class="linkClass"
                                >
                                    Estado del servicio
                                </a>
                            </li>
                        </ul>
                    </nav>
                </div>
            </div>

            <div
                class="mt-12 flex flex-col gap-3 border-t border-slate-200 pt-6 text-sm text-slate-600 sm:flex-row sm:items-center sm:justify-between"
            >
                <p>© {{ year }} LAUDAAPI</p>
                <ul class="flex flex-wrap gap-x-5">
                    <li>
                        <Link href="/legal/terminos" :class="linkClass"
                            >Términos</Link
                        >
                    </li>
                    <li>
                        <Link href="/legal/privacidad" :class="linkClass"
                            >Privacidad</Link
                        >
                    </li>
                    <li>
                        <a
                            href="https://instagram.com/laudaapi"
                            target="_blank"
                            rel="noopener noreferrer"
                            :class="linkClass"
                        >
                            Instagram
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </footer>
</template>
