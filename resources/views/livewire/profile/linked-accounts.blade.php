<x-profile-layout :realm="$realm_uid" :username="$currentUsername" :name="$givenName.' '.$sn">
    <div class="max-w-7xl mx-auto space-y-6">
        <flux:text class="text-base">{{ __('profile.linked_accounts_explanation') }}</flux:text>

        @if(count($links) > 0)
            <flux:table>
                <flux:table.columns>
                    <flux:table.column sortable :sorted="$sortField === 'provider_name'" :direction="$sortDirection" wire:click="sortBy('provider_name')">{{ __('profile.linked_accounts_provider') }}</flux:table.column>
                    <flux:table.column sortable :sorted="$sortField === 'created_at'" :direction="$sortDirection" wire:click="sortBy('created_at')">{{ __('profile.linked_accounts_since') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                @foreach($links as $link)
                    <flux:table.row wire:key="link-{{ $link->id }}">
                        <flux:table.cell>
                            <div class="flex flex-col gap-2">
                                <div>{{ $link->provider_name }}</div>
                                <div class="max-w-md truncate text-xs text-zinc-500" title="{{ $link->external_sub }}">{{ $link->external_sub }}</div>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <span wire:ignore x-data="localDateTime('{{ $link->created_at->toIso8601String() }}')">{{ $link->created_at->format('Y-m-d H:i') }} UTC</span>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex justify-end items-center gap-2">
                                <flux:button size="sm" variant="danger" icon="trash-2" wire:click="unlinkPrepare({{ $link->id }})">
                                    {{ __('profile.unlink_account') }}
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
                </flux:table.rows>
            </flux:table>
        @else
            <flux:callout variant="warning" icon="circle-alert" heading="{{ __('profile.no_linked_accounts_found') }}" />
        @endif
    </div>

    <form wire:submit="unlinkCommit">
        <flux:modal name="unlink" class="md:w-lg">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg" class="modal-header">{{ __('profile.unlink_account_confirm_title', ['provider' => $unlinkName]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('profile.unlink_account_confirm_warning', ['provider' => $unlinkName]) }}</flux:text>
                </div>
                <div class="flex justify-end gap-4">
                    <flux:button wire:click="closeUnlink" icon="ban">{{ __('common.cancel') }}</flux:button>
                    <flux:button variant="danger" type="submit" icon="trash-2">{{ __('profile.unlink_account') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </form>
</x-profile-layout>
