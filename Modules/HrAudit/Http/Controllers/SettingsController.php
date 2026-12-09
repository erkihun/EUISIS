<?php

declare(strict_types=1);

namespace Modules\HrAudit\Http\Controllers;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationUnitStatus;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\HrAudit\Application\Services\HrAuditAccess;
use Modules\HrAudit\Application\Services\HrAuditPresenter;
use Modules\HrAudit\Application\Services\ObservationService;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditChecklistItem;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/**
 * The settings of the human resource audit (ADR 0070): which work unit of the
 * structure is the audit unit, the time limits, the automatic checks that
 * run, and the checklist. Opened by the settings permission alone, because
 * the unit must be chosen before anybody can be its staff. Every change is in
 * the audit trail with what it was before.
 */
class SettingsController extends HrAuditController
{
    private const RULES = ['response_days', 'reminder_days', 'escalation_days', 'retirement_age', 'minimum_age', 'max_upload_mb'];

    private const ITEM_FIELDS = ['area', 'code', 'text_en', 'text_am', 'legal_reference', 'sort_order', 'is_active'];

    public function __construct(
        HrAuditAccess $access,
        HrAuditPresenter $presenter,
        private readonly WriteAuditLogAction $audit,
        private readonly ObservationService $observations,
    ) {
        parent::__construct($access, $presenter);
    }

    public function index(Request $request): Response
    {
        $this->authorizeSettings($request);
        $settings = $this->access->settings()->loadMissing(['auditOrganization', 'auditUnit']);

        return Inertia::render('modules/hr-audit/Settings', [
            'hrAuditCan' => $this->powers($request->user()),
            'hrAuditSettings' => [
                'audit_organization_id' => $settings->audit_organization_id === null ? null : (string) $settings->audit_organization_id,
                'audit_organization' => $this->presenter->organization($settings->auditOrganization),
                'audit_unit_id' => $settings->audit_unit_id === null ? null : (string) $settings->audit_unit_id,
                'audit_unit' => $this->presenter->unit($settings->auditUnit),
                ...collect(self::RULES)->mapWithKeys(fn (string $key): array => [$key => (int) $settings->{$key}])->all(),
                'disabled_rules' => $settings->disabledRules(),
            ],
            'hrAuditStaffCount' => $this->access->unitChosen() ? $this->access->auditStaffUsers()->count() : 0,
            'hrAuditLimits' => $this->limits(),
            'hrAuditRuleCodes' => $this->observations->ruleCodes(),
            'hrAuditOrganizations' => $this->activeOrganizations()->get(['id', 'name_en', 'name_am'])
                ->map(fn (Organization $organization): array => $this->presenter->organization($organization))->all(),
            'hrAuditChecklist' => HrAuditChecklistItem::query()->orderBy('area')->orderBy('sort_order')->orderBy('code')->get()
                ->map(fn (HrAuditChecklistItem $item): array => $this->presenter->checklistItem($item))->all(),
        ]);
    }

    /** The audit unit: an active work unit of an active institution. */
    public function update(Request $request): RedirectResponse
    {
        $this->authorizeSettings($request);
        $data = $request->validate([
            'audit_organization_id' => ['required', 'uuid', Rule::exists('organizations', 'id')
                ->whereNull('deleted_at')->whereNull('merged_into_id')->where('status', OrganizationStatus::Active->value)],
            'audit_unit_id' => ['required', 'uuid', Rule::exists('organization_units', 'id')
                ->where('organization_id', (string) $request->input('audit_organization_id'))
                ->whereNull('deleted_at')->where('status', OrganizationUnitStatus::Active->value)],
        ], [
            'audit_organization_id.exists' => __('hr_audit::messages.errors.organization_not_active'),
            'audit_unit_id.exists' => __('hr_audit::messages.errors.unit_not_in_institution'),
        ], $this->attributes());

        $settings = $this->access->settings();
        $before = [
            'audit_organization_id' => $settings->audit_organization_id === null ? null : (string) $settings->audit_organization_id,
            'audit_unit_id' => $settings->audit_unit_id === null ? null : (string) $settings->audit_unit_id,
        ];
        if ($before !== $data) {
            $settings->forceFill([...$data, 'updated_by' => $request->user()->id])->save();
            $this->access->forgetSettings();
            $this->audit->execute(AuditEventType::HrAuditSettingsChanged, $request->user(), $settings, $data['audit_organization_id'], $before, $data, null, $request);
        }

        return back()->with('success', __('hr_audit::messages.flash.settings_saved'));
    }

    /** The time limits, the ages the checks use, the upload limit and which checks run. */
    public function updateRules(Request $request): RedirectResponse
    {
        $this->authorizeSettings($request);
        $limits = $this->limits();
        $data = $request->validate([
            'response_days' => ['required', 'integer', 'min:1', 'max:'.$limits['response_days']],
            'reminder_days' => ['required', 'integer', 'min:1', 'max:'.$limits['reminder_days']],
            'escalation_days' => ['required', 'integer', 'min:1', 'max:'.$limits['escalation_days']],
            'retirement_age' => ['required', 'integer', 'min:40', 'max:80'],
            'minimum_age' => ['required', 'integer', 'min:14', 'max:30'],
            'max_upload_mb' => ['required', 'integer', 'min:1', 'max:'.$limits['max_upload_mb']],
            'disabled_rules' => ['present', 'array'],
            'disabled_rules.*' => ['string', Rule::in($this->observations->ruleCodes())],
        ], [], $this->attributes());
        $data['disabled_rules'] = array_values(array_unique($data['disabled_rules']));
        sort($data['disabled_rules']);

        $settings = $this->access->settings();
        $before = [...collect(self::RULES)->mapWithKeys(fn (string $key): array => [$key => (int) $settings->{$key}])->all(), 'disabled_rules' => $settings->disabledRules()];
        sort($before['disabled_rules']);
        $after = [...collect(self::RULES)->mapWithKeys(fn (string $key): array => [$key => (int) $data[$key]])->all(), 'disabled_rules' => $data['disabled_rules']];
        if ($before !== $after) {
            $settings->forceFill([...$after, 'updated_by' => $request->user()->id])->save();
            $this->access->forgetSettings();
            $this->audit->execute(AuditEventType::HrAuditSettingsChanged, $request->user(), $settings, null, $before, $after, null, $request);
        }

        return back()->with('success', __('hr_audit::messages.flash.settings_saved'));
    }

    /** The active work units of one active institution, for the audit unit picker. */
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

    public function createItem(Request $request): Response
    {
        $this->authorizeSettings($request);

        return Inertia::render('modules/hr-audit/ChecklistItemForm', ['hrAuditItem' => null, 'hrAuditAreas' => HrAuditStatus::AREAS]);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $this->authorizeSettings($request);
        $data = $this->itemData($request, null);
        $item = HrAuditChecklistItem::query()->create($data);
        $this->audit->execute(AuditEventType::HrAuditChecklistChanged, $request->user(), $item, null, null, $data, null, $request);

        return redirect()->route('hr-audit.settings')->with('success', __('hr_audit::messages.flash.checklist_saved'));
    }

    public function editItem(Request $request, HrAuditChecklistItem $item): Response
    {
        $this->authorizeSettings($request);

        return Inertia::render('modules/hr-audit/ChecklistItemForm', ['hrAuditItem' => $this->presenter->checklistItem($item), 'hrAuditAreas' => HrAuditStatus::AREAS]);
    }

    /**
     * A row already copied into an audit stays there as it was; changing it
     * here changes the audits started afterwards. The code is its identity
     * (repeat findings are matched by it) and does not change.
     */
    public function updateItem(Request $request, HrAuditChecklistItem $item): RedirectResponse
    {
        $this->authorizeSettings($request);
        $data = $this->itemData($request, $item);
        $before = collect(self::ITEM_FIELDS)->mapWithKeys(fn (string $key): array => [$key => $item->{$key}])->all();
        $item->update($data);
        $after = collect(self::ITEM_FIELDS)->mapWithKeys(fn (string $key): array => [$key => $item->{$key}])->all();
        if ($before !== $after) {
            $this->audit->execute(AuditEventType::HrAuditChecklistChanged, $request->user(), $item, null, $before, $after, null, $request);
        }

        return redirect()->route('hr-audit.settings')->with('success', __('hr_audit::messages.flash.checklist_saved'));
    }

    /** @return array<string, mixed> */
    private function itemData(Request $request, ?HrAuditChecklistItem $item): array
    {
        $data = $request->validate([
            'area' => ['required', Rule::in(HrAuditStatus::AREAS)],
            'code' => $item === null
                ? ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/', Rule::unique('hr_audit_checklist_items', 'code')]
                : ['nullable'],
            'text_en' => ['required', 'string', 'max:1000'],
            'text_am' => ['required', 'string', 'max:1000'],
            'legal_reference' => ['nullable', 'string', 'max:300'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['required', 'boolean'],
        ], [], $this->attributes());
        if ($item !== null) {
            unset($data['code']);
        }

        return $data;
    }

    private function authorizeSettings(Request $request): void
    {
        abort_unless($request->user()->can('hr_audit.settings.manage'), 403);
    }

    /** @return Builder<Organization> */
    private function activeOrganizations(): Builder
    {
        return Organization::query()->where('status', OrganizationStatus::Active->value)->whereNull('merged_into_id')->orderBy('name_en');
    }

    /** @return array<string, int> the most each limit may be set to */
    private function limits(): array
    {
        return [
            'response_days' => HrAuditSetting::RESPONSE_DAYS_CEILING, 'reminder_days' => HrAuditSetting::REMINDER_DAYS_CEILING,
            'escalation_days' => HrAuditSetting::ESCALATION_DAYS_CEILING, 'max_upload_mb' => HrAuditSetting::MAX_UPLOAD_MB_CEILING,
        ];
    }
}
