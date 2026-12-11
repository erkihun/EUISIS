<?php

declare(strict_types=1);

namespace Modules\Cafeteria\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Backbone\Contracts\CredentialLookup;
use App\Backbone\Contracts\ServiceEligibility;
use App\Backbone\Data\CredentialFormat;
use App\Enums\AuditEventType;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaEntitlementService;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaPolicyResolver;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaPricing;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaTransactionPricingService;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaTransactionService;
use Modules\Cafeteria\Application\Services\Policy\EntitlementAlreadyConsumed;
use Modules\Cafeteria\Domain\Enums\CafeteriaTransactionStatus;
use Modules\Cafeteria\Domain\Enums\CafeteriaUsageMode;
use Modules\Cafeteria\Domain\Models\CafeteriaProvider;
use Modules\Cafeteria\Domain\Models\CafeteriaTransaction;
use Modules\Cafeteria\Domain\Models\OrganizationCafeteriaAccess;
use Modules\IdCards\Contracts\ReadModels\IdCardRecord;

/**
 * One cafeteria scan, whatever the credential: a QR token string, or an
 * IdCardRecord a server-side NFC verifier already resolved. Only credential
 * verification differs; eligibility, policy, entitlement, pricing and
 * persistence are the same services for both (docs/cafeteria-policy-architecture.md).
 *
 *  card → employee eligibility → policy of the EMPLOYEE organization for the
 *  scanned cafeteria on the service date → cafeteria availability and
 *  employee entitlement → price from the policy → claim the entitlement
 *  across all branches → transaction with its snapshot.
 *
 * Money comes only from the resolved policy; any client amount is ignored.
 */
class CafeteriaQrScanService
{
    /** Resolution failures that mean "this organization may not eat here". */
    private const ACCESS_DENIALS = ['no_cafeteria_access', 'location_not_allowed', 'no_service_assignment', 'cafeteria_not_in_network'];

    /**
     * The cafeteria works, but the employee's organization is not assigned to
     * it: the counter says plainly that the employee may not eat here, and
     * where they may (the reason code stays for audit and reports).
     */
    private const NOT_ASSIGNED_HERE = ['no_cafeteria_access', 'location_not_allowed', 'no_service_assignment'];

    public function __construct(
        private readonly CafeteriaEligibilityService $eligibility,
        private readonly CredentialLookup $credentials,
        private readonly CafeteriaSettingsService $settings,
        private readonly WriteAuditLogAction $auditLog,
        private readonly ServiceEligibility $serviceEligibility,
        private readonly CafeteriaPolicyResolver $policyResolver,
        private readonly CafeteriaEntitlementService $entitlements,
        private readonly CafeteriaTransactionPricingService $pricing,
        private readonly CafeteriaTransactionService $transactions,
    ) {}

    /**
     * Any amount in $options (e.g. a terminal's `meal_amount`) is ignored.
     *
     * @param  array{usage_mode?: string|null, scan_nonce?: string|null, service_terminal_id?: string|null}  $options
     * @return array<string, mixed>
     */
    public function process(
        string|IdCardRecord $qrToken,
        CafeteriaProvider $provider,
        Carbon $scannedAt,
        ?User $actor = null,
        array $options = [],
        ?Request $request = null,
        bool $dryRun = false,
    ): array {
        return DB::transaction(function () use ($qrToken, $provider, $scannedAt, $actor, $options, $request, $dryRun): array {
            $resolved = $qrToken instanceof IdCardRecord ? $qrToken : $this->resolveCard($qrToken);
            if ($resolved !== null) {
                // Serializes every scanner working on this employee, at any branch.
                IdCardRecord::whereKey($resolved->id)->lockForUpdate()->first();
                Employee::whereKey($resolved->employee_id)->lockForUpdate()->first();
            }

            return $this->processResolvedInput($qrToken, $provider, $scannedAt, $actor, $options, $request, $dryRun);
        });
    }

    private function processResolvedInput(
        string|IdCardRecord $qrToken,
        CafeteriaProvider $cafeteria,
        Carbon $scannedAt,
        ?User $actor,
        array $options,
        ?Request $request,
        bool $dryRun,
    ): array {
        $scanNonce = (string) ($options['scan_nonce'] ?? '');

        if ($scanNonce !== '' && ($existing = $this->existingTransaction('scan_nonce', $scanNonce)) !== null) {
            return $this->existingScanResult($existing);
        }

        // ── Credential → card → employee ─────────────────────────────────────
        $card = $qrToken instanceof IdCardRecord ? $qrToken : $this->resolveCard($qrToken);
        if ($card === null) {
            return $this->deny('invalid_token_format');
        }

        $employee = $card->employee;
        $serviceGate = $this->serviceEligibility->checkCard((string) $card->getKey(), 'cafeteria', null, $actor, $cafeteria->id, $request);
        if (! $serviceGate->eligible) {
            return $this->deny($serviceGate->reasonCode, $employee, $card, $serviceGate->message);
        }

        $eligibilityCheck = $this->eligibility->check($employee, $card);
        if (! $eligibilityCheck['eligible']) {
            return $this->deny($eligibilityCheck['reason'] ?? 'not_eligible');
        }

        $serviceAt = $scannedAt->copy()->setTimezone(config('app.timezone'));

        // ── Policy of the employee organization for this cafeteria ───────────
        $resolution = $this->policyResolver->resolve($employee, $cafeteria, $serviceAt);
        if (! $resolution->resolved()) {
            if (in_array($resolution->reason, self::ACCESS_DENIALS, true)) {
                $this->auditLog->execute(
                    AuditEventType::CafeteriaScanRejectedWrongInstitution,
                    $actor,
                    $cafeteria,
                    $resolution->employeeOrganizationId(),
                    newValues: ['denial_reason' => $resolution->reason, ...$resolution->toAuditArray()],
                    request: $request,
                );
            }

            $message = in_array($resolution->reason, self::NOT_ASSIGNED_HERE, true)
                ? $this->notAssignedHereMessage($employee, $resolution->employeeOrganizationId(), $serviceAt)
                : $this->denialMessage($resolution->reason);

            return $this->deny($resolution->reason, $employee, $card, $message);
        }

        // ── Cafeteria availability + employee entitlement ────────────────────
        $usageMode = CafeteriaUsageMode::tryFrom((string) ($options['usage_mode'] ?? $this->settings->defaultUsageMode()))
            ?? CafeteriaUsageMode::SingleDay;
        $decision = $this->entitlements->evaluate($employee, $cafeteria, $serviceAt, $resolution, $usageMode);
        if (! $decision->eligible) {
            return $this->deny($decision->reason, $employee, $card, $decision->message ?? $this->denialMessage($decision->reason));
        }

        $scanRequestHash = $this->scanRequestHash($qrToken instanceof IdCardRecord ? 'nfc:'.$card->id : $qrToken, $cafeteria, $scannedAt, $usageMode->value);
        if (($existing = $this->existingTransaction('scan_request_hash', $scanRequestHash)) !== null) {
            return $this->existingScanResult($existing);
        }

        // Owner decision (2026-12-10): a card read again within a minute of an
        // accepted meal, at any cafeteria, is a mistaken re-read (the camera
        // restarts three seconds after each result), never a second meal that
        // would take tomorrow's day. Nothing is charged; a later scan follows
        // the normal rule. Fixed in code, not a cafeteria setting. Checked
        // after the retry checks above, so a resent request still gets its
        // original answer.
        if ($this->recentlyServed($employee, $serviceAt)) {
            return $this->deny('repeat_scan_too_soon', $employee, $card, __('cafeteria-policy.denial.repeat_scan_too_soon'));
        }

        // ── Price from the policy; system-wide safety limits ─────────────────
        $pricing = $this->pricing->price($resolution->policy, count($decision->entitlements), $decision->isEmployeePaid());

        $maxTransaction = $this->settings->get('max_transaction_amount_per_scan');
        if ($maxTransaction !== null && $pricing->totalCents() > CafeteriaPricing::toCents((string) $maxTransaction)) {
            return $this->deny('transaction_limit_exceeded', $employee, $card, __('cafeteria.transactionLimitExceeded'));
        }

        $maxExtra = $this->settings->get('max_extra_amount_per_week');
        if ($decision->isExtraScan && $decision->isEmployeePaid() && $maxExtra !== null) {
            $usedExtra = CafeteriaTransaction::query()
                ->where('employee_id', $employee->id)
                ->where('status', CafeteriaTransactionStatus::Accepted)
                ->where('is_extra_scan', true)
                ->where('transaction_date', '>=', $decision->weekStart->toDateString())
                ->where('transaction_date', '<=', $decision->weekStart->copy()->addDays(6)->toDateString())
                ->sum('employee_payable_amount');

            if (CafeteriaPricing::toCents((string) $usedExtra) + $pricing->employeeCents > CafeteriaPricing::toCents((string) $maxExtra)) {
                return $this->deny('weekly_extra_limit_exceeded', $employee, $card, __('cafeteria.weeklyExtraLimitExceeded'));
            }
        }

        if ($dryRun) {
            return ['allowed' => true, 'result_code' => 'eligible', 'transaction' => null, 'duplicate' => false];
        }

        // ── Claim the entitlement and record the transaction ─────────────────
        try {
            $transaction = $this->transactions->record(
                $employee,
                $card,
                $scannedAt,
                $serviceAt,
                $resolution,
                $decision,
                $pricing,
                $usageMode,
                $actor,
                [
                    'scan_nonce' => $scanNonce,
                    'scan_request_hash' => $scanRequestHash,
                    'service_terminal_id' => $options['service_terminal_id'] ?? null,
                    'provider_user_id' => $options['provider_user_id'] ?? null,
                ],
            );
        } catch (EntitlementAlreadyConsumed) {
            return $this->deny('entitlement_already_consumed', $employee, $card, $this->denialMessage('entitlement_already_consumed'));
        } catch (UniqueConstraintViolationException $exception) {
            // A retry of the same scan raced this one: answer with its result.
            $existing = ($scanNonce !== '' ? $this->existingTransaction('scan_nonce', $scanNonce) : null)
                ?? $this->existingTransaction('scan_request_hash', $scanRequestHash);

            if ($existing === null) {
                throw $exception;
            }

            return $this->existingScanResult($existing);
        }

        $subsidy = (float) $pricing->subsidy();
        $availableBefore = (float) $transaction->available_amount_before;

        return [
            'allowed' => true,
            'result_code' => $decision->isExtraScan ? 'extra_scan_accepted' : 'scan_accepted',
            'transaction' => $transaction,
            'is_extra_scan' => $decision->isExtraScan,
            'denial_reason' => null,
            'usage_mode' => $usageMode->value,
            'available_amount_before' => $availableBefore,
            'subsidy_applied' => $subsidy,
            'employee_payable' => (float) $pricing->employeeAmount(),
            'total_amount' => (float) $pricing->total(),
            'available_days_count' => count($decision->availableDates),
            'consumed_days_count' => count($decision->entitlements),
            'remaining_after' => max(0.0, round($availableBefore - $subsidy, 2)),
            'week_start' => $decision->weekStart?->toDateString(),
            'week_end' => $decision->weekEnd?->toDateString(),
            'consumed_dates' => $decision->consumedDates(),
            'employee_organization_id' => $resolution->employeeOrganizationId(),
            'provider_id' => $resolution->provider?->id,
            'cafeteria_service_policy_id' => $resolution->policy->id,
            'policy_version' => $resolution->policy->version_no,
        ];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Seconds after an accepted meal during which the same employee's card is not served again. */
    public const REPEAT_SCAN_SECONDS = 60;

    private function recentlyServed(Employee $employee, Carbon $serviceAt): bool
    {
        return CafeteriaTransaction::query()
            ->where('employee_id', $employee->id)
            ->where('transaction_date', $serviceAt->toDateString())
            ->where('status', CafeteriaTransactionStatus::Accepted)
            ->where('scanned_at', '>', $serviceAt->copy()->subSeconds(self::REPEAT_SCAN_SECONDS))
            ->where('scanned_at', '<=', $serviceAt)
            ->exists();
    }

    /**
     * The backbone parses the scan (stable card URL or UUID, "<card id>|<token>",
     * and the legacy card-id URL only while id_cards.accept_legacy_qr is on);
     * the cafeteria then loads the card it named for its own rules.
     */
    private function resolveCard(string $qrToken): ?IdCardRecord
    {
        $credential = $this->credentials->resolveScan($qrToken, CredentialFormat::PublicReference, CredentialFormat::Token, CredentialFormat::LegacyCardId);

        return $credential === null ? null : IdCardRecord::query()
            ->with('employee.currentAssignment')
            ->find($credential->cardRecordUuid);
    }

    private function denialMessage(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        $key = 'cafeteria-policy.denial.'.$reason;
        $message = __($key);

        return $message === $key ? null : $message;
    }

    private function notAssignedHereMessage(?Employee $employee, ?string $organizationId, Carbon $date): string
    {
        $name = $employee?->full_name ?: __('cafeteria-policy.denial.this_employee');
        $own = $organizationId === null ? null : OrganizationCafeteriaAccess::query()
            ->where('organization_id', $organizationId)
            ->whereNotNull('primary_cafeteria_id')
            ->effectiveOn($date)
            ->with('primaryCafeteria')
            ->first()?->primaryCafeteria;

        $message = __('cafeteria-policy.denial.not_assigned_here', ['name' => $name]);
        if ($own !== null) {
            $ownName = app()->getLocale() === 'am' ? ($own->name_am ?: $own->name_en) : ($own->name_en ?: $own->name_am);
            $message .= ' '.__('cafeteria-policy.denial.assigned_cafeteria', ['cafeteria' => $ownName]);
        }

        return $message;
    }

    private function existingTransaction(string $column, string $value): ?CafeteriaTransaction
    {
        return CafeteriaTransaction::query()
            ->with(['employee.currentAssignment.organization', 'employee.currentAssignment.position', 'idCard', 'consumedDays'])
            ->where($column, $value)
            ->first();
    }

    private function scanRequestHash(string $qrToken, CafeteriaProvider $cafeteria, Carbon $scannedAt, string $usageMode): string
    {
        return hash('sha256', implode('|', [
            hash('sha256', $qrToken),
            $cafeteria->id,
            $usageMode,
            $scannedAt->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'),
        ]));
    }

    /** @return array<string, mixed> */
    private function existingScanResult(CafeteriaTransaction $transaction): array
    {
        $consumedDates = $transaction->consumedDays
            ->whereNull('reversed_at')
            ->pluck('consumed_date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->values()
            ->all();

        return [
            'allowed' => true,
            'result_code' => 'scan_request_already_processed',
            'transaction' => $transaction,
            'is_extra_scan' => (bool) $transaction->is_extra_scan,
            'denial_reason' => null,
            'usage_mode' => $transaction->usage_mode?->value ?? CafeteriaUsageMode::SingleDay->value,
            'available_amount_before' => (float) $transaction->available_amount_before,
            'subsidy_applied' => (float) $transaction->subsidy_amount_applied,
            'employee_payable' => (float) $transaction->employee_payable_amount,
            'total_amount' => (float) ($transaction->total_amount_applied ?? $transaction->meal_amount),
            'available_days_count' => (int) $transaction->available_days_count,
            'consumed_days_count' => (int) $transaction->consumed_days_count,
            'remaining_after' => max(0.0, (float) $transaction->available_amount_before - (float) $transaction->subsidy_amount_applied),
            'week_start' => $transaction->week_start_date?->toDateString(),
            'week_end' => $transaction->week_end_date?->toDateString(),
            'consumed_dates' => $consumedDates,
            'duplicate' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function deny(
        ?string $reason,
        ?Employee $employee = null,
        ?IdCardRecord $card = null,
        ?string $message = null,
    ): array {
        $reason ??= 'not_eligible';

        return [
            'allowed' => false,
            'result_code' => 'rejected',
            'transaction' => null,
            'is_extra_scan' => false,
            'denial_reason' => $reason,
            // Wording only. Without any, callers word the reason code themselves
            // (the scan pages translate it), so a raw code never reaches the desk.
            'denial_message' => $message,
            'employee' => $employee,
            'id_card' => $card,
            'card_status' => $card?->status?->value,
            'usage_mode' => CafeteriaUsageMode::SingleDay->value,
            'available_amount_before' => 0.0,
            'subsidy_applied' => 0.0,
            'employee_payable' => 0.0,
            'available_days_count' => 0,
            'consumed_days_count' => 0,
            'remaining_after' => 0.0,
            'week_start' => null,
            'week_end' => null,
        ];
    }
}
