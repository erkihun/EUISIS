import { BellIcon, CalendarIcon, ClockIcon, CreditCard, GlobeIcon, KeyIcon, MailIcon, MessageSquareIcon, NetworkIcon, PaletteIcon, SendIcon, SettingsIcon, ShieldCheck } from '@/Components/Icons';
import type { SettingsNavGroup, SettingsNavItem } from '@/Components/settings/SettingsNav';
import type { ComponentType, SVGProps } from 'react';

export type SettingsNavGroupKey = 'organization' | 'workingDays' | 'communication' | 'security';

export type SettingsSection = {
    id: string;
    /** The route its form saves to. */
    routeName: string;
    /** The permission flag, in the page's `can`, that makes the form editable. */
    canKey: string;
    icon: ComponentType<SVGProps<SVGSVGElement>>;
    group: SettingsNavGroupKey;
};

/** The setting sections of the System Settings page, in the order they are listed. */
export const SETTINGS_SECTIONS: SettingsSection[] = [
    { id: 'general', routeName: 'system-settings.general.update', canKey: 'manageGeneral', icon: SettingsIcon, group: 'organization' },
    { id: 'localization', routeName: 'system-settings.localization.update', canKey: 'manageLocalization', icon: GlobeIcon, group: 'organization' },
    { id: 'appearance', routeName: 'system-settings.appearance.update', canKey: 'manageAppearance', icon: PaletteIcon, group: 'organization' },
    { id: 'id_cards', routeName: 'system-settings.id-cards.update', canKey: 'manageIdCards', icon: CreditCard, group: 'organization' },
    { id: 'notifications', routeName: 'system-settings.notifications.update', canKey: 'manageNotifications', icon: BellIcon, group: 'communication' },
    { id: 'email', routeName: 'system-settings.email.update', canKey: 'manageEmail', icon: MailIcon, group: 'communication' },
    { id: 'sms', routeName: 'system-settings.sms.update', canKey: 'manageSms', icon: MessageSquareIcon, group: 'communication' },
    { id: 'telegram', routeName: 'system-settings.telegram.update', canKey: 'manageTelegram', icon: SendIcon, group: 'communication' },
    { id: 'security', routeName: 'system-settings.security.update', canKey: 'manageSecurity', icon: ShieldCheck, group: 'security' },
    { id: 'field_work_gps', routeName: 'system-settings.field-work-gps.update', canKey: 'manageFieldWorkGps', icon: ShieldCheck, group: 'security' },
    { id: 'situation_room', routeName: 'system-settings.situation-room.update', canKey: 'manageSituationRoom', icon: SettingsIcon, group: 'organization' },
    { id: 'intelligence', routeName: 'system-settings.intelligence.update', canKey: 'manageIntelligence', icon: SettingsIcon, group: 'organization' },
    { id: 'assistant', routeName: 'system-settings.assistant.update', canKey: 'manageIntelligence', icon: SettingsIcon, group: 'organization' },
];

export const SETTINGS_NAV_GROUPS: SettingsNavGroupKey[] = ['organization', 'workingDays', 'communication', 'security'];

export type WorkingDaysTab = 'working_days_calendar' | 'work_weeks' | 'public_holidays';

/**
 * Working Days (ADR 0048): tabs of System Settings that are pages of their
 * own. Each opens inside the System Settings frame (SettingsShell), so the
 * list on the left stays where it is.
 */
const WORKING_DAYS_TABS: { id: WorkingDaysTab; routeName: string; icon: ComponentType<SVGProps<SVGSVGElement>>; needs: 'either' | 'workWeeks' | 'publicHolidays' }[] = [
    { id: 'working_days_calendar', routeName: 'working-days.calendar', icon: CalendarIcon, needs: 'either' },
    { id: 'work_weeks', routeName: 'work-weeks.index', icon: ClockIcon, needs: 'workWeeks' },
    { id: 'public_holidays', routeName: 'cafeteria.holidays.index', icon: CalendarIcon, needs: 'publicHolidays' },
];

export type SettingsNavCan = { apiManagement?: boolean; integrations?: boolean; workWeeks?: boolean; publicHolidays?: boolean };

/**
 * The list on the left of System Settings.
 *
 * On the settings page itself the sections switch in place (no `sectionHref`).
 * On a Working Days page they are links back to the settings page.
 */
export function buildSettingsNav({ sectionIds, can, t, status, sectionHref }: {
    sectionIds: string[];
    can: SettingsNavCan;
    t: (key: string) => string;
    status?: (id: string) => string | undefined;
    sectionHref?: (id: string) => string;
}): SettingsNavGroup[] {
    const sections = SETTINGS_SECTIONS.filter((section) => sectionIds.includes(section.id));

    return SETTINGS_NAV_GROUPS.map((group) => {
        const items: SettingsNavItem[] = sections.filter((section) => section.group === group).map((section) => ({
            id: section.id,
            label: t(`settings.tabs.${section.id}`),
            icon: section.icon,
            status: status?.(section.id),
            ...(sectionHref ? { href: sectionHref(section.id), inPlace: true } : {}),
        }));

        if (group === 'workingDays') {
            WORKING_DAYS_TABS
                .filter((tab) => (tab.needs === 'either' ? Boolean(can.workWeeks || can.publicHolidays) : Boolean(can[tab.needs])))
                .forEach((tab) => items.push({ id: tab.id, label: t(`settings.tabs.${tab.id}`), icon: tab.icon, href: route(tab.routeName), inPlace: true }));
        }
        // Separate modules rather than groups of setting fields, so they link out.
        if (group === 'security' && can.apiManagement) {
            items.push({ id: 'api_management', label: t('settings.tabs.api_management'), icon: KeyIcon, href: route('api-management.index') });
        }
        if (group === 'security' && can.integrations) {
            items.push({ id: 'integrations', label: t('settings.tabs.integrations'), icon: NetworkIcon, href: route('integrations.index') });
        }

        return { label: t(`settings.navGroups.${group}`), items };
    }).filter((group) => group.items.length > 0);
}
