<?php

namespace App\Livewire\Group;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Dn;
use App\Ldap\Group;
use App\Ldap\Role;
use App\Models\GroupMembership;
use App\Support\ActivityLogger;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ListRolesInGroup extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $sortField = 'committee';

    #[Url]
    public string $sortDirection = 'asc';

    #[Locked]
    public string $group_dn;

    #[Locked]
    public string $group_cn;

    #[Locked]
    public string $realm_uid;

    public ?int $deleteGroupRoleId = null;

    /** @var array<string, string> */
    public array $deleteRoleName = [];

    public bool $ready = false;

    public function mount(Community $realm, string $cn): void
    {
        $this->realm_uid = $realm->getFirstAttribute('ou');
        $this->group_cn = $cn;
        $this->group_dn = Dn::of(Group::findOrFail(Group::dnFrom($this->realm_uid, $cn)));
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
        if (! $this->ready) {
            return view('livewire.group.roles', [
                'rows' => new LengthAwarePaginator(collect(), 0, 10),
            ])->title(__('groups.roles_list_title', ['name' => $this->group_cn]));
        }

        $groupRoles = GroupMembership::query()
            ->where('group_dn', $this->group_dn)
            ->get();

        // one subtree search instead of a read per role
        $directRoles = $groupRoles->reject->isWildcard();
        $rolesByDn = $directRoles->isEmpty()
            ? collect()
            : Role::query()->in(Committee::dnRoot($this->realm_uid))->get()
                ->keyBy(fn (Role $role): string => $role->getDn() ?? '')
                ->only($directRoles->pluck('role_dn')->unique()->all());

        $committeesByDn = $groupRoles->isEmpty()
            ? collect()
            : Committee::fromCommunity($this->realm_uid)->get()
                ->keyBy(fn (Committee $committee): string => $committee->getDn() ?? '');

        $rows = $groupRoles
            ->map(function (GroupMembership $groupRole) use ($rolesByDn, $committeesByDn): ?array {
                $committee = $committeesByDn->get($groupRole->committeeDn());
                $role = $groupRole->isWildcard() ? null : $rolesByDn->get($groupRole->role_dn);

                if (! $role && ! ($groupRole->isWildcard() && $committee)) {
                    return null;
                }

                return [
                    'groupRole' => $groupRole,
                    'role' => $role,
                    'roleName' => $role?->getFirstAttribute('description') ?? $this->allRolesLabel($groupRole),
                    'committee' => $committee,
                ];
            })
            ->filter()
            ->values();

        if ($this->search) {
            $search = mb_strtolower(trim($this->search));
            $rows = $rows->filter(function (array $row) use ($search): bool {
                $committee = $row['committee'];

                return str_contains(mb_strtolower((string) $row['roleName']), $search)
                    || str_contains(mb_strtolower((string) $committee?->getFirstAttribute('description')), $search);
            })->values();
        }

        // the other column breaks ties, always ascending
        $committeeName = fn (array $row): string => mb_strtolower((string) $row['committee']?->getFirstAttribute('description'));
        $roleName = fn (array $row): string => mb_strtolower((string) $row['roleName']);
        [$primary, $secondary] = $this->sortField === 'role' ? [$roleName, $committeeName] : [$committeeName, $roleName];
        $direction = $this->sortDirection === 'desc' ? -1 : 1;

        $rows = $rows->sort(fn (array $a, array $b): int => $direction * strnatcmp($primary($a), $primary($b))
            ?: strnatcmp($secondary($a), $secondary($b)))->values();

        $perPage = 10;
        $page = $this->getPage();
        $paginated = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
        );

        return view(
            'livewire.group.roles', [
                'rows' => $paginated,
            ]
        )->title(__('groups.roles_list_title', ['name' => $this->group_cn]));
    }

    public function deletePrepare(int $groupRoleId): void
    {
        $community = Community::findByUid($this->realm_uid);
        $this->authorize('delete', [Group::class, $community]);

        $groupRole = GroupMembership::findOrFail($groupRoleId);

        // $groupRoleId is a raw, sequential, enumerable primary key - without
        // this check, authorizing purely against $community (this realm)
        // would let an admin delete a role-group binding belonging to a
        // completely different realm's group.
        abort_unless($groupRole->group_dn === $this->group_dn, 404);

        $name = $groupRole->isWildcard()
            ? $this->allRolesLabel($groupRole).' ('.Committee::findOrFail($groupRole->committeeDn())->getFirstAttribute('ou').')'
            : Role::findOrFail($groupRole->role_dn)->getFirstAttribute('cn');

        $this->deleteGroupRoleId = $groupRoleId;
        $this->deleteRoleName = ['name' => $name];

        Flux::modal('delete')->show();
    }

    public function deleteCommit(): void
    {
        $community = Community::findByUid($this->realm_uid);
        $this->authorize('delete', [Group::class, $community]);

        // $deleteGroupRoleId has no #[Locked] (it's re-set via Livewire
        // between prepare/commit), so it must be re-checked here too - not
        // just in deletePrepare() - before deleting.
        $groupRole = GroupMembership::findOrFail($this->deleteGroupRoleId);
        abort_unless($groupRole->group_dn === $this->group_dn, 404);

        $groupRole->delete();
        resolve(ActivityLogger::class)->recordEntry('group_role.removed', $this->realm_uid, Group::findOrFail($this->group_dn), array_filter(['role' => $groupRole->role_dn, 'recursive' => $groupRole->recursive]));

        $this->close();
    }

    public function close(): void
    {
        $this->reset('deleteGroupRoleId', 'deleteRoleName');
        Flux::modal('delete')->close();
    }

    private function allRolesLabel(GroupMembership $groupRole): string
    {
        return __($groupRole->recursive ? 'groups.all_roles_recursive' : 'groups.all_roles');
    }
}
