import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, Field, FieldError, Notice, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useAttendance } from '@/modules/attendance/lib';
import type { AttendanceRules, CheckInPattern, CorrectionRoute } from '@/modules/attendance/pages/Settings';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    /** Null for the city-wide setting. */
    attendanceInstitution: { id: string; name_en: string | null; name_am: string | null; own: boolean } | null;
    attendanceRules: AttendanceRules;
    attendanceLimits: { max_grace: number; max_duplicate: number; max_window: number };
}

const PATTERNS: CheckInPattern[] = ['in_only', 'in_out', 'four'];
const ROUTES: CorrectionRoute[] = ['supervisor', 'hr'];
const FIELDS = ['enabled', 'starts_on', 'check_in_pattern', 'late_grace_minutes', 'early_grace_minutes', 'duplicate_window_minutes', 'correction_window_days', 'correction_route', 'reason'];

/** The city-wide attendance setting, or one institution's own settings. Working hours stay on the work week (ADR 0046, 0048). */
export default function SettingsForm({ attendanceInstitution: institution, attendanceRules: rules, attendanceLimits: limits }: Props): JSX.Element {
    const { at, name } = useAttendance();
    const form = useForm({
        enabled: rules.enabled,
        starts_on: rules.starts_on ?? '',
        check_in_pattern: rules.check_in_pattern,
        late_grace_minutes: rules.late_grace_minutes,
        early_grace_minutes: rules.early_grace_minutes,
        duplicate_window_minutes: rules.duplicate_window_minutes,
        correction_window_days: rules.correction_window_days,
        correction_route: rules.correction_route,
        reason: institution?.own ? (rules.reason ?? '') : '',
    });
    const title = institution ? at('settingsForm.title', { name: name(institution) }) : at('settingsForm.cityTitle');
    const description = institution ? at('settingsForm.description') : at('settingsForm.cityDescription');
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(({ reason, ...data }) => ({
            ...data,
            starts_on: data.starts_on === '' ? null : data.starts_on,
            ...(institution ? { reason } : {}),
        }));
        form.put(institution ? route('attendance.settings.update', institution.id) : route('attendance.settings.city.update'));
    };
    const number = (value: string): number => (value === '' ? 0 : Math.max(0, Math.trunc(Number(value))));

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={description} />}>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-4 pb-4" noValidate>
                <ActionErrors except={FIELDS} />
                {institution && !institution.own && <Notice>{at('settingsForm.firstOwn')}</Notice>}

                <div className="grid items-start gap-4 lg:grid-cols-2 2xl:grid-cols-3">

                <section className={cx(cardCls, 'space-y-4')} aria-labelledby="attendance-when">
                    <h2 id="attendance-when" className={sectionTitleCls}>{at('settingsForm.sectionWhen')}</h2>
                    <div>
                        <label className="inline-flex items-center gap-2 text-sm font-medium text-(--app-foreground)">
                            <input type="checkbox" className="rounded border-(--app-border)" checked={form.data.enabled} onChange={(e) => form.setData('enabled', e.target.checked)} />
                            {at('settingsForm.enabled')}
                        </label>
                        <p className={cx(mutedCls, 'mt-1 text-xs')}>{at('settingsForm.enabledHelp')}</p>
                        <FieldError message={form.errors.enabled} />
                    </div>
                    <Field label={at('settingsForm.startsOn')} htmlFor="attendance-starts-on" help={at('settingsForm.startsOnHelp')} error={form.errors.starts_on}>
                        <LocalizedDatePicker id="attendance-starts-on" value={form.data.starts_on} required={form.data.enabled} onChange={(value) => form.setData('starts_on', value)} />
                    </Field>
                </section>

                <section className={cx(cardCls, 'space-y-4')} aria-labelledby="attendance-how">
                    <h2 id="attendance-how" className={sectionTitleCls}>{at('settingsForm.sectionHow')}</h2>
                    <fieldset>
                        <legend className="mb-2 text-sm font-medium text-(--app-foreground)">{at('settingsForm.pattern')}</legend>
                        <div className="space-y-2">
                            {PATTERNS.map((pattern) => (
                                <label key={pattern} className="flex items-start gap-2 text-sm text-(--app-foreground)">
                                    <input type="radio" name="check_in_pattern" className="mt-1" value={pattern} checked={form.data.check_in_pattern === pattern} onChange={() => form.setData('check_in_pattern', pattern)} />
                                    <span>
                                        <span className="font-medium">{at(`pattern.${pattern}`)}</span>
                                        <span className={cx(mutedCls, 'block text-xs')}>{at(`patternHelp.${pattern}`)}</span>
                                    </span>
                                </label>
                            ))}
                        </div>
                        <FieldError message={form.errors.check_in_pattern} />
                    </fieldset>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                        <Field label={at('settingsForm.lateGrace')} htmlFor="attendance-late-grace" help={at('settingsForm.lateGraceHelp', { max: limits.max_grace })} error={form.errors.late_grace_minutes}>
                            <input id="attendance-late-grace" type="number" min={0} max={limits.max_grace} className={inputCls} value={form.data.late_grace_minutes} onChange={(e) => form.setData('late_grace_minutes', number(e.target.value))} />
                        </Field>
                        <Field label={at('settingsForm.earlyGrace')} htmlFor="attendance-early-grace" help={at('settingsForm.earlyGraceHelp', { max: limits.max_grace })} error={form.errors.early_grace_minutes}>
                            <input id="attendance-early-grace" type="number" min={0} max={limits.max_grace} className={inputCls} value={form.data.early_grace_minutes} onChange={(e) => form.setData('early_grace_minutes', number(e.target.value))} />
                        </Field>
                    </div>
                    <Field label={at('settingsForm.duplicate')} htmlFor="attendance-duplicate" help={at('settingsForm.duplicateHelp', { max: limits.max_duplicate })} error={form.errors.duplicate_window_minutes}>
                        <input id="attendance-duplicate" type="number" min={1} max={limits.max_duplicate} className={inputCls} value={form.data.duplicate_window_minutes} onChange={(e) => form.setData('duplicate_window_minutes', number(e.target.value))} />
                    </Field>
                </section>

                <section className={cx(cardCls, 'space-y-4')} aria-labelledby="attendance-corrections">
                    <h2 id="attendance-corrections" className={sectionTitleCls}>{at('settingsForm.sectionCorrections')}</h2>
                    <Field label={at('settingsForm.window')} htmlFor="attendance-window" help={at('settingsForm.windowHelp', { max: limits.max_window })} error={form.errors.correction_window_days}>
                        <input id="attendance-window" type="number" min={0} max={limits.max_window} className={inputCls} value={form.data.correction_window_days} onChange={(e) => form.setData('correction_window_days', number(e.target.value))} />
                    </Field>
                    <fieldset>
                        <legend className="mb-2 text-sm font-medium text-(--app-foreground)">{at('settingsForm.route')}</legend>
                        <div className="space-y-2">
                            {ROUTES.map((value) => (
                                <label key={value} className="flex items-center gap-2 text-sm text-(--app-foreground)">
                                    <input type="radio" name="correction_route" value={value} checked={form.data.correction_route === value} onChange={() => form.setData('correction_route', value)} />
                                    {at(`settingsRoute.${value}`)}
                                </label>
                            ))}
                        </div>
                        <FieldError message={form.errors.correction_route} />
                    </fieldset>
                </section>
                </div>

                {institution && (
                    <section className={cx(cardCls, 'space-y-4')}>
                        <Field label={at('settingsForm.reason')} htmlFor="attendance-reason" help={at('settingsForm.reasonHelp')} error={form.errors.reason}>
                            <textarea id="attendance-reason" rows={3} maxLength={500} required className={textareaCls} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                        </Field>
                    </section>
                )}

                <div className="flex flex-wrap justify-end gap-2">
                    <Link href={route('attendance.settings')} className={secondaryBtn}>{at('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{at('common.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
