<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file of one version. A new version keeps the earlier files, so several rows may name one stored file. */
class KnowledgeAttachment extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'shared_knowledge_attachments';

    protected $fillable = ['revision_id', 'disk', 'path', 'original_name', 'mime_type', 'size_bytes'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(KnowledgeRevision::class, 'revision_id');
    }
}
