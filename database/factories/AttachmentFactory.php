<?php

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uploaded_by' => User::factory(),
            'disk' => 'local',
            'path' => 'uploads/'.fake()->uuid().'.png',
            'name' => 'image.png',
            'mime_type' => 'image/png',
            'size_bytes' => 100,
        ];
    }
}
