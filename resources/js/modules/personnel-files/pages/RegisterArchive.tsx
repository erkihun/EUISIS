import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import SearchableSelect from '@/Components/ui/SearchableSelect';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, Field, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, usePersonnelFiles, type Bilingual } from '@/modules/personnel-files/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    personnelOrganizations: Array<Bilingual & { id: string }>;
    personnelClosureReasons: string[];
    today: string;
}

const FIELDS = ['holder_name', 'holder_name_en', 'holder_employee_number', 'last_organization_id', 'closure_reason', 'closed_on', 'closure_note', 'location_room', 'location_shelf', 'location_box', 'note'];

/** The central unit registers the file of someone who left before the system existed. */
export default function RegisterArchive({ personnelOrganizations, personnelClosureReasons, today }: Props): JSX.Element {
    const { pt, name } = usePersonnelFiles();
    const form = useForm({
        holder_name: '', holder_name_en: '', holder_employee_number: '', last_organization_id: '', closure_reason: 'retired', closed_on: '',
        closure_note: '', location_room: '', location_shelf: '', location_box: '', note: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('personnel-files.archive.store'));
    };
    const text = (field: keyof typeof form.data, label: string, max: number, options: { rows?: number; help?: string; required?: boolean } = {}) => (
        <Field label={label} htmlFor={`pf-${field}`} error={errors[field]} help={options.help}>
            {options.rows
                ? <textarea id={`pf-${field}`} className={textareaCls} rows={options.rows} maxLength={max} value={form.data[field]} onChange={(e) => form.setData(field, e.target.value)} />
                : <input id={`pf-${field}`} className={inputCls} maxLength={max} required={options.required} value={form.data[field]} onChange={(e) => form.setData(field, e.target.value)} />}
        </Field>
    );

    return (
        <AuthenticatedLayout header={<PageHeader title={pt('archive.title')} description={pt('archive.description')} backHref={route('personnel-files.index')} />}>
            <Head title={pt('archive.title')} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 pb-4" noValidate>
                <ActionErrors except={FIELDS} />
                <section className={cx(cardCls, 'space-y-4')}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {text('holder_name', pt('archive.holder'), 255, { required: true })}
                        {text('holder_name_en', pt('archive.holderEn'), 255)}
                        {text('holder_employee_number', pt('archive.number'), 64, { help: pt('archive.numberHelp') })}
                        <Field label={pt('archive.lastInstitution')} htmlFor="pf-last_organization_id" error={errors.last_organization_id}>
                            <SearchableSelect
                                id="pf-last_organization_id"
                                value={form.data.last_organization_id}
                                onChange={(value: string) => form.setData('last_organization_id', value)}
                                options={personnelOrganizations.map((org) => ({ value: org.id, label: name(org) }))}
                                placeholder={pt('upload.choose')}
                            />
                        </Field>
                        <Field label={pt('archive.reason')} htmlFor="pf-closure_reason" error={errors.closure_reason}>
                            <select id="pf-closure_reason" className={inputCls} value={form.data.closure_reason} onChange={(e) => form.setData('closure_reason', e.target.value)}>
                                {personnelClosureReasons.map((reason) => <option key={reason} value={reason}>{pt(`reasons.${reason}`)}</option>)}
                            </select>
                        </Field>
                        <Field label={pt('archive.closedOn')} htmlFor="pf-closed_on" error={errors.closed_on}>
                            <LocalizedDatePicker id="pf-closed_on" value={form.data.closed_on} max={today} onChange={(value: string) => form.setData('closed_on', value)} />
                        </Field>
                    </div>
                    {text('closure_note', pt('archive.closureNote'), 1000, { rows: 2 })}
                </section>
                <section className={cx(cardCls, 'space-y-4')}>
                    <h2 className={sectionTitleCls}>{pt('archive.location')}</h2>
                    <div className="grid gap-4 sm:grid-cols-3">
                        {text('location_room', pt('archive.room'), 64)}
                        {text('location_shelf', pt('archive.shelf'), 64)}
                        {text('location_box', pt('archive.box'), 64)}
                    </div>
                    {text('note', pt('archive.note'), 1000, { rows: 2 })}
                    <p className={cx(mutedCls, 'text-xs')}>{pt('archive.description')}</p>
                </section>
                <div className="flex justify-end gap-2">
                    <Link href={route('personnel-files.index')} className={secondaryBtn}>{pt('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{pt('archive.submit')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
