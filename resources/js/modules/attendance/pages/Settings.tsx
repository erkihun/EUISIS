import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { PencilIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Notice, cardCls, inputCls, mutedCls, primaryBtn, sectionTitleCls, useAttendance, type Paginated } from '@/modules/attendance/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

export type CheckInPattern = 'in_only' | 'in_out' | 'four';
export type CorrectionRoute = 'supervisor' | 'hr';

export interface AttendanceRules {
    enabled: boolean;
    starts_on: string | null;
    check_in_pattern: CheckInPattern;
    late_grace_minutes: number;
    early_grace_minutes: number;
    duplicate_window_minutes: number;
    correction_window_days: number;
    correction_route: CorrectionRoute;
    reason: string | null;
}

interface InstitutionRow extends AttendanceRules {
    id: string;
    name_en: string | null;
    name_am: string | null;
    own: boolean;
}

interface Props {
    attendanceCity: AttendanceRules;
    attendanceInstitutions: Paginated<InstitutionRow>;
    attendanceOwnCount: number;
    attendanceFilters: { search: string; only: '' | 'own' };
}

/** The city-wide attendance rules, and each institution: whether it follows them or its own. */
export default function Settings({ attendanceCity: city, attendanceInstitutions: institutions, attendanceOwnCount: ownCount, attendanceFilters: filters }: Props): JSX.Element {
    const { at, name, date } = useAttendance();
    const [search, setSearch] = useState(filters.search);
    const [only, setOnly] = useState(filters.only);
    const [returning, setReturning] = useState<InstitutionRow | null>(null);
    const [busy, setBusy] = useState(false);
    const on = (rules: AttendanceRules): boolean => rules.enabled && rules.starts_on !== null;

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        const query: Record<string, string> = {};
        if (search !== '') query.search = search;
        if (only !== '') query.only = only;
        router.get(route('attendance.settings'), query, { preserveState: true });
    };
    const followCity = () => {
        if (returning === null) return;
        router.delete(route('attendance.settings.destroy', returning.id), {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => { setBusy(false); setReturning(null); },
        });
    };

    const cityFacts: Array<[string, string]> = [
        [at('settings.state'), on(city) ? at('settings.on') : at('settings.off')],
        [at('settings.startsOn'), date(city.starts_on)],
        [at('settings.pattern'), at(`pattern.${city.check_in_pattern}`)],
        [at('settings.lateGrace'), at('common.minutes', { count: city.late_grace_minutes })],
        [at('settings.earlyGrace'), at('common.minutes', { count: city.early_grace_minutes })],
        [at('settings.duplicate'), at('common.minutes', { count: city.duplicate_window_minutes })],
        [at('settings.window'), at('settings.windowDays', { count: city.correction_window_days })],
        [at('settings.route'), at(`settingsRoute.${city.correction_route}`)],
    ];

    return (
        <AuthenticatedLayout header={<PageHeader title={at('settings.title')} description={at('settings.description')} />}>
            <Head title={at('settings.title')} />
            <div className="space-y-4 pb-4">
                <section className={cx(cardCls, 'space-y-4')} aria-labelledby="attendance-city-title">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="attendance-city-title" className={sectionTitleCls}>{at('settings.cityTitle')}</h2>
                            <p className={cx(mutedCls, 'mt-1')}>{at('settings.cityHelp')}</p>
                        </div>
                        <Link href={route('attendance.settings.city.edit')} className={primaryBtn}>{at('settings.editCity')}</Link>
                    </div>
                    <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-4">
                        {cityFacts.map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-xs font-medium text-(--app-muted-foreground)">{label}</dt>
                                <dd className="mt-0.5 text-sm text-(--app-foreground)">{value}</dd>
                            </div>
                        ))}
                    </dl>
                    {!on(city) && <Notice tone="warning">{at('settingsForm.cityOff')}</Notice>}
                </section>

                <FilterPanel onSubmit={apply} onReset={() => router.get(route('attendance.settings'))} hasActiveFilters={filters.search !== '' || filters.only !== ''}>
                    <FilterField label={at('common.search')} wide>
                        <input type="search" className={inputCls} value={search} onChange={(e) => setSearch(e.target.value)} />
                    </FilterField>
                    <FilterField label={at('settings.only')}>
                        <select className={inputCls} value={only} onChange={(e) => setOnly(e.target.value === 'own' ? 'own' : '')}>
                            <option value="">{at('settings.onlyAll')}</option>
                            <option value="own">{at('settings.onlyOwn')}</option>
                        </select>
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{at('settings.tableTitle')}</h2>
                        <span className={cx(mutedCls, 'text-xs')}>{at('settings.ownCount', { count: ownCount })}</span>
                    </div>
                    {institutions.data.length === 0 ? <EmptyState title={at('settings.emptyTitle')} description={at('settings.emptyDescription')} /> : (
                        <TableTools id="attendance-settings"><Table>
                            <THead>
                                <Tr>
                                    <Th>{at('common.institution')}</Th>
                                    <Th>{at('settings.source')}</Th>
                                    <Th>{at('settings.state')}</Th>
                                    <Th>{at('settings.startsOn')}</Th>
                                    <Th>{at('settings.pattern')}</Th>
                                    <Th>{at('settings.lateGrace')}</Th>
                                    <Th>{at('settings.earlyGrace')}</Th>
                                    <Th>{at('settings.window')}</Th>
                                    <Th>{at('settings.route')}</Th>
                                    <Th className="text-end">{at('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {institutions.data.map((row) => (
                                    <Tr key={row.id}>
                                        <Td className="font-medium text-(--app-foreground)">{name(row)}</Td>
                                        <Td className="whitespace-nowrap"><span className={badgeClassName(row.own ? 'info' : 'neutral')}>{row.own ? at('settings.sourceOwn') : at('settings.sourceCity')}</span></Td>
                                        <Td className="whitespace-nowrap"><span className={badgeClassName(on(row) ? 'success' : 'neutral')}>{on(row) ? at('settings.on') : at('settings.off')}</span></Td>
                                        <Td className="whitespace-nowrap">{date(row.starts_on)}</Td>
                                        <Td className="whitespace-nowrap">{at(`pattern.${row.check_in_pattern}`)}</Td>
                                        <Td className="whitespace-nowrap">{at('common.minutes', { count: row.late_grace_minutes })}</Td>
                                        <Td className="whitespace-nowrap">{at('common.minutes', { count: row.early_grace_minutes })}</Td>
                                        <Td className="whitespace-nowrap">{at('settings.windowDays', { count: row.correction_window_days })}</Td>
                                        <Td>{at(`settingsRoute.${row.correction_route}`)}</Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={row.own ? [
                                                    { label: at('settings.editOwn'), href: route('attendance.settings.edit', row.id), icon: <PencilIcon className="h-4 w-4" /> },
                                                    { label: at('settings.followCity'), onClick: () => setReturning(row), variant: 'danger', separatorBefore: true },
                                                ] : [
                                                    { label: at('settings.giveOwn'), href: route('attendance.settings.edit', row.id), icon: <PencilIcon className="h-4 w-4" /> },
                                                ]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={institutions} />
            </div>

            <ConfirmationDialog open={returning !== null} onClose={() => setReturning(null)} loading={busy} variant="danger"
                title={returning ? at('settings.followCityTitle', { name: name(returning) }) : ''}
                description={at('settings.followCityDescription')}
                confirmLabel={at('settings.followCity')} cancelLabel={at('common.cancel')} onConfirm={followCity} />
        </AuthenticatedLayout>
    );
}
