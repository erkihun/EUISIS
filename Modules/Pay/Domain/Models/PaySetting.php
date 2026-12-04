<?php

declare(strict_types=1);

namespace Modules\Pay\Domain\Models;

use Illuminate\Database\Eloquent\Model;

/** One setting of the module: a key and a JSON value (the rates, ADR 0054 decision 6). */
class PaySetting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
