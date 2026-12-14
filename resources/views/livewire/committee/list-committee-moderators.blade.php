<div class="max-w-7xl mx-auto w-full flex-col space-y-8" wire:init="loadModerators">
    <div class="flex flex-col sm:flex-row gap-6">
        <div class="flex-1 space-y-4">
            <flux:heading size="xl">{{ __('committees.mods_heading', ['name' => $committee->getFirstAttribute('description')]) }}</flux:heading>
            <flux:text class="text-base">{{ __('committees.mods_explanation') }}</flux:text>
        </div>
        <div>
            @if($isModerator)
                <flux:button
                    variant="primary"
                    icon="user-plus"
                    wire:navigate
                    :href="route('committees.moderators.new', ['realm' => $realm_uid, 'ou' => $ou])"
                >
                    {{ __('common.add_moderators') }}
                </flux:button>
            @endif
        </div>
    </div>

    <div wire:loading.flex wire:target="loadModerators" class="flex justify-center py-16">
        <flux:icon.loading />
    </div>

    <div wire:loading.remove wire:target="loadModerators">
        @if(count($committee_moderators) > 0)
            <div class="flex justify-end mb-6">
                <x-person.layout-switch persist="committeeModerators.layout" size="base" />
            </div>
            @if($layout === 'tiles')
                <div class="grid gap-4 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($committee_moderators as $moderator)
                        <x-person.tile
                            wire:key="tile-{{ $moderator->uid[0] }}"
                            :name="$moderator->cn[0]"
                            :photo="isset($moderator->jpegPhoto[0]) ? 'data:image/jpeg;base64,'.$moderator->jpegPhoto[0] : null"
                            :href="$isAdmin ? route('profile', ['realm' => $realm_uid, 'username' => $moderator->uid[0]]) : null"
                        >
                            @if($isModerator)
                                <x-slot:menu>
                                    <flux:dropdown>
                                        <flux:button size="xs" icon="ellipsis-vertical" />
                                        <flux:menu>
                                            <flux:menu.item variant="danger" icon="user-minus" wire:click="deletePrepare({{ Js::from($moderator->uid[0]) }})">
                                                {{ __('common.remove_moderator') }}
                                            </flux:menu.item>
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
                <flux:table.column>{{ __('common.name') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
            @foreach($committee_moderators as $moderator)
                <flux:table.row>
                    <flux:table.cell>
                        @php
                            $jpegPhoto = $moderator->jpegPhoto[0] ?? null;
                            if ($jpegPhoto) {
                                $jpegPhoto = 'data:image/jpeg;base64,' . $jpegPhoto;
                            }
                        @endphp
                        <flux:avatar
                            src="{{ $jpegPhoto }}"
                            name="{{ $moderator->cn[0] }}"
                        />
                    </flux:table.cell>
                    <flux:table.cell>
                        @if($isAdmin)
                            <flux:link
                                wire:navigate
                                :href="route('profile', ['realm' => $realm_uid, 'username' => $moderator->uid[0]])"
                            >
                                {{ $moderator->cn[0] }}
                            </flux:link>
                        @else
                            {{ $moderator->cn[0] }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end items-center gap-2">
                            @if($isModerator)
                                <flux:dropdown>
                                    <flux:button size="sm" icon="ellipsis-vertical" />
                                    <flux:menu>
                                        <flux:menu.item
                                            variant="danger"
                                            icon="user-minus"
                                            wire:click="deletePrepare({{ Js::from($moderator->uid[0]) }})"
                                        >
                                            {{ __('common.remove_moderator') }}
                                        </flux:menu.item>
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
        @else
            <flux:callout variant="warning" icon="circle-alert" heading="{{ __('committees.no_mods_found') }}" />
        @endif

    <div class="block h-[1px]"></div>

    <form wire:submit="deleteCommit">
        <flux:modal name="delete" class="md:w-lg">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg" class="modal-header">{{ __('committees.delete_mod_title', ['name' => $deleteModeratorName]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('committees.delete_mod_warning', ['name' => $deleteModeratorName, 'username' => $deleteModeratorUsername]) }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:button wire:click="close()" icon="ban">{{ __('common.cancel') }}</flux:button>
                    <flux:button variant="primary" type="submit" icon="trash-2">{{ __('common.delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </form>
    </div>
</div>
