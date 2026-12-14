<x-guest-layout :branding="$branding" :title="__('terms.title')">
    <x-auth-card>
        <flux:card @class([
            'p-0 w-full bg-zinc-50 dark:bg-zinc-800 mx-auto border-1 shadow-sm divide-y divide-zinc-200 dark:divide-zinc-700',
            'max-w-[48rem]!' => count($headings) < 2,
            'max-w-[64rem]!' => count($headings) >= 2,
        ])>
            <div class="px-6 py-8">
                <x-auth-logo :branding="$branding" />
            </div>

            <div class="p-6">
                <div class="pb-3 mb-6 flex flex-wrap items-end justify-between gap-x-4 gap-y-2 border-b border-zinc-200 dark:border-zinc-700">
                    <flux:heading size="xl" level="1" class="leading-tight!">{{ __('terms.title') }}</flux:heading>
                    <flux:badge size="sm">{{ __('terms.published_at', ['date' => $publishedAt->isoFormat('L')]) }}</flux:badge>
                </div>

                <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_16rem] lg:gap-10">
                    <x-terms-content :content="$content" class="min-w-0 [&_:is(h2,h3)]:scroll-mt-6" />

                    @if(count($headings) >= 2)
                        <nav class="hidden lg:block" aria-labelledby="terms-toc" data-toc>
                            <div x-data="tableOfContents" class="sticky top-6 h-[min(100%,calc(100dvh-3rem))] overflow-y-auto overscroll-contain border-l border-zinc-200 dark:border-zinc-700 pl-5 space-y-3">
                                <flux:heading id="terms-toc" size="lg">{{ __('terms.contents') }}</flux:heading>
                                <ul class="space-y-2 text-base leading-snug">
                                    @foreach($headings as $heading)
                                        <li>
                                            <flux:link variant="subtle" href="#{{ $heading['id'] }}" @class([
                                                'relative block! aria-[current]:text-[var(--color-accent-content)]! aria-[current]:before:absolute aria-[current]:before:-left-5 aria-[current]:before:inset-y-0 aria-[current]:before:w-0.5 aria-[current]:before:bg-[var(--color-accent-content)]',
                                                'pl-4' => $heading['level'] === 3,
                                            ])>{{ $heading['text'] }}</flux:link>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </nav>
                    @endif
                </div>
            </div>
        </flux:card>
    </x-auth-card>
</x-guest-layout>
