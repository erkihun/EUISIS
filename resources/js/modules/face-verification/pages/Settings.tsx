import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, Field, Notice, cardCls, inputCls, mutedCls, primaryBtn, sectionTitleCls, useFace } from '@/modules/face-verification/lib';
import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    faceSettings: { enabled: boolean; match_threshold: number; max_failures: number; lockout_minutes: number; attempt_retention_days: number; updated_at: string | null };
    faceLimits: { min_threshold: number; max_threshold: number };
    faceDeployment: { template_key: boolean; engine_key: boolean; enrolled: number };
}

/** The city-wide face verification rules (ADR 0063 §7), for unrestricted administrators. */
export default function Settings({ faceSettings, faceLimits, faceDeployment }: Props): JSX.Element {
    const { ft, dateTime } = useFace();
    const form = useForm({
        enabled: faceSettings.enabled,
        match_threshold: String(faceSettings.match_threshold),
        max_failures: String(faceSettings.max_failures),
        lockout_minutes: String(faceSettings.lockout_minutes),
        attempt_retention_days: String(faceSettings.attempt_retention_days),
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('face-verification.settings.update'), { preserveScroll: true });
    };
    const status = (ok: boolean) => <span className={ok ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'}>{ok ? ft('settings.present') : ft('settings.missing')}</span>;

    return (
        <AuthenticatedLayout header={<PageHeader title={ft('settings.title')} description={ft('settings.description')} />}>
            <Head title={ft('settings.title')} />
            <div className="grid items-start gap-4 pb-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <form onSubmit={submit} className={cx(cardCls, 'space-y-5')} noValidate>
                    <ActionErrors except={['match_threshold', 'max_failures', 'lockout_minutes', 'attempt_retention_days']} />
                    <label className="flex items-start gap-3">
                        <input type="checkbox" className="mt-1" checked={form.data.enabled} onChange={(e) => form.setData('enabled', e.target.checked)} />
                        <span>
                            <span className="block font-medium">{ft('settings.enabled')}</span>
                            <span className={cx(mutedCls, 'block')}>{ft('settings.enabledHelp')}</span>
                        </span>
                    </label>
                    <div className="grid gap-4 lg:grid-cols-2 2xl:grid-cols-4">
                        <Field label={ft('settings.threshold')} htmlFor="face-threshold" error={form.errors.match_threshold}
                            help={ft('settings.thresholdHelp', { min: faceLimits.min_threshold.toFixed(2), max: faceLimits.max_threshold.toFixed(2) })}>
                            <input id="face-threshold" type="number" step="0.01" min={faceLimits.min_threshold} max={faceLimits.max_threshold} className={inputCls}
                                value={form.data.match_threshold} onChange={(e) => form.setData('match_threshold', e.target.value)} />
                        </Field>
                        <Field label={ft('settings.maxFailures')} htmlFor="face-max-failures" error={form.errors.max_failures} help={ft('settings.lockoutHelp')}>
                            <input id="face-max-failures" type="number" min={3} max={20} className={inputCls} value={form.data.max_failures} onChange={(e) => form.setData('max_failures', e.target.value)} />
                        </Field>
                        <Field label={ft('settings.lockoutMinutes')} htmlFor="face-lockout" error={form.errors.lockout_minutes}>
                            <input id="face-lockout" type="number" min={5} max={1440} className={inputCls} value={form.data.lockout_minutes} onChange={(e) => form.setData('lockout_minutes', e.target.value)} />
                        </Field>
                        <Field label={ft('settings.retentionDays')} htmlFor="face-retention" error={form.errors.attempt_retention_days}>
                            <input id="face-retention" type="number" min={30} max={730} className={inputCls} value={form.data.attempt_retention_days} onChange={(e) => form.setData('attempt_retention_days', e.target.value)} />
                        </Field>
                    </div>
                    <div className="flex items-center justify-between gap-3">
                        <p className={cx(mutedCls, 'text-xs')}>{faceSettings.updated_at ? dateTime(faceSettings.updated_at) : ''}</p>
                        <button type="submit" className={primaryBtn} disabled={form.processing}>{ft('common.save')}</button>
                    </div>
                </form>

                <section className={cx(cardCls, 'space-y-3')} aria-labelledby="face-deployment-title">
                    <h2 id="face-deployment-title" className={sectionTitleCls}>{ft('settings.deploymentTitle')}</h2>
                    <dl className="space-y-2 text-sm">
                        <div className="flex justify-between gap-3"><dt>{ft('settings.templateKey')}</dt><dd>{status(faceDeployment.template_key)}</dd></div>
                        <div className="flex justify-between gap-3"><dt>{ft('settings.engineKey')}</dt><dd>{status(faceDeployment.engine_key)}</dd></div>
                    </dl>
                    <p className={mutedCls}>{ft('settings.enrolledCount', { count: faceDeployment.enrolled })}</p>
                    {(!faceDeployment.template_key || !faceDeployment.engine_key) && <Notice tone="warning">{ft('reason.not_configured')}</Notice>}
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
