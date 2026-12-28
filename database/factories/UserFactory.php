<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'office_id' => null,
            'role' => UserRole::Member,
            'locale' => 'ar',
        ];
    }

    public function ownerOf(Office $office): static
    {
        return $this->state(fn () => [
            'office_id' => $office->id,
            'role' => UserRole::Owner,
        ]);
    }

    public function memberOf(Office $office): static
    {
        return $this->state(fn () => [
            'office_id' => $office->id,
            'role' => UserRole::Member,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => [
            'email_verified_at' => null,
        ]);
    }
}
