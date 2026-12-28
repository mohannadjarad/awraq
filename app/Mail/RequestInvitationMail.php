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
class RequestInvitationMail extends Mailable implements ShouldQueueAfterCommit
{
    use Queueable, SerializesModels;

    public function __construct(
        public DocumentRequest $request,
        public PortalLink $link,
        public bool $reopened = false,
    ) {
        $this->locale($request->locale ?: 'ar');
    }

    public function envelope(): Envelope
    {
        $officeName = $this->officeName();

        return new Envelope(
            subject: __(
                $this->reopened ? 'app.emails.invitation.subject_reopened' : 'app.emails.invitation.subject',
                ['office' => $officeName, 'title' => $this->request->title],
            ),
        );
    }

    public function content(): Content
    {
        $locale = $this->request->locale ?: 'ar';

        return new Content(
            view: 'emails.requests.invitation',
            with: [
                'request' => $this->request,
                'client' => $this->request->client,
                'officeName' => $this->officeName(),
                'portalUrl' => $this->link->url($locale),
                'dueDate' => $this->request->due_date?->copy()->locale($locale)->translatedFormat('j F Y'),
                'reopened' => $this->reopened,
            ],
        );
    }

    private function officeName(): string
    {
        return (string) ($this->request->office?->name ?? config('app.name'));
    }
}
