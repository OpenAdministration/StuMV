<?php

namespace App\Livewire\Concerns;

use App\Models\RealmTermsVersion;
use App\Support\TermsOfUse;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** The terms checkbox of the forms that create an account. */
trait AsksForTermsOnRegistration
{
    public bool $terms_accepted = false;

    #[Locked]
    public ?int $terms_version_id = null;

    /** Call in mount(), after realm_uid is set: the version shown is the one agreed to. */
    protected function rememberTermsVersion(): void
    {
        $this->terms_version_id = TermsOfUse::current($this->realm_uid)?->id;
    }

    protected function validateTerms(): void
    {
        $current = TermsOfUse::current($this->realm_uid);

        if ($current?->id !== $this->terms_version_id) {
            $this->terms_version_id = $current?->id;
            $this->terms_accepted = false;

            throw ValidationException::withMessages(['terms_accepted' => __('terms.changed_meanwhile')]);
        }

        if ($current !== null) {
            $this->validate(['terms_accepted' => ['accepted']], ['terms_accepted.accepted' => __('terms.must_accept')]);
        }
    }

    protected function recordTermsAcceptance(string $username): void
    {
        $version = $this->terms_version_id !== null ? RealmTermsVersion::find($this->terms_version_id) : null;

        if ($version !== null) {
            TermsOfUse::accept($version, $username);
        }
    }

    protected function termsContent(): ?string
    {
        return $this->terms_version_id !== null ? RealmTermsVersion::find($this->terms_version_id)?->content : null;
    }
}
