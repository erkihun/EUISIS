import { PropsWithChildren, ReactNode, useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Dialog, DialogBackdrop, DialogPanel, DialogTitle } from '@headlessui/react';
import AppSidebar from '@/Components/AppSidebar';
import CommunicationNav from '@/Components/Communication/CommunicationNav';
import AppHeader from '@/Components/AppHeader';
import Breadcrumbs from '@/Components/Breadcrumbs';
import AppToaster from '@/Components/ui/AppToaster';
import TemporaryPasswordNotice from '@/Components/TemporaryPasswordNotice';
import LocalizedUiProvider from '@/Components/ui/LocalizedUiProvider';
import GlobalAIAssistant from '@/Components/ai/GlobalAIAssistant';
import { useLocale } from '@/hooks/useLocale';
import { useSystemSettings } from '@/hooks/useSystemSettings';
import { useAppearanceRoot } from '@/hooks/useAppearanceRoot';

import { buttonClassName } from '@euisis/ui'; // kit, not the app barrel: the barrel pulls the table and virtualiser libraries into every signed-in page
const SIDEBAR_STORAGE_KEY = 'euisis-sidebar-collapsed';

// Page chrome and content share one measure, so titles line up with the content below them
// and very wide screens keep a readable line length.
const CONTENT_WIDTH = 'mx-auto w-full max-w-[1600px]';
// Create and edit forms share one measure too (docs/admin-ui-consistency.md "Page width").
// By decision of the product owner (2026-10-13) that measure is the full content column, the
// same as lists and detail pages; the prop stays so the measure can be changed in one place.
const FORM_WIDTH = 'w-full';

export type ContentWidth = 'full' | 'form';

export default function Authenticated({
    header,
    children,
    variant = 'default',
    contentWidth = 'full',
    mode = 'default',
    flush = false,
}: PropsWithChildren<{
    header?: ReactNode;
    variant?: 'default' | 'portal';
    contentWidth?: ContentWidth;
    /**
     * 'communication' is the Communication area: the desktop sidebar drops to
     * its icon rail (without touching the person's saved preference) and the
     * workspace's own navigation sits under the top bar. A page without a
     * header (the chat workspace) gets the whole content area; pages with a
     * header keep the usual heading band and measure. Same shell, auth, theme,
     * locale and menus.
     */
    mode?: 'default' | 'communication';
    /** A communication page that draws its own edges (the chat workspace) fills the content area without padding. */
    flush?: boolean;
}>) {
    const { locale, t } = useLocale();
    const { getBoolean, getString } = useSystemSettings();
    const { url: pageUrl } = usePage();

    const showBreadcrumbs = getBoolean('appearance.show_breadcrumbs', true);
    const sidebarCompactDefault = getBoolean('appearance.sidebar_compact_default', false);
    const maintenanceEnabled = getBoolean('security.maintenance_banner_enabled', false);
    const maintenanceMessage =
        locale === 'am'
            ? getString('security.maintenance_banner_message_am')
            : getString('security.maintenance_banner_message_en');

    const [sidebarOpen, setSidebarOpen] = useState(false);

    const [sidebarCollapsed, setSidebarCollapsed] = useState<boolean>(() => {
        try {
            const stored = localStorage.getItem(SIDEBAR_STORAGE_KEY);
            if (stored !== null) return stored === 'true';
        } catch {}
        return sidebarCompactDefault;
    });

    const focus = mode === 'communication';
    const [focusExpanded, setFocusExpanded] = useState(false);
    const collapsed = focus ? !focusExpanded : sidebarCollapsed;

    const toggleSidebarCollapse = () => {
        if (focus) {
            setFocusExpanded((open) => !open);
            return;
        }
        setSidebarCollapsed((prev) => {
            const next = !prev;
            try { localStorage.setItem(SIDEBAR_STORAGE_KEY, String(next)); } catch {}
            return next;
        });
    };

    // Inertia keeps the shell mounted between visits. Close the mobile drawer
    // after every successful navigation so the destination is immediately visible.
    useEffect(() => setSidebarOpen(false), [pageUrl]);

    // Marks a focus workspace on <html>, so rules can reach its dialogs, which render outside the shell.
    useEffect(() => {
        if (!focus) return;
        document.documentElement.dataset.workspace = mode;
        return () => { delete document.documentElement.dataset.workspace; };
    }, [focus, mode]);

    // System Settings › Appearance (shared with the provider portal shell).
    useAppearanceRoot();

    return (
        <LocalizedUiProvider>
        <div className={`${variant === 'portal' ? 'portal-shell' : 'admin-shell'} min-h-screen bg-(--app-background)`}>
            <a
                href="#main-content"
                className={buttonClassName({ variant: 'primary', className: 'sr-only fixed left-4 top-4 z-60' })}
            >
                {t('publicSite.skipToContent')}
            </a>
            <AppToaster />
            <GlobalAIAssistant />

            {/* Desktop sidebar — fixed, does not scroll with page content */}
            <div className="hidden lg:block">
                <div
                    className={[
                        'fixed inset-y-0 left-0 z-30 flex h-screen flex-col',
                        'transition-[width] duration-200 ease-in-out overflow-hidden',
                        collapsed ? 'w-16' : 'w-70',
                    ].join(' ')}
                >
                    <AppSidebar
                        collapsed={collapsed}
                        onToggleCollapse={toggleSidebarCollapse}
                    />
                </div>
            </div>

            {/* Mobile sidebar drawer. Headless UI owns focus trapping, Escape,
                scroll locking and focus restoration. */}
            <Dialog open={sidebarOpen} onClose={setSidebarOpen} className="relative z-50 lg:hidden">
                <DialogBackdrop
                    transition
                    className="fixed inset-0 bg-black/50 transition-opacity duration-200 data-closed:opacity-0"
                />
                <div className="fixed inset-0 flex">
                    <DialogPanel
                        transition
                        className="h-full w-[min(20rem,calc(100vw-3rem))] overflow-hidden rounded-e-(--radius-panel) border-e border-(--app-border) shadow-xl transition duration-200 ease-out data-closed:-translate-x-full"
                    >
                        <DialogTitle className="sr-only">{t('publicSite.mainNavigation')}</DialogTitle>
                        <AppSidebar onClose={() => setSidebarOpen(false)} />
                    </DialogPanel>
                </div>
            </Dialog>

            {/* Main area — offset by sidebar width on desktop, scrolls independently */}
            <div
                className={[
                    'flex min-h-screen flex-col',
                    'transition-[margin-left] duration-200 ease-in-out',
                    collapsed ? 'lg:ml-16' : 'lg:ml-70',
                ].join(' ')}
            >
                <AppHeader onMenuClick={() => setSidebarOpen(true)} onToggleSidebar={toggleSidebarCollapse} sidebarCollapsed={collapsed} />
                {focus && <CommunicationNav />}

                {maintenanceEnabled && maintenanceMessage && (
                    <div
                        role="status"
                        className="shrink-0 border-b border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200"
                    >
                        {maintenanceMessage}
                    </div>
                )}

                {/* Breadcrumbs sit above the title they lead to, in the same band. */}
                {header && (
                    <div className="app-page-heading app-dot-grid shrink-0 border-b border-(--app-border) bg-(--app-surface)">
                        <div className={CONTENT_WIDTH + ' px-4 py-5 sm:px-6 lg:px-8'}>
                            {showBreadcrumbs && <Breadcrumbs className="mb-2.5" />}
                            {header}
                        </div>
                    </div>
                )}

                {focus && !header ? (
                    <main id="main-content" tabIndex={-1} className={`flex min-w-0 flex-1 flex-col outline-hidden ${flush ? '' : 'sm:p-3 lg:p-4'}`}>
                        <TemporaryPasswordNotice />
                        {children}
                    </main>
                ) : (
                    <main id="main-content" tabIndex={-1} className="min-w-0 flex-1 px-4 py-6 outline-hidden sm:px-6 lg:px-8">
                        <div className={CONTENT_WIDTH}>
                            {!header && showBreadcrumbs && <Breadcrumbs className="mb-4" />}
                            <TemporaryPasswordNotice />
                            {contentWidth === 'form' ? <div className={FORM_WIDTH}>{children}</div> : children}
                        </div>
                    </main>
                )}

                {/* Not in Communication mode: messaging fills the screen and keeps its composer at the bottom. */}
                {!focus && (
                    <footer className="shrink-0 border-t border-(--app-border) px-4 py-3 text-xs text-(--app-muted-foreground) sm:px-6 lg:px-8">
                        <p className={CONTENT_WIDTH}>{t('common.designCredit')}</p>
                    </footer>
                )}
            </div>
        </div>
        </LocalizedUiProvider>
    );
}
