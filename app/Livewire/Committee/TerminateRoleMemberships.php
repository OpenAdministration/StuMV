<?php

namespace App\Livewire\Committee;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\User;
use App\Models\RoleMembership;
use App\Support\Sync\RoleMembershipLdapSync;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Date;
use Livewire\Attributes\Locked;
use Livewire\Component;

class TerminateRoleMemberships extends Component
{
    #[Locked]
    public string $uid;

    #[Locked]
    public string $ou;

    #[Locked]
    public string $cn;

    /** @var array<int, int|string> ids of the selected memberships */
    public array $membershipsToTerminate = [];

    public ?string $terminationDate = null;

    public function mount(Community $realm, string $ou, string $cn): void
    {
        $this->uid = $realm->getFirstAttribute('ou');
        $this->ou = $ou;
        $this->cn = $cn;
        $this->terminationDate = today()->format('Y-m-d');
    }

    public function render(): View
    {
        $community = Community::findOrFailByUid($this->uid);
        $committee = Committee::findByNameOrFail($this->uid, $this->ou);
        $role = $committee->roles()->where('cn', $this->cn)->firstOrFail();
        $memberships = $role->dbMemberships()->active(today())->get();
        $usernames = $memberships->pluck('username')->unique()->values()->all();
        $names = $usernames === [] ? [] : User::query()->in($community->peopleDn())
            ->select(['uid', 'cn'])
            ->whereIn('uid', $usernames)
            ->get()
            ->mapWithKeys(fn (User $user): array => [(string) $user->getFirstAttribute('uid') => (string) $user->getFirstAttribute('cn')])
            ->all();
        $memberships = $memberships->sortBy(fn (RoleMembership $m): string => mb_strtolower($names[$m->username] ?? (string) $m->username), SORT_NATURAL)->values();

        return view('livewire.committee.terminate-role-memberships', [
            'committee' => $committee,
            'role' => $role,
            'memberships' => $memberships,
            'names' => $names,
        ])->title(__('roles.terminate_role_memberships_title', ['role' => $role->getFirstAttribute('description')]));
    }

    public function save(): RedirectResponse
    {
        $ldapSynced = true;
        foreach ($this->membershipsToTerminate as $m) {
            $membership = RoleMembership::findOrFail($m);
            $committee = Committee::findByName($this->uid, $this->ou);
            $community = Community::findOrFailByUid($this->uid);
            $this->authorize('terminate', [$membership, $committee, $community]);
            $this->validate(['terminationDate' => 'date:Y-m-d|after_or_equal:'.$membership->from->format('Y-m-d')]);

            $wasCurrent = $membership->isActive();
            $before = $membership->activityLogAttributes();
            $membership->until = Date::parse($this->terminationDate);
            $membership->save();
            $membership->recordAction('updated', $before);
            $ldapSynced = resolve(RoleMembershipLdapSync::class)->sync($membership, $wasCurrent) && $ldapSynced;
        }

        Flux::toast(variant: 'success', text: __('roles.message_terminate_member_success'));
        if (! $ldapSynced) {
            Flux::toast(variant: 'warning', text: __('roles.ldap_sync_failed'));
        }

        return to_route('committees.roles.members', [
            'realm' => $this->uid,
            'ou' => $this->ou,
            'cn' => $this->cn,
        ]);
    }
}
