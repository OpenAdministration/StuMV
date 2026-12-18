<?php

namespace App\Support;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Role;
use App\Ldap\User;
use App\Models\CommitteeWelcomeMessage;
use App\Models\RoleMembership;
use App\Notifications\CommitteeWelcome;
use Illuminate\Support\Facades\Notification;

class CommitteeWelcomeMailer
{
    /** Sends the committee's welcome message for a newly created membership, if there is one. */
    public function send(RoleMembership $membership): void
    {
        $welcome = CommitteeWelcomeMessage::forCommittee($membership->committee_dn);
        $community = $welcome?->enabled ? Community::findByUid($welcome->realm) : null;
        if ($welcome === null || $community === null) {
            return;
        }

        $user = User::query()->in($community->peopleDn())->where('uid', '=', $membership->username)->first();
        $email = $user?->getFirstAttribute('mail');
        $committee = Committee::find($membership->committee_dn);
        if (! $email || ! $committee instanceof Committee) {
            return;
        }

        $role = Role::query()->in($membership->committee_dn)->list()->where('cn', '=', $membership->role_cn)->first();
        $notification = new CommitteeWelcome(
            (string) ($user->getFirstAttribute('givenName') ?: $user->getFirstAttribute('cn')),
            (string) $committee->getFirstAttribute('description'),
            (string) ($role?->getFirstAttribute('description') ?: $membership->role_cn),
            $welcome->message,
        );

        // Deferred - QUEUE_CONNECTION is "sync" with no worker.
        dispatch(fn () => Notification::route('mail', $email)->notify($notification))->afterResponse();
    }
}
