<?php

declare(strict_types=1);

namespace Modules\Court\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The organization unit that is the court (ADR 0049). The unit itself stays in
 * its institution's structure; this row only records that it is the court's
 * work unit and owns the assignments of its staff. One is in force at a time.
 */
class CourtWorkUnit extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'court_work_units';

    protected $fillable = ['organization_id', 'organization_unit_id', 'status', 'created_by'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    /** @return HasMany<CourtWorkUnitMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(CourtWorkUnitMember::class, 'work_unit_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
