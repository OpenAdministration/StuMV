<?php

use Illuminate\Support\Facades\Blade;

test('click handler arguments cannot break out of their string literal', function (): void {
    $html = Blade::render('<x-person.sort-direction :field="$field" direction="asc" />', ['field' => "x');alert(1);//"]);

    preg_match('/wire:click="([^"]*)"/', $html, $match);

    // what the browser hands to Livewire once it has decoded the attribute
    expect(html_entity_decode($match[1] ?? '', ENT_QUOTES))->toBe("sortBy('x\\u0027);alert(1);\\/\\/')");
});
