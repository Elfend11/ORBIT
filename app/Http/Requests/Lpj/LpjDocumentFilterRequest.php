<?php

namespace App\Http\Requests\Lpj;

use Illuminate\Foundation\Http\FormRequest;

class LpjDocumentFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by policy and internal role middleware.
    }

    public function rules(): array
    {
        return [
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'status' => ['nullable', 'in:uploaded,extracted,reviewed,verified,rejected'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
