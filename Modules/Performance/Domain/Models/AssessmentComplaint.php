<?php

declare(strict_types=1);

namespace Modules\Performance\Domain\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An institution's written complaint about its assessment, decided within the set days (Directive 177/2017, Article 40). */
class AssessmentComplaint extends Model
{
    use HasUuidPrimaryKey;

    public const OPEN = 'OPEN';

    public const UPHELD = 'UPHELD';

    public const REJECTED = 'REJECTED';

    protected $table = 'performance_assessment_complaints';

    protected $fillable = ['assessment_id', 'reason', 'filed_by', 'filed_at', 'decision_due_on', 'status', 'decision_note', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['filed_at' => 'datetime', 'decision_due_on' => DateOnly::class, 'decided_at' => 'datetime'];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(InstitutionAssessment::class, 'assessment_id');
    }

    public function filer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'filed_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
