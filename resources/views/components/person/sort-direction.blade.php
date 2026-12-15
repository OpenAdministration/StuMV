@props(['field', 'direction', 'size' => 'sm'])

<flux:button
    :size="$size"
    :icon="$direction === 'asc' ? 'arrow-up-narrow-wide' : 'arrow-down-wide-narrow'"
    wire:click="sortBy({{ Js::from($field) }})"
    :title="__($direction === 'asc' ? 'common.sort_asc' : 'common.sort_desc')"
    :aria-label="__($direction === 'asc' ? 'common.sort_asc' : 'common.sort_desc')"
/>
