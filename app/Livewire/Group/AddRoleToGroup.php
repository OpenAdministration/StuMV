<?php

namespace App\Livewire\Group;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Group;
use App\Models\GroupMembership;
use App\Support\ActivityLogger;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AddRoleToGroup extends Component
{
    #[Locked]
    public string $uid;

    #[Locked]
    public string $group_cn;

    public string $selected_committee_dn = '';

    /** @var array<int, string> */
    public array $selected_role_dns = [];

    /** 'selected' roles, 'all' roles of the committee, or 'recursive' also those of the committees below */
    public string $scope = 'selected';

    // Bumped on committee change so Flux rebuilds the role field and re-checks its "no results" hint.
    public int $roleFieldKey = 0;

    public function mount(Community $realm, string $cn): void
    {
        $this->uid = $realm->getShortCode();
        $this->group_cn = Group::findOrFail(Group::dnFrom($this->uid, $cn))->getFirstAttribute('cn');
    }

    public function updatedSelectedCommitteeDn(): void
    {
        $this->reset('selected_role_dns');
        $this->roleFieldKey++;
    }

    public function updatedScope(): void
    {
        $this->reset('selected_role_dns');
    }

    public function render(): View
    {
        $committees = Committee::fromCommunity($this->uid)->recursive()->get();
        $roles = collect();
        if (! empty($this->selected_committee_dn)) {
            // selected_committee_dn is client state; only this realm's committees
            $committee = Committee::findInRealm($this->uid, $this->selected_committee_dn) ?? abort(404);
            $groupDn = Group::dnFrom($this->uid, $this->group_cn);
            $addedRoleDns = GroupMembership::where('group_dn', $groupDn)->pluck('role_dn');
            $roles = $committee->roles()->get()
                ->reject(fn ($role): bool => (bool) $addedRoleDns->contains($role->getDn()));
        }

        return view('livewire.group.add-role-to-group', [
            'committees' => $committees,
            'roles' => $roles,
        ])->title(__('groups.roles_add_title', ['group' => $this->group_cn]));
    }

    /** @return RedirectResponse|null */
    public function save()
    {
        $this->validate([
            'scope' => ['required', 'in:selected,all,recursive'],
            'selected_committee_dn' => ['required'],
            'selected_role_dns' => ['exclude_unless:scope,selected', 'required', 'array', 'min:1'],
        ]);

        $group = Group::findOrFail(Group::dnFrom($this->uid, $this->group_cn));
        $committee = Committee::fromCommunity($this->uid)->recursive()->get()
            ->first(fn (Committee $committee): bool => $committee->getDn() === $this->selected_committee_dn);
        abort_if($committee === null, 404);

        if ($this->scope !== 'selected') {
            return $this->saveAllRoles($group, $committee);
        }

        // Only roles of the chosen committee - the DNs come from the client.
        $committeeRoleDns = $committee->roles()->get()->map(fn ($role) => $role->getDn());
        abort_unless(collect($this->selected_role_dns)->diff($committeeRoleDns)->isEmpty(), 404);

        $alreadyAdded = GroupMembership::where('group_dn', $group->getDn())
            ->whereIn('role_dn', $this->selected_role_dns)
            ->exists();

        if ($alreadyAdded) {
            $this->addError('selected_role_dns', __('groups.role_already_added'));

            return null;
        }

        foreach ($this->selected_role_dns as $roleDn) {
            GroupMembership::create([
                'group_dn' => $group->getDn(),
                'role_dn' => $roleDn,
            ]);
            resolve(ActivityLogger::class)->recordEntry('group_role.added', $this->uid, $group, ['role' => $roleDn]);
        }

        Flux::toast(variant: 'success', text: trans_choice('groups.success_role_add', count($this->selected_role_dns)));

        return to_route('realms.groups.roles', ['realm' => $this->uid, 'cn' => $this->group_cn]);
    }

    /** @return RedirectResponse|null */
    private function saveAllRoles(Group $group, Committee $committee)
    {
        $roleDn = GroupMembership::wildcardDn((string) $committee->getDn());
        $recursive = $this->scope === 'recursive';

        $existing = GroupMembership::where('group_dn', $group->getDn())->where('role_dn', $roleDn)->first();
        if ($existing !== null && ($existing->recursive || ! $recursive)) {
            $this->addError('scope', __('groups.all_roles_already_added'));

            return null;
        }

        // all roles of the committee become all roles including those below
        $existing?->delete();
        GroupMembership::create([
            'group_dn' => $group->getDn(),
            'role_dn' => $roleDn,
            'recursive' => $recursive,
        ]);
        resolve(ActivityLogger::class)->recordEntry('group_role.added', $this->uid, $group, array_filter(['role' => $roleDn, 'recursive' => $recursive]));

        Flux::toast(variant: 'success', text: __('groups.success_all_roles_add'));

        return to_route('realms.groups.roles', ['realm' => $this->uid, 'cn' => $this->group_cn]);
    }
}
