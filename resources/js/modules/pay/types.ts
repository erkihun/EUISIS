export interface Bilingual {
    name_en?: string | null;
    name_am?: string | null;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface EmployeeRef extends Bilingual {
    id: string;
    employee_number: string | null;
}

export interface OrgRef extends Bilingual {
    id: string;
}

export type PayReason = 'hire' | 'promotion' | 'step_increment' | 'demotion' | 'scale_change' | 'correction' | 'secondment' | 'other';

export type ScaleStatus = 'draft' | 'active' | 'retired';

export interface PayTypeRow extends Bilingual {
    id: string;
    code: string;
    calc_method: 'fixed' | 'percent';
    default_amount: string | null;
    default_percent: string | null;
    is_taxable: boolean;
    is_pensionable: boolean;
    is_active: boolean;
    is_system: boolean;
    sort_order: number;
    in_use?: boolean;
}

export interface PayRecordRow {
    id: string;
    organization: OrgRef | null;
    scale: { id: string; name: string } | null;
    grade: string | null;
    step_no: number | null;
    basic_salary: string;
    currency: string;
    effective_from: string;
    effective_to: string | null;
    reason: PayReason;
    notes: string | null;
}

export interface PayAllowanceRow {
    id: string;
    type: PayTypeRow | null;
    amount: string | null;
    percent: string | null;
    monthly: string | null;
    effective_from: string;
    effective_to: string | null;
    notes: string | null;
}

export interface PayEstimate {
    basic: string;
    allowances: { type_id: string; code: string; name_en: string; name_am: string; amount: string; taxable: boolean; pensionable: boolean }[];
    allowances_total: string;
    gross: string;
    pension_base: string;
    taxable: string;
    pension_employee: string | null;
    pension_employer: string | null;
    tax: string | null;
    net: string | null;
    rates_set: boolean;
}

export interface ScaleStep {
    id?: string;
    step_no: number;
    basic_salary: string;
}

export interface PayScaleRow {
    id: string;
    name: string;
    legal_reference: string | null;
    notes: string | null;
    effective_from: string;
    effective_to: string | null;
    status: ScaleStatus;
    is_confirmed: boolean;
    figures_locked: boolean;
    steps_count: number | null;
    /** Keyed by grade; only on the selected scale. */
    grades: Record<string, ScaleStep[]> | null;
    /** The formula the steps were generated from, when they were. */
    formula: ScaleFormula | null;
}

export type ScaleIncreaseMode = 'percent' | 'amount';
export type GradeIncreaseMode = ScaleIncreaseMode | 'step_of_previous';

/** How a scale's steps follow from its starting salary (ScaleGenerator). */
export interface ScaleFormula {
    grade_count: number;
    steps_per_grade: number;
    first_step_no: number;
    base_salary: number;
    step_mode: ScaleIncreaseMode;
    step_value: number;
    grade_mode: GradeIncreaseMode;
    grade_value: number;
    round_to: number;
    /** Extra segments: a grade that restarts from its own base with its own step increase. */
    segments: ScaleSegment[];
}

export interface ScaleSegment {
    start_grade: number;
    base_salary: number;
    step_value: number;
}

export interface TaxBracket {
    from: number | string;
    to: number | string | null;
    rate: number | string;
    deduction: number | string;
}

export interface PayRates {
    pension_employee_percent: number | null;
    pension_employer_percent: number | null;
    tax_brackets: TaxBracket[];
}
