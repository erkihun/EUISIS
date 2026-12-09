<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeStatus;

/**
 * One version of an item's text and files, and what the central reviewer
 * decided about it. A published item that is changed gets a new version; the
 * published one stays in front of readers until the new one is approved.
 */
class KnowledgeRevision extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'shared_knowledge_revisions';

    protected $fillable = [
        'item_id', 'number', 'title', 'summary', 'body', 'category_id', 'language', 'status',
        'submitted_at', 'due_at', 'reviewed_by', 'reviewed_at', 'review_comment', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => KnowledgeStatus::class,
            'number' => 'integer',
            'submitted_at' => 'datetime',
            'due_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(KnowledgeItem::class, 'item_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(KnowledgeCategory::class, 'category_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(KnowledgeAttachment::class, 'revision_id')->orderBy('created_at')->orderBy('id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
