<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Slot;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Slot> */
class SlotFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'starts_at' => now()->addDay()->startOfHour(),
            'capacity' => 1,
            'is_open' => true,
        ];
    }
}
