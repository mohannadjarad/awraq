<?php

namespace App\Mail;

use App\Models\DocumentRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\SerializesModels;

#[Tries(3)]
#[Backoff(60, 300, 900)]
class OfficeActivityMail extends Mailable implements ShouldQueueAfterCommit
{
    use Queueable, SerializesModels;

    /**
     * Activity keys that have an email template under app.emails.office.*.
     */
    private const EVENTS = ['viewed', 'uploaded', 'answered', 'submitted'];

    public string $activity;

    public function __construct(
        public DocumentRequest $request,
        string $event = 'submitted',
    ) {
        $this->activity = in_array($event, self::EVENTS, true) ? $event : 'submitted';

        $office = $request->office;
        $locale = $office?->owner()?->locale ?? $office?->default_locale ?? 'ar';
        $this->locale(in_array($locale, ['ar', 'en'], true) ? $locale : 'ar');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('app.emails.office.'.$this->activity.'.subject', [
                'client' => $this->request->client?->name ?? '',
                'title' => $this->request->title,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.office-activity',
            with: [
                'request' => $this->request,
                'client' => $this->request->client,
                'activity' => $this->activity,
                'requestUrl' => route('app.requests.show', $this->request),
            ],
        );
    }
}
