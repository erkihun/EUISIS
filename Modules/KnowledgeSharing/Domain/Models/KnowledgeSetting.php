<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

/** The one row of city-wide knowledge-sharing settings. */
class KnowledgeSetting extends Model
{
    use HasUuidPrimaryKey;

    public const DEFAULT_REVIEW_DAYS = 5;

    protected $table = 'shared_knowledge_settings';

    protected $fillable = ['review_days', 'updated_by'];

    protected function casts(): array
    {
        return ['review_days' => 'integer'];
    }

    public static function current(): self
    {
        return self::query()->orderBy('created_at')->first() ?? self::query()->create(['review_days' => self::DEFAULT_REVIEW_DAYS]);
    }
}
