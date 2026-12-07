<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * B13 G1 (D-056): the password reset e-mail. The link opens the frontend
 * reset page (F1) with the plain token; only its SHA-256 is stored. Sent on
 * demand to the address (users have no Notifiable trait). Development uses the
 * `log` mailer; real sending needs SMTP settings at deployment.
 */
class PasswordResetLink extends Notification
{
    public function __construct(private readonly string $token, private readonly string $email, private readonly string $name) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(): string
    {
        return url('/reset-password').'?'.http_build_query(['token' => $this->token, 'email' => $this->email]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Reset your Umucyo Bar password')
            ->greeting('Hello '.$this->name.',')
            ->line('We received a request to reset the password of your Umucyo Bar account.')
            ->action('Choose a new password', $this->url())
            ->line('This link works once and expires in '.config('auth.passwords.users.expire').' minutes.')
            ->line('If you did not ask for this, you can ignore this e-mail: your password stays the same.');
    }
}
