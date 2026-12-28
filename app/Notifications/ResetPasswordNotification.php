<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends BaseResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = $this->resetUrl($notifiable);
        $expire = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject(__('app.emails.reset.subject'))
            ->greeting(__('app.emails.greeting', ['name' => $notifiable->name]))
            ->line(__('app.emails.reset.line1'))
            ->action(__('app.emails.reset.action'), $url)
            ->line(__('app.emails.reset.expires', ['count' => $expire]))
            ->line(__('app.emails.reset.line2'))
            ->salutation(__('app.emails.thanks').' '.__('app.emails.team', ['office' => __('app.brand')]));
    }
}
