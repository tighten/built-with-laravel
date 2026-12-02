<?php

namespace Database\Factories;

use App\Enums\SuggesterRelationship;
use App\Models\Technology;
use Illuminate\Database\Eloquent\Factories\Factory;

class SuggestedOrganizationFactory extends Factory
{
    public function definition(): array
    {
        $technologies = Technology::inRandomOrder()->limit(2)->get();

        return [
            'name' => $this->faker->name(),
            'url' => $this->faker->url(),
            'public_source' => $this->faker->sentence(),
            'private_source' => $this->faker->sentence(),
            'sites' => [$this->faker->url(), $this->faker->url()],
            'technologies' => $technologies,
            'traction' => $this->faker->paragraph(),
            'press_links' => [$this->faker->url()],
            'suggester_name' => $this->faker->name(),
            'suggester_email' => $this->faker->email(),
            'suggester_relationship' => $this->faker->randomElement(SuggesterRelationship::cases()),
        ];
    }
}
