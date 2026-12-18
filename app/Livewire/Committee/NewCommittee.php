<?php

namespace App\Livewire\Committee;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Role;
use App\Models\User;
use App\Rules\UniqueCommittee;
use App\Support\ActivityLogger;
use App\Support\LocalUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use LdapRecord\Models\Attributes\DistinguishedName;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

class NewCommittee extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public string $realm_uid;

    #[Locked]
    public string $backUrl;

    public string $parent_dn = '';

    #[Validate]
    public string $ou = '';

    #[Validate('required|min:3')]
    public string $description = '';

    /** @var array<int, string> */
    public array $roles = ['member'];

    /** @var array<string, array{cn: string, description: string}> */
    private array $defaultRoles = [
        'head' => [
            'cn' => 'leitung',
            'description' => 'Leitung',
        ],
        'deputy-head' => [
            'cn' => 'leitung-stelli',
            'description' => 'Stellvertretende Leitung',
        ],
        'member' => [
            'cn' => 'mitglied',
            'description' => 'Mitglied',
        ],
        'active' => [
            'cn' => 'aktiv',
            'description' => 'Aktiv',
        ],
        'student-member' => [
            'cn' => 'mitglied-stud',
            'description' => 'Studentisches Mitglied',
        ],
    ];

    public function mount(Community $realm): void
    {
        $this->realm_uid = $realm->getFirstAttribute('ou');
        $parent = request()->query('parent');
        if (is_string($parent) && $parent !== '') {
            $this->parent_dn = Committee::findByName($this->realm_uid, $parent)?->getDn() ?? '';
        }
        $fallback = route('committees.list', ['realm' => $this->realm_uid]);
        $previous = LocalUrl::previous($fallback);
        $this->backUrl = $previous !== url()->current() ? $previous : $fallback;
    }

    /** Community moderators may pick any parent (or none), committee moderators only one they moderate. */
    protected function isCommunityModerator(): bool
    {
        return User::current()->can('moderator', Community::findByUid($this->realm_uid));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ou' => [
                'required',
                'regex:/^[a-z0-9-]*\z/',
                new UniqueCommittee($this->realm_uid),
            ],
            'parent_dn' => $this->isCommunityModerator() ? [] : ['required'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'ou' => __('committees.short_name_label'),
            'description' => __('committees.full_name_label'),
            'parent_dn' => __('committees.parent_committee'),
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'ou.regex' => __('committees.new_ou_regex_error'),
        ];
    }

    public function render(): View
    {
        $parentsLdap = Committee::fromCommunity($this->realm_uid)
            ->whereNotEquals('ou', 'Committees') // remove parent Folder from Results;
            ->get();

        $isCommunityModerator = $this->isCommunityModerator();
        if (! $isCommunityModerator) {
            $moderated = Committee::directlyModeratedDns($this->realm_uid, User::current());
            $parentsLdap = $parentsLdap->filter(fn (Committee $c): bool => Committee::isWithin((string) $c->getDn(), $moderated));
        }

        $parents = [];
        foreach ($parentsLdap as $parent) {
            $dn = DistinguishedName::make($parent->getDn());
            $pathFromDn = $dn->assoc();
            $pathDescription = '';
            foreach (array_reverse($pathFromDn['ou']) as $key => $ou) {
                if ($key < 3) {
                    continue;
                }
                $c = Committee::findByNameOrFail($this->realm_uid, $ou);
                $pathDescription .= $c->getFirstAttribute('description').' → ';
            }
            $pathDescription = rtrim($pathDescription, ' → ');

            $parents[$parent->getDn()] = [
                'description' => $pathDescription,
            ];
        }

        return view('livewire.committee.new-committee', [
            'select_parents' => $parents,
            'defaultRoles' => $this->defaultRoles,
            'allowTopLevel' => $isCommunityModerator,
        ])->title(__('committees.new_title'));
    }

    public function save(): RedirectResponse
    {

        $this->validate();
        // parent_dn is client state; only an existing committee of this realm may be the parent
        $parent = $this->parent_dn === '' ? null : Committee::findInRealm($this->realm_uid, $this->parent_dn);
        abort_unless($this->parent_dn === '' || $parent, 404);
        $this->authorize('createIn', [Committee::class, $parent, Community::findByUid($this->realm_uid)]);

        $dn = Committee::dnFrom($this->realm_uid, $this->ou, parentDn: $this->parent_dn);
        $c = new Committee([
            'ou' => $this->ou,
            'description' => $this->description,
        ]);
        $c->setDn($dn);
        $c->save();
        $log = resolve(ActivityLogger::class);
        $log->recordEntry('committee.created', $this->realm_uid, $c);
        // Provisions the committee's own (initially empty) moderators group
        // eagerly, so it exists from the start rather than lazily on first
        // access - see Committee::moderatorsGroup().
        $c->moderatorsGroup();

        foreach ($this->roles as $role) {
            $roleConfig = $this->defaultRoles[$role];
            $r = new Role([
                'cn' => $roleConfig['cn'],
                'description' => $roleConfig['description'],
                'uniqueMember' => '',
            ]);
            $r->inside($c);
            $r->save();
            $log->recordEntry('role.created', $this->realm_uid, $r);
        }

        return response()->redirectToRoute('committees.roles', [
            'realm' => $this->realm_uid,
            'ou' => $this->ou,
        ]);
    }
}
