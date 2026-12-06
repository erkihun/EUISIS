<?php

declare(strict_types=1);

namespace Modules\IdCards\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\User;
use App\Support\Rbac\RoleBypassRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\IdCards\Contracts\Data\CardRequestStatus;
use Modules\IdCards\Contracts\Data\CardRequestType;

class CardRequest extends Model implements RoleBypassRule
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'employee_id',
        'requested_by',
        'reviewed_by',
        'approved_by',
        'rejected_by',
        'cancelled_by',
        'request_type',
        'status',
        'request_reason',
        'verification_notes',
        'rejection_reason',
        'cancellation_reason',
        'notes',
        'previous_card_id',
        'submitted_at',
        'verified_at',
        'approved_at',
        'rejected_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CardRequestStatus::class,
            'request_type' => CardRequestType::class,
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * What a Super Admin's bypass may not do here: approve the request they
     * submitted themselves (the policy decides), or take a step the workflow
     * state no longer allows (refused).
     */
    public function roleBypassVerdict(User $user, string $ability): ?bool
    {
        if ($ability === 'approve' && $this->isRequestedBy($user)) {
            return null;
        }
        if (in_array($ability, ['verify', 'approve', 'reject', 'cancel'], true) && ! $this->allowsStep($ability)) {
            return false;
        }

        return true;
    }

    /** Whether the given user submitted this request (segregation of duties for approval). */
    public function isRequestedBy(User $user): bool
    {
        return $this->requested_by !== null && (string) $this->requested_by === (string) $user->getKey();
    }

    /**
     * The workflow state allows this step: verify a submitted request, approve
     * a submitted or verified one, reject or cancel any that is not closed.
     * A state rule, not a permission, so it binds a Super Admin too.
     */
    public function allowsStep(string $step): bool
    {
        $closed = in_array($this->status, [CardRequestStatus::Approved, CardRequestStatus::Rejected, CardRequestStatus::Cancelled], true);

        return match ($step) {
            'verify' => $this->status === CardRequestStatus::Submitted,
            'approve' => in_array($this->status, [CardRequestStatus::Submitted, CardRequestStatus::Verified], true),
            'reject', 'cancel' => ! $closed,
            default => true,
        };
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function previousCard(): BelongsTo
    {
        return $this->belongsTo(IdCard::class, 'previous_card_id');
    }

    public function cards(): HasMany
    {
        return $this->hasMany(IdCard::class);
    }
}
