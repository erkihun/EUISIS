<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

/** A subject knowledge is filed under. Switched off, it stays on what already carries it. */
class KnowledgeCategory extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'shared_knowledge_categories';

    protected $fillable = ['name_am', 'name_en', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }
}
