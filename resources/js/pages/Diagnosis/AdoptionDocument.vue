<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
defineProps<{
    title: string;
    company: string;
    lines: string[];
    download: string;
    back: string;
}>();
</script>

<template>
    <Head :title="title" />
    <main class="mx-auto max-w-3xl space-y-4 px-5 py-10">
        <Link :href="back" class="underline">Volver al diagnóstico</Link>
        <header>
            <h1 class="text-3xl font-bold">{{ title }}</h1>
            <p>{{ company }}</p>
        </header>
        <a :href="download" class="underline">Descargar PDF</a>
        <div
            v-for="(line, index) in lines"
            :key="index"
            :class="line ? 'leading-relaxed' : 'h-2'"
        >
            {{ line }}
        </div>
        <p class="text-sm">
            Resultados basados en información declarada por la empresa. No
            constituyen una auditoría independiente.
        </p>
    </main>
</template>
