import CafeteriaProviderPortalLayout from '@/Layouts/CafeteriaProviderPortalLayout';
import PageHeader from '@/Components/PageHeader';
// The terminal comes from the staff scan page itself (cafeteria/scan).
import {
    ScanTerminal, type ScanCalendarDay, type ScanTerminalProvider, type ScanTerminalResult, type ScanTodayEntry,
} from '@/Pages/Cafeteria/Scan';
import { rememberScanView, shouldOpenMobileScanner } from '@/Components/Cafeteria/scanTerminal';
import { QrCodeIcon } from '@/Components/Icons';
import { Link, router } from '@inertiajs/react';
import { useEffect } from 'react';
import { Button } from '@euisis/ui';
import { useLocale } from '@/hooks/useLocale';

type PortalProvider = { id: string; code: string; name_en: string; name_am?: string | null };

// The provider portal's scan page: the staff scan page (Pages/Cafeteria/Scan) with the
// provider portal's layout and routes, for the cafeteria this account serves.
export default function ProviderPortalScan({
    providers,
    selected_provider_id,
    scan_provider,
    scanOptions,
    today_scans,
    calendar_days,
    scan_result,
}: {
    providers: PortalProvider[];
    selected_provider_id: string | null;
    scan_provider: ScanTerminalProvider;
    scanOptions?: { default_usage_mode: string; allow_upfront_weekday_usage: boolean };
    today_scans?: ScanTodayEntry[];
    calendar_days?: ScanCalendarDay[];
    scan_result?: ScanTerminalResult | null;
}) {
    const { t } = useLocale();

    // As on the staff page: phones and tablets get the full-screen scanner.
    useEffect(() => {
        if (shouldOpenMobileScanner()) router.visit(route('provider.portal.scan.mobile'), { replace: true });
    }, []);

    return (
        <CafeteriaProviderPortalLayout
            title={t('cafeteria.scanTerminal')}
            header={
                <PageHeader
                    title={t('cafeteria.scanTerminal')}
                    description={t('cafeteria.scanTerminalDescription')}
                    actions={
                        <Button as={Link} href={route('provider.portal.scan.mobile')} onClick={() => rememberScanView('mobile')} variant="outline"
                            icon={<QrCodeIcon className="h-4 w-4" />}>
                            {t('cafeteria.mobileScanner')}
                        </Button>
                    }
                />
            }
            providers={providers}
            selectedProviderId={selected_provider_id}
        >
            <ScanTerminal
                providers={scan_provider ? [scan_provider] : []}
                scanOptions={scanOptions}
                routes={{ process: 'provider.portal.scan.store', today: 'provider.portal.scan.today', calendar: 'provider.portal.scan.calendar' }}
                historyKey="provider_portal_scan_history"
                today_scans={today_scans}
                calendar_days={calendar_days}
                scan_result={scan_result}
            />
        </CafeteriaProviderPortalLayout>
    );
}
