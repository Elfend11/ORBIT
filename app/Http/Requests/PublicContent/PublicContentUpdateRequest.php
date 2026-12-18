<?php

namespace App\Http\Requests\PublicContent;

use App\Models\PublicContent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicContentUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by internal role middleware.
    }

    public function rules(): array
    {
        $publicContent = $this->route('publicContent');

        return [
            'title' => ['sometimes', 'string', 'max:200'],
            'slug' => [
                'sometimes',
                'string',
                'max:100',
                Rule::unique('public_contents', 'slug')->ignore($publicContent instanceof PublicContent ? $publicContent->getKey() : $publicContent),
            ],
            'content' => ['sometimes', 'string'],
            'status' => ['sometimes', 'in:draft,published'],
        ];
    }
}
