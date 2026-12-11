import { formatDateDisplay } from '@/lib/calendar/dateFormat';

export type CardEmployee = {
    full_name?: string | null;
    full_name_am?: string | null;
    name_en?: string | null;
    metadata?: { name_en?: string | null; name_am?: string | null } | null;
    gender?: string | null;
    date_of_birth?: string | null;
    nationality?: string | null;
    employment_type?: string | null;
    photo_url?: string | null;
    employee_number?: string | null;
    emergency_contact_name?: string | null;
    emergency_contact_phone?: string | null;
};

const present = (...values: (string | null | undefined)[]) => values.find((value) => value?.trim());

/**
 * Card fields shared by screen, print, browser PNG and Save as PDF, for both
 * faces: a template may print any field on either face.
 */
export function mapCardEmployee(card: { card_number: string; expires_at?: string | null; employee?: CardEmployee | null }) {
    const employee = card.employee;
    const birthDate = employee?.date_of_birth?.slice(0, 10);
    // The date as the server wrote it, in its own time zone: the day the card prints.
    const validDate = card.expires_at?.slice(0, 10);
    // Fixed language and UTC keep the English row independent of UI locale and time zone.
    const english = (date?: string) => date
        ? new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
            day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC',
        })
        : undefined;

    return {
        cardNumber: card.card_number,
        fullName: present(employee?.name_en, employee?.metadata?.name_en, employee?.full_name),
        fullNameAm: present(employee?.full_name_am, employee?.metadata?.name_am, employee?.full_name, employee?.name_en),
        gender: employee?.gender,
        dateOfBirth: english(birthDate),
        dateOfBirthAm: birthDate ? formatDateDisplay(birthDate, 'ethiopian', 'am') : undefined,
        nationality: employee?.nationality,
        employmentStatus: employee?.employment_type,
        // The holder's phone, email and address are never card fields (ADR 0074).
        validUntil: english(validDate),
        validUntilAm: validDate ? formatDateDisplay(validDate, 'ethiopian', 'am') : undefined,
        employeeNumber: employee?.employee_number,
        emergencyContactName: employee?.emergency_contact_name,
        emergencyContactPhone: employee?.emergency_contact_phone,
        photoUrl: employee?.photo_url,
    };
}
