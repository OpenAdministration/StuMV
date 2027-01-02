<x-auth-card>
    <flux:card class="p-0 w-full bg-zinc-50 dark:bg-zinc-800 max-w-[28rem]! mx-auto border-1 shadow-sm divide-y divide-zinc-200 dark:divide-zinc-700">
        <div class="px-6 py-8">
            <x-auth-logo :branding="$branding" />
        </div>

        <div class="p-6 space-y-4">
            <flux:heading size="xl">{{ __('profile.two_factor.set_up_title') }}</flux:heading>
            @if($enrollmentStep === 1)
                <flux:text>{{ $requiredNotice }}</flux:text>
                <flux:text>{{ __('profile.two_factor.scan_instructions') }}</flux:text>
                @if($qrCode !== null)
                    <div class="w-48 mx-auto bg-white p-3 rounded-lg border border-zinc-200 dark:border-transparent [&_svg]:w-full [&_svg]:h-auto">{!! $qrCode !!}</div>
                    <flux:text>{{ __('profile.two_factor.manual_entry') }}</flux:text>
                    <x-two-factor-secret :secret="$secret" />
                @endif
                <x-two-factor-app-hint />
            @else
                <flux:text>{{ __('profile.two_factor.confirm_instructions') }}</flux:text>
            @endif
        </div>

        @if($enrollmentStep === 1)
            <div class="p-6 flex flex-wrap gap-3 items-center justify-between">
                <flux:button icon="log-out" :href="route('realm.logout.confirm', ['realm' => $realm_uid])">{{ __('auth.log_out_button') }}</flux:button>
                <flux:button variant="primary" icon:trailing="arrow-right" wire:click="$set('enrollmentStep', 2)">{{ __('common.next') }}</flux:button>
            </div>
        @else
            <form wire:submit="confirmEnrollment" class="p-6 space-y-6">
                <flux:field>
                    <flux:label>{{ __('profile.two_factor.current_password') }}</flux:label>
                    <flux:input type="password" wire:model="password" autocomplete="current-password" />
                    <flux:error name="password" />
                </flux:field>

                <flux:otp wire:model="code" length="6" autocomplete="one-time-code" :label="__('auth.two_factor_code')" class="w-full! [&>*]:flex-1! [&>*]:w-auto!" />

                <div class="flex flex-wrap gap-3 items-center justify-between">
                    <flux:button icon="arrow-left" wire:click="$set('enrollmentStep', 1)">{{ __('common.back') }}</flux:button>
                    <flux:button variant="primary" icon="shield-check" type="submit">{{ __('profile.two_factor.activate') }}</flux:button>
                </div>
            </form>
        @endif
    </flux:card>
</x-auth-card>
