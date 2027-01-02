<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the account owner that their two-factor authentication was set up, disabled or reset. */
class TwoFactorChanged extends Notification
{
    /** @param  'enabled'|'disabled'|'reset'  $change */
    public function __construct(
        public readonly string $change,
        private readonly string $name,
        private readonly string $realmName,
        private readonly string $profileUrl,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('profile.two_factor.mail_subject_'.$this->change, ['realm' => $this->realmName]))
            ->greeting(__('profile.two_factor.mail_greeting', ['name' => $this->name]))
            ->line(__('profile.two_factor.mail_line_'.$this->change, ['realm' => $this->realmName]))
            ->action(__('profile.two_factor.title'), $this->profileUrl)
            ->line(__('profile.two_factor.mail_not_you'));
    }
}
