<?php

declare(strict_types=1);

namespace App\Actions\Employees;

use App\Actions\Audit\WriteAuditLogAction;
use App\Actions\CodeRules\GenerateCodeAction;
use App\Backbone\Contracts\EmployeeFeedbackLinks;
use App\Enums\AssignmentStatus;
use App\Enums\AuditEventType;
use App\Enums\CodeRuleEntityType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmploymentStatusHistory;
use App\Models\Position;
use App\Models\User;
use App\Services\Employees\EmployeeDuplicateChecker;
use App\Services\Positions\PositionCapacityService;
use App\Services\Positions\PositionLockService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class RegisterEmployeeAction
{
    public function __construct(
        private DetectDuplicateEmployeeAction $detectDuplicateEmployeeAction,
        private WriteAuditLogAction $writeAuditLogAction,
        private GenerateCodeAction $generateCodeAction,
        private EmployeeFeedbackLinks $feedbackLinks,
        private EmployeeDuplicateChecker $duplicates,
    ) {}

    public function execute(array $employeeAttributes, array $assignmentAttributes, User $actor): Employee
    {
        return DB::transaction(function () use ($employeeAttributes, $assignmentAttributes, $actor): Employee {
            $positionId = $assignmentAttributes['position_id'] ?? null;

            if ($positionId !== null && $positionId !== '') {
                Position::query()
                    ->whereKey($positionId)
                    ->lockForUpdate()
                    ->first();

                // Checked under the position lock: approved establishment
                // slots, or one person (CON-5).
                $refusal = app(PositionCapacityService::class)->placementRefusal((string) $positionId);
                if ($refusal !== null) {
                    throw ValidationException::withMessages([
                        'position_id' => __($refusal),
                    ]);
                }
            }

            // One person, one record: a phone, e-mail or name and birth date already
            // registered is refused for every way in (form, import, card request).
            $duplicates = $this->duplicates->conflicts($employeeAttributes);

            if ($duplicates !== []) {
                throw ValidationException::withMessages($duplicates);
            }

            $expectedGeneratedCode = $employeeAttributes['_expected_generated_code'] ?? null;
            unset($employeeAttributes['_expected_generated_code']);

            $employeeAttributes['employee_number'] = $this->generateCodeAction->executeUsingPreviewedCode(
                CodeRuleEntityType::Employee,
                [
                    'organization_id' => $assignmentAttributes['organization_id'] ?? null,
                ],
                $actor,
                $employeeAttributes['employee_number'] ?? null,
                'employee_number',
                expectedGeneratedCode: is_string($expectedGeneratedCode) ? $expectedGeneratedCode : null,
            );

            try {
                $employee = Employee::query()->create($employeeAttributes + [
                    'status' => $employeeAttributes['status'] ?? EmployeeStatus::Active,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // A simultaneous registration with the same national ID passed
                // validation first; the unique index decides (CON-10).
                if (str_contains($e->getMessage(), 'national_id_hash')) {
                    throw ValidationException::withMessages(['national_id' => __('validation.unique', ['attribute' => 'national id'])]);
                }

                throw $e;
            }

            $assignment = EmployeeAssignment::query()->create($assignmentAttributes + [
                'employee_id' => $employee->id,
                'assignment_status' => AssignmentStatus::Active,
                'is_current' => true,
            ]);

            $employee->update(['current_assignment_id' => $assignment->id]);

            // The seat on the establishment ledger too, under the position lock above.
            app(PositionCapacityService::class)->recordOccupancyForPlacement($assignment);
            // The lock that was opened for this placement closes again (ADR 0055).
            app(PositionLockService::class)->relockAfterPlacement($positionId === null ? null : (string) $positionId, $actor);

            EmploymentStatusHistory::query()->create([
                'employee_id' => $employee->id,
                'status' => $employee->status,
                'effective_from' => $assignment->effective_from,
            ]);

            $this->detectDuplicateEmployeeAction->execute($employee);

            /*
             * Provision the public feedback QR up front so every active
             * employee has a scannable code from day one, rather than an
             * administrator having to remember to press "Generate" later.
             *
             * Inside the same transaction: if registration rolls back, the
             * token must not survive pointing at an employee that never existed.
             */
            $this->feedbackLinks->provision($employee, $actor);

            $this->writeAuditLogAction->execute(
                AuditEventType::EmployeeCreated,
                $actor,
                $employee,
                $assignment->organization_id,
                newValues: $employee->fresh(['currentAssignment'])?->toArray(),
            );

            return $employee->fresh(['currentAssignment']);
        });
    }
}
