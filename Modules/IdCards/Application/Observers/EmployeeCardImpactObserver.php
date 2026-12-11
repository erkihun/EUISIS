<?php

namespace Modules\IdCards\Application\Observers;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\User;
use Modules\IdCards\Application\Services\IdCardSnapshotComparisonService;
use Modules\IdCards\Application\Services\SeparatedEmployeeCards;

class EmployeeCardImpactObserver
{
    public function updating(Employee $employee): void
    {
        // Pin legacy accounts before an HR/contact update can change the email join.
        if ($employee->isDirty('email') && $employee->getOriginal('email')) {
            User::query()->whereNull('employee_id')->where('email', $employee->getOriginal('email'))->update(['employee_id' => $employee->id]);
        }
    }

    public function updated(Employee $employee): void
    {
        // Employment ended: the cards go with it (ADR 0074). Before the reprint
        // check, which has nothing to say about a revoked card.
        if ($employee->wasChanged('status')) {
            $from = $employee->getOriginal('status');
            $actor = auth()->user();
            app(SeparatedEmployeeCards::class)->revoke($employee, $from instanceof EmployeeStatus ? $from : null, $actor instanceof User ? $actor : null);
        }

        app(IdCardSnapshotComparisonService::class)->evaluate($employee);
    }
}
