<?php

namespace App\Enums;

/** Whether a realm's accounts may or must sign in with a one-time code. */
enum TwoFactorMode: string
{
    case Off = 'off';
    case Optional = 'optional';
    case RequiredForStaff = 'required_for_staff';
    case Required = 'required';

    public function label(): string
    {
        return __('realms.security.two_factor_mode_'.$this->value);
    }

    public function description(): string
    {
        return __('realms.security.two_factor_mode_'.$this->value.'_description');
    }
}
