import type { ReactNode } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import { AppTabNav, cx, type AppTabNavItem } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { IntelligenceNav } from '@/types/intelligence';
import AIStatusBadge from './AIStatusBadge';
import AreaIcon from './AreaIcon';

interface Props {
    /** The area this page belongs to (an IntelligenceArea key); a detail page names its parent area. */
    current: string;
    title: string;
    description?: string;
    /** Page actions, shown before the AI status badge. */
    actions?: ReactNode;
    /** Only for a page below an area (an incident, a runbook, a document): where its list is. */
    backHref?: string;
    /** Browser tab title when it should differ from the heading. */
    headTitle?: string;
    children: ReactNode;
}

/**
 * The one frame every Intelligence page uses: the heading with the AI status,
 * a tab per section, the areas of the open section, then the page. The tabs
 * and areas come from the shared `intelligenceNav` prop, so a person sees the
 * same way around the module on every screen and only what they may open.
 */
export default function IntelligenceLayout({ current, title, description, actions, backHref, headTitle, children }: Props) {
    const { t } = useLocale();
    const nav = usePage<PageProps<{ intelligenceNav?: IntelligenceNav | null }>>().props.intelligenceNav ?? null;
    const moduleTitle = t('intelligence.title');

    const sections = (nav?.sections ?? [])
        .map((section) => ({ key: section.key, areas: section.areas.filter((area) => area.key !== 'overview') }))
        .filter((section) => section.areas.length > 0);
    const openSection = current === 'overview' ? null : sections.find((section) => section.areas.some((area) => area.key === current)) ?? null;
    const queueCount = (key: string): number | undefined => {
        const value = nav?.queues[key as keyof IntelligenceNav['queues']];

        return typeof value === 'number' && value > 0 ? value : undefined;
    };

    const tabs: AppTabNavItem[] = [
        { key: 'overview', label: t('intelligence.nav.overview'), href: route('intelligence.index') },
        ...sections.map((section) => ({
            key: section.key,
            label: t(`intelligence.nav.${section.key}`),
            href: section.areas[0].href,
            count: section.areas.length === 1 ? queueCount(section.areas[0].key) : undefined,
        })),
    ];

    return (
        <AuthenticatedLayout
            header={
                <div>
                    <PageHeader
                        title={title}
                        description={description}
                        backHref={backHref}
                        actions={
                            <>
                                {actions}
                                {nav && <AIStatusBadge enabled={nav.ai.enabled} provider={nav.ai.provider} />}
                            </>
                        }
                    />
                    {tabs.length > 1 && (
                        <AppTabNav
                            items={tabs}
                            current={openSection?.key ?? 'overview'}
                            label={t('intelligence.nav.label')}
                            preserveScroll={false}
                            className="-mb-5 mt-4 border-b-0"
                        />
                    )}
                </div>
            }
        >
            <Head title={current === 'overview' ? moduleTitle : `${headTitle ?? title} · ${moduleTitle}`} />

            <div className="space-y-5">
                {openSection && openSection.areas.length > 1 && (
                    <nav aria-label={t('intelligence.nav.areasLabel')} className="flex flex-wrap gap-1.5">
                        {openSection.areas.map((area) => {
                            const active = area.key === current;
                            const count = queueCount(area.key);

                            return (
                                <Link
                                    key={area.key}
                                    href={area.href}
                                    aria-current={active ? 'page' : undefined}
                                    className={cx(
                                        'inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-control border px-3 py-1.5 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                                        active
                                            ? 'border-primary bg-primary/10 font-medium text-primary'
                                            : 'border-(--app-border) bg-(--app-surface) text-(--app-foreground) hover:border-(--app-border-strong)',
                                    )}
                                >
                                    <AreaIcon name={area.icon} className="h-4 w-4 shrink-0" />
                                    {t(`intelligence.areas.${area.key}.title`)}
                                    {count !== undefined && (
                                        <span className={cx('rounded-full px-1.5 text-xs tabular-nums', active ? 'bg-primary text-white' : 'bg-(--app-surface-muted) text-(--app-muted-foreground)')}>{count}</span>
                                    )}
                                </Link>
                            );
                        })}
                    </nav>
                )}
                {children}
            </div>
        </AuthenticatedLayout>
    );
}
