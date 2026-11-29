export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at?: string;
    profile_photo_url?: string | null;
    initials?: string;
}

export type CalendarSystem = 'gregorian' | 'ethiopian';
export type CalendarMode = 'locale_based' | 'gregorian_only' | 'ethiopian_only';

export interface SwitchableRole {
    id: number | string;
    name: string;
    name_am: string | null;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User | null;
        roles?: string[];
        permissions?: string[];
        isSuperAdmin?: boolean;
        /** Several roles: the active one and the list for the top-bar switcher; null for one role. */
        roleSwitcher?: { active: number | string; roles: SwitchableRole[] } | null;
        /** Whether /dashboard opens for this user; otherwise their home is My Portal. */
        canViewDashboard?: boolean;
        /** Citywide organization scope (city-level settings pages). */
        unrestrictedScope?: boolean;
    };
    calendar?: {
        system: CalendarSystem;
        mode: CalendarMode;
    };
    locale?: string;
    richText?: { licenseKey: string } | null;
    /** Shared by HandleInertiaRequests: whether the Addis One Assistant trigger renders. */
    assistant?: {
        enabled: boolean;
    };
    /** Shared on public pages: whether the Addis One Help trigger renders. */
    publicAssistant?: {
        enabled: boolean;
    };
};
