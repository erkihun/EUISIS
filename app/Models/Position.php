<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasIntegrationEvents;
use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Entitlements\Contracts\ReadModels\ServiceTypeRecord;

class Position extends Model
{
    use HasIntegrationEvents;
    use HasUuidPrimaryKey;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'organization_unit_id',
        'occupation_id',
        'job_position_code',
        'old_code',
        'title_en',
        'title_am',
        'bpr_name',
        'code',
        'description_en',
        'description_am',
        'grade_level',
        'job_family',
        'is_active',
        'is_unit_head',
        'locked_at',
        'locked_by',
        'unlocked_at',
        'unlocked_by',
        'unlock_reason',
        'effective_from',
        'effective_to',
        'metadata',
        'deleted_by',
        'deletion_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
            'is_unit_head' => 'bool',
            'locked_at' => 'datetime',
            'unlocked_at' => 'datetime',
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
            'metadata' => 'array',
        ];
    }

    /**
     * Services this position provides to the public.
     *
     * The pivot carries the position-local service number and the flags that
     * decide whether a service appears on the feedback form and counts toward
     * performance evaluation.
     */
    public function serviceTypes(): BelongsToMany
    {
        return $this->belongsToMany(ServiceTypeRecord::class, 'position_service_type', 'position_id', 'service_type_id')
            ->withPivot(['id', 'service_no', 'is_active', 'is_performance_evaluation_enabled', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order')
            ->orderByPivot('service_no');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    public function occupation(): BelongsTo
    {
        return $this->belongsTo(Occupation::class);
    }

    public function profiles(): HasMany
    {
        return $this->hasMany(PositionProfile::class);
    }

    public function jobDescriptions(): HasMany
    {
        return $this->hasMany(JobDescription::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(PositionMovement::class)->latest('moved_at');
    }

    public function isSelectable(?Carbon $onDate = null): bool
    {
        $onDate ??= now();

        if (! $this->is_active) {
            return false;
        }

        if ($this->effective_from !== null && $this->effective_from->isAfter($onDate)) {
            return false;
        }

        return ! ($this->effective_to !== null && $this->effective_to->isBefore($onDate));
    }
}
