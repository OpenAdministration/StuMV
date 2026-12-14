<?php

use Illuminate\Support\Facades\Blade;

test('click handler arguments cannot break out of their string literal', function (): void {
    $html = Blade::render('<x-person.sort-direction :field="$field" direction="asc" />', ['field' => "x');alert(1);//"]);

    expect($html)->toContain('wire:click="sortBy(&#039;x');alert(1);\/\/&#039;)"')
        ->not->toContain("sortBy('x')");
});
