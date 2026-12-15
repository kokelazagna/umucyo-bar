<?php

namespace App\Notifications;

use App\Support\Landing\PendingSignUp;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** D-130: the 6-digit code that confirms the e-mail address of a new sign-up. Sent on demand; no account exists yet. */
class ConfirmEmailCode extends Notification
{
    public function __construct(public readonly string $code, private readonly string $name) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Umucyo Bar code: '.$this->code)
            ->greeting('Hello '.$this->name.',')
            ->line('Enter this code to confirm your e-mail and create your bar:')
            ->line('**'.$this->code.'**')
            ->line('It works for '.PendingSignUp::MINUTES.' minutes. We will never ask you for it by phone or message.')
            ->line('If you did not sign up for Umucyo Bar, you can ignore this e-mail: no account is created.');
    }
}
