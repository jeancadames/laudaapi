<script setup lang="ts">
/**
 * Solicitud de demo o consulta general → POST /contact (ContactRequest).
 * Contrato propuesto a Codex (C3): `topic` legible, `terms` aceptado y
 * `metadata.request_type` = demo_request | general_contact,
 * `metadata.solution_interest` = clave de la solución (o vacío).
 */
import { Link } from '@inertiajs/vue3';
import { CheckCircle2, LoaderCircle } from 'lucide-vue-next';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import {
    contactPrefill,
    fieldErrors,
    focusFirstError,
    GENERIC_FAILURE,
    jsonHeaders,
    refreshCsrf,
    SESSION_EXPIRED,
    type ContactReason,
    type FieldErrors,
} from '@/lib/publicRequests';
import {
    sectorSolutions,
    solutionName,
    solutions,
} from '@/lib/publicSolutions';
import { field, publicButton } from './publicUi';

const reasons: { value: ContactReason; label: string; hint: string }[] = [
    {
        value: 'demo',
        label: 'Solicitar demo',
        hint: 'Te mostramos la solución con tu caso.',
    },
    {
        value: 'consulta',
        label: 'Consulta general',
        hint: 'Precios, alcance o cualquier duda.',
    },
];

const blank = () => ({
    reason: 'demo' as ContactReason,
    solution: '',
    name: '',
    email: '',
    company: '',
    phone: '',
    message: '',
    terms: false,
});

const form = reactive(blank());
const errors = ref<FieldErrors>({});
const general = ref('');
const processing = ref(false);
const sentTo = ref('');
const formEl = ref<HTMLFormElement | null>(null);
const nameInput = ref<HTMLInputElement | null>(null);
const doneHeading = ref<HTMLElement | null>(null);

const submitLabel = computed(() =>
    form.reason === 'demo' ? 'Solicitar demo' : 'Enviar consulta',
);

function topic(): string {
    const name = solutionName(form.solution);

    if (form.reason === 'demo') {
        return name ? `Solicitud de demo · ${name}` : 'Solicitud de demo';
    }

    return name ? `Consulta general · ${name}` : 'Consulta general';
}

function validate(): FieldErrors {
    const found: FieldErrors = {};

    if (form.name.trim().length < 2) found.name = 'Escribe tu nombre.';
    if (!/^\S+@\S+\.\S+$/.test(form.email.trim())) {
        found.email =
            'Escribe un correo válido, por ejemplo nombre@empresa.com.';
    }
    if (form.phone.trim() && !/^[0-9+()\s.-]{7,}$/.test(form.phone.trim())) {
        found.phone = 'Escribe un teléfono válido.';
    }
    if (!form.terms)
        found.terms = 'Debes aceptar los términos y la política de privacidad.';

    return found;
}

function send(payload: object) {
    return fetch('/contact', {
        method: 'POST',
        headers: jsonHeaders(),
        credentials: 'same-origin',
        body: JSON.stringify(payload),
    });
}

async function submit() {
    if (processing.value) return;

    general.value = '';
    errors.value = validate();

    if (Object.keys(errors.value).length) {
        await nextTick();
        focusFirstError(formEl.value);

        return;
    }

    processing.value = true;

    const payload = {
        name: form.name,
        email: form.email,
        company: form.company,
        phone: form.phone,
        topic: topic(),
        message: form.message,
        terms: form.terms,
        metadata: {
            source: 'laudaapi.com',
            request_type:
                form.reason === 'demo' ? 'demo_request' : 'general_contact',
            solution_interest: form.solution || null,
        },
    };

    try {
        let response = await send(payload);

        if (response.status === 419 && (await refreshCsrf())) {
            response = await send(payload);
        }

        const data = await response.json().catch(() => ({}));

        if (response.status === 419) {
            general.value = SESSION_EXPIRED;

            return;
        }

        if (response.status === 422) {
            errors.value = fieldErrors(data.errors);

            if (!Object.keys(errors.value).length)
                general.value = GENERIC_FAILURE;

            await nextTick();
            focusFirstError(formEl.value);

            return;
        }

        if (!response.ok || data.success === false) {
            general.value = GENERIC_FAILURE;

            return;
        }

        sentTo.value = form.email.trim();
        Object.assign(form, blank());
        await nextTick();
        doneHeading.value?.focus();
    } catch {
        general.value = GENERIC_FAILURE;
    } finally {
        processing.value = false;
    }
}

function again() {
    sentTo.value = '';
    nextTick(() => nameInput.value?.focus());
}

watch(
    () => contactPrefill.nonce,
    () => {
        form.reason = contactPrefill.reason;
        form.solution = contactPrefill.solution;
        sentTo.value = '';
        nextTick(() => nameInput.value?.focus({ preventScroll: true }));
    },
);

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const motivo = params.get('motivo');
    const solucion = params.get('solucion') ?? '';

    if (motivo === 'demo' || motivo === 'consulta') form.reason = motivo;
    if (solutionName(solucion)) form.solution = solucion;
});

function err(key: string) {
    return errors.value[key];
}
</script>

<template>
    <div
        v-if="sentTo"
        class="flex h-full flex-col items-start justify-center gap-4 p-6 sm:p-8"
        role="status"
    >
        <span
            class="flex h-11 w-11 items-center justify-center rounded-full bg-emerald-50 text-emerald-700"
        >
            <CheckCircle2 class="h-6 w-6" aria-hidden="true" />
        </span>
        <h3
            ref="doneHeading"
            tabindex="-1"
            class="text-xl font-semibold text-slate-950 outline-none"
        >
            Recibimos tu solicitud
        </h3>
        <p class="text-base text-slate-600">
            Te escribiremos a
            <span class="font-medium text-slate-900">{{ sentTo }}</span> en
            horario laborable. Si es urgente, escríbenos a
            <a
                href="mailto:contacto@laudaapi.com"
                class="font-medium text-slate-900 underline"
                >contacto@laudaapi.com</a
            >.
        </p>
        <button type="button" :class="publicButton.secondary" @click="again">
            Enviar otra solicitud
        </button>
    </div>

    <form
        v-else
        ref="formEl"
        novalidate
        class="p-6 sm:p-8"
        @submit.prevent="submit"
    >
        <fieldset>
            <legend class="text-sm font-medium text-slate-800">
                ¿Qué necesitas?
            </legend>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                <label
                    v-for="reason in reasons"
                    :key="reason.value"
                    :class="[
                        'flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-slate-500',
                        form.reason === reason.value
                            ? 'border-slate-950 bg-slate-50'
                            : 'border-slate-300 bg-white hover:border-slate-400',
                    ]"
                >
                    <input
                        v-model="form.reason"
                        type="radio"
                        name="reason"
                        :value="reason.value"
                        class="mt-1 h-4 w-4 accent-red-600"
                    />
                    <span>
                        <span
                            class="block text-sm font-semibold text-slate-950"
                            >{{ reason.label }}</span
                        >
                        <span class="block text-sm text-slate-600">{{
                            reason.hint
                        }}</span>
                    </span>
                </label>
            </div>
        </fieldset>

        <div class="mt-5 grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="contacto-solucion" :class="field.label"
                    >Solución de interés</label
                >
                <select
                    id="contacto-solucion"
                    v-model="form.solution"
                    :class="field.input"
                >
                    <option value="">Aún no lo sé</option>
                    <optgroup label="Soluciones">
                        <option
                            v-for="item in solutions"
                            :key="item.key"
                            :value="item.key"
                        >
                            {{ item.name }}
                        </option>
                    </optgroup>
                    <optgroup label="Bajo solicitud">
                        <option
                            v-for="item in sectorSolutions"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }}
                        </option>
                    </optgroup>
                </select>
            </div>

            <div>
                <label for="contacto-nombre" :class="field.label">
                    Nombre
                    <span :class="field.required" aria-hidden="true">*</span>
                </label>
                <input
                    id="contacto-nombre"
                    ref="nameInput"
                    v-model="form.name"
                    type="text"
                    autocomplete="name"
                    required
                    :aria-invalid="err('name') ? 'true' : 'false'"
                    :aria-describedby="
                        err('name') ? 'contacto-nombre-error' : undefined
                    "
                    :class="field.input"
                />
                <p
                    v-if="err('name')"
                    id="contacto-nombre-error"
                    :class="field.error"
                >
                    {{ err('name') }}
                </p>
            </div>

            <div>
                <label for="contacto-correo" :class="field.label">
                    Correo
                    <span :class="field.required" aria-hidden="true">*</span>
                </label>
                <input
                    id="contacto-correo"
                    v-model="form.email"
                    type="email"
                    autocomplete="email"
                    inputmode="email"
                    required
                    :aria-invalid="err('email') ? 'true' : 'false'"
                    :aria-describedby="
                        err('email') ? 'contacto-correo-error' : undefined
                    "
                    :class="field.input"
                />
                <p
                    v-if="err('email')"
                    id="contacto-correo-error"
                    :class="field.error"
                >
                    {{ err('email') }}
                </p>
            </div>

            <div>
                <label for="contacto-empresa" :class="field.label"
                    >Empresa</label
                >
                <input
                    id="contacto-empresa"
                    v-model="form.company"
                    type="text"
                    autocomplete="organization"
                    :aria-invalid="err('company') ? 'true' : 'false'"
                    :class="field.input"
                />
                <p v-if="err('company')" :class="field.error">
                    {{ err('company') }}
                </p>
            </div>

            <div>
                <label for="contacto-telefono" :class="field.label"
                    >Teléfono</label
                >
                <input
                    id="contacto-telefono"
                    v-model="form.phone"
                    type="tel"
                    autocomplete="tel"
                    inputmode="tel"
                    :aria-invalid="err('phone') ? 'true' : 'false'"
                    :aria-describedby="
                        err('phone') ? 'contacto-telefono-error' : undefined
                    "
                    :class="field.input"
                />
                <p
                    v-if="err('phone')"
                    id="contacto-telefono-error"
                    :class="field.error"
                >
                    {{ err('phone') }}
                </p>
            </div>

            <div class="sm:col-span-2">
                <label for="contacto-mensaje" :class="field.label"
                    >Mensaje</label
                >
                <textarea
                    id="contacto-mensaje"
                    v-model="form.message"
                    rows="4"
                    placeholder="Cuéntanos qué quieres resolver."
                    :class="[field.input, 'resize-y']"
                />
            </div>
        </div>

        <div class="mt-5">
            <label class="flex items-start gap-3">
                <input
                    v-model="form.terms"
                    type="checkbox"
                    class="mt-0.5 h-5 w-5 shrink-0 rounded accent-red-600"
                    :aria-invalid="err('terms') ? 'true' : 'false'"
                    :aria-describedby="
                        err('terms') ? 'contacto-terminos-error' : undefined
                    "
                />
                <span class="text-sm leading-relaxed text-slate-600">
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
                v-if="err('terms')"
                id="contacto-terminos-error"
                :class="field.error"
            >
                {{ err('terms') }}
            </p>
        </div>

        <p
            v-if="general"
            role="alert"
            class="mt-5 rounded-xl border border-red-200 bg-red-50 p-3.5 text-sm text-red-800"
        >
            {{ general }}
        </p>

        <button
            type="submit"
            :disabled="processing"
            :aria-busy="processing"
            :class="[
                publicButton.primary,
                publicButton.large,
                'mt-6 w-full sm:w-auto',
            ]"
        >
            <LoaderCircle
                v-if="processing"
                class="h-4 w-4 animate-spin"
                aria-hidden="true"
            />
            {{ processing ? 'Enviando…' : submitLabel }}
        </button>
    </form>
</template>
