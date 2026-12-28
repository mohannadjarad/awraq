<?php

namespace App\Actions\Reminders;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Enums\ReminderStatus;
use App\Models\DocumentRequest;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SkipReminder
{
    public function __construct(private readonly LogActivity $logActivity) {}

    /**
     * Skip a pending reminder so it is never sent. Returns false when the
     * reminder is no longer pending (it was already sent or skipped).
     */
    public function handle(DocumentRequest $request, Reminder $reminder, User $actor): bool
    {
        if ($reminder->request_id !== $request->id) {
            return false;
        }

        return DB::transaction(function () use ($request, $reminder, $actor) {
            // Conditional update: if the sender claimed the reminder first, nothing changes.
            $updated = Reminder::query()
                ->whereKey($reminder->getKey())
                ->where('request_id', $request->id)
                ->where('status', ReminderStatus::Pending->value)
                ->update(['status' => ReminderStatus::Skipped->value, 'updated_at' => now()]);

            if ($updated === 0) {
                return false;
            }

            $this->logActivity->handle(
                $request->office_id,
                $request,
                'user',
                $actor->id,
                ActivityEvent::ReminderSkipped,
                ['reminder_id' => $reminder->id],
            );

            return true;
        });
    }
}
