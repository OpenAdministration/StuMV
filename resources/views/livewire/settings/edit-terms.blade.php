<div class="max-w-7xl mx-auto w-full">
    <div class="mb-8">
        <flux:heading size="xl" class="mb-4">{{ __('terms.title') }}</flux:heading>
        <flux:text class="text-base">{{ __('terms.settings.explanation') }}</flux:text>
    </div>

    <form wire:submit="save">
        <flux:fieldset>
            <legend class="flex items-center gap-4">
                {{ __('terms.title') }}
                <flux:switch wire:model.live="enabled" class="ml-auto" :title="__('terms.settings.enabled')" :aria-label="__('terms.settings.enabled')" />
            </legend>

            <div class="p-4 space-y-4">
                @if($latest)
                    <flux:text>{{ __('terms.settings.current_version', ['number' => $versionNumber, 'date' => $latest->created_at->isoFormat('L'), 'count' => $acceptances, 'total' => $members]) }}</flux:text>
                @endif

                <flux:editor wire:model="content" toolbar="heading | bold italic underline | bullet ordered | link" class="**:data-[slot=content]:max-h-80!" />
                <flux:error name="content" />

                <div class="flex flex-wrap items-center justify-end gap-4">
                    @if($latest)
                        <div class="mr-auto">
                            <flux:checkbox wire:model="new_version" :label="__('terms.settings.new_version')" />
                        </div>
                    @endif
                    <flux:button type="submit" variant="primary" icon="save">{{ __('common.save') }}</flux:button>
                </div>
            </div>
        </flux:fieldset>
    </form>
</div>
