<?php

namespace App\Actions\Reminders;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Enums\ReminderStatus;
use App\Models\DocumentRequest;
use App\Models\Reminder;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class RescheduleReminder
{
    public function __construct(private readonly LogActivity $logActivity) {}

    /**
     * Move a pending reminder to a new time. Returns false when the reminder
     * is no longer pending (it was already sent or skipped).
     */
    public function handle(DocumentRequest $request, Reminder $reminder, CarbonInterface $scheduledAt, User $actor): bool
    {
        if ($reminder->request_id !== $request->id) {
            return false;
        }

        return DB::transaction(function () use ($request, $reminder, $scheduledAt, $actor) {
            $previous = $reminder->scheduled_at?->toIso8601String();
            $new = $scheduledAt->copy()->utc();

            // Conditional update: if the sender claimed the reminder first, nothing changes.
            $updated = Reminder::query()
                ->whereKey($reminder->getKey())
                ->where('request_id', $request->id)
                ->where('status', ReminderStatus::Pending->value)
                ->update(['scheduled_at' => $new, 'updated_at' => now()]);

            if ($updated === 0) {
                return false;
            }

            $this->logActivity->handle(
                $request->office_id,
                $request,
                'user',
                $actor->id,
                ActivityEvent::ReminderRescheduled,
                [
                    'reminder_id' => $reminder->id,
                    'scheduled_at' => $new->toIso8601String(),
                    'previous_scheduled_at' => $previous,
                ],
            );

            return true;
        });
    }
}
