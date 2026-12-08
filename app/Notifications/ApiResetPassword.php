<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApiResetPassword extends Notification
{
    use Queueable;

    public function __construct(public string $token) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $url = config('services.password_reset.url');
        $separator = str_contains($url, '?') ? '&' : '?';
        $url .= $separator.http_build_query(['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);

        return (new MailMessage)
            ->subject('Reset password TemanUT')
            ->line('Gunakan tautan berikut untuk mengatur ulang password Anda.')
            ->action('Reset password', $url)
            ->line('Jika Anda tidak meminta reset password, abaikan email ini.');
    }
}
