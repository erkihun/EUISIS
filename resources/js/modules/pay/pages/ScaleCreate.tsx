import PageHeader from '@/Components/PageHeader';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors } from '@/modules/pay/components/Common';
import { ScaleForm } from '@/modules/pay/components/ScaleParts';
import { usePay } from '@/modules/pay/lib/helpers';
import { Head } from '@inertiajs/react';
import type { JSX } from 'react';

/** A new salary scale: its name, legal reference and the day it goes in force. Saved as a draft; the steps follow on the scale's own page. */
export default function ScaleCreate(): JSX.Element {
    const { pt } = usePay();
    const back = route('pay.scales.index');

    return (
        <AuthenticatedLayout header={<PageHeader title={pt('scales.newScale')} description={pt('scales.newDescription')} backHref={back} />}>
            <Head title={pt('scales.newScale')} />
            <ActionErrors except={['name', 'legal_reference', 'effective_from', 'notes']} />
            <div className="mx-auto max-w-3xl space-y-4 pb-4">
                <ScaleForm scale={null} cancelHref={back} />
            </div>
        </AuthenticatedLayout>
    );
}
