<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Modules\IdCards\Application\Services\IdCardPrintSnapshotService;
use Modules\IdCards\Domain\Models\IdCard;
use Modules\IdCards\Domain\Models\IdCardPrintSnapshot;

/**
 * The reprint queue: cards whose printed details no longer match the
 * employee's record, and the print preparation that clears the flag.
 * (Before ADR 0056 these actions sat in the employee portal review controller.)
 */
class CardReprintController extends Controller
{
    public function reprints(Request $request, OrganizationScopeService $scope)
    {
        $this->authorize('viewAny', IdCard::class);
        $query = IdCard::query()->where('is_current', true)->where('reprint_required', true)->with('employee.currentAssignment.organization');
        if (! $scope->isUnrestricted($request->user())) {
            $query->whereHas('employee.currentAssignment', fn ($q) => $scope->applyOrganizationScope($q, $request->user()));
        }
        $cards = $query->orderBy('reprint_required_at')->paginate(25)->through(fn ($card) => [
            'id' => $card->id, 'employee' => $card->employee->full_name, 'employee_number' => $card->employee->employee_number,
            'card_number' => $card->card_number, 'status' => $card->status->value,
            'changed_fields' => array_map(fn ($field) => __('employee-portal.fields.'.$field), $card->reprint_reasons ?? []),
            'changed_at' => $card->reprint_required_at?->toDateString(), 'can_print' => $request->user()->can('reprint', $card),
        ]);

        return Inertia::render('IdCards/ReprintQueue', ['cards' => $cards, 'labels' => __('employee-portal')]);
    }

    public function prepare(Request $request, IdCard $card, IdCardPrintSnapshotService $prints)
    {
        $data = $request->validate(['orientation' => ['nullable', 'in:portrait,landscape']]);
        $snapshot = $prints->prepare($card, $request->user(), $data['orientation'] ?? null);

        return to_route('id-cards.print-preparation', [$card, $snapshot]);
    }

    public function preparation(Request $request, IdCard $card, IdCardPrintSnapshot $snapshot)
    {
        $this->authorize('view', $card);
        abort_unless($snapshot->id_card_id === $card->id, 404);

        return Inertia::render('IdCards/PrintPreparation', ['card' => ['id' => $card->id, 'card_number' => $card->card_number], 'snapshot' => ['id' => $snapshot->id, 'orientation' => $snapshot->orientation, 'width_mm' => (float) $snapshot->width_mm, 'height_mm' => (float) $snapshot->height_mm, 'confirmed' => $snapshot->printed_at !== null], 'labels' => __('employee-portal')]);
    }

    public function artifact(Request $request, IdCard $card, IdCardPrintSnapshot $snapshot, string $side)
    {
        $this->authorize('view', $card);
        abort_unless($snapshot->id_card_id === $card->id && in_array($side, ['front', 'back'], true), 404);

        return Storage::disk('local')->response($snapshot->artifact_path.'-'.$side.'.svg', null, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function confirm(Request $request, IdCard $card, IdCardPrintSnapshot $snapshot, IdCardPrintSnapshotService $prints)
    {
        $request->validate(['printed_successfully' => ['required', 'accepted']]);
        $prints->confirm($card, $snapshot, $request->user());

        return back()->with('success', __('employee-portal.saved'));
    }
}
