<?php

declare(strict_types=1);

namespace Modules\Court\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Support\Rbac\DefaultRoleMatrix;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One assignment of an employee of the court's work unit to a court job
 * position (ADR 0049). While it is in force the employee's account holds the
 * permissions of that position. History is kept: an assignment is ended, never
 * deleted.
 */
class CourtWorkUnitMember extends Model
{
    use HasUuidPrimaryKey;

    /**
     * The court's job positions, as its approved structure study (Megabit 2017 E.C.)
     * lists them, in its three parts: the bench, the bench services team and the
     * information and technology team. Each carries the permissions of a default
     * court role (DefaultRoleMatrix), plus the few its duties add; a position with
     * no matching role names its permissions outright.
     *
     * @var array<string, array{group: string, role: string|null, extra: list<string>}>
     */
    public const POSITIONS = [
        // The bench
        'presiding_judge' => ['group' => 'bench', 'role' => 'Court President', 'extra' => ['court.work-unit.manage']],
        'bench_chair' => ['group' => 'bench', 'role' => 'Court Judge', 'extra' => ['court.cases.assign.member']],
        'judge' => ['group' => 'bench', 'role' => 'Court Judge', 'extra' => []],
        // The bench services team
        'bench_service_lead' => ['group' => 'bench_services', 'role' => 'Court Registrar', 'extra' => []],
        'registrar' => ['group' => 'bench_services', 'role' => 'Court Registrar', 'extra' => []],
        'court_clerk' => ['group' => 'bench_services', 'role' => 'Court Viewer', 'extra' => ['court.file.create', 'court.file.update', 'court.letters.create', 'court.letters.update', 'court.notes.manage', 'court.decision.copy.record']],
        'bench_assistant' => ['group' => 'bench_services', 'role' => 'Court Viewer', 'extra' => []],
        'reception' => ['group' => 'bench_services', 'role' => null, 'extra' => ['court.cases.view', 'court.hearing.view', 'court.applicants.view']],
        // The information and technology team
        'information_lead' => ['group' => 'information', 'role' => 'Court Administrator', 'extra' => []],
        'information_verifier' => ['group' => 'information', 'role' => 'Court Inspector', 'extra' => []],
        'records_officer' => ['group' => 'information', 'role' => 'Court Viewer', 'extra' => ['court.file.create', 'court.file.update']],
        'data_encoder' => ['group' => 'information', 'role' => 'Court Viewer', 'extra' => ['court.cases.create', 'court.cases.edit', 'court.file.create']],
    ];

    /** The court has one presiding judge at a time. */
    public const SINGLE_RESPONSIBILITIES = ['presiding_judge'];

    /** Positions that sit on a bench: a decision panel is three of them. */
    public const JUDGES = ['presiding_judge', 'bench_chair', 'judge'];

    public const END_REASONS = ['ended_by_court', 'left_unit', 'left_service', 'unit_changed'];

    protected $table = 'court_work_unit_members';

    protected $fillable = [
        'work_unit_id',
        'employee_id',
        'responsibility',
        'effective_from',
        'effective_to',
        'status',
        'end_reason',
        'assigned_by',
        'ended_by',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
        ];
    }

    /** @return list<string> */
    public static function responsibilities(): array
    {
        return array_keys(self::POSITIONS);
    }

    /**
     * The permissions a position carries; empty for an unknown one.
     *
     * @return list<string>
     */
    public static function permissionsOf(string $responsibility): array
    {
        $position = self::POSITIONS[$responsibility] ?? null;
        if ($position === null) {
            return [];
        }
        $fromRole = $position['role'] !== null ? DefaultRoleMatrix::permissionsFor($position['role']) : [];

        return array_values(array_unique([...$fromRole, ...$position['extra']]));
    }

    public function workUnit(): BelongsTo
    {
        return $this->belongsTo(CourtWorkUnit::class, 'work_unit_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * In force on the day: active, started, and not past its last day.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeServingOn(Builder $query, CarbonInterface $date): Builder
    {
        $day = $date->toDateString();

        return $query->where($query->qualifyColumn('status'), 'active')
            ->whereDate($query->qualifyColumn('effective_from'), '<=', $day)
            ->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('effective_to'))->orWhereDate($q->qualifyColumn('effective_to'), '>=', $day));
    }
}
