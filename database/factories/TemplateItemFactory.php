<?php

namespace Database\Factories;

use App\Enums\ItemType;
use App\Models\Template;
use App\Models\TemplateItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TemplateItem>
 */
class TemplateItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'template_id' => Template::factory(),
            'title_ar' => 'مستند '.fake()->word(),
            'title_en' => 'Document '.fake()->word(),
            'description_ar' => null,
            'description_en' => null,
            'type' => ItemType::File,
            'required' => true,
            'options' => null,
            'accepted_types' => null,
            'max_files' => 10,
            'sort_order' => 0,
        ];
    }

    public function ofType(ItemType $type): static
    {
        return $this->state(fn () => ['type' => $type]);
    }

    public function optional(): static
    {
        return $this->state(fn () => ['required' => false]);
    }
}
