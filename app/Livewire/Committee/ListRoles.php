<?php

namespace App\Livewire\Committee;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Role;
use App\Ldap\User;
use App\Models\GroupMembership;
use App\Models\RoleMembership;
use App\Support\ActivityLogger;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use LdapRecord\Models\Attributes\DistinguishedName;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ListRoles extends Component
{
    use WithPagination;

    #[Locked]
    public string $uid;

    #[Locked]
    public string $ou;

    #[Url]
    public string $search = '';

    #[Url]
    public string $sortField = 'cn';

    #[Url]
    public string $sortDirection = 'asc';

    public string $deleteRoleCn = '';

    public string $deleteRoleName = '';

    public string $deleteConfirmText = '';

    public bool $deleteRoleHasGroups = false;

    public bool $showOnlyActive = false;

    public bool $ready = false;

    public function mount(Community $realm, string $ou): void
    {
        $this->uid = $realm->getFirstAttribute('ou');
        $this->ou = $ou;
    }

    public function loadRoles(): void
    {
        $this->ready = true;
    }

    public function sortBy(string $field): void
    {
        if ($this->sortField === $field) {
            // toggle direction
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortDirection = 'asc';
            $this->sortField = $field;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $community = $this->community();
        $committee = Committee::findByNameOrFail($this->uid, $this->ou);
        // Edit/delete/add-member on any role in this committee, and creating
        // a new one, all resolve to this exact same committee-scoped check
        // regardless of which role - computed once here (an ancestor walk
        // hitting LDAP per level) rather than once per role card, which
        // would otherwise multiply that walk by the number of roles shown.
        $isModerator = \App\Models\User::current()->can('moderator', [$committee, $community]);

        if (! $this->ready) {
            return view(
                'livewire.committee.roles', [
                    'community' => $community,
                    'committee' => $committee,
                    'roles' => collect(),
                    'roleData' => [],
                    'isModerator' => $isModerator,
                    ...$this->relatedCommittees($committee),
                ]
            )->title(__('committees.roles_title', ['name' => $committee->getFirstAttribute('description')]));
        }

        $rolesQuery = $committee->roles();

        if ($this->search) {
            $rolesQuery = $rolesQuery->whereContains('description', $this->search);
        }

        $rolesSlice = $rolesQuery->list()->get()
            ->sortBy(fn (Role $role): string => mb_strtolower((string) $role->getFirstAttribute('description')), SORT_NATURAL)
            ->values();

        // Collect every role's active-membership usernames first, then
        // resolve all of them from LDAP in a single batched query - doing it
        // per member per role (as before) multiplies an LDAP round trip by
        // the total number of memberships shown across every role.
        $roleUsernames = [];
        foreach ($rolesSlice as $role) {
            $roleUsernames[$role->getDn()] = $role->dbMemberships()
                ->active(today())
                ->distinct()
                ->pluck('username')
                ->all();
        }

        $allUsernames = collect($roleUsernames)->flatten()->unique()->values()->all();
        $userCache = empty($allUsernames)
            ? []
            : User::query()->in($community->peopleDn())->whereIn('uid', $allUsernames)->get()->keyBy('uid')->all();

        $roleData = [];
        foreach ($rolesSlice as $role) {
            $members = [];
            foreach ($roleUsernames[$role->getDn()] as $username) {
                if (isset($userCache[$username])) {
                    $members[] = $userCache[$username];
                }
            }

            $roleData[$role->getDn()] = [
                'hasMembers' => count($members) > 0,
                'members' => $members,
            ];
        }

        return view(
            'livewire.committee.roles', [
                'community' => $community,
                'committee' => $committee,
                'roles' => $rolesSlice,
                'roleData' => $roleData,
                'isModerator' => $isModerator,
                ...$this->relatedCommittees($committee),
            ]
        )->title(__('committees.roles_title', ['name' => $this->ou]));
    }

    /**
     * Navigation to the committee above, beside and below this one.
     *
     * @return array{parentCommittee: ?Committee, siblingCommittees: Collection<int, Committee>, childCommittees: Collection<int, Committee>}
     */
    private function relatedCommittees(Committee $committee): array
    {
        $parentDn = (string) DistinguishedName::make($committee->getDn())->parent();
        $byName = fn (Committee $c): string => mb_strtolower((string) $c->getFirstAttribute('description'));

        return [
            'parentCommittee' => $committee->parentCommittee(),
            // one level below the parent - a committee or, at the top, ou=Committees itself
            'siblingCommittees' => Committee::query()->setBaseDn($parentDn)->list()->get()
                ->reject(fn (Committee $c): bool => $c->getDn() === $committee->getDn())
                ->sortBy($byName, SORT_NATURAL)->values(),
            'childCommittees' => Committee::query()->setBaseDn($committee->getDn())->list()->get()
                ->sortBy($byName, SORT_NATURAL)->values(),
        ];
    }

    #[Computed]
    public function committee(): Committee
    {
        return Committee::findByNameOrFail($this->uid, $this->ou);
    }

    #[Computed]
    public function community(): Community
    {
        return Community::findOrFailByUid($this->uid);
    }

    public function deletePrepare(string $cn): void
    {
        $r = $this->committee()->roles()->where('cn', $cn)->firstOrFail();
        $this->authorize('delete', [$r, $this->committee(), $this->community()]);
        $this->deleteRoleCn = $cn;
        $this->deleteRoleName = $r->getFirstAttribute('description');
        $this->deleteConfirmText = '';
        $this->deleteRoleHasGroups = GroupMembership::covering((string) $this->committee()->getDn(), $cn)->isNotEmpty();
        Flux::modal('delete')->show();
    }

    /** @return RedirectResponse|null */
    public function deleteCommit()
    {
        $role = $this->committee()->roles()->findByOrFail('cn', $this->deleteRoleCn);
        $this->authorize('delete', [$role, $this->committee(), $this->community()]);

        if ($this->deleteConfirmText !== $this->deleteRoleCn) {
            $this->addError('deleteConfirmText', __('common.does_not_equal', ['text' => $this->deleteRoleCn]));

            return null;
        }

        // one by one, so each removed person stays in the activity log
        RoleMembership::where('role_cn', $role->getFirstAttribute('cn'))
            ->where('committee_dn', $this->committee()->getDn())
            ->get()
            ->each->deleteAndRecord();

        // Delete role group relationships
        $groupDns = GroupMembership::where('role_dn', $role->getDn())->pluck('group_dn')->all();
        GroupMembership::where('role_dn', $role->getDn())->delete();

        // Delete role
        $role->delete();
        resolve(ActivityLogger::class)->recordRoleDeletion($this->uid, $role, $groupDns);

        Flux::toast(variant: 'success', text: __('roles.role_deleted'));

        return to_route('committees.roles', [
            'realm' => $this->uid,
            'ou' => $this->ou,
        ]);
    }

    public function close(): void
    {
        Flux::modal('delete')->close();
        $this->reset('deleteRoleCn', 'deleteRoleName', 'deleteRoleHasGroups');
    }
}
