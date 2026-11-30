<script setup lang="ts">
/**
 * Marco del sitio público: encabezado, contenido, contacto y pie comunes a
 * la portada (/) y al catálogo (/servicios). Siempre en tema claro.
 */
import { Link, usePage } from '@inertiajs/vue3';
import { Instagram, Mail } from 'lucide-vue-next';
import { computed, nextTick, onMounted } from 'vue';
import ContactRequestForm from '@/components/public/ContactRequestForm.vue';
import PublicFooter from '@/components/public/PublicFooter.vue';
import PublicHeader from '@/components/public/PublicHeader.vue';
import { surface } from '@/components/public/publicUi';

withDefaults(defineProps<{ canRegister?: boolean }>(), { canRegister: true });

const page = usePage();
const isLoggedIn = computed(
    () => !!(page.props.auth as { user?: unknown } | undefined)?.user,
);

// Al llegar con ancla (/servicios#pos, /#diagnostico) el contenido aún no
// existía cuando el navegador buscó el destino.
onMounted(async () => {
    const id = decodeURIComponent(window.location.hash.slice(1));

    if (!id) return;

    await nextTick();
    document.getElementById(id)?.scrollIntoView({ block: 'start' });
});
</script>

<template>
    <div
        :class="[surface.page, 'min-h-screen font-sans antialiased']"
        style="color-scheme: light"
    >
        <PublicHeader />

        <main id="contenido">
            <slot />

            <section
                id="contacto"
                aria-labelledby="contacto-titulo"
                class="scroll-mt-20 py-16 sm:py-20"
            >
                <div :class="surface.container">
                    <div
                        class="grid gap-8 lg:grid-cols-[0.85fr_1.15fr] lg:gap-12"
                    >
                        <div>
                            <p :class="surface.eyebrow">Contacto</p>
                            <h2
                                id="contacto-titulo"
                                :class="[surface.h2, 'mt-2']"
                            >
                                Hablemos de tu empresa
                            </h2>
                            <p :class="[surface.lead, 'mt-3 max-w-md']">
                                Pide una demostración de cualquier solución o
                                haznos una consulta. Te responde una persona del
                                equipo LAUDA.
                            </p>

                            <ul class="mt-8 space-y-3">
                                <li>
                                    <a
                                        href="mailto:contacto@laudaapi.com"
                                        class="inline-flex min-h-10 items-center gap-3 text-base font-medium text-slate-900 hover:text-red-700"
                                    >
                                        <Mail
                                            class="h-5 w-5 text-slate-500"
                                            aria-hidden="true"
                                        />
                                        contacto@laudaapi.com
                                    </a>
                                </li>
                                <li>
                                    <a
                                        href="https://instagram.com/laudaapi"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex min-h-10 items-center gap-3 text-base font-medium text-slate-900 hover:text-red-700"
                                    >
                                        <Instagram
                                            class="h-5 w-5 text-slate-500"
                                            aria-hidden="true"
                                        />
                                        @laudaapi
                                    </a>
                                </li>
                            </ul>

                            <div
                                class="mt-8 rounded-2xl border border-slate-200 bg-white p-5"
                            >
                                <p class="text-sm font-semibold text-slate-950">
                                    ¿Ya eres cliente?
                                </p>
                                <p class="mt-1 text-sm text-slate-600">
                                    Desde tu portal ves tu paquete, tus pagos y
                                    puedes pedir ayuda a Soporte.
                                </p>
                                <Link
                                    :href="isLoggedIn ? '/app' : '/login'"
                                    class="mt-3 inline-flex min-h-10 items-center text-sm font-semibold text-slate-950 underline-offset-4 hover:underline"
                                >
                                    {{
                                        isLoggedIn
                                            ? 'Ir a mi portal'
                                            : 'Iniciar sesión'
                                    }}
                                    →
                                </Link>
                            </div>
                        </div>

                        <div :class="surface.card">
                            <ContactRequestForm />
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <PublicFooter :can-register="canRegister" />
    </div>
</template>
