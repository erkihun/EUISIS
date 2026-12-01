<?php

declare(strict_types=1);

namespace Modules\Court\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The day the copy of a decision reached one side of the case (ADR 0050):
 * handed over at the court, sent with a letter, or taken by the party in the
 * portal. One row per decision and side.
 */
class DecisionCopy extends Model
{
    /** The two sides of a case: the appellant (applicant) and the respondent institution's representative. */
    public const PARTIES = ['applicant', 'respondent'];

    /** `system` is recorded when the party downloads the decision in the portal; staff record the other two. */
    public const METHODS = ['in_person', 'letter', 'system'];

    public const STAFF_METHODS = ['in_person', 'letter'];

    protected $table = 'court_decision_copies';

    protected $fillable = ['decision_id', 'party', 'delivered_on', 'method', 'recipient_name', 'note', 'recorded_by_user_id'];

    protected function casts(): array
    {
        return ['delivered_on' => 'date:Y-m-d'];
    }

    public function decision(): BelongsTo
    {
        return $this->belongsTo(Decision::class, 'decision_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(CourtStaffMember::class, 'recorded_by_user_id');
    }
}
