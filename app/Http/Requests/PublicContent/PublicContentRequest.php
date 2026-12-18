<?php

namespace App\Http\Requests\PublicContent;

use Illuminate\Foundation\Http\FormRequest;

class PublicContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by internal role middleware.
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:100', 'unique:public_contents,slug'],
            'content' => ['required', 'string'],
            'status' => ['nullable', 'in:draft,published'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('status')) {
            $this->merge(['status' => 'draft']);
        }
    }
}
