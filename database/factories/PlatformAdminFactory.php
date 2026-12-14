<?php

namespace Database\Factories;

use App\Enums\PlatformRole;
use App\Models\PlatformAdmin;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformAdmin>
 */
class PlatformAdminFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'password',
            'role' => PlatformRole::Owner,
        ];
    }

    public function role(PlatformRole $role): static
    {
        return $this->state(['role' => $role]);
    }
}
