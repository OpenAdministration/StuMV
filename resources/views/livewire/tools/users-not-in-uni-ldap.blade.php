<div class="max-w-7xl mx-auto w-full">
    <div class="space-y-4 mb-8">
        <flux:heading size="xl">{{ __('tools.users_not_in_uni_ldap_headline') }}</flux:heading>
        <flux:text class="text-base">{{  __('tools.users_not_in_uni_ldap_explanation') }}</flux:text>
    </div>
    <div class="space-y-6">
        <div>
            @if(!$comparisonCompleted)
                <flux:button
                    variant="primary"
                    icon="search"
                    wire:click="searchForUsersNotInUniLdap"
                >
                    {{ __('tools.start_search') }}
                </flux:button>
            @endif
        </div>
        <div>
            @if($comparisonCompleted && count($results) > 0)
                <flux:field class="mb-4">
                    <flux:label>{{ __('tools.search') }}</flux:label>
                    <flux:input icon="search" clearable wire:model.live="search" />
                </flux:field>
                <flux:fieldset>
                    <legend class="flex items-center">
                        {{ __('tools.matches') }} <flux:badge class="ml-auto">{{ count($filteredResults) }}</flux:badge>
                    </legend>
                    <div class="flex flex-col divide-y divide-zinc-200 dark:divide-zinc-700 px-4">
                        @foreach($filteredResults as $user)
                            <div class="flex items-center py-3">
                                <div class="flex-1 flex items-center gap-2">
                                    <flux:link
                                        wire:navigate
                                        href="{{ route('profile', ['realm' => $uid, 'username' => $user['uid']]) }}"
                                    >
                                        {{ $user['cn'] }}
                                    </flux:link>
                                    @if($user['has_active_role'] ?? false)
                                        <flux:tooltip :content="__('tools.has_active_role')">
                                            <flux:icon.circle-alert variant="mini" class="text-yellow-500 dark:text-yellow-400" />
                                        </flux:tooltip>
                                        <span class="sr-only">{{ __('tools.has_active_role') }}</span>
                                    @endif
                                </div>
                                @if($isAdmin)
                                    <div class="flex items-center gap-2">
                                        @unless($user['locked'])
                                            <flux:button
                                                size="sm"
                                                icon="lock"
                                                wire:click="confirmLockUser({{ Js::from($user['uid']) }})"
                                            >
                                                {{ __('tools.lock') }}
                                            </flux:button>
                                        @endunless
                                        <flux:button
                                            size="sm"
                                            variant="danger"
                                            icon="trash-2"
                                            wire:click="confirmDeleteUser({{ Js::from($user['uid']) }})"
                                        >
                                            {{ __('tools.delete') }}
                                        </flux:button>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </flux:fieldset>
            @elseif($comparisonCompleted && count($results) < 1)
                <flux:callout
                    variant="danger"
                    icon="circle-x"
                    heading="{{ __('tools.no_matches_found') }}"
                    class="mt-[.35rem]"
                />
            @endif
        </div>
    </div>
    <flux:modal name="confirm-lock-user" class="md:w-lg">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg" class="modal-header">{{ __('tools.lockUser') }}</flux:heading>
                <flux:text class="mt-2">{{ __('tools.lockUserText') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:button x-on:click="$flux.modal('confirm-lock-user').close()" icon="ban">{{ __('common.cancel') }}</flux:button>
                <flux:button variant="primary" icon="lock" wire:click="lockUser">{{ __('tools.lockUser') }}</flux:button>
            </div>
        </div>
    </flux:modal>
    <flux:modal name="confirm-delete-user" class="md:w-lg">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg" class="modal-header">{{ __('tools.deleteUser') }}</flux:heading>
                <flux:text class="mt-2">{{ __('tools.deleteUserText') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:button x-on:click="$flux.modal('confirm-delete-user').close()" icon="ban">{{ __('common.cancel') }}</flux:button>
                <flux:button variant="primary" wire:click="deleteUser" icon="trash-2">{{ __('tools.deleteUser') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
