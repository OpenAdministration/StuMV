<?php

namespace App\Console\Commands;

use App\Ldap\Community;
use App\Ldap\User as LdapUser;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

#[Description("Fixes App\Models\User.uid (the cached LDAP entryUUID) when it no longer matches the user's real LDAP entry")]
#[Signature('app:sync-user-guids
        {community? : The short name of the realm to restrict this to}
        {--dry-run}')]
class SyncUserGuids extends Command
{
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->comment('Running in --dry-run mode - no database writes will be made.');
        }

        $query = User::query()->whereNotNull('realm');

        if ($this->argument('community') !== null) {
            $query->where('realm', $this->argument('community'));
        }

        $checked = 0;
        $fixed = 0;
        $unknownRealm = 0;
        $noLdapEntry = 0;
        $communities = [];

        foreach ($query->orderBy('realm')->orderBy('username')->get() as $user) {
            $checked++;

            $community = $user->realm === null ? null : ($communities[$user->realm] ??= Community::findByUid($user->realm));

            if (! $community) {
                $this->warn("  ! {$user->realm}/{$user->username}: unknown realm");
                $unknownRealm++;

                continue;
            }

            $ldapUser = LdapUser::query()->in($community->peopleDn())->where('uid', '=', $user->username)->first();

            if (! $ldapUser) {
                $this->warn("  ! {$user->realm}/{$user->username}: no matching LDAP entry");
                $noLdapEntry++;

                continue;
            }

            $currentGuid = $ldapUser->getConvertedGuid();

            if ($currentGuid === $user->uid) {
                continue;
            }

            $this->comment("  |-> {$user->realm}/{$user->username}: {$user->uid} -> {$currentGuid}");
            $fixed++;

            if ($dryRun) {
                continue;
            }

            try {
                // savepoint: a failed update must not abort an enclosing Postgres transaction
                DB::transaction(fn () => $user->forceFill(['uid' => $currentGuid])->save());
            } catch (QueryException $exception) {
                $this->warn("  ! {$user->realm}/{$user->username}: could not update uid - {$exception->getMessage()}");
            }
        }

        $this->newLine();
        $this->comment("Checked: $checked, fixed: $fixed, unknown realm: $unknownRealm, no LDAP entry: $noLdapEntry");

        return self::SUCCESS;
    }
}
