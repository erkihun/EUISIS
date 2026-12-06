import SettingsShell from '@/Components/settings/SettingsShell';
import EmptyState from '@/Components/EmptyState';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import DayStrip, { DayLegend, formatWorkMinutes, type WorkWeekScheduleSummary } from '@/Components/WorkWeeks/DayStrip';
import { Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { useLocale } from '@/hooks/useLocale';
import { localizedName } from '@/utils/localizedName';
import {
    FilterField, FilterPanel, ListPagination, TableCard, TableTools, buttonClassName, cx, hasFilterQuery, inputClassName, selectClassName,
    tableBodyClassName, tableCellClassName, tableClassName, tableHeadClassName, tableHeaderCellClassName, tableRowClassName,
} from '@/Components/ui';

type Named = { name_en: string; name_am: string | null; detail?: string | null };
type Schedule = WorkWeekScheduleSummary & { is_active: boolean; assignments_count: number };
type Assignment = {
    id: number;
    subject_type: 'organization' | 'organization_unit' | 'employee';
    subject: Named;
    organization: Named | null;
    schedule: WorkWeekScheduleSummary;
    effective_from: string;
    effective_to: string | null;
    is_current: boolean;
    can_end: boolean;
};
type Props = {
    workWeekSchedules: Schedule[];
    workWeekAssignments: Assignment[];
    workWeekMeta: { current_page: number; last_page: number; total: number; per_page: number };
    workWeekOrganizations: { id: string; name_en: string; name_am: string | null; schedule: string }[];
    workWeekFilters: { organization_id: string | null; subject_type: string | null; show_ended: boolean };
    workWeekCan: { manage: boolean; assign: boolean };
};

/** Organization Structure → Work Weeks (ADR 0046). */
export default function WorkWeeksIndex({ workWeekSchedules, workWeekAssignments, workWeekMeta, workWeekOrganizations, workWeekFilters, workWeekCan }: Props) {
    const { t, locale } = useLocale();
    const name = (n: Named | WorkWeekScheduleSummary | null) => (n ? localizedName(n.name_en, n.name_am, locale) : '—');
    const defaultSchedule = workWeekSchedules.find((s) => s.is_default);
    const [ending, setEnding] = useState<number | null>(null);

    function filter(e: FormEvent<HTMLFormElement>) {
        const fd = new FormData(e.currentTarget);
        router.get(route('work-weeks.index'), Object.fromEntries([...fd.entries()].filter(([, v]) => v !== '')), { preserveState: true });
    }

    return (
        <SettingsShell
            active="work_weeks"
            title={t('workWeeks.title')}
            description={t('workWeeks.description')}
            actions={
                <>
                    {workWeekCan.manage && <Link href={route('work-weeks.schedules.create')} className={buttonClassName({ variant: 'secondary' })}>+ {t('workWeeks.addSchedule')}</Link>}
                    {workWeekCan.assign && <Link href={route('work-weeks.assignments.create')} className={buttonClassName({ variant: 'primary' })}>{t('workWeeks.assign')}</Link>}
                </>
            }
        >
            <div className="space-y-6">
                <TableCard
                    title={t('workWeeks.schedulesTitle')}
                    description={
                        <span className="space-y-1">
                            <span className="block">{t('workWeeks.schedulesHint')}</span>
                            {defaultSchedule && <span className="block font-medium text-(--app-foreground)">{t('workWeeks.defaultNote').replace('{name}', name(defaultSchedule))}</span>}
                        </span>
                    }
                    actions={<DayLegend />}
                >
                    {workWeekSchedules.length === 0 ? <EmptyState description={t('workWeeks.noSchedules')} /> : (
                        <div className="overflow-x-auto">
                            <table className={tableClassName}>
                                <thead className={tableHeadClassName}>
                                    <tr>
                                        <th className={cx(tableHeaderCellClassName, 'text-left')}>{t('workWeeks.name')}</th>
                                        <th className={cx(tableHeaderCellClassName, 'text-left')}>{t('workWeeks.days')}</th>
                                        <th className={cx(tableHeaderCellClassName, 'text-left')}>{t('workWeeks.hoursColumn')}</th>
                                        <th className={cx(tableHeaderCellClassName, 'text-right')}>{t('workWeeks.inUse')}</th>
                                        <th className={cx(tableHeaderCellClassName, 'text-left')}>{t('workWeeks.status')}</th>
                                        <th className={cx(tableHeaderCellClassName, 'text-right')} />
                                    </tr>
                                </thead>
                                <tbody className={tableBodyClassName}>
                                    {workWeekSchedules.map((s) => (
                                        <tr key={s.id ?? s.code} className={cx(tableRowClassName, !s.is_active && 'opacity-60')}>
                                            <td className={cx(tableCellClassName, 'font-medium text-(--app-foreground)')}>
                                                {name(s)}
                                                {s.is_default && <span className="ml-2 rounded-full bg-(--color-primary-50,#eef1fa) px-2 py-0.5 text-xs font-semibold text-primary">{t('workWeeks.defaultBadge')}</span>}
                                                {s.counts_statutory_deadlines && <span className="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">{t('workWeeks.statutoryBadge')}</span>}
                                            </td>
                                            <td className={tableCellClassName}><DayStrip days={s.days} /></td>
                                            <td className={cx(tableCellClassName, 'tabular-nums', s.weekly_minutes == null && 'text-(--app-muted-foreground)')}>
                                                {s.weekly_minutes == null ? t('workWeeks.noHours') : formatWorkMinutes(s.weekly_minutes, t)}
                                            </td>
                                            <td className={cx(tableCellClassName, 'text-right tabular-nums')}>{s.assignments_count}</td>
                                            <td className={cx(tableCellClassName, 'text-(--app-muted-foreground)')}>{s.is_active ? t('workWeeks.active') : t('workWeeks.inactive')}</td>
                                            <td className={cx(tableCellClassName, 'text-right')}>
                                                {workWeekCan.manage && s.id !== null && <Link href={route('work-weeks.schedules.edit', s.id)} className="text-sm font-medium text-primary hover:underline">{t('common.edit')}</Link>}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </TableCard>

                <div className="space-y-4">
                    <FilterPanel onSubmit={filter} onReset={() => router.get(route('work-weeks.index'))} hasActiveFilters={hasFilterQuery()}>
                        <FilterField label={t('workWeeks.institution')}>
                            <select name="organization_id" defaultValue={workWeekFilters.organization_id ?? ''} className={cx(selectClassName, 'w-full')}>
                                <option value="">{t('workWeeks.allInstitutions')}</option>
                                {workWeekOrganizations.map((o) => <option key={o.id} value={o.id}>{name(o)}</option>)}
                            </select>
                        </FilterField>
                        <FilterField label={t('workWeeks.who')}>
                            <select name="subject_type" defaultValue={workWeekFilters.subject_type ?? ''} className={cx(selectClassName, 'w-full')}>
                                <option value="">{t('workWeeks.allTypes')}</option>
                                {(['organization', 'organization_unit', 'employee'] as const).map((type) => <option key={type} value={type}>{t(`workWeeks.subjectTypes.${type}`)}</option>)}
                            </select>
                        </FilterField>
                        <FilterField label={t('workWeeks.showEnded')}>
                            <label className="flex min-h-10 items-center gap-2 text-sm">
                                <input type="checkbox" name="show_ended" value="1" defaultChecked={workWeekFilters.show_ended} className="h-4 w-4 rounded-sm" />
                                {t('workWeeks.showEnded')}
                            </label>
                        </FilterField>
                    </FilterPanel>

                    <TableCard title={t('workWeeks.assignmentsTitle')} description={t('workWeeks.assignmentsHint')}>
                        {workWeekAssignments.length === 0 ? <EmptyState description={t('workWeeks.noAssignments')} /> : (
                            <div className="overflow-x-auto">
                                <TableTools id="work-week-assignments">
                                    <table className={tableClassName}>
                                        <thead className={tableHeadClassName}>
                                            <tr>
                                                <th className={cx(tableHeaderCellClassName, 'text-left')}>{t('workWeeks.who')}</th>
                                                <th className={cx(tableHeaderCellClassName, 'text-left')}>{t('workWeeks.institution')}</th>
                                                <th className={cx(tableHeaderCellClassName, 'text-left')}>{t('workWeeks.workWeek')}</th>
                                                <th className={cx(tableHeaderCellClassName, 'text-left')}>{t('workWeeks.from')}</th>
                                                <th className={cx(tableHeaderCellClassName, 'text-left')}>{t('workWeeks.until')}</th>
                                                <th className={cx(tableHeaderCellClassName, 'text-right')} />
                                            </tr>
                                        </thead>
                                        <tbody className={tableBodyClassName}>
                                            {workWeekAssignments.map((a) => (
                                                <AssignmentRow key={a.id} assignment={a} name={name} ending={ending === a.id} onEnding={(on) => setEnding(on ? a.id : null)} />
                                            ))}
                                        </tbody>
                                    </table>
                                </TableTools>
                            </div>
                        )}
                        <ListPagination meta={workWeekMeta} />
                    </TableCard>
                </div>
            </div>
        </SettingsShell>
    );
}

function AssignmentRow({ assignment: a, name, ending, onEnding }: {
    assignment: Assignment;
    name: (n: Named | WorkWeekScheduleSummary | null) => string;
    ending: boolean;
    onEnding: (on: boolean) => void;
}) {
    const { t } = useLocale();
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({ effective_to: a.effective_from > today ? a.effective_from : today });
    const status = a.is_current ? t('workWeeks.current') : a.effective_from > today ? t('workWeeks.upcoming') : t('workWeeks.ended');

    function end(e: FormEvent) {
        e.preventDefault();
        form.patch(route('work-weeks.assignments.end', a.id), { preserveScroll: true, onSuccess: () => onEnding(false) });
    }

    return (
        <>
            <tr className={tableRowClassName}>
                <td className={cx(tableCellClassName, 'text-(--app-foreground)')}>
                    <span className="mr-2 rounded-sm bg-(--app-surface-muted) px-1.5 py-0.5 text-xs text-(--app-muted-foreground)">{t(`workWeeks.subjectTypes.${a.subject_type}`)}</span>
                    <span className="font-medium">{name(a.subject)}</span>
                    {a.subject.detail && <span className="ml-1 text-xs text-(--app-muted-foreground)">{a.subject.detail}</span>}
                </td>
                <td className={cx(tableCellClassName, 'text-(--app-muted-foreground)')}>{name(a.organization)}</td>
                <td className={tableCellClassName}>
                    <span className="block text-sm text-(--app-foreground)">{name(a.schedule)}</span>
                    <DayStrip days={a.schedule.days} className="mt-1" />
                </td>
                <td className={tableCellClassName}><LocalizedDateDisplay value={a.effective_from} /></td>
                <td className={tableCellClassName}>
                    {a.effective_to ? <LocalizedDateDisplay value={a.effective_to} /> : <span className="text-(--app-muted-foreground)">{t('workWeeks.untilFurtherNotice')}</span>}
                    <span className="block text-xs text-(--app-muted-foreground)">{status}</span>
                </td>
                <td className={cx(tableCellClassName, 'text-right')}>
                    {a.can_end && !ending && <button type="button" onClick={() => onEnding(true)} className="text-sm font-medium text-red-700 hover:underline dark:text-red-400">{t('workWeeks.end')}</button>}
                </td>
            </tr>
            {ending && (
                <tr className="bg-(--app-surface-muted)">
                    <td colSpan={6} className={tableCellClassName}>
                        <form onSubmit={end} className="flex flex-wrap items-end gap-3">
                            <label className="space-y-1 text-sm">
                                <span className="block font-medium text-(--app-foreground)">{t('workWeeks.endLastDay')}</span>
                                <LocalizedDatePicker className={cx(inputClassName, 'w-52')} value={form.data.effective_to} onChange={(iso) => form.setData('effective_to', iso)} required />
                            </label>
                            <button type="submit" disabled={form.processing} className={buttonClassName({ variant: 'destructive' })}>{t('workWeeks.endConfirm')}</button>
                            <button type="button" onClick={() => onEnding(false)} className={buttonClassName({ variant: 'secondary' })}>{t('common.cancel')}</button>
                            <p className="basis-full text-xs text-(--app-muted-foreground)">{t('workWeeks.endHint')}</p>
                            {form.errors.effective_to && <p className="basis-full text-xs text-red-600">{form.errors.effective_to}</p>}
                        </form>
                    </td>
                </tr>
            )}
        </>
    );
}
