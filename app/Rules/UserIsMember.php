<?php

namespace App\Rules;

use App\Ldap\Community;
use App\Ldap\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class UserIsMember implements ValidationRule
{
    private readonly Community $community;

    public function __construct(string $community_name)
    {
        $this->community = Community::findOrFailByUid($community_name);
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string):PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // scoped to this realm's People branch, so a same-named account elsewhere never counts
        $isMember = User::query()->in($this->community->peopleDn())->where('uid', '=', $value)->exists();

        if (! $isMember) {
            $fail('realms.user_is_no_member');
        }
    }
}
