<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, CheckCircle2, FileText } from 'lucide-vue-next';
import { computed } from 'vue';
import DiagnosisDeclaredEvidence from '@/components/diagnosis/DiagnosisDeclaredEvidence.vue';

import DiagnosisDeliverableValidationCard from '@/components/diagnosis/DiagnosisDeliverableValidationCard.vue';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    assessment: {
        id: number;
        organization_name: string;
        maturity_score: number | null;
        capacity_score: number | null;
        urgency_score: number | null;
    };
    report: {
        id: number;
        version: number;
        sections: Record<string, any>;
        published_at: string | null;
    };
    detailed_roadmap: {
        id: number;
        version: number;
        published_at: string | null;
    } | null;
    validation: {
        status: 'presented' | 'reviewed' | 'validated' | 'adjustment_requested';
        reviewed_at: string | null;
        validated_at: string | null;
        adjustment_requested_at: string | null;
        adjustment_note: string | null;
    };
    validation_endpoints: {
        review: string;
        validate: string;
        request_adjustment: string;
    };
    diagnosis_url: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Inicio',
        href: '/app',
    },
    {
        title: 'Diagnóstico 360',
        href: props.diagnosis_url,
    },
    {
        title: 'Informe Ampliado',
        href: `/diagnostico/${props.assessment.id}/informe-ampliado`,
    },
];

const sections = computed(() => props.report.sections ?? {});

function formatDate(value: string | null) {
    if (!value) return '—';

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('es-DO', {
        dateStyle: 'medium',
    }).format(date);
}
</script>

<template>
    <Head title="Informe Ampliado LAUDA 360" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <main class="min-h-full bg-muted/20 px-4 py-8 sm:px-6">
        <div class="mx-auto max-w-5xl space-y-6">
            <div>
                <Link
                    :href="diagnosis_url"
                    class="inline-flex items-center gap-2 text-sm text-muted-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Volver al diagnóstico
                </Link>

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <Badge variant="outline"> LAUDA 360 </Badge>
                    <Badge variant="secondary">
                        Informe Ampliado · V{{ report.version }}
                    </Badge>
                </div>

                <h1 class="mt-3 text-3xl font-black">Informe Ampliado</h1>
                <a :href="`/diagnostico/${assessment.id}/documentos/ampliado/${report.version}/pdf`" class="inline-block underline">Descargar PDF</a>

                <p class="mt-2 text-sm text-muted-foreground">
                    {{ assessment.organization_name }}
                    · publicado
                    {{ formatDate(report.published_at) }}
                </p>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>
                        {{
                            sections.executive_summary?.title ||
                            'Conclusión ejecutiva'
                        }}
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="leading-7">
                        {{ sections.executive_summary?.body }}
                    </p>
                </CardContent>
            </Card>

            <div class="grid gap-4 md:grid-cols-3">
                <Card>
                    <CardHeader>
                        <CardDescription> Madurez </CardDescription>
                        <CardTitle class="text-3xl">
                            {{
                                sections.maturity_interpretation?.maturity?.score ?? assessment.maturity_score ?? '—'
                            }}/100
                        </CardTitle>
                    <CardDescription
                            v-if="sections.maturity_interpretation?.maturity?.interpretation"
                            class="leading-6"
                        >
                            {{ sections.maturity_interpretation.maturity.interpretation }}
                        </CardDescription>
                    </CardHeader>
                </Card>

                <Card>
                    <CardHeader>
                        <CardDescription> Capacidad </CardDescription>
                        <CardTitle class="text-3xl">
                            {{
                                sections.maturity_interpretation?.capacity?.score ?? assessment.capacity_score ?? '—'
                            }}/100
                        </CardTitle>
                    <CardDescription
                            v-if="sections.maturity_interpretation?.capacity?.interpretation"
                            class="leading-6"
                        >
                            {{ sections.maturity_interpretation.capacity.interpretation }}
                        </CardDescription>
                    </CardHeader>
                </Card>

                <Card>
                    <CardHeader>
                        <CardDescription> Urgencia </CardDescription>
                        <CardTitle class="text-3xl">
                            {{
                                sections.maturity_interpretation?.urgency?.score ?? assessment.urgency_score ?? '—'
                            }}/100
                        </CardTitle>
                    <CardDescription
                            v-if="sections.maturity_interpretation?.urgency?.interpretation"
                            class="leading-6"
                        >
                            {{ sections.maturity_interpretation.urgency.interpretation }}
                        </CardDescription>
                    </CardHeader>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>Contexto del negocio</CardTitle>
                    <CardDescription>
                        {{ sections.business_context?.activity_type || '—' }}
                        ·
                        {{ sections.business_context?.sector || '—' }}
                        ·
                        {{ sections.business_context?.customer_market || '—' }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <p class="text-sm text-muted-foreground">
                        {{ sections.business_context?.description || '—' }}
                    </p>
                    <p class="leading-7">
                        {{ sections.business_context?.interpretation }}
                    </p>
                </CardContent>
            </Card>

            <Card v-if="sections.improvement_opportunities">
                <CardHeader><CardTitle>{{ sections.improvement_opportunities.title }}</CardTitle></CardHeader>
                <CardContent class="space-y-3">
                    <p v-if="!sections.improvement_opportunities.items?.length" class="text-sm text-muted-foreground">Sin brechas iniciales u oportunidades de mejora en los niveles intermedios declarados.</p>
                    <p v-for="item in sections.improvement_opportunities.items" :key="item.key" class="text-sm">{{ item.label }} · {{ item.score }}/100 · {{ item.classification_label }}</p>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Análisis por dimensión</CardTitle>
                </CardHeader>
                <CardContent class="space-y-3">
                    <div
                        v-for="item in sections.dimension_analysis?.items ?? []"
                        :key="item.key"
                        class="rounded-2xl border p-4"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <p class="font-bold">
                                {{ item.label }}
                            </p>
                            <Badge variant="outline">
                                {{ item.score }}/100 ·
                                {{ item.band }}
                            </Badge>
                        </div>
                        <p class="mt-2 text-sm leading-6 text-muted-foreground">
                            {{ item.classification_label ? `${item.classification_label}. ` : '' }}{{ item.interpretation }}
                        </p>
                        <DiagnosisDeclaredEvidence :items="item.evidence" />
                    </div>
                </CardContent>
            </Card>

            <div class="grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle>
                            {{ sections.critical_gaps?.title || 'Brechas críticas' }}
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <p
                            v-if="sections.critical_gaps?.items?.length === 0 && sections.critical_gaps?.empty_message"
                            class="text-sm text-muted-foreground"
                        >
                            {{ sections.critical_gaps.empty_message }}
                        </p>
                        <div
                            v-for="item in sections.critical_gaps?.items ?? []"
                            :key="item.key"
                        >
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <p class="font-bold">
                                    {{ item.label }}
                                </p>
                                <Badge variant="outline">
                                    {{ item.score }}/100
                                </Badge>
                            </div>
                            <p
                                class="mt-1 text-sm leading-6 text-muted-foreground"
                            >
                                {{ item.impact }}
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{{ sections.relative_strengths?.title || 'Fortalezas relativas' }}</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div
                            v-for="item in sections.relative_strengths?.items ??
                            []"
                            :key="item.key"
                        >
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <p class="font-bold">
                                    {{ item.label }}
                                </p>
                                <Badge variant="outline">
                                    {{ item.score }}/100
                                </Badge>
                            </div>
                            <p
                                class="mt-1 text-sm leading-6 text-muted-foreground"
                            >
                                {{ item.note }}
                            </p>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle> Implicaciones para el negocio </CardTitle>
                </CardHeader>
                <CardContent>
                    <ul class="space-y-3">
                        <li
                            v-for="(item, index) in sections
                                .business_implications?.items ?? []"
                            :key="index"
                            class="flex gap-3 text-sm leading-6"
                        >
                            <CheckCircle2
                                class="mt-1 size-4 shrink-0 text-primary"
                            />
                            <span>{{ item }}</span>
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Focos recomendados</CardTitle>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="sections.recommended_focus?.source_note"
                        class="mb-3 text-sm text-muted-foreground"
                    >
                        {{ sections.recommended_focus.source_note }}
                    </p>
                    <ol class="space-y-3">
                        <li
                            v-for="(item, index) in sections.recommended_focus
                                ?.items ?? []"
                            :key="index"
                            class="rounded-2xl border p-4"
                        >
                            <p class="font-bold">Prioridad {{ index + 1 }}</p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ item }}
                            </p>
                        </li>
                    </ol>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle> Capacidad interna para ejecutar el cambio </CardTitle>
                    <CardDescription>
                        Puntaje de capacidad:
                        {{
                            sections.execution_capacity?.capacity_score ??
                            sections.modality_and_capacity?.capacity_score ??
                            '—'
                        }}/100
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <p class="leading-7">
                        Este indicador ayuda a dimensionar la capacidad interna
                        disponible para convertir los hallazgos en acciones.
                        No define una modalidad comercial ni implica
                        contratación.
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle> Del Informe Ampliado al Roadmap </CardTitle>
                </CardHeader>
                <CardContent class="space-y-4">
                    <p class="leading-7">
                        {{ sections.next_step_note?.body }}
                    </p>

                    <div
                        class="flex gap-3 rounded-2xl border bg-muted/30 p-4 text-sm text-muted-foreground"
                    >
                        <FileText class="mt-0.5 size-5 shrink-0" />
                        <p>
                            El Roadmap Detallado es un entregable posterior y
                            separado. Ningún servicio adicional se activa
                            automáticamente.
                        </p>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Roadmap Detallado</CardTitle>
                    <CardDescription>
                        Siguiente entregable gratuito del Diagnóstico 360.
                    </CardDescription>
                </CardHeader>

                <CardContent class="space-y-4">
                    <p class="text-sm leading-6 text-muted-foreground">
                        El Roadmap transforma los hallazgos de este informe en
                        fases, prioridades, iniciativas, responsables,
                        dependencias e indicadores.
                    </p>

                    <Button v-if="detailed_roadmap" as-child>
                        <Link
                            :href="`/diagnostico/${assessment.id}/roadmap-detallado`"
                        >
                            Ver Roadmap Detallado
                        </Link>
                    </Button>

                    <div
                        v-else
                        class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
                    >
                        El Roadmap Detallado será preparado y presentado como
                        parte del flujo gratuito del Diagnóstico 360.
                    </div>
                </CardContent>
            </Card>

            <DiagnosisDeliverableValidationCard
                :validation="validation"
                :endpoints="validation_endpoints"
            />

            <div class="flex justify-center">
                <Button as-child variant="outline">
                    <Link :href="diagnosis_url">
                        <ArrowLeft class="mr-2 size-4" />
                        Volver al Diagnóstico LAUDA 360
                    </Link>
                </Button>
            </div>
        </div>
    </main>
    </AppLayout>
</template>
