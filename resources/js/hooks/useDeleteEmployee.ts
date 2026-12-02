import { router } from '@inertiajs/react';
import { useConfirm } from '@/hooks/useConfirm';
import { useLocale } from '@/hooks/useLocale';
import { toast } from '@/lib/toast';

/**
 * Deleting an employee record, from the list and from the record page.
 *
 * A registration made by mistake is deleted on the first confirmation. The
 * server refuses a record that has become a history and says why; for a Super
 * Admin it also sends `with_history`, and only then does the page offer the
 * deletion together with the history, behind a second confirmation.
 */
export function useDeleteEmployee() {
    const { t } = useLocale();
    const { confirm } = useConfirm();

    async function offerWithHistory(id: string, reason: string, refusal: string) {
        const { confirmed } = await confirm({
            title: t('employees.deleteWithHistoryTitle'),
            description: `${refusal} ${t('employees.deleteWithHistoryDescription')}`,
            confirmLabel: t('employees.deleteWithHistory'),
            cancelLabel: t('confirmations.cancel'),
            variant: 'danger',
        });
        if (!confirmed) return;
        router.delete(route('employees.destroy', id), {
            data: { reason, with_history: true },
            preserveScroll: true,
            onError: (errors) => toast.error(errors.employee ?? errors.reason ?? t('common.error')),
        });
    }

    return async function deleteEmployee(id: string) {
        const { confirmed, reason } = await confirm({
            title: t('employees.deleteMistakenTitle'),
            description: t('employees.deleteMistakenDescription'),
            confirmLabel: t('employees.deleteMistaken'),
            cancelLabel: t('confirmations.cancel'),
            variant: 'danger',
            requireReason: true,
            reasonLabel: t('employees.deleteReasonLabel'),
        });
        if (!confirmed) return;
        router.delete(route('employees.destroy', id), {
            data: { reason: reason ?? '' },
            preserveScroll: true,
            onError: (errors) => {
                if (errors.with_history && errors.employee) {
                    void offerWithHistory(id, reason ?? '', errors.employee);

                    return;
                }
                // The refusal names what makes the record a history.
                toast.error(errors.employee ?? errors.reason ?? t('common.error'));
            },
        });
    };
}
