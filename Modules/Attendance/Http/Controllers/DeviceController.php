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
use Modules\Attendance\Application\Services\AttendanceDeviceService;
use Modules\Attendance\Application\Services\AttendancePresenter;
use Modules\Attendance\Domain\Models\AttendanceDevice;

/**
 * Attendance > Devices: the readers of the institutions in scope. A device's
 * key is shown once, right after it is registered or renewed (ADR 0062).
 */
class DeviceController extends Controller
{
    private const CREDENTIAL_FLASH = 'attendance_device_credential';

    public function __construct(
        private readonly AttendanceAccess $access,
        private readonly AttendanceDeviceService $devices,
        private readonly AttendancePresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('attendance.devices.manage'), 403);
        $allowed = $this->access->organizationsFor($user, 'attendance.devices.manage');
        $status = in_array($request->query('status'), [AttendanceDevice::STATUS_ACTIVE, AttendanceDevice::STATUS_SUSPENDED, AttendanceDevice::STATUS_REVOKED], true) ? (string) $request->query('status') : '';
        $search = is_string($request->query('search')) ? trim((string) $request->query('search')) : '';

        $devices = AttendanceDevice::query()->with('organization:id,name_en,name_am')
            ->when($allowed !== null, fn (Builder $q) => $q->whereIn('organization_id', $allowed))
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->whereLike('name', $like, caseSensitive: false)->orWhereLike('device_code', $like, caseSensitive: false)->orWhereLike('location', $like, caseSensitive: false));
            })
            ->orderByRaw("case status when 'active' then 0 when 'suspended' then 1 else 2 end")->orderBy('name')->orderBy('id')
            ->paginate(25)->withQueryString();

        return Inertia::render('modules/attendance/Devices', [
            'attendanceDevices' => $devices->through(fn (AttendanceDevice $device): array => $this->presenter->device($device)),
            'attendanceFilters' => ['status' => $status, 'search' => $search],
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless($request->user()->can('attendance.devices.manage'), 403);

        return Inertia::render('modules/attendance/DeviceForm', [
            'attendanceDevice' => null,
            'attendanceOrganizations' => $this->organizations($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('attendance.devices.manage'), 403);
        $data = $this->validated($request, withOrganization: true);
        abort_unless($this->access->inScope($user, $data['organization_id']), 403);

        $created = $this->devices->register($data, $user, $request);

        return redirect()->route('attendance.devices.show', $created['device'])
            ->with(self::CREDENTIAL_FLASH, $created['credential'])
            ->with('success', __('attendance::messages.flash.device_registered'));
    }

    public function show(Request $request, AttendanceDevice $device): Response
    {
        abort_unless($this->access->canManageDevice($request->user(), $device), 403);
        $device->loadMissing('organization:id,name_en,name_am');

        return Inertia::render('modules/attendance/DeviceShow', [
            'attendanceDevice' => $this->presenter->device($device),
            // Shown once: the session holds it for this one page view only.
            'attendanceCredential' => $request->session()->get(self::CREDENTIAL_FLASH),
            'attendanceApiUrl' => url('/api/v1/attendance/punches'),
        ]);
    }

    public function edit(Request $request, AttendanceDevice $device): Response
    {
        abort_unless($this->access->canManageDevice($request->user(), $device) && $device->status !== AttendanceDevice::STATUS_REVOKED, 403);
        $device->loadMissing('organization:id,name_en,name_am');

        return Inertia::render('modules/attendance/DeviceForm', [
            'attendanceDevice' => $this->presenter->device($device),
            'attendanceOrganizations' => [],
        ]);
    }

    public function update(Request $request, AttendanceDevice $device): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManageDevice($user, $device) && $device->status !== AttendanceDevice::STATUS_REVOKED, 403);

        $this->devices->update($device, $this->validated($request, withOrganization: false), $user, $request);

        return redirect()->route('attendance.devices.show', $device)->with('success', __('attendance::messages.flash.device_saved'));
    }

    public function rotate(Request $request, AttendanceDevice $device): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManageDevice($user, $device) && $device->status !== AttendanceDevice::STATUS_REVOKED, 403);

        $renewed = $this->devices->rotate($device, $user, $request);

        return redirect()->route('attendance.devices.show', $device)
            ->with(self::CREDENTIAL_FLASH, $renewed['credential'])
            ->with('success', __('attendance::messages.flash.device_key_renewed'));
    }

    public function setActive(Request $request, AttendanceDevice $device): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManageDevice($user, $device) && $device->status !== AttendanceDevice::STATUS_REVOKED, 403);
        $data = $request->validate(['active' => ['required', 'boolean']]);

        $this->devices->setActive($device, (bool) $data['active'], $user, $request);

        return back()->with('success', __((bool) $data['active'] ? 'attendance::messages.flash.device_resumed' : 'attendance::messages.flash.device_suspended'));
    }

    public function revoke(Request $request, AttendanceDevice $device): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManageDevice($user, $device) && $device->status !== AttendanceDevice::STATUS_REVOKED, 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], [], ['reason' => __('attendance::messages.fields.reason')]);

        $this->devices->revoke($device, $data['reason'], $user, $request);

        return redirect()->route('attendance.devices.index')->with('success', __('attendance::messages.flash.device_revoked'));
    }

    /** @return array{organization_id?: string, name: string, location: string|null, methods: list<string>} */
    private function validated(Request $request, bool $withOrganization): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:255'],
            'methods' => ['required', 'array', 'min:1'],
            'methods.*' => ['required', 'string', 'distinct', Rule::in(AttendanceDevice::METHODS)],
        ];
        if ($withOrganization) {
            $rules['organization_id'] = ['required', 'uuid', Rule::exists('organizations', 'id')];
        }

        /** @var array{organization_id?: string, name: string, location?: string|null, methods: list<string>} $data */
        $data = $request->validate($rules, [], [
            'name' => __('attendance::messages.fields.device_name'),
            'location' => __('attendance::messages.fields.location'),
            'methods' => __('attendance::messages.fields.methods'),
            'organization_id' => __('attendance::messages.fields.organization'),
        ]);

        return [...$data, 'location' => $data['location'] ?? null, 'methods' => array_values($data['methods'])];
    }

    /** @return list<array{id: string, name_en: string|null, name_am: string|null}> */
    private function organizations(Request $request): array
    {
        $allowed = $this->access->organizationsFor($request->user(), 'attendance.devices.manage');

        return Organization::query()
            ->when($allowed !== null, fn (Builder $q) => $q->whereIn('id', $allowed))
            ->orderBy('name_am')->get(['id', 'name_en', 'name_am'])
            ->map(fn (Organization $org): array => ['id' => (string) $org->id, 'name_en' => $org->name_en, 'name_am' => $org->name_am])->values()->all();
    }
}
