<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\Client;
use App\Models\DocumentRequest;
use App\Models\Office;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentRequest>
 */
class DocumentRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'office_id' => Office::factory(),
            'client_id' => function (array $attributes) {
                return Client::factory()->create(['office_id' => $attributes['office_id']])->id;
            },
            'template_id' => null,
            'title' => 'طلب مستندات',
            'message' => null,
            'due_date' => now()->addDays(10)->toDateString(),
            'status' => RequestStatus::Draft,
            'locale' => 'ar',
            'completed_at' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => ['status' => RequestStatus::Active]);
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => RequestStatus::Completed,
            'completed_at' => now(),
        ]);
    }
}
