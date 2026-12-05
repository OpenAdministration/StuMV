<x-guest-layout :branding="$branding">
    <x-auth-card>
        <form method="POST" action="{{ route('realm.login.code', ['realm' => $realm->getShortCode()]) }}" class="w-full flex">
            @csrf
            <flux:card class="p-0 w-full bg-zinc-50 dark:bg-zinc-800 max-w-[28rem]! mx-auto border-1 shadow-sm divide-y divide-zinc-200 dark:divide-zinc-700">
                <div class="p-6">
                    <x-auth-logo :branding="$branding" />
                </div>

                <div class="p-6 flex flex-col space-y-4">
                    <flux:field>
                        <flux:label>{{ __('auth.two_factor_code') }}</flux:label>
                        <flux:description>{{ __('auth.two_factor_code_help') }}</flux:description>
                        <flux:input name="code" id="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="6" required autofocus />
                        <flux:error name="code" />
                    </flux:field>

                    <flux:button variant="primary" icon="log-in" type="submit">{{ __('auth.log_in') }}</flux:button>
                </div>

                <div class="p-6 grid">
                    <flux:button href="{{ route('realm.login', ['realm' => $realm->getShortCode()]) }}">{{ __('common.cancel') }}</flux:button>
                </div>
            </flux:card>
        </form>
    </x-auth-card>
</x-guest-layout>
