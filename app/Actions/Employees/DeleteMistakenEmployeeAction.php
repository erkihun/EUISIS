<?php

declare(strict_types=1);

namespace App\Actions\Employees;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeDocument;
use App\Models\PositionOccupancy;
use App\Models\User;
use App\Services\ReportingLines\ReportingGraphRepository;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\IdCards\Contracts\Data\CardStatus;

/**
 * Removes an employee record that was registered by mistake.
 *
 * Employee records are a retained class (ADR 0004): a person who worked here
 * is never deleted, only separated by employment status. This action is for
 * the other case — a registration that never should have existed — and it
 * refuses as soon as the record has become a real history: a card that has
 * been printed, issued or used (a card request, and an approved card still
 * waiting for its first print, go with the record), a transfer, a service or cafeteria transaction, a case, daily
 * activity, performance, field work or anything else another table keeps a
 * restricting reference to. What it removes is the registration itself:
 * the employee row, its placement rows (assignments, occupancies, status
 * history), its registration artefacts (documents, photo, duplicate flags,
 * one-time codes, feedback tokens, contact verifications, correction
 * requests) and the link from a sign-in account. The audit log keeps the
 * full record and the reason.
 */
readonly class DeleteMistakenEmployeeAction
{
    /** Tables whose rows mean the record is a history, with the message key naming them. */
    private const BLOCKERS = [
        'employee_transfers' => 'employees.delete_blocked_transfers',
        'transfer_applications' => 'employees.delete_blocked_transfers',
        'vacancy_applications' => 'employees.delete_blocked_applications',
        'service_transactions' => 'employees.delete_blocked_transactions',
        'cafeteria_transactions' => 'employees.delete_blocked_transactions',
        'cafeteria_subsidy_ledger' => 'employees.delete_blocked_transactions',
        'coupon_balances' => 'employees.delete_blocked_transactions',
        'consumer_memberships' => 'employees.delete_blocked_transactions',
        'entitlements' => 'employees.delete_blocked_transactions',
        'daily_activity_logs' => 'employees.delete_blocked_work',
        'field_work_requests:requester_employee_id' => 'employees.delete_blocked_work',
        'field_work_participants' => 'employees.delete_blocked_work',
        'employee_performance_agreements' => 'employees.delete_blocked_work',
        'performance_results' => 'employees.delete_blocked_work',
        'grievance_initial_issues' => 'employees.delete_blocked_cases',
        'disciplinary_suspensions' => 'employees.delete_blocked_cases',
        'public_feedback_subject_employees' => 'employees.delete_blocked_cases',
    ];

    /** Rows that show a card was printed, handed over or used ("table:column" naming the card). */
    private const CARD_TRACES = [
        'card_print_batch_items:id_card_id', 'id_card_print_snapshots:id_card_id', 'card_issuances:id_card_id', 'card_verifications:id_card_id',
        'nfc_credentials:id_card_id', 'card_replacements:new_card_id', 'card_replacements:old_card_id',
    ];

    /** Registration artefacts removed with the record (employee_id column). */
    private const OWN_ROWS = [
        'employee_registration_otps', 'employee_feedback_tokens', 'employee_contact_verifications', 'employee_correction_requests',
        'employee_duplicate_flags', 'employment_status_histories', 'daily_activity_reminders',
    ];

    /** Mandatory columns that make a row the employee's own (deletion with history, ADR 0050). */
    private const OWNER_COLUMNS = [
        'employee_id', 'requester_employee_id', 'accused_employee_id', 'delegate_employee_id', 'delegator_employee_id',
    ];

    public function __construct(
        private WriteAuditLogAction $audit,
        private ReportingGraphRepository $graphs,
    ) {}

    /**
     * @param  bool  $withHistory  Super Admin only (the controller decides): the history that
     *                             normally refuses the deletion is removed with the record.
     */
    public function execute(Employee $employee, string $reason, User $actor, ?Request $request = null, bool $withHistory = false): void
    {
        DB::transaction(function () use ($employee, $reason, $actor, $request, $withHistory): void {
            $locked = Employee::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
            $id = (string) $locked->getKey();

            foreach ($withHistory ? [] : self::BLOCKERS as $reference => $message) {
                // "table" or "table:column"; the column is employee_id unless named (field work keeps requester_employee_id).
                [$table, $column] = array_pad(explode(':', $reference, 2), 2, 'employee_id');
                if (Schema::hasTable($table) && Schema::hasColumn($table, $column) && DB::table($table)->where($column, $id)->exists()) {
                    throw ValidationException::withMessages(['employee' => __($message)]);
                }
            }
            // A card is a history once it has left "waiting for print": printed, issued, used or put in a print batch.
            // Until then the request and its unprinted card are part of the mistaken registration.
            $cardIds = DB::table('id_cards')->where('employee_id', $id)->pluck('id');
            $cardIsHistory = DB::table('id_cards')->where('employee_id', $id)->where('status', '!=', CardStatus::PendingPrint->value)->exists();
            foreach (self::CARD_TRACES as $reference) {
                [$table, $column] = explode(':', $reference);
                $cardIsHistory = $cardIsHistory || ($cardIds->isNotEmpty() && Schema::hasTable($table) && DB::table($table)->whereIn($column, $cardIds)->exists());
            }
            if ($cardIsHistory && ! $withHistory) {
                throw ValidationException::withMessages(['employee' => __('employees.delete_blocked_cards')]);
            }
            // Flagged as a duplicate OF this record: the other record keeps its flag only while this one exists.
            if (Schema::hasColumn('employee_duplicate_flags', 'matched_employee_id')) {
                DB::table('employee_duplicate_flags')->where('matched_employee_id', $id)->delete();
            }

            $snapshot = $locked->toArray();
            $organizationId = EmployeeAssignment::query()->where('employee_id', $id)->where('is_current', true)->value('organization_id');
            $documents = EmployeeDocument::query()->where('employee_id', $id)->get();

            $historyRemoved = [];

            try {
                // The current pointer references an assignment row that is about to go.
                $locked->forceFill(['current_assignment_id' => null])->save();
                User::query()->where('employee_id', $id)->update(['employee_id' => null]);
                if ($withHistory) {
                    DB::table('id_cards')->where('employee_id', $id)->update(['card_request_id' => null, 'previous_card_id' => null]);
                    $this->removeReferences('employees', 'id', [$id], 0, $historyRemoved);
                }
                PositionOccupancy::query()->where('employee_id', $id)->delete();
                EmployeeAssignment::query()->where('employee_id', $id)->delete();
                foreach (self::OWN_ROWS as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->where('employee_id', $id)->delete();
                    }
                }
                EmployeeDocument::query()->where('employee_id', $id)->delete();
                // Cards and requests point at each other (request of a card, card a request replaces): untie, then remove.
                DB::table('id_cards')->where('employee_id', $id)->update(['card_request_id' => null, 'previous_card_id' => null]);
                $cardRequests = DB::table('card_requests')->where('employee_id', $id)->delete();
                $cards = DB::table('id_cards')->where('employee_id', $id)->delete();
                $locked->delete();
            } catch (QueryException $e) {
                // A table this action does not know about still refers to the record: it is a history, keep it.
                // With history, the database itself protects a row (a sealed or immutable record).
                throw ValidationException::withMessages(['employee' => __($withHistory ? 'employees.delete_with_history_refused' : 'employees.delete_blocked_referenced')]);
            }

            foreach ($documents as $document) {
                if ($document->file_path && $document->storage_disk) {
                    Storage::disk($document->storage_disk)->delete($document->file_path);
                }
            }
            if ($snapshot['photo_path'] ?? null) {
                Storage::disk('local')->delete((string) $snapshot['photo_path']);
            }
            $this->graphs->forget();

            $this->audit->execute(
                AuditEventType::EmployeeDeleted,
                $actor,
                null,
                $organizationId === null ? null : (string) $organizationId,
                oldValues: $snapshot + ['documents' => $documents->count(), 'card_requests' => $cardRequests, 'unprinted_cards' => $cards]
                    + ($withHistory ? ['deleted_with_history' => true, 'history_removed' => $historyRemoved] : []),
                reason: $reason,
                request: $request,
            );
        });
    }

    /**
     * Remove what refers to the given rows, going only downward: a row that
     * cannot exist without them is deleted with everything that in turn cannot
     * exist without it; a row with an optional link keeps existing with the
     * link emptied. A mandatory column outside OWNER_COLUMNS that names the
     * employee belongs to someone else's record, so the deletion is refused.
     *
     * @param  list<string|int>  $ids
     * @param  array<string, int>  $removed  rows deleted per table, for the audit log
     */
    private function removeReferences(string $table, string $key, array $ids, int $depth, array &$removed): void
    {
        if ($ids === [] || $depth > 8) {
            if ($ids !== []) {
                throw ValidationException::withMessages(['employee' => __('employees.delete_with_history_refused')]);
            }

            return;
        }

        foreach ($this->references()[$table] ?? [] as [$child, $column, $foreignColumn, $onDelete]) {
            // The sign-in account stays (it was unlinked above); the database empties "set null" columns itself.
            if ($foreignColumn !== $key || $child === 'users' || $onDelete === 'set null') {
                continue;
            }

            foreach (array_chunk($ids, 500) as $chunk) {
                $rows = DB::table($child)->whereIn($column, $chunk);
                if (! $rows->exists()) {
                    continue;
                }

                $nullable = $this->isNullable($child, $column);
                // An optional link is emptied and the row stays (a citizen's complaint, a transaction in a
                // ledger, a case the employee acted in). A table pointing at itself is never followed: no loops.
                if ($nullable && ($onDelete !== 'cascade' || $child === $table)) {
                    $rows->update([$column => null]);

                    continue;
                }
                // A row that cannot exist without the employee goes with them, when the column says the
                // row is theirs. Any other mandatory column is someone else's record: refuse.
                if ($child === $table || ($depth === 0 && ! in_array($column, self::OWNER_COLUMNS, true))) {
                    throw ValidationException::withMessages(['employee' => __('employees.delete_blocked_referenced')]);
                }

                if (Schema::hasColumn($child, 'id')) {
                    $this->removeReferences($child, 'id', (clone $rows)->pluck('id')->all(), $depth + 1, $removed);
                }
                $removed[$child] = ($removed[$child] ?? 0) + $rows->delete();
            }
        }
    }

    /**
     * Every single-column foreign key in the database, by the table it points to.
     *
     * @return array<string, list<array{string, string, string, string}>>
     */
    private function references(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }

        $map = [];
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            // Two plain catalog reads joined here: asking table by table takes half a minute on a
            // schema this size, and MariaDB takes longer still to join its own catalog tables.
            $rules = [];
            foreach (DB::select('select TABLE_NAME as child, CONSTRAINT_NAME as name, DELETE_RULE as rule from information_schema.REFERENTIAL_CONSTRAINTS where CONSTRAINT_SCHEMA = database()') as $row) {
                $rules[$row->child.'.'.$row->name] = strtolower((string) $row->rule);
            }
            $rows = DB::select('select TABLE_NAME as child, CONSTRAINT_NAME as name, COLUMN_NAME as col, REFERENCED_TABLE_NAME as parent, REFERENCED_COLUMN_NAME as parent_col from information_schema.KEY_COLUMN_USAGE where TABLE_SCHEMA = database() and REFERENCED_TABLE_NAME is not null');
            $columnsPerKey = array_count_values(array_map(static fn (object $row): string => $row->child.'.'.$row->name, $rows));
            foreach ($rows as $row) {
                if ($columnsPerKey[$row->child.'.'.$row->name] === 1) {
                    $map[$row->parent][] = [$row->child, $row->col, $row->parent_col, $rules[$row->child.'.'.$row->name] ?? 'restrict'];
                }
            }

            return $map;
        }
        foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $foreignKey) {
                if (count($foreignKey['columns']) !== 1) {
                    continue;
                }
                $map[$foreignKey['foreign_table']][] = [
                    $table['name'], $foreignKey['columns'][0], $foreignKey['foreign_columns'][0], strtolower((string) $foreignKey['on_delete']),
                ];
            }
        }

        return $map;
    }

    private function isNullable(string $table, string $column): bool
    {
        foreach (Schema::getColumns($table) as $definition) {
            if ($definition['name'] === $column) {
                return (bool) $definition['nullable'];
            }
        }

        return false;
    }
}
