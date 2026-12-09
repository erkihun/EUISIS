import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import StatusBadge from '@/Components/StatusBadge';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { Head, Link } from '@inertiajs/react';
import { useLocale } from '@/hooks/useLocale';
import { useCan } from '@/hooks/useCan';
import { useDeleteEmployee } from '@/hooks/useDeleteEmployee';
import EmployeeQrCards, { type QrCodesProp } from '@/Components/employees/EmployeeQrCards';
import EmployeeFeedbackRatingCard, { type EmployeeFeedbackRating } from '@/Components/employees/EmployeeFeedbackRatingCard';
import EmployeeWorkflowCard, { type EmployeeWorkflow } from '@/Components/employees/EmployeeWorkflowCard';
import EmployeeEvidencePanel, { type EmployeeEvidence } from '@/Components/employees/EmployeeEvidencePanel';
import SupervisorSummary from '@/Components/ReportingLines/SupervisorSummary';
import type { SupervisorResolution } from '@/Components/ReportingLines/types';
import { localizedName } from '@/utils/localizedName';
import { useDisplayFormat } from '@/hooks/useDisplayFormat';

import { buttonClassName } from '@/Components/ui';
import EmployeeFileCard, { type EmployeePersonnelFileCard } from '@/modules/personnel-files/EmployeeFileCard';
import { BasicIcon, ContactIcon, EmergencyIcon, EmploymentIcon, PersonalIcon, SystemIcon } from '@/Components/employees/EmployeeFormLayout';
type LocalizedOrganization = { id?: string; name_en: string; name_am?: string | null };
type LocalizedPosition = { title_en: string; title_am?: string | null };

type EmployeeDetail = {
    id: string;
    employee_number: string;
    first_name: string;
    middle_name?: string | null;
    last_name: string;
    full_name: string;
    name_en?: string | null;
    national_id?: string | null;
    phone?: string | null;
    email?: string | null;
    status: string;
    date_of_birth?: string | null;
    gender?: string | null;
    address?: string | null;
    nationality?: string | null;
    nationality_en?: string | null;
    pension_number?: string | null;
    ethnicity?: string | null;
    employment_type_label?: string | null;
    marital_status?: string | null;
    education_level?: { id: string; name_en: string; name_am: string | null } | null;
    field_of_study?: string | null;
    service_start_date?: string | null;
    can_view_sensitive?: boolean;
    has_disability?: boolean | null;
    disability_type?: string | null;
    emergency_contact_name?: string | null;
    emergency_contact_name_en?: string | null;
    emergency_contact_phone?: string | null;
    photo_url?: string | null;
    data_quality_score?: number | null;
    current_assignment?: {
        organization?: LocalizedOrganization | null;
        position?: LocalizedPosition | null;
        effective_from?: string | null;
    } | null;
    assignments?: Array<{
        id: string;
        assignment_status: string;
        effective_from: string | null;
        effective_to: string | null;
        reason?: string | null;
        organization?: LocalizedOrganization | null;
        position?: LocalizedPosition | null;
    }>;
    duplicate_flags?: Array<{
        id: string;
        risk_score: number;
        matched_fields: string[];
        matched_employee?: { employee_number: string; full_name: string } | null;
    }>;
    documents?: Array<{
        id: string;
        document_type: string;
        storage_disk: string;
        is_private: boolean;
        created_at: string | null;
    }>;
    transfers?: Array<{
        id: string;
        status: string;
        effective_date: string | null;
        from_organization?: LocalizedOrganization | null;
        to_organization?: LocalizedOrganization | null;
    }>;
};

function Field({ label, value, wide = false }: { label: string; value?: React.ReactNode; wide?: boolean }) {
    return (
        <div className={`min-w-0 ${wide ? 'sm:col-span-2' : ''}`}>
            <dt className="text-xs font-medium text-(--app-muted-foreground)">
                {label}
            </dt>
            <dd className="mt-1 break-words text-sm text-(--app-foreground)">
                {value ?? <span className="text-(--app-muted-foreground)">—</span>}
            </dd>
        </div>
    );
}

/** One titled group of details, matching a section of the employee form. */
function DetailSection({ icon, title, children }: { icon: React.ReactNode; title: string; children: React.ReactNode }) {
    return (
        <section className="rounded-card border border-(--app-border) bg-(--app-surface-muted)/40 p-4">
            <h3 className="mb-4 flex items-center gap-2 text-sm font-semibold text-(--app-foreground)">
                <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-control bg-primary-50 text-primary dark:bg-primary/10" aria-hidden="true">
                    {icon}
                </span>
                {title}
            </h3>
            <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">{children}</dl>
        </section>
    );
}

function formatNationalId(raw?: string | null): string {
    if (!raw) return '—';
    return raw.replace(/(.{4})/g, '$1 ').trim();
}

type RecentActivity = Array<{ event_type: string; created_at: string; actor: string | null }>;

export default function EmployeesShow({
    employee,
    qrCodes,
    recentActivity = null,
    workflow = null,
    evidence = null,
    reportingLine = null,
    feedbackRating = null,
    personnelFileCard = null,
}: {
    employee: EmployeeDetail;
    qrCodes?: QrCodesProp;
    recentActivity?: RecentActivity | null;
    /** The direct supervisor and why (ADR 0025), when the viewer may read reporting lines. */
    reportingLine?: SupervisorResolution | null;
    /** Clients' star ratings, when the viewer's feedback grants and scope cover them. */
    feedbackRating?: EmployeeFeedbackRating | null;
    /** The verified-employee stage, when the server runs one (the Core does). */
    workflow?: EmployeeWorkflow | null;
    /** Documents, photo and signature with their versions and verification, when the server manages them (the Core does). */
    evidence?: EmployeeEvidence | null;
    /** The personnel file at a glance (ADR 0059), when the viewer may see or open it. */
    personnelFileCard?: EmployeePersonnelFileCard | null;
}) {
    const { t, locale } = useLocale();
    const { can } = useCan();
    const { organizationName: orgDisplayName, employeeName } = useDisplayFormat();

    // A registration made by mistake: the server refuses any record that has become a history.
    const deleteEmployee = useDeleteEmployee();
    const handleDelete = () => deleteEmployee(employee.id);

    const statusLabel = (status: string): string => {
        const employeeKey = `employees.${status}`;
        const employeeLabel = t(employeeKey);
        if (employeeLabel !== employeeKey) return employeeLabel;

        const commonKey = `common.${status}`;
        const commonLabel = t(commonKey);

        return commonLabel !== commonKey ? commonLabel : status;
    };

    const organizationName = (organization?: LocalizedOrganization | null): string | undefined =>
        organization ? orgDisplayName(organization.name_en, organization.name_am) : undefined;

    const positionName = (position?: LocalizedPosition | null): string | undefined =>
        position ? localizedName(position.title_en, position.title_am, locale) : undefined;

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    backHref={route('employees.index')}
                    title={employeeName(employee)}
                    description={employee.employee_number}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {/*
                              * Feedback QR is shown only to users who may manage
                              * it. The page it links to re-checks the permission
                              * AND the employee's organization scope server-side.
                              */}
                            {can('service_feedback.settings.manage') && (
                                <Link
                                    href={route('employees.feedback-qr.show', employee.id)}
                                    className="rounded-lg border border-(--app-border-strong) px-3 py-1.5 text-sm font-medium text-(--app-foreground) hover:bg-(--app-surface-muted)"
                                >
                                    {t('serviceFeedback.employeeFeedbackQr')}
                                </Link>
                            )}
                            {/* Only for roles that may change the record: without this a look-only role got the button and then a 403 page. */}
                            {can('employees.manage') && (
                                <Link
                                    href={route('employees.edit', employee.id)}
                                    className={buttonClassName({ variant: 'primary', size: 'sm' })}
                                >
                                    {t('common.edit')}
                                </Link>
                            )}
                            {can('employees.correctPosition') && employee.current_assignment?.position && (
                                <Link href={route('employees.correct-position', employee.id)} className={buttonClassName({ variant: 'outline', size: 'sm' })}>
                                    {t('floatingEmployees.correction.action')}
                                </Link>
                            )}
                            {can('employees.delete') && (
                                <button type="button" onClick={handleDelete} className={buttonClassName({ variant: 'destructiveOutline', size: 'sm' })}>
                                    {t('common.delete')}
                                </button>
                            )}
                        </div>
                    }
                />
            }
        >
            <Head title={employee.full_name} />

            <div className="space-y-5">

                {workflow && <EmployeeWorkflowCard workflow={workflow} />}

                {/* ── Profile card ─────────────────────────────────────── */}
                <div className="overflow-hidden rounded-panel border border-(--app-border) bg-(--app-surface)">
                    <div className="px-5 py-5 sm:px-6">
                        {/* Identity row */}
                        <div className="mb-6 flex flex-col gap-5 lg:flex-row lg:items-center">
                            <div className="shrink-0">
                                {employee.photo_url ? (
                                    <img
                                        src={employee.photo_url}
                                        alt={employee.full_name}
                                        className="h-24 w-20 rounded-card border border-(--app-border) object-cover"
                                    />
                                ) : (
                                    <div className="flex h-24 w-20 items-center justify-center rounded-card border border-(--app-border) bg-(--app-surface-muted)">
                                        <svg className="h-9 w-9 text-(--app-muted-foreground)" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                        </svg>
                                    </div>
                                )}
                            </div>
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="truncate text-xl font-semibold text-(--app-foreground)">
                                        {employeeName(employee)}
                                    </h2>
                                    <StatusBadge status={employee.status} label={statusLabel(employee.status)} />
                                </div>
                                <p className="mt-1 text-sm text-(--app-muted-foreground)">
                                    {positionName(employee.current_assignment?.position) ?? t('employees.noPosition')}
                                    {organizationName(employee.current_assignment?.organization) && (
                                        <> · {organizationName(employee.current_assignment?.organization)}</>
                                    )}
                                </p>
                            </div>
                            {/*
                             * Record counts, not KPIs — they are here because a
                             * clerk opening a file wants to know at a glance
                             * whether there is history behind it.
                             */}
                            <dl className="grid w-full grid-cols-3 overflow-hidden rounded-card border border-(--app-border) lg:w-auto">
                                <div className="px-4 py-2.5 text-center">
                                    <dd className="text-base font-semibold tabular-nums text-(--app-foreground)">{employee.assignments?.length ?? 0}</dd>
                                    <dt className="mt-0.5 text-xs text-(--app-muted-foreground)">{t('employees.assignmentHistory')}</dt>
                                </div>
                                <div className="border-x border-(--app-border) px-4 py-2.5 text-center">
                                    <dd className="text-base font-semibold tabular-nums text-(--app-foreground)">{employee.transfers?.length ?? 0}</dd>
                                    <dt className="mt-0.5 text-xs text-(--app-muted-foreground)">{t('employees.transferHistory')}</dt>
                                </div>
                                <div className="px-4 py-2.5 text-center">
                                    <dd className="text-base font-semibold tabular-nums text-(--app-foreground)">{employee.data_quality_score ?? 0}%</dd>
                                    <dt className="mt-0.5 text-xs text-(--app-muted-foreground)">{t('employees.dataQualityScore')}</dt>
                                </div>
                            </dl>
                        </div>

                        {/*
                          * The details follow the same sections as the create and
                          * edit forms, so a field is found where it was typed.
                          * Address and emergency contact appear only on this
                          * authenticated, organization-scoped page — the public ID
                          * Checker builds its own field list and never includes them.
                          */}
                        <div className="grid gap-5 border-t border-(--app-border) pt-6 xl:grid-cols-2">
                            <DetailSection icon={<BasicIcon />} title={t('employees.sectionBasic')}>
                                <Field label={t('employees.employeeNumber')} value={employee.employee_number} />
                                <Field label={t('employees.firstName')} value={employee.first_name} />
                                <Field label={t('employees.middleName')} value={employee.middle_name} />
                                <Field label={t('employees.lastName')} value={employee.last_name} />
                                <Field label={t('employees.fullNameEn')} value={employee.name_en} wide />
                            </DetailSection>

                            <DetailSection icon={<PersonalIcon />} title={t('employees.sectionPersonal')}>
                                <Field label={t('employees.gender')} value={employee.gender ? t(`employees.${employee.gender}`) : null} />
                                <Field label={t('employees.dateOfBirth')} value={employee.date_of_birth ? <LocalizedDateDisplay value={employee.date_of_birth} /> : null} />
                                <Field label={t('employees.nationalId')} value={employee.national_id ? formatNationalId(employee.national_id) : null} />
                                <Field label={t('employees.pensionNumber')} value={employee.pension_number} />
                                <Field label={t('employees.nationalityAm')} value={employee.nationality} />
                                <Field label={t('employees.nationalityEn')} value={employee.nationality_en} />
                                {employee.can_view_sensitive && (
                                    <Field label={t('employees.ethnicity')} value={employee.ethnicity} />
                                )}
                            </DetailSection>

                            <DetailSection icon={<ContactIcon />} title={t('employees.sectionContact')}>
                                <Field label={t('employees.phone')} value={employee.phone} />
                                <Field label={t('employees.email')} value={employee.email} />
                                <Field label={t('employees.address')} value={employee.address} wide />
                            </DetailSection>

                            <DetailSection icon={<EmploymentIcon />} title={t('employees.sectionEmployment')}>
                                <Field label={t('employees.employmentType')} value={employee.employment_type_label} />
                                <Field label={t('employees.employmentStatus')} value={statusLabel(employee.status)} />
                            </DetailSection>

                            {/* Statistical information; the disability fields only for those who may see health data. */}
                            <DetailSection icon={<SystemIcon />} title={t('employees.sectionStatistics')}>
                                <Field label={t('employees.maritalStatus')} value={employee.marital_status ? t(`employees.maritalStatus_${employee.marital_status}`) : null} />
                                <Field label={t('employees.educationLevel')} value={employee.education_level ? localizedName(employee.education_level.name_en, employee.education_level.name_am, locale) : null} />
                                <Field label={t('employees.fieldOfStudy')} value={employee.field_of_study} />
                                <Field label={t('employees.serviceStartDate')} value={employee.service_start_date ? <LocalizedDateDisplay value={employee.service_start_date} /> : null} />
                                {employee.can_view_sensitive && (
                                    <Field
                                        label={t('employees.hasDisability')}
                                        value={employee.has_disability === null || employee.has_disability === undefined
                                            ? null
                                            : employee.has_disability
                                                ? `${t('common.yes')}${employee.disability_type ? ` · ${t(`employees.disabilityType_${employee.disability_type}`)}` : ''}`
                                                : t('common.no')}
                                    />
                                )}
                            </DetailSection>

                            <DetailSection icon={<EmergencyIcon />} title={t('employees.sectionEmergency')}>
                                <Field label={t('employees.emergencyContactNameAm')} value={employee.emergency_contact_name} />
                                <Field label={t('employees.emergencyContactNameEn')} value={employee.emergency_contact_name_en} />
                                <Field label={t('employees.emergencyContactPhone')} value={employee.emergency_contact_phone} />
                            </DetailSection>
                        </div>
                    </div>
                </div>

                {/* ── Reporting line (ADR 0025): the direct supervisor and the rule behind it ── */}
                {reportingLine && (
                    <div className="rounded-panel border border-(--app-border) bg-(--app-surface) p-5">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h3 className="text-sm font-semibold text-(--app-foreground)">{t('reportingLines.reportingLineCard')}</h3>
                            <Link href={route('reporting-lines.employees.show', employee.id)} className="text-sm text-primary hover:underline">{t('reportingLines.openReportingLine')}</Link>
                        </div>
                        <SupervisorSummary resolution={reportingLine} employeeHref={reportingLine.supervisor_employee_id && can('employees.view') ? route('employees.show', reportingLine.supervisor_employee_id) : null} />
                    </div>
                )}

                {/* ── Current assignment ───────────────────────────────── */}
                <div className="rounded-panel border border-(--app-border) bg-(--app-surface) p-5">
                    <h3 className="mb-4 text-sm font-semibold text-(--app-foreground)">
                        {t('employees.currentOrganization')}
                    </h3>
                    {employee.current_assignment ? (
                        <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                            <Field
                                label={t('organizations.title')}
                                value={organizationName(employee.current_assignment.organization)}
                            />
                            <Field
                                label={t('employees.columnPosition')}
                                value={positionName(employee.current_assignment.position)}
                            />
                            <div>
                                <dt className="text-xs font-medium text-(--app-muted-foreground)">{t('common.effectiveFrom')}</dt>
                                <dd className="mt-1 text-sm text-(--app-foreground)"><LocalizedDateDisplay value={employee.current_assignment.effective_from} /></dd>
                            </div>
                        </dl>
                    ) : (
                        <p className="text-sm text-(--app-muted-foreground)">{t('common.unassigned')}</p>
                    )}
                </div>

                {/* ── Client feedback rating (service_feedback.view holders only) ── */}
                <EmployeeFeedbackRatingCard employeeId={employee.id} rating={feedbackRating} />

                {/* ── Employee QR codes ────────────────────────────────── */}
                <EmployeeQrCards employeeId={employee.id} qrCodes={qrCodes} />

                <div className="grid items-start gap-5 lg:grid-cols-2">
                    {/* ── Assignment history ───────────────────────────── */}
                    <div className="rounded-panel border border-(--app-border) bg-(--app-surface) p-5">
                        <h3 className="text-sm font-semibold text-(--app-foreground) mb-4">
                            {t('employees.assignmentHistory')}
                        </h3>
                        <div className="space-y-3 text-sm">
                            {(employee.assignments ?? []).length === 0 ? (
                                <p className="text-(--app-muted-foreground)">—</p>
                            ) : (employee.assignments ?? []).map((a) => (
                                <div
                                    key={a.id}
                                    className="rounded-card border border-(--app-border) bg-(--app-surface-muted) p-4"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="font-medium text-(--app-foreground)">
                                            {organizationName(a.organization) ?? t('employees.unknownOrganization')}
                                        </div>
                                        <StatusBadge status={a.assignment_status} label={statusLabel(a.assignment_status)} />
                                    </div>
                                    <div className="mt-1 text-(--app-muted-foreground)">
                                        {positionName(a.position) ?? t('employees.noPosition')}
                                    </div>
                                    <div className="mt-1 text-xs text-(--app-muted-foreground)">
                                        <LocalizedDateDisplay value={a.effective_from} fallback="?" />
                                        {' → '}
                                        {a.effective_to ? <LocalizedDateDisplay value={a.effective_to} /> : t('common.present')}
                                    </div>
                                    {a.reason && (
                                        <div className="mt-2 text-xs text-(--app-muted-foreground) italic">
                                            {a.reason}
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>

                    {/* ── Transfers ────────────────────────────────────── */}
                    <div className="rounded-panel border border-(--app-border) bg-(--app-surface) p-5">
                        <div className="flex items-center justify-between gap-3 mb-4">
                            <h3 className="text-sm font-semibold text-(--app-foreground)">
                                {t('employees.transferHistory')}
                            </h3>
                            <Link
                                href={route('transfers.dashboard')}
                                className={buttonClassName({ variant: 'primary', size: 'sm' })}
                            >
                                {t('nav.transferManagement')}
                            </Link>
                        </div>
                        <div className="space-y-3 text-sm">
                            {(employee.transfers ?? []).length === 0 ? (
                                <p className="text-(--app-muted-foreground)">{t('employees.noTransfersFound')}</p>
                            ) : (employee.transfers ?? []).map((tr) => (
                                <Link
                                    key={tr.id}
                                    href={route('transfers.dashboard')}
                                    className="flex items-center justify-between gap-3 rounded-card border border-(--app-border) bg-(--app-surface-muted) p-4 transition hover:border-blue-200 hover:bg-blue-50/50 dark:hover:border-primary/30"
                                >
                                    <div className="min-w-0">
                                        <div className="font-medium text-(--app-foreground) truncate">
                                            {organizationName(tr.from_organization) ?? t('employees.unknownOrganization')}
                                            {' → '}
                                            {organizationName(tr.to_organization) ?? t('employees.unknownOrganization')}
                                        </div>
                                        <div className="mt-0.5 text-xs text-(--app-muted-foreground)">
                                            {tr.effective_date
                                                ? <LocalizedDateDisplay value={tr.effective_date} />
                                                : '—'}
                                        </div>
                                    </div>
                                    <StatusBadge status={tr.status} label={statusLabel(tr.status)} />
                                </Link>
                            ))}
                        </div>
                    </div>
                </div>

                {evidence && (evidence.documents || evidence.photo || evidence.signature) && <EmployeeEvidencePanel evidence={evidence} />}

                <div className="grid items-start gap-5 lg:grid-cols-2">
                    {/* ── Duplicate warnings ───────────────────────────── */}
                    {(employee.duplicate_flags?.length ?? 0) > 0 && (
                        <div className="rounded-panel border border-amber-200 bg-amber-50 p-5 dark:border-amber-500/30 dark:bg-amber-500/5">
                            <h3 className="text-sm font-semibold text-amber-700 dark:text-amber-400 mb-4">
                                {t('employees.duplicateWarnings')} ({employee.duplicate_flags?.length})
                            </h3>
                            <div className="space-y-3 text-sm">
                                {(employee.duplicate_flags ?? []).map((flag) => (
                                    <div
                                        key={flag.id}
                                        className="rounded-card border border-amber-200 bg-(--app-surface) p-4 dark:border-amber-500/20"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-medium text-amber-700 dark:text-amber-300">
                                                {flag.matched_employee?.full_name ?? '—'}
                                            </span>
                                            <span className="text-xs font-mono text-amber-600 dark:text-amber-400">
                                                {t('employees.riskScore')} {flag.risk_score}
                                            </span>
                                        </div>
                                        <div className="mt-1 text-xs text-(--app-muted-foreground)">
                                            #{flag.matched_employee?.employee_number} · {t('employees.matchedFields')}:{' '}
                                            {flag.matched_fields
                                                .map((field) => {
                                                    const key = `employees.duplicates.field.${field.replace('/', '_')}`;
                                                    return t(key) === key ? field : t(key);
                                                })
                                                .join(', ') || '—'}
                                        </div>
                                    </div>
                                ))}
                            </div>
                            <Link href={route('employees.duplicates')} className="mt-3 inline-block text-xs font-medium text-amber-700 underline-offset-2 hover:underline dark:text-amber-300">
                                {t('employees.duplicates.title')} →
                            </Link>
                        </div>
                    )}

                    {personnelFileCard && <EmployeeFileCard card={personnelFileCard} employeeId={String(employee.id)} />}

                    {/* ── Documents ────────────────────────────────────── */}
                    {!evidence && <div className="rounded-panel border border-(--app-border) bg-(--app-surface) p-5">
                        <h3 className="text-sm font-semibold text-(--app-foreground) mb-4">
                            {t('employees.documentMetadata')}
                        </h3>
                        <div className="space-y-2 text-sm">
                            {(employee.documents ?? []).length === 0 ? (
                                <p className="text-(--app-muted-foreground)">{t('employees.noDocuments')}</p>
                            ) : (employee.documents ?? []).map((doc) => (
                                <div
                                    key={doc.id}
                                    className="flex items-center justify-between gap-3 rounded-card border border-(--app-border) bg-(--app-surface-muted) px-4 py-3"
                                >
                                    <div className="min-w-0">
                                        <span className="font-medium text-(--app-foreground)">{doc.document_type}</span>
                                        <span className="mx-2 text-(--app-muted-foreground)">·</span>
                                        <span className="font-mono text-xs text-(--app-muted-foreground)">{doc.storage_disk}</span>
                                    </div>
                                    <span className={`text-xs font-medium ${doc.is_private ? 'text-red-500' : 'text-green-600'}`}>
                                        {doc.is_private ? t('common.private') : t('common.public')}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>}

                    {/* ── Audit (audit.view holders only) ─────────────── */}
                    {recentActivity !== null && (
                        <div className="rounded-panel border border-(--app-border) bg-(--app-surface) p-5">
                            <h3 className="text-sm font-semibold text-(--app-foreground) mb-4">
                                {t('employees.recentActivity')}
                            </h3>
                            {recentActivity.length === 0 ? (
                                <p className="text-sm text-(--app-muted-foreground)">{t('employees.noRecentActivity')}</p>
                            ) : (
                                <ul className="divide-y divide-(--app-border) text-sm">
                                    {recentActivity.map((entry, index) => (
                                        <li key={`${entry.created_at}-${index}`} className="flex items-center justify-between gap-3 py-2">
                                            <span className="font-medium text-(--app-foreground)">
                                                {t(`auditLogs.events.${entry.event_type}`) !== `auditLogs.events.${entry.event_type}` ? t(`auditLogs.events.${entry.event_type}`) : entry.event_type}
                                            </span>
                                            <span className="text-xs text-(--app-muted-foreground)">
                                                {entry.actor ?? t('employees.systemActor')} · <LocalizedDateDisplay value={entry.created_at} withTime />
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
