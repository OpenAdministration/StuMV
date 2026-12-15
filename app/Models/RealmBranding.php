<?php

namespace App\Models;

use App\Models\Concerns\RecordsActions;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'realm',
    'logo_id',
    'background_id',
    'login_notice_enabled',
    'login_notice',
])]
#[Table(name: 'realm_branding')]
class RealmBranding extends Model
{
    use RecordsActions;

    protected function casts(): array
    {
        return [
            'login_notice_enabled' => 'boolean',
        ];
    }

    public static function forRealm(?string $realmUid): ?self
    {
        if (! $realmUid) {
            return null;
        }

        return static::where('realm', $realmUid)->first();
    }

    /**
     * Sanitized notice HTML for the login page, or null when disabled or empty.
     */
    public function loginNoticeHtml(): ?string
    {
        if (! $this->login_notice_enabled) {
            return null;
        }

        $html = self::sanitizeNotice($this->login_notice);

        return trim(strip_tags($html)) === '' ? null : $html;
    }

    public static function sanitizeNotice(?string $html): string
    {
        return RichText::sanitize($html);
    }

    protected function activityLogName(): string
    {
        return 'realm_branding';
    }
}
