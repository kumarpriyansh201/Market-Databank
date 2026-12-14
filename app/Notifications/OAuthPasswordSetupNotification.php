<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OAuthPasswordSetupNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $setupUrl,
        private readonly int $expireMinutes = 30,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Set Up Your Local Password — Market Databank')
            ->view('emails.password-setup', [
                'userName' => $notifiable->name ?? 'User',
                'recipientEmail' => $notifiable->email ?? '',
                'actionUrl' => $this->setupUrl,
                'expireMinutes' => $this->expireMinutes,
            ]);
    }
}
