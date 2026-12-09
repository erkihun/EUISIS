import { PrinterIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { primaryBtn, useHrAudit, type Bilingual, type Check, type Engagement, type FindingRow } from '@/modules/hr-audit/lib';
import { Head } from '@inertiajs/react';
import type { JSX, ReactNode } from 'react';

interface ReportFinding extends FindingRow {
    condition: string;
    criteria: string | null;
    cause: string | null;
    effect: string | null;
    recommendation: string;
}

interface Props {
    hrAuditEngagement: Engagement;
    hrAuditUnit: { organization: Bilingual | null; unit: Bilingual | null };
    hrAuditChecks: Check[];
    hrAuditFindings: ReportFinding[];
}

const cell = 'border border-slate-400 px-2 py-1 align-top';
const head = cx(cell, 'bg-slate-100 text-start font-semibold');

function Part({ title, children }: { title: string; children: ReactNode }): JSX.Element {
    return (
        <section className="mt-6">
            <h2 className="border-b border-slate-400 pb-1 text-base font-bold">{title}</h2>
            <div className="mt-2">{children}</div>
        </section>
    );
}

/** The audit report as it is printed and filed: black on white, whatever the theme. */
export default function Report({ hrAuditEngagement: engagement, hrAuditUnit: unit, hrAuditChecks: checks, hrAuditFindings: findings }: Props): JSX.Element {
    const { ha, name, text, date } = useHrAudit();
    const title = ha('report.title');
    const row = (label: string, value: ReactNode): JSX.Element => (
        <tr><th scope="row" className={cx(head, 'w-1/3')}>{label}</th><td className={cell}>{value}</td></tr>
    );

    return (
        <AuthenticatedLayout header={
            <PageHeader title={`${title} — ${engagement.number}`} backHref={route('hr-audit.engagements.show', engagement.id)} actions={
                <button type="button" className={cx(primaryBtn, 'gap-2')} onClick={() => window.print()}><PrinterIcon className="h-4 w-4" aria-hidden />{ha('report.print')}</button>
            } />
        }>
            <Head title={`${title} ${engagement.number}`} />
            <style>{'@media print { body * { visibility: hidden; } #hr-audit-report, #hr-audit-report * { visibility: visible; } #hr-audit-report { position: absolute; inset: 0; margin: 0; border: 0; box-shadow: none; max-width: none; padding: 0; } }'}</style>
            <article id="hr-audit-report" className="mx-auto mb-6 max-w-4xl rounded-panel border border-slate-300 bg-white p-8 text-sm leading-6 text-black">
                <div className="text-center">
                    <p className="font-semibold">{name(unit.organization)}</p>
                    <p>{name(unit.unit)}</p>
                    <h1 className="mt-3 text-lg font-bold">{title}</h1>
                    <p className="font-mono text-xs">{engagement.number}</p>
                </div>

                <Part title={ha('report.about')}>
                    <table className="w-full border-collapse">
                        <tbody>
                            {row(ha('report.audited'), name(engagement.organization))}
                            {row(ha('engagements.auditTitle'), engagement.title)}
                            {row(ha('engagements.type'), ha(`engagementType.${engagement.type}`))}
                            {row(ha('engagements.areasTitle'), engagement.areas.map((area) => ha(`areas.${area}`)).join('፣ '))}
                            {row(ha('engagements.period'), `${date(engagement.period_from)} – ${date(engagement.period_to)}`)}
                            {row(ha('show.noticeReference'), `${engagement.notice_reference ?? '—'} · ${date(engagement.notified_on)}`)}
                            {row(ha('report.fieldwork'), `${date(engagement.started_at)} – ${date(engagement.reported_at)}`)}
                            {row(ha('show.responseDueOn'), date(engagement.response_due_on))}
                            {row(ha('show.teamTitle'), engagement.members.map((member) => (member.is_lead ? `${member.name} (${ha('show.lead')})` : member.name)).join('፣ ') || '—')}
                        </tbody>
                    </table>
                </Part>

                <Part title={ha('show.summary')}>
                    <p className="whitespace-pre-line">{engagement.summary ?? '—'}</p>
                </Part>

                <Part title={ha('show.checklistTitle')}>
                    <table className="w-full border-collapse text-xs">
                        <thead>
                            <tr>
                                <th scope="col" className={head}>{ha('show.code')}</th><th scope="col" className={head}>{ha('show.requirement')}</th>
                                <th scope="col" className={head}>{ha('show.result')}</th><th scope="col" className={head}>{ha('show.looked')}</th><th scope="col" className={head}>{ha('show.noteColumn')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {checks.map((check) => (
                                <tr key={check.id}>
                                    <td className={cx(cell, 'whitespace-nowrap font-mono')}>{check.code}</td>
                                    <td className={cell}>{text(check)}</td>
                                    <td className={cx(cell, 'whitespace-nowrap')}>{ha(`checkResult.${check.result}`)}</td>
                                    <td className={cx(cell, 'whitespace-nowrap')}>{check.sample_size === null ? '—' : ha('show.exceptionsOfLooked', { exceptions: check.exceptions_count ?? 0, looked: check.sample_size })}</td>
                                    <td className={cx(cell, 'whitespace-pre-line')}>{check.note ?? ''}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Part>

                <Part title={ha('report.findings', { count: findings.length })}>
                    {findings.length === 0 ? <p>{ha('report.noFindings')}</p> : findings.map((finding) => (
                        <div key={finding.id} className="mt-3 break-inside-avoid">
                            <table className="w-full border-collapse">
                                <tbody>
                                    <tr><th scope="colgroup" colSpan={2} className={head}>{finding.number} — {finding.title}</th></tr>
                                    {row(ha('findings.area'), `${ha(`areas.${finding.area}`)} · ${ha('findings.severity')}: ${ha(`severity.${finding.severity}`)}`)}
                                    {finding.employee_name && row(ha('finding.employee'), `${finding.employee_number ?? ''} ${finding.employee_name}`.trim())}
                                    {row(ha('findingForm.condition'), <span className="whitespace-pre-line">{finding.condition}</span>)}
                                    {finding.criteria && row(ha('findingForm.criteria'), <span className="whitespace-pre-line">{finding.criteria}</span>)}
                                    {finding.cause && row(ha('findingForm.cause'), <span className="whitespace-pre-line">{finding.cause}</span>)}
                                    {finding.effect && row(ha('findingForm.effect'), <span className="whitespace-pre-line">{finding.effect}</span>)}
                                    {row(ha('findingForm.recommendation'), <span className="whitespace-pre-line">{finding.recommendation}</span>)}
                                    {row(ha('common.state'), ha(`findingStatus.${finding.status}`))}
                                </tbody>
                            </table>
                        </div>
                    ))}
                </Part>

                <div className="mt-10 grid grid-cols-2 gap-8 break-inside-avoid">
                    {[ha('report.preparedBy'), ha('report.approvedBy')].map((label) => (
                        <div key={label}>
                            <p className="font-semibold">{label}</p>
                            <p className="mt-6">{ha('report.name')}: ______________________</p>
                            <p className="mt-4">{ha('report.signature')}: ______________________</p>
                            <p className="mt-4">{ha('report.date')}: ______________________</p>
                        </div>
                    ))}
                </div>
            </article>
        </AuthenticatedLayout>
    );
}
