<x-guest-layout :branding="$branding">
    <x-auth-card>
        @php($hasIdentityProviders = $identityProviders->isNotEmpty())

        <!-- Session Status -->
        @if(session('status'))
            <div @class(['w-full max-w-[28rem]!', 'md:max-w-[52rem]!' => $hasIdentityProviders])>
                <x-auth-session-status :status="session('status')" />
            </div>
        @endif

        <form method="POST" action="{{ route('realm.login', $realm) }}" class="w-full flex">
            @csrf
                <flux:card class="p-0 w-full bg-zinc-50 dark:bg-zinc-800 max-w-[28rem]! {{ $hasIdentityProviders ? 'md:max-w-[52rem]!' : '' }} mx-auto border-1 shadow-sm divide-y divide-zinc-200 dark:divide-zinc-700">
                <div class="px-6 py-8">
                    <x-auth-logo :branding="$branding" />
                </div>

                <div @class(['grid', 'md:grid-cols-2' => $hasIdentityProviders])>
                    <div @class(['p-6 flex flex-col space-y-4', 'max-md:pb-4' => $hasIdentityProviders])>
                        @if($loginNotice = $branding?->loginNoticeHtml())
                            <flux:callout icon="info" color="sky">
                                <flux:callout.text class="space-y-2 [&_a]:underline [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:pl-5 [&_ol]:pl-5">
                                    {!! $loginNotice !!}
                                </flux:callout.text>
                            </flux:callout>
                        @endif

                        <flux:field>
                            <flux:label>{{ __('auth.username_or_mail') }}</flux:label>
                            <flux:input type="text" name="uid" id="uid" :value="old('uid')" required autofocus />
                            <flux:error name="uid" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('common.password') }}</flux:label>
                            <flux:input type="password" name="password" id="password" required />
                            <flux:error name="password" />
                        </flux:field>

                        <flux:otp
                            name="code"
                            length="6"
                            autocomplete="one-time-code"
                            :label="__('auth.two_factor_code')"
                            :badge="$twoFactorRequiredForAll ? null : __('common.optional')"
                            class="w-full! [&>*]:flex-1! [&>*]:w-auto!"
                        />

                        <flux:button variant="primary" icon="log-in" type="submit">{{ __('auth.log_in') }}</flux:button>
                    </div>

                    @if($hasIdentityProviders)
                        <div class="px-6 pb-6 md:pt-6 flex flex-col md:justify-center gap-4 md:border-l border-zinc-200 dark:border-zinc-700 md:bg-zinc-100 md:dark:bg-zinc-900/40">
                            <flux:separator text="{{ __('auth.or_log_in_with') }}" class="[&>span]:text-xs [&>span]:uppercase [&>span]:tracking-wider" />

                            <div class="flex flex-col gap-2">
                                @foreach($identityProviders as $identityProvider)
                                    <flux:button align="start" class="h-13! ps-2.5! pe-3! gap-3!" href="{{ route('identity-provider.redirect', ['realm' => $realm, 'provider' => $identityProvider->id]) }}">
                                        @if($identityProvider->logo_id)
                                            <span class="relative size-8 shrink-0 rounded-md overflow-hidden after:absolute after:inset-0 after:rounded-md after:inset-ring-[1px] after:inset-ring-black/7 dark:after:inset-ring-white/10">
                                                <img class="size-full object-contain" src="{{ asset('storage/identity-provider-logos/'.$identityProvider->logo_id) }}" alt="">
                                            </span>
                                        @else
                                            <flux:avatar size="sm" class="shrink-0"><flux:icon.landmark class="size-5 opacity-75" /></flux:avatar>
                                        @endif
                                        <span class="min-w-0 flex-1 truncate text-start">{{ $identityProvider->name }}</span>
                                        <flux:icon.chevron-right class="size-4 shrink-0 text-zinc-400" />
                                    </flux:button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <div class="p-6 grid {{ $realm->isAdminRealm() ? '' : 'sm:grid-cols-2 gap-2' }}">
                    <flux:button icon="key-round" wire:navigate href="{{ route('password.request', $realm) }}">{{ __('auth.forgot_password') }}</flux:button>
                    @unless($realm->isAdminRealm())
                        <flux:button icon="user-plus" wire:navigate href="{{ route('realm.register', $realm) }}">{{ __('auth.sign_up_prompt') }}</flux:button>
                    @endunless
                </div>
            </flux:card>
        </form>
    </x-auth-card>
</x-guest-layout>
