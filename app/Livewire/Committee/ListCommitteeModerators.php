<?php

namespace App\Livewire\Committee;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ListCommitteeModerators extends Component
{
    #[Locked]
    public string $realm_uid;

    #[Locked]
    public string $ou;

    public string $deleteModeratorName = '';

    public string $deleteModeratorUsername = '';

    public bool $ready = false;

    /** 'tiles' or 'table', remembered in the browser */
    public string $layout = 'tiles';

    public function mount(Community $realm, string $ou): void
    {
        $this->realm_uid = $realm->getFirstAttribute('ou');
        $this->ou = $ou;
    }

    public function loadModerators(): void
    {
        $this->ready = true;
    }

    public function render(): View
    {
        $community = Community::findOrFailByUid($this->realm_uid);
        $committee = Committee::findByNameOrFail($this->realm_uid, $this->ou);
        // Viewing who moderates a committee is open to any community member
        // (matching Realm\ListModerators at the community level) - only
        // adding/removing moderators is restricted, see deletePrepare()/
        // deleteCommit()/NewCommitteeModerator.
        $isModerator = \App\Models\User::current()->can('moderator', [$committee, $community]);
        $isAdmin = \App\Models\User::current()->can('admin', $community);

        if (! $this->ready) {
            return view(
                'livewire.committee.list-committee-moderators', [
                    'committee' => $committee,
                    'committee_moderators' => collect(),
                    'isModerator' => $isModerator,
                    'isAdmin' => $isAdmin,
                ]
            )->title(__('committees.mods_heading', ['name' => $committee->getFirstAttribute('description')]));
        }

        $mods = $this->sortByName($committee->moderatorsGroup()->members()->get());

        return view(
            'livewire.committee.list-committee-moderators', [
                'committee' => $committee,
                'committee_moderators' => $mods,
                'isModerator' => $isModerator,
                'isAdmin' => $isAdmin,
            ]
        )->title(__('committees.mods_heading', ['name' => $committee->getFirstAttribute('description')]));
    }

    public function deletePrepare(string $username): void
    {
        $community = Community::findOrFailByUid($this->realm_uid);
        $committee = Committee::findByNameOrFail($this->realm_uid, $this->ou);
        $this->authorize('moderator', [$committee, $community]);

        $user = User::query()->in($community->peopleDn())->where('uid', '=', $username)->first() ?? abort(404);
        $isModerator = $committee->moderatorsGroup()->members()->contains($user);
        if (! $isModerator) {
            return;
        }
        $this->deleteModeratorUsername = $username;
        $this->deleteModeratorName = $user->getFirstAttribute('cn');
        Flux::modal('delete')->show();
    }

    public function deleteCommit(): void
    {
        $community = Community::findOrFailByUid($this->realm_uid);
        $committee = Committee::findByNameOrFail($this->realm_uid, $this->ou);
        $this->authorize('moderator', [$committee, $community]);

        $user = User::query()->in($community->peopleDn())->where('uid', '=', $this->deleteModeratorUsername)->first() ?? abort(404);
        $committee->moderatorsGroup()->members()->detach($user);
        $user->recordAction('committee_moderator.removed', $community->getShortCode(), ['committee' => $committee->getDn(), 'committee_label' => $committee->getFirstAttribute('description')]);
        $this->close();
    }

    public function close(): void
    {
        Flux::modal('delete')->close();
        $this->reset('deleteModeratorUsername', 'deleteModeratorName');
    }

    /**
     * Sorted client-side (rather than via an LDAP orderBy) because the
     * production directory doesn't support the sssvlv sort control.
     *
     * @param  Collection<array-key, User>  $users
     * @return Collection<array-key, User>
     */
    protected function sortByName(Collection $users): Collection
    {
        return $users
            ->sortBy(fn ($user): string => mb_strtolower((string) $user->getFirstAttribute('cn')), SORT_NATURAL)
            ->values();
    }
}
