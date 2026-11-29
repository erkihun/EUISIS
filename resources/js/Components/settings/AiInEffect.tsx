import { useMemo, useState } from 'react';
import axios from 'axios';
import SettingsCard from '@/Components/settings/SettingsCard';
import { optionLabel } from '@/Components/settings/optionLabels';
import { useLocale } from '@/hooks/useLocale';
import { Alert, Button, SearchInput, StatusBadge, cx } from '@euisis/ui';

type Source = 'settings' | 'environment' | 'default' | 'missing' | 'not_needed';

export type AiInEffectData = {
    provider: string;
    endpoint: string | null;
    endpoint_source: Source;
    key_source: Source;
    model: string | null;
    model_source: Source;
    missing: string[];
    providers: Record<string, { default_base_url: string | null; base_hint: string | null; key_required: boolean; base_required: boolean }>;
};

/**
 * The AI connection as the gateway really sees it after the last save: the
 * provider, the endpoint, whether a key is set (never the key) and the model,
 * each with where it came from. "Load models" asks the saved provider for its
 * current model list, so model names never go stale in the code; picking one
 * fills the Model field.
 */
export default function AiInEffect({ data, selectedProvider, dirty, disabled, onPickModel }: {
    data: AiInEffectData;
    /** The provider chosen in the form, which may not be saved yet. */
    selectedProvider: string;
    dirty: boolean;
    disabled: boolean;
    onPickModel: (model: string) => void;
}) {
    const { t, locale } = useLocale();
    const [models, setModels] = useState<string[] | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [query, setQuery] = useState('');

    const saved = data.provider;
    const changed = selectedProvider !== saved;
    const preview = data.providers[selectedProvider];
    const ready = saved !== 'none' && data.missing.length === 0;
    const providerName = (key: string) => optionLabel('ai_provider', key, t, locale);
    const source = (value: Source) => t(`settings.aiInEffect.sources.${value}`);

    const load = async () => {
        setLoading(true);
        setError(null);
        try {
            const { data: result } = await axios.get<{ ok: boolean; models: string[]; error: string | null }>(route('system-settings.ai-models'));
            if (result.ok) {
                setModels(result.models);
            } else {
                setModels(null);
                setError(result.error === 'not_configured' ? t('settings.aiInEffect.loadNeedsKey') : (result.error ?? t('settings.aiInEffect.loadFailed')));
            }
        } catch {
            setError(t('settings.aiInEffect.loadFailed'));
        } finally {
            setLoading(false);
        }
    };

    const shown = useMemo(() => {
        const needle = query.trim().toLowerCase();
        return (models ?? []).filter((id) => !needle || id.toLowerCase().includes(needle));
    }, [models, query]);

    const rows: Array<{ key: string; display: string; source?: Source; mono?: boolean }> = [
        { key: 'provider', display: providerName(saved) },
        { key: 'endpoint', display: data.endpoint ?? '—', source: data.endpoint_source, mono: true },
        { key: 'key', display: t(`settings.aiInEffect.keyStates.${data.key_source}`), source: data.key_source === 'settings' || data.key_source === 'environment' ? data.key_source : undefined },
        { key: 'model', display: data.model ?? '—', source: data.model_source, mono: true },
    ];

    return (
        <SettingsCard title={t('settings.aiInEffect.title')} description={t('settings.aiInEffect.help')}>
            <div className="space-y-4 px-5 py-4">
                {changed && preview && (
                    <Alert tone="info" title={t('settings.aiInEffect.newProvider').replace(':provider', providerName(selectedProvider))}>
                        <ul className="list-disc space-y-0.5 ps-5">
                            <li>{preview.key_required ? t('settings.aiInEffect.needsKey') : t('settings.aiInEffect.noKeyNeeded')}</li>
                            <li>
                                {preview.base_required
                                    ? t('settings.aiInEffect.needsEndpoint').replace(':example', preview.base_hint ?? 'https://…')
                                    : t('settings.aiInEffect.defaultEndpoint').replace(':url', preview.default_base_url ?? '')}
                            </li>
                            <li>{t('settings.aiInEffect.thenLoad')}</li>
                        </ul>
                    </Alert>
                )}
                {!changed && saved === 'none' && <Alert tone="neutral">{t('settings.aiInEffect.none')}</Alert>}

                {saved !== 'none' && (
                    <>
                        <div className="flex flex-wrap items-center gap-2">
                            <StatusBadge tone={ready ? 'success' : 'warning'}>{ready ? t('settings.aiInEffect.ready') : t('settings.aiInEffect.incomplete')}</StatusBadge>
                            {!ready && (
                                <span className="text-sm text-(--app-muted-foreground)">
                                    {t('settings.aiInEffect.missing')}: {data.missing.map((m) => t(`settings.aiInEffect.missingItems.${m}`)).join(', ')}
                                </span>
                            )}
                        </div>
                        <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                            {rows.map((row) => (
                                <div key={row.key} className="flex min-w-0 items-start justify-between gap-3">
                                    <dt className="shrink-0 text-sm text-(--app-muted-foreground)">{t(`settings.aiInEffect.fields.${row.key}`)}</dt>
                                    <dd className="flex min-w-0 flex-wrap items-center justify-end gap-2 text-end text-sm">
                                        <span className={cx('min-w-0 break-all font-medium text-(--app-foreground)', row.mono && 'font-mono text-xs')}>{row.display}</span>
                                        {row.source && row.source !== 'missing' && <StatusBadge tone={row.source === 'settings' ? 'info' : 'neutral'}>{source(row.source)}</StatusBadge>}
                                    </dd>
                                </div>
                            ))}
                        </dl>

                        <div className="space-y-3 border-t border-(--app-border) pt-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-sm text-(--app-muted-foreground)">{dirty || changed ? t('settings.aiInEffect.saveFirst') : t('settings.aiInEffect.loadHelp')}</p>
                                <Button type="button" variant="outline" size="sm" onClick={() => void load()} loading={loading} disabled={disabled || dirty || changed || loading}>
                                    {models === null ? t('settings.aiInEffect.load') : t('settings.aiInEffect.reload')}
                                </Button>
                            </div>
                            {error && <Alert tone="danger">{error}</Alert>}
                            {models !== null && (
                                models.length === 0 ? (
                                    <p className="text-sm text-(--app-muted-foreground)">{t('settings.aiInEffect.noModels')}</p>
                                ) : (
                                    <div className="space-y-2">
                                        {models.length > 8 && <SearchInput value={query} onChange={setQuery} onClear={() => setQuery('')} placeholder={t('settings.aiInEffect.search')} label={t('settings.aiInEffect.search')} />}
                                        <p className="text-xs text-(--app-muted-foreground)" aria-live="polite">{t('settings.aiInEffect.count').replace(':count', String(models.length))}</p>
                                        <ul className="flex max-h-56 flex-wrap gap-1.5 overflow-y-auto">
                                            {shown.map((id) => {
                                                const current = id === data.model;
                                                return (
                                                    <li key={id}>
                                                        <button
                                                            type="button"
                                                            disabled={disabled}
                                                            onClick={() => onPickModel(id)}
                                                            aria-pressed={current}
                                                            className={cx(
                                                                'rounded-control border px-2.5 py-1 font-mono text-xs transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:opacity-50',
                                                                current ? 'border-primary bg-primary/10 text-(--app-foreground)' : 'border-(--app-border) text-(--app-muted-foreground) hover:border-(--app-border-strong) hover:text-(--app-foreground)',
                                                            )}
                                                        >
                                                            {id}
                                                        </button>
                                                    </li>
                                                );
                                            })}
                                        </ul>
                                        <p className="text-xs text-(--app-muted-foreground)">{t('settings.aiInEffect.pickHelp')}</p>
                                    </div>
                                )
                            )}
                        </div>
                    </>
                )}
            </div>
        </SettingsCard>
    );
}
