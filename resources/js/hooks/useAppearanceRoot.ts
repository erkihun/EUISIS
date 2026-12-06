import { useEffect } from 'react';
import { useSystemSettings } from '@/hooks/useSystemSettings';
import { darkThemeVariant, hoverVariant, isLight, readableForeground, sidebarAccent } from '@/lib/brandColor';
import { resolveUiStyle } from '@/lib/theme';

/** What a signed-in shell writes onto <html> from System Settings › Appearance. */
const SHELL_ROOT_PROPERTIES = [
    '--color-primary-strong',
    '--color-primary-soft',
    '--color-primary-hover-strong',
    '--color-primary-hover-soft',
    '--color-on-primary-strong',
    '--color-on-primary-soft',
    '--color-secondary',
    '--color-accent-strong',
    '--color-accent-soft',
    '--sidebar-bg-light',
    '--sidebar-bg-dark',
    '--sidebar-fg-light',
    '--sidebar-fg-dark',
    '--sidebar-accent-light',
    '--sidebar-accent-dark',
] as const;
const SHELL_ROOT_DATASET = ['uiStyle', 'buttonStyle', 'cardRadius', 'tableDensity', 'stickyTables', 'animations'] as const;

/**
 * Applies System Settings › Appearance to the page: brand colours, interface
 * style, button and card shapes, table density. Used by the staff shell and the
 * provider portal shell, so both follow the one Appearance tab.
 */
export function useAppearanceRoot(): void {
    const { getBoolean, getString } = useSystemSettings();

    /* Defaults mirror the brand tokens in app.css. They are repeated here
       because this effect writes them onto the root element unconditionally,
       so a stale default would silently override the stylesheet. */
    const primary = getString('appearance.primary_color', '#122170');
    const secondary = getString('appearance.secondary_color', '#1d3084');
    const accent = getString('appearance.accent_color', '#d12908');
    const sidebarColor = getString('appearance.sidebar_color', '#ffffff');
    // Interface style preset (app.css "Interface style presets"); app.blade.php sets it for the first paint.
    const uiStyle = getString('appearance.ui_style', 'swiss');
    // A person's own style (ThemeToggle) wins over the organisation's while switching is allowed.
    const allowUserTheme = getBoolean('appearance.allow_user_theme_switching', true);
    const buttonStyle = getString('appearance.button_style', 'rounded');
    const cardRadius = getString('appearance.card_radius', 'xl');
    const tableDensity = getString('appearance.table_density', 'comfortable');
    const stickyTableHeaders = getBoolean('appearance.sticky_table_headers', true);
    const enableAnimations = getBoolean('appearance.enable_ui_animations', true);

    useEffect(() => {
        const root = document.documentElement;
        /* Write the two theme variants, never `--color-primary` itself: an
           inline value would outrank the `.dark` rule in app.css and leave
           dark mode stuck on the light-theme colour. */
        root.style.setProperty('--color-primary-strong', primary);
        root.style.setProperty('--color-primary-soft', darkThemeVariant(primary));
        root.style.setProperty('--color-primary-hover-strong', hoverVariant(primary));
        root.style.setProperty('--color-primary-hover-soft', hoverVariant(darkThemeVariant(primary)));
        // Text on a primary fill: the lighter dark-theme variant of a bright
        // brand colour needs dark text, not white.
        root.style.setProperty('--color-on-primary-strong', readableForeground(primary));
        root.style.setProperty('--color-on-primary-soft', readableForeground(darkThemeVariant(primary)));
        root.style.setProperty('--color-secondary', secondary);
        root.style.setProperty('--color-accent-strong', accent);
        root.style.setProperty('--color-accent-soft', darkThemeVariant(accent));

        /*
         * Sidebar surface, per theme.
         *
         * Light mode uses the configured colour as chosen. Dark mode only
         * honours it when it is already dark — a white sidebar beside a dark
         * page is not a look anyone picks on purpose, so a light choice falls
         * back to the dark surface rather than overriding the theme.
         *
         * The foreground is derived from whichever background ends up in play,
         * which is what allows the setting to be a free colour picker: the
         * labels and icons follow it automatically instead of needing their
         * own setting (and their own way to be set wrong).
         */
        const sidebarDark = isLight(sidebarColor) ? '#0b1020' : sidebarColor;
        root.style.setProperty('--sidebar-bg-light', sidebarColor);
        root.style.setProperty('--sidebar-bg-dark', sidebarDark);
        root.style.setProperty('--sidebar-fg-light', readableForeground(sidebarColor));
        root.style.setProperty('--sidebar-fg-dark', readableForeground(sidebarDark));

        /* Selected-item colour, kept legible against whatever the sidebar is. */
        root.style.setProperty('--sidebar-accent-light', sidebarAccent(primary, sidebarColor));
        root.style.setProperty(
            '--sidebar-accent-dark',
            sidebarAccent(darkThemeVariant(primary), sidebarDark),
        );
        root.dataset.uiStyle = resolveUiStyle(uiStyle, allowUserTheme);
        root.dataset.buttonStyle = buttonStyle;
        root.dataset.cardRadius = cardRadius;
        root.dataset.tableDensity = tableDensity;
        root.dataset.stickyTables = String(stickyTableHeaders);
        root.dataset.animations = String(enableAnimations);

        /* Inertia swaps pages without reloading, so the root element outlives
           this shell. Take the brand values back off when the shell goes away
           (signing out lands on the public site) or the public pages keep the
           signed-in colours until the next full reload. Between two signed-in
           pages React runs this cleanup and the next shell's effect in the
           same pass, so nothing flickers. */
        return () => {
            for (const name of SHELL_ROOT_PROPERTIES) root.style.removeProperty(name);
            for (const key of SHELL_ROOT_DATASET) delete root.dataset[key];
        };
    }, [primary, secondary, accent, sidebarColor, uiStyle, allowUserTheme, buttonStyle, cardRadius, tableDensity, stickyTableHeaders, enableAnimations]);
}
