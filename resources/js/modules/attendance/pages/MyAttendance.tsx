import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import ProfileTabs from '@/Components/employees/portal/ProfileTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, CorrectionForm, EmployeeAttendancePanel, Notice, cardCls, mutedCls, primaryBtn, sectionTitleCls, useAttendance, type EmployeeAttendanceProps } from '@/modules/attendance/lib';
import { Head } from '@inertiajs/react';
import { useState, type JSX } from 'react';

interface Props extends EmployeeAttendanceProps {
    attendanceCan: { request: boolean; earliest: string | null; today: string };
}

/** My Portal > My attendance: the signed-in employee's own days, check-ins and correction requests. */
export default function MyAttendance(props: Props): JSX.Element {
    const { at, date } = useAttendance();
    const { attendanceCan: can, attendanceTracked } = props;
    const [asking, setAsking] = useState(false);

    return (
        <AuthenticatedLayout header={
            <PageHeader title={at('my.title')} description={at('my.description')} actions={
                can.request && !asking ? <button type="button" className={primaryBtn} onClick={() => setAsking(true)}>{at('my.ask')}</button> : undefined
            } />
        }>
            <Head title={at('my.title')} />
            <div className="space-y-4 pb-4">
                <ProfileTabs />
                <ActionErrors except={asking ? ['work_date', 'check_in', 'check_out', 'reason'] : []} />
                {!attendanceTracked && <Notice>{at('my.notTracked')}</Notice>}

                {asking && can.request && (
                    <section className={cx(cardCls, 'space-y-3')} aria-labelledby="attendance-ask-title">
                        <h2 id="attendance-ask-title" className={sectionTitleCls}>{at('my.askTitle')}</h2>
                        <p className={mutedCls}>{at('my.askHelp')}</p>
                        {can.earliest && <p className={cx(mutedCls, 'text-xs')}>{at('my.askWindow', { date: date(can.earliest) })}</p>}
                        <CorrectionForm action={route('employee.attendance.corrections.store')} submitLabel={at('form.send')}
                            earliest={can.earliest} today={can.today} onDone={() => setAsking(false)} />
                    </section>
                )}

                <EmployeeAttendancePanel props={props} routeName="employee.attendance.index" today={can.today} canWithdraw />
            </div>
        </AuthenticatedLayout>
    );
}
