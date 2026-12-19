<?php

namespace App\Support;

use App\Ldap\Committee;
use App\Ldap\Dn;
use App\Ldap\User;
use App\Models\CommitteeWelcomeMessage;
use App\Notifications\CommitteeWelcome;
use Illuminate\Support\Facades\Notification;

class CommitteeWelcomeMailer
{
    /** Sends the committee's welcome message to someone just added to one of its roles in LDAP, unless they already hold another of its roles. */
    public function welcome(string $realm, string $committeeDn, string $roleCn, User $user): void
    {
        $welcome = CommitteeWelcomeMessage::forCommittee($committeeDn);
        if (! $welcome?->enabled || $welcome->realm !== $realm) {
            return;
        }

        $email = $user->getFirstAttribute('mail');
        $committee = Committee::find($committeeDn);
        if (! $email || ! $committee instanceof Committee) {
            return;
        }

        // LDAP rather than the database: roles taking effect together are added one after the other
        $inOtherRole = $committee->roles()
            ->where('uniqueMember', '=', Dn::of($user))
            ->whereNotEquals('cn', $roleCn)
            ->exists();
        if ($inOtherRole) {
            return;
        }

        $role = $committee->roles()->where('cn', '=', $roleCn)->first();
        $notification = new CommitteeWelcome(
            (string) ($user->getFirstAttribute('givenName') ?: $user->getFirstAttribute('cn')),
            (string) $committee->getFirstAttribute('description'),
            (string) ($role?->getFirstAttribute('description') ?: $roleCn),
            $welcome->message,
        );

        $send = fn () => Notification::route('mail', $email)->notify($notification);
        // after the response, as QUEUE_CONNECTION is "sync" with no worker; the nightly sync has none
        app()->runningInConsole() ? $send() : dispatch($send)->afterResponse();
    }
}
