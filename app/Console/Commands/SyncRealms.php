<?php

namespace App\Console\Commands;

use App\Ldap\Community;
use App\Models\Realm;
use App\Support\RealmDataPurger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Creates the DB anchor of every community in LDAP; --prune deletes the data of realms no longer in LDAP')]
#[Signature('app:sync-realms {--prune : Delete realms (and all their data) that no longer exist in LDAP}')]
class SyncRealms extends Command
{
    public function handle(): int
    {
        $ldapUids = Community::query()->get()->map(fn (Community $community): string => $community->getShortCode());
        if ($ldapUids->isEmpty()) {
            $this->error('No realms found in LDAP.');

            return self::FAILURE;
        }
        $ldapUids->each(Realm::ensure(...));
        $this->info("{$ldapUids->count()} realms in LDAP.");

        $orphans = Realm::query()->pluck('uid')
            ->reject(fn (string $uid): bool => $ldapUids->contains(fn (string $ldapUid): bool => strcasecmp($ldapUid, $uid) === 0));
        if ($orphans->isEmpty()) {
            return self::SUCCESS;
        }

        $this->warn('Not in LDAP: '.$orphans->implode(', '));
        if (! $this->option('prune')) {
            return self::SUCCESS;
        }

        if (! $this->confirm('Delete all data of these realms?')) {
            return self::FAILURE;
        }

        $orphans->each(RealmDataPurger::purge(...));
        $this->info("Deleted {$orphans->count()} realms.");

        return self::SUCCESS;
    }
}
