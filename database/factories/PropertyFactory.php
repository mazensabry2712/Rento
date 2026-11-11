<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    /**
     * Define the model's default state: an approved, available tenant apartment.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->owner(),
            'title' => fake()->sentence(3),
            'monthly_price' => fake()->numberBetween(1000, 8000),
            'rooms_count' => fake()->numberBetween(1, 4),
            'bathrooms_count' => fake()->numberBetween(1, 2),
            'property_type' => 'tenant',
            'district' => 'Asyut',
            'governorate' => 'Asyut',
            'city' => 'Assuit',
            'address_description' => null,
            'latitude' => 27.18096,
            'longitude' => 31.18368,
            'capacity' => null,
            'housing_type' => null,
            'status' => 'approved',
            'is_approved' => true,
            'submitted_at' => now(),
            'reviewed_at' => now(),
            'availability_status' => 'available',
        ];
    }

    /**
     * Student housing for the given gender category.
     */
    public function student(string $housingType = 'boys', int $capacity = 2): static
    {
        return $this->state(fn (array $attributes) => [
            'property_type' => 'student',
            'housing_type' => $housingType,
            'capacity' => $capacity,
        ]);
    }

    /**
     * Waiting for admin review, so not publicly visible.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending',
            'is_approved' => false,
            'reviewed_at' => null,
        ]);
    }

    /**
     * Approved but already rented out.
     */
    public function rented(): static
    {
        return $this->state(fn (array $attributes) => [
            'availability_status' => 'rented',
        ]);
    }
}
