import SettingsCard from '@/Components/settings/SettingsCard';
import { useConfirm } from '@/hooks/useConfirm';
import { useLocale } from '@/hooks/useLocale';
import { Button, StatusBadge } from '@euisis/ui';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export type FaydaInEffectData = {
    enabled: boolean;
    callback_url: string;
    public_jwk: Record<string, string> | null;
    check: { check: string; ok: boolean; detail: string }[] | null;
};

/**
 * System Settings → Fayda (ADR 0058): what to register with the National ID
 * Program (return address and public key), the signing key, and the
 * connection check. The private key is never sent to the browser.
 */
export default function FaydaInEffect({ data, canManage, dirty }: { data: FaydaInEffectData; canManage: boolean; dirty: boolean }) {
    const { t } = useLocale();
    const { confirm } = useConfirm();
    const [busy, setBusy] = useState<'key' | 'check' | null>(null);
    const [copied, setCopied] = useState<string | null>(null);
    const jwk = data.public_jwk ? JSON.stringify(data.public_jwk, null, 2) : null;

    const copy = (id: string, text: string) => {
        void navigator.clipboard?.writeText(text).then(() => {
            setCopied(id);
            window.setTimeout(() => setCopied(null), 2000);
        });
    };

    const post = (name: 'key' | 'check') => {
        router.post(route(name === 'key' ? 'system-settings.fayda.key' : 'system-settings.fayda.check'), {}, {
            preserveScroll: true,
            onStart: () => setBusy(name),
            onFinish: () => setBusy(null),
        });
    };

    const makeKey = async () => {
        if (data.public_jwk) {
            const { confirmed } = await confirm({
                title: t('settings.faydaInEffect.replaceTitle'),
                description: t('settings.faydaInEffect.replaceDescription'),
                confirmLabel: t('settings.faydaInEffect.replaceKey'),
                variant: 'warning',
            });
            if (!confirmed) return;
        }
        post('key');
    };

    return (
        <>
            <SettingsCard
                title={t('settings.faydaInEffect.status')}
                actions={<StatusBadge tone={data.enabled ? 'success' : 'neutral'}>{data.enabled ? t('settings.faydaInEffect.badgeOn') : t('settings.faydaInEffect.badgeOff')}</StatusBadge>}
            >
                <p className="px-5 py-3 text-sm text-(--app-muted-foreground)">{data.enabled ? t('settings.faydaInEffect.on') : t('settings.faydaInEffect.off')}</p>
            </SettingsCard>

            <SettingsCard
                title={t('settings.faydaInEffect.register')}
                description={t('settings.faydaInEffect.registerHelp')}
                actions={canManage ? (
                    <Button variant="outline" size="sm" loading={busy === 'key'} disabled={busy !== null} onClick={() => void makeKey()}>
                        {data.public_jwk ? t('settings.faydaInEffect.replaceKey') : t('settings.faydaInEffect.createKey')}
                    </Button>
                ) : undefined}
            >
                <div className="space-y-1.5 px-5 py-3">
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-sm font-medium text-(--app-foreground)">{t('settings.faydaInEffect.callback')}</p>
                        <Button variant="ghost" size="sm" onClick={() => copy('callback', data.callback_url)}>
                            {copied === 'callback' ? t('settings.faydaInEffect.copied') : t('settings.faydaInEffect.copy')}
                        </Button>
                    </div>
                    <code className="block break-all rounded-control bg-(--app-surface-muted) px-3 py-2 text-xs">{data.callback_url}</code>
                </div>
                <div className="space-y-1.5 px-5 py-3">
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-sm font-medium text-(--app-foreground)">{t('settings.faydaInEffect.publicKey')}</p>
                        {jwk && (
                            <Button variant="ghost" size="sm" onClick={() => copy('jwk', jwk)}>
                                {copied === 'jwk' ? t('settings.faydaInEffect.copied') : t('settings.faydaInEffect.copy')}
                            </Button>
                        )}
                    </div>
                    {jwk ? (
                        <pre className="max-h-48 overflow-auto rounded-control bg-(--app-surface-muted) px-3 py-2 text-xs">{jwk}</pre>
                    ) : (
                        <p className="text-sm text-(--app-muted-foreground)">{t('settings.faydaInEffect.noKey')}</p>
                    )}
                </div>
            </SettingsCard>

            <SettingsCard
                title={t('settings.faydaInEffect.check')}
                description={dirty ? t('settings.saveBeforeTest') : t('settings.faydaInEffect.checkHelp')}
                actions={canManage ? (
                    <Button variant="outline" size="sm" loading={busy === 'check'} disabled={busy !== null || dirty} onClick={() => post('check')}>
                        {t('settings.faydaInEffect.check')}
                    </Button>
                ) : undefined}
            >
                {data.check && (
                    <ul className="px-5 py-3 text-sm" aria-label={t('settings.faydaInEffect.checkResults')}>
                        {data.check.map((row) => (
                            <li key={row.check} className="flex flex-wrap items-baseline gap-x-2 py-1">
                                <span aria-hidden="true" className={row.ok ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'}>{row.ok ? '✓' : '✗'}</span>
                                <span className="font-medium text-(--app-foreground)">{t(`settings.faydaInEffect.checks.${row.check}`)}</span>
                                {row.detail && <span className="min-w-0 break-all text-xs text-(--app-muted-foreground)">{row.detail}</span>}
                            </li>
                        ))}
                    </ul>
                )}
            </SettingsCard>
        </>
    );
}
