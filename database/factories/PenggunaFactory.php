<?php

namespace Database\Factories;

use App\Models\Pengguna;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<Pengguna>
 */
class PenggunaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => fake()->unique()->numberBetween(1, 100000),
            'username' => fake()->unique()->userName(),
            'real_name' => fake()->name(),
            'password' => Hash::make('rahasia123'),
            'hak' => 'User',
            'status' => '1',
        ];
    }

    public function admin(): static
    {
        return $this->state(['hak' => 'admin']);
    }
}
