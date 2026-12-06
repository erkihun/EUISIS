import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, CorrectionForm, EmployeeAttendancePanel, Notice, cardCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, useAttendance, type Bilingual, type EmployeeAttendanceProps } from '@/modules/attendance/lib';
import { Head, Link } from '@inertiajs/react';
import { useState, type JSX } from 'react';

interface Props extends EmployeeAttendanceProps {
    attendanceOrganization: Bilingual | null;
    attendanceCan: { record: boolean; earliest: string | null; today: string };
}

/** One employee's days, check-ins and corrections, for their manager or HR. */
export default function EmployeeDays(props: Props): JSX.Element {
    const { at, person, name } = useAttendance();
    const { attendanceEmployee: employee, attendanceCan: can, attendanceTracked, attendanceOrganization } = props;
    const [recording, setRecording] = useState(false);
    const title = at('employee.title', { name: person(employee) });

    return (
        <AuthenticatedLayout header={
            <PageHeader title={title} description={`${employee.employee_number ?? '—'} · ${name(attendanceOrganization)}`} actions={
                <div className="flex flex-wrap gap-2">
                    {can.record && !recording && <button type="button" className={primaryBtn} onClick={() => setRecording(true)}>{at('employee.record')}</button>}
                    <Link href={route('attendance.index')} className={secondaryBtn}>{at('common.back')}</Link>
                </div>
            } />
        }>
            <Head title={title} />
            <div className="space-y-4 pb-4">
                <ActionErrors except={recording ? ['work_date', 'check_in', 'check_out', 'reason'] : []} />
                {!attendanceTracked && <Notice>{at('employee.notTracked')}</Notice>}

                {recording && can.record && (
                    <section className={cx(cardCls, 'space-y-3')} aria-labelledby="attendance-record-title">
                        <h2 id="attendance-record-title" className={sectionTitleCls}>{at('employee.recordTitle')}</h2>
                        <p className={mutedCls}>{at('employee.recordHelp')}</p>
                        <CorrectionForm action={route('attendance.employees.record', employee.id)} submitLabel={at('form.record')}
                            earliest={can.earliest} today={can.today} onDone={() => setRecording(false)} />
                    </section>
                )}

                <EmployeeAttendancePanel props={props} routeName="attendance.employees.show" routeParams={employee.id} today={can.today} />
            </div>
        </AuthenticatedLayout>
    );
}
