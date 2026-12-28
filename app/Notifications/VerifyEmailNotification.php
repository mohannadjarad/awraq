<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyEmailNotification extends BaseVerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        $url = $this->verificationUrl($notifiable);
        $expire = (int) config('auth.verification.expire', 60);

        return (new MailMessage)
            ->subject(__('app.emails.verify.subject'))
            ->greeting(__('app.emails.greeting', ['name' => $notifiable->name]))
            ->line(__('app.emails.verify.line1'))
            ->action(__('app.emails.verify.action'), $url)
            ->line(__('app.emails.verify.expires', ['count' => $expire]))
            ->line(__('app.emails.verify.line2'))
            ->salutation(__('app.emails.thanks').' '.__('app.emails.team', ['office' => __('app.brand')]));
    }
}
