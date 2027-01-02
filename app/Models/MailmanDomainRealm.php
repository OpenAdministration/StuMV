<?php

namespace App\Models;

use App\Support\Mailman\MailmanClient;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * A Mailman domain a realm may create lists under.
 *
 * @property string $mail_host
 * @property string $realm
 */
#[Fillable(['mail_host', 'realm'])]
#[Table(name: 'mailman_domain_realms')]
class MailmanDomainRealm extends Model
{
    /**
     * @return array<int, string>
     */
    public static function allowedFor(string $realm): array
    {
        return static::where('realm', $realm)->orderBy('mail_host')->pluck('mail_host')->all();
    }

    public static function creationAllowedFor(string $realm): bool
    {
        return MailmanClient::listCreationEnabled() && static::where('realm', $realm)->exists();
    }
}
