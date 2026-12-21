<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class StoreMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by policy and internal role middleware.
    }

    public function rules(): array
    {
        return [
            'nim' => ['required', 'string', 'max:50', 'unique:members,nim'],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'generation' => ['required', 'integer', 'min:1990', 'max:2100'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'position_id' => ['nullable', 'integer', 'exists:positions,id'],
            'full_bio' => ['nullable', 'string'],
            'status' => ['nullable', 'string', 'in:active,inactive,alumni'],
            'is_published' => ['nullable', 'boolean'],
            'public_bio' => ['nullable', 'string', 'max:500'],
        ];
    }
}
