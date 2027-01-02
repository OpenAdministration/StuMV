<?php

namespace App\Livewire\Concerns;

/**
 * Table sorting restricted to a whitelist of columns, since sortField and
 * sortDirection are client-controlled (URL and component payload).
 */
trait SortsColumns
{
    /** @return non-empty-list<string> sortable columns, the first one is the fallback */
    abstract protected function sortableColumns(): array;

    public function sortBy(string $field): void
    {
        if (! in_array($field, $this->sortableColumns(), true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDescending() ? 'asc' : 'desc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    protected function sortColumn(): string
    {
        $columns = $this->sortableColumns();

        return in_array($this->sortField, $columns, true) ? $this->sortField : $columns[0];
    }

    protected function sortDescending(): bool
    {
        return $this->sortDirection === 'desc';
    }

    /** @return 'asc'|'desc' */
    protected function sortOrder(): string
    {
        return $this->sortDescending() ? 'desc' : 'asc';
    }
}
