<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class MemberFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by policy and internal role middleware.
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
