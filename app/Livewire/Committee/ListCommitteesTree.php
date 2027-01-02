<?php

namespace App\Livewire\Committee;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Group;
use App\Ldap\Role;
use App\Models\CommitteeWelcomeMessage;
use App\Models\GroupMembership;
use App\Models\RoleMembership;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Like;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ListCommitteesTree extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Locked]
    public string $realm_uid;

    public bool $ready = false;

    public bool $showOnlyMine = false;

    /** @var list<string> DNs of the committees currently unfolded in the tree. */
    public array $unfolded = [];

    public string $committeeToDelete = '';

    public string $committeeToDeleteOu = '';

    public string $committeeToDeleteDescription = '';

    public string $deleteConfirmText = '';

    public bool $committeeToDeleteHasGroups = false;

    public function mount(Community $realm): void
    {
        $this->realm_uid = $realm->getFirstAttribute('ou');
    }

    public function loadCommittees(): void
    {
        $this->ready = true;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function toggleChildren(string $dn): void
    {
        if (in_array($dn, $this->unfolded, true)) {
            $this->unfolded = array_values(array_diff($this->unfolded, [$dn]));
        } else {
            $this->unfolded[] = $dn;
        }
    }

    public function confirmDeleteCommittee(string $dn): void
    {
        $community = Community::findByUid($this->realm_uid);
        $committee = Committee::findOrFail($dn);

        $this->authorize('delete', [$committee, $community]);

        $this->committeeToDelete = $dn;
        $this->committeeToDeleteOu = $committee->getFirstAttribute('ou');
        $this->committeeToDeleteDescription = $committee->getFirstAttribute('description');
        $this->deleteConfirmText = '';
        $roles = Role::query()->in($dn)->whereNotEquals('cn', 'moderators')->get();
        $groupRoles = GroupMembership::query()
            ->whereIn('role_dn', $roles->map->getDn()->all())
            ->orWhere(fn ($query) => $query->wildcards())
            ->get();
        $this->committeeToDeleteHasGroups = $roles->contains(fn (Role $role): bool => $groupRoles->contains(
            fn (GroupMembership $groupRole): bool => $groupRole->coversRole((string) $role->getParentDn(), (string) $role->getFirstAttribute('cn'))
        ));
        Flux::modal('delete-committee')->show();
    }

    /** @return RedirectResponse|null */
    public function deleteCommittee()
    {
        $community = Community::findByUid($this->realm_uid);
        $c = Committee::findOrFail($this->committeeToDelete);

        $this->authorize('delete', [$c, $community]);

        if ($this->deleteConfirmText !== $c->getFirstAttribute('ou')) {
            $this->addError('deleteConfirmText', __('common.does_not_equal', ['text' => $c->getFirstAttribute('ou')]));

            return null;
        }

        // Delete role memberships and role group relashionships for this committee and its descendants
        $dn = $c->getDn();
        $groupDns = [];
        $roles = $c->roles()->get();
        $deleted = [[$c, $roles]];
        foreach ($roles as $role) {
            // one by one, so each removed person stays in the activity log
            RoleMembership::where('role_cn', $role->getFirstAttribute('cn'))
                ->where('committee_dn', $dn)
                ->get()
                ->each->deleteAndRecord();
            $groupDns[$role->getDn()] = GroupMembership::where('role_dn', $role->getDn())->pluck('group_dn')->all();
            GroupMembership::where('role_dn', $role->getDn())
                ->delete();
        }

        $descendants = $c->descendants()->get();
        foreach ($descendants as $descendant) {
            $roles = $descendant->roles()->get();
            $deleted[] = [$descendant, $roles];
            foreach ($roles as $role) {
                RoleMembership::where('role_cn', $role->getFirstAttribute('cn'))
                    ->where('committee_dn', $descendant->getDn())
                    ->get()
                    ->each->deleteAndRecord();
                $groupDns[$role->getDn()] = GroupMembership::where('role_dn', $role->getDn())->pluck('group_dn')->all();
                GroupMembership::where('role_dn', $role->getDn())
                    ->delete();
            }
        }

        // "all roles" assignments of the deleted committees
        $wildcards = GroupMembership::wildcards()->get()->filter(
            fn (GroupMembership $groupRole): bool => strcasecmp($groupRole->committeeDn(), (string) $dn) === 0
                || str_ends_with(strtolower($groupRole->committeeDn()), ','.strtolower((string) $dn))
        );

        // Delete the committee and its descendants recursively
        $c->delete(recursive: true);
        CommitteeWelcomeMessage::deleteWithin((string) $dn);
        $log = resolve(ActivityLogger::class);
        foreach ($wildcards as $groupRole) {
            $groupRole->delete();
            $group = Group::find($groupRole->group_dn);
            if ($group !== null) {
                $log->recordEntry('group_role.removed', $this->realm_uid, $group, array_filter(['role' => $groupRole->role_dn, 'recursive' => $groupRole->recursive]));
            }
        }
        foreach ($deleted as [$committee, $roles]) {
            $log->recordEntry('committee.deleted', $this->realm_uid, $committee);
            foreach ($roles as $role) {
                $log->recordRoleDeletion($this->realm_uid, $role, $groupDns[$role->getDn()]);
            }
        }

        Flux::modal('delete-committee')->close();

        return to_route('committees.list', [
            'realm' => $this->realm_uid,
        ]);
    }

    public function render(): View
    {
        $community = Community::findByUid($this->realm_uid);

        if (! $this->ready) {
            return view('livewire.committee.list-committees-tree', [
                'nodes' => [],
                'community' => $community,
            ])->title(__('committees.list.headline'));
        }

        $committees = $this->sortByName(Committee::fromCommunity($this->realm_uid)->list()->get());

        $search = mb_strtolower(trim($this->search));

        // Community moderators edit/delete everything, committee moderators edit
        // what they moderate and delete its sub-committees (one LDAP query).
        $isModerator = User::current()->can('moderator', $community);
        $moderatedDns = $isModerator ? [] : Committee::directlyModeratedDns($this->realm_uid, User::current());

        $mine = $this->showOnlyMine ? $this->myCommitteeDns() : null;

        $nodes = $committees
            ->map(fn (Committee $committee): ?array => $this->buildNode($committee, $search, $isModerator, $moderatedDns, false, $mine))
            ->filter()
            ->values()
            ->all();

        return view('livewire.committee.list-committees-tree', [
            'nodes' => $nodes,
            'community' => $community,
        ])->title(__('committees.list.headline'));
    }

    /**
     * Builds the tree node data for a committee, recursing into children only
     * while they're unfolded (or, while searching, while a match might still
     * be found further down). A collapsed, non-matching branch never has its
     * children's full attributes fetched from LDAP - only a cheap existence
     * check to decide whether to show an expand arrow.
     *
     * Returns null while searching if neither this committee, any of its
     * roles, nor any of its descendants match, so the branch is dropped
     * entirely.
     *
     * @param  list<string>  $moderatedDns
     * @param  ?list<string>  $mine  lowercased DNs of the user's committees (shown with their ancestors), null to show all
     * @return array<string, mixed>
     */
    protected function buildNode(Committee $committee, string $search, bool $isModerator, array $moderatedDns, bool $parentModerated, ?array $mine): ?array
    {
        $dn = (string) $committee->getDn();
        if ($mine !== null && ! $this->leadsToMine($dn, $mine)) {
            return null;
        }

        $filtering = $search !== '';
        $canDelete = $isModerator || $parentModerated;
        $childrenModerated = $parentModerated || Committee::isWithin((string) $committee->getDn(), $moderatedDns);

        $isUnfoldedByUser = $search === '' && in_array($committee->getDn(), $this->unfolded, true);

        // Collapsed and not searching: we only need to know whether an expand
        // arrow should be shown, not the full (possibly large) child list.
        if (! $isUnfoldedByUser && ! $filtering) {
            return [
                'committee' => $committee,
                'hasChildren' => $mine !== null
                    ? $this->isAboveMine($dn, $mine)
                    : $committee->descendants()->select(['ou'])->exists(),
                'unfolded' => false,
                'children' => [],
                'canEdit' => $isModerator || $childrenModerated,
                'canDelete' => $canDelete,
                'matchingRoles' => [],
            ];
        }

        $children = $this->sortByName($committee->descendants()->get());

        $childNodes = $children
            ->map(fn (Committee $child): ?array => $this->buildNode($child, $search, $isModerator, $moderatedDns, $childrenModerated, $mine))
            ->filter()
            ->values()
            ->all();

        $ownMatches = $search !== '' && $this->committeeOwnMatches($committee, $search);
        $matchingRoles = $search !== '' ? $this->matchingRoles($committee, $search) : [];

        if ($search !== '' && ! $ownMatches && empty($matchingRoles) && empty($childNodes)) {
            return null;
        }

        // While searching, auto-unfold every branch that survived filtering so
        // matches are visible without having to toggle down to them manually.
        $unfolded = $filtering ? true : $isUnfoldedByUser;

        return [
            'committee' => $committee,
            'hasChildren' => $filtering || $mine !== null ? ! empty($childNodes) : $children->isNotEmpty(),
            'unfolded' => $unfolded,
            'children' => $childNodes,
            'canEdit' => $isModerator || $childrenModerated,
            'canDelete' => $canDelete,
            'matchingRoles' => $matchingRoles,
        ];
    }

    /**
     * Committees with an active role membership of the current user.
     *
     * @return list<string>
     */
    protected function myCommitteeDns(): array
    {
        $user = User::current();
        // usernames are only unique per realm
        if ($user->realm !== $this->realm_uid) {
            return [];
        }

        return array_values(RoleMembership::active()
            ->where('username', $user->username)
            ->where('committee_dn', 'like', Like::endsWith(Committee::dnRootResolved($this->realm_uid)))
            ->distinct()
            ->pluck('committee_dn')
            ->map(fn (string $dn): string => strtolower($dn))
            ->all());
    }

    /** @param  list<string>  $mine */
    protected function leadsToMine(string $dn, array $mine): bool
    {
        return in_array(strtolower($dn), $mine, true) || $this->isAboveMine($dn, $mine);
    }

    /** @param  list<string>  $mine */
    protected function isAboveMine(string $dn, array $mine): bool
    {
        $dn = strtolower($dn);

        return array_any($mine, fn (string $own): bool => str_ends_with($own, ','.$dn));
    }

    /**
     * Sorted client-side (rather than via an LDAP orderBy) because the
     * production directory doesn't support the sssvlv sort control.
     *
     * @param  Collection<array-key, Committee>  $committees
     * @return Collection<array-key, Committee>
     */
    protected function sortByName(Collection $committees): Collection
    {
        return $committees
            ->sortBy(fn (Committee $committee): string => mb_strtolower((string) $committee->getFirstAttribute('description')), SORT_NATURAL)
            ->values();
    }

    protected function committeeOwnMatches(Committee $committee, string $search): bool
    {
        $values = array_filter([
            $committee->getFirstAttribute('ou'),
            $committee->getFirstAttribute('description'),
        ]);

        return array_any($values, fn ($value): bool => mb_stripos(mb_strtolower((string) $value), $search) !== false);
    }

    /**
     * @return list<Role> this committee's own roles (not its descendants')
     *                    whose cn/description match the search term
     */
    protected function matchingRoles(Committee $committee, string $search): array
    {
        $matches = [];
        foreach ($committee->roles()->get() as $role) {
            $values = array_filter([
                $role->getFirstAttribute('cn'),
                $role->getFirstAttribute('description'),
            ]);

            if (array_any($values, fn ($value): bool => mb_stripos(mb_strtolower((string) $value), $search) !== false)) {
                $matches[] = $role;
            }
        }

        return $matches;
    }
}
