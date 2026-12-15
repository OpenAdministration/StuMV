<flux:field>
    <flux:label>{{ __('identity_providers.logo') }}</flux:label>
    <flux:description>{{ __('identity_providers.logo_description') }}</flux:description>
    @if($logoId)
        <div class="flex items-center gap-4">
            <img class="w-24 h-24 p-2 object-contain rounded-md border border-zinc-200 dark:border-zinc-700 bg-white" src="{{ asset('storage/identity-provider-logos/'.$logoId) }}" alt="{{ __('identity_providers.logo') }}">
            <flux:button variant="danger" icon="trash-2" wire:click="removeLogo" class="ml-auto">{{ __('identity_providers.remove_logo') }}</flux:button>
        </div>
    @else
        <flux:file-upload wire:model="logo" accept="image/*">
            <flux:file-upload.dropzone
                :heading="__('common.drop_file_here')"
                text="JPEG, PNG, WebP, SVG"
            />
        </flux:file-upload>
        <flux:error name="logo" />
    @endif
</flux:field>
