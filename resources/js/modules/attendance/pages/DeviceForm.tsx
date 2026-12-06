import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, Field, FieldError, METHODS, cardCls, inputCls, primaryBtn, secondaryBtn, useAttendance, type AttendanceDevice, type Bilingual, type Method } from '@/modules/attendance/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    attendanceDevice: AttendanceDevice | null;
    attendanceOrganizations: Array<Bilingual & { id: string }>;
}

/** Register a device (its key is shown once on the next page) or edit its name, place and methods. */
export default function DeviceForm({ attendanceDevice: device, attendanceOrganizations: organizations }: Props): JSX.Element {
    const { at, name } = useAttendance();
    const editing = device !== null;
    const form = useForm({
        organization_id: organizations.length === 1 ? organizations[0].id : '',
        name: device?.name ?? '',
        location: device?.location ?? '',
        methods: (device?.methods ?? []) as Method[],
    });
    const title = editing ? at('deviceForm.editTitle') : at('deviceForm.createTitle');
    const errors = form.errors as Record<string, string | undefined>;
    const methodsError = errors.methods ?? Object.entries(errors).find(([key]) => key.startsWith('methods.'))?.[1];

    const toggle = (method: Method) => form.setData('methods', form.data.methods.includes(method) ? form.data.methods.filter((m) => m !== method) : [...form.data.methods, method]);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (editing) {
            form.transform(({ organization_id: _ignored, ...data }) => data);
            form.put(route('attendance.devices.update', device.id));
        } else {
            form.post(route('attendance.devices.store'));
        }
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={at('deviceForm.description')} />}>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-4 pb-4" noValidate>
                <ActionErrors except={['organization_id', 'name', 'location', 'methods']} />
                <div className={cx(cardCls, 'grid gap-4 md:grid-cols-2 xl:grid-cols-3')}>
                    {editing ? (
                        <Field label={at('deviceForm.organization')} htmlFor="device-org">
                            <input id="device-org" className={inputCls} value={name(device.organization)} disabled />
                        </Field>
                    ) : (
                        <Field label={at('deviceForm.organization')} htmlFor="device-org" error={errors.organization_id}>
                            <select id="device-org" className={inputCls} value={form.data.organization_id} required onChange={(e) => form.setData('organization_id', e.target.value)}>
                                <option value="">{at('deviceForm.choose')}</option>
                                {organizations.map((org) => <option key={org.id} value={org.id}>{name(org)}</option>)}
                            </select>
                        </Field>
                    )}
                    <Field label={at('deviceForm.name')} htmlFor="device-name" help={at('deviceForm.nameHelp')} error={errors.name}>
                        <input id="device-name" className={inputCls} maxLength={160} required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </Field>
                    <Field label={at('deviceForm.location')} htmlFor="device-location" error={errors.location}>
                        <input id="device-location" className={inputCls} maxLength={255} value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} />
                    </Field>
                    <fieldset className="md:col-span-2 xl:col-span-3">
                        <legend className="mb-1 block text-xs font-medium text-(--app-muted-foreground)">{at('deviceForm.methods')}</legend>
                        <div className="flex flex-wrap gap-4">
                            {METHODS.map((method) => (
                                <label key={method} className="inline-flex items-center gap-2 text-sm text-(--app-foreground)">
                                    <input type="checkbox" className="rounded border-(--app-border)" checked={form.data.methods.includes(method)} onChange={() => toggle(method)} />
                                    {at(`method.${method}`)}
                                </label>
                            ))}
                        </div>
                        <p className="mt-1 text-xs text-(--app-muted-foreground)">{at('deviceForm.methodsHelp')}</p>
                        <FieldError message={methodsError} />
                    </fieldset>
                </div>
                <div className="flex flex-wrap justify-end gap-2">
                    <Link href={editing ? route('attendance.devices.show', device.id) : route('attendance.devices.index')} className={secondaryBtn}>{at('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{at('common.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
