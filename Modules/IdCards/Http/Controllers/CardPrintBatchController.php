<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\IdCards\Application\Actions\CreatePrintBatchAction;
use Modules\IdCards\Application\Actions\MarkCardPrintedAction;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\CardPrintBatch;
use Modules\IdCards\Domain\Models\IdCard;
use Modules\IdCards\Http\Requests\CreatePrintBatchRequest;
use Modules\IdCards\Http\Requests\MarkBatchPrintedRequest;

class CardPrintBatchController extends Controller
{
    /** Pending cards offered per batch-builder page. */
    private const PRINT_QUEUE_LIMIT = 500;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CardPrintBatch::class);

        $inScope = app(OrganizationScopeService::class)->employeeIdsInScope($request->user());

        // The same filter bar as every other list: search by batch number and status, kept in the query string.
        $status = $request->string('status')->toString();
        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'status' => in_array($status, ['draft', 'printing', 'completed', 'cancelled'], true) ? $status : '',
        ];

        $batches = CardPrintBatch::query()
            ->with(['creator:id,name', 'printer:id,name'])
            // A scoped actor sees only batches whose every card is in scope
            // (the same rule CardPrintBatchPolicy::view applies).
            ->when($inScope !== null, fn ($query) => $query
                ->whereHas('items')
                ->whereDoesntHave('items.card', fn ($card) => $card->whereNotIn('employee_id', $inScope)))
            ->when($filters['search'] !== '', fn ($query) => $query->where('batch_number', ci_like_operator(), '%'.$filters['search'].'%'))
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('PrintBatches/Index', [
            'batches' => $batches,
            'filters' => $filters,
            'can' => [
                'create' => $request->user()?->can('create', CardPrintBatch::class),
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', CardPrintBatch::class);

        $inScope = app(OrganizationScopeService::class)->employeeIdsInScope(request()->user());

        $pending = IdCard::query()
            ->where('status', CardStatus::PendingPrint->value)
            ->when($inScope !== null, fn ($query) => $query->whereIn('employee_id', $inScope));

        // Display fields only, and a bounded queue: a batch is built from the
        // oldest pending cards first, PRINT_QUEUE_LIMIT at a time.
        $pendingCards = (clone $pending)
            ->with([
                'employee:id,employee_number,full_name,name_en,current_assignment_id',
                'employee.currentAssignment:id,organization_id',
                'employee.currentAssignment.organization:id,name_en,name_am',
            ])
            ->orderBy('created_at')
            ->limit(self::PRINT_QUEUE_LIMIT)
            ->get(['id', 'card_number', 'employee_id', 'card_request_id', 'status', 'created_at']);

        return Inertia::render('PrintBatches/Create', [
            'pendingCards' => $pendingCards,
            'pendingTotal' => $pending->count(),
            'queueLimit' => self::PRINT_QUEUE_LIMIT,
        ]);
    }

    public function store(CreatePrintBatchRequest $request, CreatePrintBatchAction $createPrintBatchAction): RedirectResponse
    {
        // CreatePrintBatchRequest already rejects out-of-scope card ids.
        $batch = $createPrintBatchAction->execute($request->input('card_ids'), $request->user());

        // A new batch goes straight to the station, where it is printed.
        return redirect()->route('print-batches.station', $batch)->with('success', __('id-cards.print_batch_created'));
    }

    public function show(CardPrintBatch $batch): Response
    {
        $this->authorize('view', $batch);

        // Display fields only: never card holders' contact or birth data (SEC-9).
        $batch->load([
            'creator:id,name', 'printer:id,name',
            'items.card.employee:id,employee_number,full_name,name_en,current_assignment_id',
            'items.card.employee.currentAssignment:id,organization_id',
            'items.card.employee.currentAssignment.organization:id,name_en,name_am',
        ]);

        $user = request()->user();

        return Inertia::render('PrintBatches/Show', [
            'batch' => $batch,
            'can' => [
                'markPrinted' => $user?->can('markPrinted', $batch),
            ],
            'stationUrl' => route('print-batches.station', $batch),
        ]);
    }

    public function markPrinted(MarkBatchPrintedRequest $request, CardPrintBatch $batch, MarkCardPrintedAction $markCardPrintedAction): RedirectResponse
    {
        $markCardPrintedAction->execute($batch, $request->user(), $request->input('printer_notes'));

        return back()->with('success', __('id-cards.batch_marked_printed'));
    }
}
