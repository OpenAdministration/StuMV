<div class="max-w-7xl mx-auto w-full flex-col space-y-8" wire:init="loadMembers">
    <div class="flex flex-col sm:flex-row gap-6">
        <div class="flex-1 space-y-4">
            <flux:heading size="xl" class="flex gap-4">
                {{ __('roles.membership_headline', ['name' => $role->getFirstAttribute('description')]) }}
                @if($isModerator)
                    <flux:button
                        variant="subtle"
                        icon="pencil"
                        class="-mt-1"
                        :href="route('committees.roles.edit', ['realm' => $uid, 'cn' => $cn, 'ou' => $ou])"
                        title="{{ __('common.edit') }}"
                    />
                @endif
            </flux:heading>
            <flux:text class="text-base">{{ __('roles.membership_explanation') }}</flux:text>
        </div>
        <div class="flex flex-col gap-2">
            @if($isModerator)
                <flux:button
                    variant="primary"
                    icon="user-plus"
                    :href="route('committees.roles.add-member', ['realm' => $uid, 'cn' => $cn, 'ou' => $ou])"
                >
                    {{ __('common.add_member') }}
                </flux:button>
                <flux:button
                    icon="calendar-x"
                    :href="route('committees.roles.terminate-memberships', ['realm' => $uid, 'cn' => $cn, 'ou' => $ou])"
                >
                    {{ __('roles.members.terminate_memberships') }}
                </flux:button>
            @endif
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-4">
        <div x-data="persistedToggle('showOnlyActive', 'roleMembers.showOnlyActive', true)">
            <flux:switch wire:model.live="showOnlyActive" label="{{ __('profile.show_only_active_memberships') }}" align="left" />
        </div>
        <div class="ml-auto flex items-center gap-2">
            @if($layout === 'tiles')
                <flux:select variant="listbox" size="sm" wire:model.live="sortField" class="w-40!" :aria-label="__('roles.members.sort')">
                    <flux:select.option value="name">{{ __('common.user') }}</flux:select.option>
                    <flux:select.option value="from">{{ __('roles.membership_from') }}</flux:select.option>
                    <flux:select.option value="until">{{ __('roles.membership_until') }}</flux:select.option>
                    <flux:select.option value="decided">{{ __('roles.membership_decided') }}</flux:select.option>
                </flux:select>
                <flux:button
                    size="sm"
                    :icon="$sortDirection === 'asc' ? 'arrow-up-narrow-wide' : 'arrow-down-wide-narrow'"
                    wire:click="sortBy('{{ $sortField }}')"
                    :title="__($sortDirection === 'asc' ? 'roles.members.sort_asc' : 'roles.members.sort_desc')"
                    :aria-label="__($sortDirection === 'asc' ? 'roles.members.sort_asc' : 'roles.members.sort_desc')"
                />
            @endif
            <div x-data="persistedToggle('layout', 'roleMembers.layout', 'tiles')">
                <flux:radio.group wire:model.live="layout" variant="segmented" size="sm">
                    <flux:radio value="tiles" icon="layout-grid" :title="__('roles.members.layout_tiles')" :aria-label="__('roles.members.layout_tiles')" />
                    <flux:radio value="table" icon="list" :title="__('roles.members.layout_table')" :aria-label="__('roles.members.layout_table')" />
                </flux:radio.group>
            </div>
        </div>
    </div>

    <flux:field>
        <flux:label>{{ __('roles.members.search') }}</flux:label>
        <flux:input
            icon="search"
            clearable
            wire:model.live="search"
        />
    </flux:field>

    <div>
        @if (! $ready)
            <div class="flex justify-center py-16">
                <flux:icon.loading />
            </div>
        @else
            <div wire:loading.flex wire:target="showOnlyActive" class="flex justify-center py-4">
                <flux:icon.loading />
            </div>
            <div wire:loading.remove wire:target="showOnlyActive">
                @if(count($members) > 0)
                @if($layout === 'tiles')
                    <div class="grid gap-4 grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 mb-6">
                        @foreach($members as $member)
                            @php
                                $user = $userCache[$member->username] ?? null;
                                $jpegPhoto = $user?->getFirstAttribute('jpegPhoto');
                                if ($jpegPhoto) {
                                    $jpegPhoto = 'data:image/jpeg;base64,' . $jpegPhoto;
                                }
                                $displayName = $user?->getFirstAttribute('cn') ?? $member->username;
                                $status = $memberStatuses[$member->id];
                            @endphp
                            <div wire:key="tile-{{ $member->id }}" @class([
                                'relative flex flex-col gap-3 p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 shadow-xs',
                                'opacity-60' => ! $status['isActive'],
                            ])>
                                <flux:avatar
                                    badge
                                    :badge:color="$status['isPending'] ? 'yellow' : ($status['isActive'] ? 'green' : 'gray')"
                                    src="{{ $jpegPhoto }}"
                                    name="{{ $displayName }}"
                                    class="w-full! h-auto! aspect-square text-3xl! [--avatar-radius:var(--radius-md)] after:rounded-md!"
                                />
                                @if($isModerator)
                                    <div class="absolute top-5 right-5">
                                        <flux:dropdown>
                                            <flux:button size="xs" icon="ellipsis-vertical" />
                                            <flux:menu>
                                                <flux:menu.item
                                                    icon="pencil"
                                                    wire:navigate
                                                    :href="route('committees.roles.members.edit', ['realm' => $uid, 'ou' => $ou, 'cn' => $cn, 'id' => $member->id])"
                                                >
                                                    {{ __('roles.link_edit') }}
                                                </flux:menu.item>
                                                <flux:modal.trigger name="delete">
                                                    <flux:menu.item
                                                        variant="danger"
                                                        icon="trash-2"
                                                        wire:click="prepareDeletion({{ $member->id }})"
                                                    >
                                                        {{ __('common.delete') }}
                                                    </flux:menu.item>
                                                </flux:modal.trigger>
                                            </flux:menu>
                                        </flux:dropdown>
                                    </div>
                                @endif
                                <div class="text-center">
                                    <div class="font-medium text-zinc-800 dark:text-white hyphens-none">
                                        @if($isAdmin)
                                            <flux:link wire:navigate :href="route('profile', ['realm' => $uid, 'username' => $member->username])">{{ $displayName }}</flux:link>
                                        @else
                                            {{ $displayName }}
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column class="w-[55px]"></flux:table.column>
                        <flux:table.column sortable :sorted="$sortField === 'name'" :direction="$sortDirection" wire:click="sortBy('name')">{{ __('common.user') }}</flux:table.column>
                        <flux:table.column sortable :sorted="$sortField === 'from'" :direction="$sortDirection" wire:click="sortBy('from')">{{ __('roles.membership_from') }}</flux:table.column>
                        <flux:table.column sortable :sorted="$sortField === 'until'" :direction="$sortDirection" wire:click="sortBy('until')">{{ __('roles.membership_until') }}</flux:table.column>
                        <flux:table.column sortable :sorted="$sortField === 'decided'" :direction="$sortDirection" wire:click="sortBy('decided')">{{ __('roles.membership_decided') }}</flux:table.column>
                        <flux:table.column>{{ __('roles.membership_comment') }}</flux:table.column>
                        <flux:table.column></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
            @foreach($members as $member)
                <flux:table.row>
                    <flux:table.cell>
                        @php
                            $user = $userCache[$member->username] ?? null;
                            $jpegPhoto = $user?->getFirstAttribute('jpegPhoto');
                            if ($jpegPhoto) {
                                $jpegPhoto = 'data:image/jpeg;base64,' . $jpegPhoto;
                            }
                            $displayName = $user?->getFirstAttribute('cn') ?? $member->username;
                            $status = $memberStatuses[$member->id];
                        @endphp
                        @if($status['isActive'] && !$status['isPending'])
                            <flux:avatar
                                badge badge:color="green"
                                src="{{ $jpegPhoto }}"
                                name="{{ $displayName }}"
                            />
                        @elseif($status['isPending'])
                            <flux:avatar
                                badge badge:color="yellow"
                                src="{{ $jpegPhoto }}"
                                name="{{ $displayName }}"
                            />
                        @else
                            <flux:avatar
                                badge badge:color="gray"
                                src="{{ $jpegPhoto }}"
                                name="{{ $displayName }}"
                            />
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        @if($isAdmin)
                            <flux:link
                                wire:navigate
                                :href="route('profile', ['realm' => $uid, 'username' => $member->username])"
                            >
                                {{ $displayName }}
                            </flux:link>
                        @else
                            {{ $displayName }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ \Carbon\Carbon::parse($member->from)->format('Y-m-d') }}</flux:table.cell>
                    <flux:table.cell class="tabular-nums">
                        @empty($member->until)
                            <flux:separator />
                        @else
                            {{ \Carbon\Carbon::parse($member->until)->format('Y-m-d') }}
                        @endempty
                    </flux:table.cell>
                    <flux:table.cell class="tabular-nums">
                        @empty($member->decided)
                            <flux:separator />
                        @else
                            {{ \Carbon\Carbon::parse($member->decided)->format('Y-m-d') }}
                        @endempty
                    </flux:table.cell>
                    <flux:table.cell>
                        @empty($member->comment)
                            <flux:separator />
                        @else
                            {{ $member->comment }}
                        @endempty
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end items-center gap-2">
                            @if($isModerator)
                                <flux:dropdown>
                                    <flux:button size="sm" icon="ellipsis-vertical" />
                                    <flux:menu>
                                        <flux:menu.item
                                            icon="pencil"
                                            wire:navigate
                                            :href="route('committees.roles.members.edit', ['realm' => $uid, 'ou' => $ou, 'cn' => $cn, 'id' => $member->id])"
                                        >
                                            {{ __('roles.link_edit') }}
                                        </flux:menu.item>
                                        <flux:modal.trigger name="delete">
                                            <flux:menu.item
                                                variant="danger"
                                                icon="trash-2"
                                                wire:click="prepareDeletion({{ $member->id }})"
                                            >
                                                {{ __('common.delete') }}
                                            </flux:menu.item>
                                        </flux:modal.trigger>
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
                        <flux:pagination :paginator="$members" />
                    </div>
                @else
                    <flux:callout variant="warning" icon="circle-alert" heading="{{ __('roles.no_members_found') }}" />
                @endif
    </div>
    @endif

    <form wire:submit="commitDeletion">
        <flux:modal name="delete" class="md:w-lg">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg" class="modal-header">{{ __('roles.members.delete_title', ['name' => $deleteDisplayName]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('roles.members.delete_text', ['name' => $deleteDisplayName]) }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:button wire:click="close()" icon="ban">{{ __('common.cancel') }}</flux:button>
                    <flux:button variant="primary" type="submit" icon="trash-2">{{ __('common.delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </form>
</div>
