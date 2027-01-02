<?php

namespace App\Livewire\Committee;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Dn;
use App\Models\CommitteeWelcomeMessage;
use App\Support\ActivityLogger;
use App\Support\LocalUrl;
use App\Support\RichText;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

class EditCommittee extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public string $realm_uid;

    #[Locked]
    public string $ou = '';

    #[Validate('required|min:3')]
    public string $description = '';

    /** Where the edit page was opened from, for save and cancel. */
    #[Locked]
    public string $backUrl;

    public bool $welcome_enabled = false;

    #[Validate('nullable|string|max:20000')]
    public string $welcome_message = '';

    public function mount(Community $realm, string $ou): void
    {
        $this->realm_uid = $realm->getFirstAttribute('ou');
        $this->ou = $ou;
        $fallback = route('committees.roles', ['realm' => $this->realm_uid, 'ou' => $ou]);
        $previous = LocalUrl::previous($fallback);
        $this->backUrl = $previous !== url()->current() ? $previous : $fallback;
        $c = Committee::findByNameOrFail($this->realm_uid, $ou);
        $this->description = $c->getFirstAttribute('description');
        $welcome = CommitteeWelcomeMessage::forCommittee(Dn::of($c));
        $this->welcome_enabled = $welcome->enabled ?? false;
        $this->welcome_message = $welcome->message ?? '';
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['welcome_message' => __('committees.welcome_message_label')];
    }

    public function render(): View
    {
        return view('livewire.committee.edit-committee')->title(__('committees.edit_title', ['committee' => $this->ou]));
    }

    public function save(): ?RedirectResponse
    {
        $this->validate();
        $welcome = RichText::sanitize($this->welcome_message);
        if (RichText::isEmpty($welcome)) {
            $welcome = '';
        }
        if ($this->welcome_enabled && $welcome === '') {
            $this->addError('welcome_message', __('validation.required', ['attribute' => __('committees.welcome_message_label')]));

            return null;
        }

        $c = Committee::findByNameOrFail($this->realm_uid, $this->ou);
        $this->authorize('edit', [$c, Community::findOrFailByUid($this->realm_uid)]);
        $before = $c->getFirstAttribute('description');
        $c->setAttribute('description', $this->description);
        $c->save();
        resolve(ActivityLogger::class)->recordDescriptionChange('committee.updated', $this->realm_uid, $c, $before);
        $this->saveWelcomeMessage($c, $welcome);

        Flux::toast(variant: 'success', text: __('common.saved'));

        return redirect()->to($this->backUrl);
    }

    /** The text is kept while sending is switched off, an empty text removes it. */
    protected function saveWelcomeMessage(Committee $committee, string $message): void
    {
        $dn = Dn::of($committee);
        $existing = CommitteeWelcomeMessage::forCommittee($dn);
        $before = ['welcome_message_enabled' => $existing->enabled ?? false, 'welcome_message' => $existing->message ?? ''];

        if ($message === '') {
            CommitteeWelcomeMessage::where('committee_dn', $dn)->delete();
        } else {
            CommitteeWelcomeMessage::updateOrCreate(
                ['committee_dn' => $dn],
                ['realm' => $this->realm_uid, 'enabled' => $this->welcome_enabled, 'message' => $message],
            );
        }

        $details = ActivityLogger::diff($before, ['welcome_message_enabled' => $this->welcome_enabled, 'welcome_message' => $message]);
        if ($details !== []) {
            resolve(ActivityLogger::class)->record('committee.welcome_message_updated', $this->realm_uid, $committee, $details);
        }
    }
}
