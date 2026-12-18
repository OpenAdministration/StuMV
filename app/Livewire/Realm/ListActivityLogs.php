<?php

namespace App\Livewire\Realm;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Group;
use App\Ldap\Role;
use App\Ldap\User as LdapUser;
use App\Models\ActivityLog;
use App\Models\RealmIdentityProvider;
use App\Models\RoleMembership;
use App\Models\User;
use App\Support\Like;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;
use LdapRecord\Models\Model as LdapModel;
use LdapRecord\Query\Model\Builder as LdapBuilder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The activity log of a realm; in the admin realm every realm's, for superadmins only.
 */
class ListActivityLogs extends Component
{
    use WithPagination;

    #[Locked]
    public string $uid;

    #[Locked]
    public bool $allRealms = false;

    #[Url]
    public string $search = '';

    /** @var list<string> */
    #[Url]
    public array $actions = [];

    #[Url]
    public string $from = '';

    #[Url]
    public string $until = '';

    /** The browser's, so the filter times match the local times shown. */
    public string $timezone = 'UTC';

    public function mount(Community $realm): void
    {
        $this->uid = $realm->getShortCode();
        $this->allRealms = $realm->isAdminRealm();
        abort_if($this->allRealms && ! User::current()->ldap()->isSuperAdmin(), 403);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $logs = $this->query()->latest()->orderByDesc('id')->paginate(25);

        return view('livewire.realm.list-activity-logs', [
            'logs' => $logs,
            'people' => $this->people($logs),
            'subjectUrls' => $this->subjectUrls($logs),
            'providers' => $this->providerNames($logs),
            'actionOptions' => $this->scoped(ActivityLog::query())->distinct()->pluck('action')
                ->mapWithKeys(fn (string $action): array => [$action => __('activity_log.actions.'.$action)])
                ->sort(),
        ])->title(__('activity_log.title'));
    }

    /** The field's translated name, its key when there is none. */
    public function fieldLabel(string $field): string
    {
        return Lang::has('activity_log.fields.'.$field) ? __('activity_log.fields.'.$field) : $field;
    }

    /** A logged value as text, for the details column. */
    public function formatValue(mixed $value): string
    {
        return match (true) {
            $value === null, $value === [] => '–',
            is_bool($value) => __($value ? 'activity_log.yes' : 'activity_log.no'),
            is_array($value) => implode(', ', array_map(
                fn (mixed $item): string => is_scalar($item) ? (string) $item : (string) json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $value,
            )),
            default => (string) $value,
        };
    }

    /** @return Builder<ActivityLog> */
    private function query(): Builder
    {
        return $this->scoped(ActivityLog::query())
            ->when($this->actions !== [], fn (Builder $q) => $q->whereIn('action', $this->actions))
            ->when($this->search !== '', fn (Builder $q) => $q->whereLike('subject_label', Like::contains($this->search)))
            ->when($this->filterTime($this->from), fn (Builder $q, CarbonImmutable $from) => $q->where('created_at', '>=', $from))
            // the whole minute given
            ->when($this->filterTime($this->until), fn (Builder $q, CarbonImmutable $until) => $q->where('created_at', '<', $until->addMinute()));
    }

    /** A datetime-local value in the browser's timezone, as UTC; null when empty or invalid. */
    private function filterTime(string $value): ?CarbonImmutable
    {
        $timezone = in_array($this->timezone, timezone_identifiers_list(), true) ? $this->timezone : 'UTC';

        try {
            return $value === '' ? null : CarbonImmutable::parse($value, $timezone)->utc();
        } catch (InvalidFormatException) {
            return null;
        }
    }

    /**
     * @param  Builder<ActivityLog>  $query
     * @return Builder<ActivityLog>
     */
    private function scoped(Builder $query): Builder
    {
        return $this->allRealms ? $query : $query->where('realm', $this->uid);
    }

    /**
     * The people the page refers to by entryUUID (as actor, subject or detail), while their account exists.
     *
     * @param  LengthAwarePaginator<int, ActivityLog>  $logs
     * @return array<string, array{name: string, url: string}>
     */
    private function people(LengthAwarePaginator $logs): array
    {
        $logs = collect($logs->items());
        $uids = $logs->where('actor_type', 'user')->pluck('actor_id')
            ->merge($logs->where('subject_type', LdapUser::class)->pluck('subject_id'))
            ->merge($logs->pluck('details.person'))
            ->filter()->unique()->all();

        return User::whereIn('uid', $uids)->get()
            ->mapWithKeys(fn (User $user): array => [$user->uid => [
                'name' => $user->full_name,
                'url' => route('profile', ['realm' => $user->realm, 'username' => $user->username]),
            ]])
            ->all();
    }

    /**
     * Links to the committees, roles and groups the page refers to, while they exist; by log id.
     *
     * @param  LengthAwarePaginator<int, ActivityLog>  $logs
     * @return array<int, string>
     */
    private function subjectUrls(LengthAwarePaginator $logs): array
    {
        $logs = collect($logs->items());
        $committees = $this->dnsByGuid(Committee::query(), $this->subjectIds($logs, Committee::class));
        $roles = $this->dnsByGuid(Role::query(), $this->subjectIds($logs, Role::class));
        $groups = $this->dnsByGuid(Group::query(), $this->subjectIds($logs, Group::class));
        $memberships = RoleMembership::whereIn('id', $this->subjectIds($logs, RoleMembership::class))
            ->get(['id', 'role_cn', 'committee_dn'])->keyBy('id');

        $urls = [];
        foreach ($logs as $log) {
            $realm = $log->realm;
            $id = $log->subject_id;
            if ($realm === null || $id === null) {
                continue;
            }
            $membership = $log->subject_type === RoleMembership::class ? $memberships->get($id) : null;
            $url = match ($log->subject_type) {
                Committee::class => $this->committeeUrl($realm, $committees[$id] ?? null),
                Role::class => isset($roles[$id]) ? $this->roleUrl($realm, self::parentDn($roles[$id]), self::rdnValue($roles[$id])) : null,
                Group::class => isset($groups[$id]) && Group::isInRealm($realm, $groups[$id])
                    ? route('realms.groups.roles', ['realm' => $realm, 'cn' => self::rdnValue($groups[$id])]) : null,
                RoleMembership::class => $membership instanceof RoleMembership
                    ? $this->roleUrl($realm, $membership->committee_dn, $membership->role_cn) : null,
                default => null,
            };
            if ($url !== null) {
                $urls[$log->id] = $url;
            }
        }

        return $urls;
    }

    /**
     * @param  Collection<int, ActivityLog>  $logs
     * @return list<string>
     */
    private function subjectIds(Collection $logs, string $type): array
    {
        $ids = [];
        foreach ($logs as $log) {
            if ($log->subject_type === $type && $log->subject_id !== null) {
                $ids[$log->subject_id] = $log->subject_id;
            }
        }

        return array_values($ids);
    }

    /**
     * @param  LdapBuilder<covariant LdapModel>  $query
     * @param  list<string>  $guids
     * @return array<string, string>
     */
    private function dnsByGuid(LdapBuilder $query, array $guids): array
    {
        if ($guids === []) {
            return [];
        }

        $dns = [];
        $entries = $query->in(Community::rootDn())
            ->select(['entryuuid'])
            ->orFilter(function (LdapBuilder $q) use ($guids): void {
                foreach ($guids as $guid) {
                    $q->where('entryuuid', '=', $guid);
                }
            })
            ->get();
        foreach ($entries as $entry) {
            $guid = $entry->getConvertedGuid();
            $dn = $entry->getDn();
            if ($guid !== null && $dn !== null) {
                $dns[$guid] = $dn;
            }
        }

        return $dns;
    }

    private function committeeUrl(string $realm, ?string $dn): ?string
    {
        return $dn !== null && Committee::isInRealm($realm, $dn)
            ? route('committees.roles', ['realm' => $realm, 'ou' => self::rdnValue($dn)])
            : null;
    }

    private function roleUrl(string $realm, ?string $committeeDn, string $cn): ?string
    {
        return $committeeDn !== null && Committee::isInRealm($realm, $committeeDn)
            ? route('committees.roles.members', ['realm' => $realm, 'ou' => self::rdnValue($committeeDn), 'cn' => $cn])
            : null;
    }

    private static function parentDn(string $dn): ?string
    {
        return explode(',', $dn, 2)[1] ?? null;
    }

    private static function rdnValue(string $dn): string
    {
        return explode('=', explode(',', $dn, 2)[0], 2)[1] ?? '';
    }

    /**
     * @param  LengthAwarePaginator<int, ActivityLog>  $logs
     * @return array<string, string>
     */
    private function providerNames(LengthAwarePaginator $logs): array
    {
        $ids = collect($logs->items())->where('actor_type', 'identity_provider')->pluck('actor_id')->unique()->all();

        return RealmIdentityProvider::whereIn('id', $ids)->pluck('name', 'id')->all();
    }
}
