<?php

namespace App\Http\Requests\Report;

use App\Services\ReportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by internal role middleware.
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'report_type' => ['required', 'string', 'max:50'],
            'format' => ['nullable', 'string', Rule::in(['json', 'pdf', 'xlsx', 'docx'])],
            'sources' => ['nullable', 'array', 'min:1'],
            'sources.*' => ['string', Rule::in(ReportService::SOURCES)],
            'date_from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:date_to'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'work_program_id' => ['nullable', 'integer', 'exists:work_programs,id'],
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
        ];
    }
}
