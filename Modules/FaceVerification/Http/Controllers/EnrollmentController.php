<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FaceVerification\Application\Services\FaceAccess;
use Modules\FaceVerification\Application\Services\FaceEnrollmentService;
use Modules\FaceVerification\Application\Services\FacePresenter;
use Modules\FaceVerification\Contracts\FaceVerifier;
use Modules\FaceVerification\Domain\Models\FaceConsent;
use Modules\FaceVerification\Domain\Models\FaceEnrollment;
use Modules\FaceVerification\Domain\Models\FaceVerificationAttempt;
use Modules\FaceVerification\Http\Support\CapturedFrames;

/**
 * Face enrolment by an HR officer (ADR 0063 §4): who is enrolled in the
 * institutions of the officer's scope, the employee's signed consent, the
 * capture at the officer's camera, and removal.
 */
class EnrollmentController extends Controller
{
    private const STATES = ['enrolled', 'consented', 'none'];

    public function __construct(
        private readonly FaceAccess $access,
        private readonly FaceEnrollmentService $enrollments,
        private readonly FaceVerifier $verifier,
        private readonly FacePresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('face-verification.view') || $user->can('face-verification.enroll'), 403);
        $allowed = $this->access->organizationsFor($user, $user->can('face-verification.view') ? 'face-verification.view' : 'face-verification.enroll');
        $state = in_array($request->query('state'), self::STATES, true) ? (string) $request->query('state') : '';
        $search = is_string($request->query('search')) ? mb_substr(trim((string) $request->query('search')), 0, 100) : '';

        $enrolledIds = FaceEnrollment::query()->select('employee_id');
        $consentedIds = FaceConsent::query()->whereNull('withdrawn_at')->select('employee_id');

        $employees = Employee::query()
            ->with(['currentAssignment.organization:id,name_en,name_am'])
            ->where('status', EmployeeStatus::Active->value)
            ->whereHas('currentAssignment', fn (Builder $q) => $allowed === null ? $q : $q->whereIn('organization_id', $allowed))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->whereLike('employee_number', $like, caseSensitive: false)->orWhereLike('full_name', $like, caseSensitive: false)->orWhereLike('name_en', $like, caseSensitive: false));
            })
            ->when($state === 'enrolled', fn (Builder $q) => $q->whereIn('id', $enrolledIds))
            ->when($state === 'consented', fn (Builder $q) => $q->whereIn('id', $consentedIds)->whereNotIn('id', $enrolledIds))
            ->when($state === 'none', fn (Builder $q) => $q->whereNotIn('id', $consentedIds))
            ->orderBy('employee_number')->orderBy('id')
            ->paginate(25)->withQueryString();

        $ids = $employees->getCollection()->pluck('id')->all();
        $enrolled = FaceEnrollment::query()->whereIn('employee_id', $ids)->get()->keyBy('employee_id');
        $consents = FaceConsent::query()->whereIn('employee_id', $ids)->whereNull('withdrawn_at')->get()->keyBy('employee_id');

        return Inertia::render('modules/face-verification/Enrollments', [
            'faceEmployees' => $employees->through(fn (Employee $employee): array => [
                ...$this->presenter->employee($employee),
                'organization' => $this->presenter->organization($employee->currentAssignment?->organization),
                'consent' => $this->presenter->consent($consents->get($employee->id)),
                'enrollment' => $this->presenter->enrollment($enrolled->get($employee->id)),
            ]),
            'faceFilters' => ['state' => $state, 'search' => $search],
            'faceAvailable' => $this->verifier->available(),
            'faceTotals' => [
                'enrolled' => FaceEnrollment::query()->when($allowed !== null, fn (Builder $q) => $q->whereIn('organization_id', $allowed))->count(),
            ],
        ]);
    }

    public function show(Request $request, Employee $employee): Response
    {
        $user = $request->user();
        abort_unless($this->access->canSeeEmployee($user, $employee), 403);
        $employee->loadMissing('currentAssignment.organization:id,name_en,name_am');

        return Inertia::render('modules/face-verification/EmployeeFace', [
            'faceEmployee' => [
                ...$this->presenter->employee($employee),
                'organization' => $this->presenter->organization($employee->currentAssignment?->organization),
                'active' => $employee->status === EmployeeStatus::Active || $employee->status === EmployeeStatus::Active->value,
            ],
            'faceConsent' => $this->presenter->consent($this->enrollments->activeConsent($employee->id)),
            'faceEnrollment' => $this->presenter->enrollment(FaceEnrollment::query()->where('employee_id', $employee->id)->first()),
            'faceAttempts' => $user->can('face-verification.attempts.view')
                ? FaceVerificationAttempt::query()->with(['employee', 'organization:id,name_en,name_am'])->where('employee_id', $employee->id)->latest('attempted_at')->limit(20)->get()
                    ->map(fn (FaceVerificationAttempt $attempt): array => $this->presenter->attempt($attempt))->all()
                : null,
            'faceAvailable' => $this->verifier->available(),
            'faceCan' => ['enroll' => $this->access->canEnroll($user, $employee)],
        ]);
    }

    public function consent(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeEnroll($request, $employee);
        $data = $request->validate([
            'document_reference' => ['required', 'string', 'max:120'],
            'confirm' => ['accepted'],
        ]);
        $this->enrollments->giveConsent($employee, FaceConsent::CHANNEL_RECORDED, $request->user(), $data['document_reference'], $request);

        return back()->with('success', __('face-verification::messages.flash.consent_recorded'));
    }

    public function challenge(Request $request, Employee $employee): JsonResponse
    {
        $this->authorizeEnroll($request, $employee);

        return response()->json($this->verifier->challenge()->toArray());
    }

    public function enroll(Request $request, Employee $employee): JsonResponse
    {
        $this->authorizeEnroll($request, $employee);
        $capture = CapturedFrames::from($request);
        $outcome = $this->enrollments->enroll($employee, $capture['challenge'], $capture['frames'], FaceEnrollment::CHANNEL_OFFICER, $request->user(), $request);

        return response()->json(['ok' => $outcome['ok'], 'reason' => $outcome['reason']], $outcome['ok'] ? 200 : 422);
    }

    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeEnroll($request, $employee);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $enrollment = FaceEnrollment::query()->where('employee_id', $employee->id)->first();
        if ($enrollment === null) {
            return back()->with('error', __('face-verification::messages.flash.not_enrolled'));
        }
        $this->enrollments->remove($enrollment, $request->user(), $data['reason'], $request);

        return back()->with('success', __('face-verification::messages.flash.enrollment_removed'));
    }

    private function authorizeEnroll(Request $request, Employee $employee): void
    {
        abort_unless($this->access->canEnroll($request->user(), $employee), 403);
        $status = $employee->status instanceof EmployeeStatus ? $employee->status : EmployeeStatus::tryFrom((string) $employee->status);
        abort_unless($status === EmployeeStatus::Active, 422, __('face-verification::messages.errors.employee_not_active'));
    }
}
