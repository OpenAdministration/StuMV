<?php

namespace App\Notifications;

use App\Support\RichText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/** The committee's welcome message for a new member of one of its roles. */
class CommitteeWelcome extends Notification
{
    public function __construct(
        private readonly string $name,
        private readonly string $committee,
        private readonly string $role,
        public readonly string $message,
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
            ->subject(__('committees.welcome_mail_subject', ['committee' => $this->committee]))
            ->greeting(__('committees.welcome_mail_greeting', ['name' => $this->name]))
            ->line(__('committees.welcome_mail_intro', ['committee' => $this->committee, 'role' => $this->role]))
            ->line(new HtmlString(self::htmlBlock($this->message)));
    }

    /** Line breaks after blocks for the plain-text part, but no blank line, which would end markdown's HTML block. */
    private static function htmlBlock(string $html): string
    {
        $html = str_replace(["\r", "\n"], '', RichText::sanitize($html));

        return (string) preg_replace('#(</(?:p|li|ul|ol)>|<br\s*/?>)#i', "$1\n", $html);
    }
}
