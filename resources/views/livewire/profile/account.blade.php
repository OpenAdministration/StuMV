<x-profile-layout :realm="$realm_uid" :username="$currentUsername" :name="$givenName.' '.$sn">
    <div class="max-w-7xl mx-auto space-y-6">
        <flux:card class="flex flex-col sm:flex-row sm:items-center gap-4 sm:gap-6">
            <flux:heading size="lg" class="flex-1">{{ __('profile.change_password_title') }}</flux:heading>
            <flux:modal.trigger name="change-password">
                <flux:button variant="primary" icon="rotate-ccw-key">{{ __('profile.change_password_title') }}</flux:button>
            </flux:modal.trigger>
        </flux:card>

        <livewire:profile.two-factor :realm="$community" :username="$currentUsername" />

        @if($canToggleActive)
            <flux:card class="flex flex-col sm:flex-row sm:items-center gap-4 sm:gap-6">
                <div class="flex-1">
                    <flux:heading size="lg">{{ __('profile.user_is_active') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('profile.user_is_active_description') }}</flux:text>
                </div>
                <flux:switch wire:model.live="userIsActive" :aria-label="__('profile.user_is_active')" />
            </flux:card>
        @endif

        @if($canToggleActive && $hasMailingLists && ! $userIsActive)
            <flux:card class="flex flex-col sm:flex-row sm:items-center gap-4 sm:gap-6">
                <div class="flex-1">
                    <flux:heading size="lg">{{ __('profile.keep_on_lists_when_locked') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('profile.keep_on_lists_when_locked_description') }}</flux:text>
                </div>
                <flux:switch wire:model.live="keepOnListsWhenLocked" :aria-label="__('profile.keep_on_lists_when_locked')" />
            </flux:card>
        @endif

        @if($canToggleActive && $inactiveCleanup)
            <flux:card class="flex flex-col sm:flex-row sm:items-center gap-4 sm:gap-6">
                <div class="flex-1">
                    <flux:heading size="lg">{{ __('profile.keep_when_inactive') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('profile.keep_when_inactive_description') }}</flux:text>
                </div>
                <flux:switch wire:model.live="keepWhenInactive" :aria-label="__('profile.keep_when_inactive')" />
            </flux:card>
        @endif

        @if($canDelete)
            <flux:card class="flex flex-col sm:flex-row sm:items-center gap-4 sm:gap-6">
                <div class="flex-1">
                    <flux:heading size="lg">{{ __('profile.delete_account') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('profile.delete_account_description') }}</flux:text>
                </div>
                <flux:modal.trigger name="delete-account">
                    <flux:button variant="danger" icon="trash-2">{{ __('profile.delete_account') }}</flux:button>
                </flux:modal.trigger>
            </flux:card>
        @endif
    </div>

    <form wire:submit="changePassword">
        <flux:modal name="change-password" class="md:w-lg">
            <div class="space-y-6">
                <flux:heading size="lg" class="modal-header">{{ __('profile.change_password_title') }}</flux:heading>
                @if($confirmsCurrentPassword)
                    <flux:field>
                        <flux:label>{{ __('profile.current_password') }}</flux:label>
                        <flux:description>{{ __('profile.current_password_unknown') }}</flux:description>
                        <flux:input type="password" wire:model="current_password" autocomplete="current-password" />
                        <flux:error name="current_password" />
                    </flux:field>
                    @if($confirmsCurrentCode)
                        <flux:otp wire:model="current_code" length="6" autocomplete="one-time-code" :label="__('auth.two_factor_code')" />
                    @endif
                @endif
                <flux:field>
                    <flux:label>{{ __('common.password') }}</flux:label>
                    <flux:description>{{ __('user.help.password') }}</flux:description>
                    <flux:input type="password" wire:model="password" autocomplete="new-password" />
                    <flux:error name="password" />
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('profile.password_confirm_label') }}</flux:label>
                    <flux:input type="password" wire:model="password_confirmation" autocomplete="new-password" />
                    <flux:error name="password_confirmation" />
                </flux:field>
                <div class="flex justify-end gap-4">
                    <flux:modal.close>
                        <flux:button icon="ban">{{ __('common.cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit" icon="save">{{ __('common.save') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </form>

    @if($canDelete)
        <form wire:submit="deleteAccount">
            <flux:modal name="delete-account" class="md:w-lg">
                <div class="space-y-6">
                    <div>
                        <flux:heading size="lg" class="modal-header">{{ __('profile.delete_account_confirm_title') }}</flux:heading>
                        <flux:text class="mt-2">{{ __('profile.delete_account_confirm_warning') }}</flux:text>
                    </div>
                    <flux:input
                        wire:model="deleteConfirmation"
                        :label="__('profile.delete_account_confirmation_label', ['username' => $currentUsername])"
                        autocomplete="off"
                    />
                    <div class="flex justify-end gap-4">
                        <flux:modal.close>
                            <flux:button icon="ban">{{ __('common.cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button variant="danger" type="submit" icon="trash-2">{{ __('profile.delete_account') }}</flux:button>
                    </div>
                </div>
            </flux:modal>
        </form>
    @endif
</x-profile-layout>
