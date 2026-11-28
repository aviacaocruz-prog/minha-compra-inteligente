<?php

namespace Database\Factories;

use App\Models\Family;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Family>
 */
class FamilyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Família '.fake()->lastName(),
            'owner_id' => User::factory(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Family $family) {
            $family->addMember($family->owner, Family::ROLE_OWNER);
            $family->owner->switchFamily($family);
        });
    }
}
