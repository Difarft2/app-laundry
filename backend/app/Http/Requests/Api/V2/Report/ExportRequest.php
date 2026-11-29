<?php

namespace App\Http\Requests\Api\V2\Report;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ExportRequest extends FormRequest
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
        return array_merge($this->reportFilterRules(), [
            'format' => ['required', 'string', Rule::in(['pdf', 'xlsx'])],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge($this->reportFilterMessages(), [
            'format.required' => 'Format ekspor wajib diisi.',
            'format.in' => 'Format harus pdf atau xlsx.',
        ]);
    }

    protected function prepareForValidation(): void
    {
        $this->prepareReportFilters();

        if ($this->filled('format')) {
            $this->merge(['format' => strtolower((string) $this->input('format'))]);
        }
    }
}
