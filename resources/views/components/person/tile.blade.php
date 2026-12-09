@props([
    'name',
    'photo' => null,
    'href' => null,
    'status' => null,
    'muted' => false,
])

{{-- A person as a card: photo on top, name below; $menu is an optional actions dropdown. --}}
<div {{ $attributes->class([
    'relative flex flex-col gap-3 p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 shadow-xs',
    'opacity-60' => $muted,
]) }}>
    <flux:avatar
        :badge="$status !== null"
        :badge:color="$status"
        :src="$photo"
        :name="$name"
        class="w-full! h-auto! aspect-square text-3xl! [--avatar-radius:var(--radius-md)] after:rounded-md!"
    />
    @isset($menu)
        <div class="absolute top-5 right-5">
            {{ $menu }}
        </div>
    @endisset
    <div class="text-center font-medium text-zinc-800 dark:text-white hyphens-none">
        @if($href)
            <flux:link wire:navigate :href="$href">{{ $name }}</flux:link>
        @else
            {{ $name }}
        @endif
    </div>
</div>
