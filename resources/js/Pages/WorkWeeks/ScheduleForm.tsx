import SettingsShell from '@/Components/settings/SettingsShell';
import {
    WEEKDAYS, formatWorkMinutes, periodMinutes,
    type DayKind, type WorkPeriod, type WorkWeekDays, type WorkWeekHours, type WorkWeekScheduleSummary,
} from '@/Components/WorkWeeks/DayStrip';
import LocalizedTimePicker from '@/Components/Calendar/LocalizedTimePicker';
import { Link, useForm } from '@inertiajs/react';
import { FormEvent, ReactNode, useState } from 'react';
import { useLocale } from '@/hooks/useLocale';
import { FormLabel, buttonClassName, cx, inputClassName } from '@/Components/ui';

type SuggestedHours = { full?: WorkPeriod[]; friday?: WorkPeriod[]; half?: WorkPeriod[] };
type Props = {
    workWeekSchedule: (WorkWeekScheduleSummary & { is_active: boolean }) | null;
    workWeekDaysLocked: boolean;
    workWeekSuggestedHours: SuggestedHours;
};
type FormData = {
    code: string;
    name_en: string;
    name_am: string;
    days: WorkWeekDays;
    hours: WorkWeekHours | null;
    is_default: boolean;
    counts_statutory_deadlines: boolean;
    is_active: boolean;
};

const KINDS: DayKind[] = ['full', 'half', 'rest'];
const EMPTY_WEEK: WorkWeekDays = { 1: 'full', 2: 'full', 3: 'full', 4: 'full', 5: 'full', 6: 'rest', 7: 'rest' };
const FALLBACK_FULL: WorkPeriod[] = [['08:30', '12:30'], ['13:30', '17:30']];
const FALLBACK_HALF: WorkPeriod[] = [['08:30', '12:30']];

/** Add or edit one work week schedule: a name, what each weekday is, and the hours worked on it. */
export default function WorkWeekScheduleForm({ workWeekSchedule: schedule, workWeekDaysLocked: daysLocked, workWeekSuggestedHours: suggested }: Props) {
    const { t } = useLocale();
    const form = useForm<FormData>({
        code: schedule?.code ?? '',
        name_en: schedule?.name_en ?? '',
        name_am: schedule?.name_am ?? '',
        days: schedule?.days ?? EMPTY_WEEK,
        hours: schedule?.hours ?? null,
        is_default: schedule?.is_default ?? false,
        counts_statutory_deadlines: schedule?.counts_statutory_deadlines ?? false,
        is_active: schedule?.is_active ?? true,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const inputCls = cx(inputClassName, 'w-full');
    const title = schedule ? t('workWeeks.editSchedule') : t('workWeeks.addSchedule');
    // The hours on screen came from the starting values, not from what was saved.
    const [hoursAreSuggested, setHoursAreSuggested] = useState(false);
    const hours = form.data.hours;

    function suggestedFor(day: string, kind: DayKind): WorkPeriod[] {
        const copy = (periods: WorkPeriod[]) => periods.map(([from, to]) => [from, to] as WorkPeriod);
        if (kind === 'half') return copy(suggested.half ?? FALLBACK_HALF);
        return copy((day === '5' ? suggested.friday : undefined) ?? suggested.full ?? FALLBACK_FULL);
    }

    function setKind(day: string, kind: DayKind) {
        const days = { ...form.data.days, [day]: kind };
        if (hours === null) {
            form.setData('days', days);
            return;
        }
        const next = { ...hours };
        if (kind === 'rest') delete next[day];
        else next[day] = suggestedFor(day, kind);
        form.setData((data) => ({ ...data, days, hours: next }));
    }

    function enterHours() {
        const next: WorkWeekHours = {};
        WEEKDAYS.forEach((day) => {
            const kind = form.data.days[day] ?? 'rest';
            if (kind !== 'rest') next[day] = suggestedFor(day, kind);
        });
        form.setData('hours', next);
        setHoursAreSuggested(true);
    }

    function setPeriod(day: string, index: number, part: 0 | 1, value: string) {
        if (hours === null) return;
        const periods = (hours[day] ?? []).map((period) => [...period] as WorkPeriod);
        if (!periods[index]) return;
        periods[index][part] = value;
        form.setData('hours', { ...hours, [day]: periods });
    }

    function setAfternoon(day: string, on: boolean) {
        if (hours === null) return;
        const periods = hours[day] ?? [];
        const afternoon = suggestedFor(day, 'full')[1] ?? FALLBACK_FULL[1];
        form.setData('hours', { ...hours, [day]: on ? [periods[0] ?? FALLBACK_FULL[0], afternoon] : periods.slice(0, 1) });
    }

    const dayMinutes = (day: string) => (hours?.[day] ?? []).reduce((sum, period) => sum + periodMinutes(period), 0);
    const weekMinutes = WEEKDAYS.reduce((sum, day) => sum + ((form.data.days[day] ?? 'rest') === 'rest' ? 0 : dayMinutes(day)), 0);

    function submit(e: FormEvent) {
        e.preventDefault();
        if (schedule?.id) form.patch(route('work-weeks.schedules.update', schedule.id));
        else form.post(route('work-weeks.schedules.store'));
    }

    return (
        <SettingsShell active="work_weeks" title={title} backHref={route('work-weeks.index')} narrow>
            <form onSubmit={submit} className="overflow-hidden rounded-card border border-(--app-border) bg-(--app-surface)">
                <div className="grid gap-5 p-6 md:grid-cols-2">
                    <Field label={t('workWeeks.nameEn')} error={errors.name_en}><input className={inputCls} value={form.data.name_en} onChange={(e) => form.setData('name_en', e.target.value)} required maxLength={120} /></Field>
                    <Field label={t('workWeeks.nameAm')} error={errors.name_am}><input className={inputCls} value={form.data.name_am} onChange={(e) => form.setData('name_am', e.target.value)} maxLength={120} /></Field>
                    <Field label={t('workWeeks.code')} error={errors.code} help={t('workWeeks.codeHelp')}>
                        <input className={inputCls} value={form.data.code} onChange={(e) => form.setData('code', e.target.value.toLowerCase())} required maxLength={40} pattern="[a-z0-9_]+" />
                    </Field>
                </div>

                <fieldset className="border-t border-(--app-border) px-6 py-5">
                    <legend className="sr-only">{t('workWeeks.dayKindsTitle')}</legend>
                    <h2 className="text-base font-semibold text-(--app-foreground)">{t('workWeeks.dayKindsTitle')}</h2>
                    {daysLocked && <p className="mt-1 text-sm text-amber-700 dark:text-amber-300">{t('workWeeks.daysLocked')}</p>}
                    <div className="mt-4 divide-y divide-(--app-border) rounded-lg border border-(--app-border)">
                        {WEEKDAYS.map((day) => (
                            <div key={day} className="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5">
                                <span className="text-sm font-medium text-(--app-foreground)">{t(`workWeeks.weekdaysLong.${day}`)}</span>
                                <div className="flex gap-1" role="radiogroup" aria-label={t(`workWeeks.weekdaysLong.${day}`)}>
                                    {KINDS.map((kind) => {
                                        const on = form.data.days[day] === kind;
                                        return (
                                            <button
                                                key={kind}
                                                type="button"
                                                role="radio"
                                                aria-checked={on}
                                                disabled={daysLocked}
                                                onClick={() => setKind(day, kind)}
                                                className={cx(
                                                    'h-9 min-w-24 rounded-md px-3 text-sm font-medium disabled:cursor-not-allowed',
                                                    on ? 'bg-primary text-white' : 'border border-(--app-border-strong) text-(--app-muted-foreground) hover:bg-(--app-surface-muted)',
                                                    daysLocked && !on && 'opacity-50',
                                                )}
                                            >
                                                {t(`workWeeks.kinds.${kind}`)}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        ))}
                    </div>
                    {errors.days && <p className="mt-2 text-xs text-red-600">{errors.days}</p>}
                </fieldset>

                <fieldset className="border-t border-(--app-border) px-6 py-5">
                    <legend className="sr-only">{t('workWeeks.hoursTitle')}</legend>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="max-w-2xl">
                            <h2 className="text-base font-semibold text-(--app-foreground)">{t('workWeeks.hoursTitle')}</h2>
                            <p className="mt-1 text-sm text-(--app-muted-foreground)">{t('workWeeks.hoursHint')}</p>
                        </div>
                        {hours === null
                            ? <button type="button" onClick={enterHours} className={buttonClassName({ variant: 'secondary' })}>{t('workWeeks.enterHours')}</button>
                            : <button type="button" onClick={() => { form.setData('hours', null); setHoursAreSuggested(false); }} className={buttonClassName({ variant: 'secondary' })}>{t('workWeeks.clearHours')}</button>}
                    </div>

                    {hours === null ? (
                        <p className="mt-4 rounded-lg border border-dashed border-(--app-border-strong) px-4 py-3 text-sm text-(--app-muted-foreground)">{t('workWeeks.hoursNotSet')}</p>
                    ) : (
                        <>
                            {hoursAreSuggested && <p className="mt-3 text-sm text-amber-700 dark:text-amber-300">{t('workWeeks.hoursSuggested')}</p>}
                            <div className="mt-4 divide-y divide-(--app-border) rounded-lg border border-(--app-border)">
                                {WEEKDAYS.filter((day) => (form.data.days[day] ?? 'rest') !== 'rest').map((day) => {
                                    const kind = form.data.days[day];
                                    const periods = hours[day] ?? [];
                                    const error = errors[`hours.${day}`];
                                    return (
                                        <div key={day} className="px-4 py-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="text-sm font-medium text-(--app-foreground)">
                                                    {t(`workWeeks.weekdaysLong.${day}`)}
                                                    <span className="ml-2 text-xs font-normal text-(--app-muted-foreground)">{t(`workWeeks.kinds.${kind}`)}</span>
                                                </span>
                                                <span className="text-xs tabular-nums text-(--app-muted-foreground)">{t('workWeeks.dayTotal')}: {formatWorkMinutes(dayMinutes(day), t)}</span>
                                            </div>
                                            <div className="mt-2 flex flex-wrap items-end gap-x-8 gap-y-3">
                                                {periods.map((period, index) => (
                                                    <div key={index} className="flex flex-wrap items-end gap-3">
                                                        <span className="w-16 pb-1.5 text-xs font-medium text-(--app-muted-foreground)">
                                                            {periods.length === 1 && kind === 'full' ? t('workWeeks.wholeDay') : index === 0 ? t('workWeeks.morning') : t('workWeeks.afternoon')}
                                                        </span>
                                                        <label className="space-y-1">
                                                            <span className="block text-xs text-(--app-muted-foreground)">{t('workWeeks.startsAt')}</span>
                                                            <LocalizedTimePicker value={period[0]} onChange={(v) => setPeriod(day, index, 0, v)} />
                                                        </label>
                                                        <label className="space-y-1">
                                                            <span className="block text-xs text-(--app-muted-foreground)">{t('workWeeks.endsAt')}</span>
                                                            <LocalizedTimePicker value={period[1]} onChange={(v) => setPeriod(day, index, 1, v)} />
                                                        </label>
                                                    </div>
                                                ))}
                                                {kind === 'full' && (periods.length < 2
                                                    ? <button type="button" onClick={() => setAfternoon(day, true)} className="pb-1.5 text-sm font-medium text-primary hover:underline">{t('workWeeks.addAfternoon')}</button>
                                                    : <button type="button" onClick={() => setAfternoon(day, false)} className="pb-1.5 text-sm font-medium text-(--app-muted-foreground) hover:underline">{t('workWeeks.removeAfternoon')}</button>)}
                                            </div>
                                            {error && <p className="mt-2 text-xs text-red-600 dark:text-red-400">{error}</p>}
                                        </div>
                                    );
                                })}
                            </div>
                            <p className="mt-3 text-sm font-medium text-(--app-foreground)">{t('workWeeks.weekTotal')}: <span className="tabular-nums">{formatWorkMinutes(weekMinutes, t)}</span></p>
                        </>
                    )}
                    {errors.hours && <p className="mt-2 text-xs text-red-600 dark:text-red-400">{errors.hours}</p>}
                </fieldset>

                <div className="space-y-4 border-t border-(--app-border) px-6 py-5">
                    <Check label={t('workWeeks.isDefault')} help={t('workWeeks.isDefaultHelp')} checked={form.data.is_default} disabled={schedule?.is_default ?? false} onChange={(v) => form.setData('is_default', v)} error={errors.is_default} />
                    <Check label={t('workWeeks.countsStatutory')} help={t('workWeeks.countsStatutoryHelp')} checked={form.data.counts_statutory_deadlines} onChange={(v) => form.setData('counts_statutory_deadlines', v)} error={errors.counts_statutory_deadlines} />
                    <Check label={t('workWeeks.isActive')} help={t('workWeeks.isActiveHelp')} checked={form.data.is_active} disabled={form.data.is_default} onChange={(v) => form.setData('is_active', v)} error={errors.is_active} />
                </div>

                <div className="flex justify-end gap-3 border-t border-(--app-border) px-6 py-4">
                    <Link href={route('work-weeks.index')} className={buttonClassName({ variant: 'secondary' })}>{t('common.cancel')}</Link>
                    <button type="submit" disabled={form.processing} className={buttonClassName({ variant: 'primary' })}>{t('common.save')}</button>
                </div>
            </form>
        </SettingsShell>
    );
}

function Field({ children, error, help, label }: { children: ReactNode; error?: string; help?: string; label: string }) {
    return (
        <div className="space-y-1.5">
            <FormLabel>{label}</FormLabel>
            {children}
            {help && <p className="text-xs text-(--app-muted-foreground)">{help}</p>}
            {error && <p className="text-xs text-red-600 dark:text-red-400">{error}</p>}
        </div>
    );
}

function Check({ label, help, checked, disabled, onChange, error }: { label: string; help: string; checked: boolean; disabled?: boolean; onChange: (v: boolean) => void; error?: string }) {
    return (
        <label className="flex cursor-pointer items-start gap-3">
            <input type="checkbox" className="mt-0.5 h-5 w-5 rounded-sm border-(--app-border-strong)" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
            <span>
                <span className="block text-sm font-medium text-(--app-foreground)">{label}</span>
                <span className="block text-xs text-(--app-muted-foreground)">{help}</span>
                {error && <span className="block text-xs text-red-600">{error}</span>}
            </span>
        </label>
    );
}
