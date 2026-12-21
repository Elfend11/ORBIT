<?php

namespace App\Http\Requests\Lpj;

use Illuminate\Foundation\Http\FormRequest;

class RejectLpjDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by policy and internal role middleware.
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
