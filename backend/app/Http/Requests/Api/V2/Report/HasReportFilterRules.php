<?php

namespace App\Http\Requests\Api\V2\Report;

use Illuminate\Validation\Rule;

/**
 * Aturan filter bersama untuk laporan, drill-down, dan ekspor.
 * Semua endpoint memakai aturan yang sama agar query tidak bisa berbeda.
 */
trait HasReportFilterRules
{
    /**
     * @return array<string, mixed>
     */
    protected function reportFilterRules(): array
    {
        $periods = ['daily', 'weekly', 'monthly', 'yearly', 'custom'];
        $custom = fn (): bool => $this->input('period') === 'custom';

        $rules = [
            'period' => ['sometimes', 'string', Rule::in($periods)],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d', Rule::requiredIf($custom)],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from', Rule::requiredIf($custom)],
        ];

        foreach ([
            'metode', 'status', 'kategori', 'jenis', 'status_pengeluaran', 'layanan',
            'satuan', 'wilayah', 'jenis_data', 'sumber', 'pesanan',
        ] as $key) {
            $rules[$key] = ['sometimes', 'nullable', 'string', 'max:150'];
        }

        $rules['kohort'] = ['sometimes', 'nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function reportFilterMessages(): array
    {
        return [
            'period.in' => 'Periode harus harian, mingguan, bulanan, tahunan, atau custom.',
            'from.required_if' => 'Periode custom memerlukan tanggal awal.',
            'to.required_if' => 'Periode custom memerlukan tanggal akhir.',
            'to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
            'kohort.regex' => 'Kohort harus berformat YYYY-MM.',
        ];
    }

    protected function prepareReportFilters(): void
    {
        if (! $this->filled('period')) {
            $this->merge(['period' => 'monthly']);
        }
    }
}
