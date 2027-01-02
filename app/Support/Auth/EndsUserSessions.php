<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token as PassportToken;

/** Signs an account out everywhere, connected services included, e.g. after its password or second factor changed. */
class EndsUserSessions
{
    public function end(User $user, bool $keepCurrent = false): void
    {
        // Other drivers keep sessions out of the table, so they would silently stay signed in
        if (config('session.driver') !== 'database') {
            Log::warning('Other sessions could not be ended: SESSION_DRIVER must be "database"', ['user_id' => $user->id]);
        }

        $sessionIds = DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($keepCurrent, fn ($query) => $query->where('id', '!=', session()->getId()))
            ->pluck('id');

        foreach ($sessionIds as $sessionId) {
            resolve('session')->getHandler()->destroy($sessionId);
        }

        resolve(OidcLogoutNotifier::class)->notify($user);
        $tokenIds = PassportToken::where('user_id', $user->getAuthIdentifier())->where('revoked', false)->pluck('id');
        PassportToken::whereIn('id', $tokenIds)->update(['revoked' => true]);
        RefreshToken::whereIn('access_token_id', $tokenIds)->update(['revoked' => true]);

        // "remember me" cookies would sign them straight back in
        $user->setRememberToken(Str::random(60));
        $user->save();
    }
}
