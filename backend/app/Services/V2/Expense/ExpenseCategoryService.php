<?php

namespace App\Services\V2\Expense;

use App\Models\User;
use App\Models\V2\ExpenseCategory;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Q-13: expense categories are managed by Owner only and are the sole grouping
 * source for expenses. Free-text categories are kept only as a legacy label.
 */
final class ExpenseCategoryService
{
    public function __construct(
        private readonly BiAccessService $access,
        private readonly BiAuditService $audit,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): ExpenseCategory
    {
        $this->access->ownerOnly($actor);
        $this->access->allow($actor, 'bi.expense-categories.manage');

        $kode = strtoupper(trim((string) ($data['kode_kategori'] ?? '')));
        $nama = trim((string) ($data['nama_kategori'] ?? ''));

        throw_if($kode === '' || $nama === '', ValidationException::withMessages([
            'kode_kategori' => 'Kode dan nama kategori wajib diisi.',
        ]));

        $duplicate = ExpenseCategory::withTrashed()
            ->where('kode_kategori', $kode)
            ->orWhere('nama_kategori', $nama)
            ->exists();

        throw_if($duplicate, ValidationException::withMessages([
            'kode_kategori' => 'Kode atau nama kategori sudah digunakan.',
        ]));

        return DB::transaction(function () use ($data, $actor, $kode, $nama): ExpenseCategory {
            $category = ExpenseCategory::create([
                'kode_kategori' => $kode,
                'nama_kategori' => $nama,
                'aktif' => (bool) ($data['aktif'] ?? true),
                'created_by' => $actor->id,
            ]);

            $this->audit->record(
                'expense_category',
                $category->getKey(),
                'expense_category_created',
                $actor,
                null,
                [],
                $category->toArray(),
            );

            return $category;
        });
    }
}
