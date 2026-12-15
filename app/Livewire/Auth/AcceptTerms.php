<?php

namespace App\Livewire\Auth;

use App\Ldap\Community;
use App\Models\RealmBranding;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Support\TermsOfUse;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Where people are sent after login while they haven't agreed to the current terms. */
class AcceptTerms extends Component
{
    #[Locked]
    public string $realm_uid;

    #[Locked]
    public int $version_id = 0;

    public bool $accepted = false;

    public function mount(Community $realm): void
    {
        $user = User::current();
        $this->realm_uid = $user->realm ?? $realm->getShortCode();
        $version = TermsOfUse::current($this->realm_uid);

        if ($version === null || TermsOfUse::hasAccepted($version, $user->username)) {
            TermsOfUse::markChecked(session()->driver());
            $this->redirectIntended(RouteServiceProvider::home($this->realm_uid));

            return;
        }

        if ($realm->getShortCode() !== $this->realm_uid) {
            $this->redirectRoute('terms.accept', ['realm' => $this->realm_uid]);

            return;
        }

        $this->version_id = $version->id;
    }

    public function accept(): void
    {
        $this->validate(['accepted' => ['accepted']], ['accepted.accepted' => __('terms.must_accept')]);

        $version = TermsOfUse::current($this->realm_uid);

        // published while this page was open
        if ($version === null || $version->id !== $this->version_id) {
            $this->redirectRoute('terms.accept', ['realm' => $this->realm_uid]);

            return;
        }

        TermsOfUse::accept($version, User::current()->username);
        TermsOfUse::markChecked(session()->driver());

        $this->redirectIntended(RouteServiceProvider::home($this->realm_uid));
    }

    public function render(): View
    {
        $branding = RealmBranding::forRealm($this->realm_uid);
        $version = TermsOfUse::current($this->realm_uid);

        return view('livewire.auth.accept-terms', [
            'branding' => $branding,
            'content' => $version?->content,
            'updated' => TermsOfUse::acceptedEarlierVersion($this->realm_uid, User::current()->username),
        ])
            ->layout('layouts.guest', ['branding' => $branding])
            ->title(__('terms.title'));
    }
}
