/** Props of the court's work unit page (Admin\WorkUnitController, ADR 0049). */

export interface BilingualName {
    id?: string;
    name_en: string | null;
    name_am: string | null;
}

/** The court's job positions (CourtWorkUnitMember::POSITIONS), by part of its structure. */
export type CourtResponsibility =
    | 'presiding_judge' | 'bench_chair' | 'judge'
    | 'bench_service_lead' | 'registrar' | 'court_clerk' | 'bench_assistant' | 'reception'
    | 'information_lead' | 'information_verifier' | 'records_officer' | 'data_encoder';

export type CourtPositionGroup = 'bench' | 'bench_services' | 'information';

/** An employee of the court's work unit (WorkUnitController::employeeRef). */
export interface WorkUnitEmployee {
    id: string;
    name: string | null;
    name_en: string | null;
    employee_number: string | null;
    unit: BilingualName | null;
    position: BilingualName | null;
}

export interface WorkUnitMemberRow {
    id: string;
    responsibility: CourtResponsibility;
    effective_from: string | null;
    employee: WorkUnitEmployee | null;
    has_account: boolean;
    is_self: boolean;
}

export interface WorkUnitEndedRow {
    id: string;
    responsibility: CourtResponsibility;
    effective_from: string | null;
    effective_to: string | null;
    end_reason: string | null;
    employee: { name: string | null; name_en: string | null; employee_number: string | null } | null;
}

export interface WorkUnitSummary {
    id: string;
    status: 'active' | 'inactive';
    organization: BilingualName | null;
    unit: BilingualName | null;
    staff_in_unit: number;
    problems: string[];
}

/** A work unit offered when choosing the court's (WorkUnitController::units). */
export interface WorkUnitChoice {
    id: string;
    name_en: string | null;
    name_am: string | null;
    parent_en: string | null;
    parent_am: string | null;
}

export interface WorkUnitIndexProps {
    work_unit: WorkUnitSummary | null;
    members: WorkUnitMemberRow[];
    ended: WorkUnitEndedRow[];
    options: {
        organizations: Required<BilingualName>[];
        responsibilities: CourtResponsibility[];
        position_groups: Partial<Record<CourtPositionGroup, CourtResponsibility[]>>;
    };
    can: { designate: boolean };
}
