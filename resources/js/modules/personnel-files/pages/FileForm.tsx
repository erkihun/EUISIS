import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Field, FileHeader, Notice, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, textareaCls, usePersonnelFiles,
    type Bilingual, type FileRow, type Movement,
} from '@/modules/personnel-files/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

type Mode = 'send' | 'close' | 'archive' | 'receive' | 'details';

interface Props {
    personnelFormMode: Mode;
    personnelFile: FileRow & { location?: { room: string | null; shelf: string | null; box: string | null }; note?: string | null };
    personnelCentral?: Bilingual | null;
    personnelCentralUnit?: Bilingual | null;
    personnelSuggestedReason?: string | null;
    personnelGoesToCentral?: boolean;
    personnelMovement?: Movement;
    personnelRules?: { require_dispatch_reference: boolean; require_required_types_to_close: boolean; missing_required: Bilingual[] };
    today?: string;
}

const REASONS = ['retired', 'resigned', 'transferred_out', 'terminated', 'deceased', 'other'];
const FIELDS = ['closure_reason', 'closed_on', 'closure_note', 'dispatch_reference', 'note', 'receive_note', 'location_room', 'location_shelf', 'location_box'];

/** The small forms of a file, each on a page of its own: send, close, send to the archive, receive, shelf details. */
export default function FileForm({ personnelFormMode: mode, personnelFile: file, personnelCentral: central, personnelCentralUnit: centralUnit, personnelSuggestedReason, personnelGoesToCentral, personnelMovement: movement, personnelRules: rules, today }: Props): JSX.Element {
    const { pt, name } = usePersonnelFiles();
    const form = useForm({
        closure_reason: personnelSuggestedReason ?? '',
        closed_on: today ?? '',
        closure_note: '',
        dispatch_reference: '',
        note: mode === 'details' ? (file.note ?? '') : '',
        receive_note: '',
        location_room: mode === 'details' ? (file.location?.room ?? '') : '',
        location_shelf: mode === 'details' ? (file.location?.shelf ?? '') : '',
        location_box: mode === 'details' ? (file.location?.box ?? '') : '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const noCentral = (mode === 'close' || mode === 'archive') && !central;

    const title = pt({ send: 'form.sendTitle', close: 'form.closeTitle', archive: 'form.archiveTitle', receive: 'form.receiveTitle', details: 'form.detailsTitle' }[mode]);
    const submitLabel = pt({ send: 'form.submitSend', close: 'form.submitClose', archive: 'form.submitSend', receive: 'form.submitReceive', details: 'form.submitDetails' }[mode]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const pick = (keys: string[]) => form.transform((data) => Object.fromEntries(keys.map((key) => [key, data[key as keyof typeof data]])));
        if (mode === 'send') {
            pick(['dispatch_reference', 'note']);
            form.post(route('personnel-files.send', file.id));
        } else if (mode === 'archive') {
            pick(['dispatch_reference', 'note']);
            form.post(route('personnel-files.send-to-archive', file.id));
        } else if (mode === 'close') {
            pick(['closure_reason', 'closed_on', 'closure_note', 'dispatch_reference']);
            form.post(route('personnel-files.close', file.id));
        } else if (mode === 'receive' && movement) {
            pick(['receive_note', 'location_room', 'location_shelf', 'location_box']);
            form.post(route('personnel-files.movements.receive', movement.id));
        } else if (mode === 'details') {
            pick(['location_room', 'location_shelf', 'location_box', 'note']);
            form.put(route('personnel-files.details.update', file.id));
        }
    };

    const missing = rules?.missing_required ?? [];
    // The central records unit is one work unit of the central institution.
    const centralName = central ? (centralUnit ? `${name(centralUnit)} (${name(central)})` : name(central)) : '';
    const withRequired = (label: string, required: boolean): string => (required ? `${label} ${pt('upload.requiredSuffix')}` : label);
    const dispatchLabel = withRequired(pt('form.dispatchReference'), Boolean(rules?.require_dispatch_reference));

    const text = (field: keyof typeof form.data, label: string, max: number, rows = 0) => (
        <Field label={label} htmlFor={`pf-${field}`} error={errors[field]}>
            {rows > 0
                ? <textarea id={`pf-${field}`} className={textareaCls} rows={rows} maxLength={max} value={form.data[field]} onChange={(e) => form.setData(field, e.target.value)} />
                : <input id={`pf-${field}`} className={inputCls} maxLength={max} value={form.data[field]} onChange={(e) => form.setData(field, e.target.value)} />}
        </Field>
    );
    const shelf = (
        <div className="grid gap-4 sm:grid-cols-3">
            {text('location_room', pt('form.room'), 64)}
            {text('location_shelf', pt('form.shelf'), 64)}
            {text('location_box', pt('form.box'), 64)}
        </div>
    );

    return (
        <AuthenticatedLayout header={<PageHeader title={title} backHref={route('personnel-files.show', file.id)} />}>
            <Head title={title} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 pb-4" noValidate>
                <FileHeader file={file} />
                <ActionErrors except={FIELDS} />
                {noCentral && <Notice tone="warning" role="alert">{pt('form.noCentral')}</Notice>}
                {mode === 'close' && missing.length > 0 && (
                    <Notice tone={rules?.require_required_types_to_close ? 'danger' : 'warning'} role={rules?.require_required_types_to_close ? 'alert' : 'status'}>
                        {pt(rules?.require_required_types_to_close ? 'form.missingBlocks' : 'form.missingWarn', { types: missing.map((type) => name(type)).join('፣ ') })}
                    </Notice>
                )}
                <section className={cx(cardCls, 'space-y-4')}>
                    {mode === 'send' && <p className={mutedCls}>{pt('form.sendHelp', { name: name(file.serving_at) })}</p>}
                    {mode === 'archive' && central && <p className={mutedCls}>{pt('form.archiveHelp', { name: centralName })}</p>}
                    {mode === 'details' && <p className={mutedCls}>{pt('form.detailsHelp')}</p>}
                    {mode === 'receive' && movement && (
                        <p className={mutedCls}>
                            {pt('form.receiveHelp', { from: name(movement.from) })}{' '}
                            {movement.kind === 'archive' && pt('form.receiveArchiveHelp')}
                        </p>
                    )}
                    {mode === 'close' && (
                        <>
                            <p className={mutedCls}>
                                {pt('form.closeHelp')}{' '}
                                {central && (personnelGoesToCentral ? pt('form.closeToCentral', { name: centralName }) : pt('form.closeAtCentral'))}
                            </p>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label={pt('form.reason')} htmlFor="pf-closure_reason" error={errors.closure_reason}
                                    help={personnelSuggestedReason && form.data.closure_reason === personnelSuggestedReason ? pt('form.suggested') : undefined}>
                                    <select id="pf-closure_reason" className={inputCls} required value={form.data.closure_reason} onChange={(e) => form.setData('closure_reason', e.target.value)}>
                                        <option value="">{pt('upload.choose')}</option>
                                        {REASONS.map((reason) => <option key={reason} value={reason}>{pt(`reasons.${reason}`)}</option>)}
                                    </select>
                                </Field>
                                <Field label={pt('form.closedOn')} htmlFor="pf-closed_on" error={errors.closed_on}>
                                    <LocalizedDatePicker id="pf-closed_on" value={form.data.closed_on} max={today} required onChange={(value: string) => form.setData('closed_on', value)} />
                                </Field>
                            </div>
                            {text('closure_note', withRequired(pt('form.closureNote'), form.data.closure_reason === 'other'), 1000, 2)}
                            {personnelGoesToCentral && text('dispatch_reference', dispatchLabel, 100)}
                        </>
                    )}
                    {(mode === 'send' || mode === 'archive') && (
                        <>
                            {text('dispatch_reference', dispatchLabel, 100)}
                            {text('note', pt('form.note'), 1000, 2)}
                        </>
                    )}
                    {mode === 'receive' && (
                        <>
                            {shelf}
                            {text('receive_note', pt('form.receiveNote'), 1000, 2)}
                        </>
                    )}
                    {mode === 'details' && (
                        <>
                            {shelf}
                            {text('note', pt('form.note'), 1000, 2)}
                        </>
                    )}
                </section>
                <div className="flex justify-end gap-2">
                    <Link href={route('personnel-files.show', file.id)} className={secondaryBtn}>{pt('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing || noCentral}>{submitLabel}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
