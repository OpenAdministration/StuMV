<div>
    <x-livewire-form class="max-w-7xl mx-auto w-full space-y-8">
        <div>
            <flux:heading size="xl" class="mb-4">{{ __('committees.welcome_message_heading', ['name' => $committeeName]) }}</flux:heading>
            <flux:text class="text-base">{{ __('committees.welcome_message_explanation') }}</flux:text>
        </div>

        <flux:switch wire:model="enabled" :label="__('committees.welcome_message_enabled')" align="left" />

        <flux:field>
            <flux:label>{{ __('committees.welcome_message_label') }}</flux:label>
            <flux:editor wire:model="message" toolbar="bold italic underline | bullet ordered | link" />
            <flux:error name="message" />
        </flux:field>

        <x-slot:abort_route>
            {{ route('committees.roles', ['realm' => $realm_uid, 'ou' => $ou]) }}
        </x-slot:abort_route>
    </x-livewire-form>
</div>
