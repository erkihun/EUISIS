<?php

declare(strict_types=1);

namespace Modules\Court\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Court\Application\Services\DecisionCopies;
use Modules\Court\Domain\Models\Decision;
use Modules\Court\Domain\Models\DecisionCopy;
use Modules\Court\Http\Controllers\Controller;

/**
 * The registry records the day the copy of a decision reached a side (ADR 0050).
 * The route asks for `court.decision.copy.record`.
 */
class DecisionCopyController extends Controller
{
    public function __construct(private readonly DecisionCopies $copies) {}

    public function store(Request $request, Decision $decision): RedirectResponse
    {
        $data = $request->validate([
            'party' => ['required', Rule::in(DecisionCopy::PARTIES)],
            'delivered_on' => ['required', 'date'],
            'method' => ['required', Rule::in(DecisionCopy::STAFF_METHODS)],
            'recipient_name' => ['nullable', 'string', 'max:191'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->copies->record($decision, $request->user(), $data);

        return redirect()->route('court.decisions.show', $decision)->with('success', __('court::decision_copies.flash.recorded'));
    }
}
