<?php

namespace App\Livewire\Concerns;

/** Lowercases email and username as they are typed (Mailman compares lowercase only). */
trait LowercasesIdentifiers
{
    // Trait hooks run before the component's own updatedEmail()/updatedUsername().
    public function updatedLowercasesIdentifiers(string $property): void
    {
        if (in_array($property, ['email', 'username'], true) && property_exists($this, $property) && is_string($this->{$property})) {
            $this->{$property} = mb_strtolower($this->{$property});
        }
    }
}
