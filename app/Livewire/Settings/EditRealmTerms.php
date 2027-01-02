<?php

namespace App\Livewire\Settings;

use App\Ldap\Community;
use App\Ldap\User;
use App\Models\RealmTerms;
use App\Models\RealmTermsVersion;
use App\Support\RichText;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EditRealmTerms extends Component
{
    private const array EXTRA_ELEMENTS = ['h2', 'h3'];

    #[Locked]
    public string $realm_uid;

    public bool $enabled = false;

    public string $content = '';

    public bool $new_version = true;

    public function mount(Community $realm): void
    {
        $this->authorize('edit', $realm);
        $this->realm_uid = $realm->getShortCode();
        $this->enabled = (bool) RealmTerms::forRealm($this->realm_uid)?->enabled;
        $this->content = (string) RealmTermsVersion::latestFor($this->realm_uid)?->content;
    }

    public function updatedEnabled(): void
    {
        $this->authorize('edit', Community::findOrFailByUid($this->realm_uid));
        $this->validateOnly('enabled', ['enabled' => ['boolean']]);

        RealmTerms::updateOrCreate(['realm' => $this->realm_uid], ['enabled' => $this->enabled])->recordAction('saved');

        Flux::toast(variant: 'success', text: __($this->enabled ? 'terms.settings.activated' : 'terms.settings.deactivated'));
    }

    public function save(): void
    {
        $this->authorize('edit', Community::findOrFailByUid($this->realm_uid));
        $this->validate([
            'content' => ['required', 'string', 'max:100000'],
            'new_version' => ['boolean'],
        ]);

        // the pages showing the terms have their own h1
        $content = RichText::sanitize((string) preg_replace('/<(\/?)h1\b/i', '<$1h2', $this->content), self::EXTRA_ELEMENTS);

        if (RichText::isEmpty($content)) {
            $this->addError('content', __('validation.required', ['attribute' => __('terms.title')]));

            return;
        }

        $latest = RealmTermsVersion::latestFor($this->realm_uid);

        if ($latest !== null && $latest->content === $content) {
            Flux::toast(variant: 'success', text: __('common.saved'));

            return;
        }

        if ($latest === null || $this->new_version) {
            RealmTermsVersion::create(['realm' => $this->realm_uid, 'content' => $content])->recordAction('created');
            Flux::toast(variant: 'success', text: __('terms.settings.published'));
        } else {
            $latest->update(['content' => $content]);
            $latest->recordAction('updated');
            Flux::toast(variant: 'success', text: __('common.saved'));
        }

        $this->content = $content;
    }

    public function render(): View
    {
        $latest = RealmTermsVersion::latestFor($this->realm_uid);

        return view('livewire.settings.edit-terms', [
            'latest' => $latest,
            'versionNumber' => RealmTermsVersion::where('realm', $this->realm_uid)->count(),
            'acceptances' => $latest?->acceptances()->count() ?? 0,
            'members' => $latest !== null ? User::query()->in(Community::findOrFailByUid($this->realm_uid)->peopleDn())->select('uid')->get()->count() : 0,
        ])->title(__('terms.title'));
    }
}
