<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Infrastructure\Console;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\FaceVerification\Application\Services\FaceSettings;
use Modules\FaceVerification\Domain\Models\FaceEnrollment;
use Modules\FaceVerification\Domain\Models\FaceVerificationAttempt;

/**
 * Retention (ADR 0063 §9): deletes the templates of employees who have left
 * (retired, terminated, deceased) and the face check log older than the
 * retention period. Runs daily; safe to run again.
 */
class PruneFaceDataCommand extends Command
{
    /** Employees in these states keep no template. */
    public const GONE = [EmployeeStatus::Retired, EmployeeStatus::Terminated, EmployeeStatus::Deceased];

    protected $signature = 'face-verification:prune';

    protected $description = 'Delete face templates of employees who have left and face check records past the retention period';

    public function handle(FaceSettings $settings, WriteAuditLogAction $audit): int
    {
        $gone = array_map(static fn (EmployeeStatus $status): string => $status->value, self::GONE);
        $templates = 0;
        FaceEnrollment::query()
            ->whereIn('employee_id', Employee::query()->whereIn('status', $gone)->select('id'))
            ->chunkById(500, function ($chunk) use (&$templates): void {
                foreach ($chunk as $enrollment) {
                    $enrollment->delete();
                    $templates++;
                }
            });

        $days = max(1, (int) $settings->current()->attempt_retention_days);
        $attempts = FaceVerificationAttempt::query()->where('attempted_at', '<', CarbonImmutable::now('UTC')->subDays($days))->delete();

        if ($templates > 0 || $attempts > 0) {
            $audit->execute(AuditEventType::FaceDataPruned, null, null, null, newValues: ['templates_deleted' => $templates, 'attempts_deleted' => $attempts, 'retention_days' => $days]);
        }
        $this->info("Templates deleted: {$templates}. Check records deleted: {$attempts}.");

        return self::SUCCESS;
    }
}
