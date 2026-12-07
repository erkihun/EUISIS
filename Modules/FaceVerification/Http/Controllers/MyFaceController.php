<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FaceVerification\Application\Services\FaceAccess;
use Modules\FaceVerification\Application\Services\FaceEnrollmentService;
use Modules\FaceVerification\Application\Services\FacePresenter;
use Modules\FaceVerification\Application\Services\FaceSettings;
use Modules\FaceVerification\Contracts\FaceVerifier;
use Modules\FaceVerification\Domain\Models\FaceConsent;
use Modules\FaceVerification\Domain\Models\FaceEnrollment;
use Modules\FaceVerification\Domain\Models\FaceVerificationAttempt;
use Modules\FaceVerification\Http\Support\CapturedFrames;

/**
 * My Portal > My face verification (ADR 0063 §4). Only ever the signed-in
 * employee's own record: no route here accepts an employee id.
 */
class MyFaceController extends Controller
{
    public function __construct(
        private readonly FaceAccess $access,
        private readonly FaceEnrollmentService $enrollments,
        private readonly FaceVerifier $verifier,
        private readonly FaceSettings $settings,
        private readonly FacePresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $employee = $this->self($request);

        return Inertia::render('modules/face-verification/MyFace', [
            'faceEmployee' => $this->presenter->employee($employee),
            'faceConsent' => $this->presenter->consent($this->enrollments->activeConsent($employee->id)),
            'faceEnrollment' => $this->presenter->enrollment(FaceEnrollment::query()->where('employee_id', $employee->id)->first()),
            'faceAvailable' => $this->verifier->available(),
            'faceNoticeVersion' => FaceConsent::NOTICE_VERSION,
            'faceRetentionDays' => (int) $this->settings->current()->attempt_retention_days,
            'faceAttempts' => FaceVerificationAttempt::query()->where('employee_id', $employee->id)
                ->latest('attempted_at')->limit(10)->get()
                ->map(fn (FaceVerificationAttempt $attempt): array => $this->presenter->attempt($attempt))->all(),
        ]);
    }

    public function consent(Request $request): RedirectResponse
    {
        $employee = $this->self($request);
        $request->validate(['agree' => ['accepted']]);
        $this->enrollments->giveConsent($employee, FaceConsent::CHANNEL_SELF, $request->user(), null, $request);

        return back()->with('success', __('face-verification::messages.flash.consent_given'));
    }

    public function withdraw(Request $request): RedirectResponse
    {
        $employee = $this->self($request);
        $withdrawn = $this->enrollments->withdraw($employee, $request->user(), FaceConsent::CHANNEL_SELF, $request);

        return back()->with($withdrawn ? 'success' : 'error', __($withdrawn ? 'face-verification::messages.flash.consent_withdrawn' : 'face-verification::messages.flash.nothing_to_withdraw'));
    }

    public function challenge(Request $request): JsonResponse
    {
        $this->self($request);

        return response()->json($this->verifier->challenge()->toArray());
    }

    public function enroll(Request $request): JsonResponse
    {
        $employee = $this->self($request);
        $capture = CapturedFrames::from($request);
        $outcome = $this->enrollments->enroll($employee, $capture['challenge'], $capture['frames'], FaceEnrollment::CHANNEL_SELF, $request->user(), $request);

        return response()->json(['ok' => $outcome['ok'], 'reason' => $outcome['reason']], $outcome['ok'] ? 200 : 422);
    }

    public function test(Request $request): JsonResponse
    {
        $employee = $this->self($request);
        $capture = CapturedFrames::from($request);
        $result = $this->verifier->verify($employee->id, $capture['challenge'], $capture['frames'], FaceVerificationAttempt::PURPOSE_SELF_TEST, [
            'type' => 'my_portal', 'actor_user_id' => $request->user()->getKey(), 'ip' => $request->ip(),
        ]);

        return response()->json(['ok' => $result->verified, 'reason' => $result->reason], $result->verified ? 200 : 422);
    }

    private function self(Request $request): Employee
    {
        $user = $request->user();
        abort_unless($user->can('face-verification.self'), 403);
        $employee = $this->access->employeeOf($user);
        abort_if($employee === null, 403, __('face-verification::messages.errors.no_employee'));

        return $employee;
    }
}
