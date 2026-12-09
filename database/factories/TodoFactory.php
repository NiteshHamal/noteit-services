<?php

namespace Database\Factories;

use App\Models\Todo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Todo>
 */
class TodoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'description' => null,
            'due_at' => null,
            'priority' => 'medium',
            'is_done' => false,
            'completed_at' => null,
        ];
    }

    public function done(): static
    {
        return $this->state(fn () => ['is_done' => true, 'completed_at' => now()]);
    }
}
