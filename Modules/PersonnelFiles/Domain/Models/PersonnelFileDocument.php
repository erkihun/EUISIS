<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One scanned document of a personnel file. Never deleted: a replacement
 * supersedes it, a removal hides it with a reason (ADR 0059).
 */
class PersonnelFileDocument extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'personnel_file_documents';

    protected $fillable = [
        'personnel_file_id', 'document_type_id', 'title', 'reference_number', 'document_date', 'page_count',
        'disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'sha256', 'organization_id', 'uploaded_by',
        'superseded_by_id', 'superseded_at', 'removed_at', 'removed_by', 'removal_reason', 'note',
    ];

    protected function casts(): array
    {
        return [
            'document_date' => 'date:Y-m-d',
            'superseded_at' => 'datetime',
            'removed_at' => 'datetime',
            'page_count' => 'integer',
            'size_bytes' => 'integer',
        ];
    }

    /** The documents that make up the file now: neither replaced nor removed. */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('superseded_by_id')->whereNull('removed_at');
    }

    public function isCurrent(): bool
    {
        return $this->superseded_by_id === null && $this->removed_at === null;
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(PersonnelFile::class, 'personnel_file_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(PersonnelFileDocumentType::class, 'document_type_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function remover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by');
    }
}
