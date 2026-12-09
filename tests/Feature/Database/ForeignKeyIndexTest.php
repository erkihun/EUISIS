<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

/*
 * PostgreSQL creates no index for a foreign key, so an unindexed relation
 * column makes every "rows of this parent" list and every parent delete a
 * sequential scan. Index each new foreign key in its own migration
 * ($table->index('parent_id')). Actor columns (created_by, approved_by, ...)
 * are exempt: written on every row, almost never filtered.
 * See 2026_12_07_900000_index_unindexed_foreign_keys.
 */
it('indexes every foreign key except actor columns', function (): void {
    $missing = [];
    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        $leading = array_map(fn (array $index): array => $index['columns'], Schema::getIndexes($table));
        foreach (Schema::getForeignKeys($table) as $fk) {
            $columns = $fk['columns'];
            if (count($columns) === 1 && preg_match('/_by(_id|_user_id)?$/', $columns[0])) {
                continue;
            }
            foreach ($leading as $index) {
                if (array_slice($index, 0, count($columns)) === $columns) {
                    continue 2;
                }
            }
            $missing[] = $table.'.'.implode(',', $columns);
        }
    }

    expect($missing)->toBe([]);
});
