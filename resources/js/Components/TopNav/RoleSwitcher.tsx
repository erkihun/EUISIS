import { router, usePage } from '@inertiajs/react';
import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/react';
import { ChevronDown, ShieldUserIcon, ShieldCheck } from '@/Components/NavIcons';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps, SwitchableRole } from '@/types';

const focusRing = 'focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-(--app-surface)';

/**
 * A person with several roles works in one at a time; the menus and pages show
 * that role's work only (App\Services\Rbac\ActiveRole). Hidden for one role.
 */
export default function RoleSwitcher() {
    const { auth } = usePage<PageProps>().props;
    const { t, locale } = useLocale();
    const switcher = auth.roleSwitcher;
    if (!switcher || switcher.roles.length < 2) {
        return null;
    }

    const label = (role: SwitchableRole) => (locale === 'am' && role.name_am ? role.name_am : role.name);
    const active = switcher.roles.find((role) => String(role.id) === String(switcher.active)) ?? switcher.roles[0];

    function choose(role: SwitchableRole) {
        if (String(role.id) === String(switcher?.active)) {
            return;
        }
        router.post(route('active-role.switch'), { role_id: role.id });
    }

    return (
        <Menu>
            <MenuButton
                aria-label={t('nav.roleSwitcher.button') + ': ' + label(active)}
                className={'flex h-9 max-w-56 items-center gap-2 rounded-md border border-(--app-border) bg-(--app-surface-muted) px-2.5 text-sm font-medium text-(--app-foreground) transition-colors duration-150 hover:border-(--app-border-strong) hover:bg-(--app-surface) ' + focusRing}
            >
                <ShieldUserIcon className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
                <span className="hidden min-w-0 truncate md:block">{label(active)}</span>
                <ChevronDown className="h-4 w-4 shrink-0 text-(--app-muted-foreground)" aria-hidden="true" />
            </MenuButton>
            <MenuItems
                anchor="bottom end"
                transition
                className="z-50 w-72 max-w-[calc(100vw-1rem)] overflow-hidden rounded-panel border border-(--app-border) bg-(--app-surface) text-(--app-foreground) shadow-lg outline-hidden transition duration-100 ease-out [--anchor-gap:8px] [--anchor-padding:8px] data-closed:scale-[0.98] data-closed:opacity-0"
            >
                <div className="border-b border-(--app-border) bg-(--app-surface-muted) px-4 py-3">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-(--app-muted-foreground)">{t('nav.roleSwitcher.title')}</p>
                    <p className="mt-1 text-xs text-(--app-muted-foreground)">{t('nav.roleSwitcher.hint')}</p>
                </div>
                <div className="max-h-80 overflow-y-auto p-1.5">
                    {switcher.roles.map((role) => {
                        const isActive = String(role.id) === String(switcher.active);
                        return (
                            <MenuItem key={role.id}>
                                <button
                                    type="button"
                                    onClick={() => choose(role)}
                                    aria-current={isActive ? 'true' : undefined}
                                    className={'flex min-h-10 w-full items-center gap-3 rounded-md px-3 text-start text-sm data-focus:bg-(--app-surface-muted) ' + (isActive ? 'font-semibold text-primary' : '')}
                                >
                                    {isActive
                                        ? <ShieldCheck className="h-[18px] w-[18px] shrink-0" aria-hidden="true" />
                                        : <ShieldUserIcon className="h-[18px] w-[18px] shrink-0 text-(--app-muted-foreground)" aria-hidden="true" />}
                                    <span className="min-w-0 flex-1 wrap-break-word">{label(role)}</span>
                                    {isActive && <span className="shrink-0 text-[11px] font-medium text-(--app-muted-foreground)">{t('nav.roleSwitcher.current')}</span>}
                                </button>
                            </MenuItem>
                        );
                    })}
                </div>
            </MenuItems>
        </Menu>
    );
}
