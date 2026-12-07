<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FaceVerification\Application\Services\FaceAccess;
use Modules\FaceVerification\Application\Services\FacePresenter;
use Modules\FaceVerification\Domain\Models\FaceVerificationAttempt;
use Throwable;

/** The face check log (ADR 0063 §3) for the institutions in the viewer's scope. */
class AttemptController extends Controller
{
    private const RESULTS = [FaceVerificationAttempt::RESULT_VERIFIED, FaceVerificationAttempt::RESULT_REJECTED, FaceVerificationAttempt::RESULT_ERROR];

    public function __construct(
        private readonly FaceAccess $access,
        private readonly FacePresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('face-verification.attempts.view'), 403);
        $allowed = $this->access->organizationsFor($user, 'face-verification.attempts.view');

        $result = in_array($request->query('result'), self::RESULTS, true) ? (string) $request->query('result') : '';
        $purpose = in_array($request->query('purpose'), FaceVerificationAttempt::PURPOSES, true) ? (string) $request->query('purpose') : '';
        $search = is_string($request->query('search')) ? mb_substr(trim((string) $request->query('search')), 0, 100) : '';
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));

        $attempts = FaceVerificationAttempt::query()
            ->with(['employee', 'organization:id,name_en,name_am'])
            ->when($allowed !== null, fn (Builder $q) => $q->whereIn('organization_id', $allowed))
            ->when($result !== '', fn (Builder $q) => $q->where('result', $result))
            ->when($purpose !== '', fn (Builder $q) => $q->where('purpose', $purpose))
            ->when($from !== null, fn (Builder $q) => $q->where('attempted_at', '>=', CarbonImmutable::parse($from, 'Africa/Addis_Ababa')->startOfDay()->utc()))
            ->when($to !== null, fn (Builder $q) => $q->where('attempted_at', '<', CarbonImmutable::parse($to, 'Africa/Addis_Ababa')->addDay()->startOfDay()->utc()))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->whereHas('employee', fn (Builder $e) => $e->where(fn (Builder $w) => $w->whereLike('employee_number', $like, caseSensitive: false)->orWhereLike('full_name', $like, caseSensitive: false)->orWhereLike('name_en', $like, caseSensitive: false)));
            })
            ->orderByDesc('attempted_at')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return Inertia::render('modules/face-verification/Attempts', [
            'faceAttempts' => $attempts->through(fn (FaceVerificationAttempt $attempt): array => $this->presenter->attempt($attempt)),
            'faceFilters' => ['result' => $result, 'purpose' => $purpose, 'search' => $search, 'from' => $from ?? '', 'to' => $to ?? ''],
        ]);
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value)?->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }
}
