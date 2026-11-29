<?php

namespace App\Http\Requests\Api\V2\Report;

use Illuminate\Foundation\Http\FormRequest;

final class ReportRequest extends FormRequest
{
    use HasReportFilterRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->reportFilterRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->reportFilterMessages();
    }

    protected function prepareForValidation(): void
    {
        $this->prepareReportFilters();
    }
}
