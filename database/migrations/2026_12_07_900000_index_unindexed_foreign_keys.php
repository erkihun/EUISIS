<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL (and SQLite) create no index for a foreign key. A scan on
 * 2026-12-07 found 589 relation columns (employee_id, organization_id,
 * grievance_id, ...) with no index leading on them, so every list filtered by
 * its parent, and every delete of a parent row (the FK check walks the child
 * table), was a sequential scan.
 *
 * This indexes every foreign key that no index leads with, except actor
 * columns (created_by, approved_by, ...): those are written on every row and
 * almost never filtered, so an index would only cost writes.
 * MySQL and MariaDB index foreign keys themselves, so nothing runs there.
 *
 * Built CONCURRENTLY on PostgreSQL so a live table keeps taking writes.
 * Tests/Feature/Database/ForeignKeyIndexTest.php keeps new tables honest.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::missing() as [$table, $columns]) {
            DB::statement(sprintf(
                'CREATE INDEX %s%s ON %s (%s)',
                $driver === 'pgsql' ? 'CONCURRENTLY IF NOT EXISTS ' : 'IF NOT EXISTS ',
                self::indexName($table, $columns),
                $table,
                implode(', ', $columns),
            ));
        }
    }

    public function down(): void
    {
        // Indexes only; leaving them in place is harmless.
    }

    public static function isActorColumn(string $column): bool
    {
        return (bool) preg_match('/_by(_id|_user_id)?$/', $column);
    }

    public static function indexName(string $table, array $columns): string
    {
        $name = $table.'_'.implode('_', $columns).'_fk_idx';

        return strlen($name) <= 63 ? $name : substr($name, 0, 50).'_'.substr(md5($name), 0, 8).'_fk';
    }

    /** @return list<array{0: string, 1: list<string>}> */
    public static function missing(): array
    {
        $missing = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            $leading = array_map(fn (array $index): array => $index['columns'], Schema::getIndexes($table));
            foreach (Schema::getForeignKeys($table) as $fk) {
                $columns = $fk['columns'];
                if (count($columns) === 1 && self::isActorColumn($columns[0])) {
                    continue;
                }
                foreach ($leading as $index) {
                    if (array_slice($index, 0, count($columns)) === $columns) {
                        continue 2;
                    }
                }
                $missing[$table.'|'.implode(',', $columns)] = [$table, $columns];
            }
        }

        return array_values($missing);
    }
};
