<?php

namespace Database\Factories;

use App\Enums\ItemType;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RequestItem>
 */
class RequestItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'request_id' => DocumentRequest::factory(),
            'source_template_item_id' => null,
            'title' => 'مستند مطلوب',
            'description' => null,
            'type' => ItemType::File,
            'required' => true,
            'options' => null,
            'accepted_types' => null,
            'max_files' => 10,
            'sort_order' => 0,
            'response_value' => null,
            'answered_at' => null,
            'approved_at' => null,
        ];
    }

    public function ofType(ItemType $type, ?array $options = null): static
    {
        return $this->state(fn () => [
            'type' => $type,
            'options' => $options,
        ]);
    }

    public function optional(): static
    {
        return $this->state(fn () => ['required' => false]);
    }
}
