@props(['secret'])

<div class="flex items-start gap-4" x-data="{ secret: @js(str_replace(' ', '', $secret)) }">
    <code class="flex-1 font-mono text-sm select-all">{{ $secret }}</code>
    <flux:button icon="clipboard-document" :title="__('profile.two_factor.copy_secret')" :aria-label="__('profile.two_factor.copy_secret')" x-on:click="navigator.clipboard.writeText(secret)" />
</div>
