<?php

use App\Providers\AppServiceProvider;
use App\Providers\BackboneServiceProvider;
use App\Providers\IntelligenceServiceProvider;
use App\Providers\ServiceModuleServiceProvider;
use Modules\Assessment\Providers\AssessmentServiceProvider;
use Modules\Attendance\Providers\AttendanceServiceProvider;
use Modules\Cafeteria\Providers\CafeteriaServiceProvider;
use Modules\Communication\Providers\CommunicationServiceProvider;
use Modules\Court\Providers\CourtServiceProvider;
use Modules\DailyWork\Providers\DailyWorkServiceProvider;
use Modules\Discipline\Providers\DisciplineServiceProvider;
use Modules\Entitlements\Providers\EntitlementsServiceProvider;
use Modules\FaceVerification\Providers\FaceVerificationServiceProvider;
use Modules\Feedback\Providers\FeedbackServiceProvider;
use Modules\FieldWork\Providers\FieldWorkServiceProvider;
use Modules\Grievance\Providers\GrievanceServiceProvider;
use Modules\HrAudit\Providers\HrAuditServiceProvider;
use Modules\IdCards\Providers\IdCardsServiceProvider;
use Modules\KnowledgeSharing\Providers\KnowledgeSharingServiceProvider;
use Modules\Leave\Providers\LeaveServiceProvider;
use Modules\Letters\Providers\LettersServiceProvider;
use Modules\Pay\Providers\PayServiceProvider;
use Modules\Performance\Providers\PerformanceServiceProvider;
use Modules\PersonnelFiles\Providers\PersonnelFilesServiceProvider;
use Modules\Providers\Providers\ProvidersServiceProvider;
use Modules\PublicComplaints\Providers\PublicComplaintsServiceProvider;
use Modules\PublicSite\Providers\PublicSiteServiceProvider;
use Modules\Reception\Providers\ReceptionServiceProvider;
use Modules\Recruitment\Providers\RecruitmentServiceProvider;
use Modules\Reporting\Providers\ReportingServiceProvider;
use Modules\ServiceFeedback\Providers\ServiceFeedbackServiceProvider;
use Modules\ServiceMonitoring\Providers\ServiceMonitoringServiceProvider;
use Modules\TipOffs\Providers\TipOffsServiceProvider;
use Modules\Training\Providers\TrainingServiceProvider;
use Modules\Transfer\Providers\TransferServiceProvider;
use Modules\Transport\Providers\TransportServiceProvider;
use Modules\WorkExperience\Providers\WorkExperienceServiceProvider;

return [
    AppServiceProvider::class,
    BackboneServiceProvider::class,
    // After the backbone: fills its registries and contract ports.
    ServiceModuleServiceProvider::class,
    EntitlementsServiceProvider::class,
    IntelligenceServiceProvider::class,
    // Business modules under Modules/ (ADR 0017): each wires only itself.
    ProvidersServiceProvider::class,
    CafeteriaServiceProvider::class,
    TransportServiceProvider::class,
    DailyWorkServiceProvider::class,
    CommunicationServiceProvider::class,
    AssessmentServiceProvider::class,
    PerformanceServiceProvider::class,
    GrievanceServiceProvider::class,
    DisciplineServiceProvider::class,
    FieldWorkServiceProvider::class,
    ServiceMonitoringServiceProvider::class,
    ReceptionServiceProvider::class,
    FeedbackServiceProvider::class,
    // ADR 0032: the three public submission types, each its own module.
    ServiceFeedbackServiceProvider::class,
    TipOffsServiceProvider::class,
    PublicComplaintsServiceProvider::class,
    LettersServiceProvider::class,
    // Institutional Reporting & Compliance (Modules/Reporting/README.md): the module's single entry point.
    ReportingServiceProvider::class,
    // Employee leave (ADR 0039). After DailyWork: it asks DailyWork's contract who an employee's manager is.
    LeaveServiceProvider::class,
    WorkExperienceServiceProvider::class,
    KnowledgeSharingServiceProvider::class,
    PersonnelFilesServiceProvider::class,
    // Human resource audit (ADR 0070): the audit unit's plans, audits, findings and automatic checks.
    HrAuditServiceProvider::class,
    // Employee attendance (ADR 0062). After DailyWork, Leave and IdCards: it reads their contracts.
    AttendanceServiceProvider::class,
    // Employee face verification (ADR 0063). Attendance's face kiosk reads its contract.
    FaceVerificationServiceProvider::class,
    PayServiceProvider::class,
    // Training (ADR 0069): needs rounds, the yearly plan, sessions and participants.
    TrainingServiceProvider::class,
    PublicSiteServiceProvider::class,
    RecruitmentServiceProvider::class,
    TransferServiceProvider::class,
    CourtServiceProvider::class,
    // ID cards, card requests, printing, the public ID checker and NFC (ADR 0056); fills the Core's credential contracts.
    IdCardsServiceProvider::class,
];
