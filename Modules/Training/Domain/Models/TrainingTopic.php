<?php

declare(strict_types=1);

namespace Modules\Training\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A training subject the training unit offers on the needs collection form
 * (ADR 0069 §3a). An institution picks one, or writes its own when the list
 * does not have what it needs.
 *
 * @property string $id
 * @property string $title
 * @property string $category
 * @property string|null $description
 * @property bool $is_active
 */
class TrainingTopic extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'training_topics';

    protected $fillable = ['title', 'category', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function needs(): HasMany
    {
        return $this->hasMany(TrainingNeed::class, 'topic_id');
    }
}
