<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileStatus;

/**
 * One person's personnel file, for life (ADR 0059): an employee of the system,
 * or an archive-only holder who left before the system existed. The custodian
 * is the institution that holds the paper and the only one that changes it.
 */
class PersonnelFile extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'personnel_files';

    protected $fillable = [
        'file_number', 'employee_id', 'holder_name', 'holder_name_en', 'holder_employee_number', 'status',
        'custodian_organization_id', 'last_organization_id', 'opened_on', 'closure_reason', 'closed_on',
        'closure_note', 'closed_by', 'location_room', 'location_shelf', 'location_box', 'note',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'opened_on' => 'date:Y-m-d',
            'closed_on' => 'date:Y-m-d',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === PersonnelFileStatus::ACTIVE;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'custodian_organization_id');
    }

    public function lastOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'last_organization_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PersonnelFileDocument::class, 'personnel_file_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(PersonnelFileMovement::class, 'personnel_file_id');
    }

    /** The movement on its way now (at most one, PersonnelFileService guarantees it). */
    public function openMovements(): HasMany
    {
        return $this->hasMany(PersonnelFileMovement::class, 'personnel_file_id')->where('status', PersonnelFileStatus::IN_TRANSIT);
    }

    public function openMovement(): ?PersonnelFileMovement
    {
        return $this->openMovements->first();
    }

    /**
     * The required document types (in use) this file holds no current
     * document of, in their order.
     *
     * @return Collection<int, PersonnelFileDocumentType>
     */
    public function missingRequiredTypes(): Collection
    {
        return PersonnelFileDocumentType::query()
            ->where('is_required', true)->where('is_active', true)
            ->whereNotIn('id', PersonnelFileDocument::query()->select('document_type_id')
                ->where('personnel_file_id', $this->id)->whereNull('superseded_by_id')->whereNull('removed_at'))
            ->orderBy('sort_order')->orderBy('name_en')
            ->get();
    }
}
