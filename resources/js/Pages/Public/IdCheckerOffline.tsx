import { FormEvent, useEffect, useState } from 'react';
import { Input } from '@euisis/ui';
import PublicLayout from '@/Layouts/PublicLayout';
import QrScanner from '@/Components/public/QrScanner';
import ScannerBoundary from '@/Components/public/ScannerBoundary';
import {
    PublicContainer,
    PublicPageHeader,
    publicButtonPrimary,
    publicButtonSecondary,
    publicLinkClass,
} from '@/Components/public/PublicPage';
import { useLocale } from '@/hooks/useLocale';
import { checkCardQr, type CardQrCheck, type CardQrKey } from '@/lib/cardQrSignature';

/**
 * Checks an ID card QR with no network (ADR 0067): the page keeps itself and
 * the public keys on the device, and verifies the QR's signature here.
 *
 * It answers one question — was this QR issued by the system — and says so.
 * Whether the card is still active is only known online.
 */
interface Props {
    keys: CardQrKey[];
}

type Readiness = 'preparing' | 'ready' | 'unsupported';

const cardCls = 'rounded-panel border border-gray-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:p-5';
const primaryBtn = `${publicButtonPrimary} min-h-[48px] w-full`;
const secondaryBtn = `${publicButtonSecondary} min-h-[48px] w-full`;

const RESULT_TONE: Record<CardQrCheck['kind'], string> = {
    genuine: 'border-emerald-300 bg-emerald-50 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100',
    forged: 'border-red-300 bg-red-50 text-red-950 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100',
    unsigned: 'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100',
    unknown_key: 'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100',
    not_card: 'border-gray-300 bg-gray-50 text-gray-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100',
};

/** Keeps this page and the files it loaded on the device, and reports when that is done. */
function useKeptOnDevice(): Readiness {
    const [readiness, setReadiness] = useState<Readiness>('preparing');

    useEffect(() => {
        if (!('serviceWorker' in navigator)) {
            setReadiness('unsupported');

            return;
        }

        let cancelled = false;
        const onMessage = (event: MessageEvent) => {
            if (event.data?.type === 'kept' && !cancelled) {
                setReadiness('ready');
            }
        };
        navigator.serviceWorker.addEventListener('message', onMessage);

        navigator.serviceWorker
            .register('/id-checker-offline-sw.js', { scope: '/id-checker/offline' })
            .then(() => navigator.serviceWorker.ready)
            .then((registration) => {
                const loaded = performance
                    .getEntriesByType('resource')
                    .map((entry) => entry.name)
                    .filter((name) => name.startsWith(window.location.origin));
                registration.active?.postMessage({ type: 'keep', urls: [window.location.pathname, ...loaded] });
            })
            .catch(() => !cancelled && setReadiness('unsupported'));

        return () => {
            cancelled = true;
            navigator.serviceWorker.removeEventListener('message', onMessage);
        };
    }, []);

    return readiness;
}

export default function IdCheckerOffline({ keys }: Props) {
    const { t } = useLocale();
    const readiness = useKeptOnDevice();
    const [scanning, setScanning] = useState(false);
    const [typed, setTyped] = useState('');
    const [result, setResult] = useState<CardQrCheck | null>(null);

    const check = async (value: string) => {
        setScanning(false);
        setResult(await checkCardQr(value, keys));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (typed.trim() !== '') {
            void check(typed);
        }
    };

    const reset = () => {
        setResult(null);
        setTyped('');
    };

    return (
        <PublicLayout title={t('idChecker.offline.title')} description={t('idChecker.offline.subtitle')} noindex>
            <PublicPageHeader
                title={t('idChecker.offline.title')}
                description={t('idChecker.offline.subtitle')}
                breadcrumbs={[{ label: t('idChecker.title'), href: '/id-checker' }, { label: t('idChecker.offline.title') }]}
                compact
            />

            <div className="bg-gray-50 dark:bg-slate-900">
                <PublicContainer narrow className="space-y-5 pb-10 pt-4">
                    <p role="status" className="text-sm text-gray-600 dark:text-slate-300">
                        {t(`idChecker.offline.readiness_${readiness}`)}
                    </p>

                    {keys.length === 0 ? (
                        <p role="alert" className={`${cardCls} text-sm text-gray-700 dark:text-slate-200`}>
                            {t('idChecker.offline.notEnabled')}
                        </p>
                    ) : result ? (
                        <section role="status" aria-live="polite" className={`rounded-panel border p-5 ${RESULT_TONE[result.kind]}`}>
                            <h2 className="text-lg font-semibold">{t(`idChecker.offline.result_${result.kind}_title`)}</h2>
                            <p className="mt-2 text-sm">{t(`idChecker.offline.result_${result.kind}_body`)}</p>
                            {result.kind !== 'not_card' && (
                                <p className="mt-3 text-sm">
                                    <a href={`/id-checker/${result.uuid}`} className={publicLinkClass}>
                                        {t('idChecker.offline.checkOnline')}
                                    </a>
                                </p>
                            )}
                            <button type="button" onClick={reset} className={`${primaryBtn} mt-4`}>
                                {t('idChecker.offline.checkAnother')}
                            </button>
                        </section>
                    ) : (
                        <>
                            <section className={cardCls}>
                                <h2 className="mb-3 font-semibold text-slate-900 dark:text-slate-100">{t('idChecker.scanEmployeeId')}</h2>
                                {scanning ? (
                                    <ScannerBoundary fallbackLabel={t('idChecker.scannerUnavailable')}>
                                        <QrScanner autoStart onDecoded={(decoded) => void check(decoded)} />
                                    </ScannerBoundary>
                                ) : (
                                    <button type="button" onClick={() => setScanning(true)} className={primaryBtn}>
                                        {t('idChecker.startCamera')}
                                    </button>
                                )}
                            </section>

                            <form onSubmit={submit} className={cardCls}>
                                <label htmlFor="offline-qr-text" className="mb-2 block text-sm font-medium text-slate-900 dark:text-slate-100">
                                    {t('idChecker.offline.pasteLabel')}
                                </label>
                                <Input
                                    id="offline-qr-text"
                                    value={typed}
                                    onChange={(event) => setTyped(event.target.value)}
                                    autoComplete="off"
                                    spellCheck={false}
                                />
                                <button type="submit" className={`${secondaryBtn} mt-3`}>
                                    {t('idChecker.offline.check')}
                                </button>
                            </form>
                        </>
                    )}

                    <p className="text-xs text-gray-500 dark:text-slate-400">{t('idChecker.offline.limits')}</p>
                </PublicContainer>
            </div>
        </PublicLayout>
    );
}
