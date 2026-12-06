import CafeteriaProviderPortalLayout from '@/Layouts/CafeteriaProviderPortalLayout';
import PageHeader from '@/Components/PageHeader';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { Head } from '@inertiajs/react';
import { useLocale } from '@/hooks/useLocale';

// ── Types ─────────────────────────────────────────────────────────────────────
type Provider = { id: string; code: string; name_en: string; name_am?: string | null };
type Transaction = {
    transaction_number: string;
    transaction_date?: string;
    scanned_at: string;
    status: string;
    subsidy_amount_applied: number;
    employee_payable_amount: number;
    is_extra_scan?: boolean;
    is_holiday?: boolean;
    is_working_day?: boolean;
    usage_mode?: string;
    consumed_days_count?: number;
    employee?: {
        display_name?: string | null;
        employee_number?: string | null;
        photo_url?: string | null;
        organization?: string | null;
        position?: string | null;
    } | null;
    provider?: { name_en?: string | null; name_am?: string | null; code?: string | null } | null;
    operator?: { name?: string | null } | null;
};

// ── Helpers ───────────────────────────────────────────────────────────────────
const money = (v: number) => Number(v ?? 0).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const STATUS_CFG: Record<string, { label: string; icon: string; cls: string; glow: string }> = {
    accepted: {
        label: 'providerPortal.accepted', icon: '✓',
        cls: 'bg-emerald-500 text-white',
        glow: 'shadow-lg shadow-emerald-500/20',
    },
    reversed: {
        label: 'providerPortal.reversed', icon: '↩',
        cls: 'bg-red-500 text-white',
        glow: 'shadow-lg shadow-red-500/20',
    },
    rejected: {
        label: 'providerPortal.rejected', icon: '✕',
        cls: 'bg-gray-500 text-white',
        glow: 'shadow-lg shadow-gray-500/20',
    },
};

function Row({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div className="flex items-start justify-between gap-4 border-b border-gray-100 py-3 text-sm last:border-0 dark:border-slate-800">
            <span className="w-40 shrink-0 text-gray-500 dark:text-slate-400">{label}</span>
            <span className="min-w-0 text-right font-medium text-gray-900 dark:text-slate-100">{children}</span>
        </div>
    );
}

// ── Component ─────────────────────────────────────────────────────────────────
export default function TransactionShow({
    providers, selected_provider_id, transaction,
}: {
    providers: Provider[];
    selected_provider_id: string | null;
    transaction: Transaction;
}) {
    const { t, locale } = useLocale();
    const cfg = STATUS_CFG[transaction.status] ?? STATUS_CFG.rejected;
    const usageModeLabel = (mode: string) =>
        mode === 'single_day' ? t('cafeteria.usageModeSingleDay')
            : mode === 'use_remaining_week' ? t('cafeteria.usageModeRemainingWeek')
            : mode.replace(/_/g, ' ');
    const providerName = locale === 'am' && transaction.provider?.name_am ? transaction.provider.name_am : transaction.provider?.name_en;

    return (
        <CafeteriaProviderPortalLayout
            title={transaction.transaction_number}
            header={
                <PageHeader
                    title={transaction.transaction_number}
                    description={t('providerPortal.transactionDetail')}
                    backHref={route('provider.portal.transactions.index')}
                />
            }
            providers={providers}
            selectedProviderId={selected_provider_id}
        >
            <Head title={transaction.transaction_number} />

            <div className="mx-auto max-w-3xl space-y-5">

                {/* ── Hero status banner ── */}
                <div className={`flex items-center justify-between rounded-panel p-5 ${cfg.cls} ${cfg.glow}`}>
                    <div>
                        <p className="text-xs font-semibold text-white/70">{t('providerPortal.transactionStatus')}</p>
                        <div className="mt-1 flex items-center gap-2">
                            <span className="text-2xl font-bold text-white">{t(cfg.label)}</span>
                            {transaction.is_extra_scan && (
                                <span className="rounded-full bg-white/20 px-2 py-0.5 text-xs font-semibold text-white">{t('providerPortal.extraScan')}</span>
                            )}
                        </div>
                        <p className="mt-1 font-mono text-sm text-white/80">{transaction.transaction_number}</p>
                    </div>
                    <div className="flex h-16 w-16 items-center justify-center rounded-panel bg-white/20 text-3xl font-bold text-white">
                        {cfg.icon}
                    </div>
                </div>

                <div className="grid gap-5 lg:grid-cols-3">

                    {/* ── Employee card ── */}
                    <div className="overflow-hidden rounded-card border border-gray-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <div className="border-b border-gray-100 px-5 py-3.5 dark:border-slate-800">
                            <p className="text-[11px] font-bold text-gray-400 dark:text-slate-600">{t('providerPortal.employee')}</p>
                        </div>
                        <div className="flex flex-col items-center px-5 py-6 text-center">
                            {transaction.employee?.photo_url ? (
                                <img
                                    src={transaction.employee.photo_url}
                                    alt={transaction.employee.display_name ?? ''}
                                    className="h-16 w-16 rounded-full object-cover ring-3 ring-primary/25 dark:ring-primary/60"
                                />
                            ) : (
                                <div className="flex h-16 w-16 items-center justify-center rounded-full bg-linear-to-br from-primary to-primary text-xl font-bold text-(--color-on-primary) shadow-md">
                                    {(transaction.employee?.display_name ?? 'E').charAt(0).toUpperCase()}
                                </div>
                            )}
                            <p className="mt-3 font-semibold text-gray-900 dark:text-slate-100">
                                {transaction.employee?.display_name ?? '—'}
                            </p>
                            {transaction.employee?.employee_number && (
                                <p className="font-mono text-xs text-gray-400 dark:text-slate-500">
                                    #{transaction.employee.employee_number}
                                </p>
                            )}
                            {transaction.employee?.organization && (
                                <p className="mt-2 text-center text-xs text-gray-500 dark:text-slate-400 leading-relaxed">
                                    {transaction.employee.organization}
                                </p>
                            )}
                            {transaction.employee?.position && (
                                <p className="mt-1 text-center text-xs text-gray-400 dark:text-slate-500">
                                    {transaction.employee.position}
                                </p>
                            )}
                        </div>
                    </div>

                    {/* ── Financial summary ── */}
                    <div className="lg:col-span-2 space-y-3">

                        {/* Amounts */}
                        <div className="grid grid-cols-2 gap-3">
                            <div className="rounded-card border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-800/40 dark:bg-emerald-950/20">
                                <p className="text-[11px] font-semibold text-emerald-600 dark:text-emerald-500">{t('providerPortal.subsidyApplied')}</p>
                                <p className="mt-1 text-2xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">
                                    {money(transaction.subsidy_amount_applied)}
                                </p>
                                <p className="mt-0.5 text-[11px] text-emerald-600/70 dark:text-emerald-500/70">{t('providerPortal.currency')}</p>
                            </div>
                            <div className="rounded-card border border-primary/25 bg-primary/5 p-4 dark:border-primary/40 dark:bg-primary/20">
                                <p className="text-[11px] font-semibold text-primary dark:text-primary">{t('providerPortal.employeePays')}</p>
                                <p className="mt-1 text-2xl font-bold tabular-nums text-primary dark:text-primary">
                                    {money(transaction.employee_payable_amount)}
                                </p>
                                <p className="mt-0.5 text-[11px] text-primary/70 dark:text-primary/70">{t('providerPortal.currency')}</p>
                            </div>
                        </div>

                        {/* Details */}
                        <div className="rounded-card border border-gray-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                            <div className="border-b border-gray-100 px-5 py-3.5 dark:border-slate-800">
                                <p className="text-[11px] font-bold text-gray-400 dark:text-slate-600">{t('common.details')}</p>
                            </div>
                            <div className="px-5">
                                <Row label={t('providerPortal.scanTime')}>
                                    {transaction.scanned_at ? (
                                        <span>
                                            <LocalizedDateDisplay value={transaction.scanned_at} withTime />
                                        </span>
                                    ) : '—'}
                                </Row>
                                {transaction.usage_mode && (
                                    <Row label={t('providerPortal.usageMode')}>
                                        <span>{usageModeLabel(transaction.usage_mode)}</span>
                                    </Row>
                                )}
                                {transaction.consumed_days_count !== undefined && (
                                    <Row label={t('providerPortal.consumedDays')}>
                                        <span>{transaction.consumed_days_count}</span>
                                    </Row>
                                )}
                                {transaction.is_working_day !== undefined && (
                                    <Row label={t('providerPortal.workingDay')}>
                                        {transaction.is_working_day ? (
                                            <span className="text-emerald-600 dark:text-emerald-400">{t('common.yes')}</span>
                                        ) : (
                                            <span className="text-primary dark:text-primary">{t('common.no')}</span>
                                        )}
                                    </Row>
                                )}
                                {providerName && (
                                    <Row label={t('providerPortal.roleBadge')}>
                                        <div>
                                            <span>{providerName}</span>
                                            {transaction.provider?.code && (
                                                <span className="ml-1.5 font-mono text-xs text-gray-400">({transaction.provider.code})</span>
                                            )}
                                        </div>
                                    </Row>
                                )}
                                {transaction.operator?.name && (
                                    <Row label={t('providerPortal.scannedBy')}>{transaction.operator.name}</Row>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </CafeteriaProviderPortalLayout>
    );
}
