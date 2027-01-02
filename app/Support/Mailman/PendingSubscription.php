<?php

namespace App\Support\Mailman;

/** A subscription Mailman holds back until someone acts on it. */
final readonly class PendingSubscription
{
    public function __construct(
        public string $token,
        /** Who it waits for: "subscriber" (confirmation) or "moderator" (approval). */
        public string $owner,
    ) {}
}
