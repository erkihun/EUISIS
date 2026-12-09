<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Schema\PostgresBuilder;

/**
 * Drops all tables a batch at a time.
 *
 * The framework drops every table in one statement. PostgreSQL takes a lock
 * for each table, index, sequence and TOAST table that statement touches and
 * keeps them all until it ends. With more than five hundred tables that is
 * past what a default server holds (max_locks_per_transaction = 64), and
 * `migrate:fresh` stopped with "out of shared memory" before any test ran.
 * Each batch is its own statement, so its locks are released before the next.
 */
final class BatchedDropPostgresBuilder extends PostgresBuilder
{
    public const BATCH_SIZE = 40;

    public function dropAllTables(): void
    {
        $excluded = $this->connection->getConfig('dont_drop') ?? ['spatial_ref_sys'];
        $tables = [];

        foreach ($this->getTables($this->getCurrentSchemaListing()) as $table) {
            if (array_intersect([$table['name'], $table['schema_qualified_name']], $excluded) === []) {
                $tables[] = $table['schema_qualified_name'];
            }
        }

        foreach (array_chunk($tables, self::BATCH_SIZE) as $batch) {
            $this->connection->statement($this->grammar->compileDropAllTables($batch));
        }
    }
}
