<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmIdentityProviderLink extends Notification
{
    public function __construct(
        public readonly string $url,
        private readonly string $providerName,
        private readonly string $communityName,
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
        $replace = ['provider' => $this->providerName, 'community' => $this->communityName];

        return (new MailMessage)
            ->subject(__('identity_providers.link_mail_subject', $replace))
            ->line(__('identity_providers.link_mail_line', $replace))
            ->action(__('identity_providers.link_mail_action'), $this->url)
            ->line(__('identity_providers.link_mail_ignore_notice', $replace));
    }
}
