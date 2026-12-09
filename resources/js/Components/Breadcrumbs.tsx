import { Link, usePage } from '@inertiajs/react';
import { itemHref, navLocation } from '@/Components/AppSidebar';
import { ChevronRight } from '@/Components/NavIcons';
import { useCan } from '@/hooks/useCan';
import { useLocale } from '@/hooks/useLocale';

/**
 * Pages that a menu entry owns without listing them, named by their route.
 * Working Days (ADR 0048) is reached from System Settings only, so its pages
 * have no menu label of their own.
 */
const ROUTE_LABEL_KEYS: Record<string, string> = {
    'working-days.calendar': 'nav.workingDaysCalendar',
    'work-weeks.index': 'nav.workWeeks',
    'floating-employees.index': 'nav.floatingEmployees',
    'floating-employees.place': 'floatingEmployees.placement.title',
    'employees.correct-position': 'floatingEmployees.correction.title',
    'cafeteria.holidays.index': 'nav.publicHolidays',
    // Human resource audit: the printed report and the one-step pages of an audit or a finding.
    'hr-audit.engagements.report': 'hrAudit.report.title',
    'hr-audit.engagements.action': 'common.details',
    'hr-audit.findings.action': 'common.details',
    // Training: an institution's list of needs in one round, and its sub-pages.
    'training.needs.round': 'common.details',
    'training.rounds.decide': 'common.details',
    // Intelligence areas are reached from the module's own tabs, not from the menu.
    'intelligence.alerts.index': 'intelligence.areas.alerts.title',
    'intelligence.recommendations.index': 'intelligence.areas.recommendations.title',
    'intelligence.runbooks.index': 'intelligence.areas.runbooks.title',
    'intelligence.runbooks.show': 'intelligence.areas.runbooks.title',
    'intelligence.knowledge.documents.index': 'intelligenceKnowledge.documents.title',
};

/** Fallback labels for pages outside the navigation tree, keyed by URL segment. */
const SEGMENT_LABEL_KEYS: Record<string, string> = {
    'dashboard': 'nav.dashboard',
    // Tribunal cases > Cases against the institution (court-ms Flow 7, ADR 0013 #14).
    'institution-cases': 'nav.institutionCourtCases',
    'case-officers': 'courtCases.institution.officers.title',
    'organizations': 'nav.organizations',
    'organization-types': 'nav.organizationTypes',
    'organization-units': 'nav.organizationUnits',
    'organization-unit-types': 'nav.organizationUnitTypes',
    'hierarchy-versions': 'nav.hierarchyVersions',
    'code-rules': 'nav.codeRules',
    'employees': 'nav.employees',
    'duplicates': 'employees.duplicates.title',
    'employee-transfers': 'nav.employeeTransfers',
    'transfers': 'nav.transferManagement',
    'transfer-announcements': 'transfers.announcements',
    'transfer-applications': 'transfers.applications',
    'positions': 'nav.positions',
    'id-cards': 'nav.idCards',
    'card-requests': 'nav.cardRequests',
    'print-batches': 'nav.printBatches',
    'service-types': 'nav.serviceTypes',
    'service-providers': 'nav.providers',
    'entitlements': 'nav.entitlements',
    'entitlement-rules': 'nav.entitlementRules',
    'audit-logs': 'nav.auditLogs',
    'users': 'nav.users',
    'roles': 'nav.roles',
    'permissions': 'nav.permissions',
    'system-settings': 'nav.systemSettings',
    'api-management': 'nav.apiManagement',
    'endpoints': 'apiManagement.apiEndpoints',
    'logs': 'apiManagement.apiLogs',
    'docs': 'apiManagement.apiDocumentation',
    'recycle-bin': 'nav.recycleBin',
    'create': 'common.create',
    'edit': 'common.edit',
};

/** Route-name suffixes that describe an action on the module's record. */
const ACTION_LABEL_KEYS: Record<string, string> = { create: 'common.create', edit: 'common.edit', show: 'common.details' };

const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

type Crumb = { label: string; href?: string };

function isIdSegment(segment: string) {
    return /^\d+$/.test(segment) || UUID_RE.test(segment);
}

/** Breadcrumb trail: from the navigation tree when the page is in it, else from the URL. */
export default function Breadcrumbs({ className = '' }: { className?: string }) {
    const { url, props } = usePage();
    const { t } = useLocale();
    const { can } = useCan();
    const [pathname, query = ''] = url.split('?');
    const employeePortal = props.is_employee_user === true;
    // Roles without dashboard access have My Portal as home, as in the sidebar.
    const portalHome = employeePortal || (props as { auth?: { canViewDashboard?: boolean } }).auth?.canViewDashboard === false;
    // In the Core workspace the trail starts at the Core dashboard, which is itself a home page.
    const inCore = (props as { workspace?: { name?: string } | null }).workspace?.name === 'core';
    const home: Crumb = inCore
        ? { label: t('core.nav.dashboard'), href: route('core.dashboard') }
        : portalHome
            ? { label: t('nav.myPortal'), href: route('employee.portal') }
            : { label: t('nav.dashboard'), href: route('dashboard') };
    const current = String(route().current() ?? '');
    if (current === 'core.dashboard') return null;
    const lookup = (key: string, fallback: string) => (t(key) === key ? fallback : t(key));
    const humanize = (segment: string) => segment.replace(/[-_]/g, ' ').replace(/^\w/, (letter) => letter.toUpperCase());

    let crumbs: Crumb[];
    const location = navLocation(current, employeePortal, new URLSearchParams(query));
    if (location) {
        const { groupLabelKey, item } = location;
        const permitted = (!item.permission || can(item.permission)) && (!item.anyPermission || item.anyPermission.some((permission) => can(permission)));
        const isCurrent = current === item.routeName;
        crumbs = [
            home,
            // Groups organise the menu; they are not pages, so they are never links.
            { label: t(groupLabelKey) },
            { label: t(item.labelKey), href: isCurrent || !permitted ? undefined : itemHref(item) },
        ];
        if (!isCurrent) {
            // A sub-page of the module: name it by its action (create/edit/show) or by its own route segment.
            const segment = current.split('.').filter((part) => part !== 'index').pop() ?? '';
            const areaKey = current === 'intelligence.area' ? `intelligence.areas.${String(route().params.area ?? '')}.title` : undefined;
            const key = areaKey ?? ROUTE_LABEL_KEYS[current] ?? ACTION_LABEL_KEYS[segment] ?? SEGMENT_LABEL_KEYS[segment] ?? 'common.' + segment.replace(/-(\w)/g, (_, letter: string) => letter.toUpperCase());
            crumbs.push({ label: lookup(key, humanize(segment)) });
        }
    } else {
        const segments = pathname.split('/').filter(Boolean);
        if (segments.length === 0 || segments[0] === 'dashboard') return null;
        crumbs = [home];
        let path = '';
        segments.forEach((segment, index) => {
            path += '/' + segment;
            if (isIdSegment(segment)) {
                // "Details" for a record, unless an action such as edit follows it.
                if (!SEGMENT_LABEL_KEYS[segments[index + 1]]) crumbs.push({ label: t('common.details'), href: path });
            } else if (SEGMENT_LABEL_KEYS[segment]) {
                crumbs.push({ label: t(SEGMENT_LABEL_KEYS[segment]), href: path });
            }
        });
    }
    if (crumbs.length < 2) return null;

    // Phones show only the way back ("‹ Parent"); the full trail is still read out (sr-only) and shown from `sm` up.
    const parent = crumbs[crumbs.length - 2];
    const parentClass = 'inline-flex max-w-full items-center gap-1 rounded-sm font-medium text-(--app-foreground) sm:hidden';

    return (
        <nav aria-label={t('common.breadcrumb')} className={'min-w-0 overflow-x-auto text-xs text-(--app-muted-foreground) ' + className}>
            {parent.href ? (
                <Link href={parent.href} className={parentClass + ' transition-colors hover:text-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-primary'} aria-hidden="true" tabIndex={-1}>
                    <ChevronRight className="h-3 w-3 shrink-0 rotate-180 opacity-60 rtl:rotate-0" aria-hidden="true" />
                    <span className="truncate">{parent.label}</span>
                </Link>
            ) : (
                <span className={parentClass} aria-hidden="true">
                    <ChevronRight className="h-3 w-3 shrink-0 rotate-180 opacity-60 rtl:rotate-0" aria-hidden="true" />
                    <span className="truncate">{parent.label}</span>
                </span>
            )}
            <ol className="sr-only flex items-center gap-1.5 whitespace-nowrap sm:not-sr-only sm:flex sm:min-w-max">
                {crumbs.map((crumb, index) => {
                    const last = index === crumbs.length - 1;
                    return (
                        <li key={index} className="flex min-w-0 items-center gap-1.5">
                            {index > 0 && <ChevronRight className="h-3 w-3 shrink-0 opacity-60" aria-hidden="true" />}
                            {last ? (
                                <span aria-current="page" className="max-w-64 truncate font-medium text-(--app-foreground)">{crumb.label}</span>
                            ) : crumb.href ? (
                                <Link href={crumb.href} className="max-w-48 truncate rounded-sm transition-colors hover:text-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-primary">
                                    {crumb.label}
                                </Link>
                            ) : (
                                <span className="max-w-48 truncate">{crumb.label}</span>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
