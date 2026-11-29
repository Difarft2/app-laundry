<?php

namespace Database\Factories\V2;

use App\Models\V2\ExpenseCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ExpenseCategory>
 */
class ExpenseCategoryFactory extends Factory
{
    protected $model = ExpenseCategory::class;

    public function definition(): array
    {
        $name = 'Kategori '.fake()->unique()->word();

        return [
            'kode_kategori' => 'CAT-'.Str::upper(Str::random(8)),
            'nama_kategori' => $name,
            'aktif' => true,
        ];
    }
}
