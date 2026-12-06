<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

function scheduledCommands(): array
{
    return collect(resolve(Schedule::class)->events())
        ->filter(fn (Event $event): bool => $event->filtersPass(app()))
        ->map(fn (Event $event): string => preg_replace("/^.*artisan'? /", '', (string) $event->command).' @ '.$event->expression)
        ->values()
        ->all();
}

test('the nightly jobs are scheduled, Mailman and pruning only when configured', function (): void {
    config(['services.mailman.api_url' => null, 'activity_log.retention_days' => null, 'activity_log.login_retention_days' => null]);

    expect(scheduledCommands())->toBe([
        'ldap:sync-roles @ 1 0 * * *',
        'ldap:sync-groups @ 15 0 * * *',
        'app:mark-inactive-accounts @ 0 3 * * *',
        'app:delete-marked-accounts @ 30 3 * * *',
    ]);

    config(['services.mailman.api_url' => 'http://mailman.test/3.1', 'activity_log.retention_days' => 365]);

    expect(scheduledCommands())->toContain('mailman:sync-lists @ 30 0 * * *')
        ->and(collect(scheduledCommands())->contains(fn (string $line): bool => str_starts_with($line, 'model:prune')))->toBeTrue();
});
