import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import { Head, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { useLocale } from '@/hooks/useLocale';
import { localizedName } from '@/utils/localizedName';
import { toDateInput } from '@/lib/dateUtils';
import BirthDatePicker from '@/Components/Calendar/BirthDatePicker';
import EmployeeStatisticsSection, { employeeStatistics, employeeStatisticsPayload, type EducationLevelOption, type EmployeeStatistics } from '@/Components/employees/EmployeeStatisticsSection';
import {
    BasicIcon,
    PersonalIcon,
    ContactIcon,
    EmergencyIcon,
    EmploymentIcon,
    Field,
    FormActions,
    FormCard,
    ReadOnlyValue,
    helpCls,
    inputCls,
    labelCls,
} from '@/Components/employees/EmployeeFormLayout';

import { actionLinkClassName, buttonClassName } from '@/Components/ui';
/** Mirrors App\Enums\EmploymentType — how an employee is engaged. */
const EMPLOYMENT_TYPES = ['permanent', 'contract', 'temporary', 'probation', 'daily_labor', 'intern', 'other'] as const;

type LocalizedOrganization = { name_en: string; name_am?: string | null };
type LocalizedPosition = { id?: string; title_en: string; title_am?: string | null };

type Employee = {
    id: string;
    employee_number: string;
    first_name: string;
    middle_name?: string | null;
    last_name: string;
    full_name: string;
    name_en?: string | null;
    metadata?: { name_en?: string | null; name_am?: string | null } | null;
    national_id?: string | null;
    phone?: string | null;
    email?: string | null;
    date_of_birth?: string | null;
    marital_status?: string | null;
    education_level_id?: string | null;
    field_of_study?: string | null;
    has_disability?: boolean | null;
    disability_type?: string | null;
    service_start_date?: string | null;
    can_view_sensitive?: boolean;
    has_national_id?: boolean;
    gender?: string | null;
    address?: string | null;
    nationality?: string | null;
    nationality_en?: string | null;
    pension_number?: string | null;
    ethnicity?: string | null;
    employment_type?: string | null;
    emergency_contact_name?: string | null;
    emergency_contact_name_en?: string | null;
    emergency_contact_phone?: string | null;
    status: string;
    photo_path?: string | null;
    photo_url?: string | null;
    current_assignment?: {
        organization?: LocalizedOrganization | null;
        position?: LocalizedPosition | null;
        effective_from?: string | null;
    } | null;
};

type Position = { id: string; title_en: string };

export default function EmployeesEdit({
    employee,
    educationLevels,
}: {
    employee: Employee;
    educationLevels: EducationLevelOption[];
    /** Supplied by the controller; placement is changed through Transfers, not here. */
    positions?: Position[];
}) {
    const { t, locale } = useLocale();

    const form = useForm<{
        first_name: string;
        middle_name: string;
        last_name: string;
        name_en: string;
        national_id: string;
        phone: string;
        email: string;
        date_of_birth: string;
        gender: string;
        address: string;
        nationality: string;
        nationality_en: string;
        pension_number: string;
        ethnicity: string;
        employment_type: string;
        emergency_contact_name: string;
        emergency_contact_name_en: string;
        emergency_contact_phone: string;
        status: string;
        photo: File | null;
        remove_photo: boolean;
    } & EmployeeStatistics>({
        first_name: employee.first_name ?? '',
        middle_name: employee.middle_name ?? '',
        last_name: employee.last_name ?? '',
        name_en: employee.name_en ?? employee.metadata?.name_en ?? '',
        national_id: employee.national_id ?? '',
        phone: employee.phone ?? '',
        email: employee.email ?? '',
        date_of_birth: toDateInput(employee.date_of_birth),
        gender: employee.gender ?? '',
        address: employee.address ?? '',
        nationality: employee.nationality ?? '',
        nationality_en: employee.nationality_en ?? '',
        pension_number: employee.pension_number ?? '',
        ethnicity: employee.ethnicity ?? '',
        employment_type: employee.employment_type ?? '',
        emergency_contact_name: employee.emergency_contact_name ?? '',
        emergency_contact_name_en: employee.emergency_contact_name_en ?? '',
        emergency_contact_phone: employee.emergency_contact_phone ?? '',
        status: employee.status ?? 'active',
        photo: null,
        remove_photo: false,
        ...employeeStatistics(employee),
    });
    const canViewSensitive = employee.can_view_sensitive === true;
    const setStatistics = (values: Partial<EmployeeStatistics>) => form.setData((data) => ({ ...data, ...values }));
    // Without the right to see sensitive data the disability fields and ethnicity are left out, so they keep their value.
    const withStatistics = (data: typeof form.data) => {
        const { has_disability: _has, disability_type: _type, ethnicity, ...rest } = data;
        return {
            ...rest,
            ...(canViewSensitive ? { ethnicity } : {}),
            ...employeeStatisticsPayload(data, canViewSensitive),
            _method: 'patch',
        };
    };

    const [photoPreview, setPhotoPreview] = useState<string | null>(null);
    const photoInputRef = useRef<HTMLInputElement>(null);

    function handleNationalIdChange(raw: string) {
        const digits = raw.replace(/\D/g, '').slice(0, 16);
        form.setData('national_id', digits);
    }

    function formatNationalId(digits: string): string {
        return digits.replace(/(.{4})/g, '$1 ').trim();
    }

    function handlePhotoChange(e: React.ChangeEvent<HTMLInputElement>) {
        const file = e.target.files?.[0] ?? null;
        form.setData((prev) => ({ ...prev, photo: file, remove_photo: false }));
        setPhotoPreview(file ? URL.createObjectURL(file) : null);
    }

    function clearNewPhoto() {
        form.setData((prev) => ({ ...prev, photo: null }));
        setPhotoPreview(null);
        if (photoInputRef.current) photoInputRef.current.value = '';
    }

    function toggleRemovePhoto() {
        form.setData((prev) => ({ ...prev, remove_photo: !prev.remove_photo, photo: null }));
        setPhotoPreview(null);
        if (photoInputRef.current) photoInputRef.current.value = '';
    }

    /*
     * A file input means the update must go out as a POST carrying a `_method`
     * override — Inertia cannot PATCH multipart. `form.processing` blocks a
     * second submit, and Inertia preserves `form.data` across a validation
     * error so typed input is never lost.
     */
    function submit(e: React.FormEvent) {
        e.preventDefault();
        if (form.processing) return;
        form.transform(withStatistics);
        form.post(route('employees.update', employee.id));
    }

    /*
     * The controller redirects to employees.show on success, so both save
     * buttons land on the detail page. The pair exists so Create and Edit
     * present the same action bar.
     */
    function saveAndView() {
        if (form.processing) return;
        form.transform(withStatistics);
        form.post(route('employees.update', employee.id));
    }

    const showCurrentPhoto = !!employee.photo_url && !form.data.remove_photo && !photoPreview;

    const assignedOrganization = employee.current_assignment?.organization;
    const assignedPosition = employee.current_assignment?.position;

    return (
        <AuthenticatedLayout contentWidth="form"
            header={
                <PageHeader
                    backHref={route('employees.show', employee.id)}
                    title={t('employees.updateEmployee')}
                    description={`${employee.full_name} · ${employee.employee_number}`}
                />
            }
        >
            <Head title={`${t('employees.updateEmployee')} — ${employee.full_name}`} />

            <form onSubmit={submit} className="w-full">
                <div className="space-y-5">
                    {/* ── 1. Name and photo ─────────────────────────────── */}
                    <FormCard
                        wide
                        icon={<BasicIcon />}
                        title={t('employees.sectionBasic')}
                        description={t('employees.sectionBasicHelp')}
                    >
                        {/* Photo on the left like the ID card it feeds; name fields beside it. */}
                        <div className="flex flex-col gap-5 md:col-span-2 lg:flex-row xl:col-span-3">
                            <div className="flex shrink-0 flex-col items-center gap-2 rounded-card border border-(--app-border) bg-(--app-surface-muted) p-4 lg:w-48">
                                <span className={`${labelCls} self-start`}>{t('employees.photo')}</span>
                                {showCurrentPhoto && employee.photo_url ? (
                                    <img
                                        src={employee.photo_url}
                                        alt=""
                                        className="h-32 w-26 rounded-lg border border-(--app-border) object-cover"
                                    />
                                ) : photoPreview ? (
                                    <div className="relative">
                                        <img
                                            src={photoPreview}
                                            alt=""
                                            className="h-32 w-26 rounded-lg border border-blue-200 object-cover dark:border-blue-700"
                                        />
                                        <button
                                            type="button"
                                            onClick={clearNewPhoto}
                                            aria-label={t('employees.removePhoto')}
                                            title={t('employees.removePhoto')}
                                            className={buttonClassName({ variant: 'destructive', size: 'sm', className: 'absolute -top-2 -right-2 w-6' })}
                                        >
                                            ×
                                        </button>
                                    </div>
                                ) : (
                                    <div className="flex h-32 w-26 items-center justify-center rounded-lg border-2 border-dashed border-(--app-border-strong) bg-(--app-surface) text-(--app-muted-foreground)">
                                        <BasicIcon />
                                    </div>
                                )}

                                {form.data.remove_photo ? (
                                    <div className="w-full rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-center dark:border-red-800 dark:bg-red-950">
                                        <p className="text-xs text-red-700 dark:text-red-300">{t('employees.photoWillBeRemoved')}</p>
                                        <button
                                            type="button"
                                            onClick={toggleRemovePhoto}
                                            className={actionLinkClassName({ tone: 'danger' })}
                                        >
                                            {t('common.undo')}
                                        </button>
                                    </div>
                                ) : (
                                    <>
                                        <input
                                            ref={photoInputRef}
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            onChange={handlePhotoChange}
                                            className="sr-only"
                                            aria-label={t('employees.photo')}
                                        />
                                        <div className="flex flex-wrap items-center justify-center gap-2">
                                            <button type="button" className={buttonClassName({ variant: 'outline', size: 'sm' })} onClick={() => photoInputRef.current?.click()}>
                                                {t('common.chooseFile')}
                                            </button>
                                            {showCurrentPhoto && (
                                                <button
                                                    type="button"
                                                    onClick={toggleRemovePhoto}
                                                    className={actionLinkClassName({ tone: 'danger' })}
                                                >
                                                    {t('common.remove')}
                                                </button>
                                            )}
                                        </div>
                                        <span className="max-w-full truncate text-xs text-(--app-muted-foreground)" aria-live="polite">
                                            {form.data.photo?.name ?? t('common.noFileChosen')}
                                        </span>
                                    </>
                                )}
                                <p className={`${helpCls} text-center`}>{t('employees.photoHint')}</p>
                                {form.errors.photo && (
                                    <p role="alert" className="text-xs text-red-600 dark:text-red-400">{form.errors.photo}</p>
                                )}
                            </div>

                            <div className="grid min-w-0 flex-1 content-start gap-x-5 gap-y-4 md:grid-cols-2 xl:grid-cols-3">
                                {/*
                                  * The employee number is issued by the Code Rule engine
                                  * at creation and is never editable afterwards, so it
                                  * is shown rather than offered as a field.
                                  */}
                                <Field label={t('employees.employeeNumber')} className="md:col-span-2 xl:col-span-3">
                                    <input
                                        className={inputCls}
                                        value={employee.employee_number}
                                        readOnly
                                        disabled
                                    />
                                </Field>

                                <Field label={t('employees.firstName')} error={form.errors.first_name} required htmlFor="first_name">
                                    <input
                                        id="first_name"
                                        className={inputCls}
                                        value={form.data.first_name}
                                        onChange={(e) => form.setData('first_name', e.target.value)}
                                    />
                                </Field>

                                <Field label={t('employees.middleName')} error={form.errors.middle_name} htmlFor="middle_name">
                                    <input
                                        id="middle_name"
                                        className={inputCls}
                                        value={form.data.middle_name}
                                        onChange={(e) => form.setData('middle_name', e.target.value)}
                                    />
                                </Field>

                                <Field label={t('employees.lastName')} error={form.errors.last_name} required htmlFor="last_name">
                                    <input
                                        id="last_name"
                                        className={inputCls}
                                        value={form.data.last_name}
                                        onChange={(e) => form.setData('last_name', e.target.value)}
                                    />
                                </Field>

                                <Field label={t('employees.fullNameEn')} error={form.errors.name_en} className="md:col-span-2 xl:col-span-3" htmlFor="name_en">
                                    <input
                                        id="name_en"
                                        className={inputCls}
                                        placeholder={t('employees.fullNameEnPlaceholder')}
                                        value={form.data.name_en}
                                        onChange={(e) => form.setData('name_en', e.target.value)}
                                    />
                                </Field>
                            </div>
                        </div>
                    </FormCard>

                    {/* ── 2. Personal details ───────────────────────────── */}
                    <FormCard
                        wide
                        icon={<PersonalIcon />}
                        title={t('employees.sectionPersonal')}
                        description={t('employees.sectionPersonalHelp')}
                    >
                        <Field label={t('employees.gender')} error={form.errors.gender} htmlFor="gender">
                            <select
                                id="gender"
                                className={inputCls}
                                value={form.data.gender}
                                onChange={(e) => form.setData('gender', e.target.value)}
                            >
                                <option value="">{t('employees.selectGender')}</option>
                                <option value="male">{t('employees.male')}</option>
                                <option value="female">{t('employees.female')}</option>
                            </select>
                        </Field>

                        <Field label={t('employees.dateOfBirth')} error={form.errors.date_of_birth} htmlFor="date_of_birth">
                            <BirthDatePicker id="date_of_birth" value={form.data.date_of_birth} onChange={(iso) => form.setData('date_of_birth', iso)} invalid={Boolean(form.errors.date_of_birth)} />
                        </Field>

                        <Field label={t('employees.nationalId')} error={form.errors.national_id} htmlFor="national_id">
                            <input
                                id="national_id"
                                className={inputCls}
                                placeholder="XXXX XXXX XXXX XXXX"
                                inputMode="numeric"
                                value={formatNationalId(form.data.national_id)}
                                onChange={(e) => handleNationalIdChange(e.target.value)}
                                maxLength={19}
                            />
                            {!canViewSensitive && employee.has_national_id && (
                                <p className={helpCls}>{t('employees.nationalIdOnRecordHint')}</p>
                            )}
                        </Field>

                        <Field label={t('employees.pensionNumber')} error={form.errors.pension_number} htmlFor="pension_number">
                            <input
                                id="pension_number"
                                className={inputCls}
                                maxLength={50}
                                autoComplete="off"
                                placeholder={t('employees.pensionNumberPlaceholder')}
                                value={form.data.pension_number}
                                onChange={(e) => form.setData('pension_number', e.target.value)}
                            />
                        </Field>

                        <Field label={t('employees.nationalityAm')} error={form.errors.nationality} htmlFor="nationality">
                            <input
                                id="nationality"
                                className={inputCls}
                                maxLength={100}
                                placeholder={t('employees.nationalityAmPlaceholder')}
                                value={form.data.nationality}
                                onChange={(e) => form.setData('nationality', e.target.value)}
                            />
                        </Field>

                        <Field label={t('employees.nationalityEn')} error={form.errors.nationality_en} htmlFor="nationality_en">
                            <input
                                id="nationality_en"
                                className={inputCls}
                                maxLength={100}
                                lang="en"
                                placeholder={t('employees.nationalityEnPlaceholder')}
                                value={form.data.nationality_en}
                                onChange={(e) => form.setData('nationality_en', e.target.value)}
                            />
                        </Field>

                        {/* Sensitive: offered only to an editor allowed to see it; others keep the stored value. */}
                        {canViewSensitive && (
                            <Field label={t('employees.ethnicity')} error={form.errors.ethnicity} help={t('employees.ethnicityHint')} htmlFor="ethnicity">
                                <input
                                    id="ethnicity"
                                    className={inputCls}
                                    maxLength={100}
                                    placeholder={t('employees.ethnicityPlaceholder')}
                                    value={form.data.ethnicity}
                                    onChange={(e) => form.setData('ethnicity', e.target.value)}
                                />
                            </Field>
                        )}
                    </FormCard>

                    {/* ── 3. Contact Information ────────────────────────── */}
                    <FormCard
                        wide
                        icon={<ContactIcon />}
                        title={t('employees.sectionContact')}
                        description={t('employees.sectionContactHelp')}
                    >
                        <Field label={t('employees.phone')} error={form.errors.phone} htmlFor="phone">
                            <input
                                id="phone"
                                className={inputCls}
                                placeholder="+251 9XX XXX XXX"
                                value={form.data.phone}
                                onChange={(e) => form.setData('phone', e.target.value)}
                            />
                        </Field>

                        <Field label={t('employees.email')} error={form.errors.email} htmlFor="email">
                            <input
                                id="email"
                                className={inputCls}
                                type="email"
                                placeholder="employee@example.com"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                            />
                        </Field>

                        <Field
                            label={t('employees.address')}
                            error={form.errors.address}
                            className="md:col-span-2 xl:col-span-1"
                            htmlFor="address"
                        >
                            <textarea
                                id="address"
                                className={`${inputCls} min-h-10 py-2`}
                                rows={1}
                                maxLength={500}
                                placeholder={t('employees.addressPlaceholder')}
                                value={form.data.address}
                                onChange={(e) => form.setData('address', e.target.value)}
                            />
                        </Field>
                    </FormCard>

                    {/* ── 4. Employment Information ─────────────────────── */}
                    <FormCard
                        wide
                        icon={<EmploymentIcon />}
                        title={t('employees.sectionEmployment')}
                        description={t('employees.sectionEmploymentHelp')}
                    >
                        <Field
                            label={t('employees.employmentType')}
                            error={form.errors.employment_type}
                            htmlFor="employment_type"
                        >
                            <select
                                id="employment_type"
                                className={inputCls}
                                value={form.data.employment_type}
                                onChange={(e) => form.setData('employment_type', e.target.value)}
                            >
                                <option value="">{t('employees.employmentTypePlaceholder')}</option>
                                {EMPLOYMENT_TYPES.map((type) => (
                                    <option key={type} value={type}>
                                        {t(`employees.employmentType_${type}`)}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label={t('employees.systemStatus')} error={form.errors.status} required htmlFor="status">
                            <select
                                id="status"
                                className={inputCls}
                                value={form.data.status}
                                onChange={(e) => form.setData('status', e.target.value)}
                            >
                                <option value="active">{t('employees.active')}</option>
                                <option value="draft">{t('employees.draft')}</option>
                                <option value="suspended">{t('employees.suspended')}</option>
                                <option value="transferred">{t('employees.transferred')}</option>
                                <option value="retired">{t('employees.retired')}</option>
                                <option value="terminated">{t('employees.terminated')}</option>
                            </select>
                        </Field>

                        {/*
                          * Current placement is read-only here on purpose. The
                          * update endpoint accepts no organization, unit or
                          * position field — moving an employee runs through the
                          * Transfers workflow, which keeps the assignment
                          * history and the position-occupancy rules intact.
                          */}
                        <div className="md:col-span-2 xl:col-span-3">
                            <div className="rounded-card border border-(--app-border) bg-(--app-surface-muted) p-4">
                                <dl className="grid gap-4 sm:grid-cols-3">
                                    <ReadOnlyValue
                                        label={t('employees.currentOrganization')}
                                        value={assignedOrganization
                                            ? localizedName(assignedOrganization.name_en, assignedOrganization.name_am, locale)
                                            : '—'}
                                    />
                                    <ReadOnlyValue
                                        label={t('employees.columnPosition')}
                                        value={assignedPosition
                                            ? localizedName(assignedPosition.title_en, assignedPosition.title_am, locale)
                                            : t('employees.noPosition')}
                                    />
                                    <ReadOnlyValue
                                        label={t('employees.employeeNumber')}
                                        value={employee.employee_number}
                                    />
                                </dl>
                            </div>
                        </div>
                    </FormCard>

                    <EmployeeStatisticsSection
                        data={form.data}
                        errors={form.errors}
                        set={setStatistics}
                        educationLevels={educationLevels}
                        canViewSensitive={canViewSensitive}
                    />

                    {/* ── 5. Emergency Contact ──────────────────────────── */}
                    <FormCard
                        wide
                        icon={<EmergencyIcon />}
                        title={t('employees.sectionEmergency')}
                        description={t('employees.sectionEmergencyHelp')}
                    >
                        <Field
                            label={t('employees.emergencyContactNameAm')}
                            error={form.errors.emergency_contact_name}
                            htmlFor="emergency_contact_name"
                        >
                            <input
                                id="emergency_contact_name"
                                className={inputCls}
                                maxLength={255}
                                value={form.data.emergency_contact_name}
                                onChange={(e) => form.setData('emergency_contact_name', e.target.value)}
                            />
                        </Field>

                        <Field
                            label={t('employees.emergencyContactNameEn')}
                            error={form.errors.emergency_contact_name_en}
                            htmlFor="emergency_contact_name_en"
                        >
                            <input
                                id="emergency_contact_name_en"
                                className={inputCls}
                                maxLength={255}
                                lang="en"
                                placeholder={t('employees.emergencyContactNameEnPlaceholder')}
                                value={form.data.emergency_contact_name_en}
                                onChange={(e) => form.setData('emergency_contact_name_en', e.target.value)}
                            />
                        </Field>

                        <Field
                            label={t('employees.emergencyContactPhone')}
                            error={form.errors.emergency_contact_phone}
                            htmlFor="emergency_contact_phone"
                        >
                            <input
                                id="emergency_contact_phone"
                                className={inputCls}
                                maxLength={50}
                                placeholder="+251 9XX XXX XXX"
                                value={form.data.emergency_contact_phone}
                                onChange={(e) => form.setData('emergency_contact_phone', e.target.value)}
                            />
                        </Field>
                    </FormCard>
                </div>

                <FormActions
                    processing={form.processing}
                    cancelHref={route('employees.show', employee.id)}
                    saveLabel={t('employees.saveEmployee')}
                    onSaveAndView={saveAndView}
                />
            </form>
        </AuthenticatedLayout>
    );
}
