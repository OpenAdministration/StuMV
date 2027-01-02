<div class="max-w-7xl mx-auto w-full flex-col">
    <div class="flex flex-col sm:flex-row gap-6 mb-8">
        <div class="flex-1 space-y-4">
            <flux:heading size="xl">{{ __('api_clients.headline') }}</flux:heading>
            <flux:text class="text-base">{{ __('api_clients.explanation') }}</flux:text>
        </div>
        <div>
            <flux:button
                variant="primary"
                icon="plus"
                wire:navigate
                :href="route('realms.api-clients.new', ['realm' => $uid])"
            >
                {{ __('api_clients.new') }}
            </flux:button>
        </div>
    </div>

    <flux:field class="mb-8">
        <flux:label>{{ __('api_clients.search') }}</flux:label>
        <flux:input icon="search" clearable wire:model.live="search" />
    </flux:field>

    <div>
        @if(count($clients) > 0)
            <flux:table>
                <flux:table.columns>
                    <flux:table.column sortable :sorted="$sortField === 'name'" :direction="$sortDirection" wire:click="sortBy('name')">{{ __('api_clients.name') }}</flux:table.column>
                    <flux:table.column>{{ __('api_clients.scopes') }}</flux:table.column>
                    <flux:table.column sortable :sorted="$sortField === 'revoked'" :direction="$sortDirection" wire:click="sortBy('revoked')">{{ __('api_clients.status') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                @foreach($clients as $client)
                    <flux:table.row>
                        <flux:table.cell>
                            <div class="font-medium">{{ $client->name }}</div>
                            <div class="text-xs text-zinc-500">{{ $client->id }}</div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex flex-wrap gap-1">
                                @foreach($client->scopes ?? [] as $scope)
                                    <flux:badge>{{ $scope }}</flux:badge>
                                @endforeach
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if($client->revoked)
                                <flux:badge color="red" variant="solid">{{ __('api_clients.status_revoked') }}</flux:badge>
                            @else
                                <flux:badge color="green" variant="solid">{{ __('api_clients.status_active') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex justify-end items-center gap-2">
                                <flux:dropdown>
                                    <flux:button size="sm" icon="ellipsis-vertical" />
                                    <flux:menu>
                                        @unless($client->revoked)
                                            <flux:menu.item
                                                icon="pencil"
                                                wire:navigate
                                                href="{{ route('realms.api-clients.edit', ['realm' => $uid, 'client' => $client->id]) }}"
                                            >
                                                {{ __('common.edit') }}
                                            </flux:menu.item>
                                            <flux:menu.item
                                                variant="danger"
                                                icon="ban"
                                                wire:click="revokePrepare({{ Js::from($client->id) }})"
                                            >
                                                {{ __('api_clients.revoke') }}
                                            </flux:menu.item>
                                        @else
                                            <flux:menu.item
                                                variant="danger"
                                                icon="trash-2"
                                                wire:click="deletePrepare({{ Js::from($client->id) }})"
                                            >
                                                {{ __('api_clients.delete') }}
                                            </flux:menu.item>
                                        @endunless
                                    </flux:menu>
                                </flux:dropdown>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
                </flux:table.rows>
            </flux:table>

            <div class="pagination">
                <flux:pagination :paginator="$clients" />
            </div>
        @else
            <flux:callout variant="warning" icon="circle-alert" heading="{{ __('api_clients.no_clients_found') }}" />
        @endif
    </div>

    <form wire:submit="revokeCommit">
        <flux:modal name="revoke" class="md:w-lg">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg" class="modal-header">{{ __('api_clients.revoke_title', ['name' => $revokeClientName]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('api_clients.revoke_warning', ['name' => $revokeClientName]) }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:button wire:click="close()" icon="ban">{{ __('common.cancel') }}</flux:button>
                    <flux:button variant="danger" type="submit" icon="shield-x">{{ __('api_clients.revoke') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </form>

    <form wire:submit="deleteCommit">
        <flux:modal name="delete" class="md:w-lg">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg" class="modal-header">{{ __('api_clients.delete_title', ['name' => $deleteClientName]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('api_clients.delete_warning', ['name' => $deleteClientName]) }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:button wire:click="closeDelete()" icon="ban">{{ __('common.cancel') }}</flux:button>
                    <flux:button variant="danger" type="submit" icon="trash-2">{{ __('api_clients.delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </form>
</div>
