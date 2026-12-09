<?php

namespace App\Livewire\Realm;

use App\Ldap\Community;
use App\Ldap\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ListModerators extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $sortField = 'cn';

    #[Url]
    public string $sortDirection = 'asc';

    public string $deleteMemberName = '';

    public string $deleteMemberUsername = '';

    public bool $ready = false;

    /** 'tiles' or 'table', remembered in the browser */
    public string $layout = 'tiles';

    #[Locked]
    public string $community_name;

    public function mount(Community $realm): void
    {
        $this->community_name = $realm->getFirstAttribute('ou');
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

    public function loadModerators(): void
    {
        $this->ready = true;
    }

    public function render(): View
    {
        $community = Community::findOrFailByUid($this->community_name);

        // admin/remove_moderator are the same check for every row (they only
        // depend on $community, never on the row) - computed once here
        // (admin hits LDAP) rather than repeatedly per row.
        $isAdmin = \App\Models\User::current()->can('admin', $community);
        $canRemoveModerator = \App\Models\User::current()->can('remove_moderator', $community);

        if (! $this->ready) {
            return view(
                'livewire.realm.list-moderators', [
                    'community' => $community,
                    'realm_members' => collect(),
                    'isAdmin' => $isAdmin,
                    'canRemoveModerator' => $canRemoveModerator,
                ]
            )->title(__('realms.mods_heading'));
        }

        $mods = $community->moderatorsGroup()->members()->get();
        if ($this->search !== '') {
            $search = mb_strtolower($this->search);
            $mods = $mods->filter(fn ($user): bool => str_contains(mb_strtolower((string) $user->getFirstAttribute('cn')), $search));
        }
        $sorted = $this->sortUsers($mods);

        // 12 fills the tile grid at every column count
        $perPage = $this->layout === 'table' ? 10 : 12;
        $page = $this->getPage();
        $mods = new LengthAwarePaginator(
            $sorted->forPage($page, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $page,
        );

        return view(
            'livewire.realm.list-moderators', [
                'community' => $community,
                'realm_members' => $mods,
                'isAdmin' => $isAdmin,
                'canRemoveModerator' => $canRemoveModerator,
            ]
        )->title(__('realms.mods_heading'));
    }

    public function deletePrepare(string $uid): void
    {
        $community = Community::findOrFailByUid($this->community_name);
        $this->authorize('remove_moderator', $community);
        $user = User::query()->in($community->peopleDn())->where('uid', '=', $uid)->first() ?? abort(404);
        $userBelongsToRealm = $community->moderatorsGroup()->members()->contains($user);
        if (! $userBelongsToRealm) {
            // only allow deletes from the same realm
            return;
        }
        $this->deleteMemberUsername = $uid;
        $this->deleteMemberName = $user->getFirstAttribute('cn');
        Flux::modal('delete')->show();
    }

    public function deleteCommit(): void
    {
        $community = Community::findOrFailByUid($this->community_name);
        $this->authorize('remove_moderator', $community);
        $user = User::query()->in($community->peopleDn())->where('uid', '=', $this->deleteMemberUsername)->first() ?? abort(404);
        $community->moderatorsGroup()->members()->detach($user);
        $user->recordAction('realm_moderator.removed', $community->getShortCode());
        $this->close();
    }

    public function close(): void
    {
        Flux::modal('delete')->close();
        $this->reset('deleteMemberUsername', 'deleteMemberName');
    }

    /**
     * Sorted client-side (rather than via an LDAP orderBy) because the
     * production directory doesn't support the sssvlv sort control.
     *
     * @param  Collection<array-key, User>  $users
     * @return Collection<array-key, User>
     */
    protected function sortUsers(Collection $users): Collection
    {
        return $users
            ->sortBy(fn ($user): string => mb_strtolower((string) $user->getFirstAttribute($this->sortField)), SORT_NATURAL, $this->sortDirection === 'desc')
            ->values();
    }
}
