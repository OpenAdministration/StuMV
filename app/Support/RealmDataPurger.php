<?php

namespace App\Support;

use App\Ldap\Group;
use App\Models\ActivityLog;
use App\Models\CommitteeWelcomeMessage;
use App\Models\GroupMembership;
use App\Models\PassportClient;
use App\Models\ProfilePicture;
use App\Models\Realm;
use App\Models\RealmBranding;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\AuthCode;
use Laravel\Passport\DeviceCode;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token as PassportToken;

/**
 * Deletes every DB row (and file) of a realm; Community::delete() only covers
 * LDAP. Deleting the realm row cascades to every table with a realm FK, this
 * class handles the rest.
 */
class RealmDataPurger
{
    public static function purge(string $uid): void
    {
        DB::transaction(function () use ($uid): void {
            CommitteeWelcomeMessage::where('realm', $uid)->delete();

            // group_dn encodes the realm, there is no realm column
            GroupMembership::where('group_dn', 'like', Like::endsWith(','.Group::dnRoot($uid)))->delete();

            // with a retention period the entries expire on their own
            if (config('activity_log.retention_days') === null) {
                ActivityLog::where('realm', $uid)->delete();
            }

            // the oauth_* tables and sessions have no FKs to clients or users
            $clientIds = PassportClient::where('community_uid', $uid)->pluck('id');
            $userIds = User::where('realm', $uid)->pluck('id');

            $tokenIds = PassportToken::whereIn('client_id', $clientIds)->orWhereIn('user_id', $userIds)->pluck('id');
            RefreshToken::whereIn('access_token_id', $tokenIds)->delete();
            PassportToken::whereIn('id', $tokenIds)->delete();
            AuthCode::whereIn('client_id', $clientIds)->orWhereIn('user_id', $userIds)->delete();
            DeviceCode::whereIn('client_id', $clientIds)->orWhereIn('user_id', $userIds)->delete();
            DB::table(config('session.table', 'sessions'))->whereIn('user_id', $userIds)->delete();

            $files = ProfilePicture::where('realm', $uid)->pluck('file_id')
                ->map(fn (string $id): string => 'avatars/'.$id.'.webp')
                ->all();
            if ($branding = RealmBranding::forRealm($uid)) {
                foreach (['logo_id', 'background_id'] as $column) {
                    if ($branding->{$column}) {
                        $files[] = 'realm-branding/'.$branding->{$column};
                    }
                }
            }

            Realm::whereKey($uid)->delete();

            // files go only once the surrounding transaction has committed
            DB::afterCommit(fn () => Storage::disk('public')->delete($files));
        });
    }
}
