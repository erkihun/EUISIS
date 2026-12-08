import { useMemo, useState } from 'react';
import { useLocale } from '@/hooks/useLocale';
import { Card, EmptyState, cx } from '@euisis/ui';

export type BreakdownSlice = {
    key: string;
    label_en: string | null;
    label_am: string | null;
    total: number;
    filled: number;
    vacant: number;
    /** Only in the list by work unit: the institution's own row, or a unit and how deep it sits. */
    kind?: 'organization' | 'unit';
    depth?: number;
};

export type Breakdowns = {
    grouping: 'organization' | 'unit';
    by_group: BreakdownSlice[];
    /** Every institution in view, each followed by its units in the order of its structure. */
    by_unit: BreakdownSlice[];
    by_grade_level: BreakdownSlice[];
    /** Grade levels within each institution, keyed by institution id. */
    by_grade_level_of: Record<string, BreakdownSlice[]>;
};

type Props = {
    breakdowns: Breakdowns;
};

const FILLED = 'bg-emerald-500 dark:bg-emerald-400';
const VACANT = 'bg-amber-400 dark:bg-amber-500';

/**
 * Occupancy by institution, by work unit and by grade level, the lists side by side and each one
 * complete: every group is a row, none is rolled into "other". The list by work unit follows the
 * structure: an institution's units in tree order, each level one step in. With several
 * institutions in view it shows one at a time: the one clicked in the list by institution. A list longer than its
 * panel scrolls inside it. Each bar's length is the group's size relative to the largest group in its
 * list, and its split is filled vs vacant within that group. Full labels wrap instead of being truncated.
 */
export default function PositionOccupancyBreakdown({ breakdowns }: Props) {
    const { locale, t } = useLocale();
    const useAmharic = locale === 'am';

    const [picked, setPicked] = useState<string | null>(null);

    // The institution whose units are shown: the clicked one, else the first of the list by institution.
    const institutionIds = useMemo(
        () => breakdowns.by_unit.filter((slice) => slice.kind === 'organization').map((slice) => slice.key.replace('organization:', '')),
        [breakdowns.by_unit],
    );
    const pickable = breakdowns.grouping !== 'unit' && institutionIds.length > 1;
    const shownInstitution = !pickable
        ? null
        : picked !== null && institutionIds.includes(picked)
            ? picked
            : breakdowns.by_group.find((slice) => institutionIds.includes(slice.key))?.key ?? institutionIds[0];

    // Only a click narrows the grade levels: before it they cover every institution, as the tiles above do.
    const pickedInstitution = pickable && picked !== null && institutionIds.includes(picked) ? picked : null;
    const institutionName = (institutionId: string): string | null => {
        const slice = breakdowns.by_unit.find((candidate) => candidate.key === `organization:${institutionId}`);
        return slice === undefined ? null : (useAmharic ? slice.label_am : slice.label_en) ?? slice.label_en;
    };

    const sections = useMemo(() => {
        // One institution's units: the rows after its own row, up to the next institution's. The
        // institution itself is not a work unit and is not listed (owner, 2026-12-08); it is named under the heading.
        const unitsOf = (institutionId: string | null) => {
            const start = institutionId === null ? -1 : breakdowns.by_unit.findIndex((slice) => slice.key === `organization:${institutionId}`);
            if (institutionId !== null && start < 0) return [];
            const next = institutionId === null ? -1 : breakdowns.by_unit.findIndex((slice, index) => index > start && slice.kind === 'organization');
            return breakdowns.by_unit
                .slice(start + 1, next < 0 ? undefined : next)
                .filter((slice) => slice.kind !== 'organization')
                .map((slice) => ({ ...slice, depth: Math.max(0, (slice.depth ?? 1) - 1) }));
        };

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
                    depth: slice.depth ?? 0,
                };
            });
        };

        return [
            // One institution only: its row heads the list by work unit, so a list by institution adds nothing.
            ...(breakdowns.grouping === 'unit' ? [] : [{ key: 'group', label: t('positions.organization'), rows: rowsFor(breakdowns.by_group), hint: null as string | null }]),
            {
                key: 'unit',
                label: t('positions.organizationUnit'),
                rows: rowsFor(unitsOf(shownInstitution)),
                hint: shownInstitution === null ? null : institutionName(shownInstitution),
            },
            {
                key: 'grade_level',
                label: t('positions.gradeLevel'),
                // Every institution together until one is clicked; then that institution's own grade levels.
                rows: rowsFor(pickedInstitution === null ? breakdowns.by_grade_level : breakdowns.by_grade_level_of[pickedInstitution] ?? []),
                hint: pickedInstitution === null ? null : institutionName(pickedInstitution),
            },
        ];
    }, [breakdowns, useAmharic, t, shownInstitution, pickedInstitution, pickable]);

    return (
        <Card className="p-5">
            <div className="mb-4">
                <h2 className="text-sm font-semibold text-(--app-foreground)">{t('positions.occupancyBreakdown')}</h2>
                <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-(--app-muted-foreground)">
                    <span className="inline-flex items-center gap-1.5"><span className={cx('h-2 w-2 rounded-full', FILLED)} aria-hidden="true" />{t('positions.filled')}</span>
                    <span className="inline-flex items-center gap-1.5"><span className={cx('h-2 w-2 rounded-full', VACANT)} aria-hidden="true" />{t('positions.vacant')}</span>
                </p>
            </div>

            <div className={cx('grid gap-x-8 gap-y-6', sections.length === 2 ? 'lg:grid-cols-2' : 'lg:grid-cols-3')}>
                {sections.map((section) => (
                    <section key={section.key} aria-labelledby={`occupancy-${section.key}`} className="min-w-0">
                        <h3 id={`occupancy-${section.key}`} className="mb-3 flex items-baseline justify-between gap-3 border-b border-(--app-border) pb-2 text-xs font-semibold tracking-wide text-(--app-muted-foreground) uppercase">
                            {section.label}
                            <span className="tabular-nums font-normal">{section.rows.length.toLocaleString()}</span>
                        </h3>
                        {section.hint !== null && <p className="mb-3 text-xs text-(--app-muted-foreground)">{section.hint}</p>}
                        {section.rows.length === 0 ? (
                            <EmptyState title={section.key === 'unit' ? t('positions.noWorkUnitsToList') : t('positions.noPositionStatusFound')} />
                        ) : (
                            <ul className="max-h-[26rem] space-y-3.5 overflow-y-auto pr-2">
                                {section.rows.map((row) => (
                                    <li key={row.key} style={row.depth > 0 ? { paddingInlineStart: `${Math.min(row.depth, 6) * 0.875}rem` } : undefined}
                                        className={cx(section.key === 'group' && pickable && 'relative -mx-2 rounded-lg px-2 py-1.5 hover:bg-(--app-surface-muted)', section.key === 'group' && pickable && row.key === shownInstitution && 'bg-(--app-surface-muted) ring-1 ring-(--app-border)')}>
                                        {/* The whole row of an institution is the button that shows its work units. */}
                                        {section.key === 'group' && pickable && (
                                            <button type="button" className="absolute inset-0 rounded-lg focus-visible:outline-2 focus-visible:outline-primary" aria-pressed={row.key === picked}
                                                aria-label={`${row.label}: ${t('positions.organizationUnit')}`} onClick={() => setPicked(row.key === picked ? null : row.key)} />
                                        )}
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
