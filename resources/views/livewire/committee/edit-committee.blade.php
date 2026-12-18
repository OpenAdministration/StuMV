<div class="max-w-7xl mx-auto w-full">
    <x-livewire-form class="w-full space-y-8">
        <div>
            <flux:heading size="xl" class="mb-4">{{  __('committees.edit_headline', ['name' => $description]) }}</flux:heading>
            <flux:text class="text-base">{{  __('committees.edit_explanation', ['name' => $description]) }}</flux:text>
        </div>

        <flux:field>
            <flux:label>{{ __('committees.full_name_label') }}</flux:label>
            <flux:input wire:model="description" />
        </flux:field>

        <flux:fieldset>
            <legend class="flex items-center gap-4">
                {{ __('committees.welcome_message_label') }}
                <flux:switch wire:model="welcome_enabled" class="ml-auto" :title="__('committees.welcome_message_enabled')" :aria-label="__('committees.welcome_message_enabled')" />
            </legend>

            <div class="p-4 flex flex-col gap-4">
                <flux:text>{{ __('committees.welcome_message_explanation') }}</flux:text>
                <flux:editor wire:model="welcome_message" toolbar="bold italic underline | bullet ordered | link" :aria-label="__('committees.welcome_message_label')" />
                <flux:error name="welcome_message" class="mt-0!" />
            </div>
        </flux:fieldset>

        <x-slot:abort_route>
            {{ route('committees.list', ['realm' => $realm_uid]) }}
        </x-slot:abort_route>
    </x-livewire-form>
</div>
