<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of document a personnel file holds; kept in settings (ADR 0059).
 *
 * is_required: every active file should hold one (shown as missing; may block closing).
 * is_confidential: opened only by the custodian's records staff and the central unit.
 * requires_reference / requires_date: asked for when a document of this type is scanned.
 */
class PersonnelFileDocumentType extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'personnel_file_document_types';

    protected $fillable = ['code', 'name_en', 'name_am', 'sort_order', 'is_active', 'is_required', 'is_confidential', 'requires_reference', 'requires_date'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_required' => 'boolean',
            'is_confidential' => 'boolean',
            'requires_reference' => 'boolean',
            'requires_date' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
