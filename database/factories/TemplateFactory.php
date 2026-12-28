<?php

namespace Database\Factories;

use App\Enums\Market;
use App\Models\Template;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Template>
 */
class TemplateFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->words(3, true);

        return [
            'office_id' => null,
            'market' => Market::Sa,
            'category' => 'general',
            'is_system' => true,
            'name_ar' => 'قالب '.$name,
            'name_en' => 'Template '.$name,
            'description_ar' => 'وصف القالب',
            'description_en' => 'Template description',
        ];
    }

    public function ownedBy(int $officeId, string $market = 'sa'): static
    {
        return $this->state(fn () => [
            'office_id' => $officeId,
            'is_system' => false,
            'market' => $market,
        ]);
    }
}
