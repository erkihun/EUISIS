<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Domain\Models;

use App\Models\Organization;
use App\Models\OrganizationUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The one settings row (ADR 0059): which institution runs the central records
 * and archive unit, and which of its work units that is (one unit of one
 * institution), and the rules every institution works by.
 */
class PersonnelFileSetting extends Model
{
    /** Scan formats: the form's name → the content types accepted and the stored extension. */
    public const FORMATS = [
        'pdf' => ['mimes' => ['application/pdf'], 'extensions' => ['pdf']],
        'jpeg' => ['mimes' => ['image/jpeg'], 'extensions' => ['jpg', 'jpeg']],
        'png' => ['mimes' => ['image/png'], 'extensions' => ['png']],
    ];

    /** The hard ceilings of the rules, whatever the settings say. */
    public const MAX_UPLOAD_MB_CEILING = 50;

    public const MAX_FILES_CEILING = 50;

    public const OVERDUE_DAYS_CEILING = 90;

    /** @var array<string, mixed> */
    protected $attributes = [
        'max_upload_mb' => 20,
        'max_files_per_upload' => 20,
        'reject_duplicate_scans' => true,
        'require_page_count' => false,
        'require_dispatch_reference' => false,
        'transit_overdue_days' => 14,
        'require_documents_to_close' => false,
        'require_required_types_to_close' => false,
    ];

    protected $table = 'personnel_file_settings';

    protected $fillable = [
        'central_organization_id', 'central_unit_id', 'updated_by', 'max_upload_mb', 'max_files_per_upload', 'allowed_formats', 'reject_duplicate_scans',
        'require_page_count', 'require_dispatch_reference', 'transit_overdue_days', 'require_documents_to_close', 'require_required_types_to_close',
    ];

    protected function casts(): array
    {
        return [
            'max_upload_mb' => 'integer',
            'max_files_per_upload' => 'integer',
            'allowed_formats' => 'array',
            'reject_duplicate_scans' => 'boolean',
            'require_page_count' => 'boolean',
            'require_dispatch_reference' => 'boolean',
            'transit_overdue_days' => 'integer',
            'require_documents_to_close' => 'boolean',
            'require_required_types_to_close' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return self::query()->orderBy('id')->first() ?? self::query()->create([]);
    }

    public function centralOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'central_organization_id');
    }

    /** The work unit inside the central institution that is the records and archive unit. */
    public function centralUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class, 'central_unit_id');
    }

    /** @return array<int, string> the format names in force; all of them when none were chosen */
    public function formats(): array
    {
        $chosen = array_values(array_intersect(array_keys(self::FORMATS), (array) ($this->allowed_formats ?? [])));

        return $chosen === [] ? array_keys(self::FORMATS) : $chosen;
    }

    /** @return array<int, string> */
    public function acceptedMimes(): array
    {
        return array_merge(...array_map(static fn (string $f): array => self::FORMATS[$f]['mimes'], $this->formats()));
    }

    /** @return array<int, string> */
    public function acceptedExtensions(): array
    {
        return array_merge(...array_map(static fn (string $f): array => self::FORMATS[$f]['extensions'], $this->formats()));
    }

    /** The largest scan in KB: the setting, never above what this server accepts. */
    public function maxUploadKb(): int
    {
        return min($this->max_upload_mb * 1024, self::serverUploadLimitKb());
    }

    /** What PHP on this server accepts for one upload (upload_max_filesize and post_max_size), in KB. */
    public static function serverUploadLimitKb(): int
    {
        $limits = array_filter(array_map(static fn (string $key): int => self::iniBytes((string) ini_get($key)), ['upload_max_filesize', 'post_max_size']));

        return $limits === [] ? self::MAX_UPLOAD_MB_CEILING * 1024 : (int) floor(min($limits) / 1024);
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1' || $value === '0') {
            return 0;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
