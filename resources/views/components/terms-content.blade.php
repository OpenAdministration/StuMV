@props(['content'])

<div {{ $attributes->class('rich-text') }}>
    {!! $content !!}
</div>
