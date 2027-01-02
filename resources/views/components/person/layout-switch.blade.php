@props(['persist', 'size' => 'sm'])

{{-- Tiles/list switch bound to the component's $layout, remembered in the browser. --}}
<div x-data="persistedToggle('layout', '{{ $persist }}', 'tiles')">
    <flux:radio.group wire:model.live="layout" variant="segmented" :size="$size">
        <flux:radio value="tiles" icon="layout-grid" :title="__('common.layout_tiles')" :aria-label="__('common.layout_tiles')" />
        <flux:radio value="table" icon="list" :title="__('common.layout_list')" :aria-label="__('common.layout_list')" />
    </flux:radio.group>
</div>
