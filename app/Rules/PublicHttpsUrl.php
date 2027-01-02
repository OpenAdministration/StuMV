<?php

namespace App\Rules;

use App\Support\Http\OutboundUrlGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class PublicHttpsUrl implements ValidationRule
{
    /**
     * @param  Closure(string):PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! OutboundUrlGuard::isAllowed($value)) {
            $fail(__('validation.public_https_url'));
        }
    }
}
