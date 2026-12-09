<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Module feature flags
    |--------------------------------------------------------------------------
    |
    | Modules that exist in the codebase but are NOT part of the current
    | production scope. While a flag is false the module's routes answer 404,
    | its navigation and provider-portal entries are hidden and no provider is
    | treated as offering the service. Code, tables and data are kept intact.
    |
    | transport   — Transport Management: live (docs/transport-provider-module.md).
    |               FEATURE_TRANSPORT=false switches it off again without
    |               touching its data.
    */
    'transport' => (bool) env('FEATURE_TRANSPORT', true),
    // service_monitoring — Service Delivery Monitoring & Support (docs/service-monitoring.md).
    'service_monitoring' => (bool) env('FEATURE_SERVICE_MONITORING', true),
    // letters — official correspondence: registry, templates, numbering (ADR 0037, docs/letters.md).
    'letters' => (bool) env('FEATURE_LETTERS', true),
    // reporting - Institutional Reporting & Compliance: narrative reports, schedules, review (Modules/Reporting/README.md).
    'reporting' => (bool) env('FEATURE_REPORTING', true),
    // leave - employee leave: requests, approval, balances and the legal figures (ADR 0039, Modules/Leave/README.md).
    'leave' => (bool) env('FEATURE_LEAVE', true),
    // work_experience - recorded work experience and the certificate employees ask for (ADR 0040, Modules/WorkExperience/README.md).
    'work_experience' => (bool) env('FEATURE_WORK_EXPERIENCE', true),
    // personnel_files - personnel files: scanned documents, the paper's movements and the central archive (ADR 0059, Modules/PersonnelFiles/README.md).
    'personnel_files' => (bool) env('FEATURE_PERSONNEL_FILES', true),
    // hr_audit - human resource audit: plans, audits, findings, follow-up and automatic checks (ADR 0070, Modules/HrAudit/README.md).
    'hr_audit' => (bool) env('FEATURE_HR_AUDIT', true),
    // attendance - employee attendance: devices, check-ins, the calculated day, corrections (ADR 0062, Modules/Attendance/README.md).
    'attendance' => (bool) env('FEATURE_ATTENDANCE', true),
    // face_verification - employee face verification: consent, enrolment, one-to-one checks with a head-turn challenge (ADR 0063, Modules/FaceVerification/README.md).
    // The pages exist with this on; checks run only once an administrator switches the module's own setting on.
    'face_verification' => (bool) env('FEATURE_FACE_VERIFICATION', true),
    // pay - pay and benefits: the salary scale, pay lines, allowances and the rates (ADR 0054, Modules/Pay/README.md).
    'pay' => (bool) env('FEATURE_PAY', true),
    // knowledge_sharing - employees and institutions share knowledge; the central institution approves it (ADR 0068, Modules/KnowledgeSharing/README.md).
    'knowledge_sharing' => (bool) env('FEATURE_KNOWLEDGE_SHARING', true),
    // training - training: needs rounds, the yearly plan, sessions, participants and the report (ADR 0069, Modules/Training/README.md).
    'training' => (bool) env('FEATURE_TRAINING', true),

    /*
    | structural_reporting — supervisor resolution from the organization
    | structure (ADR 0025, docs/reporting-lines.md). On (the default since
    | 2026-12-01): the immediate supervisor of an employee is whoever holds
    | the position marked as the head of their unit; that answer is asked
    | first by every workflow that needs a direct supervisor (leave, field
    | work, daily activity, assessments, EPMS) and the reviewer assignments
    | remain the fallback when the structure cannot name anyone. Off: the
    | explicit reviewer assignments only. The reporting-line pages and
    | diagnostics work either way.
    */
    'structural_reporting' => (bool) env('FEATURE_STRUCTURAL_REPORTING', true),

    /*
    | Staged rollout inside Transport (docs/transport/production-readiness.md).
    | Each sub-feature can be switched independently for a pilot; the core
    | boarding flow (QR, trips, manifests, reports) follows the module flag.
    |
    | transport_nfc        — NFC boarding through the device API and the portal.
    | transport_offline    — offline boarding sync (NEEDS_POLICY_DECISION_OFFLINE_BOARDING).
    | transport_settlement — contracts, invoices, statements and reconciliation.
    | transport_gps        — vehicle position reports from devices.
    */
    'transport_nfc' => (bool) env('FEATURE_TRANSPORT_NFC', false),
    'transport_offline' => (bool) env('FEATURE_TRANSPORT_OFFLINE', false),
    'transport_settlement' => (bool) env('FEATURE_TRANSPORT_SETTLEMENT', true),
    'transport_gps' => (bool) env('FEATURE_TRANSPORT_GPS', false),

    /*
    | Route-name prefixes owned by each gated module.
    */
    'route_prefixes' => [
        'transport' => ['transport.', 'provider.portal.transport.', 'api.transport.'],
        'transport_settlement' => [
            'transport.contracts.', 'transport.invoices.', 'transport.settlements.',
            'provider.portal.transport.invoices.', 'provider.portal.transport.settlements.',
        ],
        'transport_gps' => ['api.transport.positions.'],
        'service_monitoring' => ['service-monitoring.'],
        'letters' => ['letters.'],
        'reporting' => ['reporting.'],
        'leave' => ['leave.', 'employee.leave.'],
        'work_experience' => ['work-experience.', 'employee.work-experience.'],
        'personnel_files' => ['personnel-files.'],
        'hr_audit' => ['hr-audit.'],
        'attendance' => ['attendance.', 'employee.attendance.', 'api.attendance.'],
        'face_verification' => ['face-verification.', 'employee.face.', 'attendance.face-kiosk', 'api.attendance.face.'],
        'pay' => ['pay.', 'employee.pay.'],
        'knowledge_sharing' => ['knowledge-sharing.'],
        'training' => ['training.', 'employee.training.'],
    ],

    /*
    | Provider service codes owned by each gated module.
    */
    'service_codes' => [
        'transport' => ['transport'],
    ],
];
