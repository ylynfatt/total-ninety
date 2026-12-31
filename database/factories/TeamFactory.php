<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->word().' FC',
            'acronym' => strtoupper(fake()->unique()->lexify('???')),
            'year_founded' => fake()->numberBetween(1850, 1950),
            'home_ground' => fake()->word().' Stadium',
        ];
    }

    /**
     * A club with its optional profile filled in, for tests that care about
     * how the details render rather than that they are nullable.
     */
    public function withProfile(): static
    {
        return $this->state(fn (): array => [
            'city' => fake()->city(),
            'country' => fake()->country(),
            'manager' => fake()->name(),
            'website' => 'https://'.fake()->domainName(),
            'primary_colour' => strtoupper(fake()->hexColor()),
            'secondary_colour' => strtoupper(fake()->hexColor()),
        ]);
    }
}
