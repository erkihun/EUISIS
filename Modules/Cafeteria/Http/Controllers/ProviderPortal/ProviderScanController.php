<?php

declare(strict_types=1);

namespace Modules\Cafeteria\Http\Controllers\ProviderPortal;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Support\EmployeeScanPhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Cafeteria\Application\Actions\ProcessCafeteriaQrScanAction;
use Modules\Cafeteria\Application\Services\CafeteriaCalendarService;
use Modules\Cafeteria\Application\Services\CafeteriaSettingsService;
use Modules\Cafeteria\Application\Services\Portal\CafeteriaPortalSelector;
use Modules\Cafeteria\Domain\Models\CafeteriaProvider;
use Modules\Cafeteria\Domain\Models\CafeteriaTransaction;
use Modules\Cafeteria\Http\Controllers\ProviderPortal\Concerns\FormatsProviderPortalData;
use Modules\Cafeteria\Http\Requests\ProviderPortal\ProviderScanRequest;
use Modules\Cafeteria\Http\Resources\CafeteriaTransactionResource;
use Modules\IdCards\Contracts\NfcCardScans;
use Modules\IdCards\Contracts\ReadModels\IdCardRecord;
use Modules\Providers\Contracts\ProviderPortalSession;

class ProviderScanController extends Controller
{
    use FormatsProviderPortalData;

    public function __construct(private readonly CafeteriaCalendarService $calendarService) {}

    public function index(Request $request, ProviderPortalSession $context): Response
    {
        $provider = app(CafeteriaPortalSelector::class)->selectedProvider($request);
        abort_if($provider === null, 403, __('provider-portal.not_assigned'));

        $todayScans = CafeteriaTransaction::query()
            ->with(['employee.currentAssignment.organization', 'employee.currentAssignment.organizationUnit', 'employee.currentAssignment.position', 'provider', 'consumedDays'])
            ->where('cafeteria_provider_id', $provider->id)
            ->where('transaction_date', Carbon::today()->toDateString())
            ->orderByDesc('scanned_at')
            ->limit(25)
            ->get();

        $provider->loadMissing('organization:id,name_en,name_am,code');

        // Same data the staff scan terminal gets, for the one provider this account serves.
        return Inertia::render('Cafeteria/Portal/Scan', [
            'scanOptions' => app(CafeteriaSettingsService::class)->scanOptions(),
            ...$this->portalPayload($request, $context, $provider),
            'scan_provider' => [
                ...$this->providerOption($provider),
                'organization' => $provider->organization ? [
                    'id' => $provider->organization->id,
                    'name_en' => $provider->organization->name_en,
                    'name_am' => $provider->organization->name_am,
                    'code' => $provider->organization->code,
                ] : null,
            ],
            'today_scans' => CafeteriaTransactionResource::collection($todayScans)->resolve(),
            'calendar_days' => $this->calendarService->getEmployeeWeekCalendar(null, Carbon::today(), $provider),
            'scan_result' => $request->session()->get('provider_scan_result'),
        ]);
    }

    /**
     * The full-screen phone scanner: the staff page (Cafeteria/MobileScan) with the
     * provider portal's routes, for the cafeteria this account serves.
     */
    public function mobile(Request $request, ProviderPortalSession $context): Response
    {
        $provider = app(CafeteriaPortalSelector::class)->selectedProvider($request);
        abort_if($provider === null, 403, __('provider-portal.not_assigned'));

        return Inertia::render('Cafeteria/MobileScan', [
            'scanOptions' => app(CafeteriaSettingsService::class)->scanOptions(),
            'providers' => [$this->providerOption($provider)],
            'provider_locked' => true,
            'selected_provider_id' => $provider->id,
            'today_scan_count' => CafeteriaTransaction::query()
                ->where('cafeteria_provider_id', $provider->id)
                ->where('transaction_date', Carbon::today()->toDateString())
                ->count(),
            'scan_result' => $request->session()->get('provider_scan_result'),
            'routes' => ['process' => 'provider.portal.scan.store', 'back' => 'provider.portal.dashboard', 'full' => 'provider.portal.scan'],
        ]);
    }

    public function store(ProviderScanRequest $request, ProcessCafeteriaQrScanAction $action, ProviderPortalSession $context, NfcCardScans $nfcCredentials): RedirectResponse
    {
        $provider = app(CafeteriaPortalSelector::class)->selectedProvider($request);
        abort_if($provider === null, 403, __('provider-portal.not_assigned'));

        $scannedAt = Carbon::now();

        // An NFC tap resolves to the same ID card a QR scan would, then goes
        // through the same action; an inactive credential is denied here.
        $scanInput = $request->validated('qr_token');
        $credential = $request->validated('nfc_credential');

        if ($credential !== null) {
            $resolved = $nfcCredentials->resolveForAttendedScan($credential);

            if ($resolved->cardId === null) {
                return back()->with([
                    'provider_scan_result' => [
                        'allowed' => false,
                        'is_extra_scan' => false,
                        'denial_reason' => $resolved->reason,
                        'employee' => null,
                        'credential_method' => 'nfc',
                    ],
                    'flash' => ['message' => __('provider-portal.scan_denied'), 'type' => 'error'],
                ]);
            }

            $scanInput = IdCardRecord::query()->findOrFail($resolved->cardId);
        }

        // The ledger credit is posted with the scan itself, in the scan's own
        // database transaction (CafeteriaTransactionService::record), so the
        // ledger cannot miss a recorded scan (risk register CON-9).
        $result = $action->execute(
            $scanInput,
            $provider,
            $scannedAt,
            $context->actor($request),
            $request,
            [
                'usage_mode' => $request->validated('usage_mode'),
                'scan_nonce' => $request->validated('scan_nonce'),
            ],
        );

        return back()->with([
            'provider_scan_result' => $this->scanResultPayload($result, $provider, $scannedAt),
            'flash' => [
                'message' => $result['allowed']
                    ? (($result['duplicate'] ?? false) ? __('cafeteria.scanRequestAlreadyProcessed') : __('provider-portal.scan_recorded'))
                    : ($result['denial_message'] ?? __('provider-portal.scan_denied')),
                'type' => $result['allowed'] ? 'success' : 'error',
            ],
        ]);
    }

    public function today(Request $request, ProviderPortalSession $context): JsonResponse
    {
        $provider = app(CafeteriaPortalSelector::class)->selectedProvider($request);
        abort_if($provider === null, 403);

        $scans = CafeteriaTransaction::query()
            ->with(['employee.currentAssignment.organization', 'employee.currentAssignment.organizationUnit', 'employee.currentAssignment.position', 'provider', 'consumedDays'])
            ->where('cafeteria_provider_id', $provider->id)
            ->where('transaction_date', Carbon::today()->toDateString())
            ->orderByDesc('scanned_at')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => CafeteriaTransactionResource::collection($scans)->resolve(),
        ]);
    }

    public function calendar(Request $request, ProviderPortalSession $context): JsonResponse
    {
        $provider = app(CafeteriaPortalSelector::class)->selectedProvider($request);
        abort_if($provider === null, 403);

        $employee = $request->filled('employee_id')
            ? Employee::query()->find($request->string('employee_id')->toString())
            : null;

        $date = $request->filled('date')
            ? Carbon::parse($request->string('date')->toString())
            : Carbon::today();

        return response()->json([
            'calendar_days' => $this->calendarService->getEmployeeWeekCalendar($employee, $date, $provider),
        ]);
    }

    /**
     * The same result the staff scan terminal shows: employee, card, the
     * weekly window and the employee's week calendar after the scan.
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function scanResultPayload(array $result, CafeteriaProvider $provider, Carbon $scannedAt): array
    {
        $transaction = $result['allowed'] ? ($result['transaction'] ?? null) : null;
        $employee = $result['employee'] ?? null;

        if ($transaction !== null) {
            $transaction->loadMissing(
                'employee.currentAssignment.organization',
                'employee.currentAssignment.organizationUnit',
                'employee.currentAssignment.position',
                'idCard',
            );
            $employee = $transaction->employee;
        } elseif ($employee !== null) {
            $employee->loadMissing('currentAssignment.organization', 'currentAssignment.organizationUnit', 'currentAssignment.position');
        }

        $allowed = (bool) $result['allowed'];

        return [
            'allowed' => $allowed,
            'is_extra_scan' => $allowed && (bool) ($result['is_extra_scan'] ?? false),
            'denial_reason' => $allowed ? null : ($result['denial_reason'] ?? null),
            'denial_message' => $allowed ? null : ($result['denial_message'] ?? null),
            'employee' => $employee ? [
                'full_name' => $employee->full_name,
                'employee_number' => $employee->employee_number,
                'photo_url' => EmployeeScanPhoto::url($employee),
                'position' => localized_name($employee->currentAssignment?->position, 'title'),
                'organization' => localized_name($employee->currentAssignment?->organization),
                'organization_unit' => localized_name($employee->currentAssignment?->organizationUnit),
            ] : null,
            'card_number' => $transaction?->idCard?->card_number ?? ($result['id_card'] ?? null)?->card_number,
            'card_status' => $transaction?->idCard?->status?->value ?? ($result['card_status'] ?? null),
            'usage_mode' => $result['usage_mode'] ?? null,
            'subsidy_applied' => $allowed ? (float) ($result['subsidy_applied'] ?? 0) : 0.0,
            'employee_payable' => $allowed ? (float) ($result['employee_payable'] ?? 0) : 0.0,
            'available_days_count' => $allowed ? ($result['available_days_count'] ?? null) : 0,
            'consumed_days_count' => $allowed ? ($result['consumed_days_count'] ?? null) : 0,
            'remaining_after' => $allowed ? (float) ($result['remaining_after'] ?? 0) : 0.0,
            'week_start' => $result['week_start'] ?? null,
            'week_end' => $result['week_end'] ?? null,
            'consumed_dates' => $allowed ? ($result['consumed_dates'] ?? []) : [],
            'transaction_id' => $transaction?->id,
            'employee_id' => $transaction?->employee_id,
            'duplicate' => (bool) ($result['duplicate'] ?? false),
            'calendar_days' => $transaction?->employee
                ? $this->calendarService->getEmployeeWeekCalendar($transaction->employee, $scannedAt, $provider)
                : [],
        ];
    }
}
