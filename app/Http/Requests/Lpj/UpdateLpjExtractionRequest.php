<?php

namespace App\Http\Requests\Lpj;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLpjExtractionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by policy and internal role middleware.
    }

    public function rules(): array
    {
        return [
            'activity_title' => ['nullable', 'string', 'max:255'],
            'activity_date' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'responsible_person' => ['nullable', 'string', 'max:150'],
            'implementation_results' => ['nullable', 'string'],
            'obstacles' => ['nullable', 'string'],
            'solutions' => ['nullable', 'string'],
            'evaluation_recommendations' => ['nullable', 'string'],
            'committee_members' => ['nullable', 'array'],
            'committee_members.*.member_name' => ['required_with:committee_members', 'string', 'max:150'],
            'committee_members.*.role_name' => ['nullable', 'string', 'max:100'],
            'financial_items' => ['nullable', 'array'],
            'financial_items.*.type' => ['required_with:financial_items', 'string', 'in:income,expense'],
            'financial_items.*.description' => ['required_with:financial_items', 'string', 'max:255'],
            'financial_items.*.amount' => ['required_with:financial_items', 'numeric', 'min:0'],
        ];
    }
}
