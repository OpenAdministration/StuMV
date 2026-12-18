<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Sent to new members of the committee's own roles (not those of sub-committees).
 *
 * @property int $id
 * @property string $realm
 * @property string $committee_dn
 * @property bool $enabled
 * @property string $message
 */
#[Fillable(['realm', 'committee_dn', 'enabled', 'message'])]
#[Table(name: 'committee_welcome_messages')]
class CommitteeWelcomeMessage extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    public static function forCommittee(string $committeeDn): ?self
    {
        return static::where('committee_dn', $committeeDn)->first();
    }

    /** Removes the messages of a committee and its sub-committees. */
    public static function deleteWithin(string $committeeDn): void
    {
        static::where('committee_dn', $committeeDn)
            ->orWhere('committee_dn', 'like', Like::endsWith(','.$committeeDn))
            ->delete();
    }
}
