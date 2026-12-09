<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Http\Controllers;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationUnitStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\PersonnelFiles\Application\Services\PersonnelFileAccess;
use Modules\PersonnelFiles\Application\Services\PersonnelFilePresenter;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileStatus;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileDocument;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileDocumentType;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileMovement;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileSetting;

/**
 * The central unit's settings (ADR 0059): which institution it is, the rules
 * every institution works by, and the document types. Each part is saved on
 * its own and every change is in the audit trail with what it was before.
 */
class SettingsController extends Controller
{
    /** The rule fields of the settings row, as saved and audited. */
    private const RULES = [
        'max_upload_mb', 'max_files_per_upload', 'allowed_formats', 'reject_duplicate_scans', 'require_page_count',
        'require_dispatch_reference', 'transit_overdue_days', 'require_documents_to_close', 'require_required_types_to_close',
    ];

    private const TYPE_FIELDS = ['name_en', 'name_am', 'sort_order', 'is_active', 'is_required', 'is_confidential', 'requires_reference', 'requires_date'];

    public function __construct(
        private readonly PersonnelFileAccess $access,
        private readonly PersonnelFilePresenter $presenter,
        private readonly WriteAuditLogAction $audit,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeSettings($request);
        $settings = $this->access->settings()->loadMissing(['centralOrganization', 'centralUnit']);
        $used = PersonnelFileDocument::query()->selectRaw('document_type_id, count(*) as aggregate')->groupBy('document_type_id')->pluck('aggregate', 'document_type_id');

        return Inertia::render('modules/personnel-files/Settings', [
            'personnelSettings' => [
                'central_organization_id' => $settings->central_organization_id === null ? null : (string) $settings->central_organization_id,
                'central' => $this->presenter->organization($settings->centralOrganization),
                'central_unit_id' => $settings->central_unit_id === null ? null : (string) $settings->central_unit_id,
                'central_unit' => $this->presenter->unit($settings->centralUnit),
                ...collect(self::RULES)->mapWithKeys(fn (string $key): array => [$key => $key === 'allowed_formats' ? $settings->formats() : $settings->{$key}])->all(),
                'updated_at' => $settings->updated_at?->toIso8601String(),
            ],
            'personnelLimits' => $this->limits(),
            'personnelCentralBusy' => $this->archiveInTransit($settings->central_organization_id),
            'personnelOrganizations' => $this->activeOrganizations()->get(['id', 'name_en', 'name_am'])
                ->map(fn (Organization $o): array => $this->presenter->organization($o))->all(),
            'personnelDocumentTypes' => collect($this->presenter->documentTypes(true))
                ->map(fn (array $type): array => [...$type, 'documents_count' => (int) ($used[$type['id']] ?? 0)])->all(),
        ]);
    }

    /**
     * The central institution and its records and archive unit, one work unit of
     * that institution: an active institution, an active unit of it, and the
     * institution not changed while closed files are still on their way to the
     * present one.
     */
    public function update(Request $request): RedirectResponse
    {
        $this->authorizeSettings($request);
        $data = $request->validate([
            'central_organization_id' => ['required', 'uuid', Rule::exists('organizations', 'id')
                ->whereNull('deleted_at')->whereNull('merged_into_id')->where('status', OrganizationStatus::Active->value)],
            'central_unit_id' => ['required', 'uuid', Rule::exists('organization_units', 'id')
                ->where('organization_id', (string) $request->input('central_organization_id'))
                ->whereNull('deleted_at')->where('status', OrganizationUnitStatus::Active->value)],
        ], [
            'central_organization_id.exists' => __('personnel_files::messages.errors.central_not_active'),
            'central_unit_id.exists' => __('personnel_files::messages.errors.central_unit_not_in_institution'),
        ], $this->attributes());

        $settings = $this->access->settings();
        $before = [
            'central_organization_id' => $settings->central_organization_id === null ? null : (string) $settings->central_organization_id,
            'central_unit_id' => $settings->central_unit_id === null ? null : (string) $settings->central_unit_id,
        ];
        if ($before === $data) {
            return back()->with('success', __('personnel_files::messages.flash.settings_saved'));
        }
        // Closed files on their way are addressed to the institution; a new unit inside it changes nothing for them.
        $busy = $before['central_organization_id'] === $data['central_organization_id'] ? 0 : $this->archiveInTransit($before['central_organization_id']);
        if ($busy > 0) {
            throw ValidationException::withMessages(['central_organization_id' => __('personnel_files::messages.errors.central_busy', ['count' => $busy])]);
        }

        $settings->forceFill([...$data, 'updated_by' => $request->user()->id])->save();
        $this->access->forgetSettings();
        $this->audit->execute(AuditEventType::PersonnelFileSettingsChanged, $request->user(), $settings, $data['central_organization_id'], $before, $data);

        return back()->with('success', __('personnel_files::messages.flash.settings_saved'));
    }

    /**
     * The active work units of one active institution, for the central unit
     * picker. A unit's parent is named beside it, as many offices have units of
     * the same name.
     */
    public function units(Request $request): JsonResponse
    {
        $this->authorizeSettings($request);
        // Nothing chosen yet (or not an id at all): PostgreSQL refuses to compare that with a uuid column.
        $organizationId = (string) $request->query('organization');
        $organization = Str::isUuid($organizationId) ? $this->activeOrganizations()->whereKey($organizationId)->first() : null;
        if ($organization === null) {
            return response()->json(['units' => []]);
        }
        $units = OrganizationUnit::query()->where('organization_id', $organization->id)
            ->where('status', OrganizationUnitStatus::Active->value)
            ->with('parent:id,name_en,name_am')
            ->orderBy('sort_order')->orderBy('name_en')
            ->get(['id', 'parent_unit_id', 'name_en', 'name_am']);

        return response()->json(['units' => $units->map(fn (OrganizationUnit $unit): array => [
            ...$this->presenter->unit($unit),
            'parent' => $unit->parent === null ? null : $this->presenter->unit($unit->parent),
        ])->values()]);
    }

    /** The rules: scanning limits and what sending and closing ask for. */
    public function updateRules(Request $request): RedirectResponse
    {
        $this->authorizeSettings($request);
        $limits = $this->limits();
        $data = $request->validate([
            'max_upload_mb' => ['required', 'integer', 'min:1', 'max:'.min(PersonnelFileSetting::MAX_UPLOAD_MB_CEILING, $limits['server_max_mb'])],
            'max_files_per_upload' => ['required', 'integer', 'min:1', 'max:'.PersonnelFileSetting::MAX_FILES_CEILING],
            'allowed_formats' => ['required', 'array', 'min:1'],
            'allowed_formats.*' => ['required', 'string', 'distinct', Rule::in(array_keys(PersonnelFileSetting::FORMATS))],
            'reject_duplicate_scans' => ['required', 'boolean'],
            'require_page_count' => ['required', 'boolean'],
            'require_dispatch_reference' => ['required', 'boolean'],
            'transit_overdue_days' => ['required', 'integer', 'min:1', 'max:'.PersonnelFileSetting::OVERDUE_DAYS_CEILING],
            'require_documents_to_close' => ['required', 'boolean'],
            'require_required_types_to_close' => ['required', 'boolean'],
        ], [
            'max_upload_mb.max' => __('personnel_files::messages.errors.upload_above_server', ['mb' => min(PersonnelFileSetting::MAX_UPLOAD_MB_CEILING, $limits['server_max_mb'])]),
            'allowed_formats.required' => __('personnel_files::messages.errors.no_format'),
            'allowed_formats.min' => __('personnel_files::messages.errors.no_format'),
        ], $this->attributes());

        // A rule that asks for the required documents needs at least one type marked required.
        if ($data['require_required_types_to_close']
            && ! PersonnelFileDocumentType::query()->where('is_required', true)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['require_required_types_to_close' => __('personnel_files::messages.errors.no_required_types')]);
        }

        $settings = $this->access->settings();
        $before = collect(self::RULES)->mapWithKeys(fn (string $key): array => [$key => $key === 'allowed_formats' ? $settings->formats() : $settings->{$key}])->all();
        $data['allowed_formats'] = array_values(array_intersect(array_keys(PersonnelFileSetting::FORMATS), $data['allowed_formats']));
        foreach (['reject_duplicate_scans', 'require_page_count', 'require_dispatch_reference', 'require_documents_to_close', 'require_required_types_to_close'] as $flag) {
            $data[$flag] = (bool) $data[$flag];
        }
        $settings->forceFill([...$data, 'updated_by' => $request->user()->id])->save();
        $this->access->forgetSettings();
        $this->audit->execute(AuditEventType::PersonnelFileSettingsChanged, $request->user(), $settings, null, $before, $data);

        return back()->with('success', __('personnel_files::messages.flash.rules_saved'));
    }

    public function createType(Request $request): Response
    {
        $this->authorizeSettings($request);

        return Inertia::render('modules/personnel-files/TypeForm', ['personnelDocumentType' => null, 'personnelTypeUsed' => 0]);
    }

    public function storeType(Request $request): RedirectResponse
    {
        $this->authorizeSettings($request);
        $data = $this->validateType($request, null);
        $base = Str::limit(Str::slug($data['name_en'], '_') ?: 'type', 40, '');
        $code = $base;
        for ($i = 2; PersonnelFileDocumentType::query()->where('code', $code)->exists(); $i++) {
            $code = $base.'_'.$i;
        }
        $type = PersonnelFileDocumentType::query()->create([...$data, 'code' => $code]);
        $this->audit->execute(AuditEventType::PersonnelFileSettingsChanged, $request->user(), $type, null, null, $type->only(['code', ...self::TYPE_FIELDS]));

        return redirect()->route('personnel-files.settings')->with('success', __('personnel_files::messages.flash.type_saved'));
    }

    public function editType(Request $request, PersonnelFileDocumentType $documentType): Response
    {
        $this->authorizeSettings($request);
        $type = collect($this->presenter->documentTypes(true))->firstWhere('id', (string) $documentType->id);

        return Inertia::render('modules/personnel-files/TypeForm', [
            'personnelDocumentType' => $type,
            'personnelTypeUsed' => PersonnelFileDocument::query()->where('document_type_id', $documentType->id)->count(),
        ]);
    }

    public function updateType(Request $request, PersonnelFileDocumentType $documentType): RedirectResponse
    {
        $this->authorizeSettings($request);
        $data = $this->validateType($request, $documentType);
        $before = $documentType->only(self::TYPE_FIELDS);
        $documentType->fill($data)->save();
        $this->audit->execute(AuditEventType::PersonnelFileSettingsChanged, $request->user(), $documentType, null, $before, $documentType->only(self::TYPE_FIELDS));

        return redirect()->route('personnel-files.settings')->with('success', __('personnel_files::messages.flash.type_saved'));
    }

    /** Only a type no document was ever filed under; a used one is switched off instead. */
    public function destroyType(Request $request, PersonnelFileDocumentType $documentType): RedirectResponse
    {
        $this->authorizeSettings($request);
        if (PersonnelFileDocument::query()->where('document_type_id', $documentType->id)->exists()) {
            throw ValidationException::withMessages(['type' => __('personnel_files::messages.errors.type_in_use')]);
        }
        if ($documentType->is_required && $this->access->settings()->require_required_types_to_close
            && PersonnelFileDocumentType::query()->where('is_required', true)->where('is_active', true)->whereKeyNot($documentType->id)->doesntExist()) {
            throw ValidationException::withMessages(['type' => __('personnel_files::messages.errors.last_required_type')]);
        }
        $before = $documentType->only(['code', ...self::TYPE_FIELDS]);
        $documentType->delete();
        $this->audit->execute(AuditEventType::PersonnelFileSettingsChanged, $request->user(), null, null, $before, null);

        return redirect()->route('personnel-files.settings')->with('success', __('personnel_files::messages.flash.type_deleted'));
    }

    /** @return array<string, mixed> */
    private function validateType(Request $request, ?PersonnelFileDocumentType $type): array
    {
        $request->merge([
            'name_en' => trim(preg_replace('/\s+/u', ' ', (string) $request->input('name_en')) ?? ''),
            'name_am' => trim(preg_replace('/\s+/u', ' ', (string) $request->input('name_am')) ?? ''),
        ]);
        $data = $request->validate([
            'name_am' => ['required', 'string', 'min:2', 'max:150', 'regex:/\p{Ethiopic}/u',
                Rule::unique('personnel_file_document_types', 'name_am')->ignore($type?->id)],
            'name_en' => ['required', 'string', 'min:2', 'max:150', 'regex:/[A-Za-z]/',
                Rule::unique('personnel_file_document_types', 'name_en')->ignore($type?->id)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['required', 'boolean'],
            'is_required' => ['required', 'boolean'],
            'is_confidential' => ['required', 'boolean'],
            'requires_reference' => ['required', 'boolean'],
            'requires_date' => ['required', 'boolean'],
        ], [
            'name_am.regex' => __('personnel_files::messages.errors.name_am_script'),
            'name_en.regex' => __('personnel_files::messages.errors.name_en_script'),
        ], $this->attributes());
        foreach (['is_active', 'is_required', 'is_confidential', 'requires_reference', 'requires_date'] as $flag) {
            $data[$flag] = (bool) $data[$flag];
        }
        $data['sort_order'] = (int) $data['sort_order'];

        $errors = [];
        // The same English name in other letter case is the same name (SQLite compares case-sensitively).
        if (PersonnelFileDocumentType::query()->whereRaw('lower(name_en) = ?', [mb_strtolower($data['name_en'])])->when($type, fn ($q) => $q->whereKeyNot($type->id))->exists()) {
            $errors['name_en'] = __('validation.unique', ['attribute' => $this->attributes()['name_en'] ?? 'name_en']);
        }
        // A required type must stay in use: switching it off would leave every file "missing" a type nobody can scan.
        if ($data['is_required'] && ! $data['is_active']) {
            $errors['is_active'] = __('personnel_files::messages.errors.required_type_inactive');
        }
        // The last required type cannot stop being required while closing asks for the required documents.
        if ($type !== null && $type->is_required && (! $data['is_required'] || ! $data['is_active'])
            && $this->access->settings()->require_required_types_to_close
            && PersonnelFileDocumentType::query()->where('is_required', true)->where('is_active', true)->whereKeyNot($type->id)->doesntExist()) {
            $errors['is_required'] = __('personnel_files::messages.errors.last_required_type');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    private function authorizeSettings(Request $request): void
    {
        abort_unless($request->user()->can('personnel_files.settings.manage'), 403);
    }

    /** Closed files on their way to the central institution now. */
    private function archiveInTransit(?string $central): int
    {
        return $central === null ? 0 : PersonnelFileMovement::query()
            ->where('kind', PersonnelFileStatus::MOVEMENT_ARCHIVE)->where('status', PersonnelFileStatus::IN_TRANSIT)
            ->where('to_organization_id', $central)->count();
    }

    /** @return Builder<Organization> */
    private function activeOrganizations()
    {
        return Organization::query()->whereNull('merged_into_id')->where('status', OrganizationStatus::Active->value)->orderBy('name_en');
    }

    /** @return array<string, mixed> */
    private function limits(): array
    {
        return [
            'server_max_mb' => max(1, intdiv(PersonnelFileSetting::serverUploadLimitKb(), 1024)),
            'max_upload_mb' => PersonnelFileSetting::MAX_UPLOAD_MB_CEILING,
            'max_files' => PersonnelFileSetting::MAX_FILES_CEILING,
            'overdue_days' => PersonnelFileSetting::OVERDUE_DAYS_CEILING,
            'formats' => array_keys(PersonnelFileSetting::FORMATS),
        ];
    }

    /** @return array<string, string> */
    private function attributes(): array
    {
        return (array) __('personnel_files::messages.fields');
    }
}
