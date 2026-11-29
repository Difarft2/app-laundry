<?php

namespace App\Http\Requests\Api\V2\Kpi;

use Illuminate\Foundation\Http\FormRequest;

class KpiFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization is owned by the route middleware (bi.dashboard.view,
        // bi.finance.view, bi.reports.operational.view or bi.logistics.view)
        // and re-checked by KpiScopeService. A second hard-coded permission
        // here made scoped dashboards depend on an unrelated grant.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'period' => 'sometimes|string|in:daily,weekly,monthly,yearly,custom',
            'from' => 'required_if:period,custom|date',
            'to' => 'required_if:period,custom|date|after_or_equal:from',
            'compare' => 'sometimes|boolean',
            'comparison' => 'sometimes|boolean',
            'with_comparison' => 'sometimes|boolean',
            'only' => 'sometimes|array',
            'only.*' => 'string',
            'group' => 'sometimes|string|in:orders,finance,customers,services,logistics,discounts,refunds,data_quality',
            'courier_id' => 'sometimes|integer|exists:users,id',
            'layanan' => 'sometimes|string',
            'satuan' => 'sometimes|string',
            'metode' => 'sometimes|string',
            'kategori' => 'sometimes|string',
            'kurir' => 'sometimes|string',
            'wilayah' => 'sometimes|string',
            'jenis' => 'sometimes|string',
            'kohort' => 'sometimes|string',
            'metrik' => 'sometimes|string|in:pesanan,baris,kuantitas,nilai',
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['compare', 'comparison', 'with_comparison'] as $key) {
            if ($this->has($key)) {
                $this->merge([
                    $key => filter_var($this->input($key), FILTER_VALIDATE_BOOLEAN),
                ]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function kpiFilters(): array
    {
        return $this->validated();
    }
}
