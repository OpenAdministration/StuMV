<div class="max-w-7xl mx-auto w-full flex-col space-y-8" wire:init="loadAdmins">
    <div class="flex flex-col sm:flex-row gap-6">
        <div class="flex-1 space-y-4">
            <flux:heading size="xl">{{ __('realms.admins_headline') }}</flux:heading>
            <flux:text class="text-base">{{  __('realms.admins_explanation', ['operator' => config('app.operator_name')]) }}</flux:text>
            <flux:button
                size="sm"
                variant="primary"
                icon="mail"
                href="mailto:{{ config('app.help_contact_mail') }}"
            >
                {{ __('common.contact_us') }}
            </flux:button>
        </div>
        <div>
            @can('add_admin', $community)
                <flux:button
                    variant="primary"
                    icon="user-plus"
                    wire:navigate
                    :href="route('realms.admins.new', ['realm' => $community_name])"
                >
                    {{ __('realms.add_admin_button') }}
                </flux:button>
            @endcan
        </div>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-end gap-2">
        <flux:field class="sm:flex-1">
            <flux:label>{{ __('realms.search_admins') }}</flux:label>
            <flux:input icon="search" clearable wire:model.live="search" />
        </flux:field>
        <div class="flex items-center justify-end gap-2">
            @if($layout === 'tiles')
                <x-person.sort-direction :field="$sortField" :direction="$sortDirection" size="base" />
            @endif
            <x-person.layout-switch persist="realmAdmins.layout" size="base" />
        </div>
    </div>

    <div wire:loading.flex wire:target="loadAdmins" class="flex justify-center py-16">
        <flux:icon.loading />
    </div>

    <div wire:loading.remove wire:target="loadAdmins">
        @if(count($realm_admins) > 0)
            @if($layout === 'tiles')
                <div class="grid gap-4 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 mb-6">
                    @foreach($realm_admins as $realm_admin)
                        <x-person.tile
                            wire:key="tile-{{ $realm_admin->uid[0] }}"
                            :name="$realm_admin->cn[0]"
                            :photo="isset($realm_admin->jpegPhoto[0]) ? 'data:image/jpeg;base64,'.$realm_admin->jpegPhoto[0] : null"
                            :href="$isAdmin ? route('profile', ['realm' => $community_name, 'username' => $realm_admin->uid[0]]) : null"
                        >
                            @if($canRemoveAdmin)
                                <x-slot:menu>
                                    <flux:dropdown>
                                        <flux:button size="xs" icon="ellipsis-vertical" />
                                        <flux:menu>
                                            <flux:menu.item variant="danger" icon="user-minus" wire:click="deletePrepare({{ Js::from($realm_admin->uid[0]) }})">
                                                {{ __('common.delete') }}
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
                    <flux:table.column sortable :sorted="$sortField === 'cn'" :direction="$sortDirection" wire:click="sortBy('cn')">{{ __('common.name') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
            @foreach($realm_admins as $realm_admin)
                <flux:table.row>
                    <flux:table.cell>
                        @php
                            $jpegPhoto = $realm_admin->jpegPhoto[0] ?? null;
                            if ($jpegPhoto) {
                                $jpegPhoto = 'data:image/jpeg;base64,' . $jpegPhoto;
                            }
                        @endphp
                        <flux:avatar
                            src="{{ $jpegPhoto }}"
                            name="{{ $realm_admin->cn[0] }}"
                        />
                    </flux:table.cell>
                    <flux:table.cell>
                        @if($isAdmin)
                            <flux:link
                                wire:navigate
                                :href="route('profile', ['realm' => $community_name, 'username' => $realm_admin->uid[0]])"
                            >
                                {{ $realm_admin->cn[0] }}
                            </flux:link>
                        @else
                            {{ $realm_admin->cn[0] }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end items-center gap-2">
                            @if($canRemoveAdmin)
                                <flux:dropdown>
                                    <flux:button size="sm" icon="ellipsis-vertical" />
                                    <flux:menu>
                                        <flux:menu.item
                                            variant="danger"
                                            icon="user-minus"
                                            wire:click="deletePrepare({{ Js::from($realm_admin->uid[0]) }})"
                                        >
                                            {{ __('common.delete') }}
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

            <div class="pagination">
                <flux:pagination :paginator="$realm_admins" />
            </div>
        @else
            <flux:callout variant="warning" icon="circle-alert" heading="{{ __('realms.no_admins_found') }}" />
        @endif
    </div>

    <div class="block h-[1px]"></div>

    <form wire:submit="deleteCommit">
        <flux:modal name="delete" class="md:w-lg">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg" class="modal-header">{{ __('realms.delete_admin_title', ['name' => $deleteAdminName]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('realms.delete_admin_warning', ['name' => $deleteAdminName]) }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:button wire:click="close()" icon="ban">{{ __('common.cancel') }}</flux:button>
                    <flux:button variant="primary" type="submit" icon="trash-2">{{ __('common.delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </form>
</div>
