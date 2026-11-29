<?php

namespace Database\Factories\V2;

use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\V2\Refund;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Refund>
 */
class RefundFactory extends Factory
{
    protected $model = Refund::class;

    public function definition(): array
    {
        return [
            'kode_refund' => 'RF-'.Str::upper(Str::random(10)),
            'id_pesanan' => Pesanan::factory(),
            'id_pembayaran' => null,
            'jenis_refund' => 'pembayaran',
            'nominal' => fake()->randomFloat(2, 10000, 100000),
            'metode' => 'tunai',
            'status' => 'diajukan',
            'alasan' => fake()->sentence(),
            'requested_by' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => [
            'status' => 'dibayarkan',
            'approved_at' => now()->subHour(),
            'paid_at' => now(),
            'reference_number' => 'REF-'.Str::upper(Str::random(8)),
        ]);
    }

    public function expiredFunds(): static
    {
        return $this->state(fn () => [
            'jenis_refund' => 'expired_funds',
            'id_pembayaran' => Pembayaran::factory(),
        ]);
    }
}
