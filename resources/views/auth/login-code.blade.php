<x-guest-layout :branding="$branding">
    <x-auth-card>
        {{-- submit="auto" plus Enter would send the one-time code twice --}}
        <form method="POST" action="{{ route('realm.login.code', $realm) }}" class="w-full flex" x-data="{ sent: false }" x-on:submit="sent ? $event.preventDefault() : sent = true">
            @csrf
            <flux:card class="p-0 w-full bg-zinc-50 dark:bg-zinc-800 max-w-[28rem]! mx-auto border-1 shadow-sm divide-y divide-zinc-200 dark:divide-zinc-700">
                <div class="p-6">
                    <x-auth-logo :branding="$branding" />
                </div>

                <div class="p-6 flex flex-col space-y-4">
                    <flux:otp
                        name="code"
                        length="6"
                        submit="auto"
                        autocomplete="one-time-code"
                        :label="__('auth.two_factor_code')"
                        class="w-full! [&>*]:flex-1! [&>*]:w-auto!"
                        x-init="$nextTick(() => $el.querySelector('input')?.focus())"
                    />

                    <flux:button variant="primary" icon="log-in" type="submit">{{ __('auth.log_in') }}</flux:button>
                </div>
            </flux:card>
        </form>
    </x-auth-card>
</x-guest-layout>
