<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use Illuminate\Support\Carbon;
use Modules\Performance\Contracts\Data\AgreementStatus;
use Modules\Performance\Domain\Enums\KpiDataSource;
use Modules\Performance\Domain\Models\EmployeePerformanceAgreement;
use Modules\Performance\Domain\Models\EmployeePerformanceItem;

/**
 * Keeps the measured actuals of open agreements current.
 *
 * Items measured from approved daily activity or from a registered system
 * source (cards issued, transfers completed) used to change only when a
 * manager pressed Sync on each item. This re-measures them the same way the
 * Sync button does — over the whole agreement period — so the row it writes
 * is the same row the button writes and nothing is counted twice. Manually
 * entered items are never touched; finalized and closed agreements neither.
 *
 * Client ratings are left out on purpose: public submissions must not move
 * an EPMS figure on their own (docs/employee-feedback-security.md,
 * "Performance boundary"). Those items still change only through Sync.
 */
final class AgreementActualsSync
{
    public const OPEN = [AgreementStatus::Agreed, AgreementStatus::Active, AgreementStatus::UnderReview];

    private const SOURCES = [KpiDataSource::DailyActivity, KpiDataSource::SystemTransaction];

    public function __construct(private readonly KpiActualService $actuals) {}

    /** @return int number of items re-measured */
    public function syncAgreement(EmployeePerformanceAgreement $agreement): int
    {
        if (! in_array($agreement->status, self::OPEN, true)) {
            return 0;
        }

        $items = $agreement->items()
            ->whereIn('data_source_type', array_map(fn (KpiDataSource $source) => $source->value, self::SOURCES))
            ->with(['kpi', 'agreement'])
            ->get();

        $synced = 0;
        foreach ($items as $item) {
            if ($item->kpi?->system_source_key === SystemKpiSourceRegistry::SERVICE_FEEDBACK) {
                continue;
            }
            $this->syncItem($item, $agreement);
            $synced++;
        }

        return $synced;
    }

    /** @return array{agreements: int, items: int} */
    public function syncOpenAgreements(): array
    {
        $agreements = 0;
        $items = 0;

        EmployeePerformanceAgreement::query()
            ->whereIn('status', array_map(fn (AgreementStatus $status) => $status->value, self::OPEN))
            ->whereHas('items', fn ($item) => $item->whereIn('data_source_type', array_map(fn (KpiDataSource $source) => $source->value, self::SOURCES)))
            ->orderBy('id')
            ->chunkById(100, function ($chunk) use (&$agreements, &$items): void {
                foreach ($chunk as $agreement) {
                    try {
                        $items += $this->syncAgreement($agreement);
                        $agreements++;
                    } catch (\Throwable $exception) {
                        // One agreement with bad master data must not stop the nightly run.
                        report($exception);
                    }
                }
            });

        return ['agreements' => $agreements, 'items' => $items];
    }

    private function syncItem(EmployeePerformanceItem $item, EmployeePerformanceAgreement $agreement): void
    {
        $from = Carbon::parse($agreement->effective_from);
        $to = Carbon::parse($agreement->effective_to);

        $this->actuals->syncDailyActivity($item, $from, $to) ?? $this->actuals->syncSystem($item, $from, $to);
    }
}
