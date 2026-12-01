import { useMemo } from 'react';
import { useLocale } from '@/hooks/useLocale';
import { Card, EmptyState, cx } from '@euisis/ui';

export type BreakdownSlice = {
    key: string;
    label_en: string | null;
    label_am: string | null;
    total: number;
    filled: number;
    vacant: number;
};

export type Breakdowns = {
    grouping: 'organization' | 'unit';
    by_group: BreakdownSlice[];
    by_grade_level: BreakdownSlice[];
    by_job_family: BreakdownSlice[];
};

type Props = {
    breakdowns: Breakdowns;
};

const FILLED = 'bg-emerald-500 dark:bg-emerald-400';
const VACANT = 'bg-amber-400 dark:bg-amber-500';

/**
 * Occupancy by institution (or unit), by grade level and by job family, the three lists side by side
 * and each one complete: every group is a row, none is rolled into "other". A list longer than its
 * panel scrolls inside it. Each bar's length is the group's size relative to the largest group in its
 * list, and its split is filled vs vacant within that group. Full labels wrap instead of being truncated.
 */
export default function PositionOccupancyBreakdown({ breakdowns }: Props) {
    const { locale, t } = useLocale();
    const useAmharic = locale === 'am';

    const sections = useMemo(() => {
        const rowsFor = (data: BreakdownSlice[]) => {
            const largest = Math.max(1, ...data.map((slice) => slice.total));
            return data.map((slice) => {
                const named = (useAmharic ? slice.label_am : slice.label_en) ?? slice.label_en;
                // Percentages are relative to the row's own total: each bar reads as its own occupancy split.
                const share = (value: number) => (slice.total > 0 ? (value / slice.total) * 100 : 0);
                return {
                    key: slice.key,
                    label: named ?? t('positions.notSpecified'),
                    filled: slice.filled,
                    vacant: slice.vacant,
                    total: slice.total,
                    filledPercent: share(slice.filled),
                    vacantPercent: share(slice.vacant),
                    scale: (slice.total / largest) * 100,
                };
            });
        };

        return [
            {
                key: 'group',
                label: breakdowns.grouping === 'unit' ? t('positions.organizationUnit') : t('positions.organization'),
                rows: rowsFor(breakdowns.by_group),
            },
            { key: 'grade_level', label: t('positions.gradeLevel'), rows: rowsFor(breakdowns.by_grade_level) },
            { key: 'job_family', label: t('positions.jobFamily'), rows: rowsFor(breakdowns.by_job_family) },
        ];
    }, [breakdowns, useAmharic, t]);

    return (
        <Card className="p-5">
            <div className="mb-4">
                <h2 className="text-sm font-semibold text-(--app-foreground)">{t('positions.occupancyBreakdown')}</h2>
                <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-(--app-muted-foreground)">
                    <span className="inline-flex items-center gap-1.5"><span className={cx('h-2 w-2 rounded-full', FILLED)} aria-hidden="true" />{t('positions.filled')}</span>
                    <span className="inline-flex items-center gap-1.5"><span className={cx('h-2 w-2 rounded-full', VACANT)} aria-hidden="true" />{t('positions.vacant')}</span>
                </p>
            </div>

            <div className="grid gap-x-8 gap-y-6 lg:grid-cols-3">
                {sections.map((section) => (
                    <section key={section.key} aria-labelledby={`occupancy-${section.key}`} className="min-w-0">
                        <h3 id={`occupancy-${section.key}`} className="mb-3 flex items-baseline justify-between gap-3 border-b border-(--app-border) pb-2 text-xs font-semibold tracking-wide text-(--app-muted-foreground) uppercase">
                            {section.label}
                            <span className="tabular-nums font-normal">{section.rows.length.toLocaleString()}</span>
                        </h3>
                        {section.rows.length === 0 ? (
                            <EmptyState title={t('positions.noPositionStatusFound')} />
                        ) : (
                            <ul className="max-h-[26rem] space-y-3.5 overflow-y-auto pr-2">
                                {section.rows.map((row) => (
                                    <li key={row.key}>
                                        {/* A long name keeps the full line; its figures drop to the next one. */}
                                        <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 text-sm">
                                            <span className={cx('font-medium', row.total > 0 ? 'text-(--app-foreground)' : 'text-(--app-muted-foreground)')}>{row.label}</span>
                                            <span className="ml-auto shrink-0 tabular-nums text-(--app-muted-foreground)">
                                                {row.filled.toLocaleString()} / {row.total.toLocaleString()}{row.total > 0 ? ` · ${Math.round(row.filledPercent)}%` : ''}
                                            </span>
                                        </div>
                                        <div className="mt-1.5 h-2.5 rounded-full bg-(--app-surface-muted)">
                                            {row.total > 0 && (
                                                <div className="flex h-full overflow-hidden rounded-full" style={{ width: `${Math.max(row.scale, 2)}%` }}
                                                    role="img" aria-label={`${row.label}: ${row.filled} ${t('positions.filled')}, ${row.vacant} ${t('positions.vacant')}`}>
                                                    <div className={FILLED} style={{ width: `${row.filledPercent}%` }} title={`${t('positions.filled')}: ${row.filled}`} />
                                                    <div className={VACANT} style={{ width: `${row.vacantPercent}%` }} title={`${t('positions.vacant')}: ${row.vacant}`} />
                                                </div>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                ))}
            </div>
        </Card>
    );
}
