<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Attendance\Application\Services\AttendanceAccess;
use Modules\Attendance\Application\Services\AttendanceCorrections;
use Modules\Attendance\Application\Services\AttendancePresenter;
use Modules\Attendance\Domain\Models\AttendanceCorrection;

/** Attendance > Corrections: what waits for the user's decision, and what was decided (ADR 0062). */
class CorrectionController extends Controller
{
    public function __construct(
        private readonly AttendanceAccess $access,
        private readonly AttendanceCorrections $corrections,
        private readonly AttendancePresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $hr = $user->can('attendance.manage');
        abort_unless($hr || $user->can('attendance.approve_correction'), 403);

        $tab = $request->query('tab') === 'decided' ? 'decided' : 'pending';
        $search = is_string($request->query('search')) ? trim((string) $request->query('search')) : '';

        // A supervisor sees what was routed to them; HR the institutions in scope.
        $visible = function (Builder $query) use ($user, $hr): Builder {
            return $query->where(function (Builder $where) use ($user, $hr): void {
                $where->where('supervisor_user_id', $user->getKey());
                if ($hr) {
                    $where->orWhere(fn (Builder $scoped) => $this->access->constrain($scoped, $user));
                }
            });
        };

        $query = $visible(AttendanceCorrection::query())
            ->with(['employee', 'organization:id,name_en,name_am', 'requester:id,name', 'supervisor:id,name', 'decider:id,name'])
            ->when($tab === 'pending', fn (Builder $q) => $q->where('status', AttendanceCorrection::STATUS_PENDING))
            ->when($tab === 'decided', fn (Builder $q) => $q->where('status', '!=', AttendanceCorrection::STATUS_PENDING))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->whereHas('employee', fn (Builder $e) => $e->where(fn (Builder $w) => $w->whereLike('employee_number', $like, caseSensitive: false)->orWhereLike('full_name', $like, caseSensitive: false)->orWhereLike('name_en', $like, caseSensitive: false)));
            })
            ->orderBy($tab === 'pending' ? 'created_at' : 'decided_at', $tab === 'pending' ? 'asc' : 'desc')
            ->orderBy('id');

        $pendingCount = $visible(AttendanceCorrection::query())->where('status', AttendanceCorrection::STATUS_PENDING)->count();

        return Inertia::render('modules/attendance/Corrections', [
            'attendanceCorrections' => $query->paginate(25)->withQueryString()
                ->through(fn (AttendanceCorrection $correction): array => $this->presenter->correction($correction, $user, $this->access)),
            'attendanceFilters' => ['tab' => $tab, 'search' => $search],
            'attendancePendingCount' => $pendingCount,
        ]);
    }

    public function approve(Request $request, AttendanceCorrection $correction): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canDecide($user, $correction), 403);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $this->corrections->approve($correction, $user, $data['note'] ?? null, $request);

        return back()->with('success', __('attendance::messages.flash.correction_approved'));
    }

    public function reject(Request $request, AttendanceCorrection $correction): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canDecide($user, $correction), 403);
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']], [], ['note' => __('attendance::messages.fields.decision_note')]);

        $this->corrections->reject($correction, $user, $data['note'], $request);

        return back()->with('success', __('attendance::messages.flash.correction_rejected'));
    }
}
