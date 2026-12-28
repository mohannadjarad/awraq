<?php

namespace App\Mail;

use App\Models\DocumentRequest;
use App\Models\PortalLink;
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
class ReminderMail extends Mailable implements ShouldQueueAfterCommit
{
    use Queueable, SerializesModels;

    public function __construct(
        public DocumentRequest $request,
        public PortalLink $link,
    ) {
        $this->locale($request->locale ?: 'ar');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('app.emails.reminder.subject', ['title' => $this->request->title]),
        );
    }

    public function content(): Content
    {
        $locale = $this->request->locale ?: 'ar';
        $dueDate = $this->request->due_date?->copy();
        $isOverdue = $dueDate !== null && $dueDate->isPast() && ! $dueDate->isToday();

        return new Content(
            view: 'emails.requests.reminder',
            with: [
                'request' => $this->request,
                'client' => $this->request->client,
                'officeName' => (string) ($this->request->office?->name ?? config('app.name')),
                'portalUrl' => $this->link->url($locale),
                'dueDate' => $dueDate?->locale($locale)->translatedFormat('j F Y'),
                'isOverdue' => $isOverdue,
                'expiresAt' => $this->link->expires_at?->copy()->locale($locale)->translatedFormat('j F Y'),
            ],
        );
    }
}
