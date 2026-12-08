<flux:navbar class="flex h-[4rem] min-w-0 shrink-0 items-center gap-x-4 border-b border-zinc-200 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 px-4 sm:gap-x-6 sm:px-6 lg:px-8 z-10 print:hidden">
    <flux:sidebar.toggle class="lg:hidden" icon="menu" />
    <div class="md:flex min-w-0 flex-1">
        @php
            $currentRealm = request()->route('realm');
        @endphp
        {{-- Unmatched URLs and the unnamed fallback route have no trail. --}}
        @if(Route::current()?->getName())
            @php
                // generate() (not render()) so error pages can append their status code.
                try {
                    $breadcrumbs = Breadcrumbs::generate();
                } catch (\Diglactic\Breadcrumbs\Exceptions\InvalidBreadcrumbException) {
                    $breadcrumbs = collect();
                }
                if ($errorCode ?? null) {
                    $breadcrumbs->push((object) ['title' => (string) $errorCode, 'url' => null]);
                }
            @endphp
            @if($breadcrumbs->isNotEmpty())
                {{ view(config('breadcrumbs.view'), ['breadcrumbs' => $breadcrumbs]) }}
            @endif
        @endif
    </div>

    <div class="ml-auto flex justify-end items-center gap-2">
        @if($currentRealm && auth()->user()->can('admin', $currentRealm))
            @php
                $showMailmanSync = config('services.mailman.api_url') && ! $currentRealm->isAdminRealm();
            @endphp
            {{-- x-data: the header is outside any Livewire/Alpine root, so x-on:click wouldn't bind. --}}
            <flux:dropdown x-data align="end">
                <flux:button variant="ghost" class="gap-1! px-2!" :title="__('sync.menu_title')">
                    <flux:icon.refresh-cw class="size-5" />
                    <flux:icon.chevron-down class="size-4" />
                </flux:button>
                <flux:menu>
                    <flux:menu.item icon="list-tree" x-on:click="$dispatch('open-ldap-sync-preview')">
                        {{ __('sync.menu_ldap') }}
                    </flux:menu.item>
                    @if($showMailmanSync)
                        <flux:menu.item icon="mail" x-on:click="$flux.modal('sync-mailman-confirm').show()">
                            {{ __('sync.menu_mailman') }}
                        </flux:menu.item>
                    @endif
                </flux:menu>
            </flux:dropdown>
            {{-- absolute: keeps the modal-only components out of the flex gap. --}}
            <div class="absolute">
                @if($showMailmanSync)
                    <livewire:sync-mailman :uid="$currentRealm->getShortCode()" />
                @endif
                <livewire:sync-ldap :uid="$currentRealm->getShortCode()" />
            </div>
        @endif

        @php
            $realmTermsUrl = \App\Support\TermsOfUse::publicUrl($currentRealm);
            $hasImprint = config('app.imprint_url') !== '';
            $hasPrivacy = config('app.privacy_url') !== '';
        @endphp
        <flux:dropdown align="end">
            <flux:button variant="ghost" class="gap-1! px-2!" :title="__('common.info_menu')" :aria-label="__('common.info_menu')">
                <flux:icon.info class="size-5" />
                <flux:icon.chevron-down class="size-4" />
            </flux:button>
            <flux:menu>
                <x-info />
                <flux:menu.item icon="notebook-text" :href="route('documentation')" target="_blank" rel="noopener noreferrer">
                    {{ __('common.footer_documentation') }}
                </flux:menu.item>
                @if($hasImprint || $realmTermsUrl || $hasPrivacy)
                    <flux:menu.separator />
                @endif
                @if($hasImprint)
                    <flux:menu.item icon="badge-info" :href="route('imprint')" target="_blank" rel="noopener noreferrer">
                        {{ __('common.footer_imprint') }}
                    </flux:menu.item>
                @endif
                @if($realmTermsUrl)
                    <flux:menu.item icon="section" :href="$realmTermsUrl" target="_blank" rel="noopener noreferrer">
                        {{ __('common.footer_terms') }}
                    </flux:menu.item>
                @endif
                @if($hasPrivacy)
                    <flux:menu.item icon="hat-glasses" :href="route('privacy')" target="_blank" rel="noopener noreferrer">
                        {{ __('common.footer_privacy') }}
                    </flux:menu.item>
                @endif
            </flux:menu>
        </flux:dropdown>

        <flux:dropdown align="end">
            @php
                $jpegPhoto = \App\Ldap\User::findOrFailByUsername(auth()->user()->username)->getFirstAttribute('jpegPhoto');
                if ($jpegPhoto) {
                    $jpegPhoto = 'data:image/jpeg;base64,' . $jpegPhoto;
                }
            @endphp
            <flux:profile
                :chevron="false"
                size="xl"
                avatar="{{ $jpegPhoto }}"
                avatar:name="{{ auth()->user()->full_name }}"
                title="{{ auth()->user()->full_name }}"
            />
            <flux:navmenu class="max-w-[20rem]">
                <flux:navmenu.item
                    icon="circle-user"
                    wire:navigate
                    :href="route('profile', ['realm' => auth()->user()->realm, 'username' => auth()->user()->username])"
                >
                    <div class="flex flex-col items-start">
                        <span class="font-bold">{{ auth()->user()->full_name }}</span>
                        <span class="text-xs opacity-70">{{ auth()->user()->email }}</span>
                    </div>
                </flux:navmenu.item>
                <flux:navmenu.separator />
                <form method="POST" action="{{ $currentRealm ? route('realm.logout', $currentRealm) : route('logout') }}">
                    @csrf
                    <flux:navmenu.item
                        :href="$currentRealm ? route('realm.logout', $currentRealm) : route('logout')"
                        x-on:click.prevent="$el.closest('form').submit()"
                        icon="log-out"
                    >
                        {{ __('auth.log_out') }}
                    </flux:navmenu.item>
                </form>
            </flux:navmenu>
        </flux:dropdown>
        {{-- Outside the dropdown: it would otherwise close together with the menu. --}}
        <x-info-modal />
    </div>
</flux:navbar>