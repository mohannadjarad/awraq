<?php

namespace Database\Factories;

use App\Models\Office;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Office>
 */
class OfficeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'مكتب '.fake()->lastName().' للمحاسبة',
            'country' => 'sa',
            'default_locale' => 'ar',
            'timezone' => 'Asia/Riyadh',
            'brand_color' => '#0f766e',
            'trial_ends_at' => now()->addDays(14),
            'plan' => null,
            'plan_ends_at' => null,
            'settings' => [],
        ];
    }

    public function expiredTrial(): static
    {
        return $this->state(fn () => [
            'trial_ends_at' => now()->subDay(),
            'plan' => null,
            'plan_ends_at' => null,
        ]);
    }

    public function onPlan(string $plan = 'starter'): static
    {
        return $this->state(fn () => [
            'trial_ends_at' => now()->subDays(30),
            'plan' => $plan,
            'plan_ends_at' => now()->addMonth(),
        ]);
    }

    public function expiredPlan(string $plan = 'starter'): static
    {
        return $this->state(fn () => [
            'trial_ends_at' => now()->subDays(60),
            'plan' => $plan,
            'plan_ends_at' => now()->subDay(),
        ]);
    }

    public function egypt(): static
    {
        return $this->state(fn () => [
            'country' => 'eg',
            'timezone' => 'Africa/Cairo',
        ]);
    }
}
