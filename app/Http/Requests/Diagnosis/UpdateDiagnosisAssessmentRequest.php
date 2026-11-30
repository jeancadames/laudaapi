<?php

namespace App\Http\Requests\Diagnosis;

use App\Models\DiagnosisAssessment;
use App\Services\Diagnosis\DiagnosisBusinessProfileService;
use App\Services\Diagnosis\Lauda360ScoringService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateDiagnosisAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assessment = $this->route('assessment');

        return $assessment instanceof DiagnosisAssessment
            && ($this->user()?->can('update', $assessment) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(
            app(DiagnosisBusinessProfileService::class)
                ->normalize($this->all())
        );
    }

    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'answers' => ['present', 'array'],
            'answers.*' => ['required', 'integer', 'between:1,5'],
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'string', 'max:2000'],
            'current_step' => [
                'required',
                'integer',
                'between:1,'.config(
                    'lauda360_diagnosis.steps',
                    11
                ),
            ],
            ...app(DiagnosisBusinessProfileService::class)
                ->rules($this->all()),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $validIds = app(
                    Lauda360ScoringService::class
                )->allQuestionIds();

                $answerIds = array_keys(
                    (array) $this->input('answers', [])
                );

                $noteIds = array_keys(
                    (array) $this->input('notes', [])
                );

                $unexpectedAnswers = array_diff(
                    $answerIds,
                    $validIds
                );

                $unexpectedNotes = array_diff(
                    $noteIds,
                    $validIds
                );

                if ($unexpectedAnswers !== []) {
                    $validator->errors()->add(
                        'answers',
                        'Se recibieron preguntas que no pertenecen a la versión vigente del diagnóstico.'
                    );
                }

                if ($unexpectedNotes !== []) {
                    $validator->errors()->add(
                        'notes',
                        'Se recibieron notas para preguntas no válidas.'
                    );
                }
            },
        ];
    }
}
