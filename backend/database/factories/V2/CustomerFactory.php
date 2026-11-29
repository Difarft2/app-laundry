<?php

namespace Database\Factories\V2;

use App\Models\V2\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return [
            'kode_customer' => 'CUS-'.Str::upper(Str::random(10)),
            'nama_customer' => fake()->name(),
            'no_hp' => fake()->unique()->numerify('08##########'),
            'alamat' => fake()->address(),
            'status_validasi' => 'aktif',
            'sumber' => 'v2',
        ];
    }
}
