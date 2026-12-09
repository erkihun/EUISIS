import AppTabNav from '@/Components/ui/AppTabNav';
import { useCan } from '@/hooks/useCan';
import { useLocale } from '@/hooks/useLocale';
import { usePage } from '@inertiajs/react';

type ProfileTab = {
    routeName: string;
    labelKey: string;
    permission?: string;
    employeeOnly?: boolean;
    feature?: string;
    /** Route-name prefix whose pages (detail, form) belong to this tab. */
    family?: string;
};

/*
 * My Profile holds everything about the employee: HR records, leave, pay and
 * benefits. The sidebar shows one "My Profile" link and these pages are its
 * tabs, each with the same permission it had as a menu link.
 */
export const PROFILE_TABS: ProfileTab[] = [
    { routeName: 'employee.profile', labelKey: 'nav.myProfile' },
    { routeName: 'employee.employment', labelKey: 'nav.myEmployment' },
    { routeName: 'employee.reporting-line', labelKey: 'nav.myReportingLine', employeeOnly: true },
    { routeName: 'employee.my-team', labelKey: 'nav.myTeam', permission: 'reporting-lines.view_team', employeeOnly: true },
    { routeName: 'employee.id-card', labelKey: 'nav.myIdCard' },
    { routeName: 'employee.documents', labelKey: 'nav.myDocuments' },
    { routeName: 'employee.work-experience.index', labelKey: 'workExperience.nav.my', permission: 'work_experience.request_own', employeeOnly: true, feature: 'work_experience', family: 'employee.work-experience' },
    // Own leave (ADR 0039), own pay (ADR 0054) and entitlements.
    { routeName: 'employee.leave.index', labelKey: 'leave.nav.myLeave', permission: 'leave.view_own', feature: 'leave', family: 'employee.leave' },
    // Own attendance (ADR 0062).
    { routeName: 'employee.attendance.index', labelKey: 'attendance.nav.my', permission: 'attendance.view_own', employeeOnly: true, feature: 'attendance', family: 'employee.attendance' },
    // Own trainings (ADR 0069).
    { routeName: 'employee.training.index', labelKey: 'training.nav.my', permission: 'training.view_own', employeeOnly: true, feature: 'training', family: 'employee.training' },
    { routeName: 'employee.face.index', labelKey: 'faceVerification.nav.my', permission: 'face-verification.self', employeeOnly: true, feature: 'face_verification', family: 'employee.face' },
    { routeName: 'employee.pay.index', labelKey: 'pay.nav.myPay', permission: 'pay.view_own', feature: 'pay', family: 'employee.pay' },
    { routeName: 'employee.services', labelKey: 'nav.myEntitlements' },
];

/** Every route the sidebar's "My Profile" link stands for (families as prefixes). */
export const PROFILE_TAB_ROUTES = PROFILE_TABS.map((tab) => tab.family ?? tab.routeName);

function tabFor(current: string): ProfileTab | undefined {
    return PROFILE_TABS.find((tab) => current === tab.routeName || (tab.family !== undefined && current.startsWith(tab.family + '.')));
}

export function isProfileRoute(): boolean {
    return tabFor(String(route().current() ?? '')) !== undefined;
}

export default function ProfileTabs({ className }: { className?: string }) {
    const { t } = useLocale();
    const { can } = useCan();
    const props = usePage().props as { has_employee_record?: boolean; features?: Record<string, boolean> };
    const hasEmployeeRecord = props.has_employee_record === true;
    const features = props.features ?? {};

    const tabs = PROFILE_TABS.filter((tab) => route().has(tab.routeName)
        && (!tab.employeeOnly || hasEmployeeRecord)
        && (!tab.permission || can(tab.permission))
        && (!tab.feature || features[tab.feature]));

    return (
        <AppTabNav
            label={t('nav.myProfile')}
            current={tabFor(String(route().current() ?? ''))?.routeName ?? ''}
            preserveScroll={false}
            className={className}
            items={tabs.map((tab) => ({ key: tab.routeName, label: t(tab.labelKey), href: route(tab.routeName) }))}
        />
    );
}
