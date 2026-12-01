import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import LocalizedTimePicker from '@/Components/Calendar/LocalizedTimePicker';
import Modal from '@/Components/Modal';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { useLocale } from '@/hooks/useLocale';
import { useConfirm } from '@/hooks/useConfirm';

import { buttonClassName, cx, inputClassName, selectClassName, tableBodyClassName, tableCellClassName, tableClassName, tableHeadClassName, tableHeaderCellClassName, tableRowClassName, TableTools } from '@/Components/ui';
import AppActionMenu from '@/Components/ui/AppActionMenu';
import { localizedName } from '@/utils/localizedName';
import { holidayRepeatsKey } from '@/lib/holidayRules';
// ─── shared types ────────────────────────────────────────────────────────────
type Settings = Record<string, unknown>;
type InPageTab = 'general' | 'subsidy' | 'days' | 'scan' | 'day-rules' | 'holidays' | 'subsidy-rules' | 'reports' | 'provider-users';

type DayRule = {
    id: string; day_of_week: number; day_name: string;
    is_open: boolean; is_subsidy_day: boolean;
    open_time: string | null; close_time: string | null;
    notes: string | null;
};
type Holiday = {
    id: string; occurrence_key: string; name_en: string; name_am: string | null;
    holiday_date: string; is_recurring: boolean; is_active: boolean;
    recurrence_type: string | null; is_estimated: boolean;
    deleted_at: string | null;
    can: { update: boolean; archive: boolean };
};
type SubsidyRule = {
    id: string; code: string; name_en: string; name_am?: string | null; subsidy_amount: number;
    currency: string; effective_from: string; effective_to: string | null;
    applies_to: string; is_active: boolean; deleted_at: string | null;
    can: { update: boolean; archive: boolean };
};
type ProviderOption = { id: string; code: string; name_en: string; name_am: string | null; organization_id: string | null };
type UserOption = { id: string; name: string; email: string | null; username: string | null };
type OrganizationOption = { id: string; name_en: string; name_am: string | null; code: string };
type BranchOption = { id: string; code: string; name_en: string; name_am: string | null; cafeteria_provider_id: string; organization_id: string | null; provider_name_en: string | null };
type ProviderUser = {
    id: string;
    service_provider_user_id: string | null;
    cafeteria_provider_id: string | null;
    cafeteria_provider_branch_id: string | null;
    organization_id: string | null;
    provider_role: string | null;
    is_active: boolean;
    effective_from: string | null;
    effective_to: string | null;
    user: { name: string | null; email: string | null; username: string | null; status: string | null; provider_portal_enabled: boolean };
    provider: { code: string | null; name_en: string | null; name_am: string | null };
    organization: { name_en: string; name_am: string | null; code: string } | null;
    branch: { id: string; code: string; name_en: string ; name_am?: string | null} | null;
};
type CanProps = {
    update: boolean;
    updateDayRules: boolean;
    createHoliday: boolean;
    createSubsidyRule: boolean;
    manageProviderUsers: boolean;
};

// ─── constants ───────────────────────────────────────────────────────────────
const ALL_TABS: InPageTab[] = ['general', 'subsidy', 'days', 'scan', 'day-rules', 'holidays', 'subsidy-rules', 'reports', 'provider-users'];
const DAY_VALUES = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as const;

const AM_DAY_NAMES: Record<number, string> = {
    1: 'ሰኞ', 2: 'ማክሰኞ', 3: 'ረቡዕ', 4: 'ሐሙስ', 5: 'ዓርብ', 6: 'ቅዳሜ', 7: 'እሑድ',
};

function localizedDayName(dayOfWeek: number, locale: string): string {
    if (locale === 'am') return AM_DAY_NAMES[dayOfWeek] ?? String(dayOfWeek);
    const base = new Date(2023, 0, 2); // Monday
    base.setDate(base.getDate() + dayOfWeek - 1);
    return new Intl.DateTimeFormat(locale, { weekday: 'long' }).format(base);
}

const DAY_COLORS: Record<number, string> = {
    1: 'bg-blue-50 dark:bg-blue-950/30', 2: 'bg-blue-50 dark:bg-blue-950/30',
    3: 'bg-blue-50 dark:bg-blue-950/30', 4: 'bg-blue-50 dark:bg-blue-950/30',
    5: 'bg-blue-50 dark:bg-blue-950/30', 6: 'bg-amber-50 dark:bg-amber-950/30',
    7: 'bg-amber-50 dark:bg-amber-950/30',
};

// ─── inline DayRuleRow ───────────────────────────────────────────────────────
function DayRuleRow({ rule, canUpdate }: { rule: DayRule; canUpdate: boolean }) {
    const { t, locale } = useLocale();
    const [isOpen, setIsOpen] = useState(rule.is_open);
    const [isSubsidy, setIsSubsidy] = useState(rule.is_subsidy_day);
    const [openTime, setOpenTime] = useState(rule.open_time ?? '');
    const [closeTime, setCloseTime] = useState(rule.close_time ?? '');
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function save() {
        setSaving(true);
        router.patch(route('cafeteria.day-rules.update', rule.id), {
            is_open: isOpen, is_subsidy_day: isSubsidy,
            open_time: openTime || null, close_time: closeTime || null,
        }, {
            onError: setErrors,
            onSuccess: () => setErrors({}),
            onFinish: () => setSaving(false),
            preserveScroll: true,
        });
    }

    const timeCls = 'rounded-sm border border-(--app-border-strong) bg-(--app-surface) px-2 py-1 text-sm text-(--app-foreground) disabled:opacity-50';

    return (
        <div className={`flex flex-wrap items-center gap-4 rounded-card border border-(--app-border) p-4 ${DAY_COLORS[rule.day_of_week]}`}>
            {Object.keys(errors).length > 0 && <div role="alert" className="w-full text-sm text-red-700 dark:text-red-300">{Object.values(errors).join(' ')}</div>}
            <div className="w-28 font-semibold text-(--app-foreground)">{localizedDayName(rule.day_of_week, locale)}</div>
            <label className="flex items-center gap-2 text-sm text-(--app-foreground)">
                <input type="checkbox" disabled={!canUpdate} checked={isOpen} onChange={e => { setIsOpen(e.target.checked); if (!e.target.checked) setIsSubsidy(false); }} className="h-4 w-4 rounded-sm" />
                {t('cafeteria.isOpen')}
            </label>
            <label className="flex items-center gap-2 text-sm text-(--app-foreground)">
                <input type="checkbox" disabled={!canUpdate || !isOpen} checked={isSubsidy} onChange={e => setIsSubsidy(e.target.checked)} className="h-4 w-4 rounded-sm" />
                {t('cafeteria.isSubsidyDay')}
            </label>
            <div className="flex flex-wrap items-center gap-2">
                <span className="text-xs text-(--app-muted-foreground)">{t('cafeteria.openTime')}</span>
                <LocalizedTimePicker value={openTime} onChange={setOpenTime} disabled={!canUpdate || !isOpen} className={timeCls} />
                <span className="text-xs text-(--app-muted-foreground)">{t('cafeteria.closeTime')}</span>
                <LocalizedTimePicker value={closeTime} onChange={setCloseTime} disabled={!canUpdate || !isOpen} className={timeCls} />
            </div>
            <div className="ml-auto flex items-center gap-2">
                <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${isOpen ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-400' : 'bg-(--app-surface-muted) text-(--app-muted-foreground)'}`}>
                    {isOpen ? t('cafeteria.openDay') : t('cafeteria.closedDay')}
                </span>
                {isOpen && (
                    <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${isSubsidy ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-primary' : 'bg-(--app-surface-muted) text-(--app-muted-foreground)'}`}>
                        {isSubsidy ? t('cafeteria.isSubsidyDay') : t('common.no')}
                    </span>
                )}
                {canUpdate && (
                    <button onClick={save} disabled={saving} className={buttonClassName({ variant: 'primary', size: 'sm' })}>
                        {saving ? '…' : t('common.save')}
                    </button>
                )}
            </div>
        </div>
    );
}

// ─── main page ───────────────────────────────────────────────────────────────
export default function CafeteriaSettingsIndex({
    cafeteriaSettings, can, editableSettingKeys, readOnlySettingReasons, activeTab = 'general',
    dayRules: rawDayRules,
    holidays: rawHolidays,
    holidaysYear,
    subsidyRules: rawSubsidyRules,
    providerUsers = [],
    providerOptions = [],
    userOptions = [],
    branchOptions = [],
}: {
    cafeteriaSettings: Settings;
    editableSettingKeys: string[];
    readOnlySettingReasons: Record<string, string>;
    can: CanProps;
    activeTab?: string;
    dayRules?: DayRule[] | { data: DayRule[] };
    holidays?: Holiday[] | { data: Holiday[] };
    holidaysYear?: number;
    subsidyRules?: SubsidyRule[] | { data: SubsidyRule[] };
    providerUsers?: ProviderUser[];
    providerOptions?: ProviderOption[];
    userOptions?: UserOption[];
    organizationOptions?: OrganizationOption[];
    branchOptions?: BranchOption[];
}) {
    const dayRules: DayRule[]     = Array.isArray(rawDayRules)     ? rawDayRules     : (rawDayRules     as { data: DayRule[] })?.data     ?? [];
    const holidays: Holiday[]     = Array.isArray(rawHolidays)     ? rawHolidays     : (rawHolidays     as { data: Holiday[] })?.data     ?? [];
    const subsidyRules: SubsidyRule[] = Array.isArray(rawSubsidyRules) ? rawSubsidyRules : (rawSubsidyRules as { data: SubsidyRule[] })?.data ?? [];
    const { t, locale } = useLocale();
    const { confirm } = useConfirm();
    const { errors: providerErrors } = usePage().props;
    const [tab, setTab] = useState<InPageTab>(
        (ALL_TABS.includes(activeTab as InPageTab) ? activeTab : 'general') as InPageTab
    );

    /**
     * Keep the open tab in the URL.
     *
     * Every write on this screen answers with `back()`, which returns to the
     * current URL. Without the tab in it, archiving a holiday or saving a day
     * rule reloads the page on `general` and the user loses their place.
     */
    function selectTab(next: InPageTab) {
        setTab(next);
        if (typeof window === 'undefined') return;
        const url = new URL(window.location.href);
        url.searchParams.set('tab', next);
        window.history.replaceState(window.history.state, '', url.toString());
    }

    const currentHolidaysYear = holidaysYear ?? new Date().getFullYear();
    const holidayYearOptions = Array.from(
        { length: 14 },
        (_, index) => new Date().getFullYear() - 3 + index,
    ).concat(currentHolidaysYear)
        .filter((year, index, all) => all.indexOf(year) === index)
        .sort((a, b) => b - a);

    function changeHolidaysYear(year: number) {
        router.get(route('cafeteria.settings.index'), { tab: 'holidays', year }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['holidays', 'holidaysYear'],
        });
    }
    const [form, setForm] = useState<Settings>({ ...cafeteriaSettings });
    const [settingsErrors, setSettingsErrors] = useState<Record<string, string>>({});
    const [providerUserForm, setProviderUserForm] = useState({
        service_provider_user_id: '',
        cafeteria_provider_id: '',
        cafeteria_provider_branch_id: '',
        organization_id: '',
        provider_role: 'operator',
        effective_from: '',
        effective_to: '',
    });
    const [saving, setSaving] = useState(false);

    const inputCls = cx(inputClassName, 'w-full');
    const labelCls = 'block text-sm font-medium text-(--app-foreground) mb-1';
    const sectionCls = 'rounded-card border border-(--app-border) bg-(--app-surface) p-6 space-y-5';
    const tableCls = 'overflow-hidden rounded-card border border-(--app-border) bg-(--app-surface)';
    const thCls = 'px-4 py-3 text-left text-sm font-medium text-(--app-muted-foreground)';
    const tdCls = 'px-4 py-3 text-sm text-(--app-foreground)';

    const canEdit = (key: string) => can.update && editableSettingKeys.includes(key);
    const settingHint = (key: string) => (
        <p id={`setting-hint-${key}`} className="mt-1 text-xs leading-5 text-(--app-muted-foreground)">
            {t(readOnlySettingReasons[key] ? `cafeteria.settingHelp.${readOnlySettingReasons[key]}` : `cafeteria.settingHelp.${key}`)}
        </p>
    );

    function set(key: string, value: unknown) {
        setForm(f => ({ ...f, [key]: value }));
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        setSaving(true);
        router.put(route('cafeteria.settings.update'), Object.fromEntries(Object.entries(form).filter(([key]) => editableSettingKeys.includes(key))) as Record<string, string | number | boolean | null>, {
            onError: setSettingsErrors,
            onSuccess: (page) => {
                setSettingsErrors({});
                setForm({ ...(page.props.cafeteriaSettings as Settings) });
            },
            onFinish: () => setSaving(false),
            preserveScroll: true,
        });
    }

    async function archiveHoliday(id: string) {
        const { confirmed } = await confirm({ title: t('confirmations.confirmDeleteTitle'), description: '', confirmLabel: t('confirmations.delete'), cancelLabel: t('confirmations.cancel'), variant: 'danger' });
        if (confirmed) router.delete(route('cafeteria.holidays.archive', id), { preserveScroll: true });
    }

    async function archiveSubsidyRule(id: string) {
        const { confirmed } = await confirm({ title: t('confirmations.confirmDeleteTitle'), description: '', confirmLabel: t('confirmations.delete'), cancelLabel: t('confirmations.cancel'), variant: 'danger' });
        if (confirmed) router.delete(route('cafeteria.subsidy-rules.archive', id), { preserveScroll: true });
    }

    function saveProviderUser(e: FormEvent) {
        e.preventDefault();
        router.post(route('cafeteria.settings.provider-users.store'), providerUserForm, {
            preserveScroll: true,
            onSuccess: () => setProviderUserForm({
                service_provider_user_id: '',
                cafeteria_provider_id: '',
                cafeteria_provider_branch_id: '',
                organization_id: '',
                provider_role: 'operator',
                effective_from: '',
                effective_to: '',
            }),
        });
    }

    function updateProviderUser(assignment: ProviderUser, isActive: boolean) {
        router.patch(route('cafeteria.settings.provider-users.update', assignment.id), {
            provider_role: assignment.provider_role ?? 'operator',
            is_active: isActive,
            effective_from: assignment.effective_from,
            effective_to: assignment.effective_to,
        }, { preserveScroll: true });
    }

    const [viewingAssignment, setViewingAssignment] = useState<ProviderUser | null>(null);
    const [editingAssignment, setEditingAssignment] = useState<ProviderUser | null>(null);
    const [editForm, setEditForm] = useState({
        service_provider_user_id: '',
        cafeteria_provider_id: '',
        cafeteria_provider_branch_id: '',
        organization_id: '',
        provider_role: 'operator',
        effective_from: '',
        effective_to: '',
        is_active: true,
    });

    function openEdit(assignment: ProviderUser) {
        const provider = providerOptions.find(p => p.id === assignment.cafeteria_provider_id);
        setEditForm({
            service_provider_user_id: assignment.service_provider_user_id ?? '',
            cafeteria_provider_id: assignment.cafeteria_provider_id ?? '',
            cafeteria_provider_branch_id: assignment.cafeteria_provider_branch_id ?? '',
            organization_id: provider?.organization_id ?? assignment.organization_id ?? '',
            provider_role: assignment.provider_role ?? 'operator',
            effective_from: assignment.effective_from ?? '',
            effective_to: assignment.effective_to ?? '',
            is_active: assignment.is_active,
        });
        setEditingAssignment(assignment);
    }

    function submitEdit(e: FormEvent) {
        e.preventDefault();
        if (!editingAssignment) return;
        router.patch(route('cafeteria.settings.provider-users.update', editingAssignment.id), editForm, {
            preserveScroll: true,
            onSuccess: () => setEditingAssignment(null),
        });
    }

    async function deleteProviderUser(assignment: ProviderUser) {
        const { confirmed } = await confirm({
            title: t('confirmations.confirmDeleteTitle'),
            description: `${assignment.user.name} — ${localizedName(assignment.provider.name_en, assignment.provider.name_am, locale)}`,
            confirmLabel: t('confirmations.delete'),
            cancelLabel: t('confirmations.cancel'),
            variant: 'danger',
        });
        if (confirmed) {
            router.delete(route('cafeteria.settings.provider-users.destroy', assignment.id), { preserveScroll: true });
        }
    }

    const dayLabel: Record<string, string> = {
        monday: t('cafeteria.dayMonday'), tuesday: t('cafeteria.dayTuesday'),
        wednesday: t('cafeteria.dayWednesday'), thursday: t('cafeteria.dayThursday'),
        friday: t('cafeteria.dayFriday'), saturday: t('cafeteria.daySaturday'),
        sunday: t('cafeteria.daySunday'),
    };

    const tabDefs: { key: InPageTab; label: string }[] = [
        { key: 'general', label: t('cafeteria.generalSettings') },
        { key: 'subsidy', label: t('cafeteria.subsidySettings') },
        { key: 'days', label: t('cafeteria.daySettings') },
        { key: 'scan', label: t('cafeteria.scanSettings') },
        { key: 'day-rules', label: t('cafeteria.dayRules') },
        { key: 'holidays', label: t('nav.cafeteriaHolidays') },
        { key: 'subsidy-rules', label: t('nav.cafeteriaSubsidyRules') },
        { key: 'reports', label: t('cafeteria.reportSettings') },
        { key: 'provider-users', label: t('cafeteria.providerUsers') },
    ];

    const tabBarCls = (active: boolean) =>
        `whitespace-nowrap px-4 py-2 text-sm font-medium border-b-2 transition-colors ${
            active
                ? 'border-primary text-primary dark:text-primary'
                : 'border-transparent text-(--app-muted-foreground) hover:text-(--app-foreground)'
        }`;

    const isSettingsTab = (k: InPageTab) => ['general', 'subsidy', 'days', 'scan', 'reports'].includes(k);

    return (
        <AuthenticatedLayout header={<PageHeader title={t('cafeteria.settings')} />}>
            <Head title={t('cafeteria.settings')} />
            <div className="space-y-6">
                {/* Tab bar */}
                <div className="overflow-x-auto">
                    <div className="flex min-w-max border-b border-(--app-border)">
                        {tabDefs.filter(tb => tb.key !== 'provider-users' || can.manageProviderUsers).map(tb => (
                            <button
                                key={tb.key}
                                type="button"
                                onClick={() => selectTab(tb.key)}
                                className={tabBarCls(tab === tb.key)}
                            >
                                {tb.label}
                            </button>
                        ))}
                    </div>
                </div>

                {/* ── Settings form tabs (wrap in form) ── */}
                {isSettingsTab(tab) && (
                    <form onSubmit={handleSubmit} className="space-y-6">
                        <div role="note" className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                            <p className="font-semibold">{t('cafeteria.settingsConnectionTitle')}</p>
                            <p className="mt-1">{t('cafeteria.settingsConnectionNotice')}</p>
                        </div>
                        {Object.keys(settingsErrors).length > 0 && <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-300">
                            <p className="font-medium">{t('cafeteria.settingsSaveError')}</p>
                            <ul className="mt-2 list-inside list-disc">{Object.entries(settingsErrors).map(([key, message]) => <li key={key}>{message}</li>)}</ul>
                        </div>}
                        {/* General */}
                        {tab === 'general' && (
                            <div className={sectionCls}>
                                <h3 className="text-base font-semibold text-(--app-foreground)">{t('cafeteria.generalSettings')}</h3>
                                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    <div>
                                        <label htmlFor="setting-currency" className={labelCls}>{t('cafeteria.currency')}</label>
                                        <input id="setting-currency" aria-describedby="setting-hint-currency" className={inputCls} disabled={!canEdit('currency')} value={String(form.currency ?? 'ETB')} onChange={e => set('currency', e.target.value)} />
                                        {settingHint('currency')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-require_active_employee" className={labelCls}>{t('cafeteria.requireActiveEmployee')}</label>
                                        <select id="setting-require_active_employee" aria-describedby="setting-hint-require_active_employee" className={inputCls} disabled={!canEdit('require_active_employee')} value={form.require_active_employee ? '1' : '0'} onChange={e => set('require_active_employee', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('require_active_employee')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-require_active_id_card" className={labelCls}>{t('cafeteria.requireActiveIdCard')}</label>
                                        <select id="setting-require_active_id_card" aria-describedby="setting-hint-require_active_id_card" className={inputCls} disabled={!canEdit('require_active_id_card')} value={form.require_active_id_card ? '1' : '0'} onChange={e => set('require_active_id_card', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('require_active_id_card')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-require_provider_operator" className={labelCls}>{t('cafeteria.requireProviderOperator')}</label>
                                        <select id="setting-require_provider_operator" aria-describedby="setting-hint-require_provider_operator" className={inputCls} disabled={!canEdit('require_provider_operator')} value={form.require_provider_operator ? '1' : '0'} onChange={e => set('require_provider_operator', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('require_provider_operator')}
                                    </div>
                                </div>
                            </div>
                        )}

                        {/* Subsidy */}
                        {tab === 'subsidy' && (
                            <div className={sectionCls}>
                                <h3 className="text-base font-semibold text-(--app-foreground)">{t('cafeteria.subsidySettings')}</h3>
                                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    <div>
                                        <label htmlFor="setting-default_daily_subsidy_amount" className={labelCls}>{t('cafeteria.defaultDailySubsidyAmount')}</label>
                                        <input id="setting-default_daily_subsidy_amount" aria-describedby="setting-hint-default_daily_subsidy_amount" type="number" min="0" step="0.01" className={inputCls} disabled={!canEdit('default_daily_subsidy_amount')} value={String(form.default_daily_subsidy_amount ?? '')} onChange={e => set('default_daily_subsidy_amount', e.target.value === '' ? null : Number(e.target.value))} />
                                        {settingHint('default_daily_subsidy_amount')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-default_usage_mode" className={labelCls}>{t('cafeteria.usageModeLabel')}</label>
                                        <select id="setting-default_usage_mode" aria-describedby="setting-hint-default_usage_mode" className={inputCls} disabled={!canEdit('default_usage_mode')} value={String(form.default_usage_mode ?? 'single_day')} onChange={e => set('default_usage_mode', e.target.value)}>
                                            <option value="single_day">{t('cafeteria.usageModeSingleDay')}</option>
                                            <option value="use_remaining_week">{t('cafeteria.usageModeRemainingWeek')}</option>
                                        </select>
                                        {settingHint('default_usage_mode')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-allow_upfront_weekday_usage" className={labelCls}>{t('cafeteria.allowUpfrontWeekdayUsage')}</label>
                                        <select id="setting-allow_upfront_weekday_usage" aria-describedby="setting-hint-allow_upfront_weekday_usage" className={inputCls} disabled={!canEdit('allow_upfront_weekday_usage')} value={form.allow_upfront_weekday_usage ? '1' : '0'} onChange={e => set('allow_upfront_weekday_usage', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('allow_upfront_weekday_usage')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-allow_past_day_claim" className={labelCls}>{t('cafeteria.allowPastDayClaim')}</label>
                                        <select id="setting-allow_past_day_claim" aria-describedby="setting-hint-allow_past_day_claim" className={inputCls} disabled={!canEdit('allow_past_day_claim')} value={form.allow_past_day_claim ? '1' : '0'} onChange={e => set('allow_past_day_claim', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('allow_past_day_claim')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-allow_future_week_borrowing" className={labelCls}>{t('cafeteria.allowFutureWeekBorrowing')}</label>
                                        <select id="setting-allow_future_week_borrowing" aria-describedby="setting-hint-allow_future_week_borrowing" className={inputCls} disabled={!canEdit('allow_future_week_borrowing')} value={form.allow_future_week_borrowing ? '1' : '0'} onChange={e => set('allow_future_week_borrowing', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('allow_future_week_borrowing')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-excess_amount_mode" className={labelCls}>{t('cafeteria.excessAmountMode')}</label>
                                        <select id="setting-excess_amount_mode" aria-describedby="setting-hint-excess_amount_mode" className={inputCls} disabled={!canEdit('excess_amount_mode')} value={String(form.excess_amount_mode ?? 'employee_payable')} onChange={e => set('excess_amount_mode', e.target.value)}>
                                            <option value="employee_payable">{t('cafeteria.excessModeEmployeePayable')}</option>
                                            <option value="reject">{t('cafeteria.excessModeReject')}</option>
                                        </select>
                                        {settingHint('excess_amount_mode')}
                                    </div>
                                </div>
                            </div>
                        )}

                        {/* Working Days */}
                        {tab === 'days' && (
                            <div className={sectionCls}>
                                <h3 className="text-base font-semibold text-(--app-foreground)">{t('cafeteria.daySettings')}</h3>
                                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    <div>
                                        <label htmlFor="setting-week_start_day" className={labelCls}>{t('cafeteria.weekStartDay')}</label>
                                        <select id="setting-week_start_day" aria-describedby="setting-hint-week_start_day" className={inputCls} disabled={!canEdit('week_start_day')} value={String(form.week_start_day ?? 'monday')} onChange={e => set('week_start_day', e.target.value)}>
                                            {DAY_VALUES.map(d => <option key={d} value={d}>{dayLabel[d]}</option>)}
                                        </select>
                                        {settingHint('week_start_day')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-week_end_day" className={labelCls}>{t('cafeteria.weekEndDay')}</label>
                                        <select id="setting-week_end_day" aria-describedby="setting-hint-week_end_day" className={inputCls} disabled={!canEdit('week_end_day')} value={String(form.week_end_day ?? 'friday')} onChange={e => set('week_end_day', e.target.value)}>
                                            {DAY_VALUES.map(d => <option key={d} value={d}>{dayLabel[d]}</option>)}
                                        </select>
                                        {settingHint('week_end_day')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-closed_weekend_default" className={labelCls}>{t('cafeteria.closedWeekendDefault')}</label>
                                        <select id="setting-closed_weekend_default" aria-describedby="setting-hint-closed_weekend_default" className={inputCls} disabled={!canEdit('closed_weekend_default')} value={form.closed_weekend_default ? '1' : '0'} onChange={e => set('closed_weekend_default', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('closed_weekend_default')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-allow_saturday_service" className={labelCls}>{t('cafeteria.allowSaturdayService')}</label>
                                        <select id="setting-allow_saturday_service" aria-describedby="setting-hint-allow_saturday_service" className={inputCls} disabled={!canEdit('allow_saturday_service')} value={form.allow_saturday_service ? '1' : '0'} onChange={e => set('allow_saturday_service', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('allow_saturday_service')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-allow_sunday_service" className={labelCls}>{t('cafeteria.allowSundayService')}</label>
                                        <select id="setting-allow_sunday_service" aria-describedby="setting-hint-allow_sunday_service" className={inputCls} disabled={!canEdit('allow_sunday_service')} value={form.allow_sunday_service ? '1' : '0'} onChange={e => set('allow_sunday_service', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('allow_sunday_service')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-exclude_public_holidays" className={labelCls}>{t('cafeteria.excludePublicHolidays')}</label>
                                        <select id="setting-exclude_public_holidays" aria-describedby="setting-hint-exclude_public_holidays" className={inputCls} disabled={!canEdit('exclude_public_holidays')} value={form.exclude_public_holidays ? '1' : '0'} onChange={e => set('exclude_public_holidays', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('exclude_public_holidays')}
                                    </div>
                                </div>
                            </div>
                        )}

                        {/* Scan Rules */}
                        {tab === 'scan' && (
                            <>
                            <div className={sectionCls}>
                                <h3 className="text-base font-semibold text-(--app-foreground)">{t('cafeteria.scanSettings')}</h3>
                                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    <div>
                                        <label htmlFor="setting-weekend_scan_mode" className={labelCls}>{t('cafeteria.weekendScanMode')}</label>
                                        <select id="setting-weekend_scan_mode" aria-describedby="setting-hint-weekend_scan_mode" className={inputCls} disabled={!canEdit('weekend_scan_mode')} value={String(form.weekend_scan_mode ?? 'reject')} onChange={e => set('weekend_scan_mode', e.target.value)}>
                                            <option value="reject">{t('cafeteria.scanModeReject')}</option>
                                            <option value="allow">{t('cafeteria.scanModeAllow')}</option>
                                            <option value="employee_payable">{t('cafeteria.scanModeEmployeePayable')}</option>
                                        </select>
                                        {settingHint('weekend_scan_mode')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-holiday_scan_mode" className={labelCls}>{t('cafeteria.holidayScanMode')}</label>
                                        <select id="setting-holiday_scan_mode" aria-describedby="setting-hint-holiday_scan_mode" className={inputCls} disabled={!canEdit('holiday_scan_mode')} value={String(form.holiday_scan_mode ?? 'reject')} onChange={e => set('holiday_scan_mode', e.target.value)}>
                                            <option value="reject">{t('cafeteria.scanModeReject')}</option>
                                            <option value="allow">{t('cafeteria.scanModeAllow')}</option>
                                            <option value="employee_payable">{t('cafeteria.scanModeEmployeePayable')}</option>
                                        </select>
                                        {settingHint('holiday_scan_mode')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-max_transaction_amount_per_scan" className={labelCls}>{t('cafeteria.maxTransactionAmountPerScan')}</label>
                                        <input id="setting-max_transaction_amount_per_scan" aria-describedby="setting-hint-max_transaction_amount_per_scan" type="number" min="0" step="0.01" className={inputCls} disabled={!canEdit('max_transaction_amount_per_scan')} value={String(form.max_transaction_amount_per_scan ?? '')} placeholder={t('common.optional')} onChange={e => set('max_transaction_amount_per_scan', e.target.value ? parseFloat(e.target.value) : null)} />
                                        {settingHint('max_transaction_amount_per_scan')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-max_extra_amount_per_week" className={labelCls}>{t('cafeteria.maxExtraAmountPerWeek')}</label>
                                        <input id="setting-max_extra_amount_per_week" aria-describedby="setting-hint-max_extra_amount_per_week" type="number" min="0" step="0.01" className={inputCls} disabled={!canEdit('max_extra_amount_per_week')} value={String(form.max_extra_amount_per_week ?? '')} placeholder={t('common.optional')} onChange={e => set('max_extra_amount_per_week', e.target.value ? parseFloat(e.target.value) : null)} />
                                        {settingHint('max_extra_amount_per_week')}
                                    </div>
                                </div>
                            </div>

                            {/* Leave Access Control */}
                            <div className={sectionCls}>
                                <h3 className="text-base font-semibold text-(--app-foreground)">{t('cafeteria.leaveAccessControl')}</h3>
                                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    <div>
                                        <label htmlFor="setting-block_cafeteria_during_employee_leave" className={labelCls}>{t('cafeteria.blockCafeteriaDuringLeave')}</label>
                                        <select id="setting-block_cafeteria_during_employee_leave" aria-describedby="setting-hint-block_cafeteria_during_employee_leave" className={inputCls} disabled={!canEdit('block_cafeteria_during_employee_leave')} value={form.block_cafeteria_during_employee_leave ? '1' : '0'} onChange={e => set('block_cafeteria_during_employee_leave', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('block_cafeteria_during_employee_leave')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-leave_scan_mode" className={labelCls}>{t('cafeteria.leaveScanMode')}</label>
                                        <select id="setting-leave_scan_mode" aria-describedby="setting-hint-leave_scan_mode" className={inputCls} disabled={!canEdit('leave_scan_mode') || !form.block_cafeteria_during_employee_leave} value={String(form.leave_scan_mode ?? 'reject')} onChange={e => set('leave_scan_mode', e.target.value)}>
                                            <option value="reject">{t('cafeteria.leaveScanModeReject')}</option>
                                            <option value="employee_payable">{t('cafeteria.leaveScanModeEmployeePayable')}</option>
                                        </select>
                                        {settingHint('leave_scan_mode')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-exclude_leave_days_from_subsidy" className={labelCls}>{t('cafeteria.excludeLeaveDaysFromSubsidy')}</label>
                                        <select id="setting-exclude_leave_days_from_subsidy" aria-describedby="setting-hint-exclude_leave_days_from_subsidy" className={inputCls} disabled={!canEdit('exclude_leave_days_from_subsidy')} value={form.exclude_leave_days_from_subsidy ? '1' : '0'} onChange={e => set('exclude_leave_days_from_subsidy', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('exclude_leave_days_from_subsidy')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-allow_leave_day_retroactive_claim" className={labelCls}>{t('cafeteria.allowLeaveDayRetroactiveClaim')}</label>
                                        <select id="setting-allow_leave_day_retroactive_claim" aria-describedby="setting-hint-allow_leave_day_retroactive_claim" className={inputCls} disabled={!canEdit('allow_leave_day_retroactive_claim')} value={form.allow_leave_day_retroactive_claim ? '1' : '0'} onChange={e => set('allow_leave_day_retroactive_claim', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('allow_leave_day_retroactive_claim')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-auto_resume_after_leave" className={labelCls}>{t('cafeteria.autoResumeAfterLeave')}</label>
                                        <select id="setting-auto_resume_after_leave" aria-describedby="setting-hint-auto_resume_after_leave" className={inputCls} disabled={!canEdit('auto_resume_after_leave')} value={form.auto_resume_after_leave ? '1' : '0'} onChange={e => set('auto_resume_after_leave', e.target.value === '1')}>
                                            <option value="1">{t('common.yes')}</option>
                                            <option value="0">{t('common.no')}</option>
                                        </select>
                                        {settingHint('auto_resume_after_leave')}
                                    </div>
                                </div>
                            </div>
                            </>
                        )}

                        {/* Report Settings */}
                        {tab === 'reports' && (
                            <div className={sectionCls}>
                                <h3 className="text-base font-semibold text-(--app-foreground)">{t('cafeteria.reportSettings')}</h3>
                                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    <div>
                                        <label htmlFor="setting-report_default_format" className={labelCls}>{t('cafeteria.reportType')}</label>
                                        <select id="setting-report_default_format" aria-describedby="setting-hint-report_default_format" className={inputCls} disabled={!canEdit('report_default_format')} value={String(form.report_default_format ?? 'csv')} onChange={e => set('report_default_format', e.target.value)}>
                                            <option value="csv">CSV</option>
                                            <option value="xlsx">Excel (XLSX)</option>
                                            <option value="pdf">PDF</option>
                                        </select>
                                        {settingHint('report_default_format')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-report_timezone" className={labelCls}>{t('cafeteria.reportTimezone')}</label>
                                        <input id="setting-report_timezone" aria-describedby="setting-hint-report_timezone" className={inputCls} disabled={!canEdit('report_timezone')} value={String(form.report_timezone ?? 'Africa/Addis_Ababa')} onChange={e => set('report_timezone', e.target.value)} />
                                        {settingHint('report_timezone')}
                                    </div>
                                    <div>
                                        <label htmlFor="setting-payroll_cutoff_day" className={labelCls}>{t('cafeteria.payrollCutoffDay')}</label>
                                        <input id="setting-payroll_cutoff_day" aria-describedby="setting-hint-payroll_cutoff_day" type="number" min="1" max="31" className={inputCls} disabled={!canEdit('payroll_cutoff_day')} value={String(form.payroll_cutoff_day ?? '')} placeholder={t('common.optional')} onChange={e => set('payroll_cutoff_day', e.target.value ? parseInt(e.target.value) : null)} />
                                        {settingHint('payroll_cutoff_day')}
                                    </div>
                                </div>
                            </div>
                        )}

                        {can.update && tab !== 'reports' && (
                            <div className="flex justify-end">
                                <button type="submit" disabled={saving} className={buttonClassName({ variant: 'primary' })}>
                                    {saving ? t('common.saving') : t('common.save')}
                                </button>
                            </div>
                        )}
                    </form>
                )}

                {/* ── Working Day Rules tab ── */}
                {tab === 'day-rules' && (
                    <div className="space-y-3">
                        <p className="text-sm text-(--app-muted-foreground)">{t('cafeteria.specialDayOverrideNote')}</p>
                        {dayRules.length === 0
                            ? <EmptyState title={t('cafeteria.noDayRulesConfigured')} description={t('cafeteria.noDayRulesConfiguredHint')} />
                            : dayRules.map(r => <DayRuleRow key={r.id} rule={r} canUpdate={can.updateDayRules} />)
                        }
                    </div>
                )}

                {/* ── Public Holidays tab ── */}
                {tab === 'holidays' && (
                    <div className="space-y-4">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <label htmlFor="holidays-year" className="text-sm text-(--app-muted-foreground)">{t('cafeteria.year')}</label>
                                <select
                                    id="holidays-year"
                                    className={selectClassName}
                                    value={String(currentHolidaysYear)}
                                    onChange={e => changeHolidaysYear(Number(e.target.value))}
                                >
                                    {holidayYearOptions.map(year => (
                                        <option key={year} value={year}>{year}</option>
                                    ))}
                                </select>
                            </div>
                            {can.createHoliday && (
                                <Link href={route('cafeteria.holidays.create')} className={buttonClassName({ variant: 'primary' })}>
                                    + {t('cafeteria.addHoliday')}
                                </Link>
                            )}
                        </div>
                        <div className={tableCls}>
                            {holidays.length === 0 ? <EmptyState title={t('common.noResults')} /> : (
                                <div className="overflow-x-auto">
                                    <TableTools id="cafeteria-settings-index"><table className={tableClassName}>
                                        <thead className={tableHeadClassName}>
                                            <tr>
                                                <th className={thCls}>{t('cafeteria.holidayDate')}</th>
                                                <th className={thCls}>{t('cafeteria.nameEn')}</th>
                                                <th className={thCls}>{t('cafeteria.nameAm')}</th>
                                                <th className={thCls}>{t('cafeteria.holidayRepeats')}</th>
                                                <th className={cx(tableHeaderCellClassName, 'text-left')} />
                                            </tr>
                                        </thead>
                                        <tbody className={tableBodyClassName}>
                                            {holidays.map(h => (
                                                <tr key={h.occurrence_key} className={cx(tableRowClassName, !h.is_active && 'opacity-60')}>
                                                    <td className={`${tdCls} font-medium text-(--app-foreground)`}>
                                                        <LocalizedDateDisplay value={h.holiday_date} />
                                                        {h.is_estimated && <p className="mt-0.5 text-xs font-normal text-amber-700 dark:text-amber-400">{t('cafeteria.holidayEstimated')}</p>}
                                                    </td>
                                                    <td className={tdCls}>{localizedName(h.name_en, h.name_am, locale)}</td>
                                                    <td className={tdCls}>{h.name_am ?? '—'}</td>
                                                    <td className={tdCls}>
                                                        {t(holidayRepeatsKey(h))}
                                                        {!h.is_active && <span className="ml-2 rounded-sm bg-(--app-surface-muted) px-1.5 py-0.5 text-xs text-(--app-muted-foreground)">{t('cafeteria.holidayInactive')}</span>}
                                                    </td>
                                                    <td className={cx(tableCellClassName, 'text-right')}>
                                                        <div className="flex justify-end">
                                                            <AppActionMenu
                                                                items={[
                                                                    { label: t('common.edit'), href: route('cafeteria.holidays.edit', h.id), show: h.can.update },
                                                                    { label: t('common.archive'), onClick: () => archiveHoliday(h.id), variant: 'danger', show: h.can.archive && !h.deleted_at },
                                                                ]}
                                                            />
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table></TableTools>
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {/* ── Subsidy Rules tab ── */}
                {tab === 'subsidy-rules' && (
                    <div className="space-y-4">
                        <div className="flex justify-end">
                            {can.createSubsidyRule && (
                                <Link href={route('cafeteria.subsidy-rules.create')} className={buttonClassName({ variant: 'primary' })}>
                                    + {t('cafeteria.addSubsidyRule')}
                                </Link>
                            )}
                        </div>
                        <div className={tableCls}>
                            {subsidyRules.length === 0 ? <EmptyState title={t('common.noResults')} /> : (
                                <div className="overflow-x-auto">
                                    <TableTools id="cafeteria-settings-index-2"><table className={tableClassName}>
                                        <thead className={tableHeadClassName}>
                                            <tr>
                                                <th className={thCls}>{t('cafeteria.subsidyRule')}</th>
                                                <th className={cx(tableHeaderCellClassName, 'text-right')}>{t('cafeteria.subsidyAmount')}</th>
                                                <th className={thCls}>{t('cafeteria.effectiveFrom')}</th>
                                                <th className={thCls}>{t('cafeteria.effectiveTo')}</th>
                                                <th className={thCls}>{t('cafeteria.appliesTo')}</th>
                                                <th className={cx(tableHeaderCellClassName, 'text-left')} />
                                            </tr>
                                        </thead>
                                        <tbody className={tableBodyClassName}>
                                            {subsidyRules.map(rule => (
                                                <tr key={rule.id} className={tableRowClassName}>
                                                    <td className={tableCellClassName}>
                                                        <div className="font-medium text-(--app-foreground)">{localizedName(rule.name_en, rule.name_am, locale)}</div>
                                                        <div className="font-mono text-xs text-(--app-muted-foreground)">{rule.code}</div>
                                                    </td>
                                                    <td className={cx(tableCellClassName, 'text-right font-medium text-emerald-600')}>{rule.subsidy_amount.toFixed(2)} {rule.currency}</td>
                                                    <td className={tdCls}><LocalizedDateDisplay value={rule.effective_from} /></td>
                                                    <td className={tdCls}><LocalizedDateDisplay value={rule.effective_to} /></td>
                                                    <td className={tdCls}>{rule.applies_to}</td>
                                                    <td className={cx(tableCellClassName, 'text-right')}>
                                                        <div className="flex justify-end">
                                                            <AppActionMenu
                                                                items={[
                                                                    { label: t('common.edit'), href: route('cafeteria.subsidy-rules.edit', rule.id), show: rule.can.update },
                                                                    { label: t('common.archive'), onClick: () => archiveSubsidyRule(rule.id), variant: 'danger', show: rule.can.archive && !rule.deleted_at },
                                                                ]}
                                                            />
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table></TableTools>
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {tab === 'provider-users' && can.manageProviderUsers && (
                    <div className="space-y-4">
                        {can.manageProviderUsers && (
                            <form onSubmit={saveProviderUser} className={sectionCls}>
                                {Object.keys(providerErrors).length > 0 && <div role="alert" className="text-sm text-red-700 dark:text-red-300">{Object.values(providerErrors).join(' ')}</div>}
                                <h3 className="text-base font-semibold text-(--app-foreground)">{t('cafeteria.addProviderUser')}</h3>
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                    <div>
                                        <label className={labelCls}>{t('cafeteria.providerUser')}</label>
                                        <select
                                            required
                                            className={inputCls}
                                            value={providerUserForm.service_provider_user_id}
                                            onChange={e => setProviderUserForm(f => ({ ...f, service_provider_user_id: e.target.value }))}
                                        >
                                            <option value="">{t('common.select')}</option>
                                            {userOptions.map(user => (
                                                <option key={user.id} value={user.id}>{user.name} · {user.email ?? user.username ?? '-'}</option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <label className={labelCls}>{t('cafeteria.provider')}</label>
                                        <select
                                            required
                                            className={inputCls}
                                            value={providerUserForm.cafeteria_provider_id}
                                            onChange={e => {
                                                const provider = providerOptions.find(p => p.id === e.target.value);
                                                setProviderUserForm(f => ({
                                                    ...f,
                                                    cafeteria_provider_id: e.target.value,
                                                    cafeteria_provider_branch_id: '',
                                                    organization_id: provider?.organization_id ?? '',
                                                }));
                                            }}
                                        >
                                            <option value="">{t('common.select')}</option>
                                            {providerOptions.map(provider => (
                                                <option key={provider.id} value={provider.id}>{provider.name_en} · {provider.code}</option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <label className={labelCls}>{t('cafeteria.branches')}</label>
                                        <select
                                            className={inputCls}
                                            value={providerUserForm.cafeteria_provider_branch_id}
                                            onChange={e => setProviderUserForm(f => ({ ...f, cafeteria_provider_branch_id: e.target.value }))}
                                        >
                                            <option value="">{t('common.select')}</option>
                                            {branchOptions
                                                .filter(b => !providerUserForm.cafeteria_provider_id || b.cafeteria_provider_id === providerUserForm.cafeteria_provider_id)
                                                .map(b => (
                                                    <option key={b.id} value={b.id}>{b.name_en} · {b.code}</option>
                                                ))
                                            }
                                        </select>
                                    </div>
                                    <div>
                                        <label className={labelCls}>{t('cafeteria.providerRole')}</label>
                                        <input className={inputCls} value={providerUserForm.provider_role} onChange={e => setProviderUserForm(f => ({ ...f, provider_role: e.target.value }))} />
                                    </div>
                                    <div>
                                        <label className={labelCls}>{t('common.effectiveFrom')}</label>
                                        <input type="date" className={inputCls} value={providerUserForm.effective_from} onChange={e => setProviderUserForm(f => ({ ...f, effective_from: e.target.value }))} />
                                    </div>
                                    <div>
                                        <label className={labelCls}>{t('common.effectiveTo')}</label>
                                        <input type="date" className={inputCls} value={providerUserForm.effective_to} onChange={e => setProviderUserForm(f => ({ ...f, effective_to: e.target.value }))} />
                                    </div>
                                </div>
                                <div className="flex justify-end">
                                    <button type="submit" className={buttonClassName({ variant: 'primary' })}>
                                        {t('common.save')}
                                    </button>
                                </div>
                            </form>
                        )}

                        {/* ── View Modal ─────────────────────────────────────── */}
                        <Modal show={viewingAssignment !== null} maxWidth="lg" onClose={() => setViewingAssignment(null)}>
                            {viewingAssignment && (
                                <div className="p-6 space-y-5">
                                    <h3 className="text-lg font-semibold text-(--app-foreground)">{t('cafeteria.providerUser')}</h3>
                                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        {[
                                            { label: t('cafeteria.providerUser'), value: viewingAssignment.user.name },
                                            { label: t('common.email'), value: viewingAssignment.user.email ?? viewingAssignment.user.username ?? '—' },
                                            { label: t('common.status'), value: viewingAssignment.user.status ?? '—' },
                                            { label: t('cafeteria.provider'), value: `${localizedName(viewingAssignment.provider.name_en, viewingAssignment.provider.name_am, locale)} · ${viewingAssignment.provider.code}` },
                                            { label: t('cafeteria.branches'), value: viewingAssignment.branch ? `${localizedName(viewingAssignment.branch.name_en, viewingAssignment.branch.name_am, locale)} · ${viewingAssignment.branch.code}` : '—' },
                                            { label: t('common.organization'), value: viewingAssignment.organization ? `${localizedName(viewingAssignment.organization.name_en, viewingAssignment.organization.name_am, locale)} · ${viewingAssignment.organization.code}` : t('common.allOrganizations') },
                                            { label: t('cafeteria.providerRole'), value: viewingAssignment.provider_role ?? 'operator' },
                                            { label: t('common.active'), value: viewingAssignment.is_active ? t('common.yes') : t('common.no') },
                                        ].map(({ label, value }) => (
                                            <div key={label}>
                                                <dt className="text-xs font-medium text-(--app-muted-foreground)">{label}</dt>
                                                <dd className="mt-0.5 text-sm text-(--app-foreground)">{value}</dd>
                                            </div>
                                        ))}
                                        <div>
                                            <dt className="text-xs font-medium text-(--app-muted-foreground)">{t('common.effectiveFrom')}</dt>
                                            <dd className="mt-0.5 text-sm text-(--app-foreground)">
                                                {viewingAssignment.effective_from
                                                    ? <LocalizedDateDisplay value={viewingAssignment.effective_from} />
                                                    : '—'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-(--app-muted-foreground)">{t('common.effectiveTo')}</dt>
                                            <dd className="mt-0.5 text-sm text-(--app-foreground)">
                                                {viewingAssignment.effective_to
                                                    ? <LocalizedDateDisplay value={viewingAssignment.effective_to} />
                                                    : '—'}
                                            </dd>
                                        </div>
                                    </dl>
                                    <div className="flex justify-end">
                                        <button type="button" onClick={() => setViewingAssignment(null)} className={buttonClassName({ variant: 'outline' })}>
                                            {t('common.close')}
                                        </button>
                                    </div>
                                </div>
                            )}
                        </Modal>

                        {/* ── Edit Modal ─────────────────────────────────────── */}
                        <Modal show={editingAssignment !== null} maxWidth="2xl" onClose={() => setEditingAssignment(null)}>
                            {editingAssignment && (
                                <form onSubmit={submitEdit} className="p-6 space-y-5">
                                    {Object.keys(providerErrors).length > 0 && <div role="alert" className="text-sm text-red-700 dark:text-red-300">{Object.values(providerErrors).join(' ')}</div>}
                                    <div className="border-b border-(--app-border) pb-3">
                                        <h3 className="text-lg font-semibold text-(--app-foreground)">{t('common.edit')} — {t('cafeteria.providerUser')}</h3>
                                    </div>
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        {/* Provider User */}
                                        <div>
                                            <label className={labelCls}>{t('cafeteria.providerUser')}</label>
                                            <select
                                                required
                                                className={inputCls}
                                                value={editForm.service_provider_user_id}
                                                onChange={e => setEditForm(f => ({ ...f, service_provider_user_id: e.target.value }))}
                                            >
                                                <option value="">{t('common.select')}</option>
                                                {userOptions.map(u => (
                                                    <option key={u.id} value={u.id}>{u.name} · {u.email ?? u.username ?? '—'}</option>
                                                ))}
                                            </select>
                                        </div>
                                        {/* Cafeteria Provider */}
                                        <div>
                                            <label className={labelCls}>{t('cafeteria.provider')}</label>
                                            <select
                                                required
                                                className={inputCls}
                                                value={editForm.cafeteria_provider_id}
                                                onChange={e => {
                                                    const provider = providerOptions.find(p => p.id === e.target.value);
                                                    setEditForm(f => ({
                                                        ...f,
                                                        cafeteria_provider_id: e.target.value,
                                                        cafeteria_provider_branch_id: '',
                                                        organization_id: provider?.organization_id ?? '',
                                                    }));
                                                }}
                                            >
                                                <option value="">{t('common.select')}</option>
                                                {providerOptions.map(p => (
                                                    <option key={p.id} value={p.id}>{p.name_en} · {p.code}</option>
                                                ))}
                                            </select>
                                        </div>
                                        {/* Branch */}
                                        <div>
                                            <label className={labelCls}>{t('cafeteria.branches')}</label>
                                            <select
                                                className={inputCls}
                                                value={editForm.cafeteria_provider_branch_id}
                                                onChange={e => setEditForm(f => ({ ...f, cafeteria_provider_branch_id: e.target.value }))}
                                            >
                                                <option value="">{t('common.select')}</option>
                                                {branchOptions
                                                    .filter(b => !editForm.cafeteria_provider_id || b.cafeteria_provider_id === editForm.cafeteria_provider_id)
                                                    .map(b => (
                                                        <option key={b.id} value={b.id}>{b.name_en} · {b.code}</option>
                                                    ))
                                                }
                                            </select>
                                        </div>
                                        {/* Provider Role */}
                                        <div>
                                            <label className={labelCls}>{t('cafeteria.providerRole')}</label>
                                            <input
                                                className={inputCls}
                                                value={editForm.provider_role}
                                                onChange={e => setEditForm(f => ({ ...f, provider_role: e.target.value }))}
                                            />
                                        </div>
                                        {/* Active */}
                                        <div className="flex items-end pb-1">
                                            <label className="flex cursor-pointer items-center gap-2 text-sm text-(--app-foreground)">
                                                <input
                                                    type="checkbox"
                                                    className="h-4 w-4 rounded-sm"
                                                    checked={editForm.is_active}
                                                    onChange={e => setEditForm(f => ({ ...f, is_active: e.target.checked }))}
                                                />
                                                {t('common.active')}
                                            </label>
                                        </div>
                                        {/* Effective From */}
                                        <div>
                                            <label className={labelCls}>{t('common.effectiveFrom')}</label>
                                            <input
                                                type="date"
                                                className={inputCls}
                                                value={editForm.effective_from}
                                                onChange={e => setEditForm(f => ({ ...f, effective_from: e.target.value }))}
                                            />
                                        </div>
                                        {/* Effective To */}
                                        <div>
                                            <label className={labelCls}>{t('common.effectiveTo')}</label>
                                            <input
                                                type="date"
                                                className={inputCls}
                                                value={editForm.effective_to}
                                                onChange={e => setEditForm(f => ({ ...f, effective_to: e.target.value }))}
                                            />
                                        </div>
                                    </div>
                                    <div className="flex justify-end gap-3 border-t border-(--app-border) pt-4">
                                        <button type="button" onClick={() => setEditingAssignment(null)} className={buttonClassName({ variant: 'outline' })}>
                                            {t('common.cancel')}
                                        </button>
                                        <button type="submit" className={buttonClassName({ variant: 'primary' })}>
                                            {t('common.save')}
                                        </button>
                                    </div>
                                </form>
                            )}
                        </Modal>

                        <div className={tableCls}>
                            {providerUsers.length === 0 ? <EmptyState title={t('common.noResults')} /> : (
                                <div className="overflow-x-auto">
                                    <TableTools id="cafeteria-settings-index-3"><table className={tableClassName}>
                                        <thead className={tableHeadClassName}>
                                            <tr>
                                                <th className={thCls}>{t('cafeteria.providerUser')}</th>
                                                <th className={thCls}>{t('cafeteria.provider')}</th>
                                                <th className={thCls}>{t('cafeteria.branches')}</th>
                                                <th className={thCls}>{t('common.organization')}</th>
                                                <th className={thCls}>{t('cafeteria.providerRole')}</th>
                                                <th className={thCls}>{t('common.effectiveFrom')}</th>
                                                <th className={thCls}>{t('common.effectiveTo')}</th>
                                                <th className={cx(tableHeaderCellClassName, 'text-center')}>{t('common.active')}</th>
                                                <th className={cx(tableHeaderCellClassName, 'text-left')} />
                                            </tr>
                                        </thead>
                                        <tbody className={tableBodyClassName}>
                                            {providerUsers.map(assignment => (
                                                <tr key={assignment.id} className={tableRowClassName}>
                                                    <td className={tableCellClassName}>
                                                        <div className="font-medium text-(--app-foreground)">{assignment.user.name}</div>
                                                        <div className="text-xs text-(--app-muted-foreground)">{assignment.user.email}</div>
                                                    </td>
                                                    <td className={tableCellClassName}>
                                                        <div className="font-medium text-(--app-foreground)">{localizedName(assignment.provider.name_en, assignment.provider.name_am, locale)}</div>
                                                        <div className="font-mono text-xs text-(--app-muted-foreground)">{assignment.provider.code}</div>
                                                    </td>
                                                    <td className={tableCellClassName}>
                                                        {assignment.branch ? (
                                                            <>
                                                                <div className="font-medium text-(--app-foreground)">{localizedName(assignment.branch.name_en, assignment.branch.name_am, locale)}</div>
                                                                <div className="font-mono text-xs text-(--app-muted-foreground)">{assignment.branch.code}</div>
                                                            </>
                                                        ) : (
                                                            <span className="text-xs text-(--app-muted-foreground)">—</span>
                                                        )}
                                                    </td>
                                                    <td className={tableCellClassName}>
                                                        {assignment.organization ? (
                                                            <>
                                                                <div className="font-medium text-(--app-foreground)">{localizedName(assignment.organization.name_en, assignment.organization.name_am, locale)}</div>
                                                                <div className="font-mono text-xs text-(--app-muted-foreground)">{assignment.organization.code}</div>
                                                            </>
                                                        ) : (
                                                            <span className="text-xs text-(--app-muted-foreground)">{t('common.allOrganizations')}</span>
                                                        )}
                                                    </td>
                                                    <td className={tdCls}>{assignment.provider_role ?? 'operator'}</td>
                                                    <td className={tdCls}>{assignment.effective_from ? <LocalizedDateDisplay value={assignment.effective_from} /> : '—'}</td>
                                                    <td className={tdCls}>{assignment.effective_to ? <LocalizedDateDisplay value={assignment.effective_to} /> : '—'}</td>
                                                    <td className={cx(tableCellClassName, 'text-center')}>
                                                        <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ${assignment.is_active ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-400' : 'bg-(--app-surface-muted) text-(--app-muted-foreground)'}`}>
                                                            {assignment.is_active ? t('common.yes') : t('common.no')}
                                                        </span>
                                                    </td>
                                                    <td className={cx(tableCellClassName, 'text-right')}>
                                                        <div className="flex items-center justify-end gap-2">
                                                            <button
                                                                type="button"
                                                                onClick={() => setViewingAssignment(assignment)}
                                                                className="rounded-sm px-2 py-1 text-xs font-medium text-(--app-muted-foreground) hover:bg-(--app-surface-muted) hover:text-(--app-foreground)"
                                                            >
                                                                {t('common.view')}
                                                            </button>
                                                            {can.manageProviderUsers && (
                                                                <>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => openEdit(assignment)}
                                                                        className="rounded-sm px-2 py-1 text-xs font-medium text-primary hover:bg-blue-50 hover:text-primary-hover dark:text-primary dark:hover:bg-blue-900/30 dark:hover:text-primary-hover"
                                                                    >
                                                                        {t('common.edit')}
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => updateProviderUser(assignment, !assignment.is_active)}
                                                                        className={`rounded-sm px-2 py-1 text-xs font-medium ${assignment.is_active ? 'text-amber-600 hover:bg-amber-50 dark:text-amber-400 dark:hover:bg-amber-900/30' : 'text-green-600 hover:bg-green-50 dark:text-green-400 dark:hover:bg-green-900/30'}`}
                                                                    >
                                                                        {assignment.is_active ? t('common.disabled') : t('common.enabled')}
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => deleteProviderUser(assignment)}
                                                                        className="rounded-sm px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50 hover:text-red-800 dark:text-red-400 dark:hover:bg-red-900/30 dark:hover:text-red-300"
                                                                    >
                                                                        {t('common.delete')}
                                                                    </button>
                                                                </>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table></TableTools>
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
