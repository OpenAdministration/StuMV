<?php

namespace App\Livewire\Committee;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Dn;
use App\Models\CommitteeWelcomeMessage;
use App\Support\ActivityLogger;
use App\Support\RichText;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

class EditWelcomeMessage extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public string $realm_uid;

    #[Locked]
    public string $ou;

    public bool $enabled = false;

    #[Validate('nullable|string|max:20000')]
    public string $message = '';

    public function mount(Community $realm, string $ou): void
    {
        $this->realm_uid = $realm->getShortCode();
        $this->ou = $ou;
        $committee = Committee::findByNameOrFail($realm, $ou);
        $welcome = CommitteeWelcomeMessage::forCommittee(Dn::of($committee));
        $this->enabled = $welcome->enabled ?? false;
        $this->message = $welcome->message ?? '';
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['message' => __('committees.welcome_message_label')];
    }

    public function render(): View
    {
        $committee = Committee::findByNameOrFail($this->realm_uid, $this->ou);

        return view('livewire.committee.edit-welcome-message', [
            'committeeName' => $committee->getFirstAttribute('description'),
        ])->title(__('committees.welcome_message_title'));
    }

    public function save(): ?RedirectResponse
    {
        $this->validate();
        $message = RichText::sanitize($this->message);
        if (RichText::isEmpty($message)) {
            $message = '';
        }
        if ($this->enabled && $message === '') {
            $this->addError('message', __('validation.required', ['attribute' => __('committees.welcome_message_label')]));

            return null;
        }

        $community = Community::findOrFailByUid($this->realm_uid);
        $committee = Committee::findByNameOrFail($community, $this->ou);
        $this->authorize('moderator', [$committee, $community]);

        $dn = Dn::of($committee);
        $existing = CommitteeWelcomeMessage::forCommittee($dn);
        $before = ['welcome_message_enabled' => $existing->enabled ?? false, 'welcome_message' => $existing->message ?? ''];
        // the text is kept while sending is switched off
        $enabled = $this->enabled;

        if ($message === '') {
            CommitteeWelcomeMessage::where('committee_dn', $dn)->delete();
        } else {
            CommitteeWelcomeMessage::updateOrCreate(
                ['committee_dn' => $dn],
                ['realm' => $this->realm_uid, 'enabled' => $enabled, 'message' => $message],
            );
        }

        $details = ActivityLogger::diff($before, ['welcome_message_enabled' => $enabled, 'welcome_message' => $message]);
        if ($details !== []) {
            resolve(ActivityLogger::class)->record('committee.welcome_message_updated', $this->realm_uid, $committee, $details);
        }

        Flux::toast(variant: 'success', text: __('common.saved'));

        return to_route('committees.roles', ['realm' => $this->realm_uid, 'ou' => $this->ou]);
    }
}
