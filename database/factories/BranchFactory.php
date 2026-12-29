<?php

namespace Database\Factories;

use App\Models\Brand;
use Illuminate\Database\Eloquent\Factories\Factory;

class BranchFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->unique()->city(), 'brand_id' => Brand::factory(), 'modules' => ['administration', 'laboratory']];
    }
}
