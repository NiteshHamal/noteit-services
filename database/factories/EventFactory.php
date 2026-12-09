<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDay()->setTime(9, 0);

        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'description' => null,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'recurrence' => 'none',
            'recurrence_interval' => 1,
            'recurrence_until' => null,
        ];
    }
}
