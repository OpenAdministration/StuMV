<?php

namespace App\Livewire\Group;

use App\Ldap\Community;
use App\Support\ActivityLogger;
use Flux\Flux;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use LdapRecord\LdapRecordException;
use LdapRecord\Models\OpenLDAP\Group;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Rule;
use Livewire\Component;

class NewGroup extends Component
{
    #[Rule('required|string|min:2|alpha_dash')]
    public string $cn = '';

    #[Locked]
    public string $realm_uid = '';

    #[Rule('required|min:6')]
    public string $name = '';

    public function mount(Community $realm): void
    {
        $this->realm_uid = $realm->getShortCode();
    }

    public function render(): Factory|View|Application
    {
        return view('livewire.group.new-group')->title(__('groups.new_title'));
    }

    /** @return false|RedirectResponse */
    public function save()
    {
        $community = Community::findOrFailByUid($this->realm_uid);
        $this->authorize('admin', $community);
        $this->validate();
        try {
            $group = new Group([
                'cn' => $this->cn,
                'description' => $this->name,
                'uniqueMember' => '',
            ]);
            $group->setDn("cn=$this->cn,ou=Groups,ou=$this->realm_uid,ou=Communities,{$group->getBaseDn()}");
            $community->ensureBranch('Groups');
            $group->save();
            resolve(ActivityLogger::class)->recordEntry('group.created', $this->realm_uid, $group);

            Flux::toast(variant: 'success', text: __('groups.added_new_group'));

            return to_route('realms.groups.roles', ['realm' => $this->realm_uid, 'cn' => $this->cn]);
        } catch (LdapRecordException $exception) {
            $this->addError('cn', $exception->getMessage());

            return false;
        }
    }
}
