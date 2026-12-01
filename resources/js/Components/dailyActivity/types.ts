export type Named = { name_en: string; name_am: string | null } | null;

export type LogStatus = 'draft' | 'submitted' | 'under_review' | 'returned_for_correction' | 'resubmitted' | 'approved';

export type DayStatus =
    | 'required' | 'draft' | 'submitted' | 'approved' | 'returned' | 'missing'
    | 'leave' | 'public_holiday' | 'weekend' | 'not_employed' | 'not_assigned' | 'future' | 'not_tracked';

export type ActivityItem = {
    id?: string;
    activity_category: string | null;
    position_service_id: string | null;
    /** EPMS: the employee's own KPI item this activity is evidence for. */
    employee_performance_item_id?: string | null;
    /** The main / detailed activity of that KPI's objective the work was done for. */
    objective_activity_id?: string | null;
    position_service?: Named;
    title: string;
    description: string | null;
    output_result: string | null;
    progress_status: string;
    started_at: string | null;
    ended_at: string | null;
    duration_minutes: number | null;
    quantity: string | number | null;
    unit_of_measure: string | null;
    challenge_issue: string | null;
    next_action: string | null;
    reviewer_note?: string | null;
    /** Work execution register: the chosen sub-service and main task. */
    sub_service_id?: string | null;
    task_id?: string | null;
    actual_quality?: string | number | null;
    /** Read-only, from the server. */
    sub_service?: CodedName;
    task?: CodedName;
    standard?: TaskStandardView | null;
    scores?: TaskScores | null;
};

export type CodedName = ({ code: string; name_en: string; name_am: string | null }) | null;

/** A task standard as the employee sees it: read-only master data. */
export type TaskStandardView = {
    version_no: number | null;
    standard_measure: string | null;
    bpr_reference: string | null;
    planned_quantity: string | null;
    quantity_unit: string | null;
    planned_time_minutes: string | null;
    planned_quality: string | null;
    quality_unit: string | null;
    quality_measure: string | null;
    quality_source: 'employee' | 'reviewer';
};

/** Server-calculated performance, percent, unrounded to 4 decimals. */
export type TaskScores = { quantity: string | null; time: string | null; quality: string | null; task: string | null };

/** Position service → sub-service → main task → standard in force on the date. */
export type WorkStructure = {
    id: string;
    code: string;
    name_en: string;
    name_am: string | null;
    sub_services: {
        id: string;
        code: string;
        name_en: string;
        name_am: string | null;
        tasks: { id: string; code: string; name_en: string; name_am: string | null; standard: TaskStandardView | null }[];
    }[];
}[];

export type Attachment = {
    id: string;
    item_id: string | null;
    original_name: string;
    mime_type: string;
    file_size: number;
    uploaded_at: string | null;
    download_url: string;
};

export type HistoryEntry = {
    id: string;
    action: string;
    from_status: string | null;
    to_status: string | null;
    actor: string | null;
    comment: string | null;
    created_at: string | null;
    items: ActivityItem[] | null;
};

export type EmployeeRef = { id: string; employee_number: string; full_name: string; name_en: string | null } | null;

export type LogSummary = {
    id: string;
    activity_date: string;
    status: LogStatus;
    is_late: boolean;
    submitted_at: string | null;
    reviewed_at: string | null;
    reviewer: string | null;
    items_count: number;
    employee: EmployeeRef;
    organization: Named;
    organization_unit: Named;
    position: Named;
};

export type LogDetail = LogSummary & {
    late_reason: string | null;
    review_comment: string | null;
    first_submitted_at: string | null;
    submission_count: number;
    submitted_by: string | null;
    reopened_at: string | null;
    reopened_by: string | null;
    reopen_reason: string | null;
    /** Minutes recorded on the day's activities, and the working time of the employee's day (null: no hours entered). */
    reported_minutes?: number;
    work_minutes?: number | null;
    items: ActivityItem[];
    attachments: Attachment[];
    history: HistoryEntry[];
};

export type PaginationMetaData = {
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    per_page?: number;
};

export type PageLink = { url: string | null; label: string; active: boolean };

export type Paginated<T> = { data: T[]; meta: PaginationMetaData; links: PageLink[] };

export type Option = { id: string; name_en: string; name_am: string | null };

/** A KPI item of the employee's agreement, with the main / detailed activities of its objective (ADR 0019). */
export type KpiOption = Option & { unit?: string | null; activities?: { id: string; title: string; time_minutes: number | null }[] };

export type FilterOptions = {
    organizations: Option[];
    units: Option[];
    positions: Option[];
    services: Option[];
    statuses?: string[];
};

export type ManagementAbilities = {
    viewRegister: boolean;
    review: boolean;
    viewReports: boolean;
    export: boolean;
    manageSettings: boolean;
    manageReviewers: boolean;
};
