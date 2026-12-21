<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class UpdateActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by policy and internal role middleware.
    }

    public function rules(): array
    {
        return [
            'work_program_id' => ['nullable', 'integer', 'exists:work_programs,id'],
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'in:planned,ongoing,completed,cancelled'],
            'is_public' => ['sometimes', 'boolean'],
            'schedules' => ['nullable', 'array'],
            'schedules.*.start_datetime' => ['required', 'date'],
            'schedules.*.end_datetime' => ['nullable', 'date', 'after_or_equal:schedules.*.start_datetime'],
            'schedules.*.location' => ['nullable', 'string', 'max:255'],
            'schedules.*.notes' => ['nullable', 'string'],
            'responsible_ids' => ['nullable', 'array'],
            'responsible_ids.*' => ['integer', 'exists:members,id'],
        ];
    }
}
