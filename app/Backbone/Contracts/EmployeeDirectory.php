<?php

declare(strict_types=1);

namespace App\Backbone\Contracts;

use App\Backbone\Data\EmployeeIdentity;
use App\Models\User;

/** Looks up employee identity from the backbone. Read-only; service modules never write employees. */
interface EmployeeDirectory
{
    public function findByUuid(string $employeeUuid): ?EmployeeIdentity;

    public function findByNumber(string $employeeNumber): ?EmployeeIdentity;

    /** The employee, or null when unknown or outside the viewer's organization scope. */
    public function findFor(User $viewer, string $employeeUuid): ?EmployeeIdentity;

    /**
     * Active employees whose current assignment is in one of these units, by name.
     *
     * @param  list<string>  $unitUuids
     * @return list<EmployeeIdentity>
     */
    public function currentlyIn(array $unitUuids, int $limit = 500): array;

    /**
     * The recorded gender ('male', 'female', … or null) of each of these employees,
     * for counting only; unknown ids are left out.
     *
     * @param  list<string>  $employeeUuids
     * @return array<string, string|null>
     */
    public function gendersOf(array $employeeUuids): array;
}
