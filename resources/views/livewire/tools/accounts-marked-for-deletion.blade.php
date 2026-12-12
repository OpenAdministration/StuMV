<div class="max-w-7xl mx-auto w-full">
    <div class="mb-8 space-y-4">
        <flux:heading size="xl">{{ __('tools.marked_for_deletion_headline') }}</flux:heading>
        <flux:text class="text-base">{{ __('tools.marked_for_deletion_explanation') }}</flux:text>
    </div>

    @if(! $configured)
        <flux:callout variant="secondary" icon="info" class="mb-8" :heading="__('tools.marked_for_deletion_not_configured')" />
    @endif

    @if($marks->isEmpty())
        <flux:callout variant="secondary" icon="user-check" :heading="__('tools.no_accounts_marked_for_deletion')" />
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('common.name') }}</flux:table.column>
                <flux:table.column>{{ __('realms.username') }}</flux:table.column>
                <flux:table.column>{{ __('common.email') }}</flux:table.column>
                <flux:table.column>{{ __('tools.marked_for_deletion_notified') }}</flux:table.column>
                <flux:table.column>{{ __('tools.marked_for_deletion_delete_after') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach($marks as $mark)
                    <flux:table.row wire:key="mark-{{ $mark->id }}">
                        <flux:table.cell>
                            @php($name = $names[$mark->username] ?? $mark->username)
                            @if($isAdmin)
                                <flux:link wire:navigate :href="route('profile.account', ['realm' => $uid, 'username' => $mark->username])">{{ $name }}</flux:link>
                            @else
                                {{ $name }}
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $mark->username }}</flux:table.cell>
                        <flux:table.cell>{{ $mark->email }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $mark->notified_at->translatedFormat('d.m.Y') }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $mark->delete_after->translatedFormat('d.m.Y') }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</div>
