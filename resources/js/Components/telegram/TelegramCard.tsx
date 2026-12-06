import { useState } from 'react';
import { router } from '@inertiajs/react';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { SendIcon } from '@/Components/Icons';
import { Alert, Button, Card, buttonClassName } from '@/Components/ui';
import { useConfirm } from '@/hooks/useConfirm';
import { useLocale } from '@/hooks/useLocale';

export type TelegramState = {
    enabled: boolean;
    linked: boolean;
    username: string | null;
    name: string | null;
    linked_at: string | null;
    notices_enabled: boolean;
    pending: { url: string; expires_at: string } | null;
    code_minutes: number;
};

/**
 * Telegram notices for the signed-in person (ADR 0060): connect the account
 * to the bot, pause notices, or disconnect. Shown on Profile Settings and on
 * My Portal › Notifications. The server sends null while Telegram is off and
 * nothing is linked, so this renders nothing then.
 */
export default function TelegramCard({ telegram }: { telegram: TelegramState | null | undefined }) {
    const { t } = useLocale();
    const { confirm } = useConfirm();
    const [busy, setBusy] = useState(false);

    if (!telegram) {
        return null;
    }

    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const who = telegram.username ? `@${telegram.username}` : telegram.name;

    async function disconnect() {
        const { confirmed } = await confirm({
            title: t('profile.telegram.disconnectTitle'),
            description: t('profile.telegram.disconnectBody'),
            confirmLabel: t('profile.telegram.disconnect'),
            cancelLabel: t('common.cancel'),
            variant: 'warning',
        });
        if (confirmed) {
            router.delete(route('profile.telegram.destroy'), options);
        }
    }

    return (
        <Card className="p-0" aria-labelledby="telegram-card-title">
            <div className="flex flex-wrap items-start gap-3 border-b border-(--app-border) px-(--card-padding) py-4">
                <span aria-hidden="true" className="flex h-9 w-9 shrink-0 items-center justify-center rounded-control bg-primary/10 text-primary">
                    <SendIcon className="h-4.5 w-4.5" />
                </span>
                <div className="min-w-0 flex-1 basis-56">
                    <h2 id="telegram-card-title" className="text-section-title text-(--app-foreground)">{t('profile.telegram.title')}</h2>
                    <p className="mt-0.5 text-sm text-(--app-muted-foreground)">{t('profile.telegram.description')}</p>
                </div>
            </div>

            <div className="space-y-4 p-(--card-padding) text-sm">
                {telegram.linked ? (
                    <>
                        <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-[max-content_1fr]">
                            <dt className="text-(--app-muted-foreground)">{t('profile.telegram.connectedAs')}</dt>
                            <dd className="font-medium text-(--app-foreground)">{who ?? t('profile.telegram.connected')}</dd>
                            {telegram.linked_at && (
                                <>
                                    <dt className="text-(--app-muted-foreground)">{t('profile.telegram.connectedOn')}</dt>
                                    <dd className="text-(--app-foreground)"><LocalizedDateDisplay value={telegram.linked_at} /></dd>
                                </>
                            )}
                            <dt className="text-(--app-muted-foreground)">{t('profile.telegram.notices')}</dt>
                            <dd className="text-(--app-foreground)">{telegram.notices_enabled ? t('profile.telegram.noticesOn') : t('profile.telegram.noticesOff')}</dd>
                        </dl>
                        {!telegram.enabled && <Alert tone="warning">{t('profile.telegram.switchedOff')}</Alert>}
                        <p className="text-(--app-muted-foreground)">{t('profile.telegram.privacy')}</p>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={busy}
                                onClick={() => router.patch(route('profile.telegram.update'), { notices_enabled: !telegram.notices_enabled }, options)}
                            >
                                {telegram.notices_enabled ? t('profile.telegram.pause') : t('profile.telegram.resume')}
                            </Button>
                            <Button variant="destructiveOutline" size="sm" disabled={busy} onClick={disconnect}>
                                {t('profile.telegram.disconnect')}
                            </Button>
                        </div>
                    </>
                ) : telegram.pending ? (
                    <>
                        <ol className="list-decimal space-y-1 ps-5 text-(--app-foreground)">
                            <li>{t('profile.telegram.step1')}</li>
                            <li>{t('profile.telegram.step2')}</li>
                            <li>{t('profile.telegram.step3')}</li>
                        </ol>
                        <p className="text-(--app-muted-foreground)">
                            {t('profile.telegram.expires')} <LocalizedDateDisplay value={telegram.pending.expires_at} withTime />
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <a href={telegram.pending.url} target="_blank" rel="noopener noreferrer" className={buttonClassName({ variant: 'primary', size: 'sm' })}>
                                {t('profile.telegram.open')}
                            </a>
                            <Button variant="outline" size="sm" disabled={busy} onClick={() => router.reload({ only: ['telegram'], onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                                {t('profile.telegram.check')}
                            </Button>
                            <Button variant="ghost" size="sm" disabled={busy} onClick={() => router.post(route('profile.telegram.link'), {}, options)}>
                                {t('profile.telegram.newLink')}
                            </Button>
                        </div>
                    </>
                ) : (
                    <>
                        <p className="text-(--app-foreground)">{t('profile.telegram.intro')}</p>
                        <p className="text-(--app-muted-foreground)">{t('profile.telegram.privacy')}</p>
                        <Button size="sm" loading={busy} onClick={() => router.post(route('profile.telegram.link'), {}, options)}>
                            {t('profile.telegram.connect')}
                        </Button>
                    </>
                )}
            </div>
        </Card>
    );
}
