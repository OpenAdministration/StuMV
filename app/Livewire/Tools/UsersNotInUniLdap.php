<?php

namespace App\Livewire\Tools;

use App\Jobs\SyncPeopleToMailmanLists;
use App\Ldap\Community;
use App\Ldap\Domain;
use App\Ldap\Uni\User as UniLdapUser;
use App\Ldap\User;
use App\Models\RoleMembership;
use App\Models\User as DbUser;
use App\Support\Accounts\AccountPurger;
use App\Support\Auth\EndsUserSessions;
use Flux\Flux;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use LdapRecord\Models\Collection as LdapCollection;
use Livewire\Attributes\Locked;
use Livewire\Component;

class UsersNotInUniLdap extends Component
{
    #[Locked]
    public string $uid;

    /** @var array<int, array<string, mixed>> */
    public array $results = [];

    public bool $comparisonCompleted = false;

    public string $userToDelete = '';

    public string $userToLock = '';

    public string $search = '';

    public function mount(Community $realm): void
    {
        abort_unless(filled(config('ldap.connections.uni.base_dn')), 404);

        $this->uid = $realm->getFirstAttribute('ou');
    }

    public function render(): Factory|View
    {
        $search = mb_strtolower(trim($this->search));

        $filteredResults = $search === ''
            ? $this->results
            : array_values(array_filter(
                $this->results,
                fn (array $result): bool => mb_stripos((string) $result['cn'], $search) !== false
            ));

        return view('livewire.tools.users-not-in-uni-ldap', [
            'filteredResults' => $filteredResults,
            // Same check for every row - it only depends on the realm - and
            // it hits LDAP, so it's computed once here rather than per row.
            'isAdmin' => DbUser::current()->can('admin', Community::findOrFailByUid($this->uid)),
        ]);
    }

    public function searchForUsersNotInUniLdap(): void
    {
        $this->comparisonCompleted = false;
        $this->results = [];

        $community = Community::findOrFailByUid($this->uid);
        // pwdAccountLockedTime is operational and only returned when named explicitly.
        $members = User::query()
            ->in($community->peopleDn())
            ->select(['*', 'pwdAccountLockedTime'])
            ->get();

        $domains = $this->domains();

        // Only members whose email belongs to one of this realm's registered
        // domains are relevant to look up in the uni LDAP at all.
        $candidates = $members->filter(function ($member) use ($domains): bool {
            $emailParts = explode('@', (string) $member->getFirstAttribute('mail'));

            return isset($emailParts[1]) && in_array($emailParts[1], $domains, true);
        });

        $mails = $candidates
            ->map(fn ($member) => $member->getFirstAttribute('mail'))
            ->filter()
            ->unique()
            ->values();

        // Batched lookups instead of one uni LDAP query per candidate, but
        // the uni LDAP server caps each search request's results, so the
        // batches themselves must stay at or under that configured size.
        $mailsFoundInUniLdap = $mails
            ->chunk(config('ldap.uni_batch_size', 10))
            ->flatMap(fn ($chunk): LdapCollection => UniLdapUser::whereIn('mail', $chunk->all())->get())
            ->map(fn (UniLdapUser $user): mixed => $user->getFirstAttribute('mail'))
            ->all();

        $usernamesWithActiveRole = RoleMembership::active()
            ->where('realm', $this->uid)
            ->whereIn('username', $candidates->map(fn ($member) => $member->getFirstAttribute('uid'))->all())
            ->distinct()
            ->pluck('username')
            ->flip();

        $results = [];
        foreach ($candidates as $member) {
            if (! in_array($member->getFirstAttribute('mail'), $mailsFoundInUniLdap, true)) {
                // Livewire can't serialize a raw LdapRecord model as a
                // public property value, so keep only the plain fields
                // the view actually needs.
                $results[] = [
                    'uid' => $member->getFirstAttribute('uid'),
                    'cn' => $member->getFirstAttribute('cn'),
                    'locked' => $member->hasAttribute('pwdAccountLockedTime'),
                    'has_active_role' => $usernamesWithActiveRole->has($member->getFirstAttribute('uid')),
                ];
            }
        }

        // Sorted client-side (rather than via an LDAP orderBy) because the
        // production directory doesn't support the sssvlv sort control.
        $this->results = collect($results)
            ->sortBy(fn (array $result): string => mb_strtolower((string) $result['cn']), SORT_NATURAL)
            ->values()
            ->all();

        $this->comparisonCompleted = true;
    }

    public function confirmDeleteUser(string $username): void
    {
        $this->userToDelete = $username;
        Flux::modal('confirm-delete-user')->show();
    }

    public function confirmLockUser(string $username): void
    {
        $this->userToLock = $username;
        Flux::modal('confirm-lock-user')->show();
    }

    public function lockUser(): void
    {
        $community = Community::findByOrFail('ou', $this->uid);
        $this->authorize('admin', $community);

        $user = User::query()
            ->in($community->peopleDn())
            ->select(['*', 'pwdAccountLockedTime'])
            ->where('uid', '=', $this->userToLock)
            ->first();

        if ($user && ! $user->hasAttribute('pwdAccountLockedTime')) {
            $user->setAttribute('pwdAccountLockedTime', '00000101000000Z');
            $user->save();
            $user->recordAction('member.locked', $this->uid);
            $sync = SyncPeopleToMailmanLists::onAllLists($this->uid, $this->userToLock);
            app()->terminating(fn () => rescue(fn () => dispatch_sync($sync), report: true));

            // sessions and tokens issued before the lock would otherwise keep working
            $account = DbUser::where('uid', $user->getConvertedGuid())->first();
            if ($account !== null) {
                resolve(EndsUserSessions::class)->end($account);
            }
        }

        $this->results = array_map(
            fn (array $result): array => $result['uid'] === $this->userToLock
                ? [...$result, 'locked' => true]
                : $result,
            $this->results
        );

        Flux::toast(variant: 'success', text: __('tools.userLockedSuccessfully'));
        Flux::modal('confirm-lock-user')->close();
    }

    public function deleteUser(): void
    {
        $community = Community::findByOrFail('ou', $this->uid);
        $this->authorize('admin', $community);
        // userToDelete is client state; admins may only delete what this tool would list
        abort_unless($this->isMissingFromUniLdap($community, $this->userToDelete), 404);

        AccountPurger::purge($community, $this->userToDelete);

        Flux::toast(variant: 'success', text: __('tools.userDeletedSuccessfully'));
        Flux::modal('confirm-delete-user')->close();
    }

    private function isMissingFromUniLdap(Community $community, string $username): bool
    {
        $mail = (string) User::query()->in($community->peopleDn())->where('uid', '=', $username)->first()?->getFirstAttribute('mail');
        $domain = explode('@', $mail)[1] ?? null;

        return $domain !== null
            && in_array($domain, $this->domains(), true)
            && ! UniLdapUser::where('mail', '=', $mail)->exists();
    }

    /** @return list<string> */
    private function domains(): array
    {
        return array_values(Domain::fromCommunity($this->uid)->get()->map(fn (Domain $domain): string => (string) $domain->getFirstAttribute('dc'))->all());
    }
}
