<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The running balance on cafeteria_subsidy_ledger was continued from the
 * "latest" row of the employee. Rows written in the same second (a scan that
 * takes several days) could not be told apart, so a later entry sometimes
 * continued from the wrong row and every balance after it was too high.
 *
 * This recomputes balance_after for every employee as the running sum of the
 * amounts, in the order the ledger page lists them. Amounts are not touched.
 * It changes only rows whose stored balance is wrong, so running it again
 * changes nothing.
 */
return new class extends Migration
{
    private const TABLE = 'cafeteria_subsidy_ledger';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        DB::table(self::TABLE)
            ->select('employee_id')
            ->distinct()
            ->orderBy('employee_id')
            ->chunk(500, function ($employees): void {
                foreach ($employees as $employee) {
                    $this->recompute((string) $employee->employee_id);
                }
            });
    }

    public function down(): void
    {
        // The earlier balances were wrong; there is nothing to restore.
    }

    private function recompute(string $employeeId): void
    {
        $cents = 0;

        DB::table(self::TABLE)
            ->where('employee_id', $employeeId)
            ->orderBy('ledger_date')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'amount', 'balance_after'])
            ->each(function (object $row) use (&$cents): void {
                $cents += (int) round(((float) $row->amount) * 100);
                $balance = number_format($cents / 100, 2, '.', '');

                if (number_format((float) $row->balance_after, 2, '.', '') !== $balance) {
                    DB::table(self::TABLE)->where('id', $row->id)->update(['balance_after' => $balance]);
                }
            });
    }
};
