<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by policy and internal role middleware.
    }

    public function rules(): array
    {
        $positionId = $this->route('position')?->id;

        return [
            'name' => ['required', 'string', 'max:100', 'unique:positions,name,' . $positionId],
            'level' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string'],
        ];
    }
}
