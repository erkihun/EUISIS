<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Application\Queries;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\PersonnelFiles\Application\Services\PersonnelFileAccess;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileSummary;
use Modules\PersonnelFiles\Contracts\EmployeePersonnelFiles;
use Modules\PersonnelFiles\Domain\Models\PersonnelFile;

/** The employee page's card (ADR 0059). */
final class EmployeePersonnelFileQuery implements EmployeePersonnelFiles
{
    public function __construct(private readonly PersonnelFileAccess $access) {}

    public function summaryFor(int $userId, string $employeeId): ?PersonnelFileSummary
    {
        $user = User::query()->find($userId);
        $file = PersonnelFile::query()->where('employee_id', $employeeId)
            ->with(['custodian:id,name_en,name_am'])
            ->withCount(['documents as documents_count' => fn (Builder $q) => $q->current()])
            ->first();
        if ($user === null || $file === null || ! $this->access->canView($user, $file)) {
            return null;
        }

        return new PersonnelFileSummary(
            (string) $file->id,
            $file->file_number,
            $file->status,
            (int) $file->documents_count,
            $file->openMovement() !== null,
            $file->custodian?->name_en,
            $file->custodian?->name_am,
        );
    }

    public function canOpenFor(int $userId, string $employeeId): bool
    {
        $user = User::query()->find($userId);
        $employee = Employee::query()->find($employeeId);

        return $user !== null && $employee !== null
            && ! PersonnelFile::query()->where('employee_id', $employeeId)->exists()
            && $this->access->canOpenFor($user, $employee);
    }
}
