<div class="space-y-6">
    <flux:card class="flex flex-col sm:flex-row sm:items-center gap-4 sm:gap-6">
        <div class="flex-1">
            <div class="flex flex-wrap items-center gap-3">
                <flux:heading size="lg">{{ __('profile.two_factor.title') }}</flux:heading>
                @if($enabled)
                    <flux:badge size="sm" color="green" icon="shield-check">{{ __('profile.two_factor.status_enabled') }}</flux:badge>
                @else
                    <flux:badge size="sm" color="zinc" icon="shield-off">{{ __('profile.two_factor.status_disabled') }}</flux:badge>
                @endif
            </div>
            <flux:text class="mt-2">{{ __('profile.two_factor.explanation') }}</flux:text>
        </div>
        @if($isSelf)
            @if(! $enabled)
                <flux:button variant="primary" icon="shield-plus" wire:click="startEnrollment">{{ __('profile.two_factor.set_up') }}</flux:button>
            @elseif(! $mandatory)
                <flux:modal.trigger name="disable-two-factor">
                    <flux:button variant="danger" icon="shield-off">{{ __('profile.two_factor.disable') }}</flux:button>
                </flux:modal.trigger>
            @endif
        @elseif($enabled)
            <flux:modal.trigger name="reset-two-factor">
                <flux:button variant="danger" icon="shield-off">{{ __('profile.two_factor.reset') }}</flux:button>
            </flux:modal.trigger>
        @endif
    </flux:card>

    @if($isSelf && ! $enabled)
        <form wire:submit="confirmEnrollment">
            <flux:modal name="set-up-two-factor" class="md:w-2xl" wire:close="cancelEnrollment">
                <div class="space-y-6">
                    <flux:heading size="lg" class="modal-header">{{ __('profile.two_factor.set_up') }}</flux:heading>
                    @if($enrollmentStep === 1)
                        @if($secret !== null)
                            <div class="flex flex-col sm:flex-row gap-6">
                                <div class="shrink-0 w-48 mx-auto sm:mx-0 bg-white p-3 rounded-lg border border-zinc-200 dark:border-transparent [&_svg]:w-full [&_svg]:h-auto">{!! $qrCode !!}</div>
                                <div class="space-y-4">
                                    <flux:text>{{ __('profile.two_factor.scan_instructions') }}</flux:text>
                                    <flux:text>{{ __('profile.two_factor.manual_entry') }}</flux:text>
                                    <x-two-factor-secret :secret="$secret" />
                                </div>
                            </div>
                            <x-two-factor-app-hint />
                        @endif
                        <div class="flex justify-between gap-4">
                            <flux:modal.close>
                                <flux:button icon="ban">{{ __('common.cancel') }}</flux:button>
                            </flux:modal.close>
                            <flux:button variant="primary" icon:trailing="arrow-right" wire:click="$set('enrollmentStep', 2)">{{ __('common.next') }}</flux:button>
                        </div>
                    @else
                        <flux:text>{{ __('profile.two_factor.confirm_instructions') }}</flux:text>
                        <flux:field>
                            <flux:label>{{ __('profile.two_factor.current_password') }}</flux:label>
                            <flux:input type="password" wire:model="password" autocomplete="current-password" />
                            <flux:error name="password" />
                        </flux:field>
                        <flux:otp wire:model="code" length="6" autocomplete="one-time-code" :label="__('auth.two_factor_code')" />
                        <div class="flex justify-between gap-4">
                            <flux:button icon="arrow-left" wire:click="$set('enrollmentStep', 1)">{{ __('common.back') }}</flux:button>
                            <flux:button variant="primary" type="submit" icon="shield-check">{{ __('profile.two_factor.activate') }}</flux:button>
                        </div>
                    @endif
                </div>
            </flux:modal>
        </form>
    @endif

    @if($isSelf && $enabled)
        <form wire:submit="disable">
            <flux:modal name="disable-two-factor" class="md:w-lg">
                <div class="space-y-6">
                    <div>
                        <flux:heading size="lg" class="modal-header">{{ __('profile.two_factor.disable') }}</flux:heading>
                        <flux:text class="mt-2">{{ __('profile.two_factor.disable_warning') }}</flux:text>
                    </div>
                    <flux:field>
                        <flux:label>{{ __('profile.two_factor.current_password') }}</flux:label>
                        <flux:input type="password" wire:model="password" autocomplete="current-password" />
                        <flux:error name="password" />
                    </flux:field>
                    <flux:otp wire:model="code" length="6" submit="auto" autocomplete="one-time-code" :label="__('auth.two_factor_code')" />
                    <div class="flex justify-end gap-4">
                        <flux:modal.close>
                            <flux:button icon="ban">{{ __('common.cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button variant="danger" type="submit" icon="shield-off">{{ __('profile.two_factor.disable') }}</flux:button>
                    </div>
                </div>
            </flux:modal>
        </form>
    @endif

    @if(! $isSelf && $enabled)
        <form wire:submit="resetForPerson">
            <flux:modal name="reset-two-factor" class="md:w-lg">
                <div class="space-y-6">
                    <div>
                        <flux:heading size="lg" class="modal-header">{{ __('profile.two_factor.reset') }}</flux:heading>
                        <flux:text class="mt-2">{{ __('profile.two_factor.reset_warning') }}</flux:text>
                    </div>
                    <div class="flex justify-end gap-4">
                        <flux:modal.close>
                            <flux:button icon="ban">{{ __('common.cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button variant="danger" type="submit" icon="shield-off">{{ __('profile.two_factor.reset') }}</flux:button>
                    </div>
                </div>
            </flux:modal>
        </form>
    @endif
</div>
