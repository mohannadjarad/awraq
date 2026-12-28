<?php

namespace App\Actions\Billing;

use App\Mail\TrialEndingMail;
use App\Models\Office;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class NotifyTrialEnding
{
    /**
     * Email the owner of every trialing office whose trial ends within the
     * configured window (default 3 days). Each office is notified once per
     * trial end date, so repeated or overlapping runs stay idempotent and an
     * extended trial is picked up again. Returns the number of offices notified.
     */
    public function handle(): int
    {
        $windowDays = max(1, (int) config('plans.trial_reminder_days', 3));
        $now = now();

        $notified = 0;

        Office::query()
            ->whereNull('plan')
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '>', $now)
            ->where('trial_ends_at', '<=', $now->copy()->addDays($windowDays))
            ->chunkById(100, function ($offices) use ($now, &$notified) {
                foreach ($offices as $office) {
                    if ($this->notify($office, $now)) {
                        $notified++;
                    }
                }
            });

        return $notified;
    }

    private function notify(Office $office, CarbonInterface $now): bool
    {
        $endsAtKey = $office->trial_ends_at?->toIso8601String();
        $settings = is_array($office->settings) ? $office->settings : [];

        if ($endsAtKey === null || ($settings['trial_reminder_for'] ?? null) === $endsAtKey) {
            return false;
        }

        $owner = $office->owner();

        if (! $owner?->email) {
            return false;
        }

        $daysLeft = max(1, $office->trialDaysLeft());

        DB::transaction(function () use ($office, $owner, $daysLeft, $settings, $endsAtKey, $now) {
            $settings['trial_reminder_for'] = $endsAtKey;
            $settings['trial_reminder_sent_at'] = $now->toIso8601String();

            $office->update(['settings' => $settings]);

            Mail::to($owner->email)->queue(new TrialEndingMail($office, $daysLeft));
        });

        return true;
    }
}
