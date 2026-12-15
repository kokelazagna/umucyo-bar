<?php

namespace App\Notifications;

use App\Http\Controllers\Platform\PlatformPasswordResetController;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** D-120: the e-mails of a platform administrator's password recovery, sent on demand to the account's address. */
class PlatformSecurityMail extends Notification
{
    private function __construct(public readonly string $kind, private readonly string $name, public readonly ?string $url = null) {}

    public static function resetLink(string $name, string $url): self
    {
        return new self('reset', $name, $url);
    }

    /** No authenticator app is set up: no link is ever sent without the second step. */
    public static function unavailable(string $name): self
    {
        return new self('unavailable', $name);
    }

    public static function changed(string $name): self
    {
        return new self('changed', $name);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Hello '.$this->name.',');

        return match ($this->kind) {
            'reset' => $mail->subject('Reset your Umucyo Bar platform password')
                ->line('We received a request to reset the password of your platform administrator account.')
                ->action('Choose a new password', (string) $this->url)
                ->line('You will also need a code from your authenticator app, or one of your backup codes.')
                ->line('This link works once and expires in '.PlatformPasswordResetController::MINUTES.' minutes. We never ask for your code by e-mail or phone.')
                ->line('If you did not ask for this, ignore this e-mail: your password stays the same.'),
            'unavailable' => $mail->subject('Umucyo Bar platform password: recovery is not set up')
                ->line('We received a request to reset the password of your platform administrator account.')
                ->line('No reset link was created, because this account has no authenticator app. The person who runs the server can recover the account.')
                ->line('If you did not ask for this, ignore this e-mail: your password stays the same.'),
            default => $mail->subject('Your Umucyo Bar platform password was changed')
                ->line('The password of your platform administrator account was just changed and your other sessions were signed out.')
                ->line('If this was not you, contact the person who runs the server at once.'),
        };
    }
}
