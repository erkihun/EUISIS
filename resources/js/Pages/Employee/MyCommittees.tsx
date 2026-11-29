import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import CommitteeMemberships, { type CommitteeMembership, useCommitteeText } from '@/Components/employees/portal/CommitteeMemberships';
import PortalPage from '@/Components/employees/portal/PortalPage';
import { Block } from '@/Components/employees/portal/ui';
import { badgeClassName, cx, tableBodyClassName, tableCellClassName, tableClassName, tableHeadClassName, tableHeaderCellClassName, tableRowClassName } from '@/Components/ui';
import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

type GrievanceCase = {
    id: string;
    reference_number: string;
    status: string | null;
    committee_name_en: string | null;
    committee_name_am: string | null;
    role: string;
    received_at: string | null;
    due_at: string | null;
};

type DisciplineCase = {
    id: string;
    case_number: string;
    status: string | null;
    role: string;
    committee_id: string | null;
    charged_at: string | null;
};

/**
 * My Portal → My Committees (ADR 0043): the committees the signed-in
 * employee sits on, and the cases now before them as a member. A case opens
 * in its workspace, where the member's seat on that case decides the work.
 */
export default function MyCommittees({ linked, memberships, grievance_cases, discipline_cases }: {
    linked: boolean;
    memberships: CommitteeMembership[];
    grievance_cases: GrievanceCase[];
    discipline_cases: DisciplineCase[];
}) {
    const { t, label, name } = useCommitteeText();
    const statusText = (prefix: string, status: string | null): string => {
        if (!status) return '—';
        const key = `${prefix}.${status}`;
        const text = t(key);
        return text === key ? status.replace(/_/g, ' ') : text;
    };

    const table = (headers: string[], rows: ReactNode) => (
        <div className="overflow-x-auto">
            <table className={cx(tableClassName, 'min-w-full text-left')}>
                <thead className={tableHeadClassName}>
                    <tr>{headers.map((h, i) => <th key={i} className={cx(tableHeaderCellClassName, 'text-left')}>{h}</th>)}</tr>
                </thead>
                <tbody className={tableBodyClassName}>{rows}</tbody>
            </table>
        </div>
    );
    const empty = (text: string) => <p className="text-sm text-(--app-muted-foreground)">{text}</p>;

    return (
        <PortalPage title={t('committeeSeats.title')} description={t('committeeSeats.description')}>
            {!linked ? empty(t('committeeSeats.notLinked')) : (
                <div className="space-y-6">
                    <Block title={t('committeeSeats.grievanceCases')} description={t('committeeSeats.grievanceCasesHint')}>
                        {grievance_cases.length === 0 ? empty(t('committeeSeats.noGrievanceCases')) : table(
                            [t('committeeSeats.caseNumber'), t('committeeSeats.committee'), t('committeeSeats.role'), t('committeeSeats.status'), t('committeeSeats.received'), t('committeeSeats.due'), ''],
                            grievance_cases.map((c) => (
                                <tr key={c.id} className={tableRowClassName}>
                                    <td className={cx(tableCellClassName, 'font-medium')}>{c.reference_number}</td>
                                    <td className={tableCellClassName}>{name(c.committee_name_en, c.committee_name_am) || '—'}</td>
                                    <td className={tableCellClassName}><span className={badgeClassName('info')}>{label('roles', c.role)}</span></td>
                                    <td className={tableCellClassName}>{statusText('grievances.enums.status', c.status)}</td>
                                    <td className={tableCellClassName}><LocalizedDateDisplay value={c.received_at} /></td>
                                    <td className={tableCellClassName}><LocalizedDateDisplay value={c.due_at} /></td>
                                    <td className={cx(tableCellClassName, 'text-right')}>
                                        <Link href={route('grievances.cases.show', c.id)} className="text-sm font-medium text-primary hover:underline">{t('committeeSeats.open')}</Link>
                                    </td>
                                </tr>
                            )),
                        )}
                    </Block>

                    {discipline_cases.length > 0 && (
                        <Block title={t('committeeSeats.disciplineCases')} description={t('committeeSeats.disciplineCasesHint')}>
                            {table(
                                [t('committeeSeats.caseNumber'), t('committeeSeats.role'), t('committeeSeats.status'), t('committeeSeats.charged'), ''],
                                discipline_cases.map((c) => (
                                    <tr key={c.id} className={tableRowClassName}>
                                        <td className={cx(tableCellClassName, 'font-medium')}>{c.case_number}</td>
                                        <td className={tableCellClassName}><span className={badgeClassName('info')}>{label('roles', c.role)}</span></td>
                                        <td className={tableCellClassName}>{statusText('discipline.statuses', c.status)}</td>
                                        <td className={tableCellClassName}><LocalizedDateDisplay value={c.charged_at} /></td>
                                        <td className={cx(tableCellClassName, 'text-right')}>
                                            <Link href={route('discipline.cases.show', c.id)} className="text-sm font-medium text-primary hover:underline">{t('committeeSeats.open')}</Link>
                                        </td>
                                    </tr>
                                )),
                            )}
                        </Block>
                    )}

                    <Block title={t('committeeSeats.memberships')} description={t('committeeSeats.membershipsHint')}>
                        <CommitteeMemberships memberships={memberships} />
                    </Block>
                </div>
            )}
        </PortalPage>
    );
}
