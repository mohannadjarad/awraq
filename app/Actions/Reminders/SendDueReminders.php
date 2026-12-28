<?php

namespace App\Actions\Reminders;

use App\Actions\Activity\LogActivity;
use App\Actions\Portal\GeneratePortalLink;
use App\Enums\ActivityEvent;
use App\Enums\ReminderStatus;
use App\Mail\ReminderMail;
use App\Models\Reminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendDueReminders
{
    /**
     * Send all due, pending email reminders. Returns the number of reminders sent.
     *
     * Each reminder is claimed with a conditional status update inside the
     * transaction that queues the email, so repeated or concurrent runs never
     * email the same reminder twice.
     */
    public function handle(): int
    {
        $due = Reminder::query()
            ->where('channel', 'email')
            ->where('status', ReminderStatus::Pending->value)
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->limit(100)
            ->get();

        $sent = 0;

        foreach ($due as $reminder) {
            if ($this->send($reminder)) {
                $sent++;
            }
        }

        return $sent;
    }

    private function send(Reminder $reminder): bool
    {
        $request = $reminder->request()->withoutGlobalScope('office')->with(['office', 'client'])->first();

        if (! $request || ! $request->isActive() || $request->isCompleted()) {
            $this->close($reminder, ReminderStatus::Skipped);

            return false;
        }

        $client = $request->client;

        if (! $client?->email) {
            $this->close($reminder, ReminderStatus::Skipped);

            return false;
        }

        return DB::transaction(function () use ($reminder, $request, $client) {
            $claimed = Reminder::query()
                ->whereKey($reminder->getKey())
                ->where('status', ReminderStatus::Pending->value)
                ->update([
                    'status' => ReminderStatus::Sent->value,
                    'sent_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($claimed === 0) {
                return false;
            }

            $link = $request->activePortalLink() ?? app(GeneratePortalLink::class)->handle($request);

            Mail::to($client->email)->queue(new ReminderMail($request, $link));

            app(LogActivity::class)->handle(
                $request->office_id,
                $request,
                'system',
                null,
                ActivityEvent::ReminderSent,
                ['reminder_id' => $reminder->id, 'type' => 'automatic'],
            );

            return true;
        });
    }

    private function close(Reminder $reminder, ReminderStatus $status): void
    {
        Reminder::query()
            ->whereKey($reminder->getKey())
            ->where('status', ReminderStatus::Pending->value)
            ->update(['status' => $status->value, 'updated_at' => now()]);
    }
}
