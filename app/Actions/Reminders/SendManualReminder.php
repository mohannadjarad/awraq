<?php

namespace App\Actions\Reminders;

use App\Actions\Activity\LogActivity;
use App\Actions\Portal\GeneratePortalLink;
use App\Enums\ActivityEvent;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Mail\ReminderMail;
use App\Models\DocumentRequest;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class SendManualReminder
{
    /**
     * Send a manual email reminder, respecting the cooldown between manual reminders.
     *
     * @return array{ok: bool, message: string}
     */
    public function handle(DocumentRequest $request, ?User $actor = null): array
    {
        if (! $request->isActive()) {
            return ['ok' => false, 'message' => __('app.requests.remind_not_active')];
        }

        $client = $request->client;

        if (! $client?->email) {
            return ['ok' => false, 'message' => __('app.requests.client_no_email')];
        }

        $cooldown = (int) config('portal.manual_reminder_cooldown_hours', 12);

        $lastManual = $request->reminders()
            ->where('type', ReminderType::Manual->value)
            ->whereNotNull('sent_at')
            ->latest('sent_at')
            ->first();

        if ($lastManual && $lastManual->sent_at->gt(now()->subHours($cooldown))) {
            return ['ok' => false, 'message' => __('app.requests.remind_cooldown', ['hours' => $cooldown])];
        }

        $link = $request->activePortalLink() ?? app(GeneratePortalLink::class)->handle($request);

        $reminder = $request->reminders()->create([
            'channel' => 'email',
            'type' => ReminderType::Manual,
            'scheduled_at' => now(),
            'sent_at' => now(),
            'status' => ReminderStatus::Sent,
        ]);

        Mail::to($client->email)->queue(new ReminderMail($request, $link));

        app(LogActivity::class)->handle(
            $request->office_id,
            $request,
            'user',
            $actor?->id ?? auth()->id(),
            ActivityEvent::ReminderSent,
            ['reminder_id' => $reminder->id, 'type' => 'manual'],
        );

        return ['ok' => true, 'message' => __('app.requests.remind_sent')];
    }
}
