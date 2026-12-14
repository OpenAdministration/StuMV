<div class="max-w-7xl mx-auto w-full flex-col space-y-8" wire:init="loadMembers">
    <div class="flex flex-col sm:flex-row gap-6">
        <div class="flex-1 space-y-4">
            <flux:heading size="xl">{{ __('realms.members_heading') }}</flux:heading>
            <flux:text class="text-base">{{ __('realms.members_explanation') }}</flux:text>
        </div>
        <div>
            @can('add_member', $community)
                <flux:button
                    variant="primary"
                    icon="user-plus"
                    wire:navigate
                    href="{{ route('realms.members.new', ['realm' => $community_name]) }}"
                >
                    {{ __('common.add_member') }}
                </flux:button>
            @endcan
        </div>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-end gap-2">
        <flux:field class="sm:flex-1">
            <flux:label>{{ __('realms.search_members') }}</flux:label>
            <flux:input icon="search" wire:model.live="search" />
        </flux:field>
        @if($isAdmin)
            <flux:select variant="listbox" wire:model.live="twoFactor" class="sm:w-56" :label="__('profile.two_factor.title')">
                <flux:select.option value="">{{ __('realms.filter_all') }}</flux:select.option>
                <flux:select.option value="enabled">{{ __('profile.two_factor.status_enabled') }}</flux:select.option>
                <flux:select.option value="disabled">{{ __('profile.two_factor.status_disabled') }}</flux:select.option>
            </flux:select>
            <flux:select variant="listbox" wire:model.live="active" class="sm:w-56" :label="__('realms.active_column')">
                <flux:select.option value="">{{ __('realms.filter_all') }}</flux:select.option>
                <flux:select.option value="active">{{ __('realms.status_active') }}</flux:select.option>
                <flux:select.option value="inactive">{{ __('realms.status_inactive') }}</flux:select.option>
            </flux:select>
        @endif
        <div class="flex items-center justify-end gap-2">
            @if($layout === 'tiles')
                @if($isAdmin)
                    <flux:select variant="listbox" wire:model.live="sortField" class="flex-1 sm:flex-none sm:w-44" :aria-label="__('common.sort_by')">
                        <flux:select.option value="cn">{{ __('common.name') }}</flux:select.option>
                        <flux:select.option value="uid">{{ __('realms.username') }}</flux:select.option>
                        <flux:select.option value="last_login">{{ __('realms.last_login') }}</flux:select.option>
                    </flux:select>
                @endif
                <x-person.sort-direction :field="$sortField" :direction="$sortDirection" size="base" />
            @endif
            <x-person.layout-switch persist="realmMembers.layout" size="base" />
        </div>
    </div>

    <div wire:loading.flex wire:target="loadMembers" class="flex justify-center py-16">
        <flux:icon.loading />
    </div>

    <div wire:loading.remove wire:target="loadMembers">
        @if(count($realm_members) > 0)
            @if($layout === 'tiles')
                <div class="grid gap-4 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 mb-6">
                    @foreach($realm_members as $realm_member)
                        @php
                            $username = $realm_member->getFirstAttribute('uid');
                        @endphp
                        <x-person.tile
                            wire:key="tile-{{ $username }}"
                            :name="$realm_member->getFirstAttribute('cn')"
                            :photo="$photos[$username] ?? null"
                            :href="$isAdmin ? route('profile', ['realm' => $community_name, 'username' => $username]) : null"
                        >
                            @if($isAdmin || $isModerator || $canRemoveMember)
                                <x-slot:menu>
                                    <flux:dropdown>
                                        <flux:button size="xs" icon="ellipsis-vertical" />
                                        <flux:menu>
                                            @if($isAdmin)
                                                <flux:menu.item icon="pencil" wire:navigate :href="route('profile', ['realm' => $community_name, 'username' => $username])">
                                                    {{ __('common.edit') }}
                                                </flux:menu.item>
                                            @endif
                                            @if($isModerator)
                                                <flux:menu.item icon="file-text" wire:navigate :href="route('profile.memberships.export', ['realm' => $community_name, 'username' => $username])">
                                                    {{ __('profile.export_memberships_title') }}
                                                </flux:menu.item>
                                            @endif
                                            @if($canRemoveMember)
                                                <flux:menu.item variant="danger" icon="user-minus" wire:click="removePrepare({{ Js::from($username) }})">
                                                    {{ __('realms.remove_member') }}
                                                </flux:menu.item>
                                            @endif
                                        </flux:menu>
                                    </flux:dropdown>
                                </x-slot:menu>
                            @endif
                        </x-person.tile>
                    @endforeach
                </div>
            @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column class="w-[55px]"></flux:table.column>
                    <flux:table.column sortable :sorted="$sortField === 'cn'" :direction="$sortDirection" wire:click="sortBy('cn')">{{ __('common.name') }}</flux:table.column>
                    @if($isAdmin)
                        <flux:table.column sortable :sorted="$sortField === 'uid'" :direction="$sortDirection" wire:click="sortBy('uid')">{{ __('realms.username') }}</flux:table.column>
                        <flux:table.column sortable :sorted="$sortField === 'last_login'" :direction="$sortDirection" wire:click="sortBy('last_login')">{{ __('realms.last_login') }}</flux:table.column>
                    @endif
                    @if($showTwoFactor)
                        <flux:table.column>{{ __('realms.two_factor_column') }}</flux:table.column>
                    @endif
                    @if($showActive)
                        <flux:table.column>{{ __('realms.active_column') }}</flux:table.column>
                    @endif
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
            @foreach($realm_members as $realm_member)
                <flux:table.row>
                    <flux:table.cell>
                        <flux:avatar
                            src="{{ $photos[$realm_member->getFirstAttribute('uid')] ?? null }}"
                            name="{{ $realm_member->getFirstAttribute('cn') }}"
                        />
                    </flux:table.cell>
                    <flux:table.cell>
                        @if($isAdmin)
                            <flux:link
                                wire:navigate
                                :href="route('profile', ['realm' => $community_name, 'username' => $realm_member->getFirstAttribute('uid')])"
                            >
                                {{ $realm_member->getFirstAttribute('cn') }}
                            </flux:link>
                        @else
                            {{ $realm_member->getFirstAttribute('cn') }}
                        @endif
                    </flux:table.cell>
                    @if($isAdmin)
                        <flux:table.cell>{{ $realm_member->getFirstAttribute('uid') }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">
                            @php($lastLogin = $lastLogins[$realm_member->getFirstAttribute('uid')] ?? null)
                            @if($lastLogin)
                                <span wire:key="last-login-{{ $realm_member->getFirstAttribute('uid') }}" wire:ignore x-data="localDateTime('{{ $lastLogin->toIso8601String() }}')">{{ $lastLogin->format('Y-m-d H:i') }} UTC</span>
                            @else
                                {{ __('realms.never_logged_in') }}
                            @endif
                        </flux:table.cell>
                    @endif
                    @if($showTwoFactor)
                        <flux:table.cell>
                            @if($realm_member->hasTotp())
                                <flux:icon name="check" class="text-green-600 dark:text-green-500" />
                                <span class="sr-only">{{ __('profile.two_factor.status_enabled') }}</span>
                            @else
                                <flux:icon name="x-mark" class="text-red-600 dark:text-red-300" />
                                <span class="sr-only">{{ __('profile.two_factor.status_disabled') }}</span>
                            @endif
                        </flux:table.cell>
                    @endif
                    @if($showActive)
                        <flux:table.cell>
                            @if($realm_member->isLocked())
                                <flux:icon name="x-mark" class="text-red-600 dark:text-red-300" />
                                <span class="sr-only">{{ __('realms.status_inactive') }}</span>
                            @else
                                <flux:icon name="check" class="text-green-600 dark:text-green-500" />
                                <span class="sr-only">{{ __('realms.status_active') }}</span>
                            @endif
                        </flux:table.cell>
                    @endif
                    <flux:table.cell>
                        <div class="flex justify-end items-center gap-2">
                            @if($isModerator)
                                <flux:button
                                    size="sm"
                                    variant="primary"
                                    icon="file-text"
                                    wire:navigate
                                    :href="route('profile.memberships.export', ['realm' => $community_name, 'username' => $realm_member->getFirstAttribute('uid')])"
                                >
                                    {{ __('profile.export_memberships_title') }}
                                </flux:button>
                            @endif
                            @if($isAdmin || $canRemoveMember)
                                <flux:dropdown>
                                    <flux:button size="sm" icon="ellipsis-vertical" />
                                    <flux:menu>
                                        @if($isAdmin)
                                            <flux:menu.item
                                                icon="pencil"
                                                wire:navigate
                                                :href="route('profile', ['realm' => $community_name, 'username' => $realm_member->getFirstAttribute('uid')])"
                                            >
                                                {{ __('common.edit') }}
                                            </flux:menu.item>
                                        @endif
                                        @if($canRemoveMember)
                                            <flux:menu.item
                                                variant="danger"
                                                icon="user-minus"
                                                wire:click="removePrepare({{ Js::from($realm_member->getFirstAttribute('uid')) }})"
                                            >
                                                {{ __('realms.remove_member') }}
                                            </flux:menu.item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            @endif
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
            </flux:table.rows>
        </flux:table>
            @endif

            <div class="pagination">
                <flux:pagination :paginator="$realm_members" />
            </div>
        @else
            <flux:callout variant="warning" icon="circle-alert" heading="{{ __('realms.no_members_found') }}" />
        @endif

    <div class="block h-[1px]"></div>

    <form wire:submit="removeCommit">
        <flux:modal name="remove" class="md:w-lg">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg" class="modal-header">{{ __('realms.delete_member_title', ['name' => $deleteMemberName, 'username' => $deleteMemberUsername]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('realms.delete_member_warning', ['name' => $deleteMemberName, 'username' => $deleteMemberUsername]) }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:button wire:click="close()" icon="ban">{{ __('common.cancel') }}</flux:button>
                    <flux:button variant="primary" type="submit" icon="trash-2">{{ __('common.delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </form>
</div>
