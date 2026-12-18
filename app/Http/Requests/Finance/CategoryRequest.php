<?php

namespace App\Http\Requests\Finance;

use App\Models\FinancialCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by internal role middleware.
    }

    public function rules(): array
    {
        $category = $this->route('financialCategory');
        $ignoreId = $category instanceof FinancialCategory ? $category->id : null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', Rule::in(['income', 'expense'])],
            'description' => ['nullable', 'string'],
            'name_unique' => Rule::unique('financial_categories', 'name')
                ->where(fn ($query) => $query->where('type', $this->input('type')))
                ->ignore($ignoreId),
        ];
    }

    protected function prepareForValidation(): void
    {
        // Use a separate validation attribute so the request payload stays clean.
        $this->merge(['name_unique' => $this->input('name')]);
    }

    public function validated($key = null, $default = null): mixed
    {
        return parent::validated($key === 'name_unique' ? 'name' : $key, $default);
    }

    public function messages(): array
    {
        return [
            'name_unique.unique' => 'Kategori dengan nama dan jenis yang sama sudah ada.',
        ];
    }
}
