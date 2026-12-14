@props([
    'name',
    'photo' => null,
    'href' => null,
    'status' => null,
    'muted' => false,
])

{{-- A person as a card: photo left, name top right; $menu is an optional actions dropdown, $details an optional line below the name. --}}
<div {{ $attributes->class([
    'flex gap-3 p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 shadow-xs',
    'opacity-60' => $muted,
]) }}>
    <flux:avatar
        size="xl"
        :badge="$status !== null"
        :badge:color="$status"
        :src="$photo"
        :name="$name"
        class="shrink-0 [--avatar-radius:var(--radius-lg)]! after:rounded-lg!"
    />
    <div class="flex items-start justify-between gap-2 min-w-0 flex-1">
        <div class="flex flex-col gap-1 min-w-0">
            <div class="font-medium text-zinc-800 dark:text-white break-words">
                @if($href)
                    <flux:link wire:navigate :href="$href">{{ $name }}</flux:link>
                @else
                    {{ $name }}
                @endif
            </div>
            @isset($details)
                <div class="text-sm text-zinc-500 dark:text-zinc-400 tabular-nums">
                    {{ $details }}
                </div>
            @endisset
        </div>
        @isset($menu)
            <div class="shrink-0">
                {{ $menu }}
            </div>
        @endisset
    </div>
</div>
