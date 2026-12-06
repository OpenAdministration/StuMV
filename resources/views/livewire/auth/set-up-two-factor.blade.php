<x-auth-card>
    <flux:card class="p-0 w-full bg-zinc-50 dark:bg-zinc-800 max-w-[28rem]! mx-auto border-1 shadow-sm divide-y divide-zinc-200 dark:divide-zinc-700">
        <div class="p-6">
            <x-auth-logo :branding="$branding" />
        </div>

        <div class="p-6 space-y-4">
            <flux:heading size="xl">{{ __('profile.two_factor.set_up_title') }}</flux:heading>
            <flux:text>{{ $requiredNotice }}</flux:text>
            <flux:text>{{ __('profile.two_factor.scan_instructions') }}</flux:text>
            @if($qrCode !== null)
                <div class="w-48 mx-auto [&_svg]:w-full [&_svg]:h-auto">{!! $qrCode !!}</div>
                <flux:text>{{ __('profile.two_factor.manual_entry') }}</flux:text>
                <code class="block font-mono text-sm break-all select-all">{{ $secret }}</code>
            @endif
        </div>

        <form wire:submit="confirmEnrollment" class="p-6 space-y-6">
            <flux:field>
                <flux:label>{{ __('profile.two_factor.current_password') }}</flux:label>
                <flux:input type="password" wire:model="password" autocomplete="current-password" />
                <flux:error name="password" />
            </flux:field>

            <flux:otp wire:model="code" length="6" autocomplete="one-time-code" :label="__('auth.two_factor_code')" class="w-full! [&>*]:flex-1! [&>*]:w-auto!" />

            <div class="flex flex-wrap gap-3 items-center justify-end">
                <flux:button icon="log-out" :href="route('realm.logout.confirm', ['realm' => $realm_uid])">{{ __('auth.log_out_button') }}</flux:button>
                <flux:button variant="primary" icon="shield-check" type="submit">{{ __('profile.two_factor.activate') }}</flux:button>
            </div>
        </form>
    </flux:card>
</x-auth-card>
