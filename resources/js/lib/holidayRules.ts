// Movable holidays worked out each year (App\Services\Calendar\MovableHolidays).
export const HOLIDAY_RULES = [
    { value: 'genna', labelKey: 'cafeteria.holidayRuleGenna' },
    { value: 'siklet', labelKey: 'cafeteria.holidayRuleSiklet' },
    { value: 'fasika', labelKey: 'cafeteria.holidayRuleFasika' },
    { value: 'eid_al_fitr', labelKey: 'cafeteria.holidayRuleEidAlFitr' },
    { value: 'eid_al_adha', labelKey: 'cafeteria.holidayRuleEidAlAdha' },
    { value: 'mawlid', labelKey: 'cafeteria.holidayRuleMawlid' },
] as const;

export function holidayRepeatsKey(holiday: { is_recurring: boolean; recurrence_type: string | null }): string {
    if (!holiday.is_recurring) return 'cafeteria.holidayRepeatsOnce';
    if (holiday.recurrence_type === 'computed') return 'cafeteria.holidayRepeatsComputed';
    if (holiday.recurrence_type === 'ethiopian') return 'cafeteria.holidayRepeatsEthiopian';
    return 'cafeteria.holidayRepeatsGregorian';
}
