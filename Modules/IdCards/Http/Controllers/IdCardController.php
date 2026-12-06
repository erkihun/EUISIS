<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Controllers;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Employees\EmployeeGradeResolver;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\IdCards\Application\Actions\ActivateCardAction;
use Modules\IdCards\Application\Actions\IssueCardAction;
use Modules\IdCards\Application\Actions\ReinstateCardAction;
use Modules\IdCards\Application\Actions\ReplaceCardAction;
use Modules\IdCards\Application\Actions\ReportLostOrDamagedCardAction;
use Modules\IdCards\Application\Actions\RevokeCardAction;
use Modules\IdCards\Application\Actions\SuspendCardAction;
use Modules\IdCards\Application\Services\CardQrPayloadService;
use Modules\IdCards\Application\Services\Nfc\NfcAccess;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;
use Modules\IdCards\Http\Requests\ActivateCardRequest;
use Modules\IdCards\Http\Requests\IssueCardRequest;
use Modules\IdCards\Http\Requests\ReinstateCardRequest;
use Modules\IdCards\Http\Requests\ReplaceCardRequest;
use Modules\IdCards\Http\Requests\ReportDamagedCardRequest;
use Modules\IdCards\Http\Requests\ReportLostCardRequest;
use Modules\IdCards\Http\Requests\RevokeCardRequest;
use Modules\IdCards\Http\Requests\SuspendCardRequest;
use Modules\IdCards\Http\Resources\IdCardResource;

class IdCardController extends Controller
{
    public function index(Request $request, OrganizationScopeService $scopeService): Response
    {
        $this->authorize('viewAny', IdCard::class);

        $allowedOrgIds = $scopeService->accessibleOrganizationIds($request->user());

        $baseQuery = IdCard::query()
            ->with([
                'employee.currentAssignment.organization',
                'employee.currentAssignment.organizationUnit',
                'employee.currentAssignment.position',
            ])
            // A scoped user is always filtered — an empty (e.g. expired) scope
            // means no cards, never every card in the city (risk SEC-5).
            ->when(
                ! $scopeService->isUnrestricted($request->user()),
                fn ($q) => $q->whereHas(
                    'employee.currentAssignment',
                    fn ($aq) => $aq->whereIn('organization_id', $allowedOrgIds)
                )
            );

        $summary = [
            'total' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where('status', CardStatus::Active)->count(),
            'pending' => (clone $baseQuery)->where('status', CardStatus::PendingPrint)->count(),
            'expired' => (clone $baseQuery)->where('status', CardStatus::Expired)->count(),
            'revoked' => (clone $baseQuery)->where('status', CardStatus::Revoked)->count(),
            'lost' => (clone $baseQuery)->where('status', CardStatus::Lost)->count(),
            'suspended' => (clone $baseQuery)->where('status', CardStatus::Suspended)->count(),
        ];

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:40'],
            'organization_id' => ['nullable', 'uuid'],
            'issued_from' => ['nullable', 'date_format:Y-m-d'],
            'expires_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $cards = $baseQuery
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($nested) use ($search): void {
                    $nested->whereLike('card_number', "%{$search}%", caseSensitive: false)
                        ->orWhereHas('employee', fn ($employee) => $employee
                            ->whereLike('employee_number', "%{$search}%", caseSensitive: false)
                            ->orWhereLike('first_name', "%{$search}%", caseSensitive: false)
                            ->orWhereLike('middle_name', "%{$search}%", caseSensitive: false)
                            ->orWhereLike('last_name', "%{$search}%", caseSensitive: false));
                });
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['organization_id'] ?? null, fn ($query, string $organizationId) => $query->whereHas(
                'employee.currentAssignment',
                fn ($assignment) => $assignment->where('organization_id', $organizationId),
            ))
            ->when($filters['issued_from'] ?? null, fn ($query, string $date) => $query->whereDate('issued_at', '>=', $date))
            ->when($filters['expires_to'] ?? null, fn ($query, string $date) => $query->whereDate('expires_at', '<=', $date))
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $organizations = Organization::query()
            ->select(['id', 'name_en', 'name_am'])
            ->when(! $scopeService->isUnrestricted($request->user()), fn ($query) => $query->whereIn('id', $allowedOrgIds))
            ->orderBy('name_en')
            ->get();

        // One pay query for the page's grades, not one per card (ADR 0054, decision 11).
        app(EmployeeGradeResolver::class)->prime($cards->getCollection()->map(fn ($card) => $card->employee));

        return Inertia::render('IdCards/Index', [
            'cards' => IdCardResource::collection($cards),
            'summary' => $summary,
            'filters' => $filters,
            'organizations' => $organizations,
            'can' => [
                'create' => request()->user()?->can('create', IdCard::class),
                'submitRequest' => request()->user()?->can('id-cards.submitRequest') || request()->user()?->can('cards.manage'),
                'createPrintBatch' => request()->user()?->can('id-cards.createPrintBatch') || request()->user()?->can('cards.manage'),
            ],
        ]);
    }

    public function show(IdCard $card, CardQrPayloadService $qrPayloadService): Response
    {
        $this->authorize('view', $card);
        $qrPayloadService->ensurePublicReference($card);

        $card->load([
            'employee.currentAssignment.organization',
            'employee.currentAssignment.position',
            'employee.currentAssignment.organizationUnit',
            'cardRequest.requester',
            'cardRequest.reviewer',
            'cardRequest.approver',
            'previousCard',
            'replacementCard',
            'verifications',
            'issuance.issuer',
            'replacements.newCard',
        ]);

        $user = request()->user();

        $card->makeVisible('qr_payload');

        return Inertia::render('IdCards/Show', [
            'portal_labels' => __('employee-portal'),
            'nfc' => app(NfcAccess::class)->cardPayload($user, $card),
            'card' => [
                ...$card->toArray(),
                'qr_verification_url' => $qrPayloadService->buildStableQrUrl($card),
                'feedback_qr_url' => $card->employee?->activeFeedbackToken?->publicUrl(),
            ],
            'can' => [
                'view' => $user?->can('view', $card),
                'update' => $user?->can('update', $card),
                'print' => $card->status === CardStatus::PendingPrint && $user?->can('print', $card),
                'reprint' => $user?->can('reprint', $card),
                'issue' => $card->status === CardStatus::Printed && $user?->can('issue', $card),
                'activate' => $card->status === CardStatus::Issued && $user?->can('activate', $card),
                'reportLost' => in_array($card->status, [CardStatus::Active, CardStatus::Issued], true) && $user?->can('reportLost', $card),
                'reportDamaged' => in_array($card->status, [CardStatus::Active, CardStatus::Issued], true) && $user?->can('reportDamaged', $card),
                'replace' => in_array($card->status, [CardStatus::Lost, CardStatus::Damaged, CardStatus::Expired, CardStatus::Active], true) && $user?->can('replace', $card),
                'revoke' => ! in_array($card->status, [CardStatus::Revoked, CardStatus::Replaced, CardStatus::Expired], true) && $user?->can('revoke', $card),
                'suspend' => in_array($card->status, SuspendCardAction::SUSPENDABLE, true) && $user?->can('suspend', $card),
                'reinstate' => $card->status === CardStatus::Suspended && $user?->can('reinstate', $card),
                'exportPng' => $user?->can('exportPng', $card),
                'previewSvg' => $user?->can('previewSvg', $card),
            ],
        ]);
    }

    public function preview(IdCard $card, CardQrPayloadService $qrPayloadService): Response
    {
        $this->authorize('view', $card);
        $qrPayloadService->ensurePublicReference($card);

        $card->load([
            'employee.currentAssignment.organization',
            'employee.currentAssignment.organizationUnit',
            'employee.currentAssignment.position',
            'cardRequest',
        ]);

        $user = request()->user();

        $card->makeVisible('qr_payload');

        return Inertia::render('IdCards/Preview', [
            'card' => [
                ...$card->toArray(),
                'qr_verification_url' => $qrPayloadService->buildStableQrUrl($card),
                'feedback_qr_url' => $card->employee?->activeFeedbackToken?->publicUrl(),
            ],
            'can' => [
                'print' => $user?->can('print', $card),
            ],
        ]);
    }

    public function issue(IssueCardRequest $request, IdCard $card, IssueCardAction $issueCardAction): RedirectResponse
    {
        $issueCardAction->execute($card, $request->user(), $request->input('issued_to'), $request->input('received_by'));

        return back()->with('success', __('id-cards.issued_successfully'));
    }

    public function activate(ActivateCardRequest $request, IdCard $card, ActivateCardAction $activateCardAction): RedirectResponse
    {
        $activateCardAction->execute($card, $request->user(), $request->input('notes'));

        return back()->with('success', __('id-cards.activated_successfully'));
    }

    public function reportLost(ReportLostCardRequest $request, IdCard $card, ReportLostOrDamagedCardAction $action): RedirectResponse
    {
        $action->execute($card, 'lost', $request->user(), $request->input('reason'));

        return back()->with('success', __('id-cards.reported_lost'));
    }

    public function reportDamaged(ReportDamagedCardRequest $request, IdCard $card, ReportLostOrDamagedCardAction $action): RedirectResponse
    {
        $action->execute($card, 'damaged', $request->user(), $request->input('reason'));

        return back()->with('success', __('id-cards.reported_damaged'));
    }

    public function replace(ReplaceCardRequest $request, IdCard $card, ReplaceCardAction $replaceCardAction): RedirectResponse
    {
        $replaceCardAction->execute($card, $request->user(), $request->input('reason'));

        return redirect()->route('card-requests.index')->with('success', __('id-cards.replacement_submitted'));
    }

    public function revoke(RevokeCardRequest $request, IdCard $card, RevokeCardAction $revokeCardAction): RedirectResponse
    {
        $revokeCardAction->execute($card, $request->user(), $request->input('reason'));

        return back()->with('success', __('id-cards.revoked_successfully'));
    }

    public function suspend(SuspendCardRequest $request, IdCard $card, SuspendCardAction $suspendCardAction): RedirectResponse
    {
        $suspendCardAction->execute($card, $request->user(), $request->input('reason'));

        return back()->with('success', __('id-cards.suspended_successfully'));
    }

    public function reinstate(ReinstateCardRequest $request, IdCard $card, ReinstateCardAction $reinstateCardAction): RedirectResponse
    {
        $reinstateCardAction->execute($card, $request->user(), $request->input('reason'));

        return back()->with('success', __('id-cards.reinstated_successfully'));
    }

    public function exportAudit(Request $request, IdCard $card, WriteAuditLogAction $writeAuditLogAction): JsonResponse
    {
        $side = $request->input('side', 'front');

        // Direct printing from the browser was removed; a card leaves the
        // system as a PNG export, which is what this records.
        $this->authorize('exportPng', $card);

        $writeAuditLogAction->execute(
            AuditEventType::CardExportedPng,
            $request->user(),
            $card,
            $card->employee?->currentAssignment?->organization_id,
            newValues: [
                'card_number' => $card->card_number,
                'side' => $side,
                'action' => 'export_png',
            ],
        );

        return response()->json(['success' => true]);
    }
}
