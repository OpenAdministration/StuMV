<?php

use Illuminate\Support\Facades\Schema;

// entries may outlive their realm
const TABLES_WITHOUT_REALM_FK = ['activity_logs'];

test('every realm column references the realms table', function (): void {
    $missing = [];
    foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
        if (in_array($table, TABLES_WITHOUT_REALM_FK, true)) {
            continue;
        }
        $columns = array_intersect(Schema::getColumnListing($table), ['realm', 'community_uid']);
        foreach ($columns as $column) {
            $hasFk = collect(Schema::getForeignKeys($table))
                ->contains(fn (array $fk): bool => $fk['columns'] === [$column] && $fk['foreign_table'] === 'realms');
            if (! $hasFk) {
                $missing[] = "$table.$column";
            }
        }
    }

    expect($missing)->toBe([]);
});
