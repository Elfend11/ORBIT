<?php

namespace App\Http\Requests\Evaluation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class EvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by internal role middleware.
    }

    public function rules(): array
    {
        $isUpdate = $this->isMethod('put') || $this->isMethod('patch');
        $required = $isUpdate ? 'sometimes' : 'required';

        return [
            'work_program_id' => ['nullable', 'integer', 'exists:work_programs,id'],
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'results' => [$required, 'string'],
            'obstacles' => ['nullable', 'string'],
            'solutions' => ['nullable', 'string'],
            'recommendations' => ['nullable', 'string'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $evaluation = $this->route('evaluation');
                $workProgramId = $this->input('work_program_id') ?? $evaluation?->work_program_id;
                $activityId = $this->input('activity_id') ?? $evaluation?->activity_id;

                if (! $workProgramId && ! $activityId) {
                    $validator->errors()->add('work_program_id', 'Evaluasi harus dikaitkan dengan program kerja dan/atau kegiatan.');
                }
            },
        ];
    }
}
