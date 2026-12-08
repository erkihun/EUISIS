import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { reportName, type ReportType } from '@/Components/performance/directive';
import { Details, Section, linkBtn, nameOf, secondaryBtn } from '@/Components/performance/ui';
import type { Named } from '@/Components/performance/strategy';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link } from '@inertiajs/react';

type Props = {
    report: {
        id: string; cycle_id: string; organization_id: string; report_type: ReportType; period_no: number;
        achievements: string; problems: string | null; solutions: string | null; approved_by_name: string;
        attachment_name: string | null; has_attachment: boolean; days_late: number; deduction_points: string;
        window_start: string; due_date: string; submitted_at: string | null; submitted_by: string | null;
        organization: Named | null; cycle: (Named & { code: string }) | null;
    };
};

export default function InstitutionReportShow({ report }: Props) {
    const { t, locale } = useLocale();
    const r = (key: string) => t(`performance.directive.reports.${key}`);
    const name = reportName(t, report.report_type, report.period_no);
    const list = route('performance.institution-reports.index', { cycle_id: report.cycle_id, organization_id: report.organization_id });
    const text = (value: string | null) => <p className="whitespace-pre-wrap text-sm text-(--app-foreground)">{value || '—'}</p>;

    return (
        <AuthenticatedLayout header={<PageHeader title={name} description={`${nameOf(report.organization, locale)} · ${report.cycle?.code ?? ''}`}
            actions={<Link href={list} className={secondaryBtn}>{r('back')}</Link>} />}>
            <Head title={name} />
            <div className="min-w-0 space-y-4">
                <Section title={r('summary')}>
                    <Details items={[
                        [r('due'), <LocalizedDateDisplay key="due" value={report.due_date} />],
                        [r('handedIn'), <LocalizedDateDisplay key="in" value={report.submitted_at} />],
                        [r('daysLate'), report.days_late],
                        [r('pointsLost'), Number(report.deduction_points).toFixed(2)],
                        [r('submittedBy'), report.submitted_by ?? '—'],
                        [r('approvedBy'), report.approved_by_name],
                        [r('attachment'), report.has_attachment
                            ? <a key="file" href={route('performance.institution-reports.attachment', report.id)} className={linkBtn}>{report.attachment_name ?? r('download')}</a>
                            : '—'],
                    ]} />
                </Section>
                <Section title={r('achievements')}>{text(report.achievements)}</Section>
                <Section title={r('problems')}>{text(report.problems)}</Section>
                <Section title={r('solutions')}>{text(report.solutions)}</Section>
            </div>
        </AuthenticatedLayout>
    );
}
