<?php

declare(strict_types=1);

namespace App\Enums;

enum AuditEventType: string
{
    // Written only by the earlier Field Work implementation; kept so audit rows
    // it may have produced still load. Current events: FieldWork* below.
    case LegacyFieldWorkCreated = 'field_work_created';
    case LegacyFieldWorkSubmitted = 'field_work_submitted';
    case LegacyFieldWorkApproved = 'field_work_approved';
    case LegacyFieldWorkReturned = 'field_work_returned';
    case LegacyFieldWorkRejected = 'field_work_rejected';
    case LegacyFieldWorkCompleted = 'field_work_completed';
    case LegacyFieldWorkCheckInRecorded = 'field_work_check_in_recorded';
    case LegacyFieldWorkCheckOutRecorded = 'field_work_check_out_recorded';
    case BackupStatusViewed = 'BACKUP_STATUS_VIEWED';
    case BackupStarted = 'BACKUP_STARTED';
    case BackupCompleted = 'BACKUP_COMPLETED';
    case BackupFailed = 'BACKUP_FAILED';
    case BackupVerificationStarted = 'BACKUP_VERIFICATION_STARTED';
    case BackupVerified = 'BACKUP_VERIFIED';
    case BackupVerificationFailed = 'BACKUP_VERIFICATION_FAILED';
    case RestoreTestStarted = 'RESTORE_TEST_STARTED';
    case RestoreTestPassed = 'RESTORE_TEST_PASSED';
    case RestoreTestFailed = 'RESTORE_TEST_FAILED';
    case RestoreRequested = 'RESTORE_REQUESTED';
    case RestoreReviewed = 'RESTORE_REVIEWED';
    case RestoreApproved = 'RESTORE_APPROVED';
    case RestoreRejected = 'RESTORE_REJECTED';
    case RestoreCancelled = 'RESTORE_CANCELLED';
    case ProductionRestoreAuthorized = 'PRODUCTION_RESTORE_AUTHORIZED';
    case ProductionRestoreStarted = 'PRODUCTION_RESTORE_STARTED';
    case ProductionRestoreCompleted = 'PRODUCTION_RESTORE_COMPLETED';
    case ProductionRestoreFailed = 'PRODUCTION_RESTORE_FAILED';
    case RetentionCleanup = 'RETENTION_CLEANUP';
    case NfcEvent = 'nfc_event';
    case EmployeeCreated = 'employee_created';
    case EmployeeUpdated = 'employee_updated';
    /** A mistaken registration removed; the full record stays in old_values. */
    case EmployeeDeleted = 'employee_deleted';
    case EmployeeProfileUpdated = 'employee_profile_updated';
    case EmployeeCorrectionRequested = 'employee_correction_requested';
    case NationalIdVerified = 'national_id_verified';
    case NationalIdVerificationFailed = 'national_id_verification_failed';
    case EmployeeCorrectionReviewed = 'employee_correction_reviewed';
    case CardReprintRequired = 'card_reprint_required';
    case CardSnapshotCreated = 'card_snapshot_created';
    case CardReprinted = 'card_reprinted';
    case AssignmentChanged = 'assignment_changed';
    case TransferRequested = 'transfer_requested';
    case TransferSubmitted = 'transfer_submitted';
    case TransferCurrentOrganizationConfirmed = 'transfer_current_organization_confirmed';
    case TransferReceivingOrganizationConfirmed = 'transfer_receiving_organization_confirmed';
    case TransferApproved = 'transfer_approved';
    case TransferRejected = 'transfer_rejected';
    case TransferCancelled = 'transfer_cancelled';
    case TransferCompleted = 'transfer_completed';
    case OrganizationCreated = 'organization_created';
    case OrganizationUpdated = 'organization_updated';
    case OrganizationDeleted = 'organization_deleted';
    case OrganizationArchived = 'organization_archived';
    case OrganizationDeactivated = 'organization_deactivated';
    case OrganizationLogoUploaded = 'organization_logo_uploaded';
    case OrganizationBrandingUpdated = 'organization_branding_updated';
    case HierarchyPublished = 'hierarchy_published';
    case CardRequested = 'card_requested';
    case CardVerified = 'card_verified';
    case CardApproved = 'card_approved';
    case CardRejected = 'card_rejected';
    case CardCancelled = 'card_cancelled';
    case CardPrinted = 'card_printed';
    case CardPrintedAnytime = 'card.printed_anytime';
    case CardExportedPng = 'card.exported_png';
    case CardPreviewedSvg = 'card.previewed_svg';
    case CardExportedPngServer = 'card.exported_png_server';
    case CardIssued = 'card_issued';
    case CardActivated = 'card_activated';
    case CardLost = 'card_lost';
    case CardDamaged = 'card_damaged';
    case CardSuspended = 'card_suspended';
    case CardReinstated = 'card_reinstated';
    case CardReplaced = 'card_replaced';
    case CardRevoked = 'card_revoked';
    case CardExpired = 'card_expired';
    case PrintBatchCreated = 'print_batch_created';
    case PrintBatchCompleted = 'print_batch_completed';
    case VerificationPerformed = 'verification_performed';
    case EntitlementGranted = 'entitlement_granted';
    case EntitlementRevoked = 'entitlement_revoked';
    case EntitlementOverridden = 'entitlement_overridden';
    case ServiceTransactionRecorded = 'service_transaction_recorded';
    case ServiceAccessBlocked = 'service_access_blocked';
    case ServiceTransactionReversed = 'service_transaction_reversed';
    case ProviderApiDenied = 'provider_api_denied';
    case ExportPerformed = 'export_performed';
    case SecurityEvent = 'security_event';
    case ScopeChanged = 'scope_changed';
    case PermissionChanged = 'permission_changed';

    case UserCreated = 'user_created';
    case UserUpdated = 'user_updated';
    case UserPhotoUpdated = 'user_photo_updated';
    /*
     * Password lifecycle. `PasswordChangeRequired` records an administrator
     * putting an account back into the forced-change state, which is a
     * privileged act worth attributing.
     */
    case UserPasswordChanged = 'user_password_changed';
    case UserPasswordChangeRequired = 'user_password_change_required';
    case UserCreatedWithDefaultPassword = 'user_created_with_default_password';
    case UserLoggedInWithDefaultPassword = 'user_logged_in_with_default_password';
    /*
     * Session lifecycle. Reasons only — never a session id, cookie or token.
     */
    case UserLoggedIn = 'user_logged_in';
    case UserLoggedOut = 'user_logged_out';
    case SessionIdleTimeout = 'session_idle_timeout';
    case SessionRevoked = 'session_revoked';
    /*
     * Password policy events. Never carry a password, hash or reset token.
     */
    case PasswordResetRequested = 'password_reset_requested';
    case PasswordResetCompleted = 'password_reset_completed';
    case TemporaryPasswordAssigned = 'temporary_password_assigned';
    case PasswordCompromisedRejected = 'password_compromised_rejected';
    case PasswordReuseRejected = 'password_reuse_rejected';
    /*
     * Employee Performance Management (EPMS). Scores never change silently.
     */
    case PerformanceCycleCreated = 'performance_cycle_created';
    case PerformanceCycleStatusChanged = 'performance_cycle_status_changed';
    case PerformanceCycleUpdated = 'performance_cycle_updated';
    case StrategicGoalCreated = 'strategic_goal_created';
    case StrategicGoalChanged = 'strategic_goal_changed';
    case StrategicGoalAllocationChanged = 'strategic_goal_allocation_changed';
    case StrategicGoalStatusChanged = 'strategic_goal_status_changed';
    case PerformancePlanCreated = 'performance_plan_created';
    case PerformancePlanStatusChanged = 'performance_plan_status_changed';
    case PerformancePlanVersioned = 'performance_plan_versioned';
    case PerformanceObjectiveChanged = 'performance_objective_changed';
    case PerformanceCascaded = 'performance_cascaded';
    case KpiChanged = 'kpi_changed';
    case KpiTargetChanged = 'kpi_target_changed';
    case KpiPeriodTargetsChanged = 'kpi_period_targets_changed';
    case KpiTargetAmended = 'kpi_target_amended';
    case PerformanceAgreementStatusChanged = 'performance_agreement_status_changed';
    case KpiActualRecorded = 'kpi_actual_recorded';
    case KpiActualVerified = 'kpi_actual_verified';
    case PerformanceEvidenceAdded = 'performance_evidence_added';
    case PerformanceEvidenceVerified = 'performance_evidence_verified';
    case PerformanceReviewChanged = 'performance_review_changed';
    case PerformanceScoreCalculated = 'performance_score_calculated';
    case PerformanceScoreAdjusted = 'performance_score_adjusted';
    case PerformanceCalibrated = 'performance_calibrated';
    case PerformanceResultFinalized = 'performance_result_finalized';
    case PerformanceResultReleased = 'performance_result_released';
    case PerformanceAppealFiled = 'performance_appeal_filed';
    case PerformanceAppealDecided = 'performance_appeal_decided';
    case PerformanceDevelopmentPlanChanged = 'performance_development_plan_changed';
    case PerformanceInstitutionReportSubmitted = 'performance_institution_report_submitted';
    case PerformanceUnitReportSubmitted = 'performance_unit_report_submitted';
    case PerformanceUnitReportReviewed = 'performance_unit_report_reviewed';
    case PerformanceQuarterlyReviewRecorded = 'performance_quarterly_review_recorded';
    case PerformanceInstitutionAssessmentChanged = 'performance_institution_assessment_changed';
    case PerformanceAssessmentComplaintChanged = 'performance_assessment_complaint_changed';
    case PerformanceStrategicPlanChanged = 'performance_strategic_plan_changed';
    case AdminPasswordReset = 'admin_password_reset';
    case DefaultPasswordConfigured = 'default_password_configured';
    case UserDeactivated = 'user_deactivated';
    case UserRestored = 'user_restored';
    case ProfileUpdated = 'profile_updated';
    case ActiveRoleSwitched = 'active_role_switched';
    case ProfilePhotoUpdated = 'profile_photo_updated';
    case UserDeactivationBlockedSelf = 'user_deactivation_blocked_self';
    case UserDeactivationBlockedLastSuperAdmin = 'user_deactivation_blocked_last_super_admin';
    case UserLastSuperAdminRoleRemovalBlocked = 'user_last_super_admin_role_removal_blocked';
    case TemporaryRoleGranted = 'temporary_role_granted';
    case TemporaryRoleEnded = 'temporary_role_ended';
    case RoleCreated = 'role_created';
    case RoleUpdated = 'role_updated';
    case RoleDeleted = 'role_deleted';
    case OrganizationTypeCreated = 'organization_type_created';
    case OrganizationTypeUpdated = 'organization_type_updated';
    case OrganizationTypeArchived = 'organization_type_archived';
    case OrganizationTypeDeleted = 'organization_type_deleted';
    case OrganizationTypeRestored = 'organization_type_restored';
    case HierarchyVersionCreated = 'hierarchy_version_created';
    case HierarchyVersionUpdated = 'hierarchy_version_updated';
    case HierarchyVersionArchived = 'hierarchy_version_archived';
    case HierarchyVersionReturnedToDraft = 'hierarchy_version_returned_to_draft';
    case HierarchyVersionDeleted = 'hierarchy_version_deleted';
    case HierarchyRelationCreated = 'hierarchy_relation_created';
    case HierarchyRelationUpdated = 'hierarchy_relation_updated';
    case HierarchyRelationRemoved = 'hierarchy_relation_removed';
    case SettingUpdated = 'setting_updated';
    case PositionCreated = 'position_created';
    case PositionUpdated = 'position_updated';
    case PositionArchived = 'position_archived';
    case PositionRestored = 'position_restored';
    case PositionMoved = 'position_moved';
    case ServiceTypeCreated = 'service_type_created';
    case ServiceTypeUpdated = 'service_type_updated';
    case ServiceTypeArchived = 'service_type_archived';
    case ServiceTypeRestored = 'service_type_restored';
    case EntitlementRuleCreated = 'entitlement_rule_created';
    case EntitlementRuleUpdated = 'entitlement_rule_updated';
    case EntitlementRuleArchived = 'entitlement_rule_archived';
    case EntitlementRuleRestored = 'entitlement_rule_restored';
    case SettingAssetUploaded = 'setting_asset_uploaded';
    case SettingAssetRemoved = 'setting_asset_removed';
    case SettingsCacheCleared = 'settings_cache_cleared';
    case NotificationChannelTested = 'notification_channel_tested';
    case TelegramLinked = 'telegram_linked';
    case TelegramUnlinked = 'telegram_unlinked';
    case CodeRuleCreated = 'code_rule_created';
    case CodeRuleUpdated = 'code_rule_updated';
    case CodeRuleArchived = 'code_rule_archived';
    case CodeRuleRestored = 'code_rule_restored';
    case CodeGenerated = 'code_generated';
    case CodeManualOverrideUsed = 'code_manual_override_used';
    case CodeGenerationFailed = 'code_generation_failed';
    case CodeRuleSequenceReset = 'code_rule_sequence_reset';
    case RecordDeleted = 'record_deleted';
    case RecordRestored = 'record_restored';

    case OrganizationUnitCreated = 'organization_unit_created';
    case OrganizationUnitUpdated = 'organization_unit_updated';
    case OrganizationUnitArchived = 'organization_unit_archived';
    case OrganizationUnitRestored = 'organization_unit_restored';
    case OrganizationUnitStructureCopied = 'organization_unit_structure_copied';

    case OrganizationUnitTypeCreated = 'organization_unit_type_created';
    case OrganizationUnitTypeUpdated = 'organization_unit_type_updated';
    case OrganizationUnitTypeArchived = 'organization_unit_type_archived';
    case OrganizationUnitTypeRestored = 'organization_unit_type_restored';

    case UserOrganizationScopeAssigned = 'user.organization_scope.assigned';
    case UserOrganizationScopeUpdated = 'user.organization_scope.updated';
    case UserOrganizationScopeRemoved = 'user.organization_scope.removed';

    case PermissionCreated = 'permission.created';
    case PermissionUpdated = 'permission.updated';
    case PermissionDeleted = 'permission.deleted';
    case RolePermissionsUpdated = 'role.permissions_updated';

    case OccupationCreated = 'occupation_created';
    case OccupationUpdated = 'occupation_updated';
    case OccupationArchived = 'occupation_archived';
    case OccupationRestored = 'occupation_restored';

    case IsicActivityCreated = 'isic_activity_created';
    case IsicActivityUpdated = 'isic_activity_updated';
    case IsicActivityArchived = 'isic_activity_archived';
    case IsicActivityRestored = 'isic_activity_restored';

    case GradeLevelCreated = 'grade_level_created';
    case GradeLevelUpdated = 'grade_level_updated';
    case GradeLevelArchived = 'grade_level_archived';
    case GradeLevelRestored = 'grade_level_restored';

    // ── Cafeteria ──────────────────────────────────────────────────────────
    case CafeteriaProviderCreated = 'cafeteria_provider_created';
    case CafeteriaProviderUpdated = 'cafeteria_provider_updated';
    case CafeteriaProviderArchived = 'cafeteria_provider_archived';
    case CafeteriaProviderRestored = 'cafeteria_provider_restored';
    case CafeteriaProviderInstitutionAssigned = 'cafeteria_provider.institution_assigned';
    case CafeteriaProviderInstitutionChanged = 'cafeteria_provider.institution_changed';
    case CafeteriaScanRejectedWrongInstitution = 'cafeteria_scan.rejected_wrong_institution';
    case CafeteriaSubsidyRuleCreated = 'cafeteria_subsidy_rule_created';
    case CafeteriaSubsidyRuleUpdated = 'cafeteria_subsidy_rule_updated';
    case CafeteriaSubsidyRuleArchived = 'cafeteria_subsidy_rule_archived';
    case PublicHolidayCreated = 'public_holiday_created';
    case PublicHolidayUpdated = 'public_holiday_updated';
    case PublicHolidayArchived = 'public_holiday_archived';
    case WorkWeekScheduleCreated = 'work_week_schedule_created';
    case WorkWeekScheduleUpdated = 'work_week_schedule_updated';
    case WorkWeekAssigned = 'work_week_assigned';
    case WorkWeekAssignmentEnded = 'work_week_assignment_ended';
    case CafeteriaTransactionScanned = 'cafeteria_transaction_scanned';
    case CafeteriaTransactionWeeklyUsage = 'cafeteria_transaction_weekly_usage';
    case CafeteriaTransactionExtraScan = 'cafeteria_transaction_extra_scan';
    case CafeteriaTransactionEmployeePayable = 'cafeteria_transaction_employee_payable';
    case CafeteriaTransactionWeekendRejected = 'cafeteria_transaction_weekend_rejected';
    case CafeteriaTransactionHolidayRejected = 'cafeteria_transaction_holiday_rejected';
    case CafeteriaTransactionHolidayScan = 'cafeteria_transaction_holiday_scan';
    case CafeteriaTransactionReversed = 'cafeteria_transaction_reversed';
    case CafeteriaScanProcessed = 'cafeteria_scan.processed';
    case CafeteriaScanDuplicateBlocked = 'cafeteria_scan.duplicate_blocked';
    case CafeteriaScanProviderAccessDenied = 'cafeteria_scan.provider_access_denied';
    case CafeteriaScanDaysConsumed = 'cafeteria_scan.days_consumed';
    case CafeteriaScanUpfrontUsage = 'cafeteria_scan.upfront_usage';
    case CafeteriaScanCalendarGenerated = 'cafeteria_scan.calendar_generated';
    case CafeteriaReportGenerated = 'cafeteria_report_generated';
    case CafeteriaReportExported = 'cafeteria_report_exported';
    case CafeteriaProviderTransactionsExported = 'cafeteria_provider_transactions.exported';
    case CafeteriaProviderPaymentClaimExported = 'cafeteria_provider_payment_claim.exported';
    case CafeteriaSettingsUpdated = 'cafeteria_settings_updated';
    case CafeteriaDayRuleUpdated = 'cafeteria_day_rule_updated';
    case CafeteriaSpecialDayCreated = 'cafeteria_special_day_created';
    case CafeteriaSpecialDayUpdated = 'cafeteria_special_day_updated';
    case CafeteriaSpecialDayArchived = 'cafeteria_special_day_archived';
    case CafeteriaSpecialDayRestored = 'cafeteria_special_day_restored';
    case EmployeeCafeteriaExclusionCreated = 'employee_cafeteria_exclusion_created';
    case EmployeeCafeteriaExclusionUpdated = 'employee_cafeteria_exclusion_updated';
    case EmployeeCafeteriaExclusionEnded = 'employee_cafeteria_exclusion_ended';
    case EmployeeCafeteriaExclusionArchived = 'employee_cafeteria_exclusion_archived';
    case EmployeeCafeteriaExclusionRestored = 'employee_cafeteria_exclusion_restored';

    // ── Cafeteria networks, access, assignments, policies, settlements ─────
    case CafeteriaNetworkCreated = 'cafeteria_network.created';
    case CafeteriaNetworkUpdated = 'cafeteria_network.updated';
    case CafeteriaLocationAdded = 'cafeteria_network.location_added';
    case CafeteriaLocationUpdated = 'cafeteria_network.location_updated';
    case CafeteriaAccessGranted = 'cafeteria_access.granted';
    case CafeteriaAccessUpdated = 'cafeteria_access.updated';
    case CafeteriaAccessApproved = 'cafeteria_access.approved';
    case CafeteriaAccessEnded = 'cafeteria_access.ended';
    case CafeteriaAssignmentCreated = 'cafeteria_assignment.created';
    case CafeteriaAssignmentUpdated = 'cafeteria_assignment.updated';
    case CafeteriaAssignmentApproved = 'cafeteria_assignment.approved';
    case CafeteriaAssignmentEnded = 'cafeteria_assignment.ended';
    case CafeteriaPolicyCreated = 'cafeteria_policy.created';
    case CafeteriaPolicyUpdated = 'cafeteria_policy.updated';
    case CafeteriaPolicyRevised = 'cafeteria_policy.revised';
    case CafeteriaPolicySubmitted = 'cafeteria_policy.submitted';
    case CafeteriaPolicyReturned = 'cafeteria_policy.returned';
    case CafeteriaPolicyApproved = 'cafeteria_policy.approved';
    case CafeteriaPolicyActivated = 'cafeteria_policy.activated';
    case CafeteriaPolicySuperseded = 'cafeteria_policy.superseded';
    case CafeteriaPolicyEnded = 'cafeteria_policy.ended';
    case CafeteriaPolicyCancelled = 'cafeteria_policy.cancelled';
    case CafeteriaSettlementCreated = 'cafeteria_settlement.created';
    case CafeteriaSettlementFinalized = 'cafeteria_settlement.finalized';
    case CafeteriaSettlementCancelled = 'cafeteria_settlement.cancelled';

    // ── Transport (verified usage) ────────────────────────────────────────
    case TransportEligibilityChanged = 'transport_eligibility.changed';
    case TransportRouteAssignmentChanged = 'transport_route_assignment.changed';
    case TransportTripCreated = 'transport_trip.created';
    case TransportTripDispatched = 'transport_trip.dispatched';
    case TransportTripStarted = 'transport_trip.started';
    case TransportTripCompleted = 'transport_trip.completed';
    case TransportTripCancelled = 'transport_trip.cancelled';
    case TransportTripVehicleReplaced = 'transport_trip.vehicle_replaced';
    case TransportManualBoarding = 'transport_boarding.manual';
    case TransportBoardingVoided = 'transport_boarding.voided';
    case TransportDeviceRegistered = 'transport_device.registered';
    case TransportDeviceRevoked = 'transport_device.revoked';
    case TransportContractChanged = 'transport_contract.changed';
    case TransportInvoiceSubmitted = 'transport_invoice.submitted';
    case TransportInvoiceReviewed = 'transport_invoice.reviewed';
    case TransportSettlementComputed = 'transport_settlement.computed';
    case TransportSettlementReviewed = 'transport_settlement.reviewed';
    case TransportSettlementApproved = 'transport_settlement.approved';
    case TransportSettlementRejected = 'transport_settlement.rejected';
    case TransportSettlementPaymentRecorded = 'transport_settlement.payment_recorded';
    case TransportAdjustmentRequested = 'transport_adjustment.requested';
    case TransportAdjustmentDecided = 'transport_adjustment.decided';
    case TransportExceptionReviewed = 'transport_exception.reviewed';
    case TransportSettingsUpdated = 'transport_settings.updated';

    // ── Provider portal accounts (/provider-users) ─────────────────────────
    case ProviderUserCreated = 'provider_user.created';
    case ProviderUserUpdated = 'provider_user.updated';
    case ProviderUserSuspended = 'provider_user.suspended';
    case ProviderUserActivated = 'provider_user.activated';
    case ProviderUserDeleted = 'provider_user.deleted';
    case ProviderUserRestored = 'provider_user.restored';

    // ── Organization Structure Import ──────────────────────────────────────
    case OrganizationStructureImportPreviewed = 'organization_structure_import_previewed';
    case OrganizationStructureImported = 'organization_structure_imported';
    case OrganizationStructureImportFailed = 'organization_structure_import_failed';

    // ── Position Establishments ────────────────────────────────────────────
    case PositionEstablishmentCreated = 'position_establishment_created';
    case PositionEstablishmentUpdated = 'position_establishment_updated';
    case PositionEstablishmentApproved = 'position_establishment_approved';
    case PositionEstablishmentArchived = 'position_establishment_archived';
    case PositionEstablishmentRestored = 'position_establishment_restored';
    case PositionLocked = 'position_locked';
    case PositionUnlocked = 'position_unlocked';

    // ── Vacancy Announcements ──────────────────────────────────────────────
    case VacancyAnnouncementCreated = 'vacancy_announcement_created';
    case VacancyAnnouncementUpdated = 'vacancy_announcement_updated';
    case VacancyAnnouncementPublished = 'vacancy_announcement_published';
    case VacancyAnnouncementClosed = 'vacancy_announcement_closed';
    case VacancyAnnouncementCancelled = 'vacancy_announcement_cancelled';

    // ── Vacancy Applications ───────────────────────────────────────────────
    case VacancyApplicationSubmitted = 'vacancy_application_submitted';
    case VacancyApplicationWithdrawn = 'vacancy_application_withdrawn';
    case VacancyApplicationScreened = 'vacancy_application_screened';
    case VacancyApplicationShortlisted = 'vacancy_application_shortlisted';
    case VacancyApplicationSelected = 'vacancy_application_selected';
    case VacancyApplicationRejected = 'vacancy_application_rejected';
    case VacancyTransferInitiated = 'vacancy_transfer_initiated';
    case VacancyTransferCompleted = 'vacancy_transfer_completed';

    // ── Transfer Module ───────────────────────────────────────────────────────
    case TransferSettingsUpdated = 'transfer_settings_updated';
    case TransferAnnouncementCreated = 'transfer_announcement_created';
    case TransferAnnouncementUpdated = 'transfer_announcement_updated';
    case TransferAnnouncementPublished = 'transfer_announcement_published';
    case TransferAnnouncementClosed = 'transfer_announcement_closed';
    case TransferAnnouncementCancelled = 'transfer_announcement_cancelled';
    case TransferApplicationSubmitted = 'transfer_application_submitted';
    case TransferApplicationUnderReview = 'transfer_application_under_review';
    case TransferApplicationVerified = 'transfer_application_verified';
    case TransferApplicationSelected = 'transfer_application_selected';
    case TransferApplicationRejected = 'transfer_application_rejected';
    case TransferApplicationWithdrawn = 'transfer_application_withdrawn';
    case TransferApplicationCancelled = 'transfer_application_cancelled';
    case TransferDocumentUploaded = 'transfer_document_uploaded';
    case TransferDocumentVerified = 'transfer_document_verified';
    case TransferDocumentRejected = 'transfer_document_rejected';
    case TransferReleaseApproved = 'transfer_release_approved';
    case TransferReleaseRejected = 'transfer_release_rejected';
    case TransferReceivingApproved = 'transfer_receiving_approved';
    case TransferReceivingRejected = 'transfer_receiving_rejected';
    case TransferFinalApproved = 'transfer_final_approved';
    case TransferFinalRejected = 'transfer_final_rejected';
    case TransferOverrideRequested = 'transfer_override_requested';
    case TransferOverrideApproved = 'transfer_override_approved';
    case TransferOverrideRejected = 'transfer_override_rejected';
    case TransferModuleCompleted = 'transfer_module_completed';

    // ── Institution Offices (module deprecated — use OrganizationUnit) ────
    case InstitutionOfficeModuleDeprecated = 'institution_office_module_deprecated';
    case InstitutionOfficeLegacyRouteRedirected = 'institution_office_legacy_route_redirected';
    case InstitutionOfficeMigratedToOrganizationUnit = 'institution_office_migrated_to_organization_unit';
    case OrganizationUnitCreatedAsOffice = 'organization_unit_created_as_office';
    case InstitutionOfficeCreated = 'institution_office_created';
    case InstitutionOfficeUpdated = 'institution_office_updated';
    case InstitutionOfficeMoved = 'institution_office_moved';
    case InstitutionOfficeDeleted = 'institution_office_deleted';
    case InstitutionOfficeRestored = 'institution_office_restored';
    case InstitutionOfficeStatusChanged = 'institution_office_status_changed';
    case InstitutionOfficeRelationshipCreated = 'institution_office_relationship.created';
    case InstitutionOfficeRelationshipUpdated = 'institution_office_relationship.updated';
    case InstitutionOfficeRelationshipDeleted = 'institution_office_relationship.deleted';
    case InstitutionOfficeRelationshipRestored = 'institution_office_relationship.restored';
    case OrganizationUnitRelationshipCreated = 'organization_unit_relationship.created';
    case OrganizationUnitRelationshipUpdated = 'organization_unit_relationship.updated';
    case OrganizationUnitRelationshipDeleted = 'organization_unit_relationship.deleted';
    case OrganizationUnitRelationshipRestored = 'organization_unit_relationship.restored';

    // ── MFA (TOTP) ─────────────────────────────────────────────────────────
    case MfaSetupStarted = 'mfa.setup_started';
    case MfaEnabled = 'mfa.enabled';
    case MfaChallengeSucceeded = 'mfa.challenge_succeeded';
    case MfaChallengeFailed = 'mfa.challenge_failed';
    case MfaDisabled = 'mfa.disabled';
    case MfaRecoveryCodeUsed = 'mfa.recovery_code_used';

    // Grievance Module
    case GrievanceSubmitted = 'grievance.submitted';
    case GrievanceAssigned = 'grievance.assigned';
    case GrievanceRequirementChecked = 'grievance.requirement_checked';
    case GrievanceResponseCompiled = 'grievance.response_compiled';
    case GrievanceResponseApproved = 'grievance.response_approved';
    case GrievanceResponseRejected = 'grievance.response_rejected';
    case GrievanceEscalated = 'grievance.escalated';
    case GrievanceTribunalReferred = 'grievance.tribunal_referred';
    case GrievanceDecisionLetterGenerated = 'grievance.decision_letter_generated';
    case GrievanceDecisionLetterDownloaded = 'grievance.decision_letter_downloaded';

    // Grievance Management (docs/grievance-management.md §10). Values carry
    // ids, statuses and codes only — never the grievance narrative.
    case GrievanceInitialIssueRaised = 'grievance.initial_issue_raised';
    case GrievanceInitialResolutionRecorded = 'grievance.initial_resolution_recorded';
    case GrievanceDraftCreated = 'grievance.draft_created';
    case GrievanceDraftUpdated = 'grievance.draft_updated';
    case GrievanceDraftDeleted = 'grievance.draft_deleted';
    case GrievanceAmended = 'grievance.amended';
    case GrievanceViewed = 'grievance.viewed';
    case GrievanceIntakeAccepted = 'grievance.intake_accepted';
    case GrievanceIntakeReturned = 'grievance.intake_returned';
    case GrievanceIntakeRejected = 'grievance.intake_rejected';
    case GrievanceStageCreated = 'grievance.stage_created';
    case GrievanceStageReceived = 'grievance.stage_received';
    case GrievanceReviewStarted = 'grievance.review_started';
    case GrievanceAutoEscalated = 'grievance.auto_escalated';
    case GrievanceManuallyEscalated = 'grievance.manually_escalated';
    case GrievanceReassigned = 'grievance.reassigned';
    case GrievanceReferred = 'grievance.referred';
    case GrievanceEscalationBlocked = 'grievance.escalation_blocked';
    case GrievanceOfficerAssigned = 'grievance.officer_assigned';
    case GrievanceOfficerReleased = 'grievance.officer_released';
    case GrievanceSlaPauseRequested = 'grievance.sla_pause_requested';
    case GrievanceSlaPaused = 'grievance.sla_paused';
    case GrievanceSlaPauseRejected = 'grievance.sla_pause_rejected';
    case GrievanceSlaResumed = 'grievance.sla_resumed';
    case GrievanceRecusalDeclared = 'grievance.recusal_declared';
    case GrievanceRecusalDecided = 'grievance.recusal_decided';
    case GrievanceMemberReplaced = 'grievance.member_replaced';
    case GrievanceEvidenceUploaded = 'grievance.evidence_uploaded';
    case GrievanceEvidenceAccepted = 'grievance.evidence_accepted';
    case GrievanceEvidenceRejected = 'grievance.evidence_rejected';
    case GrievanceEvidenceClassified = 'grievance.evidence_classified';
    case GrievanceEvidenceDownloaded = 'grievance.evidence_downloaded';
    case GrievanceInformationRequested = 'grievance.information_requested';
    case GrievanceInformationResponded = 'grievance.information_responded';
    case GrievanceInformationRequestClosed = 'grievance.information_request_closed';
    case GrievanceHearingScheduled = 'grievance.hearing_scheduled';
    case GrievanceHearingUpdated = 'grievance.hearing_updated';
    case GrievanceMinutesDrafted = 'grievance.minutes_drafted';
    case GrievanceMinutesConfirmed = 'grievance.minutes_confirmed';
    case GrievanceMinutesAmended = 'grievance.minutes_amended';
    case GrievanceDecisionDrafted = 'grievance.decision_drafted';
    case GrievanceDecisionRevised = 'grievance.decision_revised';
    case GrievanceDecisionSubmittedForReview = 'grievance.decision_submitted_for_review';
    case GrievanceDecisionEndorsed = 'grievance.decision_endorsed';
    case GrievanceDecisionSubmittedForApproval = 'grievance.decision_submitted_for_approval';
    case GrievanceDecisionApproved = 'grievance.decision_approved';
    case GrievanceDecisionReturned = 'grievance.decision_returned';
    case GrievanceDecisionRejected = 'grievance.decision_rejected';
    case GrievanceDecisionFinalized = 'grievance.decision_finalized';
    case GrievanceDecisionIssued = 'grievance.decision_issued';
    case GrievanceVoteCast = 'grievance.vote_cast';
    case GrievanceLetterGenerated = 'grievance.letter_generated';
    case GrievanceLetterFinalized = 'grievance.letter_finalized';
    case GrievanceLetterSigned = 'grievance.letter_signed';
    case GrievanceLetterSealed = 'grievance.letter_sealed';
    case GrievanceLetterIssued = 'grievance.letter_issued';
    case GrievanceLetterVoided = 'grievance.letter_voided';
    case GrievanceLetterDispatched = 'grievance.letter_dispatched';
    case GrievanceLetterDownloaded = 'grievance.letter_downloaded';
    case GrievanceAppealFiled = 'grievance.appeal_filed';
    case GrievanceWithdrawalRequested = 'grievance.withdrawal_requested';
    case GrievanceWithdrawn = 'grievance.withdrawn';
    case GrievanceWithdrawalRejected = 'grievance.withdrawal_rejected';
    case GrievanceClosed = 'grievance.closed';
    case GrievanceReopened = 'grievance.reopened';
    case GrievanceArchived = 'grievance.archived';
    case GrievanceLegalHoldChanged = 'grievance.legal_hold_changed';
    case GrievanceCorrectiveActionRecorded = 'grievance.corrective_action_recorded';
    case GrievanceDisciplinaryReferralCreated = 'grievance.disciplinary_referral_created';
    case GrievanceCommitteeCreated = 'grievance.committee_created';
    case GrievanceCommitteeUpdated = 'grievance.committee_updated';
    case GrievanceCommitteeApproved = 'grievance.committee_approved';
    case GrievanceCommitteeMemberAdded = 'grievance.committee_member_added';
    case GrievanceCommitteeMemberEnded = 'grievance.committee_member_ended';
    case GrievanceCommitteeMemberUpdated = 'grievance.committee_member_updated';
    case GrievanceHandlerUnitDesignated = 'grievance.handler_unit_designated';
    case GrievanceHandlerUnitUpdated = 'grievance.handler_unit_updated';
    case GrievanceHandlerUnitMemberAdded = 'grievance.handler_unit_member_added';
    case GrievanceHandlerUnitMemberUpdated = 'grievance.handler_unit_member_updated';
    case GrievanceHandlerUnitMemberEnded = 'grievance.handler_unit_member_ended';
    case GrievanceRouteSaved = 'grievance.route_saved';
    case GrievanceRouteApproved = 'grievance.route_approved';
    case GrievanceConfigurationChanged = 'grievance.configuration_changed';
    case GrievanceSealChanged = 'grievance.seal_changed';
    case GrievanceDelegationChanged = 'grievance.delegation_changed';
    case GrievanceReportExported = 'grievance.report_exported';

    /*
     * Public Global ID Checker — anonymous, so these are the only record that
     * a card was looked up. Every step is logged, including failures, because
     * repeated OTP failures against one card are the signal that matters.
     */
    case PublicIdCheckScanned = 'public_id_check.scanned';
    case PublicIdCheckBlocked = 'public_id_check.blocked';
    case PublicIdCheckOtpSent = 'public_id_check.otp_sent';
    case PublicIdCheckOtpFailed = 'public_id_check.otp_failed';
    case PublicIdCheckOtpVerified = 'public_id_check.otp_verified';
    case PublicIdCheckInfoDisplayed = 'public_id_check.info_displayed';

    /*
     * Client Service Feedback. Submission is anonymous, so the audit row is
     * the only trace of who submitted what from where; the moderation events
     * record which administrator suppressed or resolved a comment.
     */
    case ServiceFeedbackSubmitted = 'service_feedback.submitted';
    case ServiceSuggestionSubmitted = 'service_feedback.suggestion_submitted';
    case ServiceComplaintSubmitted = 'service_feedback.complaint_submitted';
    case ServiceComplaintAttachmentDownloaded = 'service_feedback.complaint_attachment_downloaded';
    // Tip-off evidence and any submitter's identity are confidential: each opening is recorded.
    case ServiceTipOffAttachmentDownloaded = 'service_feedback.tip_off_attachment_downloaded';
    case PublicSubmitterIdentityViewed = 'service_feedback.submitter_identity_viewed';
    case ServiceFeedbackBlocked = 'service_feedback.blocked';
    case ServiceFeedbackReviewed = 'service_feedback.reviewed';
    case ServiceFeedbackResolved = 'service_feedback.resolved';
    case ServiceFeedbackHidden = 'service_feedback.hidden';
    case ServiceFeedbackUnhidden = 'service_feedback.unhidden';
    case ServiceFeedbackDeleted = 'service_feedback.deleted';
    case ServiceFeedbackExported = 'service_feedback.exported';
    case ServiceFeedbackQrGenerated = 'service_feedback.qr_generated';
    case ServiceFeedbackQrRegenerated = 'service_feedback.qr_regenerated';
    case ServiceFeedbackQrRevoked = 'service_feedback.qr_revoked';
    case ServiceFeedbackQrSuspended = 'service_feedback.qr_suspended';
    case ServiceFeedbackQrExported = 'service_feedback.qr_exported';

    // Organization public feedback QR (brief §72): state changes and exports; never the token itself.
    case OrganizationFeedbackQrGenerated = 'service_feedback.organization_qr_generated';
    case OrganizationFeedbackQrDisabled = 'service_feedback.organization_qr_disabled';
    case OrganizationFeedbackQrEnabled = 'service_feedback.organization_qr_enabled';
    case OrganizationFeedbackQrRotated = 'service_feedback.organization_qr_rotated';
    case OrganizationFeedbackQrRevoked = 'service_feedback.organization_qr_revoked';
    case OrganizationFeedbackQrExported = 'service_feedback.organization_qr_exported';

    /*
     * Employee CSV import. Validation is logged as well as completion, so an
     * upload that was previewed and abandoned still leaves a trace of who
     * attempted to load which file.
     */
    case EmployeeImportValidated = 'employee_import.validated';
    case EmployeeImportCompleted = 'employee_import.completed';
    case PositionImportValidated = 'position_import.validated';
    case PositionImportCompleted = 'position_import.completed';
    case ServiceFeedbackSettingsUpdated = 'service_feedback.settings_updated';

    /*
     * Public submission workflow: transitions, hand-overs and routing rules.
     * Old and new status or handler are recorded; never the submission text.
     */
    case ServiceFeedbackStatusChanged = 'service_feedback.status_changed';
    case ServiceFeedbackAssigned = 'service_feedback.assigned';
    case ServiceFeedbackReassigned = 'service_feedback.reassigned';
    case ServiceFeedbackUnrouted = 'service_feedback.unrouted';
    case ServiceFeedbackRoutingRuleSaved = 'service_feedback.routing_rule_saved';
    case ServiceFeedbackRoutingRuleDeleted = 'service_feedback.routing_rule_deleted';
    case ServiceFeedbackHandlingUnitSaved = 'service_feedback.handling_unit_saved';
    case ServiceFeedbackHandlingUnitMemberSaved = 'service_feedback.handling_unit_member_saved';
    case ServiceFeedbackHandlingUnitMemberEnded = 'service_feedback.handling_unit_member_ended';
    case ServiceFeedbackSubjectAdded = 'service_feedback.subject_added';
    case ServiceFeedbackSubjectRemoved = 'service_feedback.subject_removed';
    case ServiceFeedbackReferralRequested = 'service_feedback.referral_requested';
    case ServiceFeedbackReferralDecided = 'service_feedback.referral_decided';

    /*
     * Executive Situation Room: management actions, exports and drill-downs
     * that open submission text. Counts and identifiers are recorded; never
     * the submission text itself.
     */
    case SituationRoomActionCreated = 'situation_room.action_created';
    case SituationRoomActionAssigned = 'situation_room.action_assigned';
    case SituationRoomActionStatusChanged = 'situation_room.action_status_changed';
    case SituationRoomExportRequested = 'situation_room.export_requested';
    case SituationRoomDetailViewed = 'situation_room.detail_viewed';

    /*
     * Public Site Management. Changed field NAMES are recorded, never uploaded
     * file content or rendered HTML.
     */
    case PublicPageSectionUpdated = 'public_site.page_section_updated';
    case PublicAnnouncementCreated = 'public_site.announcement_created';
    case PublicAnnouncementUpdated = 'public_site.announcement_updated';
    case PublicAnnouncementPublished = 'public_site.announcement_published';
    case PublicAnnouncementUnpublished = 'public_site.announcement_unpublished';
    case PublicAnnouncementArchived = 'public_site.announcement_archived';
    case PublicAnnouncementRestored = 'public_site.announcement_restored';
    case PublicAnnouncementDeleted = 'public_site.announcement_deleted';
    case PublicServiceCreated = 'public_site.service_created';
    case PublicServiceUpdated = 'public_site.service_updated';
    case PublicServicePublished = 'public_site.service_published';
    case PublicServiceHidden = 'public_site.service_hidden';
    case PublicServiceArchived = 'public_site.service_archived';
    case PublicServiceDeleted = 'public_site.service_deleted';
    case PublicFaqSaved = 'public_site.faq_saved';
    case PublicFaqDeleted = 'public_site.faq_deleted';
    case PublicNavigationUpdated = 'public_site.navigation_updated';
    case PublicFooterUpdated = 'public_site.footer_updated';
    case PublicBrandingUpdated = 'public_site.branding_updated';
    case PublicSeoUpdated = 'public_site.seo_updated';
    case PublicSiteSettingsUpdated = 'public_site.settings_updated';
    case PublicSiteEnabledChanged = 'public_site.enabled_changed';
    case OrganizationalChangeRequestCreated = 'organizational_change_request.created';
    case OrganizationalChangeRequestUpdated = 'organizational_change_request.updated';
    case OrganizationalChangeRequestSubmitted = 'organizational_change_request.submitted';
    case OrganizationalChangeRequestReviewStarted = 'organizational_change_request.review_started';
    case OrganizationalChangeRequestCorrectionRequested = 'organizational_change_request.correction_requested';
    case OrganizationalChangeRequestResubmitted = 'organizational_change_request.resubmitted';
    case OrganizationalChangeRequestApproved = 'organizational_change_request.approved';
    case OrganizationalChangeRequestRejected = 'organizational_change_request.rejected';
    case OrganizationalChangeRequestCancelled = 'organizational_change_request.cancelled';
    case OrganizationalChangeRequestImplementationAssigned = 'organizational_change_request.implementation_assigned';
    case OrganizationalChangeRequestImplementationClaimed = 'organizational_change_request.implementation_claimed';
    case OrganizationalChangeRequestImplementationBlocked = 'organizational_change_request.implementation_blocked';
    case OrganizationalChangeRequestImplemented = 'organizational_change_request.implemented';
    case OrganizationalChangeRequestCompleted = 'organizational_change_request.completed';
    case OrganizationalChangeRequestReturnedForAmendment = 'organizational_change_request.returned_for_amendment';

    // Daily activity register
    case DailyActivityCreated = 'daily_activity.created';
    case DailyActivityUpdated = 'daily_activity.updated';
    case DailyActivitySubmitted = 'daily_activity.submitted';
    case DailyActivityResubmitted = 'daily_activity.resubmitted';
    case DailyActivityReturned = 'daily_activity.returned';
    case DailyActivityApproved = 'daily_activity.approved';
    case DailyActivityReopened = 'daily_activity.reopened';
    case DailyActivityEvidenceUploaded = 'daily_activity.evidence_uploaded';
    case DailyActivityEvidenceDeleted = 'daily_activity.evidence_deleted';
    case DailyActivityReviewerAssigned = 'daily_activity.reviewer_assigned';
    case DailyActivityReviewerRemoved = 'daily_activity.reviewer_removed';
    case DailyActivityReviewPolicyChanged = 'daily_activity.review_policy_changed';

    // Field Work Management (docs/field-work-security.md §Audit).
    case FieldWorkCreated = 'field_work.created';
    case FieldWorkUpdated = 'field_work.updated';
    case FieldWorkSubmitted = 'field_work.submitted';
    case FieldWorkApproved = 'field_work.approved';
    case FieldWorkReturned = 'field_work.returned';
    case FieldWorkRejected = 'field_work.rejected';
    case FieldWorkCancelled = 'field_work.cancelled';
    case FieldWorkCheckedIn = 'field_work.checked_in';
    case FieldWorkCheckedOut = 'field_work.checked_out';
    case FieldWorkCompleted = 'field_work.completed';
    case FieldWorkPreciseLocationViewed = 'field_work.precise_location_viewed';
    case FieldWorkTypeSaved = 'field_work.type_saved';

    // Service Delivery Monitoring & Support (docs/service-monitoring.md §Audit).
    case ServiceMonitoringFiscalYearCreated = 'service_monitoring.fiscal_year_created';
    case ServiceMonitoringScheduleUpdated = 'service_monitoring.schedule_updated';
    case ServiceMonitoringPeriodLocked = 'service_monitoring.period_locked';
    case ServiceMonitoringPeriodReopened = 'service_monitoring.period_reopened';
    case ServiceMonitoringParticipantRegistered = 'service_monitoring.participant_registered';
    case ServiceMonitoringParticipantUpdated = 'service_monitoring.participant_updated';
    case ServiceMonitoringSupportAssigned = 'service_monitoring.support_assigned';
    case ServiceMonitoringExtensionGranted = 'service_monitoring.extension_granted';
    case ServiceMonitoringExtensionRevoked = 'service_monitoring.extension_revoked';
    case ServiceMonitoringSubmissionStarted = 'service_monitoring.submission_started';
    case ServiceMonitoringSectionSaved = 'service_monitoring.section_saved';
    case ServiceMonitoringEntryDeleted = 'service_monitoring.entry_deleted';
    case ServiceMonitoringPrefillCaptured = 'service_monitoring.prefill_captured';
    case ServiceMonitoringStampedCopyUploaded = 'service_monitoring.stamped_copy_uploaded';
    case ServiceMonitoringSubmitted = 'service_monitoring.submitted';
    case ServiceMonitoringReturned = 'service_monitoring.returned';
    case ServiceMonitoringAccepted = 'service_monitoring.accepted';
    case ServiceMonitoringCorrectionRequested = 'service_monitoring.correction_requested';
    case ServiceMonitoringCorrectionDecided = 'service_monitoring.correction_decided';
    case ServiceMonitoringReviewCommentAdded = 'service_monitoring.review_comment_added';
    case ServiceMonitoringDigitalServiceVerified = 'service_monitoring.digital_service_verified';
    case ServiceMonitoringDigitalServiceRejected = 'service_monitoring.digital_service_rejected';
    case ServiceMonitoringCertified = 'service_monitoring.certified';
    case ServiceMonitoringNonSubmissionRecorded = 'service_monitoring.non_submission_recorded';
    case ServiceMonitoringClarificationOpened = 'service_monitoring.clarification_opened';
    case ServiceMonitoringClarificationReplied = 'service_monitoring.clarification_replied';
    case ServiceMonitoringClarificationClosed = 'service_monitoring.clarification_closed';
    case ServiceMonitoringVisitSaved = 'service_monitoring.visit_saved';
    case ServiceMonitoringFindingAdded = 'service_monitoring.finding_added';
    case ServiceMonitoringActionItemSaved = 'service_monitoring.action_item_saved';
    // Letters (ADR 0037): every registration, number, transition, routing step, download and template change.
    case LetterRegistered = 'letters.registered';
    case LetterEdited = 'letters.edited';
    case LetterSubmitted = 'letters.submitted';
    case LetterApproved = 'letters.approved';
    case LetterReturned = 'letters.returned';
    case LetterDispatched = 'letters.dispatched';
    case LetterReceived = 'letters.received';
    case LetterRouted = 'letters.routed';
    case LetterRoutingAcknowledged = 'letters.routing_acknowledged';
    case LetterRoutingCompleted = 'letters.routing_completed';
    case LetterRoutingReturned = 'letters.routing_returned';
    case LetterClosed = 'letters.closed';
    case LetterCancelled = 'letters.cancelled';
    case LetterAttachmentAdded = 'letters.attachment_added';
    case LetterAttachmentDownloaded = 'letters.attachment_downloaded';
    case LetterTemplateSaved = 'letters.template_saved';
    case LetterTemplatePublished = 'letters.template_published';
    case LetterTemplateArchived = 'letters.template_archived';
    case LetterNumberingRuleSaved = 'letters.numbering_rule_saved';
    case LetterReceiptAcknowledged = 'letters.receipt_acknowledged';
    case LetterRegistryExported = 'letters.registry_exported';
    case LetterConfidentialViewed = 'letters.confidential_viewed';
    case LetterLetterheadSaved = 'letters.letterhead_saved';
    case LetterEmailed = 'letters.emailed';
    case LetterEscalated = 'letters.escalated';
    case LetterStandardsSaved = 'letters.standards_saved';
    case LetterFileClassSaved = 'letters.file_class_saved';
    case ServiceMonitoringActionItemEvidenceAdded = 'service_monitoring.action_item_evidence_added';
    case ServiceMonitoringSettingsUpdated = 'service_monitoring.settings_updated';
    case ServiceMonitoringExportRequested = 'service_monitoring.export_requested';
    case ServiceMonitoringExported = 'service_monitoring.exported';
    case ServiceMonitoringExportDownloaded = 'service_monitoring.export_downloaded';
    case ServiceMonitoringNamedDataViewed = 'service_monitoring.named_data_viewed';
    case ServiceMonitoringAttachmentDownloaded = 'service_monitoring.attachment_downloaded';
    case ServiceMonitoringFormTemplateSaved = 'service_monitoring.form_template_saved';
    case ServiceMonitoringFormTemplatePublished = 'service_monitoring.form_template_published';
    case ServiceMonitoringFormTemplateArchived = 'service_monitoring.form_template_archived';

    // Work standards: sub-services, main tasks and task standards (BPR plans)
    case WorkStructureChanged = 'work_standards.structure_changed';
    case WorkStandardSaved = 'work_standards.standard_saved';
    case WorkStandardApproved = 'work_standards.standard_approved';
    case WorkStandardRetired = 'work_standards.standard_retired';

    // Assessment Form Builder
    case AssessmentFormCreated = 'assessment_forms.created';
    case AssessmentFormDraftSaved = 'assessment_forms.draft_saved';
    case AssessmentFormValidated = 'assessment_forms.validated';
    case AssessmentFormPublished = 'assessment_forms.published';
    case AssessmentFormVersionCreated = 'assessment_forms.version_created';
    case AssessmentFormCloned = 'assessment_forms.cloned';
    case AssessmentFormArchived = 'assessment_forms.archived';
    case AssessmentFormDraftDiscarded = 'assessment_forms.draft_discarded';
    case AssessmentRecordChanged = 'assessment_records.changed';

    // Assessment Oversight & Compliance
    case AssessmentCycleChanged = 'assessment_oversight.cycle_changed';
    case AssessmentCycleOrganizationChanged = 'assessment_oversight.cycle_organization_changed';
    case AssessmentEligibilitySnapshotCreated = 'assessment_oversight.eligibility_snapshot_created';
    case AssessmentEligibilityFinalized = 'assessment_oversight.eligibility_finalized';
    case AssessmentEligibilityRestored = 'assessment_oversight.eligibility_restored';
    case AssessmentExclusionRequested = 'assessment_oversight.exclusion_requested';
    case AssessmentExclusionApproved = 'assessment_oversight.exclusion_approved';
    case AssessmentExclusionRejected = 'assessment_oversight.exclusion_rejected';
    case AssessmentExclusionWithdrawn = 'assessment_oversight.exclusion_withdrawn';
    case AssessmentUnassessedReasonChanged = 'assessment_oversight.unassessed_reason_changed';
    case AssessmentResultBandPolicyChanged = 'assessment_oversight.result_band_policy_changed';
    case AssessmentSubmissionSubmitted = 'assessment_submissions.submitted';
    case AssessmentSubmissionReviewStarted = 'assessment_submissions.review_started';
    case AssessmentSubmissionReturned = 'assessment_submissions.returned';
    case AssessmentSubmissionRejected = 'assessment_submissions.rejected';
    case AssessmentSubmissionVerified = 'assessment_submissions.verified';
    case AssessmentSubmissionFinalized = 'assessment_submissions.finalized';
    case AssessmentSubmissionOutdated = 'assessment_submissions.outdated';
    case AssessmentOversightExported = 'assessment_reports.exported';

    // Assessment Execution & Evaluator Workspace
    case AssessmentAssignmentsGenerated = 'assessments.assignments_generated';
    case AssessmentAssignmentCreated = 'assessments.assignment_created';
    case AssessmentEvaluatorChanged = 'assessments.evaluator_changed';
    case AssessmentConflictDeclared = 'assessments.conflict_declared';
    case AssessmentConflictRejected = 'assessments.conflict_rejected';
    case AssessmentDraftStarted = 'assessments.draft_started';
    case AssessmentResponseSubmitted = 'assessments.response_submitted';
    case AssessmentResponseReturned = 'assessments.response_returned';
    case AssessmentFinalized = 'assessments.finalized';
    case AssessmentReopened = 'assessments.reopened';
    case AssessmentAcknowledged = 'assessments.acknowledged';
    case AssessmentEvidenceUploaded = 'assessments.evidence_uploaded';
    case AssessmentEvidenceRemoved = 'assessments.evidence_removed';

    // Employee Discipline (docs/employee-discipline.md). Ids, statuses and
    // dates only: charge particulars, statements and testimony never.
    case DisciplinaryCaseCreated = 'discipline.case_created';
    case DisciplinaryCaseViewed = 'discipline.case_viewed';
    case DisciplinaryChargeRecorded = 'discipline.charge_recorded';
    case DisciplinaryCaseCharged = 'discipline.case_charged';
    case DisciplinarySummonsServed = 'discipline.summons_served';
    case DisciplinaryResponseRecorded = 'discipline.response_recorded';
    case DisciplinaryObjectionDecided = 'discipline.objection_decided';
    case DisciplinaryEvidenceAdded = 'discipline.evidence_added';
    case DisciplinaryEvidenceDownloaded = 'discipline.evidence_downloaded';
    case DisciplinaryWitnessRecorded = 'discipline.witness_recorded';
    case DisciplinaryMemberRecused = 'discipline.member_recused';
    case DisciplinaryFinalStatementRecorded = 'discipline.final_statement_recorded';
    case DisciplinaryRecommendationAdopted = 'discipline.recommendation_adopted';
    case DisciplinaryReportSubmitted = 'discipline.report_submitted';
    case DisciplinaryDecisionIssued = 'discipline.decision_issued';
    case DisciplinaryReferredToCommittee = 'discipline.referred_to_committee';
    case DisciplinarySuspended = 'discipline.suspended';
    case DisciplinarySuspensionLifted = 'discipline.suspension_lifted';
    case DisciplinarySuspensionBackPaid = 'discipline.suspension_back_paid';
    case DisciplinaryDecisionDelivered = 'discipline.decision_delivered';
    case DisciplinaryCaseDiscontinued = 'discipline.case_discontinued';
    case DisciplinaryCaseTerminated = 'discipline.case_terminated';
    case DisciplinaryCaseClosed = 'discipline.case_closed';
    case DisciplinaryAppealNoticed = 'discipline.appeal_noticed';
    case DisciplinaryAppealRecordCopyDelivered = 'discipline.appeal_record_copy_delivered';
    case DisciplinaryAppealFiled = 'discipline.appeal_filed';
    case DisciplinaryAppealOutcomeRecorded = 'discipline.appeal_outcome_recorded';
    case DisciplinaryAppealImplemented = 'discipline.appeal_implemented';
    // Organization Design & Workforce Planning (docs/organization-design-workforce-planning-plan.md)
    // Legal sources and legacy baselines (docs/organization-design-legacy-baseline-plan.md)
    case LegalSourceCreated = 'organization_design.legal_source_created';
    case LegalSourceUpdated = 'organization_design.legal_source_updated';
    case LegalSourceStatusChanged = 'organization_design.legal_source_status_changed';
    case LegalSourceDeleted = 'organization_design.legal_source_deleted';
    case LegalSourceAttachmentAdded = 'organization_design.legal_source_attachment_added';
    case LegalSourceAttachmentRemoved = 'organization_design.legal_source_attachment_removed';
    case LegalSourceAttachmentDownloaded = 'organization_design.legal_source_attachment_downloaded';
    case LegalSourceCited = 'organization_design.legal_source_cited';
    case LegalSourceCitationRemoved = 'organization_design.legal_source_citation_removed';
    case LegacyBaselineCreated = 'organization_design.legacy_baseline_created';
    case LegacyBaselineUpdated = 'organization_design.legacy_baseline_updated';
    case LegacyBaselineStepSaved = 'organization_design.legacy_baseline_step_saved';
    case LegacyBaselineSubmitted = 'organization_design.legacy_baseline_submitted';
    case LegacyBaselineReturned = 'organization_design.legacy_baseline_returned';
    case LegacyBaselineApproved = 'organization_design.legacy_baseline_approved';
    case LegacyBaselinePublished = 'organization_design.legacy_baseline_published';
    case LegacyBaselineSuperseded = 'organization_design.legacy_baseline_superseded';
    case LegacyBaselineCancelled = 'organization_design.legacy_baseline_cancelled';
    case DesignImportUploaded = 'organization_design.import_uploaded';
    case DesignImportValidated = 'organization_design.import_validated';
    case DesignImportMapped = 'organization_design.import_mapped';
    case DesignImportCommitted = 'organization_design.import_committed';
    case DesignImportCancelled = 'organization_design.import_cancelled';
    case DesignSuggestionGenerated = 'organization_design.suggestion_generated';
    case DesignSuggestionApplied = 'organization_design.suggestion_applied';
    case DesignSuggestionRejected = 'organization_design.suggestion_rejected';
    case MandateCreated = 'organization_design.mandate_created';
    case MandateUpdated = 'organization_design.mandate_updated';
    case MandatePublished = 'organization_design.mandate_published';
    case MandateSuperseded = 'organization_design.mandate_superseded';
    case MandateCancelled = 'organization_design.mandate_cancelled';
    case PowerSaved = 'organization_design.power_saved';
    case PowerRemoved = 'organization_design.power_removed';
    case FunctionSaved = 'organization_design.function_saved';
    case FunctionMoved = 'organization_design.function_moved';
    case FunctionRemoved = 'organization_design.function_removed';
    case ServiceCreated = 'organization_design.service_created';
    case ServiceUpdated = 'organization_design.service_updated';
    case ServicePublished = 'organization_design.service_published';
    case ServiceSuperseded = 'organization_design.service_superseded';
    case ServiceCancelled = 'organization_design.service_cancelled';
    case ClassificationSaved = 'organization_design.classification_saved';
    case ClassificationImported = 'organization_design.classification_imported';
    case ProcessCreated = 'organization_design.process_created';
    case ProcessUpdated = 'organization_design.process_updated';
    case ProcessPublished = 'organization_design.process_published';
    case ProcessSuperseded = 'organization_design.process_superseded';
    case ProcessCancelled = 'organization_design.process_cancelled';
    case ActivitySaved = 'organization_design.activity_saved';
    case ActivityMoved = 'organization_design.activity_moved';
    case ActivityRemoved = 'organization_design.activity_removed';
    case TaskSaved = 'organization_design.task_saved';
    case TaskRemoved = 'organization_design.task_removed';
    case WorkItemIoSynced = 'organization_design.work_item_io_synced';
    case PositionTaskLinked = 'organization_design.position_task_linked';
    case WorkRequirementsSynced = 'organization_design.work_requirements_synced';
    case ProfessionSaved = 'organization_design.profession_saved';
    case CompetencyCatalogSaved = 'organization_design.competency_catalog_saved';
    case DesignStudyCreated = 'organization_design.study_created';
    case DesignStudyUpdated = 'organization_design.study_updated';
    case DesignStudyApproved = 'organization_design.study_approved';
    case UnitProposalSaved = 'organization_design.unit_proposal_saved';
    case UnitProposalRemoved = 'organization_design.unit_proposal_removed';
    case UnitProposalConverted = 'organization_design.unit_proposal_converted';
    case UnitProposalImplemented = 'organization_design.unit_proposal_implemented';
    case ResponsibilitiesSynced = 'organization_design.responsibilities_synced';
    case ResponsibilityTypeSaved = 'organization_design.responsibility_type_saved';
    case MethodologyCreated = 'organization_design.methodology_created';
    case MethodologyUpdated = 'organization_design.methodology_updated';
    case MethodologyPublished = 'organization_design.methodology_published';
    case ManpowerPlanCreated = 'organization_design.manpower_plan_created';
    case ManpowerPlanUpdated = 'organization_design.manpower_plan_updated';
    case ManpowerPlanApproved = 'organization_design.manpower_plan_approved';
    case ManpowerLineSaved = 'organization_design.manpower_line_saved';
    case ManpowerLineCalculated = 'organization_design.manpower_line_calculated';
    case ManpowerLineRemoved = 'organization_design.manpower_line_removed';
    case PositionRequirementGenerated = 'organization_design.position_requirement_generated';
    case PositionRequirementImplemented = 'organization_design.position_requirement_implemented';
    case PositionProfileCreated = 'organization_design.position_profile_created';
    case PositionProfileUpdated = 'organization_design.position_profile_updated';
    case PositionProfilePublished = 'organization_design.position_profile_published';
    case PositionWorkLinksSynced = 'organization_design.position_work_links_synced';
    case PositionRequirementsSynced = 'organization_design.position_requirements_synced';
    case PositionRequirementsDerived = 'organization_design.position_requirements_derived';
    case JobDescriptionCreated = 'organization_design.job_description_created';
    case JobDescriptionRegenerated = 'organization_design.job_description_regenerated';
    case JobDescriptionSectionUpdated = 'organization_design.job_description_section_updated';
    case JobDescriptionApproved = 'organization_design.job_description_approved';
    case JobDescriptionPublished = 'organization_design.job_description_published';
    case ReportExported = 'organization_design.report_exported';
    case MappingSuggestionsApplied = 'organization_design.mapping_suggestions_applied';
    case OccupationLinked = 'organization_design.occupation_linked';
    case CompetencyLinked = 'organization_design.competency_linked';
    case PositionServiceLinked = 'organization_design.position_service_linked';

    /*
     * Executive Situation Room categories. Aggregates are not audited per
     * view; what is audited is what reaches beyond aggregates (an
     * employee-level breakdown) and what leaves the system (an export). The
     * Action Register and Community Voice events are listed above.
     */
    case SituationRoomEmployeeBreakdownViewed = 'situation_room.employee_breakdown_viewed';
    case SituationRoomExported = 'situation_room.exported';
    // Communication & Collaboration: metadata only, never message content (docs/communication-module.md).
    case CommunicationGroupCreated = 'communication.group_created';
    case CommunicationGroupUpdated = 'communication.group_updated';
    case CommunicationGroupArchived = 'communication.group_archived';
    case CommunicationChannelCreated = 'communication.channel_created';
    case CommunicationChannelUpdated = 'communication.channel_updated';
    case CommunicationChannelArchived = 'communication.channel_archived';
    case CommunicationMemberAdded = 'communication.member_added';
    case CommunicationMemberRemoved = 'communication.member_removed';
    case CommunicationMemberRoleChanged = 'communication.member_role_changed';
    case CommunicationMembershipsSynced = 'communication.memberships_synced';
    case CommunicationAnnouncementCreated = 'communication.announcement_created';
    case CommunicationAnnouncementUpdated = 'communication.announcement_updated';
    case CommunicationAnnouncementTargetsChanged = 'communication.announcement_targets_changed';
    case CommunicationAnnouncementPublished = 'communication.announcement_published';
    case CommunicationAnnouncementCancelled = 'communication.announcement_cancelled';
    case CommunicationAnnouncementExpired = 'communication.announcement_expired';
    case CommunicationAcknowledgementsExported = 'communication.acknowledgements_exported';
    case CommunicationMessageModeratorDeleted = 'communication.message_moderator_deleted';
    case CommunicationReportCreated = 'communication.report_created';
    case CommunicationReportReviewed = 'communication.report_reviewed';
    case CommunicationReportedContentAccessed = 'communication.reported_content_accessed';
    case CommunicationAccessRequested = 'communication.access_requested';
    case CommunicationAccessDecided = 'communication.access_decided';
    case CommunicationAccessRevoked = 'communication.access_revoked';
    case CommunicationAccessUsed = 'communication.access_used';
    case CommunicationAttachmentDownloaded = 'communication.attachment_downloaded';
    case CommunicationSettingsUpdated = 'communication.settings_updated';
    case CommunicationRetentionApplied = 'communication.retention_applied';
    case CommunicationTaskCreated = 'communication.task_created';
    case CommunicationUserBlocked = 'communication.user_blocked';

    /*
     * Addis One Intelligence (docs/intelligence-architecture.md). Human decisions
     * on machine findings; never the finding itself.
     */
    case IntelligenceIncidentUpdated = 'intelligence.incident_updated';
    case IntelligenceRecommendationReviewed = 'intelligence.recommendation_reviewed';
    case IntelligenceAiRunRecorded = 'intelligence.ai_run_recorded';
    case IntelligenceKnowledgeAsked = 'intelligence.knowledge_asked';
    case IntelligenceKnowledgeDocumentChanged = 'intelligence.knowledge_document_changed';
    case IntelligenceAlertUpdated = 'intelligence.alert_updated';
    case IntelligenceIncidentExplained = 'intelligence.incident_explained';

    /*
     * Addis One Assistant and support tickets (docs/assistant/architecture.md).
     * Sensitive tool use and ticket lifecycle; never ordinary chat text.
     */
    case AssistantToolUsed = 'assistant.tool_used';
    case SupportTicketCreated = 'support.ticket_created';
    case SupportTicketUpdated = 'support.ticket_updated';

    /*
     * Event integration layer (docs/integration/transactional-outbox.md).
     * Subscription governance, secret rotation, replay and payload inspection.
     */
    case IntegrationSubscriptionChanged = 'integration.subscription_changed';
    case IntegrationSecretRotated = 'integration.secret_rotated';
    case IntegrationReplayRequested = 'integration.replay_requested';
    case IntegrationPayloadViewed = 'integration.payload_viewed';
    case ReceptionConfigurationChanged = 'reception.configuration_changed';
    case ReceptionVisitorCheckedIn = 'reception.visitor_checked_in';
    case ReceptionQueueChanged = 'reception.queue_changed';
    case ReceptionAppointmentChanged = 'reception.appointment_changed';
    case ReceptionReferralChanged = 'reception.referral_changed';
    case ReceptionReportExported = 'reception.report_exported';

    /*
     * Tribunal Court (Modules/Court, ADR 0020): every court record change, with
     * personal fields redacted, so the court's activity is on the EUISIS audit log.
     */
    case CourtRecordCreated = 'court_record.created';
    case CourtRecordUpdated = 'court_record.updated';
    case CourtRecordDeleted = 'court_record.deleted';
    case CourtRecordRestored = 'court_record.restored';

    /*
     * Reporting lines (ADR 0025): temporary authority is always written down —
     * who appointed or delegated, to whom, for what, until when, and who ended it.
     */
    case ActingAppointmentCreated = 'reporting_lines.acting_appointment_created';
    case ActingAppointmentRevoked = 'reporting_lines.acting_appointment_revoked';
    case SupervisorDelegationCreated = 'reporting_lines.delegation_created';
    case SupervisorDelegationRevoked = 'reporting_lines.delegation_revoked';
    case UnitHeadApplied = 'reporting_lines.unit_head_applied';

    /*
     * Institutional Reporting & Compliance (Modules/Reporting): configuration,
     * every workflow decision, deadline and applicability changes, and each
     * file or export handed out.
     */
    case ReportingTypeSaved = 'reporting.type_saved';
    case ReportingTemplatePublished = 'reporting.template_published';
    case ReportingScheduleSaved = 'reporting.schedule_saved';
    case ReportingCyclePublished = 'reporting.cycle_published';
    case ReportingSubmitted = 'reporting.submitted';
    case ReportingReviewDecided = 'reporting.review_decided';
    case ReportingReviewReassigned = 'reporting.review_reassigned';
    case ReportingReopened = 'reporting.reopened';
    case ReportingExtensionRequested = 'reporting.extension_requested';
    case ReportingExtensionDecided = 'reporting.extension_decided';
    case ReportingApplicabilityChanged = 'reporting.applicability_changed';
    case ReportingObligationReassigned = 'reporting.obligation_reassigned';
    case ReportingFollowUpSaved = 'reporting.follow_up_saved';
    case ReportingConsolidated = 'reporting.consolidated';
    case ReportingFileDownloaded = 'reporting.file_downloaded';
    case ReportingExported = 'reporting.exported';
    case ReportingSettingsChanged = 'reporting.settings_changed';

    /*
     * Employee leave (Modules/Leave, ADR 0039): every request and decision,
     * every change to a balance, the legal figures, and each piece of
     * evidence handed out.
     */
    case LeaveRequested = 'leave.requested';
    case LeaveSupervisorDecided = 'leave.supervisor_decided';
    case LeaveApproved = 'leave.approved';
    case LeaveRejected = 'leave.rejected';
    case LeaveCancelled = 'leave.cancelled';
    case LeaveEndedEarly = 'leave.ended_early';
    case LeaveDeliveryRecorded = 'leave.delivery_recorded';
    case LeaveBalanceAdjusted = 'leave.balance_adjusted';
    case LeavePostponed = 'leave.postponed';
    case LeaveRulesChanged = 'leave.rules_changed';
    case LeaveDocumentDownloaded = 'leave.document_downloaded';
    case LeavePlanDecided = 'leave.plan_decided';

    /*
     * Work experience (Modules/WorkExperience, ADR 0040): what the office
     * recorded about an employee's service, every request for a certificate
     * and what became of it, each printing, and the signatory settings.
     */
    case WorkExperienceRecordSaved = 'work_experience.record_saved';
    case WorkExperienceRecordDeleted = 'work_experience.record_deleted';
    case WorkExperienceEvidenceDownloaded = 'work_experience.evidence_downloaded';
    case WorkExperienceRequested = 'work_experience.requested';
    case WorkExperienceAccepted = 'work_experience.accepted';
    case WorkExperienceReturned = 'work_experience.returned';
    case WorkExperienceCancelled = 'work_experience.cancelled';
    case WorkExperiencePrinted = 'work_experience.printed';
    case WorkExperienceSent = 'work_experience.sent';
    case WorkExperienceSettingsChanged = 'work_experience.settings_changed';

    /*
     * Knowledge sharing (Modules/KnowledgeSharing, ADR 0068): what the author
     * sent, took back or discarded; what the central institution approved,
     * sent back, refused, took down or put back; readers' reports and their
     * answers; and the settings.
     */
    case KnowledgeSubmitted = 'knowledge_sharing.submitted';
    case KnowledgeWithdrawn = 'knowledge_sharing.withdrawn';
    case KnowledgeDiscarded = 'knowledge_sharing.discarded';
    case KnowledgeApproved = 'knowledge_sharing.approved';
    case KnowledgeReturned = 'knowledge_sharing.returned';
    case KnowledgeRejected = 'knowledge_sharing.rejected';
    case KnowledgeRemoved = 'knowledge_sharing.removed';
    case KnowledgeRestored = 'knowledge_sharing.restored';
    case KnowledgeReported = 'knowledge_sharing.reported';
    case KnowledgeReportResolved = 'knowledge_sharing.report_resolved';
    case KnowledgeSettingsChanged = 'knowledge_sharing.settings_changed';
    case KnowledgeCategorySaved = 'knowledge_sharing.category_saved';

    /*
     * Personnel files (Modules/PersonnelFiles, ADR 0059): every file opened or
     * registered, every document scanned, replaced, removed or opened, every
     * movement of the paper, closures, shelf locations and the settings.
     */
    case PersonnelFileOpened = 'personnel_files.opened';
    case PersonnelFileArchiveRegistered = 'personnel_files.archive_registered';
    case PersonnelFileDocumentAdded = 'personnel_files.document_added';
    case PersonnelFileDocumentReplaced = 'personnel_files.document_replaced';
    case PersonnelFileDocumentRemoved = 'personnel_files.document_removed';
    case PersonnelFileDocumentViewed = 'personnel_files.document_viewed';
    case PersonnelFileSent = 'personnel_files.sent';
    case PersonnelFileReceived = 'personnel_files.received';
    case PersonnelFileMovementCancelled = 'personnel_files.movement_cancelled';
    case PersonnelFileClosed = 'personnel_files.closed';
    case PersonnelFileDetailsChanged = 'personnel_files.details_changed';
    case PersonnelFileSettingsChanged = 'personnel_files.settings_changed';

    /*
     * Attendance (Modules/Attendance, ADR 0062): every device registered,
     * changed or revoked, every correction asked for, recorded or decided,
     * every report exported and every settings change. Check-ins themselves
     * are their own append-only record.
     */
    case AttendanceDeviceRegistered = 'attendance.device_registered';
    case AttendanceDeviceChanged = 'attendance.device_changed';
    case AttendanceDeviceRevoked = 'attendance.device_revoked';
    case AttendanceCorrectionRequested = 'attendance.correction_requested';
    case AttendanceCorrectionRecorded = 'attendance.correction_recorded';
    case AttendanceCorrectionDecided = 'attendance.correction_decided';
    case AttendanceReportExported = 'attendance.report_exported';
    case AttendanceSettingsChanged = 'attendance.settings_changed';

    /*
     * Face verification (Modules/FaceVerification, ADR 0063): every consent
     * given or withdrawn, every enrolment made, refused as a duplicate or
     * removed, every settings change and every retention run. Each face check
     * is its own record (face_verification_attempts).
     */
    case FaceConsentGiven = 'face_verification.consent_given';
    case FaceConsentWithdrawn = 'face_verification.consent_withdrawn';
    case FaceEnrolled = 'face_verification.enrolled';
    case FaceEnrollmentRefused = 'face_verification.enrollment_refused';
    case FaceEnrollmentRemoved = 'face_verification.enrollment_removed';
    case FaceSettingsChanged = 'face_verification.settings_changed';
    case FaceDataPruned = 'face_verification.data_pruned';

    /*
     * Pay and benefits (Modules/Pay, ADR 0054): every pay line and allowance
     * opened or ended, the salary scale, the allowance types and the rates.
     */
    case PayRecordOpened = 'pay.record_opened';
    case PayAllowanceChanged = 'pay.allowance_changed';
    case PayScaleChanged = 'pay.scale_changed';
    case PaySettingsChanged = 'pay.settings_changed';

    /*
     * Training (Modules/Training, ADR 0069): every needs round saved, opened
     * or closed, every list of needs an institution sent, every decision on a
     * need, the yearly plan, every session scheduled, cancelled or finished,
     * and every participant put forward, confirmed or removed.
     */
    case TrainingRoundSaved = 'training.round_saved';
    case TrainingRoundOpened = 'training.round_opened';
    case TrainingRoundClosed = 'training.round_closed';
    case TrainingNeedsSubmitted = 'training.needs_submitted';
    case TrainingNeedDecided = 'training.need_decided';
    case TrainingProgramSaved = 'training.program_saved';
    case TrainingProgramCancelled = 'training.program_cancelled';
    case TrainingSessionSaved = 'training.session_saved';
    case TrainingSessionCancelled = 'training.session_cancelled';
    case TrainingSessionCompleted = 'training.session_completed';
    case TrainingParticipantNominated = 'training.participant_nominated';
    case TrainingParticipantConfirmed = 'training.participant_confirmed';
    case TrainingParticipantRemoved = 'training.participant_removed';

    /*
     * Human resource audit (Modules/HrAudit, ADR 0070): the yearly plan, every
     * audit opened, started, reported, closed or cancelled, its team and
     * working papers, every employee record an auditor opened, every step of
     * a finding, the evidence, the automatic checks and the settings.
     */
    case HrAuditPlanSaved = 'hr_audit.plan_saved';
    case HrAuditPlanApproved = 'hr_audit.plan_approved';
    case HrAuditEngagementOpened = 'hr_audit.engagement_opened';
    case HrAuditEngagementChanged = 'hr_audit.engagement_changed';
    case HrAuditTeamChanged = 'hr_audit.team_changed';
    case HrAuditEngagementStarted = 'hr_audit.engagement_started';
    case HrAuditCheckRecorded = 'hr_audit.check_recorded';
    case HrAuditSampleDrawn = 'hr_audit.sample_drawn';
    case HrAuditSampleReviewed = 'hr_audit.sample_reviewed';
    case HrAuditEmployeeRecordViewed = 'hr_audit.employee_record_viewed';
    case HrAuditEngagementReported = 'hr_audit.engagement_reported';
    case HrAuditEngagementClosed = 'hr_audit.engagement_closed';
    case HrAuditEngagementCancelled = 'hr_audit.engagement_cancelled';
    case HrAuditFindingDrafted = 'hr_audit.finding_drafted';
    case HrAuditFindingChanged = 'hr_audit.finding_changed';
    case HrAuditFindingDiscarded = 'hr_audit.finding_discarded';
    case HrAuditFindingIssued = 'hr_audit.finding_issued';
    case HrAuditFindingResponded = 'hr_audit.finding_responded';
    case HrAuditFindingResponseReviewed = 'hr_audit.finding_response_reviewed';
    case HrAuditFindingImplemented = 'hr_audit.finding_implemented';
    case HrAuditFindingVerified = 'hr_audit.finding_verified';
    case HrAuditFindingWithdrawn = 'hr_audit.finding_withdrawn';
    case HrAuditFindingEscalated = 'hr_audit.finding_escalated';
    case HrAuditAttachmentAdded = 'hr_audit.attachment_added';
    case HrAuditAttachmentViewed = 'hr_audit.attachment_viewed';
    case HrAuditObservationDismissed = 'hr_audit.observation_dismissed';
    case HrAuditObservationConverted = 'hr_audit.observation_converted';
    case HrAuditChecksRun = 'hr_audit.checks_run';
    case HrAuditSettingsChanged = 'hr_audit.settings_changed';
    case HrAuditChecklistChanged = 'hr_audit.checklist_changed';
}
