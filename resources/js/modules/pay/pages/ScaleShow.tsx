import PageHeader from '@/Components/PageHeader';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors } from '@/modules/pay/components/Common';
import { ActivateButton, ScaleDetails, ScaleForm, StepsEditor } from '@/modules/pay/components/ScaleParts';
import { usePay } from '@/modules/pay/lib/helpers';
import type { PayScaleRow } from '@/modules/pay/types';
import { Head, usePage } from '@inertiajs/react';
import type { JSX } from 'react';

interface Props {
    payScale: PayScaleRow;
    can: { manage: boolean };
    /** The grade registry's labels, lowest first. */
    payGradeLabels: string[];
}

/** One version of the salary scale: its details, then its steps as the published table across the full width. */
export default function ScaleShow({ payScale, can, payGradeLabels }: Props): JSX.Element {
    const { pt } = usePay();
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const canEdit = can.manage && payScale.status !== 'retired' && !payScale.figures_locked;

    return (
        <AuthenticatedLayout header={<PageHeader title={payScale.name} description={pt('scales.showDescription')} backHref={route('pay.scales.index')} />}>
            <Head title={payScale.name} />
            <ActionErrors except={['steps', 'name', 'legal_reference', 'effective_from', 'notes', 'is_confirmed']} />
            <div className="space-y-4 pb-4">
                {can.manage ? <ScaleForm scale={payScale} key={payScale.id} /> : <ScaleDetails scale={payScale} />}
                <StepsEditor scale={payScale} gradeLabels={payGradeLabels} canEdit={canEdit} error={errors.steps} key={`steps-${payScale.id}`} />
                {can.manage && payScale.status === 'draft' && <ActivateButton scale={payScale} />}
            </div>
        </AuthenticatedLayout>
    );
}
