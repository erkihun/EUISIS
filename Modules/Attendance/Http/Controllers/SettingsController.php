<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Attendance\Application\Services\AttendanceAccess;
use Modules\Attendance\Application\Services\AttendanceSettings;
use Modules\Attendance\Domain\Models\AttendanceSetting;

/**
 * Attendance > Settings (ADR 0062): the city-wide rules every institution
 * follows, and an institution's own rules where its work practice differs.
 * Only a settings manager with city-wide scope changes either.
 */
class SettingsController extends Controller
{
    public function __construct(
        private readonly AttendanceAccess $access,
        private readonly AttendanceSettings $settings,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($this->access->canManageSettings($request->user()), 403);
        $search = is_string($request->query('search')) ? trim((string) $request->query('search')) : '';
        $only = $request->query('only') === 'own' ? 'own' : '';
        $city = $this->settings->city();

        $organizations = Organization::query()
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->whereLike('name_am', $like, caseSensitive: false)->orWhereLike('name_en', $like, caseSensitive: false));
            })
            ->when($only === 'own', fn (Builder $q) => $q->whereIn('id', AttendanceSetting::query()->whereNotNull('organization_id')->select('organization_id')))
            ->orderBy('name_am')->orderBy('id')
            ->paginate(25)->withQueryString();
        $own = AttendanceSetting::query()->whereIn('organization_id', $organizations->getCollection()->pluck('id'))->get()->keyBy('organization_id');

        return Inertia::render('modules/attendance/Settings', [
            'attendanceCity' => $this->present($city),
            'attendanceInstitutions' => $organizations->through(fn (Organization $organization): array => [
                'id' => (string) $organization->id,
                'name_en' => $organization->name_en,
                'name_am' => $organization->name_am,
                'own' => $own->has($organization->id),
                ...$this->present($own->get($organization->id) ?? $city),
            ]),
            'attendanceOwnCount' => AttendanceSetting::query()->whereNotNull('organization_id')->count(),
            'attendanceFilters' => ['search' => $search, 'only' => $only],
        ]);
    }

    public function editCity(Request $request): Response
    {
        abort_unless($this->access->canManageSettings($request->user()), 403);

        return Inertia::render('modules/attendance/SettingsForm', [
            'attendanceInstitution' => null,
            'attendanceRules' => $this->present($this->settings->city()),
            'attendanceLimits' => $this->limits(),
        ]);
    }

    public function updateCity(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManageSettings($user), 403);

        $this->settings->saveCity($this->rules($request), $user, $request);

        return redirect()->route('attendance.settings')->with('success', __('attendance::messages.flash.settings_saved'));
    }

    public function edit(Request $request, Organization $organization): Response
    {
        abort_unless($this->access->canManageSettings($request->user()), 403);
        $own = $this->settings->own((string) $organization->id);

        return Inertia::render('modules/attendance/SettingsForm', [
            'attendanceInstitution' => [
                'id' => (string) $organization->id,
                'name_en' => $organization->name_en,
                'name_am' => $organization->name_am,
                'own' => $own !== null,
            ],
            // A first own setting starts from the city-wide rules.
            'attendanceRules' => $this->present($own ?? $this->settings->city()),
            'attendanceLimits' => $this->limits(),
        ]);
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManageSettings($user), 403);
        $rules = $this->rules($request);
        $reason = $request->validate(
            ['reason' => ['required', 'string', 'min:5', 'max:500']], [],
            ['reason' => __('attendance::messages.fields.settings_reason')],
        )['reason'];

        $this->settings->saveOwn((string) $organization->id, $rules, trim((string) $reason), $user, $request);

        return redirect()->route('attendance.settings')->with('success', __('attendance::messages.flash.settings_saved'));
    }

    /** The institution follows the city-wide rules again. */
    public function destroy(Request $request, Organization $organization): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManageSettings($user), 403);

        $this->settings->removeOwn((string) $organization->id, $user, $request);

        return redirect()->route('attendance.settings')->with('success', __('attendance::messages.flash.settings_follow_city'));
    }

    /** @return array<string, mixed> */
    private function rules(Request $request): array
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'starts_on' => ['nullable', 'required_if_accepted:enabled', 'date_format:Y-m-d'],
            'check_in_pattern' => ['required', 'string', Rule::in(AttendanceSetting::PATTERNS)],
            'late_grace_minutes' => ['required', 'integer', 'min:0', 'max:'.AttendanceSetting::MAX_GRACE_MINUTES],
            'early_grace_minutes' => ['required', 'integer', 'min:0', 'max:'.AttendanceSetting::MAX_GRACE_MINUTES],
            'duplicate_window_minutes' => ['required', 'integer', 'min:1', 'max:'.AttendanceSetting::MAX_DUPLICATE_WINDOW_MINUTES],
            'correction_window_days' => ['required', 'integer', 'min:0', 'max:'.AttendanceSetting::MAX_CORRECTION_WINDOW_DAYS],
            'correction_route' => ['required', 'string', Rule::in(AttendanceSetting::ROUTES)],
        ], [], [
            'starts_on' => __('attendance::messages.fields.starts_on'),
            'check_in_pattern' => __('attendance::messages.fields.check_in_pattern'),
            'late_grace_minutes' => __('attendance::messages.fields.late_grace_minutes'),
            'early_grace_minutes' => __('attendance::messages.fields.early_grace_minutes'),
            'duplicate_window_minutes' => __('attendance::messages.fields.duplicate_window_minutes'),
            'correction_window_days' => __('attendance::messages.fields.correction_window_days'),
            'correction_route' => __('attendance::messages.fields.correction_route'),
        ]);

        return [
            'enabled' => (bool) $data['enabled'],
            'starts_on' => $data['starts_on'] ?? null,
            'check_in_pattern' => (string) $data['check_in_pattern'],
            'late_grace_minutes' => (int) $data['late_grace_minutes'],
            'early_grace_minutes' => (int) $data['early_grace_minutes'],
            'duplicate_window_minutes' => (int) $data['duplicate_window_minutes'],
            'correction_window_days' => (int) $data['correction_window_days'],
            'correction_route' => (string) $data['correction_route'],
        ];
    }

    /** @return array<string, int> */
    private function limits(): array
    {
        return [
            'max_grace' => AttendanceSetting::MAX_GRACE_MINUTES,
            'max_duplicate' => AttendanceSetting::MAX_DUPLICATE_WINDOW_MINUTES,
            'max_window' => AttendanceSetting::MAX_CORRECTION_WINDOW_DAYS,
        ];
    }

    /** @return array<string, mixed> */
    private function present(AttendanceSetting $setting): array
    {
        return [
            'enabled' => $setting->enabled,
            'starts_on' => $setting->starts_on?->toDateString(),
            'check_in_pattern' => $setting->check_in_pattern,
            'late_grace_minutes' => $setting->late_grace_minutes,
            'early_grace_minutes' => $setting->early_grace_minutes,
            'duplicate_window_minutes' => $setting->duplicate_window_minutes,
            'correction_window_days' => $setting->correction_window_days,
            'correction_route' => $setting->correction_route,
            'reason' => $setting->reason,
        ];
    }
}
