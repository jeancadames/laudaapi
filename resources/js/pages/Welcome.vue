<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    Building2,
    CheckCircle2,
    Compass,
    FileText,
    LayoutGrid,
    LoaderCircle,
    ShieldCheck,
    TrendingUp,
    Users,
} from 'lucide-vue-next';
import { nextTick, reactive, ref } from 'vue';
import { field, publicButton, surface } from '@/components/public/publicUi';
import PublicLayout from '@/layouts/PublicLayout.vue';
import {
    fieldErrors,
    focusFirstError,
    GENERIC_FAILURE,
    jsonHeaders,
    refreshCsrf,
    requestContact,
    scrollToSection,
    SESSION_EXPIRED,
    type FieldErrors,
} from '@/lib/publicRequests';
import {
    solutionAreas,
    solutionByKey,
    solutionHref,
    solutions,
    solutionsInArea,
} from '@/lib/publicSolutions';

withDefaults(defineProps<{ canRegister?: boolean }>(), { canRegister: true });

const CONTACT_REQUEST_ENDPOINT = '/contact';

/* ----- Cómo se conectan: recorridos entre soluciones que ya existen ----- */

const journeys = [
    {
        title: 'De la conversación a la factura',
        description:
            'Un mensaje en redes se vuelve oportunidad, la venta se registra en el punto de venta y el comprobante llega a la DGII.',
        steps: ['social', 'crm', 'pos', 'ecf'],
    },
    {
        title: 'De la compra al control fiscal',
        description:
            'Las compras y gastos se registran una vez y alimentan la facturación electrónica y el calendario de obligaciones.',
        steps: ['bys', 'ecf', 'cumplimiento'],
    },
];

/* ----- Transformación 360 ----- */

const serviceModels = [
    {
        id: 'guided',
        title: 'LAUDA 360 Guiado',
        level: 'LAUDA orienta',
        description:
            'Tu equipo ejecuta la ruta con la metodología LAUDA, guías y soporte puntual por correo.',
        ideal: 'Empresas con capacidad interna para ejecutar y coordinar la transformación.',
        icon: Compass,
    },
    {
        id: 'assisted',
        title: 'LAUDA 360 Asistido',
        level: 'Trabajamos juntos',
        description:
            'LAUDA y tu equipo ejecutan juntos, combinando conocimiento del negocio e implementación.',
        ideal: 'Empresas con responsables internos, sin un equipo especializado de transformación.',
        icon: Users,
    },
    {
        id: 'managed',
        title: 'LAUDA 360 Gestionado',
        level: 'LAUDA lidera',
        description:
            'LAUDA dirige y coordina el programa completo como una oficina externa de transformación digital.',
        ideal: 'Empresas sin la estructura, el tiempo o la experiencia interna para liderar el proceso.',
        icon: ShieldCheck,
    },
];

const transformationProfessionalCapabilities = [
    {
        id: 'procedures_guide',
        title: 'Guía de Procesos y Procedimientos',
        description:
            'Documentación, estandarización y mejora de procesos para convertir la operación en una forma de trabajo clara, repetible y medible.',
        icon: FileText,
    },
    {
        id: 'branding_identity',
        title: 'Branding e Identidad Digital',
        description:
            'Posicionamiento, identidad visual, lineamientos de marca y aplicación consistente en los puntos de contacto prioritarios.',
        icon: Building2,
    },
    {
        id: 'data_transformation_bi',
        title: 'Transformación e Inteligencia de Datos para BI',
        description:
            'Extracción, limpieza, normalización, relaciones y modelado de datos para crear una base confiable para BI, análisis e inteligencia empresarial.',
        icon: TrendingUp,
    },
];

// Textos de LAUDA 360 que las pruebas de contrato verifican literalmente.
const copy = {
    capabilitiesNote:
        'La recomendación no activa ni ejecuta automáticamente estos trabajos. Su alcance técnico, tiempo y precio se definen y cotizan en la Etapa de Implementación.',
    modalityNote:
        'La modalidad no se selecciona durante el Diagnóstico. Se elige al iniciar la implementación, cuando ya existe un alcance definido.',
    modalityWhen: 'Se selecciona al iniciar la Etapa de Implementación.',
    deliverables:
        'Informe Ampliado, Roadmap y Plan de Implementación consultivos.',
};

/* ----- Diagnóstico LAUDA 360 → POST /contact (PublicDiagnosisIntakeService) ----- */

const companySizes = [
    '1 a 10 personas',
    '11 a 50 personas',
    '51 a 200 personas',
    'Más de 200 personas',
];

// Mismos valores que StoreContactRequest::MAIN_CHALLENGES.
const transformationChallenges = [
    'No sé por dónde comenzar',
    'Organizar procesos y reducir trabajo manual',
    'Mejorar captación, clientes y ventas',
    'Digitalizar la operación diaria',
    'Integrar administración, fiscalidad y cumplimiento',
    'Centralizar datos, indicadores y BI',
    'Conectar sistemas que hoy trabajan separados',
];

const DIAGNOSIS_FIELDS = [
    'name',
    'company',
    'email',
    'phone',
    'company_size',
    'main_challenge',
    'message',
    'terms',
];

const blankDiagnosis = () => ({
    name: '',
    company: '',
    email: '',
    phone: '',
    company_size: '',
    main_challenge: '',
    message: '',
    terms: false,
});

const diagnosisForm = reactive(blankDiagnosis());
const diagnosisErrors = ref<FieldErrors>({});
const diagnosisGeneral = ref('');
const diagnosisProcessing = ref(false);
const diagnosisDone = ref('');
const diagnosisFormEl = ref<HTMLFormElement | null>(null);
const diagnosisDoneHeading = ref<HTMLElement | null>(null);

function validateDiagnosis(): FieldErrors {
    const form = diagnosisForm;
    const found: FieldErrors = {};

    if (form.name.trim().length < 2) found.name = 'Escribe tu nombre.';
    if (form.company.trim().length < 2)
        found.company = 'Escribe el nombre de tu empresa.';
    if (!/^\S+@\S+\.\S+$/.test(form.email.trim())) {
        found.email =
            'Escribe un correo válido, por ejemplo nombre@empresa.com.';
    }
    if (!/^[0-9+()\s.-]{7,}$/.test(form.phone.trim())) {
        found.phone = 'Escribe un teléfono de al menos 7 dígitos.';
    }
    if (!form.company_size) found.company_size = 'Elige el tamaño aproximado.';
    if (!form.main_challenge) found.main_challenge = 'Elige el reto principal.';
    if (!form.terms)
        found.terms = 'Debes aceptar los términos y la política de privacidad.';

    return found;
}

function buildContactPayload() {
    const form = diagnosisForm;

    return {
        name: form.name,
        company: form.company,
        phone: form.phone,
        email: form.email,
        topic: 'Solicitud de acceso al Diagnóstico LAUDA 360',
        message: form.message,
        terms: form.terms,
        metadata: {
            source: 'laudaapi.com',
            request_type: 'digital_diagnosis_access_request',
            intake_type: 'digital_transformation_360',
            company_size: form.company_size,
            main_challenge: form.main_challenge,
            diagnosis_access: 'apphub_native',
        },
    };
}

function sendContactRequest(payload: ReturnType<typeof buildContactPayload>) {
    return fetch(CONTACT_REQUEST_ENDPOINT, {
        method: 'POST',
        headers: jsonHeaders(),
        credentials: 'same-origin',
        body: JSON.stringify(payload),
    });
}

async function submitDiagnosis() {
    if (diagnosisProcessing.value) return;

    diagnosisGeneral.value = '';
    diagnosisErrors.value = validateDiagnosis();

    if (Object.keys(diagnosisErrors.value).length) {
        await nextTick();
        focusFirstError(diagnosisFormEl.value);

        return;
    }

    diagnosisProcessing.value = true;

    try {
        const payload = buildContactPayload();
        let response = await sendContactRequest(payload);

        if (response.status === 419 && (await refreshCsrf())) {
            response = await sendContactRequest(payload);
        }

        const data = await response.json().catch(() => ({}));

        if (response.status === 419) {
            diagnosisGeneral.value = SESSION_EXPIRED;

            return;
        }

        if (response.status === 422) {
            const found = fieldErrors(data.errors);
            const unknown = Object.keys(found).filter(
                (key) => !DIAGNOSIS_FIELDS.includes(key),
            );

            diagnosisErrors.value = found;

            if (unknown.length || !Object.keys(found).length) {
                diagnosisGeneral.value = GENERIC_FAILURE;
            }

            await nextTick();
            focusFirstError(diagnosisFormEl.value);

            return;
        }

        if (!response.ok || data.success === false) {
            diagnosisGeneral.value = GENERIC_FAILURE;

            return;
        }

        // El título ya dice «Solicitud recibida»; no repetirlo en el texto.
        diagnosisDone.value =
            String(data.message || '')
                .replace(/^Solicitud recibida\.\s*/i, '')
                .trim() ||
            'Revisa tu correo para continuar con el diagnóstico.';
        Object.assign(diagnosisForm, blankDiagnosis());
        await nextTick();
        diagnosisDoneHeading.value?.focus();
    } catch {
        diagnosisGeneral.value = GENERIC_FAILURE;
    } finally {
        diagnosisProcessing.value = false;
    }
}

function dErr(key: string) {
    return diagnosisErrors.value[key];
}

function goTo(event: MouseEvent, id: string) {
    event.preventDefault();
    scrollToSection(id);
}

function askDemo(event: MouseEvent, solution = '') {
    event.preventDefault();
    requestContact('demo', solution);
}
</script>

<template>
    <Head title="Soluciones para vender, facturar y cumplir">
        <meta
            name="description"
            content="POS, facturación electrónica, compras, CRM, redes sociales y cumplimiento fiscal para empresas en República Dominicana, con un portal único y acompañamiento LAUDA 360."
        />
    </Head>

    <PublicLayout :can-register="canRegister">
        <!-- PORTADA -->
        <section class="pt-10 pb-16 sm:pt-16 lg:pb-24">
            <div
                :class="[
                    surface.container,
                    'grid items-center gap-12 lg:grid-cols-[1.05fr_0.95fr]',
                ]"
            >
                <div>
                    <p :class="surface.eyebrow">
                        Para empresas en República Dominicana
                    </p>
                    <h1
                        class="mt-3 text-[2.5rem] leading-[1.05] font-semibold tracking-tight text-balance text-slate-950 sm:text-6xl"
                    >
                        Vende, factura y cumple desde una sola cuenta.
                    </h1>
                    <p :class="[surface.lead, 'mt-5 max-w-xl text-lg']">
                        Elige solo las soluciones que necesitas y adminístralas
                        desde un mismo portal. Si prefieres definir primero la
                        ruta, empezamos con un Diagnóstico LAUDA 360.
                    </p>

                    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                        <Link
                            href="/servicios"
                            :class="[publicButton.primary, publicButton.large]"
                        >
                            Explorar soluciones
                            <ArrowRight class="h-4 w-4" aria-hidden="true" />
                        </Link>
                        <a
                            href="#contacto"
                            :class="[
                                publicButton.secondary,
                                publicButton.large,
                            ]"
                            @click="askDemo($event)"
                        >
                            Solicitar demo
                        </a>
                    </div>

                    <p class="mt-6 text-sm text-slate-600">
                        ¿No sabes por dónde empezar?
                        <a
                            href="#diagnostico"
                            class="font-semibold text-slate-950 underline underline-offset-4 hover:text-red-700"
                            @click="goTo($event, 'diagnostico')"
                        >
                            Pide el Diagnóstico LAUDA 360
                        </a>
                    </p>
                </div>

                <!-- Mapa: una cuenta y las áreas que cubre -->
                <div
                    class="relative rounded-3xl border border-slate-200 bg-white p-4 shadow-[0_1px_0_rgb(15_23_42/0.04),0_24px_48px_-24px_rgb(15_23_42/0.18)] sm:p-6"
                    aria-label="Soluciones por área"
                    role="group"
                >
                    <div
                        class="flex items-center gap-3 rounded-2xl bg-slate-950 px-4 py-3.5 text-white"
                    >
                        <span
                            class="flex h-9 w-9 items-center justify-center rounded-xl bg-red-600"
                        >
                            <LayoutGrid class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold">Tu portal LAUDA</p>
                            <p class="truncate text-sm text-slate-300">
                                Empresa, usuarios, paquete y pagos
                            </p>
                        </div>
                    </div>

                    <div
                        class="mx-auto h-5 w-px bg-slate-300"
                        aria-hidden="true"
                    />

                    <ul
                        class="divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-[#FAFAF9]"
                    >
                        <li
                            v-for="area in solutionAreas"
                            :key="area.key"
                            class="grid gap-2 px-4 py-3.5 sm:grid-cols-[9.5rem_1fr] sm:items-center sm:gap-4"
                        >
                            <p class="text-sm font-medium text-slate-600">
                                {{ area.title }}
                            </p>
                            <ul class="flex flex-wrap gap-2">
                                <li
                                    v-for="solution in solutionsInArea(
                                        area.key,
                                    )"
                                    :key="solution.key"
                                >
                                    <a
                                        :href="solutionHref(solution.key)"
                                        class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-sm font-semibold text-slate-900 transition-colors hover:border-slate-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500"
                                    >
                                        <span
                                            :class="[
                                                'h-2 w-2 rounded-full',
                                                solution.accent,
                                            ]"
                                            aria-hidden="true"
                                        />
                                        {{ solution.name }}
                                    </a>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <!-- DOS CAMINOS -->
        <section
            id="empezar"
            aria-labelledby="empezar-titulo"
            class="scroll-mt-20 border-y border-slate-200 bg-white py-16 sm:py-20"
        >
            <div :class="surface.container">
                <h2 id="empezar-titulo" :class="[surface.h2, 'max-w-2xl']">
                    Dos formas de empezar
                </h2>
                <div class="mt-8 grid gap-4 md:grid-cols-2">
                    <article
                        class="flex flex-col rounded-2xl border border-slate-200 bg-[#F7F7F5] p-6 sm:p-8"
                    >
                        <p class="text-sm font-semibold text-slate-600">
                            Ya sé lo que necesito
                        </p>
                        <h3 class="mt-2 text-xl font-semibold text-slate-950">
                            Elige tus soluciones
                        </h3>
                        <p class="mt-2 flex-1 text-base text-slate-600">
                            Revisa el catálogo, pide una demo y arma tu paquete.
                            Pagas solo por lo que usas y lo administras desde tu
                            portal.
                        </p>
                        <div class="mt-6 flex flex-col gap-2 sm:flex-row">
                            <Link href="/servicios" :class="publicButton.dark"
                                >Ver catálogo</Link
                            >
                            <a
                                href="#contacto"
                                :class="publicButton.secondary"
                                @click="askDemo($event)"
                            >
                                Solicitar demo
                            </a>
                        </div>
                    </article>

                    <article
                        class="flex flex-col rounded-2xl border border-slate-200 bg-[#F7F7F5] p-6 sm:p-8"
                    >
                        <p class="text-sm font-semibold text-slate-600">
                            Necesito definir la ruta
                        </p>
                        <h3 class="mt-2 text-xl font-semibold text-slate-950">
                            Empieza con el Diagnóstico LAUDA 360
                        </h3>
                        <p class="mt-2 flex-1 text-base text-slate-600">
                            Revisamos dónde está tu empresa hoy, priorizamos lo
                            que más impacta y te entregamos una ruta clara antes
                            de implementar.
                        </p>
                        <div class="mt-6">
                            <a
                                href="#diagnostico"
                                :class="publicButton.dark"
                                @click="goTo($event, 'diagnostico')"
                            >
                                Pedir el diagnóstico
                            </a>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- SOLUCIONES -->
        <section
            id="soluciones"
            aria-labelledby="soluciones-titulo"
            class="scroll-mt-20 py-16 sm:py-20"
        >
            <div :class="surface.container">
                <div
                    class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
                >
                    <div class="max-w-2xl">
                        <p :class="surface.eyebrow">Soluciones</p>
                        <h2
                            id="soluciones-titulo"
                            :class="[surface.h2, 'mt-2']"
                        >
                            Cada solución funciona sola y se conecta con las
                            demás
                        </h2>
                    </div>
                    <Link href="/servicios" :class="publicButton.link">
                        Ver catálogo completo
                        <ArrowRight class="h-4 w-4" aria-hidden="true" />
                    </Link>
                </div>

                <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="solution in solutions" :key="solution.key">
                        <a
                            :href="solutionHref(solution.key)"
                            class="group flex h-full flex-col rounded-2xl border border-slate-200 bg-white p-6 transition-[border-color,box-shadow] hover:border-slate-300 hover:shadow-[0_12px_32px_-20px_rgb(15_23_42/0.35)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500"
                        >
                            <span class="flex items-center gap-3">
                                <span
                                    :class="[
                                        'flex h-10 w-10 items-center justify-center rounded-xl',
                                        solution.accentSoft,
                                    ]"
                                >
                                    <component
                                        :is="solution.icon"
                                        class="h-5 w-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span
                                    class="text-lg font-semibold text-slate-950"
                                    >{{ solution.name }}</span
                                >
                            </span>
                            <span
                                class="mt-4 flex-1 text-base text-slate-600"
                                >{{ solution.summary }}</span
                            >
                            <span
                                class="mt-5 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-950 group-hover:text-red-700"
                            >
                                Ver detalles
                                <ArrowRight
                                    class="h-4 w-4 transition-transform group-hover:translate-x-0.5"
                                    aria-hidden="true"
                                />
                            </span>
                        </a>
                    </li>
                </ul>
            </div>
        </section>

        <!-- CÓMO SE CONECTAN -->
        <section
            aria-labelledby="conexion-titulo"
            class="border-y border-slate-200 bg-white py-16 sm:py-20"
        >
            <div :class="surface.container">
                <div class="max-w-2xl">
                    <p :class="surface.eyebrow">Cómo se conectan</p>
                    <h2 id="conexion-titulo" :class="[surface.h2, 'mt-2']">
                        La información pasa de una solución a otra sin volver a
                        escribirla
                    </h2>
                </div>

                <div class="mt-8 grid gap-4 lg:grid-cols-2">
                    <article
                        v-for="journey in journeys"
                        :key="journey.title"
                        class="rounded-2xl border border-slate-200 bg-[#F7F7F5] p-6 sm:p-8"
                    >
                        <h3 class="text-lg font-semibold text-slate-950">
                            {{ journey.title }}
                        </h3>
                        <p class="mt-2 text-base text-slate-600">
                            {{ journey.description }}
                        </p>
                        <ol
                            class="mt-6 flex flex-wrap items-center gap-x-2 gap-y-3"
                        >
                            <li
                                v-for="(step, index) in journey.steps"
                                :key="step"
                                class="flex items-center gap-2"
                            >
                                <span
                                    class="inline-flex min-h-9 items-center gap-2 rounded-full border border-slate-200 bg-white px-3 text-sm font-semibold text-slate-900"
                                >
                                    <span
                                        :class="[
                                            'h-2 w-2 rounded-full',
                                            solutionByKey(step)?.accent,
                                        ]"
                                        aria-hidden="true"
                                    />
                                    {{ solutionByKey(step)?.name }}
                                </span>
                                <ArrowRight
                                    v-if="index < journey.steps.length - 1"
                                    class="h-4 w-4 text-slate-400"
                                    aria-hidden="true"
                                />
                            </li>
                        </ol>
                    </article>
                </div>

                <p class="mt-6 flex items-start gap-3 text-base text-slate-600">
                    <CheckCircle2
                        class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600"
                        aria-hidden="true"
                    />
                    Usuarios, permisos, paquete y pagos se administran una sola
                    vez desde tu portal.
                </p>
            </div>
        </section>

        <!-- TRANSFORMACIÓN 360 -->
        <section
            id="transformacion"
            aria-labelledby="transformacion-titulo"
            class="scroll-mt-20 py-16 sm:py-20"
        >
            <div :class="surface.container">
                <div class="max-w-3xl">
                    <p :class="surface.eyebrow">Transformación 360</p>
                    <h2
                        id="transformacion-titulo"
                        :class="[surface.h2, 'mt-2']"
                    >
                        Primero definimos la ruta. Después implementamos.
                    </h2>
                    <p :class="[surface.lead, 'mt-3']">
                        El Diagnóstico identifica brechas, prioridades y
                        capacidades necesarias. Le siguen el Informe Ampliado,
                        el Roadmap Detallado y el Plan de Implementación.
                    </p>
                </div>

                <div class="mt-10">
                    <h3 class="text-lg font-semibold text-slate-950">
                        Capacidades profesionales que el Diagnóstico puede
                        recomendar
                    </h3>
                    <p class="mt-1 max-w-3xl text-base text-slate-600">
                        {{ copy.capabilitiesNote }}
                    </p>
                    <div class="mt-5 grid gap-4 md:grid-cols-3">
                        <article
                            v-for="capability in transformationProfessionalCapabilities"
                            :key="capability.id"
                            class="rounded-2xl border border-slate-200 bg-white p-6"
                        >
                            <component
                                :is="capability.icon"
                                class="h-6 w-6 text-red-600"
                                aria-hidden="true"
                            />
                            <h4
                                class="mt-4 text-base font-semibold text-slate-950"
                            >
                                {{ capability.title }}
                            </h4>
                            <p
                                class="mt-2 text-sm leading-relaxed text-slate-600"
                            >
                                {{ capability.description }}
                            </p>
                        </article>
                    </div>
                </div>

                <div class="mt-12">
                    <h3 class="text-lg font-semibold text-slate-950">
                        Modalidades de implementación: Guiado, Asistido o
                        Gestionado
                    </h3>
                    <p class="mt-1 max-w-3xl text-base text-slate-600">
                        {{ copy.modalityNote }}
                    </p>
                    <div class="mt-5 grid gap-4 md:grid-cols-3">
                        <article
                            v-for="model in serviceModels"
                            :key="model.id"
                            class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6"
                        >
                            <div class="flex items-center gap-3">
                                <component
                                    :is="model.icon"
                                    class="h-5 w-5 text-slate-700"
                                    aria-hidden="true"
                                />
                                <p class="text-sm font-semibold text-slate-600">
                                    {{ model.level }}
                                </p>
                            </div>
                            <h4
                                class="mt-3 text-lg font-semibold text-slate-950"
                            >
                                {{ model.title }}
                            </h4>
                            <p
                                class="mt-2 text-sm leading-relaxed text-slate-600"
                            >
                                {{ model.description }}
                            </p>
                            <p
                                class="mt-4 border-t border-slate-200 pt-4 text-sm text-slate-700"
                            >
                                <span class="font-semibold">Ideal para:</span>
                                {{ model.ideal }}
                            </p>
                            <p class="mt-auto pt-4 text-sm text-slate-500">
                                {{ copy.modalityWhen }}
                            </p>
                        </article>
                    </div>
                </div>
            </div>
        </section>

        <!-- DIAGNÓSTICO LAUDA 360 -->
        <section
            id="diagnostico"
            aria-labelledby="diagnostico-titulo"
            class="scroll-mt-20 border-y border-slate-200 bg-white py-16 sm:py-20"
        >
            <div
                :class="[
                    surface.container,
                    'grid gap-8 lg:grid-cols-[0.85fr_1.15fr] lg:gap-12',
                ]"
            >
                <div>
                    <p :class="surface.eyebrow">Diagnóstico LAUDA 360</p>
                    <h2 id="diagnostico-titulo" :class="[surface.h2, 'mt-2']">
                        Cuéntanos dónde está tu empresa hoy
                    </h2>
                    <p :class="[surface.lead, 'mt-3 max-w-md']">
                        Revisamos tu contexto, identificamos el punto de partida
                        y te indicamos los próximos pasos para construir tu ruta
                        de transformación. Solicitarlo no tiene costo.
                    </p>
                    <ul class="mt-6 space-y-3">
                        <li
                            class="flex items-start gap-3 text-base text-slate-700"
                        >
                            <CheckCircle2
                                class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600"
                                aria-hidden="true"
                            />
                            Diagnóstico de madurez y brechas.
                        </li>
                        <li
                            class="flex items-start gap-3 text-base text-slate-700"
                        >
                            <CheckCircle2
                                class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600"
                                aria-hidden="true"
                            />
                            Priorización y roadmap.
                        </li>
                        <li
                            class="flex items-start gap-3 text-base text-slate-700"
                        >
                            <CheckCircle2
                                class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600"
                                aria-hidden="true"
                            />
                            {{ copy.deliverables }}
                        </li>
                    </ul>
                    <ol
                        class="mt-8 space-y-2 border-l-2 border-slate-200 pl-4 text-sm text-slate-600"
                    >
                        <li>
                            <span class="font-semibold text-slate-900">1.</span>
                            Envías este formulario.
                        </li>
                        <li>
                            <span class="font-semibold text-slate-900">2.</span>
                            Te llega un correo para crear tu acceso.
                        </li>
                        <li>
                            <span class="font-semibold text-slate-900">3.</span>
                            Completas el diagnóstico desde tu portal.
                        </li>
                    </ol>
                </div>

                <div :class="[surface.card, 'bg-[#FCFCFB]']">
                    <div
                        v-if="diagnosisDone"
                        data-diagnosis-confirmation
                        role="status"
                        class="flex h-full flex-col items-start justify-center gap-4 p-6 sm:p-8"
                    >
                        <span
                            class="flex h-11 w-11 items-center justify-center rounded-full bg-emerald-50 text-emerald-700"
                        >
                            <CheckCircle2 class="h-6 w-6" aria-hidden="true" />
                        </span>
                        <h3
                            ref="diagnosisDoneHeading"
                            tabindex="-1"
                            class="text-xl font-semibold text-slate-950 outline-none"
                        >
                            Solicitud recibida
                        </h3>
                        <p class="text-base text-slate-600">
                            {{ diagnosisDone }}
                        </p>
                        <p class="text-sm text-slate-600">
                            ¿No te llegó el correo? Revisa la carpeta de correo
                            no deseado o escríbenos a
                            <a
                                href="mailto:contacto@laudaapi.com"
                                class="font-medium text-slate-900 underline"
                                >contacto@laudaapi.com</a
                            >.
                        </p>
                    </div>

                    <form
                        v-else
                        ref="diagnosisFormEl"
                        novalidate
                        class="p-6 sm:p-8"
                        @submit.prevent="submitDiagnosis"
                    >
                        <p class="text-sm text-slate-600">
                            Los campos con
                            <span :class="field.required">*</span> son
                            obligatorios.
                        </p>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="diag-nombre" :class="field.label">
                                    Nombre
                                    <span
                                        :class="field.required"
                                        aria-hidden="true"
                                        >*</span
                                    >
                                </label>
                                <input
                                    id="diag-nombre"
                                    v-model="diagnosisForm.name"
                                    type="text"
                                    autocomplete="name"
                                    required
                                    :aria-invalid="
                                        dErr('name') ? 'true' : 'false'
                                    "
                                    :aria-describedby="
                                        dErr('name')
                                            ? 'diag-nombre-error'
                                            : undefined
                                    "
                                    :class="field.input"
                                />
                                <p
                                    v-if="dErr('name')"
                                    id="diag-nombre-error"
                                    :class="field.error"
                                >
                                    {{ dErr('name') }}
                                </p>
                            </div>

                            <div>
                                <label for="diag-empresa" :class="field.label">
                                    Empresa
                                    <span
                                        :class="field.required"
                                        aria-hidden="true"
                                        >*</span
                                    >
                                </label>
                                <input
                                    id="diag-empresa"
                                    v-model="diagnosisForm.company"
                                    type="text"
                                    autocomplete="organization"
                                    required
                                    :aria-invalid="
                                        dErr('company') ? 'true' : 'false'
                                    "
                                    :aria-describedby="
                                        dErr('company')
                                            ? 'diag-empresa-error'
                                            : undefined
                                    "
                                    :class="field.input"
                                />
                                <p
                                    v-if="dErr('company')"
                                    id="diag-empresa-error"
                                    :class="field.error"
                                >
                                    {{ dErr('company') }}
                                </p>
                            </div>

                            <div>
                                <label for="diag-correo" :class="field.label">
                                    Correo
                                    <span
                                        :class="field.required"
                                        aria-hidden="true"
                                        >*</span
                                    >
                                </label>
                                <input
                                    id="diag-correo"
                                    v-model="diagnosisForm.email"
                                    type="email"
                                    autocomplete="email"
                                    inputmode="email"
                                    required
                                    :aria-invalid="
                                        dErr('email') ? 'true' : 'false'
                                    "
                                    :aria-describedby="
                                        dErr('email')
                                            ? 'diag-correo-error'
                                            : 'diag-correo-ayuda'
                                    "
                                    :class="field.input"
                                />
                                <p
                                    v-if="dErr('email')"
                                    id="diag-correo-error"
                                    :class="field.error"
                                >
                                    {{ dErr('email') }}
                                </p>
                                <p
                                    v-else
                                    id="diag-correo-ayuda"
                                    :class="field.hint"
                                >
                                    Aquí te enviaremos tu acceso.
                                </p>
                            </div>

                            <div>
                                <label for="diag-telefono" :class="field.label">
                                    Teléfono
                                    <span
                                        :class="field.required"
                                        aria-hidden="true"
                                        >*</span
                                    >
                                </label>
                                <input
                                    id="diag-telefono"
                                    v-model="diagnosisForm.phone"
                                    type="tel"
                                    autocomplete="tel"
                                    inputmode="tel"
                                    required
                                    :aria-invalid="
                                        dErr('phone') ? 'true' : 'false'
                                    "
                                    :aria-describedby="
                                        dErr('phone')
                                            ? 'diag-telefono-error'
                                            : undefined
                                    "
                                    :class="field.input"
                                />
                                <p
                                    v-if="dErr('phone')"
                                    id="diag-telefono-error"
                                    :class="field.error"
                                >
                                    {{ dErr('phone') }}
                                </p>
                            </div>

                            <div>
                                <label for="diag-tamano" :class="field.label">
                                    Tamaño aproximado
                                    <span
                                        :class="field.required"
                                        aria-hidden="true"
                                        >*</span
                                    >
                                </label>
                                <select
                                    id="diag-tamano"
                                    v-model="diagnosisForm.company_size"
                                    required
                                    :aria-invalid="
                                        dErr('company_size') ? 'true' : 'false'
                                    "
                                    :aria-describedby="
                                        dErr('company_size')
                                            ? 'diag-tamano-error'
                                            : undefined
                                    "
                                    :class="field.input"
                                >
                                    <option value="" disabled>
                                        Elige una opción
                                    </option>
                                    <option
                                        v-for="size in companySizes"
                                        :key="size"
                                        :value="size"
                                    >
                                        {{ size }}
                                    </option>
                                </select>
                                <p
                                    v-if="dErr('company_size')"
                                    id="diag-tamano-error"
                                    :class="field.error"
                                >
                                    {{ dErr('company_size') }}
                                </p>
                            </div>

                            <div>
                                <label for="diag-reto" :class="field.label">
                                    Reto principal
                                    <span
                                        :class="field.required"
                                        aria-hidden="true"
                                        >*</span
                                    >
                                </label>
                                <select
                                    id="diag-reto"
                                    v-model="diagnosisForm.main_challenge"
                                    required
                                    :aria-invalid="
                                        dErr('main_challenge')
                                            ? 'true'
                                            : 'false'
                                    "
                                    :aria-describedby="
                                        dErr('main_challenge')
                                            ? 'diag-reto-error'
                                            : undefined
                                    "
                                    :class="field.input"
                                >
                                    <option value="" disabled>
                                        Elige una opción
                                    </option>
                                    <option
                                        v-for="challenge in transformationChallenges"
                                        :key="challenge"
                                        :value="challenge"
                                    >
                                        {{ challenge }}
                                    </option>
                                </select>
                                <p
                                    v-if="dErr('main_challenge')"
                                    id="diag-reto-error"
                                    :class="field.error"
                                >
                                    {{ dErr('main_challenge') }}
                                </p>
                            </div>

                            <div class="sm:col-span-2">
                                <label for="diag-contexto" :class="field.label"
                                    >Contexto adicional</label
                                >
                                <textarea
                                    id="diag-contexto"
                                    v-model="diagnosisForm.message"
                                    rows="4"
                                    placeholder="Describe brevemente qué te gustaría mejorar o transformar."
                                    :class="[field.input, 'resize-y']"
                                />
                            </div>
                        </div>

                        <div class="mt-5">
                            <label class="flex items-start gap-3">
                                <input
                                    v-model="diagnosisForm.terms"
                                    type="checkbox"
                                    class="mt-0.5 h-5 w-5 shrink-0 rounded accent-red-600"
                                    :aria-invalid="
                                        dErr('terms') ? 'true' : 'false'
                                    "
                                    :aria-describedby="
                                        dErr('terms')
                                            ? 'diag-terminos-error'
                                            : undefined
                                    "
                                />
                                <span
                                    class="text-sm leading-relaxed text-slate-600"
                                >
                                    Acepto los
                                    <Link
                                        href="/legal/terminos"
                                        class="font-medium text-slate-900 underline"
                                        >términos</Link
                                    >
                                    y la
                                    <Link
                                        href="/legal/privacidad"
                                        class="font-medium text-slate-900 underline"
                                        >política de privacidad</Link
                                    >.
                                </span>
                            </label>
                            <p
                                v-if="dErr('terms')"
                                id="diag-terminos-error"
                                :class="field.error"
                            >
                                {{ dErr('terms') }}
                            </p>
                        </div>

                        <p
                            v-if="diagnosisGeneral"
                            role="alert"
                            class="mt-5 rounded-xl border border-red-200 bg-red-50 p-3.5 text-sm text-red-800"
                        >
                            {{ diagnosisGeneral }}
                        </p>

                        <button
                            type="submit"
                            :disabled="diagnosisProcessing"
                            :aria-busy="diagnosisProcessing"
                            :class="[
                                publicButton.primary,
                                publicButton.large,
                                'mt-6 w-full sm:w-auto',
                            ]"
                        >
                            <LoaderCircle
                                v-if="diagnosisProcessing"
                                class="h-4 w-4 animate-spin"
                                aria-hidden="true"
                            />
                            {{
                                diagnosisProcessing
                                    ? 'Enviando…'
                                    : 'Solicitar diagnóstico'
                            }}
                        </button>
                    </form>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
