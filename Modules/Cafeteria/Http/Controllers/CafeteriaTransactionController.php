<?php

declare(strict_types=1);

namespace Modules\Cafeteria\Http\Controllers;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\Calendar\CalendarService;
use App\Support\EmployeeScanPhoto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Cafeteria\Application\Actions\ProcessCafeteriaQrScanAction;
use Modules\Cafeteria\Application\Actions\ReverseCafeteriaTransactionAction;
use Modules\Cafeteria\Application\Services\CafeteriaCalendarService;
use Modules\Cafeteria\Application\Services\CafeteriaProviderAccessService;
use Modules\Cafeteria\Application\Services\CafeteriaSettingsService;
use Modules\Cafeteria\Application\Services\EmployeeClaimLines;
use Modules\Cafeteria\Application\Services\TransactionStatementService;
use Modules\Cafeteria\Domain\Models\CafeteriaProvider;
use Modules\Cafeteria\Domain\Models\CafeteriaTransaction;
use Modules\Cafeteria\Http\Requests\ProcessCafeteriaQrScanRequest;
use Modules\Cafeteria\Http\Requests\ReverseCafeteriaTransactionRequest;
use Modules\Cafeteria\Http\Resources\CafeteriaTransactionResource;
use Modules\Cafeteria\Infrastructure\Exports\TransactionStatementExport;
use Modules\IdCards\Contracts\NfcCardScans;
use Modules\IdCards\Contracts\ReadModels\IdCardRecord;

class CafeteriaTransactionController extends Controller
{
    /** Most rows a statement export rendered in a web request may hold. */
    private const STATEMENT_EXPORT_ROW_LIMIT = 20000;

    public function __construct(
        private readonly CafeteriaProviderAccessService $providerAccess,
        private readonly CafeteriaCalendarService $calendarService,
    ) {}

    public function index(Request $request, TransactionStatementService $statement): Response
    {
        $this->authorize('viewAny', CafeteriaTransaction::class);

        $filters = $statement->filters($request);
        $query = $statement->query($request->user(), $filters)
            ->with(['employee.currentAssignment.organization', 'employee.currentAssignment.organizationUnit', 'employee.currentAssignment.position', 'provider', 'consumedDays'])
            ->orderByDesc('scanned_at');

        $summary = $statement->summary($query);
        $transactions = $query->paginate(30)->withQueryString();

        $providers = CafeteriaProvider::query()
            ->with('organization:id,name_en,name_am,code')
            ->where('is_active', true)
            ->when(! $this->providerAccess->canAccessAllProviders($request->user()), function ($query) use ($request): void {
                $query->whereIn('id', $this->providerAccess->accessibleProviderIds($request->user()));
            })
            ->orderBy('name_en')
            ->get([
                'id',
                'organization_id',
                'name_en',
                'name_am',
                'code',
                'contact_person',
                'phone_number',
                'email',
                'location',
                'is_active',
            ]);

        return Inertia::render('Cafeteria/Transactions/Index', [
            'transactions' => CafeteriaTransactionResource::collection($transactions)->resolve(),
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'total' => $transactions->total(),
                'per_page' => $transactions->perPage(),
            ],
            'filters' => $filters,
            'summary' => $summary,
            'providers' => $providers,
            'can' => [
                'scan' => $request->user()?->can('scan', CafeteriaTransaction::class) ?? false,
                'export' => $request->user()?->can('export', CafeteriaTransaction::class) ?? false,
            ],
        ]);
    }

    public function exportStatement(Request $request, string $format, TransactionStatementService $statement, CalendarService $calendar, EmployeeClaimLines $claimLines): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorize('export', CafeteriaTransaction::class);

        // The statement is rendered server-side, so the reader's locale has to be
        // applied before any __() call or date is formatted.
        $locale = $this->exportLocale($request);
        app()->setLocale($locale);

        $filters = $statement->filters($request);
        $query = $statement->query($request->user(), $filters);

        // A web-request export is bounded (risk register SCL-5): totals are
        // summed by the database, and an export larger than the row limit
        // (e.g. "all time" at city scale) asks for a narrower period instead
        // of loading millions of rows into memory.
        $rowLimit = (int) config('cafeteria.statement_export_row_limit', self::STATEMENT_EXPORT_ROW_LIMIT);
        $rowCount = (clone $query)->count();
        if ($rowCount > $rowLimit) {
            throw ValidationException::withMessages([
                'period' => __('cafeteria-statement.export_too_large', ['count' => number_format($rowCount), 'limit' => number_format($rowLimit)]),
            ]);
        }
        $summary = $statement->summary($query);
        $provider = $filters['provider_id'] ? CafeteriaProvider::find($filters['provider_id']) : null;
        if ($provider) {
            abort_unless($this->providerAccess->canAccessProvider($request->user(), $provider), 403);
        }
        // The claim bills each employee once for the period: their accepted scans are
        // summed into one line. Each scan keeps its transaction number on the
        // Transactions page. Both renderers read the same pre-localized rows so PDF,
        // print and XLSX never drift apart on names or dates.
        $date = fn (?string $d): string => $d ? ($calendar->formatDate($d, $locale) ?? $d) : '';
        $rows = array_map(fn (array $line): array => [
            'employee_name' => $line['employee_name'],
            'employee_number' => $line['employee_number'],
            'provider' => $this->localizedProviderName($line['provider'], $locale) ?? '',
            'scans' => $line['scans'],
            'days' => $line['first_date'] === $line['last_date'] ? $date($line['first_date']) : $date($line['first_date']).' — '.$date($line['last_date']),
            'meal_amount' => $line['meal_amount'],
            'subsidy_amount_applied' => $line['subsidy_amount'],
            'employee_payable_amount' => $line['employee_payable_amount'],
            'deduction_amount' => $line['deduction_amount'],
        ], $claimLines->lines($query));
        $periodLabel = $filters['start_date']
            ? ($calendar->formatDate($filters['start_date'], $locale) ?? $filters['start_date']).' — '.($calendar->formatDate($filters['end_date'], $locale) ?? $filters['end_date'])
            : __('cafeteria-statement.all_time');
        $data = ['rows' => $rows, 'summary' => $summary, 'filters' => $filters,
            'locale' => $locale,
            'statusLabel' => $filters['status'] ? $this->localizedStatus($filters['status']) : __('cafeteria-statement.all_statuses'),
            'providerName' => $this->localizedProviderName($provider, $locale) ?? __('cafeteria-statement.all_providers'),
            'actor' => $request->user()->name,
            'generatedAt' => $calendar->formatDateTime(now(), $locale) ?? now()->format('Y-m-d H:i'),
            'periodLabel' => $periodLabel];
        $filename = 'cafeteria-statement-'.($filters['start_date'] ?? 'all').'-'.($filters['end_date'] ?? now()->toDateString());

        app(WriteAuditLogAction::class)->execute(
            AuditEventType::CafeteriaProviderPaymentClaimExported,
            $request->user(), $provider, $provider?->organization_id, null,
            ['format' => $format, 'filters' => $filters, 'summary' => $summary], null, $request,
        );

        if ($format === 'xlsx') {
            return Excel::download(new TransactionStatementExport($data), $filename.'.xlsx');
        }

        $pdf = Pdf::loadView('cafeteria.exports.transaction-statement', $data)->setPaper('a4', 'landscape');

        return $format === 'print' ? $pdf->stream($filename.'.pdf') : $pdf->download($filename.'.pdf');
    }

    public function show(CafeteriaTransaction $cafeteriaTransaction): Response
    {
        $this->authorize('view', $cafeteriaTransaction);

        $cafeteriaTransaction->load(['employee', 'provider', 'idCard', 'ledgerEntries']);

        return Inertia::render('Cafeteria/Transactions/Show', [
            'transaction' => (new CafeteriaTransactionResource($cafeteriaTransaction))->resolve(),
        ]);
    }

    public function scan(Request $request): Response
    {
        $this->authorize('scan', CafeteriaTransaction::class);

        $providers = CafeteriaProvider::query()
            ->with('organization:id,name_en,name_am,code')
            ->where('is_active', true)
            ->tap(fn ($query) => $this->providerAccess->filterProviderScopedQuery($request->user(), $query, 'id'))
            ->orderBy('name_en')
            ->get(['id', 'organization_id', 'name_en', 'name_am', 'code', 'contact_person', 'phone_number', 'email', 'location', 'is_active']);

        $selectedProvider = $providers->first();

        return Inertia::render('Cafeteria/Scan', [
            'scanOptions' => app(CafeteriaSettingsService::class)->scanOptions(),
            'providers' => $providers,
            'provider_locked' => $providers->count() === 1 && ! $this->providerAccess->canAccessAllProviders($request->user()),
            'today_scans' => $selectedProvider
                ? CafeteriaTransactionResource::collection($this->todayScansForProvider($request, $selectedProvider->id))->resolve()
                : [],
            'calendar_days' => $selectedProvider
                ? $this->calendarService->getEmployeeWeekCalendar(null, Carbon::today(), $selectedProvider)
                : [],
            'scan_result' => $request->session()->get('scan_result'),
        ]);
    }

    public function scanMobile(Request $request): Response
    {
        $this->authorize('scan', CafeteriaTransaction::class);

        $providers = CafeteriaProvider::query()
            ->with('organization:id,name_en,name_am,code')
            ->where('is_active', true)
            ->tap(fn ($query) => $this->providerAccess->filterProviderScopedQuery($request->user(), $query, 'id'))
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_am', 'code', 'is_active']);

        // The scanner returns here after every scan with its provider, so the count follows the operator's choice.
        $selectedProvider = $providers->firstWhere('id', $request->query('provider_id')) ?? $providers->first();
        $todayCount = $selectedProvider
            ? CafeteriaTransaction::query()
                ->where('cafeteria_provider_id', $selectedProvider->id)
                ->where('transaction_date', Carbon::today()->toDateString())
                ->count()
            : 0;

        return Inertia::render('Cafeteria/MobileScan', [
            'scanOptions' => app(CafeteriaSettingsService::class)->scanOptions(),
            'providers' => $providers,
            'provider_locked' => $providers->count() === 1 && ! $this->providerAccess->canAccessAllProviders($request->user()),
            'selected_provider_id' => $selectedProvider?->id,
            'today_scan_count' => $todayCount,
            'scan_result' => $request->session()->get('scan_result'),
        ]);
    }

    public function today(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CafeteriaTransaction::class);
        // Validated first: PostgreSQL rejects comparing a uuid key with '' or other text.
        $request->validate(['provider_id' => ['required', 'uuid']]);

        $provider = CafeteriaProvider::query()->findOrFail($request->string('provider_id')->toString());

        abort_unless($this->providerAccess->canAccessProvider($request->user(), $provider), 403, __('cafeteria.providerAccessDenied'));

        return response()->json([
            'data' => CafeteriaTransactionResource::collection($this->todayScansForProvider($request, $provider->id))->resolve(),
        ]);
    }

    public function calendar(Request $request): JsonResponse
    {
        $this->authorize('scan', CafeteriaTransaction::class);
        $request->validate(['provider_id' => ['required', 'uuid'], 'employee_id' => ['nullable', 'uuid'], 'date' => ['nullable', 'date']]);

        $provider = CafeteriaProvider::query()->findOrFail($request->string('provider_id')->toString());

        abort_unless($this->providerAccess->canAccessProvider($request->user(), $provider), 403, __('cafeteria.providerAccessDenied'));

        $employee = $request->filled('employee_id')
            ? Employee::query()->findOrFail($request->string('employee_id')->toString())
            : null;
        $date = $request->filled('date') ? Carbon::parse($request->string('date')->toString()) : Carbon::today();

        return response()->json([
            'calendar_days' => $this->calendarService->getEmployeeWeekCalendar($employee, $date, $provider),
        ]);
    }

    public function processScan(ProcessCafeteriaQrScanRequest $request, ProcessCafeteriaQrScanAction $action, NfcCardScans $nfcCredentials): RedirectResponse
    {
        $provider = CafeteriaProvider::findOrFail($request->validated('provider_id'));

        abort_unless($this->providerAccess->canAccessProvider($request->user(), $provider), 403, __('cafeteria.providerAccessDenied'));

        // Server time only: a client-chosen time could claim past entitlement days.
        $scannedAt = Carbon::now();

        // An NFC tap resolves to the same ID card a QR scan would produce, and
        // is then handed to the same action - one set of cafeteria rules for
        // both credentials. A credential that is not active never reaches the
        // scan service; it is denied here with its own reason code.
        $credential = $request->validated('nfc_credential');
        $scanInput = $request->validated('qr_token');
        $backToScanner = $request->validated('source') === 'mobile'
            ? redirect()->route('cafeteria.scan.mobile', ['provider_id' => $provider->id])
            : redirect()->route('cafeteria.scan');

        if ($credential !== null) {
            $resolved = $nfcCredentials->resolveForAttendedScan($credential);

            if ($resolved->cardId === null) {
                return $backToScanner
                    ->with(['scan_result' => [
                        'allowed' => false,
                        'is_extra_scan' => false,
                        'denial_reason' => $resolved->reason,
                        'employee' => null,
                        'credential_method' => 'nfc',
                    ]]);
            }

            $scanInput = IdCardRecord::query()->findOrFail($resolved->cardId);
        }

        $result = $action->execute(
            $scanInput,
            $provider,
            $scannedAt,
            $request->user(),
            $request,
            [
                'usage_mode' => $request->validated('usage_mode'),
                'scan_nonce' => $request->validated('scan_nonce'),
            ],
        );

        if (! $result['allowed']) {
            $employee = $result['employee'] ?? null;
            $card = $result['id_card'] ?? null;
            $employeeData = $employee ? [
                'full_name' => $employee->full_name,
                'employee_number' => $employee->employee_number,
                'photo_url' => EmployeeScanPhoto::url($employee),
                'position' => localized_name($employee->currentAssignment?->position, 'title'),
                'organization' => localized_name($employee->currentAssignment?->organization),
                'organization_unit' => $employee->currentAssignment?->organizationUnit?->name_en,
            ] : null;

            return $backToScanner->with([
                'scan_result' => [
                    'allowed' => false,
                    'is_extra_scan' => false,
                    'denial_reason' => $result['denial_reason'],
                    'denial_message' => $result['denial_message'] ?? null,
                    'employee' => $employeeData,
                    'card_number' => $card?->card_number,
                    'card_status' => $result['card_status'] ?? null,
                    'usage_mode' => $result['usage_mode'],
                    'subsidy_applied' => 0.0,
                    'employee_payable' => 0.0,
                    'available_days_count' => 0,
                    'consumed_days_count' => 0,
                    'remaining_after' => 0.0,
                    'week_start' => $result['week_start'],
                    'week_end' => $result['week_end'],
                    'consumed_dates' => [],
                    'calendar_days' => [],
                ],
                'flash' => [
                    'message' => $result['denial_message'] ?? __('cafeteria.scanDenied', ['reason' => $result['denial_reason']]),
                    'type' => 'error',
                ],
            ]);
        }

        $isExtraScan = $result['is_extra_scan'] ?? false;
        $messageKey = $isExtraScan ? 'cafeteria.extraScanRecorded' : 'cafeteria.scanRecorded';

        $transaction = $result['transaction'];
        $employeeData = null;
        $cardNumber = null;

        if ($transaction !== null) {
            $transaction->loadMissing(
                'employee.currentAssignment.organization',
                'employee.currentAssignment.organizationUnit',
                'employee.currentAssignment.position',
                'idCard',
                'consumedDays',
            );

            $employee = $transaction->employee;
            if ($employee !== null) {
                $employeeData = [
                    'full_name' => $employee->full_name,
                    'employee_number' => $employee->employee_number,
                    'photo_url' => EmployeeScanPhoto::url($employee),
                    'position' => localized_name($employee->currentAssignment?->position, 'title'),
                    'organization' => localized_name($employee->currentAssignment?->organization),
                    'organization_unit' => $employee->currentAssignment?->organizationUnit?->name_en,
                ];
            }

            $cardNumber = $transaction->idCard?->card_number;
        }

        return $backToScanner->with([
            'scan_result' => [
                'allowed' => true,
                'is_extra_scan' => $isExtraScan,
                'denial_reason' => null,
                'employee' => $employeeData,
                'card_number' => $cardNumber,
                'usage_mode' => $result['usage_mode'],
                'subsidy_applied' => $result['subsidy_applied'],
                'employee_payable' => $result['employee_payable'],
                'available_days_count' => $result['available_days_count'],
                'consumed_days_count' => $result['consumed_days_count'],
                'remaining_after' => $result['remaining_after'],
                'week_start' => $result['week_start'],
                'week_end' => $result['week_end'],
                'consumed_dates' => $result['consumed_dates'] ?? [],
                'transaction_id' => $transaction?->id,
                'employee_id' => $transaction?->employee_id,
                'duplicate' => $result['duplicate'] ?? false,
                'calendar_days' => $transaction?->employee
                    ? $this->calendarService->getEmployeeWeekCalendar($transaction->employee, $scannedAt, $provider)
                    : [],
            ],
            'flash' => [
                'message' => ($result['duplicate'] ?? false) ? __('cafeteria.scanRequestAlreadyProcessed') : __($messageKey),
                'type' => 'success',
            ],
        ]);
    }

    public function reverse(ReverseCafeteriaTransactionRequest $request, CafeteriaTransaction $cafeteriaTransaction, ReverseCafeteriaTransactionAction $action): RedirectResponse
    {
        $action->execute($cafeteriaTransaction, $request->user(), $request->string('reason')->toString() ?: null, $request);

        return back()->with('flash', ['message' => __('cafeteria.transactionReversed'), 'type' => 'success']);
    }

    /**
     * Resolve the locale the statement is rendered in.
     * Priority: request query `locale` > session `locale` > app default, limited to supported locales.
     */
    private function exportLocale(Request $request): string
    {
        $supported = ['en', 'am'];
        $fromRequest = $request->query('locale');
        if (is_string($fromRequest) && in_array($fromRequest, $supported, true)) {
            return $fromRequest;
        }
        $fromSession = session('locale');
        if (is_string($fromSession) && in_array($fromSession, $supported, true)) {
            return $fromSession;
        }

        return in_array(app()->getLocale(), $supported, true) ? app()->getLocale() : 'en';
    }

    private function localizedProviderName(?CafeteriaProvider $provider, string $locale): ?string
    {
        if ($provider === null) {
            return null;
        }

        return $locale === 'am' ? ($provider->name_am ?: $provider->name_en) : $provider->name_en;
    }

    /** Translate a transaction status, falling back to the raw value when no translation exists. */
    private function localizedStatus(?string $status): string
    {
        if ($status === null || $status === '') {
            return '';
        }
        $key = 'provider-portal.status_'.$status;
        $translated = __($key);

        return $translated !== $key ? (string) $translated : $status;
    }

    private function todayScansForProvider(Request $request, string $providerId)
    {
        $query = CafeteriaTransaction::query()
            ->with(['employee.currentAssignment.organization', 'employee.currentAssignment.organizationUnit', 'employee.currentAssignment.position', 'provider', 'consumedDays'])
            ->where('cafeteria_provider_id', $providerId)
            ->where('transaction_date', Carbon::today()->toDateString())
            ->orderByDesc('scanned_at')
            ->limit(50);

        $this->providerAccess->filterProviderScopedQuery($request->user(), $query);

        return $query->get();
    }
}
