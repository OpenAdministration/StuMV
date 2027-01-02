<div class="max-w-7xl mx-auto w-full flex-col space-y-8">
    <div class="sm:flex sm:items-center">
        <div class="sm:flex-auto">
            <flux:heading size="xl" class="mb-4">{{ __('groups.roles_add_headline', ['name' => $group_cn]) }}</flux:heading>
            <flux:text class="text-base">{{  __('groups.roles_add_explanation', ['name' => $group_cn]) }}</flux:text>
        </div>
    </div>
    <x-livewire-form class="space-y-8">
        <flux:field>
            <flux:label>{{ __('groups.field_committee') }}</flux:label>
            <flux:select
                variant="listbox"
                searchable
                wire:model.live="selected_committee_dn"
            >
                @foreach($committees as $committee)
                    <flux:select.option value="{{ $committee->getDn() }}">{{ $committee->getFirstAttribute('description') }} ({{ $committee->getFirstAttribute('ou') }})</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="selected_committee_dn" />
        </flux:field>

        <div class="grid gap-8 md:gap-4 md:grid-cols-[20rem_minmax(0,1fr)]">
            <flux:field>
                <flux:label>{{ __('groups.field_scope') }}</flux:label>
                <flux:select variant="listbox" wire:model.live="scope">
                    <flux:select.option value="selected">{{ __('groups.scope_selected') }}</flux:select.option>
                    <flux:select.option value="all">{{ __('groups.scope_all') }}</flux:select.option>
                    <flux:select.option value="recursive">{{ __('groups.scope_recursive') }}</flux:select.option>
                </flux:select>
                <flux:error name="scope" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('groups.field_roles') }}</flux:label>
                <flux:pillbox
                    multiple
                    searchable
                    wire:model="selected_role_dns"
                    wire:key="roles-{{ $roleFieldKey }}-{{ $scope }}"
                    :disabled="empty($selected_committee_dn) || $scope !== 'selected'"
                >
                    @foreach($roles as $role)
                        <flux:pillbox.option value="{{ $role->getDn() }}">{{ $role->getFirstAttribute('description') }} ({{ $role->getFirstAttribute('cn') }})</flux:pillbox.option>
                    @endforeach
                </flux:pillbox>
                <flux:error name="selected_role_dns" />
            </flux:field>
        </div>
    </x-livewire-form>
</div>
