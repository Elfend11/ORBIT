<?php

namespace App\Http\Requests\Lpj;

use App\Support\LpjFileFormat;
use Illuminate\Foundation\Http\FormRequest;

class StoreLpjDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by policy and internal role middleware.
    }

    public function rules(): array
    {
        return [
            'activity_id' => ['required', 'integer', 'exists:activities,id'],
            ...LpjFileFormat::validationRules(),
        ];
    }
}
