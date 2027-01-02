<?php

namespace App\Console\Commands;

use App\Ldap\Community;
use App\Ldap\User as LdapUser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use LdapRecord\Models\Entry;

/**
 * One-off cleanup: Mailman lowercases every address, so mixed-case addresses
 * and usernames never match it. New accounts are lowercased on entry; this
 * fixes the ones created before.
 */
#[Description('Lowercases email addresses and usernames in LDAP and the database')]
#[Signature('app:lowercase-identifiers {--dry-run}')]
class LowercaseIdentifiers extends Command
{
    /** @var array<string, array<int, string>> */
    private const array COLUMNS = [
        'user' => ['username', 'email'],
        'role_user_relation' => ['username'],
        'user_additional_emails' => ['username', 'address'],
        'account_deletion_marks' => ['username', 'email'],
        'identity_provider_group_grants' => ['username'],
        'invitations' => ['email', 'invited_by_username'],
    ];

    private bool $dryRun;

    public function handle(): int
    {
        $this->dryRun = (bool) $this->option('dry-run');

        if ($this->dryRun) {
            $this->comment('Running in --dry-run mode - nothing will be written.');
        }

        $this->info('LDAP');

        foreach (Community::query()->get() as $community) {
            foreach (LdapUser::query()->in($community->peopleDn())->paginate() as $user) {
                $this->lowercaseMail($user);
                $this->lowercaseUid($user);
            }
        }

        $this->info('Database');
        DB::transaction(function (): void {
            foreach (self::COLUMNS as $table => $columns) {
                foreach ($columns as $column) {
                    $this->lowercaseColumn($table, $column);
                }
            }
        });

        if (! $this->dryRun) {
            $this->comment('Run mailman:sync-lists afterwards so the lists pick up the changed addresses.');
        }

        return self::SUCCESS;
    }

    private function lowercaseMail(LdapUser $user): void
    {
        $mails = array_values(array_filter((array) $user->getAttribute('mail'), is_string(...)));
        // order kept: the first value is the primary address
        $lowered = array_values(array_unique(array_map(mb_strtolower(...), $mails)));

        if ($lowered === $mails) {
            return;
        }

        $this->comment('  |-> '.$user->getDn().': mail '.implode(', ', $mails).' -> '.implode(', ', $lowered));

        if (! $this->dryRun) {
            $user->setAttribute('mail', $lowered);
            $user->save();
        }
    }

    private function lowercaseUid(LdapUser $user): void
    {
        $uid = (string) $user->getFirstAttribute('uid');
        $lowered = mb_strtolower($uid);

        if ($uid === $lowered) {
            return;
        }

        $oldDn = (string) $user->getDn();
        $this->comment("  |-> {$oldDn}: uid {$uid} -> {$lowered}");

        if ($this->dryRun) {
            return;
        }

        $user->rename($lowered);
        $newDn = (string) $user->getDn();

        // groups, roles, admins, moderators
        foreach (Entry::query()->where('uniqueMember', '=', $oldDn)->get() as $entry) {
            $members = array_map(
                fn (string $member): string => strcasecmp($member, $oldDn) === 0 ? $newDn : $member,
                $entry->getAttribute('uniqueMember') ?? [],
            );
            $entry->replaceAttribute('uniqueMember', $members);
            $entry->save();
        }
    }

    private function lowercaseColumn(string $table, string $column): void
    {
        // compared here, not in SQL: the unicode_ci collation treats both cases as equal
        $rows = DB::table($table)->whereNotNull($column)->pluck($column, 'id')
            ->filter(fn (string $value): bool => $value !== mb_strtolower($value));

        if ($rows->isEmpty()) {
            return;
        }

        $this->comment("  |-> {$table}.{$column}: {$rows->count()} row(s)");

        if ($this->dryRun) {
            return;
        }

        foreach ($rows as $id => $value) {
            DB::table($table)->where('id', $id)->update([$column => mb_strtolower($value)]);
        }
    }
}
