<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\OrganizationScope\OrganizationScopeService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\IdCards\Application\Actions\ApproveCardRequestAction;
use Modules\IdCards\Application\Actions\BulkProcessCardRequestsAction;
use Modules\IdCards\Application\Actions\CancelCardRequestAction;
use Modules\IdCards\Application\Actions\RejectCardRequestAction;
use Modules\IdCards\Application\Actions\SubmitCardRequestAction;
use Modules\IdCards\Application\Actions\VerifyCardRequestDataAction;
use Modules\IdCards\Application\Services\CardRequestEligibility;
use Modules\IdCards\Contracts\Data\CardRequestStatus;
use Modules\IdCards\Contracts\Data\CardRequestType;
use Modules\IdCards\Domain\Models\CardRequest;
use Modules\IdCards\Domain\Models\IdCard;
use Modules\IdCards\Http\Requests\ApproveCardRequestRequest;
use Modules\IdCards\Http\Requests\CancelCardRequestRequest;
use Modules\IdCards\Http\Requests\RejectCardRequestRequest;
use Modules\IdCards\Http\Requests\StoreCardRequestRequest;
use Modules\IdCards\Http\Requests\VerifyCardRequestRequest;

class CardRequestController extends Controller
{
    public function __construct(private readonly OrganizationScopeService $organizationScopeService) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CardRequest::class);

        $user = $request->user();

        $cardRequests = $this->listQuery($request)
            // Identity and placement for each row; actors by name only.
            ->with([
                'employee:id,employee_number,first_name,middle_name,last_name,full_name,name_en,status,photo_path,current_assignment_id',
                'employee.currentAssignment.organization',
                'requester:id,name', 'reviewer:id,name', 'approver:id,name', 'rejecter:id,name',
            ])
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $can = [
            'verify' => (bool) ($user?->can('id-cards.verifyRequest') || $user?->can('cards.manage')),
            'approve' => (bool) $user?->can('id-cards.approveRequest'),
            'reject' => (bool) $user?->can('id-cards.rejectRequest'),
        ];

        // How many requests each "all" option would reach within the filters.
        $byStatus = in_array(true, $can, true)
            ? $this->listQuery($request)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')
            : collect();
        $bulk = [];
        foreach (BulkProcessCardRequestsAction::STEPS as $step) {
            $bulk[$step] = $can[$step]
                ? (int) $byStatus->only(BulkProcessCardRequestsAction::statusesFor($step))->sum()
                : 0;
        }

        return Inertia::render('CardRequests/Index', [
            'cardRequests' => $cardRequests,
            'filters' => $this->listFilters($request),
            'bulk' => $bulk,
            'can' => [
                'create' => $user?->can('create', CardRequest::class),
                'verifyAll' => $can['verify'],
                'approveAll' => $can['approve'],
                'rejectAll' => $can['reject'],
            ],
        ]);
    }

    /**
     * The filters the list accepts; unknown statuses and types are dropped.
     *
     * @return array{search: string, status: string, request_type: string}
     */
    private function listFilters(Request $request): array
    {
        $status = (string) $request->query('status', '');
        $type = (string) $request->query('request_type', '');

        return [
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 60),
            'status' => CardRequestStatus::tryFrom($status) !== null ? $status : '',
            'request_type' => CardRequestType::tryFrom($type) !== null ? $type : '',
        ];
    }

    /**
     * Card requests in the user's organization scope that match the list's
     * filters. The list and the "all" actions share it, so an action reaches
     * exactly what the list shows.
     *
     * @return Builder<CardRequest>
     */
    private function listQuery(Request $request): Builder
    {
        $filters = $this->listFilters($request);
        $like = ci_like_operator();
        $term = addcslashes($filters['search'], '%_\\');

        return CardRequest::query()
            ->whereHas('employee.currentAssignment', fn ($query) => $this->organizationScopeService->applyOrganizationScope($query, $request->user()))
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['request_type'] !== '', fn ($query) => $query->where('request_type', $filters['request_type']))
            ->when($filters['search'] !== '', fn ($query) => $query->whereHas('employee', fn ($employee) => $employee
                ->where(fn ($q) => $q
                    ->where('employee_number', $like, $term.'%')
                    ->orWhere('full_name', $like, '%'.$term.'%')
                    ->orWhere('name_en', $like, '%'.$term.'%'))));
    }

    public function verifyAll(VerifyCardRequestRequest $request, BulkProcessCardRequestsAction $action): RedirectResponse
    {
        return $this->bulkResult('verify', $action->execute($this->listQuery($request), $request->user(), 'verify'));
    }

    public function approveAll(ApproveCardRequestRequest $request, BulkProcessCardRequestsAction $action): RedirectResponse
    {
        return $this->bulkResult('approve', $action->execute($this->listQuery($request), $request->user(), 'approve'));
    }

    public function rejectAll(RejectCardRequestRequest $request, BulkProcessCardRequestsAction $action): RedirectResponse
    {
        return $this->bulkResult('reject', $action->execute(
            $this->listQuery($request),
            $request->user(),
            'reject',
            $request->string('rejection_reason')->toString(),
        ));
    }

    /**
     * @param  array{done: int, skipped: int}  $result
     */
    private function bulkResult(string $step, array $result): RedirectResponse
    {
        $key = match ($step) {
            'verify' => 'verified',
            'approve' => 'approved',
            default => 'rejected',
        };

        if ($result['skipped'] > 0) {
            return back()->with('warning', __("id-cards.requests_{$key}_all_with_skipped", ['count' => $result['done'], 'skipped' => $result['skipped']]));
        }

        return back()->with('success', __("id-cards.requests_{$key}_all", ['count' => $result['done']]));
    }

    public function create(CardRequestEligibility $eligibility): Response
    {
        $this->authorize('create', CardRequest::class);

        // Searched on the server and bounded (risk register SCL-10): the page
        // used to ship every employee in scope, and all their cards.
        $term = mb_substr(trim((string) request()->query('q', '')), 0, 60);
        $limit = max(1, (int) config('id_cards.request_picker_limit', 1000));
        $like = ci_like_operator();

        $employees = Employee::query()
            ->whereHas('currentAssignment', fn ($query) => $this->organizationScopeService->applyOrganizationScope($query, request()->user()))
            ->with('currentAssignment.organization')
            ->where('status', 'active')
            ->when($term !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('employee_number', $like, addcslashes($term, '%_\\').'%')
                ->orWhere('full_name', $like, '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('name_en', $like, '%'.addcslashes($term, '%_\\').'%')
                ->orWhereHas('currentAssignment.organization', fn ($org) => $org
                    ->where('name_en', $like, '%'.addcslashes($term, '%_\\').'%')
                    ->orWhere('name_am', $like, '%'.addcslashes($term, '%_\\').'%'))))
            ->orderBy('full_name')
            ->orderBy('id')
            ->limit($limit + 1)
            ->get(['id', 'employee_number', 'full_name', 'status', 'current_assignment_id']);
        $truncated = $employees->count() > $limit;
        $employees = $employees->take($limit)->values();

        $cards = IdCard::query()->whereIn('employee_id', $employees->modelKeys())->get()->groupBy('employee_id');
        $pending = CardRequest::query()->whereIn('employee_id', $employees->modelKeys())
            ->whereIn('status', $eligibility->pendingStatuses())->pluck('employee_id')->flip();
        $employees->each(function (Employee $employee) use ($eligibility, $cards, $pending): void {
            $employee->setAttribute('eligible_request_types', array_values(array_map(
                fn (CardRequestType $type) => $type->value,
                array_filter(CardRequestType::cases(), fn (CardRequestType $type) => $eligibility->allows($employee, $type, $cards->get($employee->id, collect()), $pending->has($employee->id))),
            )));
        });

        return Inertia::render('CardRequests/Create', [
            'employees' => $employees,
            'employeesTruncated' => $truncated,
            'filters' => ['q' => $term],
            'requestTypes' => array_column(CardRequestType::cases(), 'value'),
        ]);
    }

    public function store(StoreCardRequestRequest $request, SubmitCardRequestAction $submitCardRequestAction, CardRequestEligibility $eligibility): RedirectResponse
    {
        $requestType = $request->filled('request_type')
            ? CardRequestType::from($request->string('request_type')->toString())
            : CardRequestType::New;

        $employeeIds = $request->validated('employee_ids') ?? [$request->validated('employee_id')];
        $employees = Employee::query()->whereIn('id', $employeeIds)->orderBy('id')->get();
        foreach ($employees as $employee) {
            $this->authorize('requestFor', [CardRequest::class, $employee]);
        }

        DB::transaction(function () use ($employees, $request, $requestType, $submitCardRequestAction, $eligibility): void {
            foreach ($employees as $employee) {
                try {
                    $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
                    $this->authorize('requestFor', [CardRequest::class, $employee]);
                    $cards = IdCard::query()->where('employee_id', $employee->id)->lockForUpdate()->get();
                    $pending = $employee->cardRequests()->whereIn('status', $eligibility->pendingStatuses())->exists();
                    if (! $eligibility->allows($employee, $requestType, $cards, $pending)) {
                        throw new DomainException(__('id-cards.request_type_ineligible'));
                    }
                    $previousCard = $requestType === CardRequestType::New ? null : $eligibility->previousCard($cards);
                    $submitCardRequestAction->execute($employee, $request->user(), $request->input('reason'), $requestType, $previousCard);
                } catch (DomainException $exception) {
                    throw ValidationException::withMessages([
                        $request->has('employee_ids') ? 'employee_ids' : 'employee_id' => $employee->employee_number.': '.$exception->getMessage(),
                    ]);
                }
            }
        });

        return redirect()->route('card-requests.index')->with('success', __('id-cards.request_submitted'));
    }

    public function show(CardRequest $cardRequest): Response
    {
        $this->authorize('view', $cardRequest);

        // Only what the page shows: the employee's identity and placement, and each
        // actor's name (never a user's email, phone, login or 2FA details).
        $cardRequest->load([
            'employee:id,employee_number,first_name,middle_name,last_name,full_name,name_en,status,photo_path,current_assignment_id',
            'employee.currentAssignment.organization',
            'employee.currentAssignment.position',
            'requester:id,name',
            'reviewer:id,name',
            'approver:id,name',
            'rejecter:id,name',
            'canceller:id,name',
            'previousCard',
            'cards',
        ]);

        $payload = $cardRequest->toArray();
        // The page reads each actor as {id, name} under its column name.
        foreach (['requested_by' => 'requester', 'reviewed_by' => 'reviewer', 'approved_by' => 'approver', 'rejected_by' => 'rejecter', 'cancelled_by' => 'canceller'] as $column => $relation) {
            $payload[$column] = $cardRequest->{$relation}?->only(['id', 'name']);
        }

        $user = request()->user();

        return Inertia::render('CardRequests/Show', [
            'cardRequest' => $payload,
            'can' => [
                'view' => $user?->can('view', $cardRequest),
                'verify' => $user?->can('verify', $cardRequest),
                'approve' => $user?->can('approve', $cardRequest),
                'reject' => $user?->can('reject', $cardRequest),
                'cancel' => $user?->can('cancel', $cardRequest),
            ],
        ]);
    }

    public function verify(VerifyCardRequestRequest $request, CardRequest $cardRequest, VerifyCardRequestDataAction $action): RedirectResponse
    {
        $action->execute($cardRequest, $request->user(), $request->input('notes'));

        return back()->with('success', __('id-cards.request_verified'));
    }

    public function approve(ApproveCardRequestRequest $request, CardRequest $cardRequest, ApproveCardRequestAction $action): RedirectResponse
    {
        $action->execute($cardRequest, $request->user(), $request->input('notes'));

        return back()->with('success', __('id-cards.request_approved'));
    }

    public function reject(RejectCardRequestRequest $request, CardRequest $cardRequest, RejectCardRequestAction $action): RedirectResponse
    {
        $action->execute($cardRequest, $request->user(), $request->string('rejection_reason')->toString());

        return back()->with('success', __('id-cards.request_rejected'));
    }

    public function cancel(CancelCardRequestRequest $request, CardRequest $cardRequest, CancelCardRequestAction $action): RedirectResponse
    {
        $action->execute($cardRequest, $request->user(), $request->input('cancellation_reason'));

        return back()->with('success', __('id-cards.request_cancelled'));
    }
}
