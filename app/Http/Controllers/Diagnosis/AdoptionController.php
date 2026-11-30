<?php

namespace App\Http\Controllers\Diagnosis;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DiagnosisAssessment;
use App\Services\Diagnosis\DiagnosisAdoption;
use App\Services\Diagnosis\DiagnosisDocument;
use App\Services\Diagnosis\DiagnosisFreeDeliverablesOrchestrator;
use App\Services\Diagnosis\DiagnosisPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class AdoptionController extends Controller
{
    public function show(DiagnosisAssessment $assessment, DiagnosisDocument $documents)
    {
        Gate::authorize('adopt', $assessment);

        return Inertia::render('Diagnosis/Adoption', [
            'assessmentId' => $assessment->id, 'company' => $assessment->organization_name, 'activity' => $assessment->business_activity_description,
            'context' => $assessment->adoption_context, 'areas' => DiagnosisAdoption::AREAS, 'states' => DiagnosisAdoption::STATES,
            'intents' => DiagnosisAdoption::INTENTS, 'suggestions' => DiagnosisAdoption::GOALS,
            'versions' => $documents->versions($assessment), 'titles' => DiagnosisDocument::TITLES,
        ]);
    }

    public function save(Request $request, DiagnosisAssessment $assessment, DiagnosisAdoption $adoption, DiagnosisFreeDeliverablesOrchestrator $publisher)
    {
        Gate::authorize('adopt', $assessment);
        $finish = $request->boolean('finish');
        $required = $finish ? 'required' : 'nullable';
        $validated = $request->validate([
            'revision' => ['required', 'integer', 'min:0'], 'finish' => ['required', 'boolean'],
            'goals' => [$required, 'array', 'list', 'max:16'], 'goals.*' => ['required', 'string', 'max:140', 'distinct:ignore_case'],
            'systems' => [$required, 'array', 'list', 'max:'.count(DiagnosisAdoption::AREAS)],
            'systems.*' => ['array:area,state,intent,goal,name,need'],
            'systems.*.area' => ['required', 'distinct', Rule::in(array_keys(DiagnosisAdoption::AREAS))],
            'systems.*.state' => [$required, Rule::in(array_keys(DiagnosisAdoption::STATES))],
            'systems.*.intent' => ['nullable', Rule::in(array_keys(DiagnosisAdoption::INTENTS))],
            'systems.*.goal' => ['nullable', 'string', 'max:140'],
            'systems.*.name' => ['nullable', 'string', 'max:120'], 'systems.*.need' => ['nullable', 'string', 'max:500'],
            'information' => ['nullable', 'string', 'max:600'], 'indicators' => ['nullable', 'string', 'max:600'],
        ]);
        $input = ['systems' => $validated['systems'] ?? [], 'goals' => $validated['goals'] ?? [],
            'information' => $validated['information'] ?? null, 'indicators' => $validated['indicators'] ?? null];
        if ($finish) {
            foreach ($input['systems'] as $index => &$row) {
                if ($row['state'] === 'na') {
                    $row = ['area' => $row['area'], 'state' => 'na', 'intent' => 'keep', 'goal' => null];
                    continue;
                }
                if (empty($row['intent'])) {
                    throw ValidationException::withMessages(["systems.$index.intent" => 'Seleccione la preferencia del área.']);
                }
                $row['goal'] ??= $input['goals'][0];
                if (! in_array($row['goal'], $input['goals'], true)) {
                    throw ValidationException::withMessages(["systems.$index.goal" => 'Seleccione uno de los objetivos vigentes.']);
                }
            }
            unset($row);
        }
        DiagnosisAssessment::writeTransaction(function () use ($assessment, $input, $validated, $finish, $request, $adoption, $publisher) {
            $locked = DiagnosisAssessment::lockForUpdate()->findOrFail($assessment->id);
            Gate::authorize('adopt', $locked);
            $current = $locked->adoption_context ?? [];
            if (! empty($current['completed_at']) && $finish && $this->sameInput($current['input'], $input)) {
                return;
            }
            if (! empty($current['completed_at']) || (int) $validated['revision'] !== ($current['revision'] ?? 0)) {
                throw ValidationException::withMessages(['revision' => 'La ruta cambió. Recargue la página antes de continuar.']);
            }
            $context = ['revision' => 1 + ($current['revision'] ?? 0), 'input' => $input, 'completed_at' => null];
            if ($finish) {
                $matches = $adoption->recommendations($input, $adoption->catalog(Company::findOrFail($locked->organization_id), $request->user()),
                    (int) $locked->urgency_score, (int) $locked->capacity_score);
                $publisher->publishAdoption($locked, $request->user(), $input, $matches);
                $context['recommendations'] = $matches;
                $context['completed_at'] = now()->toISOString();
            }
            $locked->forceFill(['adoption_context' => $context])->save();
        });

        return to_route('diagnosis.adoption', $assessment);
    }

    private function sameInput(array $stored, array $submitted): bool
    {
        // MySQL JSON can reorder object keys. Preserve the order of goals and areas, and scalar types.
        $normalized = [];
        foreach ([$stored, $submitted] as $index => $value) {
            ksort($value);
            foreach ($value['systems'] as &$row) {
                ksort($row);
            }
            unset($row);
            $normalized[$index] = $value;
        }

        return $normalized[0] === $normalized[1];
    }

    public function download(DiagnosisAssessment $assessment, string $type, int $version, DiagnosisDocument $documents, DiagnosisPdf $pdf)
    {
        Gate::authorize('view', $assessment);
        abort_unless($assessment->status === 'reviewed' && $assessment->published_at, 404);
        $sections = $documents->sections($assessment, $type, $version);
        $lines = [$assessment->organization_name, 'Fecha de evaluación: '.($assessment->submitted_at ?? $assessment->published_at)->toDateString(),
            'Metodología: '.$assessment->methodology_version.' · Versión documental: '.$version, 'Resultados basados en información declarada por la empresa. No constituyen una auditoría independiente.', '',
            ...$documents->lines($sections)];

        return response($pdf->render(DiagnosisDocument::TITLES[$type], $lines), 200, [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="LAUDA360-'.$assessment->id.'-'.$type.'-v'.$version.'.pdf"',
        ]);
    }
}
