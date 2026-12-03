import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import { Alert, Button, Card, FormField, Input } from '@euisis/ui';
import { Head, Link, useForm } from '@inertiajs/react';
import { useLocale } from '@/hooks/useLocale';
import type { FormEvent } from 'react';
import type { SubmissionRequirements } from '@/types/publicSubmissions';

type Settings = {
    enabled: boolean;
    suggestion_allow_attachments: boolean;
    complaint_allow_attachments: boolean;
    feedback_enabled: boolean;
    suggestion_enabled: boolean;
    complaint_enabled: boolean;
    acknowledgement_enabled: boolean;
    rate_limit_per_source: number;
    rate_limit_per_ip: number;
} & Record<RuleKey | AppealKey, number | null>;

/** ADR 0035: the complaint appeal periods; empty assumes none. */
const APPEAL_KEYS = ['complaint_appeal_days', 'complaint_appeal_response_days'] as const;
type AppealKey = (typeof APPEAL_KEYS)[number];

/** Executive Situation Room rules: empty keeps a rule off, so nothing is called overdue or rising on an invented number. */
const RULES = [
    { key: 'sla_days_feedback', min: 1, max: 365, module: 'feedback' },
    { key: 'sla_days_suggestion', min: 1, max: 365, module: 'suggestion' },
    { key: 'sla_days_complaint', min: 1, max: 365, module: 'complaint' },
    { key: 'spike_threshold_percent', min: 1, max: 1000, module: 'feedback' },
    { key: 'spike_minimum_count', min: 1, max: 10000, module: 'feedback' },
    { key: 'repeat_threshold_count', min: 2, max: 10000, module: 'feedback' },
] as const;

/** Owner rule: feedback, Tip-offs and complaints are separate modules, each with its own settings page. */
type Module = 'feedback' | 'suggestion' | 'complaint';
type RuleKey = (typeof RULES)[number]['key'];

type Props = { feedbackSettings: Settings; identityPolicy: SubmissionRequirements[]; module?: Module; routeBase?: string; canManageRouting?: boolean };

/** The set-up pages a Tip-off's or a complaint's handling depends on; service feedback has none. */
const CASE_ROUTES = { suggestion: 'tip-offs', complaint: 'public-complaints' } as const;

const TYPE_LABEL = { feedback: 'adminTypeFeedback', suggestion: 'adminTypeSuggestion', complaint: 'adminTypeComplaint' } as const;

const SWITCHES: Array<{ key: keyof Pick<Settings, 'enabled' | 'feedback_enabled' | 'suggestion_enabled' | 'complaint_enabled' | 'suggestion_allow_attachments' | 'complaint_allow_attachments'>; label: string; hint: string; module: Module }> = [
    { key: 'enabled', label: 'settingEnabled', hint: 'settingEnabledHint', module: 'feedback' },
    { key: 'feedback_enabled', label: 'settingFeedbackEnabled', hint: 'settingTypeHint', module: 'feedback' },
    { key: 'suggestion_enabled', label: 'settingSuggestionEnabled', hint: 'settingTypeHint', module: 'suggestion' },
    { key: 'complaint_enabled', label: 'settingComplaintEnabled', hint: 'settingTypeHint', module: 'complaint' },
    { key: 'suggestion_allow_attachments', label: 'settingSuggestionEvidence', hint: 'settingSuggestionEvidenceHint', module: 'suggestion' },
    { key: 'complaint_allow_attachments', label: 'settingComplaintEvidence', hint: 'settingComplaintEvidenceHint', module: 'complaint' },
];

/**
 * The city-wide public feedback policy (brief §93). One editor for one
 * value: the group is kept out of the general System Settings page.
 */
export default function PublicFeedbackSettings({ feedbackSettings, identityPolicy, module = 'feedback', routeBase = 'service-feedback.settings', canManageRouting = false }: Props) {
    const { t } = useLocale();
    const form = useForm<Settings>({ ...feedbackSettings });
    const switches = SWITCHES.filter((item) => item.module === module);
    const rules = RULES.filter((rule) => rule.module === module);
    const title = t(`serviceFeedback.settingsTitles.${module}`);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.put(route(`${routeBase}.update`), { preserveScroll: true });
    }

    const errors = form.errors as Record<string, string | undefined>;

    return (
        <AuthenticatedLayout contentWidth="form" header={<PageHeader title={title} description={t(`serviceFeedback.settingsIntros.${module}`)} />}>
            <Head title={title} />

            <form onSubmit={submit} className="space-y-5">
                <Alert tone="info">{t('serviceFeedback.settingsCityWideNote')}</Alert>

                <Card className="space-y-5 p-5">
                    <h2 className="font-semibold">{t('serviceFeedback.settingsAvailability')}</h2>
                    <ul className="divide-y divide-(--app-border)">
                        {switches.map((item) => (
                            <li key={item.key} className="flex items-start justify-between gap-4 py-3">
                                <label htmlFor={`setting-${item.key}`} className="text-sm">
                                    <span className="block font-medium text-(--app-foreground)">{t(`serviceFeedback.${item.label}`)}</span>
                                    <span className="block text-(--app-muted-foreground)">{t(`serviceFeedback.${item.hint}`)}</span>
                                    {errors[item.key] && <span role="alert" className="block text-red-600">{errors[item.key]}</span>}
                                </label>
                                <input id={`setting-${item.key}`} type="checkbox" role="switch" aria-checked={form.data[item.key]} checked={form.data[item.key]} onChange={(e) => form.setData(item.key, e.target.checked)} className="mt-1 h-5 w-5 shrink-0 rounded-sm border-(--app-border-strong)" />
                            </li>
                        ))}
                    </ul>
                </Card>

                <Card className="space-y-4 p-5">
                    <h2 className="font-semibold">{t('serviceFeedback.settingsIdentity')}</h2>
                    {/* Fixed business policy (PublicSubmissionPolicy), shown so administrators know what the public is asked. */}
                    <p className="text-sm text-(--app-muted-foreground)">{t('serviceFeedback.settingIdentityMatrixHint')}</p>
                    <ul className="divide-y divide-(--app-border) rounded-lg border border-(--app-border)">
                        {identityPolicy.map((policy) => (
                            <li key={policy.type} className="flex items-start justify-between gap-4 px-4 py-3 text-sm">
                                <span className="font-medium text-(--app-foreground)">{t(`serviceFeedback.${TYPE_LABEL[policy.type]}`)}</span>
                                <span className="text-right text-(--app-muted-foreground)">
                                    {t(policy.anonymous_allowed ? 'serviceFeedback.identityRuleOptional' : 'serviceFeedback.identityRuleRequired')}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <p className="text-sm text-(--app-muted-foreground)">{t('serviceFeedback.settingIdentityPrivacyNote')}</p>
                    {module === 'feedback' && <label htmlFor="setting-acknowledgement" className="flex items-start justify-between gap-4 border-t border-(--app-border) pt-4 text-sm">
                        <span>
                            <span className="block font-medium text-(--app-foreground)">{t('serviceFeedback.settingAcknowledgement')}</span>
                            <span className="block text-(--app-muted-foreground)">{t('serviceFeedback.settingAcknowledgementHint')}</span>
                            {errors.acknowledgement_enabled && <span role="alert" className="block text-red-600">{errors.acknowledgement_enabled}</span>}
                        </span>
                        <input id="setting-acknowledgement" type="checkbox" role="switch" aria-checked={form.data.acknowledgement_enabled} checked={form.data.acknowledgement_enabled} onChange={(e) => form.setData('acknowledgement_enabled', e.target.checked)} className="mt-1 h-5 w-5 shrink-0 rounded-sm border-(--app-border-strong)" />
                    </label>}
                </Card>

                {module === 'feedback' && <Card className="space-y-4 p-5">
                    <h2 className="font-semibold">{t('serviceFeedback.settingsAbuse')}</h2>
                    <p className="text-sm text-(--app-muted-foreground)">{t('serviceFeedback.settingsAbuseHint')}</p>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="setting-rate-source" label={t('serviceFeedback.settingRatePerSource')} error={errors.rate_limit_per_source} required>
                            {({ id, describedBy, invalid }) => <Input id={id} type="number" min={1} max={100} aria-describedby={describedBy} aria-invalid={invalid} value={form.data.rate_limit_per_source} onChange={(e) => form.setData('rate_limit_per_source', Number(e.target.value))} />}
                        </FormField>
                        <FormField id="setting-rate-ip" label={t('serviceFeedback.settingRatePerIp')} error={errors.rate_limit_per_ip} required>
                            {({ id, describedBy, invalid }) => <Input id={id} type="number" min={1} max={500} aria-describedby={describedBy} aria-invalid={invalid} value={form.data.rate_limit_per_ip} onChange={(e) => form.setData('rate_limit_per_ip', Number(e.target.value))} />}
                        </FormField>
                    </div>
                </Card>}

                <Card className="space-y-4 p-5">
                    <h2 className="font-semibold">{t(module === 'feedback' ? 'situationRoom.rulesTitle' : 'serviceFeedback.settingsResponseTime')}</h2>
                    <p className="text-sm text-(--app-muted-foreground)">{t(module === 'feedback' ? 'situationRoom.rulesIntro' : `serviceFeedback.settingsResponseTimeIntros.${module}`)}</p>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {rules.map((rule) => (
                            <FormField key={rule.key} id={`setting-${rule.key}`} label={t(`situationRoom.rule_${rule.key}`)} description={t('situationRoom.ruleOffHint')} error={errors[rule.key]}>
                                {({ id, describedBy, invalid }) => <Input id={id} type="number" min={rule.min} max={rule.max} inputMode="numeric" aria-describedby={describedBy} aria-invalid={invalid} value={form.data[rule.key] ?? ''} onChange={(e) => form.setData(rule.key, e.target.value === '' ? null : Number(e.target.value))} />}
                            </FormField>
                        ))}
                    </div>
                </Card>

                {module !== 'feedback' && canManageRouting && <Card className="space-y-3 p-5">
                    <h2 className="font-semibold">{t('serviceFeedback.settingsRelated')}</h2>
                    <p className="text-sm text-(--app-muted-foreground)">{t(`serviceFeedback.settingsRelatedIntros.${module}`)}</p>
                    <ul className="divide-y divide-(--app-border) rounded-lg border border-(--app-border) text-sm">
                        {(['units', 'routing-rules'] as const).map((page) => (
                            <li key={page}>
                                <Link href={route(`${CASE_ROUTES[module]}.${page}.index`)} className="flex items-start justify-between gap-4 px-4 py-3 hover:bg-(--app-surface-muted)">
                                    <span>
                                        <span className="block font-medium text-primary">{t(`serviceFeedback.settingsRelatedPages.${page}.${module}`)}</span>
                                        <span className="block text-(--app-muted-foreground)">{t(`serviceFeedback.settingsRelatedPages.${page}.hint`)}</span>
                                    </span>
                                    <span aria-hidden="true" className="text-(--app-muted-foreground)">→</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Card>}

                {module === 'complaint' && <Card className="space-y-4 p-5">
                    <h2 className="font-semibold">{t('serviceFeedback.hearing.settingsTitle')}</h2>
                    <p className="text-sm text-(--app-muted-foreground)">{t('serviceFeedback.hearing.settingsIntro')}</p>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {APPEAL_KEYS.map((key) => (
                            <FormField key={key} id={`setting-${key}`} label={t(`serviceFeedback.hearing.setting_${key}`)} description={t('serviceFeedback.hearing.settingOffHint')} error={errors[key]}>
                                {({ id, describedBy, invalid }) => <Input id={id} type="number" min={1} max={365} inputMode="numeric" aria-describedby={describedBy} aria-invalid={invalid} value={form.data[key] ?? ''} onChange={(e) => form.setData(key, e.target.value === '' ? null : Number(e.target.value))} />}
                            </FormField>
                        ))}
                    </div>
                </Card>}

                <Card className="space-y-2 p-5 text-sm text-(--app-muted-foreground)">
                    <h2 className="font-semibold text-(--app-foreground)">{t('serviceFeedback.settingsNotDecided')}</h2>
                    <p>{t('serviceFeedback.settingsNotDecidedHint')}</p>
                </Card>

                <div className="flex justify-end">
                    <Button type="submit" variant="primary" loading={form.processing}>{t('common.save')}</Button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
