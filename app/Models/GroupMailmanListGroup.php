<?php

namespace App\Models;

use App\Support\Mailman\MailmanListSyncStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One group assigned to a Mailman list in one role (member or moderator).
 */
#[Fillable([
    'group_mailman_list_id',
    'role',
    'group_dn',
])]
class GroupMailmanListGroup extends Model
{
    /** @var list<'member'|'moderator'> */
    public const array ROLES = ['member', 'moderator'];

    protected static function booted(): void
    {
        $forget = function (GroupMailmanListGroup $group): void {
            if ($group->mailmanList) {
                MailmanListSyncStatus::forget($group->mailmanList);
            }
        };
        static::saved($forget);
        static::deleted($forget);
    }

    /** @return BelongsTo<GroupMailmanList, $this> */
    public function mailmanList(): BelongsTo
    {
        return $this->belongsTo(GroupMailmanList::class, 'group_mailman_list_id');
    }
}
