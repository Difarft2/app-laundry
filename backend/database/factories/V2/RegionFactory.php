<?php

namespace Database\Factories\V2;

use App\Models\V2\Region;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Region>
 */
class RegionFactory extends Factory
{
    protected $model = Region::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('##.##.##.####'),
            'nama' => fake()->city(),
            'level' => 'kecamatan',
            'parent_id' => null,
            'source' => 'Kemendagri',
            'version' => 'test-1',
            'aktif' => true,
            'imported_at' => now(),
        ];
    }

    public function level(string $level): static
    {
        return $this->state(fn () => ['level' => $level]);
    }
}
