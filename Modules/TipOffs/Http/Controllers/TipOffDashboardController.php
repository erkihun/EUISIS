<?php

declare(strict_types=1);

namespace Modules\TipOffs\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Feedback\Contracts\Data\PublicTipType;
use Modules\Feedback\Contracts\PublicCaseDashboard;
use Modules\TipOffs\Application\Services\TipOffInsights;
use Modules\TipOffs\Domain\Models\TipOff;

/** The Tip-offs module's dashboard (owner request 2026-11-08, ADR 0032), with its own page and the past year's breakdowns since 2026-12-03. */
final class TipOffDashboardController extends Controller
{
    private const STATUS_ORDER = ['pending', 'unrouted', 'assigned', 'under_review', 'accepted', 'not_adopted', 'reviewed', 'resolved', 'closed'];

    public function __construct(private readonly PublicCaseDashboard $cases, private readonly TipOffInsights $insights) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasAnyPermission(['service_feedback.tip_offs.view']), 403);
        $query = fn () => $this->cases->scope(TipOff::query(), $user);

        // Tip-off type: the two kinds, and rows from before types existed in their own bucket.
        $byType = $query()->selectRaw("COALESCE(tip_type, '".PublicTipType::UNCLASSIFIED_LEGACY."') AS bucket, COUNT(*) AS total")->groupBy('bucket')->pluck('total', 'bucket');
        $byTipType = ['total' => (int) $byType->sum()];
        foreach ([...PublicTipType::values(), PublicTipType::UNCLASSIFIED_LEGACY] as $bucket) {
            $byTipType[$bucket] = (int) ($byType[$bucket] ?? 0);
        }

        return Inertia::render('TipOffs/Dashboard', [
            'type' => 'suggestion',
            ...$this->cases->build($query, $user, self::STATUS_ORDER),
            'byTipType' => $byTipType,
            'insights' => $this->insights->build($query),
            'canManageRouting' => $user->hasAnyPermission(['service_feedback.manage_routing']),
        ]);
    }
}
