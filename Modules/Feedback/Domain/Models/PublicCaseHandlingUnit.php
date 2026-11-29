<?php

declare(strict_types=1);

namespace Modules\Feedback\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An institution's existing work unit designated to handle public Tip-offs
 * or complaints (ADR 0034): each case type has its own unit. The unit itself stays in the organization
 * structure; this row only says it handles public cases and who serves in it.
 */
class PublicCaseHandlingUnit extends Model
{
    use HasUuidPrimaryKey;

    /** Service feedback, Tip-offs (internal type `suggestion`) and complaints: each module has its own unit. */
    public const CASE_TYPES = ['feedback', 'suggestion', 'complaint'];

    /** Each module's own admin address and route names (ADR 0034): never one shared page. */
    public const ROUTES = [
        'feedback' => 'service-feedback.units',
        'suggestion' => 'tip-offs.units',
        'complaint' => 'public-complaints.units',
    ];

    /**
     * ADR 0035: which hearing of a complaint the unit serves — the complaint
     * committee, the appeal committee (አቤቱታ ሰሚ ኮሚቴ) or the head of the
     * institution's office. Other case types keep first_instance.
     */
    public const STAGES = ['first_instance', 'appeal', 'head_office'];

    /** An institution has one appeal committee and one head's office at a time. */
    public const SINGLE_STAGES = ['appeal', 'head_office'];

    /**
     * ADR 0042: the body an institution handles complaints through — a
     * committee (no work unit, members from anywhere in the institution), a
     * team or a directorate (an existing work unit and its own staff). Each
     * has its own page. Null for Tip-off and feedback units.
     */
    public const COMPLAINT_KINDS = ['committee', 'team', 'directorate'];

    /** The complaint bodies that are a work unit of the institution. */
    public const UNIT_KINDS = ['team', 'directorate'];

    /** The cases that are routed and assigned (rating feedback is reviewed, not routed). */
    public const ROUTED_TYPES = ['suggestion', 'complaint'];

    protected $fillable = [
        'organization_id',
        'organization_unit_id',
        'case_type',
        'stage',
        'kind',
        'name_en',
        'name_am',
        'status',
        'description_en',
        'description_am',
        'created_by',
    ];

    public function members(): HasMany
    {
        return $this->hasMany(PublicCaseHandlingUnitMember::class, 'handling_unit_id');
    }

    /** ADR 0035: an institution committee (complaint, appeal, head's office) with no work unit. */
    public function isCommittee(): bool
    {
        return $this->organization_unit_id === null;
    }

    /**
     * ADR 0042: complaint bodies of one kind. A row saved before the kind
     * existed counts as a committee without a work unit, a team with one.
     */
    public function scopeOfComplaintKind(Builder $query, string $kind): Builder
    {
        return $query->where('case_type', 'complaint')->where(fn (Builder $q) => $q->where('kind', $kind)
            ->when($kind === 'committee', fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->whereNull('kind')->whereNull('organization_unit_id')))
            ->when($kind === 'team', fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->whereNull('kind')->whereNotNull('organization_unit_id'))));
    }

    /** ADR 0042: committee, team or directorate for a complaint body; null for other modules. */
    public function complaintKind(): ?string
    {
        if ($this->case_type !== 'complaint') {
            return null;
        }

        return in_array($this->kind, self::COMPLAINT_KINDS, true) ? (string) $this->kind : ($this->isCommittee() ? 'committee' : 'team');
    }

    public function displayName(string $locale): ?string
    {
        return $locale === 'am' ? ($this->name_am ?: $this->name_en) : ($this->name_en ?: $this->name_am);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
