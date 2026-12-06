<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DisabilityType;
use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Enums\MaritalStatus;
use App\Models\Concerns\HasIntegrationEvents;
use App\Models\Concerns\HasUuidPrimaryKey;
use App\Observers\EmployeeDuplicateFlagObserver;
use App\Support\Identity\NationalId;
use App\Support\Security\NationalIdHash;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Entitlements\Contracts\ReadModels\EntitlementRecord;
use Modules\Feedback\Contracts\Data\FeedbackTokenStatus;
use Modules\Feedback\Contracts\ReadModels\EmployeeFeedbackTokenRecord;
use Modules\Feedback\Contracts\ReadModels\ServiceFeedbackRecord;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Contracts\ReadModels\CardRequestRecord;
use Modules\IdCards\Contracts\ReadModels\IdCardRecord;
use Modules\Transfer\Contracts\ReadModels\TransferApplicationRecord;

class Employee extends Model
{
    use HasIntegrationEvents;
    use HasUuidPrimaryKey;

    protected static function booted(): void
    {
        // After the integration-event projector, as before (both run once booting is over).
        static::whenBooted(fn () => static::observe(EmployeeDuplicateFlagObserver::class));

        // The employee record holds the national ID (ADR 0058): a linked user
        // account carries a copy, kept in step here so the two never differ.
        static::saved(function (Employee $employee): void {
            if ($employee->wasChanged('national_id_hash') || ($employee->wasRecentlyCreated && $employee->national_id_hash !== null)) {
                $employee->syncNationalIdToUsers();
            }
        });
    }

    /** Copy this employee's national ID to the user accounts linked to it, unless another account already holds it. */
    public function syncNationalIdToUsers(): void
    {
        $hash = $this->national_id_hash;
        $holder = $hash !== null
            ? User::query()->where('national_id_hash', $hash)->where(fn ($q) => $q->whereNull('employee_id')->orWhere('employee_id', '!=', $this->getKey()))->exists()
            : false;
        if ($holder) {
            return;
        }

        User::query()->where('employee_id', $this->getKey())->get()->each(function (User $user): void {
            if ($user->national_id_hash !== $this->national_id_hash) {
                $user->national_id = $this->national_id;
                $user->national_id_hash = $this->national_id_hash;
                $user->saveQuietly();
            }
        });
    }

    public function isNationalIdVerified(): bool
    {
        return $this->national_id_verified_at !== null;
    }

    protected $fillable = [
        'employee_number',
        'current_assignment_id',
        'first_name',
        'middle_name',
        'last_name',
        'full_name',
        'name_en',
        'national_id',
        'national_id_hash',
        'national_id_type',
        'date_of_birth',
        'gender',
        'nationality',
        'nationality_en',
        'pension_number',
        'ethnicity',
        'employment_type',
        'marital_status',
        'education_level_id',
        'field_of_study',
        'has_disability',
        'disability_type',
        'service_start_date',
        'phone',
        'email',
        'address',
        'emergency_contact_name',
        'emergency_contact_name_en',
        'emergency_contact_phone',
        'emergency_contact_relationship',
        'preferred_language',
        'notification_preferences',
        'photo_path',
        'signature_path',
        'status',
        'data_quality_score',
        'metadata',
        'is_demo',
    ];

    protected $hidden = [
        'national_id',
        'national_id_hash',
        'fayda_sub',
        'fayda_sub_hash',
        // A declared disability is health data: shown only through
        // EmployeeDetailResource to holders of employees.viewPii.
        'has_disability',
        'disability_type',
    ];

    protected $appends = ['photo_url'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'status' => EmployeeStatus::class,
            'employment_type' => EmploymentType::class,
            'marital_status' => MaritalStatus::class,
            'has_disability' => 'bool',
            'disability_type' => DisabilityType::class,
            'service_start_date' => 'date:Y-m-d',
            'data_quality_score' => 'float',
            'metadata' => 'array',
            'notification_preferences' => 'array',
            'is_demo' => 'bool',
            'fayda_sub' => 'encrypted',
            'national_id_verified_at' => 'datetime',
        ];
    }

    public function getNationalIdAttribute(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        try {
            return decrypt($value);
        } catch (DecryptException) {
            return (string) $value;
        }
    }

    public function setNationalIdAttribute(mixed $value): void
    {
        $plain = NationalId::normalize($value);
        $hash = $plain !== null ? NationalIdHash::of($plain) : null;

        // A different number is no longer the one that was verified.
        if (($this->attributes['national_id_hash'] ?? null) !== $hash && ($this->attributes['national_id_verified_at'] ?? null) !== null) {
            $this->attributes['national_id_verified_at'] = null;
            $this->attributes['national_id_verified_method'] = null;
            $this->attributes['national_id_verified_by'] = null;
        }

        $this->attributes['national_id'] = $plain !== null ? encrypt($plain) : null;
        $this->attributes['national_id_hash'] = $hash;
        $this->attributes['national_id_type'] = NationalId::type($plain);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if ($this->photo_path && str_starts_with($this->photo_path, 'employee-photos/')) {
            return route('employees.private-photo', $this, false);
        }

        return $this->photo_path ? '/storage/'.$this->photo_path : null;
    }

    /**
     * The full name as the ID card prints it in English: the English name
     * column, then the imported English name, then the primary name.
     */
    public function fullNameEn(): ?string
    {
        return $this->name_en ?: ($this->metadata['name_en'] ?? $this->full_name);
    }

    /** The full name as the ID card prints it in Amharic. */
    public function fullNameAm(): ?string
    {
        return $this->metadata['name_am'] ?? ($this->full_name ?: $this->name_en);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class);
    }

    public function educationLevel(): BelongsTo
    {
        return $this->belongsTo(EducationLevel::class);
    }

    public function currentAssignment(): BelongsTo
    {
        return $this->belongsTo(EmployeeAssignment::class, 'current_assignment_id');
    }

    public function cardRequests(): HasMany
    {
        return $this->hasMany(CardRequestRecord::class);
    }

    /** The card that is valid today, as the ID card module publishes it (read-only). */
    public function activeIdCard(): HasOne
    {
        return $this->hasOne(IdCardRecord::class)
            ->where('status', CardStatus::Active)
            ->whereNull('revoked_at')
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhereDate('expires_at', '>=', today()->toDateString());
            })
            ->orderByDesc('activated_at')
            ->orderByDesc('created_at');
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(EntitlementRecord::class, 'employee_id');
    }

    public function employeeDuplicateFlags(): HasMany
    {
        return $this->hasMany(EmployeeDuplicateFlag::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(EmployeeTransfer::class);
    }

    public function transferApplications(): HasMany
    {
        return $this->hasMany(TransferApplicationRecord::class, 'employee_id');
    }

    public function feedbackTokens(): HasMany
    {
        return $this->hasMany(EmployeeFeedbackTokenRecord::class);
    }

    /** The token currently printed on this employee's feedback QR, if any. */
    public function activeFeedbackToken(): HasOne
    {
        // Ordered, not latestOfMany(): that compares keys with MAX(id), and
        // PostgreSQL has no MAX for uuid columns.
        return $this->hasOne(EmployeeFeedbackTokenRecord::class)
            ->where('status', FeedbackTokenStatus::Active->value)
            ->latest('created_at')
            ->latest('id');
    }

    public function serviceFeedback(): HasMany
    {
        return $this->hasMany(ServiceFeedbackRecord::class);
    }

    public function currentOrganization(): HasManyThrough
    {
        return $this->hasManyThrough(
            Organization::class,
            EmployeeAssignment::class,
            'employee_id',
            'id',
            'id',
            'organization_id',
        );
    }
}
