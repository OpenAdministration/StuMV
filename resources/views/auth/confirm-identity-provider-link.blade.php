<x-guest-layout :branding="$branding">
    <x-auth-card>
        <form method="POST" action="{{ route('identity-provider.link.credentials', ['realm' => $realm, 'provider' => $provider->id]) }}" class="w-full flex">
            @csrf
            <flux:card class="p-0 w-full bg-zinc-50 dark:bg-zinc-800 max-w-[28rem]! mx-auto border-1 shadow-sm divide-y divide-zinc-200 dark:divide-zinc-700">
                <div class="px-6 py-8">
                    <x-auth-logo :branding="$branding" />
                </div>

                <div class="p-6 space-y-4">
                    <flux:heading size="xl">{{ __('identity_providers.link_credentials_title') }}</flux:heading>

                    <flux:text>{{ __('identity_providers.link_credentials_text', ['provider' => $provider->name]) }}</flux:text>

                    <flux:field>
                        <flux:label>{{ __('common.password') }}</flux:label>
                        <flux:input type="password" name="password" required autofocus />
                        <flux:error name="password" />
                    </flux:field>

                    <flux:otp
                        name="code"
                        length="6"
                        autocomplete="one-time-code"
                        :label="__('auth.two_factor_code')"
                        class="w-full! [&>*]:flex-1! [&>*]:w-auto!"
                    />
                    <flux:error name="code" />
                </div>

                <div class="p-6 flex flex-col gap-2">
                    <flux:button variant="primary" icon="link" type="submit">{{ __('identity_providers.link_credentials_submit') }}</flux:button>
                    <flux:button icon="ban" href="{{ route('realm.login', $realm) }}">{{ __('common.cancel') }}</flux:button>
                </div>
            </flux:card>
        </form>
    </x-auth-card>
</x-guest-layout>
