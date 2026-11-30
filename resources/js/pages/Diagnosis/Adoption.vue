<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

type System = {
    area: string;
    name?: string;
    state?: string;
    intent?: string;
    goal?: string;
    need?: string;
};
type Input = {
    systems: System[];
    goals: string[];
    information?: string;
    indicators?: string;
};
type Match = {
    solution: string;
    goal: string;
    area: string;
    need: string;
    priority: string;
    reason: string;
    availability: string;
    prerequisite?: string;
};
const props = defineProps<{
    assessmentId: number;
    company: string;
    activity?: string;
    context: {
        revision: number;
        completed_at?: string;
        input: Input;
        recommendations?: Match[];
    } | null;
    areas: Record<string, string>;
    states: Record<string, string>;
    intents: Record<string, string>;
    suggestions: string[];
    versions: Record<string, number[]>;
    titles: Record<string, string>;
}>();
const base = '/diagnostico/' + props.assessmentId;
const initial = props.context?.input;
const form = useForm({
    goals: [...(initial?.goals ?? [])],
    systems: (initial?.systems ?? []).map((row) => ({ ...row })),
    information: initial?.information ?? '',
    indicators: initial?.indicators ?? '',
    revision: props.context?.revision ?? 0,
    finish: false,
});
const views: Record<string, string> = {
    diagnostico: '',
    ampliado: '/informe-ampliado',
    roadmap: '/roadmap-detallado',
    plan: '/plan-implementacion',
};
const goal = ref('');
const area = ref('');
const notice = ref('');
const remaining = computed(() =>
    Object.entries(props.areas).filter(
        ([key]) => !form.systems.some((row) => row.area === key),
    ),
);
function addGoal() {
    const text = goal.value.trim();
    if (
        !text ||
        form.goals.some((item) => item.toLowerCase() === text.toLowerCase())
    )
        return;
    form.goals.push(text);
    goal.value = '';
}
function removeGoal(index: number) {
    const [removed] = form.goals.splice(index, 1);
    for (const row of form.systems) if (row.goal === removed) row.goal = '';
}
function addArea() {
    if (!area.value) return;
    form.systems.push({
        area: area.value,
        state: '',
        intent: '',
        goal: '',
        name: '',
        need: '',
    });
    area.value = '';
}
function submit(finish: boolean) {
    form.revision = props.context?.revision ?? 0;
    form.finish = finish;
    form.post(base + '/ruta', {
        preserveScroll: true,
        onSuccess: () => {
            notice.value = finish ? 'Ruta completada' : 'Borrador guardado';
        },
    });
}
</script>

<template>
    <Head title="Ruta de Transformación · LAUDA 360" />
    <main class="mx-auto max-w-3xl space-y-7 px-5 py-10 [overflow-wrap:anywhere]">
        <Link :href="base" class="underline">Volver al diagnóstico</Link>
        <header>
            <p class="mb-2 text-sm font-semibold text-red-700">LAUDA 360 · {{ context?.completed_at ? 'Ruta completada' : context ? 'Borrador guardado' : 'Etapa opcional' }}</p>
            <h1 class="text-3xl font-bold">Ruta de Transformación</h1>
            <p>{{ company }}</p>
            <p v-if="activity">{{ activity }}</p>
            <a v-if="context?.completed_at" href="#mis-documentos" class="mt-3 inline-block underline">Ir a mis documentos</a>
        </header>
        <p v-if="notice" role="status">{{ notice }}</p>
        <form
            v-if="!context?.completed_at"
            class="space-y-6"
            @submit.prevent="submit(false)"
        >
            <p>
                Puede guardar y volver después. Al finalizar recibirá sus tres
                documentos gratuitos.
            </p>
            <fieldset>
                <legend>Objetivos en orden de prioridad</legend>
                <ol class="list-decimal pl-6">
                    <li v-for="(item, i) in form.goals" :key="item">
                        {{ item }}
                        <button
                            v-if="i > 0"
                            type="button"
                            class="underline"
                            :aria-label="'Subir ' + item"
                            @click="
                                form.goals.splice(
                                    i - 1,
                                    0,
                                    ...form.goals.splice(i, 1),
                                )
                            "
                        >
                            Subir
                        </button>
                        <button
                            type="button"
                            class="underline"
                            :aria-label="'Quitar ' + item"
                            @click="removeGoal(i)"
                        >
                            Quitar
                        </button>
                    </li>
                </ol>
                <label
                    >Elija o escriba un objetivo<input
                        v-model="goal"
                        list="suggestions"
                        maxlength="140"
                        @keydown.enter.prevent="addGoal"
                /></label>
                <datalist id="suggestions">
                    <option
                        v-for="option in suggestions"
                        :key="option"
                        :value="option"
                    />
                </datalist>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="!goal.trim() || form.goals.length >= 16"
                    @click="addGoal"
                    >Agregar objetivo</Button
                >
            </fieldset>
            <fieldset>
                <legend>Sistemas actuales</legend>
                <div
                    v-for="(row, index) in form.systems"
                    :key="row.area"
                    class="mb-5 space-y-2 rounded border p-4"
                >
                    <h2 class="font-semibold">{{ areas[row.area] }}</h2>
                    <label
                        >Situación<select v-model="row.state">
                            <option value="">Seleccionar</option>
                            <option
                                v-for="(label, key) in states"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select></label
                    >
                    <template v-if="row.state !== 'na'">
                        <label
                            >Preferencia<select v-model="row.intent">
                                <option value="">Seleccionar</option>
                                <option
                                    v-for="(label, key) in intents"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ label }}
                                </option>
                            </select></label
                        >
                        <label
                            >Nombre del sistema (opcional)<input
                                v-model="row.name"
                                maxlength="120"
                        /></label>
                        <label
                            >Necesidad o limitación (opcional)<input
                                v-model="row.need"
                                maxlength="500"
                        /></label>
                        <label
                            >Objetivo relacionado<select v-model="row.goal">
                                <option value="">
                                    Primer objetivo de la lista
                                </option>
                                <option
                                    v-for="option in form.goals"
                                    :key="option"
                                >
                                    {{ option }}
                                </option>
                            </select></label
                        >
                    </template>
                    <button
                        type="button"
                        class="underline"
                        @click="form.systems.splice(index, 1)"
                    >
                        Quitar área
                    </button>
                </div>
                <label
                    >Área relevante<select v-model="area">
                        <option value="">Seleccionar</option>
                        <option
                            v-for="[key, label] in remaining"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select></label
                >
                <Button
                    type="button"
                    variant="outline"
                    :disabled="!area"
                    @click="addArea"
                    >Agregar área</Button
                >
            </fieldset>
            <label
                >¿Qué información necesita? (opcional)<textarea
                    v-model="form.information"
                    maxlength="600"
                />
            </label>
            <label
                >Indicadores que le interesan (opcional)<input
                    v-model="form.indicators"
                    maxlength="600"
            /></label>
            <div v-if="Object.keys(form.errors).length" role="alert">
                <p v-for="(message, key) in form.errors" :key="key">
                    {{ message }}
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="form.processing"
                    >{{ form.processing && !form.finish ? 'Guardando…' : 'Guardar borrador' }}</Button
                >
                <Button
                    type="button"
                    :disabled="form.processing"
                    @click="submit(true)"
                    >{{ form.processing && form.finish ? 'Generando documentos…' : 'Finalizar y generar documentos' }}</Button
                >
            </div>
        </form>
        <section v-else class="space-y-5">
            <div class="rounded-xl border p-5">
                <h2 class="font-semibold">Objetivos de {{ company }}</h2>
                <ol class="list-decimal pl-5"><li v-for="item in context.input.goals" :key="item">{{ item }}</li></ol>
                <h2 class="mt-4 font-semibold">Sistemas y necesidades</h2>
                <ul><li v-for="row in context.input.systems" :key="row.area" class="mt-2">
                    <strong>{{ areas[row.area] }}</strong> · {{ states[row.state ?? ''] }}
                    <span v-if="row.name"> · {{ row.name }}</span>
                    <span v-if="row.need"> · {{ row.need }}</span>
                </li></ul>
            </div>
            <h2 class="text-xl font-semibold">Adopción recomendada</h2>
            <p v-if="!context.recommendations?.length">
                Actualmente no hay soluciones disponibles que coincidan con sus
                necesidades y preferencias.
            </p>
            <ol class="list-decimal space-y-4 pl-6">
                <li v-for="item in context.recommendations" :key="item.area">
                    <strong>{{ item.solution }} · {{ item.priority }}</strong>
                    <p>{{ item.goal }} · {{ item.need }}</p>
                    <p>{{ item.reason }} {{ item.prerequisite }}</p>
                    <p>{{ item.availability }}</p>
                </li>
            </ol>
        </section>
        <section id="mis-documentos" class="rounded-xl border p-5">
            <h2 class="text-xl font-semibold">Mis documentos</h2>
            <div v-for="(numbers, type) in versions" :key="type">
                <Link
                    v-if="numbers.length"
                    class="mt-3 block font-semibold underline"
                    :href="base + views[type]"
                    >Consultar {{ titles[type] }}</Link
                ><a
                    v-for="v in numbers"
                    :key="v"
                    class="block underline"
                    :href="base + '/documentos/' + type + '/' + v + '/pdf'"
                    >{{ titles[type] }} · v{{ v }} (PDF)</a
                >
            </div>
        </section>
    </main>
</template>

<style scoped>
fieldset {
    border-top: 1px solid currentColor;
    padding: 1rem 0;
}
legend {
    font-size: 1.15rem;
    font-weight: 600;
    padding-right: 0.75rem;
}
label {
    display: block;
    margin: 0.65rem 0;
}
input,
select,
textarea {
    display: block;
    border: 1px solid #888;
    border-radius: 0.35rem;
    width: 100%;
    padding: 0.45rem;
    background: var(--background);
}
li button {
    margin-left: 0.5rem;
}
</style>
