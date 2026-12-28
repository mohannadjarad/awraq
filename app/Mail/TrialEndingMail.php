<?php

namespace App\Mail;

use App\Models\Office;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Route;

#[Tries(3)]
#[Backoff(60, 300, 900)]
class TrialEndingMail extends Mailable implements ShouldQueueAfterCommit
{
    use Queueable, SerializesModels;

    public function __construct(
        public Office $office,
        public int $daysLeft,
    ) {
        $this->locale($this->resolveLocale());
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('app.emails.trial.subject', ['days' => $this->daysLeft]),
        );
    }

    public function content(): Content
    {
        $locale = $this->resolveLocale();
        $timezone = $this->office->timezone ?: config('app.timezone', 'UTC');
        $owner = $this->office->owner();

        return new Content(
            view: 'emails.trial-ending',
            with: [
                'officeName' => (string) $this->office->name,
                'ownerName' => (string) ($owner?->name ?? ''),
                'daysLeft' => $this->daysLeft,
                'trialEndsAt' => $this->office->trial_ends_at?->copy()->timezone($timezone)->locale($locale)->translatedFormat('j F Y'),
                'plansUrl' => Route::has('app.billing.index') ? route('app.billing.index') : route('app.dashboard'),
            ],
        );
    }

    private function resolveLocale(): string
    {
        $locale = $this->office->owner()?->locale ?? $this->office->default_locale ?? 'ar';

        return in_array($locale, ['ar', 'en'], true) ? $locale : 'ar';
    }
}
