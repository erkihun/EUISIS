import { Head, Link, router, usePage } from '@inertiajs/react';
import { PropsWithChildren, ReactNode, useEffect, useState } from 'react';
import { Dialog, DialogBackdrop, DialogPanel, DialogTitle, Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/react';
import { useLocale } from '@/hooks/useLocale';
import { useBranding } from '@/hooks/useBranding';
import { useSystemSettings } from '@/hooks/useSystemSettings';
import { useAppearanceRoot } from '@/hooks/useAppearanceRoot';
import ApplicationLogo from '@/Components/ApplicationLogo';
import ThemeToggle from '@/Components/ThemeToggle';
import LanguageSwitcher from '@/Components/LanguageSwitcher';
import UserAvatar from '@/Components/UserAvatar';
import AppToaster from '@/Components/ui/AppToaster';
import LocalizedUiProvider from '@/Components/ui/LocalizedUiProvider';
import { MenuIcon, ChevronDown, ChevronRight, LogOut, SidebarIcon } from '@/Components/NavIcons';
import { LayoutDashboard, QrCodeIcon, ReceiptTextIcon, ScrollText, Inbox, ActivityIcon, UserIcon, X } from '@/Components/Icons';
import type { PageProps } from '@/types';
import { cx, selectClassName } from '@/Components/ui';
import { buttonClassName } from '@euisis/ui';

/*
 * The provider portal wears the staff shell (AuthenticatedLayout + AppSidebar + AppHeader):
 * same sidebar tokens and widths, the same 64px top bar, heading band, content width and footer,
 * and System Settings › Appearance through useAppearanceRoot. Only the menu and the account differ.
 */
const SIDEBAR_KEY = 'portal-sidebar-v2';
const CONTENT_WIDTH = 'mx-auto w-full max-w-[1600px]';

const sidebarFocus = 'focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-(--sidebar-accent)';
const sidebarHover = 'hover:bg-(--sidebar-hover)';
const sidebarSelected = 'bg-(--sidebar-accent-wash) text-(--sidebar-accent)';
const headerFocus = 'focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-(--app-surface)';
const iconButton = 'flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-(--app-muted-foreground) transition-colors duration-150 hover:bg-(--app-surface-muted) hover:text-(--app-foreground)';

type Provider = { id: string; code: string; name_en: string; name_am?: string | null };

function ForkKnifeIcon(p: React.SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" {...p}>
            <path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 002-2V2" />
            <path d="M7 2v20M21 15V2a5 5 0 00-5 5v6c0 1.1.9 2 2 2h3zm0 0v7" />
        </svg>
    );
}

const NAV = [
    { routeName: 'provider.portal.dashboard', labelKey: 'providerPortal.dashboard', Icon: LayoutDashboard },
    { routeName: 'provider.portal.scan', labelKey: 'providerPortal.scan', Icon: QrCodeIcon },
    { routeName: 'provider.portal.transactions.index', labelKey: 'providerPortal.transactions', Icon: ReceiptTextIcon },
    { routeName: 'provider.portal.menus.index', labelKey: 'providerPortal.menus', Icon: ForkKnifeIcon },
    { routeName: 'provider.portal.orders.index', labelKey: 'providerPortal.orders', Icon: Inbox },
    { routeName: 'provider.portal.ledger.index', labelKey: 'providerPortal.ledger', Icon: ScrollText },
    { routeName: 'provider.portal.reports.index', labelKey: 'providerPortal.reports', Icon: ActivityIcon },
    { routeName: 'provider.portal.profile.show', labelKey: 'providerPortal.profile', Icon: UserIcon },
] as const;

// ── Sidebar (AppSidebar's look) ─────────────────────────────────────────────
function Sidebar({ providers, selectedProviderId, collapsed = false, onToggleCollapse, onClose }: {
    providers: Provider[];
    selectedProviderId?: string | null;
    collapsed?: boolean;
    onToggleCollapse?: () => void;
    onClose?: () => void;
}) {
    const { t, locale } = useLocale();
    const { brandName } = useBranding();
    const page = usePage();
    const selected = providers.find((p) => p.id === selectedProviderId) ?? providers[0];
    const providerName = (p: Provider) => (locale === 'am' && p.name_am ? p.name_am : p.name_en);

    // Sub-pages (a transaction, a menu form) keep their section selected.
    const isSelected = (routeName: string) => route().current(routeName) || route().current(routeName.replace(/\.(index|show)$/, '.*'));

    return (
        <div data-sidebar className="flex h-full min-h-0 w-full flex-col border-e border-(--sidebar-border) bg-(--sidebar-bg) text-(--sidebar-fg)">
            <div className={collapsed ? 'flex h-16 shrink-0 items-center justify-center border-b border-(--sidebar-border)' : 'app-dot-grid shrink-0 border-b border-(--sidebar-border) px-4 py-3.5'}>
                <div className="flex items-start gap-2">
                    <Link
                        href={route('provider.portal.dashboard')}
                        onClick={onClose}
                        aria-label={brandName}
                        title={collapsed ? brandName : undefined}
                        className={['flex min-w-0 flex-1 items-center gap-3 rounded-md', sidebarFocus].join(' ')}
                    >
                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-control bg-(--sidebar-bg) p-1 ring-1 ring-(--sidebar-border)">
                            <ApplicationLogo className="h-full w-full object-contain" />
                        </span>
                        {!collapsed && (
                            <div className="min-w-0">
                                <p className="whitespace-normal wrap-break-word text-[15px] font-medium leading-snug">{brandName}</p>
                                <p className="whitespace-normal wrap-break-word text-[11px] font-semibold uppercase tracking-wide text-(--sidebar-muted)">{t('providerPortal.sidebarBrand')}</p>
                            </div>
                        )}
                    </Link>
                    {onClose && (
                        <button type="button" onClick={onClose} aria-label={t('providerPortal.closePortalMenu')} className={['flex h-9 w-9 shrink-0 items-center justify-center rounded-md', sidebarFocus, sidebarHover].join(' ')}>
                            <X className="h-[18px] w-[18px]" aria-hidden="true" />
                        </button>
                    )}
                </div>
            </div>

            {selected && (
                <div className={collapsed ? 'flex justify-center px-2 pt-3' : 'px-3 pt-3'}>
                    {collapsed ? (
                        <span title={providerName(selected)} className={'flex h-10 w-10 items-center justify-center rounded-md text-[11px] font-bold ' + sidebarSelected}>
                            {selected.code.slice(0, 2).toUpperCase()}
                        </span>
                    ) : (
                        <>
                            <p className="px-2.5 pb-1.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-(--sidebar-muted)">{t('providerPortal.provider')}</p>
                            {providers.length > 1 ? (
                                <select
                                    value={selectedProviderId ?? ''}
                                    aria-label={t('providerPortal.provider')}
                                    onChange={(e) => router.get(page.url.split('?')[0], { provider_id: e.target.value }, { preserveScroll: true })}
                                    className={cx(selectClassName, 'w-full')}
                                >
                                    {providers.map((p) => <option key={p.id} value={p.id}>{providerName(p)}</option>)}
                                </select>
                            ) : (
                                <div className="flex items-center gap-2.5 rounded-md border border-(--sidebar-border) bg-(--sidebar-hover) px-2.5 py-2">
                                    <span className={'flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-[11px] font-bold ' + sidebarSelected}>
                                        {selected.code.slice(0, 2).toUpperCase()}
                                    </span>
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium">{providerName(selected)}</p>
                                        <p className="font-mono text-[11px] text-(--sidebar-muted)">{selected.code}</p>
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </div>
            )}

            <nav className="sidebar-scroll min-h-0 flex-1 overflow-y-auto overscroll-contain px-2 pb-6 pt-3" aria-label={t('providerPortal.sidebarNavigationLabel')}>
                {!collapsed && <p className="px-2.5 pb-1.5 pt-1 text-[11px] font-semibold uppercase leading-relaxed tracking-[0.08em] text-(--sidebar-muted)">{t('providerPortal.sidebarMenuHeading')}</p>}
                <ul className="space-y-px">
                    {NAV.map(({ routeName, labelKey, Icon }) => {
                        const active = isSelected(routeName);
                        const label = t(labelKey as Parameters<typeof t>[0]);
                        return (
                            <li key={routeName}>
                                <Link
                                    href={route(routeName)}
                                    onClick={onClose}
                                    aria-current={active ? 'page' : undefined}
                                    aria-label={collapsed ? label : undefined}
                                    title={collapsed ? label : undefined}
                                    className={[
                                        'relative flex items-center gap-2.5 rounded-md text-sm transition-colors duration-150',
                                        sidebarFocus, sidebarHover,
                                        collapsed ? 'mx-auto h-10 w-10 justify-center' : 'min-h-9 px-2.5 py-2',
                                        active ? sidebarSelected + ' font-semibold' : 'font-medium text-(--sidebar-fg)',
                                    ].join(' ')}
                                >
                                    {active && <span aria-hidden="true" className="absolute inset-y-1.5 inset-s-0 w-0.5 rounded-full bg-(--sidebar-accent)" />}
                                    <Icon aria-hidden="true" className="h-[18px] w-[18px] shrink-0" />
                                    {!collapsed && <span className="min-w-0 flex-1 whitespace-normal wrap-break-word leading-snug">{label}</span>}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </nav>

            <div className="shrink-0 border-t border-(--sidebar-border) p-2">
                {onToggleCollapse ? (
                    <button type="button" onClick={onToggleCollapse} aria-label={t(collapsed ? 'nav.expandSidebar' : 'nav.collapseSidebar')} title={collapsed ? t('nav.expandSidebar') : undefined}
                        className={['flex min-h-10 items-center gap-3 rounded-md text-sm text-(--sidebar-muted)', sidebarFocus, sidebarHover, collapsed ? 'mx-auto w-10 justify-center' : 'w-full px-2.5'].join(' ')}>
                        <ChevronRight className={collapsed ? 'h-4 w-4' : 'h-4 w-4 rotate-180'} aria-hidden="true" />
                        {!collapsed && <span>{t('nav.collapseSidebar')}</span>}
                    </button>
                ) : <p className="px-3 py-2 text-xs text-(--sidebar-muted)">{t('providerPortal.sidebarBrandSubtitle')}</p>}
            </div>
        </div>
    );
}

// ── Top bar (AppHeader's look) ──────────────────────────────────────────────
function TopBar({ onMenuClick, onToggleSidebar, sidebarCollapsed, title }: {
    onMenuClick: () => void;
    onToggleSidebar: () => void;
    sidebarCollapsed: boolean;
    title: string;
}) {
    type PortalUser = { name?: string | null; email?: string | null };
    const { cafeteriaProviderAuth, providerPortal } = usePage<PageProps & {
        cafeteriaProviderAuth?: { user?: PortalUser | null } | null;
        providerPortal?: { user?: PortalUser | null } | null;
    }>().props;
    const { t } = useLocale();
    // Accounts made under Providers sign in through the shared provider portal, which shares its own user.
    const user = cafeteriaProviderAuth?.user ?? providerPortal?.user ?? null;
    const displayName = user?.name ?? t('common.user');
    const role = t('providerPortal.roleBadge');

    return (
        <header data-admin-header className="sticky top-0 z-20 flex h-16 min-w-0 shrink-0 items-center justify-between gap-2 border-b border-(--app-border) bg-(--app-surface) px-3 sm:gap-4 sm:px-6 lg:px-8">
            <div className="flex min-w-0 items-center gap-1 sm:flex-1 sm:gap-2">
                <button type="button" onClick={onMenuClick} aria-label={t('providerPortal.openPortalMenu')} className={iconButton + ' lg:hidden ' + headerFocus}>
                    <MenuIcon className="h-5 w-5" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    onClick={onToggleSidebar}
                    aria-label={t(sidebarCollapsed ? 'nav.expandSidebar' : 'nav.collapseSidebar')}
                    aria-expanded={!sidebarCollapsed}
                    className={iconButton + ' hidden lg:flex ' + headerFocus}
                >
                    <SidebarIcon className="h-5 w-5" aria-hidden="true" />
                </button>
                <span className="min-w-0 truncate text-sm font-semibold text-(--app-foreground) lg:hidden">{title}</span>
            </div>

            <div className="flex shrink-0 items-center gap-1 sm:gap-1.5">
                <ThemeToggle variant="toolbar" />
                <LanguageSwitcher variant="toolbar" />
                <span aria-hidden="true" className="mx-1 hidden h-6 w-px bg-(--app-border) sm:block" />
                <Menu>
                    <MenuButton
                        aria-label={t('nav.accountMenu') + ': ' + displayName}
                        className={'flex h-10 items-center gap-2.5 rounded-md px-1 text-start text-(--app-foreground) transition-colors duration-150 hover:bg-(--app-surface-muted) sm:px-1.5 ' + headerFocus}
                    >
                        <UserAvatar name={displayName} size={30} className="bg-(--app-surface-muted)! text-(--app-foreground)! ring-1 ring-(--app-border)" />
                        <span className="hidden min-w-0 lg:block">
                            <span className="block max-w-40 truncate text-sm font-semibold leading-snug">{displayName}</span>
                            <span className="mt-0.5 block max-w-40 truncate text-[11px] leading-snug text-(--app-muted-foreground)">{role}</span>
                        </span>
                        <ChevronDown className="hidden h-4 w-4 shrink-0 text-(--app-muted-foreground) sm:block" aria-hidden="true" />
                    </MenuButton>
                    <MenuItems
                        anchor="bottom end"
                        transition
                        className="z-50 w-72 max-w-[calc(100vw-1rem)] overflow-hidden rounded-panel border border-(--app-border) bg-(--app-surface) text-(--app-foreground) shadow-lg outline-hidden transition duration-100 ease-out [--anchor-gap:8px] [--anchor-padding:8px] data-closed:scale-[0.98] data-closed:opacity-0"
                    >
                        <div className="border-b border-(--app-border) bg-(--app-surface-muted) px-4 py-3.5">
                            <p className="mb-1 text-[11px] font-semibold uppercase tracking-wide text-(--app-muted-foreground)">{t('common.signedInAs')}</p>
                            <p className="wrap-break-word text-sm font-semibold">{displayName}</p>
                            {user?.email && <p className="mt-0.5 break-all text-xs text-(--app-muted-foreground)">{user.email}</p>}
                            <div className="mt-2.5 flex flex-wrap gap-1.5">
                                <span className="rounded-md border border-(--app-border) bg-(--app-surface) px-2 py-0.5 text-xs text-(--app-muted-foreground)">{role}</span>
                            </div>
                        </div>
                        <div className="p-1.5">
                            <MenuItem>
                                <Link href={route('provider.portal.profile.show')} className="flex min-h-10 items-center gap-3 rounded-md px-3 text-sm data-focus:bg-(--app-surface-muted)">
                                    <UserIcon className="h-[18px] w-[18px] text-(--app-muted-foreground)" aria-hidden="true" />
                                    {t('providerPortal.profile')}
                                </Link>
                            </MenuItem>
                        </div>
                        <div className="border-t border-(--app-border) p-1.5">
                            <MenuItem>
                                <Link href={route('provider.portal.logout')} method="post" as="button" className="flex min-h-10 w-full items-center gap-3 rounded-md px-3 text-start text-sm text-red-700 data-focus:bg-red-50 dark:text-red-400 dark:data-focus:bg-red-950/40">
                                    <LogOut className="h-[18px] w-[18px]" aria-hidden="true" />
                                    {t('providerPortal.logout')}
                                </Link>
                            </MenuItem>
                        </div>
                    </MenuItems>
                </Menu>
            </div>
        </header>
    );
}

// ── Layout (AuthenticatedLayout's frame) ────────────────────────────────────
type Props = PropsWithChildren<{
    title: string;
    header?: ReactNode;
    providers?: Provider[];
    selectedProviderId?: string | null;
}>;

export default function CafeteriaProviderPortalLayout({ title, header, providers = [], selectedProviderId, children }: Props) {
    const { t } = useLocale();
    const { getBoolean } = useSystemSettings();
    const { url: pageUrl } = usePage();
    // System Settings › Appearance, the same as the staff pages.
    useAppearanceRoot();

    const [mobileOpen, setMobileOpen] = useState(false);
    const [collapsed, setCollapsed] = useState<boolean>(() => {
        try {
            const stored = localStorage.getItem(SIDEBAR_KEY);
            if (stored !== null) return stored === 'true';
        } catch {}
        return getBoolean('appearance.sidebar_compact_default', false);
    });

    function toggleCollapse() {
        setCollapsed((prev) => {
            const next = !prev;
            try { localStorage.setItem(SIDEBAR_KEY, String(next)); } catch {}
            return next;
        });
    }

    // Close the drawer after every visit so the destination is visible.
    useEffect(() => setMobileOpen(false), [pageUrl]);

    return (
        <LocalizedUiProvider>
        {/* Every portal page gets its tab title from the layout; a page may still set its own. */}
        <Head title={title} />
        <div className="admin-shell min-h-screen bg-(--app-background)">
            <a href="#main-content" className={buttonClassName({ variant: 'primary', className: 'sr-only fixed left-4 top-4 z-60' })}>
                {t('publicSite.skipToContent')}
            </a>
            <AppToaster />

            <div className="hidden lg:block">
                <div className={['fixed inset-y-0 left-0 z-30 flex h-screen flex-col overflow-hidden transition-[width] duration-200 ease-in-out', collapsed ? 'w-16' : 'w-70'].join(' ')}>
                    <Sidebar providers={providers} selectedProviderId={selectedProviderId} collapsed={collapsed} onToggleCollapse={toggleCollapse} />
                </div>
            </div>

            <Dialog open={mobileOpen} onClose={setMobileOpen} className="relative z-50 lg:hidden">
                <DialogBackdrop transition className="fixed inset-0 bg-black/50 transition-opacity duration-200 data-closed:opacity-0" />
                <div className="fixed inset-0 flex">
                    <DialogPanel transition className="h-full w-[min(20rem,calc(100vw-3rem))] overflow-hidden rounded-e-(--radius-panel) border-e border-(--app-border) shadow-xl transition duration-200 ease-out data-closed:-translate-x-full">
                        <DialogTitle className="sr-only">{t('providerPortal.sidebarNavigationLabel')}</DialogTitle>
                        <Sidebar providers={providers} selectedProviderId={selectedProviderId} onClose={() => setMobileOpen(false)} />
                    </DialogPanel>
                </div>
            </Dialog>

            <div className={['flex min-h-screen flex-col transition-[margin-left] duration-200 ease-in-out', collapsed ? 'lg:ml-16' : 'lg:ml-70'].join(' ')}>
                <TopBar onMenuClick={() => setMobileOpen(true)} onToggleSidebar={toggleCollapse} sidebarCollapsed={collapsed} title={title} />

                {header && (
                    <div className="app-page-heading app-dot-grid shrink-0 border-b border-(--app-border) bg-(--app-surface)">
                        <div className={CONTENT_WIDTH + ' px-4 py-5 sm:px-6 lg:px-8'}>{header}</div>
                    </div>
                )}

                <main id="main-content" tabIndex={-1} className="min-w-0 flex-1 px-4 py-6 outline-hidden sm:px-6 lg:px-8">
                    <div className={CONTENT_WIDTH}>{children}</div>
                </main>

                <footer className="shrink-0 border-t border-(--app-border) px-4 py-3 text-xs text-(--app-muted-foreground) sm:px-6 lg:px-8">
                    <p className={CONTENT_WIDTH}>{t('common.designCredit')}</p>
                </footer>
            </div>
        </div>
        </LocalizedUiProvider>
    );
}
