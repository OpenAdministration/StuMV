<?php

namespace App\Ldap\Traits;

use LogicException;

/**
 * Implements Illuminate\Contracts\Routing\UrlRoutable for LdapRecord models.
 */
trait RoutableEntry
{
    public function getRouteKey(): mixed
    {
        return $this->getFirstAttribute($this->getRouteKeyName());
    }

    public function resolveRouteBinding($value, $field = null): ?static
    {
        return static::query()->where($field ?? $this->getRouteKeyName(), '=', $value)->first();
    }

    public function resolveChildRouteBinding($childType, $value, $field): never
    {
        throw new LogicException(static::class.' does not support scoped child bindings.');
    }
}
