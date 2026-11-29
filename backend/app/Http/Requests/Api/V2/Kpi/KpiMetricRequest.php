<?php

namespace App\Http\Requests\Api\V2\Kpi;

class KpiMetricRequest extends KpiFilterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'code' => 'required|string',
        ]);
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (! $this->has('code')) {
            $this->merge(['code' => $this->route('code')]);
        }
    }

    public function code(): string
    {
        return strtoupper((string) $this->route('code', $this->input('code', '')));
    }
}
