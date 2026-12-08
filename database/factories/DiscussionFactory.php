<?php

namespace Database\Factories;

use App\Models\Discussion;
use App\Models\Post;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Discussion>
 */
class DiscussionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory()->state(['kind' => 'question']),
            'title' => fake()->sentence(),
        ];
    }
}
