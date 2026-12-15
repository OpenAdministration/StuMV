<x-guest-layout :branding="$branding ?? null">
    <x-auth-card>
        <!-- Validation Errors -->
        @if(session('errors'))
            <div class="w-full max-w-[28rem]!">
                <x-auth-validation-errors :errors="$errors" />
            </div>
        @endif

        <flux:card class="p-0 w-full bg-zinc-50 dark:bg-zinc-800 max-w-[28rem]! mx-auto border-1 shadow-sm divide-y divide-zinc-200 dark:divide-zinc-700">
            <div class="px-6 py-8">
                <x-auth-logo :branding="$branding ?? null" />
            </div>

            <div class="p-6 space-y-4">
                <flux:heading size="xl">{{ __('auth.confirm_logout_title') }}</flux:heading>
                <p>
                    {{ __('auth.logout_confirmation', ['user' => $shown_username]) }}
                </p>
            </div>

            <div class="p-6">
                <form method="POST" action="{{ $action ?? ($realm ? route('realm.logout', ['realm' => $realm, 'redirect_uri' => $redirect_uri]) : route('logout', ['redirect_uri' => $redirect_uri])) }}">
                    @csrf
                    @foreach($fields ?? [] as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <div class="flex flex-wrap gap-3 items-center justify-end">
                        <flux:button icon="ban" href="/">{{ __('common.cancel') }}</flux:button>
                        <flux:button variant="primary" icon="log-out" type="submit">{{ __('auth.log_out_button') }}</flux:button>
                    </div>
                </form>
            </div>
        </flux:card>
    </x-auth-card>
</x-guest-layout>
