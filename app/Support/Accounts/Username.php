<?php

namespace App\Support\Accounts;

/** Rules for new usernames, strict enough for services like Samba, Mattermost and Unix accounts. */
final class Username
{
    public const array RULES = ['required', 'string', 'min:3', 'max:20', 'regex:/^[a-z](?:[a-z0-9]|[._-](?=[a-z0-9]))*\z/'];

    public const array MESSAGES = ['regex' => 'validation.username'];
}
