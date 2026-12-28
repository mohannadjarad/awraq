<?php

namespace Database\Factories;

use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Models\DocumentRequest;
use App\Models\Reminder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reminder>
 */
class ReminderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'request_id' => DocumentRequest::factory(),
            'channel' => 'email',
            'type' => ReminderType::Automatic,
            'scheduled_at' => now()->addDays(3),
            'sent_at' => null,
            'status' => ReminderStatus::Pending,
        ];
    }
}
