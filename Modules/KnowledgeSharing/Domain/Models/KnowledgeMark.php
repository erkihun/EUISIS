<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

/** A reader's "this helped me": one per reader and item. */
class KnowledgeMark extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'shared_knowledge_marks';

    protected $fillable = ['item_id', 'user_id'];
}
