<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDivisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by policy and internal role middleware.
    }

    public function rules(): array
    {
        $divisionId = $this->route('division')?->id;

        return [
            'name' => ['required', 'string', 'max:100', 'unique:divisions,name,' . $divisionId],
            'description' => ['nullable', 'string'],
        ];
    }
}
