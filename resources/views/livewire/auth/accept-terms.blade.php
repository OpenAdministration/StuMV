<x-auth-card>
    <flux:card class="p-0 w-full bg-zinc-50 dark:bg-zinc-800 max-w-[40rem]! mx-auto border-1 shadow-sm divide-y divide-zinc-200 dark:divide-zinc-700">
        <div class="px-6 py-8">
            <x-auth-logo :branding="$branding" />
        </div>

        <div class="p-6 space-y-4">
            <flux:heading size="xl" level="1">{{ __('terms.title') }}</flux:heading>
            <flux:text>{{ __($updated ? 'terms.updated_notice' : 'terms.required_notice') }}</flux:text>
            <x-terms-content :content="$content" class="max-h-96 overflow-y-auto rounded-md border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-4" />
        </div>

        <form wire:submit="accept" class="p-6 space-y-6">
            <flux:field variant="inline">
                <flux:checkbox wire:model="accepted" />
                <flux:label>{{ __('terms.accept_label') }}</flux:label>
                <flux:error name="accepted" />
            </flux:field>

            <div class="flex flex-wrap gap-3 items-center justify-end">
                <flux:button icon="log-out" :href="route('realm.logout.confirm', ['realm' => $realm_uid])">{{ __('auth.log_out_button') }}</flux:button>
                <flux:button variant="primary" icon="check" type="submit">{{ __('terms.accept') }}</flux:button>
            </div>
        </form>
    </flux:card>
</x-auth-card>
