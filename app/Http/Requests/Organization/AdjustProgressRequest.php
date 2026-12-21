<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class AdjustProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by policy and internal role middleware.
    }

    public function rules(): array
    {
        return [
            'adjusted_progress_value' => ['required', 'numeric', 'min:0', 'max:100'],
            'reason' => ['required', 'string', 'min:5'],
        ];
    }
}
