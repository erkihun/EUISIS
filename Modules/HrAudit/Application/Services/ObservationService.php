<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\HrAudit\Application\Rules\AuditRule;
use Modules\HrAudit\Application\Rules\Detection;
use Modules\HrAudit\Application\Rules\DuplicateNationalIdRule;
use Modules\HrAudit\Application\Rules\ExpiredAssignmentRule;
use Modules\HrAudit\Application\Rules\InactivePositionRule;
use Modules\HrAudit\Application\Rules\IncompleteRecordRule;
use Modules\HrAudit\Application\Rules\NoCurrentAssignmentRule;
use Modules\HrAudit\Application\Rules\NoPersonnelFileRule;
use Modules\HrAudit\Application\Rules\NoPositionRule;
use Modules\HrAudit\Application\Rules\PastRetirementAgeRule;
use Modules\HrAudit\Application\Rules\SharedPositionRule;
use Modules\HrAudit\Application\Rules\UnderageAtStartRule;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditObservation;
use Throwable;

/**
 * Runs the automatic checks and keeps their observations (ADR 0070).
 *
 * A check is run whole or not at all: what it notices is written, and only
 * when it reached the end are the observations it no longer sees marked
 * resolved. A check that fails half way changes nothing it did not see, so a
 * database hiccup never "resolves" real problems. Running twice gives the
 * same rows (one per check and subject).
 */
class ObservationService
{
    /** @var array<int, class-string<AuditRule>> */
    public const RULES = [
        NoCurrentAssignmentRule::class,
        NoPositionRule::class,
        SharedPositionRule::class,
        InactivePositionRule::class,
        ExpiredAssignmentRule::class,
        PastRetirementAgeRule::class,
        UnderageAtStartRule::class,
        IncompleteRecordRule::class,
        DuplicateNationalIdRule::class,
        NoPersonnelFileRule::class,
    ];

    private const BATCH = 500;

    public function __construct(
        private readonly HrAuditAccess $access,
        private readonly WriteAuditLogAction $audit,
    ) {}

    /** @return array<int, AuditRule> every check the module knows */
    public function rules(): array
    {
        return array_map(static fn (string $class): AuditRule => app($class), self::RULES);
    }

    /** @return array<int, string> */
    public function ruleCodes(): array
    {
        return array_map(static fn (AuditRule $rule): string => $rule->code(), $this->rules());
    }

    /**
     * Runs every check that is switched on.
     *
     * @return array<string, array{state: string, seen: int, new: int, reopened: int, resolved: int}>
     */
    public function run(?User $actor = null): array
    {
        $settings = $this->access->settings();
        $disabled = $settings->disabledRules();
        $today = now('Africa/Addis_Ababa')->toDateString();
        $summary = [];
        // One name for this run: what it sees carries it, what it does not see is resolved.
        $run = (string) Str::ulid();

        foreach ($this->rules() as $rule) {
            $code = $rule->code();
            if (in_array($code, $disabled, true) || ! $rule->available()) {
                // A check that no longer runs cannot keep its observations open for ever.
                $summary[$code] = ['state' => 'off', 'seen' => 0, 'new' => 0, 'reopened' => 0, 'resolved' => $this->resolveUnseen($code, $run)];

                continue;
            }
            try {
                $counts = ['seen' => 0, 'new' => 0, 'reopened' => 0];
                $batch = [];
                foreach ($rule->detect($settings, $today) as $detection) {
                    $batch[$detection->subjectKey] = $detection;
                    if (count($batch) >= self::BATCH) {
                        $this->writeBatch($rule, $batch, $run, $counts);
                        $batch = [];
                    }
                }
                $this->writeBatch($rule, $batch, $run, $counts);
                $summary[$code] = ['state' => 'ran', ...$counts, 'resolved' => $this->resolveUnseen($code, $run)];
            } catch (Throwable $exception) {
                Log::error('Human resource audit check failed', ['rule' => $code, 'exception' => $exception->getMessage()]);
                report($exception);
                $summary[$code] = ['state' => 'failed', 'seen' => 0, 'new' => 0, 'reopened' => 0, 'resolved' => 0];
            }
        }
        $settings->forceFill(['checks_run_at' => now(), 'checks_summary' => $summary])->save();
        $this->audit->execute(AuditEventType::HrAuditChecksRun, $actor, null, null, null, ['checks' => $summary]);

        return $summary;
    }

    /** An auditor read the observation and decided it is not a finding, with the reason. */
    public function dismiss(User $actor, HrAuditObservation $observation, string $reason): void
    {
        if (! $this->access->canConduct($actor) && ! $this->access->canManage($actor)) {
            throw ValidationException::withMessages(['observation' => __('hr_audit::messages.errors.not_allowed')]);
        }
        if ($observation->employee_id !== null && $actor->employee_id !== null && (string) $observation->employee_id === (string) $actor->employee_id) {
            throw ValidationException::withMessages(['observation' => __('hr_audit::messages.errors.own_record')]);
        }
        $changed = HrAuditObservation::query()->whereKey($observation->id)->where('status', HrAuditStatus::OBSERVATION_OPEN)->update([
            'status' => HrAuditStatus::OBSERVATION_DISMISSED, 'dismiss_reason' => $reason, 'decided_by' => $actor->id, 'decided_at' => now(), 'updated_at' => now(),
        ]);
        if ($changed === 0) {
            throw ValidationException::withMessages(['observation' => __('hr_audit::messages.errors.observation_not_open')]);
        }
        $this->audit->execute(AuditEventType::HrAuditObservationDismissed, $actor, $observation, $observation->organization_id === null ? null : (string) $observation->organization_id, null, [
            'rule' => $observation->rule_code, 'subject' => $observation->subject_key,
        ], $reason);
    }

    /**
     * @param  array<string, Detection>  $batch  by subject key
     * @param  array{seen: int, new: int, reopened: int}  $counts
     */
    private function writeBatch(AuditRule $rule, array $batch, string $run, array &$counts): void
    {
        if ($batch === []) {
            return;
        }
        $code = $rule->code();
        $existing = HrAuditObservation::query()->where('rule_code', $code)->whereIn('subject_key', array_keys($batch))
            ->get(['id', 'subject_key', 'status'])->keyBy('subject_key');
        $now = now();
        $insert = [];
        $touch = [];
        $reopen = [];

        foreach ($batch as $key => $detection) {
            $counts['seen']++;
            $row = $existing->get($key);
            if ($row === null) {
                $counts['new']++;
                $insert[] = [
                    'id' => (string) Str::uuid(), 'rule_code' => $code, 'area' => $rule->area(), 'severity' => $rule->severity(),
                    'organization_id' => $detection->organizationId, 'employee_id' => $detection->employeeId, 'subject_key' => $key,
                    'detail' => json_encode($detection->detail, JSON_UNESCAPED_UNICODE), 'status' => HrAuditStatus::OBSERVATION_OPEN,
                    'first_seen_at' => $now, 'last_seen_at' => $now, 'seen_run' => $run, 'created_at' => $now, 'updated_at' => $now,
                ];
            } elseif ($row->status === HrAuditStatus::OBSERVATION_RESOLVED) {
                $counts['reopened']++;
                $reopen[$row->id] = $detection;
            } else {
                $touch[$row->id] = $detection;
            }
        }
        if ($insert !== []) {
            // insertOrIgnore: a second run at the same moment may have written the row already.
            HrAuditObservation::query()->insertOrIgnore($insert);
        }
        // Where the institution or the facts changed since the first sighting, the row follows the records.
        foreach ($touch as $id => $detection) {
            HrAuditObservation::query()->whereKey($id)->update([
                'last_seen_at' => $now, 'seen_run' => $run, 'organization_id' => $detection->organizationId, 'detail' => json_encode($detection->detail, JSON_UNESCAPED_UNICODE),
                'severity' => $rule->severity(), 'updated_at' => $now,
            ]);
        }
        foreach ($reopen as $id => $detection) {
            HrAuditObservation::query()->whereKey($id)->update([
                'status' => HrAuditStatus::OBSERVATION_OPEN, 'resolved_at' => null, 'first_seen_at' => $now, 'last_seen_at' => $now, 'seen_run' => $run,
                'organization_id' => $detection->organizationId, 'detail' => json_encode($detection->detail, JSON_UNESCAPED_UNICODE), 'updated_at' => $now,
            ]);
        }
    }

    /** Open observations of a check that it did not see in the run that just ended. */
    private function resolveUnseen(string $code, string $run): int
    {
        return HrAuditObservation::query()->where('rule_code', $code)->where('status', HrAuditStatus::OBSERVATION_OPEN)
            ->where(fn ($where) => $where->whereNull('seen_run')->orWhere('seen_run', '!=', $run))
            ->update(['status' => HrAuditStatus::OBSERVATION_RESOLVED, 'resolved_at' => now(), 'updated_at' => now()]);
    }
}
