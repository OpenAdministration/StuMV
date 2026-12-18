@php($committee = $node['committee'])
<li>
    <div class="grid grid-cols-[3rem_1fr_auto]">
        @if($node['hasChildren'] && !$isSearching)
            <div class="flex justify-start items-center">
                @if($node['unfolded'])
                    <flux:button
                        size="sm"
                        icon="chevron-down"
                        wire:click="toggleChildren({{ Js::from($committee->getDn()) }})"
                        class="cursor-pointer"
                        title="{{ __('committees.fold_sub_items', ['committee' => $committee->getFirstAttribute('description')]) }}"
                    />
                @else
                    <flux:button
                        size="sm"
                        icon="chevron-right"
                        wire:click="toggleChildren({{ Js::from($committee->getDn()) }})"
                        class="cursor-pointer"
                        title="{{ __('committees.unfold_sub_items', ['committee' => $committee->getFirstAttribute('description')]) }}"
                    />
                @endif
            </div>
        @else
            @if($isLastItem)
                <div class="flex justify-center items-end px-4 pb-6">
                    <flux:separator vertical class="w-[2px]!" />
                    <flux:separator class="h-[2px]!" />
                </div>
            @else
                <div class="flex justify-center items-center px-4">
                    <flux:separator vertical class="w-[2px]!" />
                    <flux:separator class="h-[2px]!" />
                </div>
            @endif
        @endif

        <div class="flex items-center border-b border-zinc-200 dark:border-zinc-700 py-2">
            <div class="flex flex-col gap-3 py-1">
                <flux:link
                    wire:navigate
                    href="{{ route('committees.roles', ['realm' => $realm_uid, 'ou' => $committee->getFirstAttribute('ou')]) }}"
                >
                    {{ $committee->getFirstAttribute('description') }}
                </flux:link>
                @if(count($node['matchingRoles'] ?? []) > 0)
                    <div class="flex flex-wrap gap-2">
                        @foreach($node['matchingRoles'] ?? [] as $role)
                            <a
                                wire:navigate
                                href="{{ route('committees.roles.members', ['realm' => $realm_uid, 'ou' => $committee->getFirstAttribute('ou'), 'cn' => $role->getFirstAttribute('cn')]) }}"
                            >
                                <flux:badge size="sm">{{ $role->getFirstAttribute('description') }}</flux:badge>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
        <div class="flex justify-end items-center gap-2 border-b border-zinc-200 dark:border-zinc-700 py-2 pl-4">
            {{-- Without moderator rights only the mobile-only roles link is left. --}}
            <flux:dropdown @class(['md:hidden' => ! $node['canEdit'] && ! $node['canDelete']])>
                <flux:button size="sm" icon="ellipsis-vertical" title="{{ __('common.options') }}" />
                <flux:menu>
                    <flux:menu.item
                        icon="users"
                        wire:navigate
                        href="{{ route('committees.roles', ['realm' => $realm_uid, 'ou' => $committee->getFirstAttribute('ou')]) }}"
                        class="md:hidden"
                    >
                        {{ __('committees.link_roles') }}
                    </flux:menu.item>
                    @if($node['canEdit'])
                        <flux:menu.item
                            icon="pencil"
                            :href="route('committees.edit', ['realm' => $realm_uid, 'ou' => $committee->getFirstAttribute('ou')])"
                        >
                            {{ __('committees.link_edit') }}
                        </flux:menu.item>
                    @endif
                    @if($node['canDelete'])
                        <flux:menu.item
                            variant="danger"
                            icon="trash-2"
                            wire:click="confirmDeleteCommittee({{ Js::from($committee->getDn()) }})"
                        >
                            {{ __('common.delete') }}
                        </flux:menu.item>
                    @endif
                </flux:menu>
            </flux:dropdown>
        </div>
    </div>

    @if(count($node['children']) > 0 && $node['unfolded'])
        <ul>
            @foreach($node['children'] as $child)
                <div class="grid grid-cols-[3rem_1fr]">
                    <div class="flex pl-4 items-center">
                        @if(!$isLastItem)
                            <flux:separator vertical class="w-[2px]!" />
                        @endif
                    </div>
                    @include('livewire.committee.committee-tree-node', [
                        'node' => $child,
                        'community' => $community,
                        'realm_uid' => $realm_uid,
                        'isLastItem' => $loop->last,
                        'isSearching' => $isSearching,
                    ])
                </div>
            @endforeach
        </ul>
    @endif
</li>
