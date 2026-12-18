<?php

namespace App\Http\Requests\Finance;

use App\Models\FinancialCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by internal role middleware.
    }

    public function rules(): array
    {
        $isUpdate = $this->isMethod('put') || $this->isMethod('patch');
        $required = $isUpdate ? 'sometimes' : 'required';

        return [
            'category_id' => [$required, 'integer', 'exists:financial_categories,id'],
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'type' => [$required, 'string', Rule::in(['income', 'expense'])],
            'amount' => [$required, 'numeric', 'min:0.01', 'max:99999999999999.99'],
            'transaction_date' => [$required, 'date_format:Y-m-d'],
            'description' => [$required, 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $transaction = $this->route('financialTransaction');
                $type = $this->input('type') ?? $transaction?->type;
                $categoryId = $this->input('category_id') ?? $transaction?->category_id;

                if (! $type || ! $categoryId) {
                    return;
                }

                $category = FinancialCategory::find($categoryId);
                if (! $category) {
                    return;
                }

                if ($category->type !== $type) {
                    $validator->errors()->add('category_id', 'Kategori tidak sesuai dengan jenis transaksi.');
                }
            },
        ];
    }
}
