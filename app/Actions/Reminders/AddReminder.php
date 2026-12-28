<?php

namespace App\Actions\Reminders;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Models\DocumentRequest;
use App\Models\Reminder;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class AddReminder
{
    public function __construct(private readonly LogActivity $logActivity) {}

    /**
     * Schedule an extra email reminder for an active request at a chosen time.
     * Returns null when the request is no longer active.
     */
    public function handle(DocumentRequest $request, CarbonInterface $scheduledAt, User $actor): ?Reminder
    {
        if (! $request->isActive() || $request->isCompleted()) {
            return null;
        }

        return DB::transaction(function () use ($request, $scheduledAt, $actor) {
            $reminder = $request->reminders()->create([
                'channel' => 'email',
                'type' => ReminderType::Automatic,
                'scheduled_at' => $scheduledAt->copy()->utc(),
                'status' => ReminderStatus::Pending,
            ]);

            $this->logActivity->handle(
                $request->office_id,
                $request,
                'user',
                $actor->id,
                ActivityEvent::ReminderScheduled,
                [
                    'reminder_id' => $reminder->id,
                    'scheduled_at' => $reminder->scheduled_at->toIso8601String(),
                ],
            );

            return $reminder;
        });
    }
}
