<?php

namespace App\Support\Sync;

use App\Jobs\SyncPeopleToMailmanLists;
use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Dn;
use App\Ldap\Group;
use App\Ldap\User as LdapUser;
use App\Models\GroupMembership;
use App\Models\RoleMembership;
use App\Support\CommitteeWelcomeMailer;
use Illuminate\Support\Arr;
use LdapRecord\LdapRecordException;
use LdapRecord\Models\Model as LdapModel;

/**
 * Syncs one person's role and its groups to LDAP right away, mailing lists after the response.
 */
class RoleMembershipLdapSync
{
    /** @var array<string, array{usernames: array<string, true>, groupDns: array<string, true>}> */
    private array $pendingMailman = [];

    /**
     * @param  bool  $wasCurrent  whether the membership was current before the change
     * @return bool false if LDAP could not be updated
     */
    public function sync(RoleMembership $membership, bool $wasCurrent = false): bool
    {
        if (! $wasCurrent && ! $membership->isActive()) {
            return true;
        }

        $realm = (string) $membership->realm;
        if ($realm === '') {
            return true;
        }

        try {
            $user = LdapUser::query()->in(Community::peopleDnFor($realm))->where('uid', '=', $membership->username)->first();
            $role = Committee::findRoleInRealm($realm, (string) $membership->committee_dn, (string) $membership->role_cn);
            if ($user === null || $role === null) {
                return true;
            }

            $currentRoles = RoleMembership::active()
                ->where('realm', $realm)
                ->where('username', $membership->username)
                ->get();
            $currentRoleDns = $currentRoles
                ->map(fn (RoleMembership $m): string => strtolower("cn={$m->role_cn},{$m->committee_dn}"))
                ->unique();

            if ($this->setMember($role, Dn::of($user), $currentRoleDns->contains(strtolower((string) $role->getDn())))) {
                resolve(CommitteeWelcomeMailer::class)->welcome($realm, (string) $membership->committee_dn, (string) $membership->role_cn, $user);
            }

            $groupDns = GroupMembership::covering((string) $membership->committee_dn, (string) $membership->role_cn)
                ->pluck('group_dn')->unique()->values()->all();
            foreach ($groupDns as $groupDn) {
                $group = Group::find($groupDn);
                if ($group === null) {
                    continue;
                }
                $groupRoles = GroupMembership::where('group_dn', $groupDn)->get();
                $isMember = $currentRoles->contains(fn (RoleMembership $m): bool => $groupRoles->contains(
                    fn (GroupMembership $groupRole): bool => $groupRole->coversRole((string) $m->committee_dn, (string) $m->role_cn)
                ));
                $this->setMember($group, Dn::of($user), $isMember);
            }
        } catch (LdapRecordException $e) {
            report($e);

            return false;
        } finally {
            LdapSyncState::forget($realm);
        }

        if (config('services.mailman.api_url') && $groupDns !== []) {
            $this->queueMailmanSync($realm, (string) $membership->username, $groupDns);
        }

        return true;
    }

    /**
     * Runs the collected Mailman syncs, one per realm; called after the response.
     */
    public function syncMailmanLists(): void
    {
        $pending = $this->pendingMailman;
        $this->pendingMailman = [];

        foreach ($pending as $realm => $people) {
            rescue(fn () => dispatch_sync(new SyncPeopleToMailmanLists(
                (string) $realm,
                array_keys($people['usernames']),
                array_keys($people['groupDns']),
            )), report: true);
        }
    }

    /**
     * @param  array<int, string>  $groupDns
     */
    private function queueMailmanSync(string $realm, string $username, array $groupDns): void
    {
        if ($this->pendingMailman === []) {
            app()->terminating($this->syncMailmanLists(...));
        }

        $this->pendingMailman[$realm]['usernames'][$username] = true;
        foreach ($groupDns as $groupDn) {
            $this->pendingMailman[$realm]['groupDns'][$groupDn] = true;
        }
    }

    /** Whether $dn was added; the empty placeholder keeps the entry valid once its last member is gone. */
    private function setMember(LdapModel $entry, string $dn, bool $member): bool
    {
        $values = $entry->getAttribute('uniqueMember') ?? [];
        $existing = collect(Arr::wrap($values))->first(fn (string $value): bool => strcasecmp($value, $dn) === 0);

        if ($member && $existing === null) {
            $entry->addAttribute('uniqueMember', $dn);

            return true;
        }
        if (! $member && $existing !== null) {
            if (! in_array('', $values, true) && count($values) === 1) {
                $entry->addAttribute('uniqueMember', '');
            }
            $entry->removeAttribute('uniqueMember', $existing);
        }

        return false;
    }
}
