<?php

declare(strict_types=1);

namespace Modules\Transport\Application\Services\Boarding;

use Illuminate\Support\Facades\DB;

/**
 * Serialises the boarding decision per employee inside the current
 * transaction, so two scanners reading the same card at the same moment on
 * two trips reach the duplicate check one after the other. On PostgreSQL
 * this is a transaction-scoped advisory lock. MySQL and MariaDB have no
 * transaction-scoped advisory lock, so there the employee's own row is locked
 * until the transaction ends; boarding always takes this lock before the
 * trip's, so two boardings cannot wait on each other. The unique index on
 * (trip, employee) remains the backstop for the same trip. SQLite (the test
 * engine) serialises writers itself.
 */
final class BoardingLock
{
    public function forEmployee(string $employeeId): void
    {
        match (DB::getDriverName()) {
            'pgsql' => DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['transport_boarding:'.$employeeId]),
            'mysql', 'mariadb' => DB::table('employees')->where('id', $employeeId)->lockForUpdate()->value('id'),
            default => null,
        };
    }
}
