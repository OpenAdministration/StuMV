<div class="max-w-7xl mx-auto w-full flex-col space-y-8" wire:init="loadRoles">
    <div class="flex flex-col sm:flex-row gap-6">
        <div class="flex-1 space-y-4">
            <flux:heading size="xl">
                {{ __('committees.roles_heading', ['name' => $committee->getFirstAttribute('description')]) }}
            </flux:heading>
            <flux:text class="text-base">{{ __('committees.roles_explanation') }}</flux:text>
        </div>
        <div class="flex items-start gap-2">
            @if($isModerator)
                <flux:button
                    variant="primary"
                    icon="plus"
                    :href="route('committees.roles.new', ['realm' => $uid, 'ou' => $ou])"
                >
                    {{ __('roles.new_button') }}
                </flux:button>
                <flux:dropdown align="end">
                    <flux:button icon="ellipsis-vertical" :aria-label="__('common.more_actions')" :title="__('common.more_actions')" />
                    <flux:menu>
                        <flux:menu.item
                            icon="pencil"
                            :href="route('committees.edit', ['realm' => $uid, 'ou' => $ou])"
                        >
                            {{ __('committees.edit_title') }}
                        </flux:menu.item>
                        <flux:menu.item
                            icon="plus"
                            :href="route('committees.new', ['realm' => $uid, 'parent' => $ou])"
                        >
                            {{ __('committees.new_sub_button') }}
                        </flux:menu.item>
                        <flux:menu.item
                            icon="user-star"
                            wire:navigate
                            :href="route('committees.moderators', ['realm' => $uid, 'ou' => $ou])"
                        >
                            {{ __('committees.link_moderators') }}
                        </flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            @else
                <flux:button
                    icon="user-star"
                    wire:navigate
                    :href="route('committees.moderators', ['realm' => $uid, 'ou' => $ou])"
                >
                    {{ __('committees.link_moderators') }}
                </flux:button>
            @endif
        </div>
    </div>

    @php
        $navigation = [
            [__('committees.parent_committee'), $parentCommittee ? collect([$parentCommittee]) : collect(), __('committees.no_parent_committee')],
            [__('committees.sibling_committees'), $siblingCommittees, __('committees.no_sibling_committees')],
            [__('committees.child_committees'), $childCommittees, __('committees.no_child_committees')],
        ];
    @endphp
    <nav class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="{{ __('committees.related_committees') }}">
        @foreach($navigation as [$heading, $committees, $emptyText])
            <flux:card class="py-4">
                <flux:accordion transition>
                    <flux:accordion.item>
                        <flux:accordion.heading>
                            <span class="flex flex-1 items-center justify-between gap-2"><span>{{ $heading }}</span><flux:badge size="sm">{{ $committees->count() }}</flux:badge></span>
                        </flux:accordion.heading>
                        <flux:accordion.content>
                            @if($committees->isEmpty())
                                <flux:callout variant="secondary" icon="info" :heading="$emptyText" class="mt-2" />
                            @else
                                <ul class="flex flex-wrap gap-2 pt-2">
                                    @foreach($committees as $related)
                                        <li class="max-w-full">
                                            <flux:button size="sm" class="h-auto! min-h-8 py-1.5 whitespace-normal! text-start" wire:navigate :href="route('committees.roles', ['realm' => $uid, 'ou' => $related->getFirstAttribute('ou')])">
                                                {{ $related->getFirstAttribute('description') }}
                                            </flux:button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </flux:accordion.content>
                    </flux:accordion.item>
                </flux:accordion>
            </flux:card>
        @endforeach
    </nav>

    <div
        class="flex items-center"
        x-data="persistedToggle('showOnlyActive', 'committees.showOnlyActive', false)"
    >
        <flux:switch wire:model.live="showOnlyActive" label="{{ __('committees.show_only_active_roles') }}" align="left" />
    </div>

    <flux:field>
        <flux:label>{{ __('roles.search') }}</flux:label>
        <flux:input icon="search" clearable wire:model.live="search" />
    </flux:field>

    <div wire:loading.flex wire:target="loadRoles" class="flex justify-center py-16">
        <flux:icon.loading />
    </div>

    <div wire:loading.remove wire:target="loadRoles">
        @php
            $hasHiddenRolesWithMembers = false;
            $committeesShown = 0;
        @endphp
        <div class="grid lg:grid-cols-2 gap-6">
            @forelse($roles as $role)
            @php
                $roleInfo = $roleData[$role->getDn()] ?? ['hasMembers' => false, 'members' => []];
                $hasMembers = $roleInfo['hasMembers'];
                if (!$hasMembers && $this->showOnlyActive) {
                    $hasHiddenRolesWithMembers = true;
                }
                if ($hasMembers) {
                    $committeesShown = $committeesShown + 1;
                }
            @endphp
            @if($this->showOnlyActive && $hasMembers || !$this->showOnlyActive)
                <flux:card>
                    <div class="flex gap-4 items-center">
                        <div class="flex-1">
                            <flux:link
                                wire:navigate
                                href="{{ route('committees.roles.members', ['realm' => $uid, 'ou' => $ou, 'cn' => $role->getFirstAttribute('cn')]) }}"
                            >
                                {{ $role->getFirstAttribute('description') }}
                            </flux:link>
                        </div>
                        <div class="flex gap-2 items-center">
                            <flux:badge size="lg" icon="users">{{ count($roleInfo['members']) }}</flux:badge>
                            <div>
                                <flux:dropdown>
                                    <flux:button size="sm" icon="ellipsis-vertical" />
                                    <flux:menu>
                                        <flux:menu.item
                                            icon="users"
                                            wire:navigate
                                            :href="route('committees.roles.members', ['realm' => $uid, 'ou' => $ou, 'cn' => $role->getFirstAttribute('cn')])"
                                        >
                                            {{ __('roles.link_members') }}
                                        </flux:menu.item>
                                        @if($isModerator)
                                            <flux:menu.item
                                                icon="pencil"
                                                wire:navigate
                                                :href="route('committees.roles.edit', ['realm' => $uid, 'ou' => $ou, 'cn' => $role->getFirstAttribute('cn')])"
                                            >
                                                {{ __('roles.link_edit') }}
                                            </flux:menu.item>
                                            <flux:menu.item
                                                variant="danger"
                                                icon="trash-2"
                                                wire:click="deletePrepare({{ Js::from($role->getFirstAttribute('cn')) }})">
                                                {{ __('common.delete') }}
                                            </flux:menu.item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2 mt-6">
                        @foreach($roleInfo['members'] as $member)
                            @php
                                $jpegPhoto = $member->getFirstAttribute('jpegPhoto');
                                if ($jpegPhoto) {
                                    $jpegPhoto = 'data:image/jpeg;base64,' . $jpegPhoto;
                                }
                            @endphp
                            <flux:tooltip content="{{ $member->getFirstAttribute('cn') }}">
                                <flux:avatar
                                    size="lg"
                                    src="{{ $jpegPhoto }}"
                                    name="{{ $member->getFirstAttribute('cn') }}"
                                />
                            </flux:tooltip>
                        @endforeach
                        @if($isModerator || auth()->user()->can('superadmin', \App\Models\User::class))
                            <flux:button
                                icon="plus"
                                href="{{ route('committees.roles.add-member', [
                                    'realm' => $uid,
                                    'ou' => $ou,
                                    'cn' => $role->getFirstAttribute('cn')
                                ]) }}"
                                title="{{ __('common.add_member') }}"
                                class="size-[3rem]!"
                            />
                        @endif
                    </div>
                </flux:card>
            @endif
        @empty
            <flux:callout variant="warning" icon="info" heading="{{ __('roles.no_roles_found') }}" class="col-span-full" />
        @endforelse
        </div>
        @if($hasHiddenRolesWithMembers && $committeesShown < 1)
            <flux:callout variant="warning" icon="info" heading="{{ __('roles.there_are_inactive_roles') }}" />
        @endif
    </div>

    <div class="block h-[1px]"></div>

    <form wire:submit="deleteCommit">
        <flux:modal name="delete" class="md:w-lg">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg" class="modal-header">{{ __('roles.delete_title', ['name' => $deleteRoleName]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('roles.delete_warning', ['name' => $deleteRoleName]) }}</flux:text>
                    @if ($deleteRoleHasGroups)
                        <flux:callout variant="warning" icon="triangle-alert" class="my-4" :heading="__('roles.delete_has_groups_warning')" />
                    @endif
                    <flux:text class="mt-2">{{ __('roles.delete.confirm') }}<strong>{{ $deleteRoleCn }}</strong></flux:text>
                    <flux:field class="mt-4">
                        <flux:input
                            wire:model="deleteConfirmText"
                            :placeholder="$deleteRoleCn"
                        />
                        <flux:error name="deleteConfirmText" />
                    </flux:field>
                </div>
                <div class="flex flex-wrap justify-end gap-4">
                    <flux:button icon="ban" wire:click="close()">{{ __('common.cancel') }}</flux:button>
                    <flux:button variant="primary" icon="trash-2" type="submit">{{ __('common.delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </form>
</div>
