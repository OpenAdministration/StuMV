<?php

namespace App\Support\Mailman;

/** One entry of a list's roster for a role. */
final readonly class MailmanMember
{
    public function __construct(
        public string $email,
        /** REST URL of the membership; deleting it unsubscribes. */
        public string $selfLink,
        /** Subscribed via a Mailman user account rather than the address itself. */
        public bool $asUser = false,
    ) {}
}
