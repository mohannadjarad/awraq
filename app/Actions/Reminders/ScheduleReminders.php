<?php

namespace App\Actions\Reminders;

use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Models\DocumentRequest;

class ScheduleReminders
{
    /**
     * Schedule automatic email reminders (day 3, 7, 14 after sending) at 09:00 office time.
     * Idempotent: does nothing when pending automatic reminders already exist.
     */
    public function handle(DocumentRequest $request): void
    {
        if (! $request->isActive()) {
            return;
        }

        $hasPending = $request->reminders()
            ->where('type', ReminderType::Automatic->value)
            ->where('status', ReminderStatus::Pending->value)
            ->exists();

        if ($hasPending) {
            return;
        }

        $timezone = $request->office?->timezone ?: config('app.timezone', 'UTC');

        foreach ((array) config('portal.reminder_days', [3, 7, 14]) as $day) {
            $scheduledAt = now($timezone)
                ->addDays((int) $day)
                ->setTime(9, 0)
                ->utc();

            $request->reminders()->create([
                'channel' => 'email',
                'type' => ReminderType::Automatic,
                'scheduled_at' => $scheduledAt,
                'status' => ReminderStatus::Pending,
            ]);
        }
    }
}
