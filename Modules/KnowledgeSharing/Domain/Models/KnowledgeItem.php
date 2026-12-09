<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One piece of shared knowledge. The text lives in its versions
 * (KnowledgeRevision); the item says who shares it, in whose name, and which
 * version readers see. Readers see it only while a version is published and
 * the item has not been taken down.
 */
class KnowledgeItem extends Model
{
    use HasUuidPrimaryKey;

    public const AS_INDIVIDUAL = 'individual';

    public const AS_INSTITUTION = 'institution';

    protected $table = 'shared_knowledge_items';

    protected $fillable = [
        'reference_number', 'author_user_id', 'organization_id', 'shared_as', 'latest_revision_id', 'published_revision_id',
        'title', 'summary', 'category_id', 'language', 'first_published_at', 'published_at',
        'removed_at', 'removed_by', 'removal_reason', 'view_count', 'helpful_count',
    ];

    protected function casts(): array
    {
        return [
            'first_published_at' => 'datetime',
            'published_at' => 'datetime',
            'removed_at' => 'datetime',
            'view_count' => 'integer',
            'helpful_count' => 'integer',
        ];
    }

    /** What readers may see: an approved version, not taken down. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNotNull('shared_knowledge_items.published_revision_id')->whereNull('shared_knowledge_items.removed_at');
    }

    public function isVisible(): bool
    {
        return $this->published_revision_id !== null && $this->removed_at === null;
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(KnowledgeCategory::class, 'category_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(KnowledgeRevision::class, 'item_id');
    }

    public function latestRevision(): BelongsTo
    {
        return $this->belongsTo(KnowledgeRevision::class, 'latest_revision_id');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(KnowledgeRevision::class, 'published_revision_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(KnowledgeReport::class, 'item_id');
    }

    public function remover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by');
    }
}
