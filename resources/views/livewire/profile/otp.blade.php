<x-profile-layout :realm="$realm_uid" :username="$currentUsername" :name="$givenName.' '.$sn">
    <div class="max-w-7xl mx-auto space-y-6">
        @if($mustEnroll && $secret === null)
            <flux:callout variant="warning" icon="triangle-alert" heading="{{ __('profile.two_factor.required_notice') }}" />
        @endif

        <div class="flex flex-col sm:flex-row gap-6">
            <div class="flex-1 space-y-4">
                <flux:text class="text-base">{{ __('profile.two_factor.explanation') }}</flux:text>
                <div>
                    @if($enabled)
                        <flux:badge color="green" icon="shield-check">{{ __('profile.two_factor.status_enabled') }}</flux:badge>
                    @else
                        <flux:badge color="zinc" icon="shield-off">{{ __('profile.two_factor.status_disabled') }}</flux:badge>
                    @endif
                </div>
            </div>
            <div>
                @if($isSelf)
                    @if(! $enabled && $secret === null)
                        <flux:button variant="primary" icon="shield-plus" wire:click="startEnrollment">{{ __('profile.two_factor.set_up') }}</flux:button>
                    @elseif($enabled && $mode !== \App\Enums\TwoFactorMode::Required)
                        <flux:modal.trigger name="disable-two-factor">
                            <flux:button variant="danger" icon="shield-off">{{ __('profile.two_factor.disable') }}</flux:button>
                        </flux:modal.trigger>
                    @endif
                @elseif($enabled)
                    <flux:modal.trigger name="reset-two-factor">
                        <flux:button variant="danger" icon="shield-off">{{ __('profile.two_factor.reset') }}</flux:button>
                    </flux:modal.trigger>
                @endif
            </div>
        </div>

        @if($secret !== null)
            <flux:card class="space-y-6">
                <flux:heading size="lg">{{ __('profile.two_factor.set_up') }}</flux:heading>
                <div class="flex flex-col md:flex-row gap-6">
                    <div class="shrink-0 w-56 [&_svg]:w-full [&_svg]:h-auto">{!! $qrCode !!}</div>
                    <div class="space-y-4">
                        <flux:text>{{ __('profile.two_factor.scan_instructions') }}</flux:text>
                        <flux:text>{{ __('profile.two_factor.manual_entry') }}</flux:text>
                        <code class="block font-mono text-sm break-all select-all">{{ $secret }}</code>
                    </div>
                </div>

                <form wire:submit="confirmEnrollment" class="space-y-6">
                    <flux:field>
                        <flux:label>{{ __('auth.two_factor_code') }}</flux:label>
                        <flux:input wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" />
                        <flux:error name="code" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('profile.two_factor.current_password') }}</flux:label>
                        <flux:input type="password" wire:model="password" autocomplete="current-password" />
                        <flux:error name="password" />
                    </flux:field>

                    <div class="flex items-center justify-end gap-x-3">
                        <flux:button wire:click="cancelEnrollment">{{ __('common.cancel') }}</flux:button>
                        <flux:button variant="primary" icon="shield-check" type="submit">{{ __('profile.two_factor.activate') }}</flux:button>
                    </div>
                </form>
            </flux:card>
        @endif
    </div>

    @if($isSelf && $enabled)
        <form wire:submit="disable">
            <flux:modal name="disable-two-factor">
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
                    <flux:field>
                        <flux:label>{{ __('auth.two_factor_code') }}</flux:label>
                        <flux:input wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" />
                        <flux:error name="code" />
                    </flux:field>
                    <div class="flex justify-end gap-4">
                        <flux:modal.close>
                            <flux:button>{{ __('common.cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button variant="danger" type="submit">{{ __('profile.two_factor.disable') }}</flux:button>
                    </div>
                </div>
            </flux:modal>
        </form>
    @endif

    @if(! $isSelf && $enabled)
        <form wire:submit="resetForPerson">
            <flux:modal name="reset-two-factor">
                <div class="space-y-6">
                    <div>
                        <flux:heading size="lg" class="modal-header">{{ __('profile.two_factor.reset') }}</flux:heading>
                        <flux:text class="mt-2">{{ __('profile.two_factor.reset_warning') }}</flux:text>
                    </div>
                    <div class="flex justify-end gap-4">
                        <flux:modal.close>
                            <flux:button>{{ __('common.cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button variant="danger" type="submit">{{ __('profile.two_factor.reset') }}</flux:button>
                    </div>
                </div>
            </flux:modal>
        </form>
    @endif
</x-profile-layout>
