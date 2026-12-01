import PageHeader from '@/Components/PageHeader';
import SettingsNav from '@/Components/settings/SettingsNav';
import { buildSettingsNav, type SettingsNavCan, type WorkingDaysTab } from '@/Components/settings/settingsTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { cx } from '@/Components/ui';
import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

type ShellProps = { sections: string[]; channelsOff: string[]; can: SettingsNavCan };

/**
 * The System Settings frame around a page that is one of its tabs (ADR 0048):
 * the same heading and the same list on the left as the settings page, with
 * this tab lit, and the page in the place where a settings form would be.
 * The Working Days pages (year calendar, work weeks and hours, public
 * holidays) and their forms open in it, so opening one never leaves System
 * Settings.
 */
export default function SettingsShell({ active, title, description, actions, backHref, narrow = false, children }: {
    /** The tab this page belongs to. */
    active: WorkingDaysTab;
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    /** A form's way back to its list. */
    backHref?: string;
    /** Form width instead of the full content width. */
    narrow?: boolean;
    children: ReactNode;
}) {
    const { t } = useLocale();
    const shell = (usePage().props as { settingsShell?: ShellProps | null }).settingsShell ?? { sections: [], channelsOff: [], can: {} };
    const groups = buildSettingsNav({
        sectionIds: shell.sections,
        can: shell.can,
        t,
        status: (id) => (shell.channelsOff.includes(id) ? t('settings.channelOff') : undefined),
        sectionHref: (id) => route('system-settings.index', { tab: id }),
    });

    return (
        <AuthenticatedLayout header={<PageHeader title={t('settings.title')} description={t('settings.subtitle')} />}>
            <Head title={title} />
            <div className="grid items-start gap-5 lg:grid-cols-[13rem_minmax(0,1fr)] lg:gap-8 xl:grid-cols-[14.5rem_minmax(0,1fr)]">
                <SettingsNav groups={groups} active={active} onSelect={() => undefined} />
                <div className={cx('min-w-0 scroll-mt-20 space-y-5', narrow && 'max-w-3xl')}>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0 max-w-3xl">
                            {backHref && <Link href={backHref} className="mb-1 inline-block text-sm font-medium text-primary hover:underline">‹ {t('common.back')}</Link>}
                            <h2 className="text-lg font-semibold text-(--app-foreground)">{title}</h2>
                            {description && <p className="mt-1 text-sm text-(--app-muted-foreground)">{description}</p>}
                        </div>
                        {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
                    </div>
                    {children}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
