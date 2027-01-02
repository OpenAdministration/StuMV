@props(['content'])

@if($content !== null)
    <flux:field variant="inline">
        <flux:checkbox wire:model="terms_accepted" />
        <flux:label>
            {!! str_replace(':terms', '<button type="button" class="underline font-medium" x-on:click.prevent="$flux.modal(\'terms\').show()">'.e(__('terms.title')).'</button>', e(__('terms.register_label'))) !!}
        </flux:label>
        <flux:error name="terms_accepted" />
    </flux:field>

    <flux:modal name="terms" class="md:w-2xl">
        <div class="space-y-6">
            <flux:heading size="lg" class="modal-header">{{ __('terms.title') }}</flux:heading>
            <x-terms-content :content="$content" />
        </div>
    </flux:modal>
@endif
