<?php

declare(strict_types=1);

use App\Http\Controllers\Core\CoreAssignmentController;
use App\Http\Controllers\Core\CoreAuditCenterController;
use App\Http\Controllers\Core\CoreDashboardController;
use App\Http\Controllers\Core\CoreDataQualityController;
use App\Http\Controllers\Core\CoreIntegrationCenterController;
use App\Http\Controllers\Core\CoreSettingsController;
use App\Http\Controllers\Core\CoreWorkspaceController;
use App\Http\Controllers\Employee\EmployeeCommitteesController;
use App\Http\Controllers\Employee\EmployeeCourtCaseController;
use App\Http\Controllers\Employee\EmployeeCourtCasesController;
use App\Http\Controllers\Employee\EmployeeCourtFilingController;
use App\Http\Controllers\Employee\EmployeeCourtPartiesController;
use App\Http\Controllers\Employee\EmployeePortalController;
use App\Http\Controllers\Employee\EmployeeReportingLineController;
use App\Http\Controllers\Employee\EmployeeSelfServiceController;
use App\Http\Controllers\Identity\FaydaVerificationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileDeviceController;
use App\Http\Controllers\Web\ActiveRoleController;
use App\Http\Controllers\Web\ApiManagementController;
use App\Http\Controllers\Web\AuditLogController;
use App\Http\Controllers\Web\BackupRecoveryController;
use App\Http\Controllers\Web\CodeRuleController;
use App\Http\Controllers\Web\CommunityVoiceRoomController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\EmployeeController;
use App\Http\Controllers\Web\EmployeeDuplicateController;
use App\Http\Controllers\Web\EmployeeImportController;
use App\Http\Controllers\Web\EmployeePortalReviewController;
use App\Http\Controllers\Web\EmployeePositionCorrectionController;
use App\Http\Controllers\Web\EntitlementController;
use App\Http\Controllers\Web\FloatingEmployeeController;
use App\Http\Controllers\Web\GradeLevelController;
use App\Http\Controllers\Web\HierarchyVersionController;
use App\Http\Controllers\Web\InstitutionOfficeController;
use App\Http\Controllers\Web\IntegrationController;
use App\Http\Controllers\Web\IsicActivityController;
use App\Http\Controllers\Web\OccupationController;
use App\Http\Controllers\Web\OrganizationalChangeRequestController;
use App\Http\Controllers\Web\OrganizationController;
use App\Http\Controllers\Web\OrganizationEdgeController;
use App\Http\Controllers\Web\OrganizationStructureImportController;
use App\Http\Controllers\Web\OrganizationTypeController;
use App\Http\Controllers\Web\OrganizationUnitController;
use App\Http\Controllers\Web\OrganizationUnitRelationshipController;
use App\Http\Controllers\Web\OrganizationUnitTypeController;
use App\Http\Controllers\Web\PermissionController;
use App\Http\Controllers\Web\PositionController;
use App\Http\Controllers\Web\PositionEstablishmentController;
use App\Http\Controllers\Web\PositionImportController;
use App\Http\Controllers\Web\PositionServiceController;
use App\Http\Controllers\Web\PublicHolidayController;
use App\Http\Controllers\Web\RecycleBinController;
use App\Http\Controllers\Web\ReportingLineController;
use App\Http\Controllers\Web\ReportingLines\ActingAppointmentController;
use App\Http\Controllers\Web\ReportingLines\ReportingHierarchyController;
use App\Http\Controllers\Web\ReportingLines\SupervisorDelegationController;
use App\Http\Controllers\Web\RoleController;
use App\Http\Controllers\Web\ScanPhotoController;
use App\Http\Controllers\Web\SituationRoom\SituationReportController;
use App\Http\Controllers\Web\SituationRoom\SituationRoomController;
use App\Http\Controllers\Web\SituationRoomActionController;
use App\Http\Controllers\Web\SystemSettingController;
use App\Http\Controllers\Web\TelegramLinkController;
use App\Http\Controllers\Web\TypographyTestController;
use App\Http\Controllers\Web\UserController;
use App\Http\Controllers\Web\UserOrganizationScopeController;
use App\Http\Controllers\Web\WorkingDaysController;
use App\Http\Controllers\Web\WorkStructureController;
use App\Http\Controllers\Web\WorkWeekController;
use App\Services\SituationRoom\Analytics\DataQualityAnalytics;
use App\Services\SituationRoom\SituationCategory;
use Illuminate\Http\Request;
use Illuminate\Routing\RedirectController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Modules\Cafeteria\Http\Controllers\CafeteriaAccessController;
use Modules\Cafeteria\Http\Controllers\CafeteriaAnalyticsController;
use Modules\Cafeteria\Http\Controllers\CafeteriaDashboardController;
use Modules\Cafeteria\Http\Controllers\CafeteriaDayRuleController;
use Modules\Cafeteria\Http\Controllers\CafeteriaNetworkController;
use Modules\Cafeteria\Http\Controllers\CafeteriaPayeeController;
use Modules\Cafeteria\Http\Controllers\CafeteriaProviderBranchController;
use Modules\Cafeteria\Http\Controllers\CafeteriaProviderController;
use Modules\Cafeteria\Http\Controllers\CafeteriaProviderDashboardController;
use Modules\Cafeteria\Http\Controllers\CafeteriaProviderUserController;
use Modules\Cafeteria\Http\Controllers\CafeteriaReportController;
use Modules\Cafeteria\Http\Controllers\CafeteriaServiceAssignmentController;
use Modules\Cafeteria\Http\Controllers\CafeteriaServicePolicyController;
use Modules\Cafeteria\Http\Controllers\CafeteriaSettingController;
use Modules\Cafeteria\Http\Controllers\CafeteriaSettlementController;
use Modules\Cafeteria\Http\Controllers\CafeteriaSpecialDayController;
use Modules\Cafeteria\Http\Controllers\CafeteriaSubsidyLedgerController;
use Modules\Cafeteria\Http\Controllers\CafeteriaSubsidyRuleController;
use Modules\Cafeteria\Http\Controllers\CafeteriaTransactionController;
use Modules\Cafeteria\Http\Controllers\EmployeeCafeteriaExclusionController;
use Modules\Cafeteria\Http\Controllers\ProviderPortal\ProviderDashboardController;
use Modules\Cafeteria\Http\Controllers\ProviderPortal\ProviderFoodOrderController;
use Modules\Cafeteria\Http\Controllers\ProviderPortal\ProviderLedgerController;
use Modules\Cafeteria\Http\Controllers\ProviderPortal\ProviderMenuController;
use Modules\Cafeteria\Http\Controllers\ProviderPortal\ProviderProfileController;
use Modules\Cafeteria\Http\Controllers\ProviderPortal\ProviderReportController;
use Modules\Cafeteria\Http\Controllers\ProviderPortal\ProviderScanController;
use Modules\Cafeteria\Http\Controllers\ProviderPortal\ProviderTransactionController;
use Modules\DailyWork\Http\Controllers\DailyActivityAttachmentController;
use Modules\DailyWork\Http\Controllers\DailyActivityController;
use Modules\DailyWork\Http\Controllers\DailyActivityReviewerController;
use Modules\DailyWork\Http\Controllers\DailyActivitySettingController;
use Modules\DailyWork\Http\Controllers\Employee\DailyActivityController as EmployeeDailyActivityController;
use Modules\Entitlements\Http\Controllers\Web\EntitlementRuleController;
use Modules\Entitlements\Http\Controllers\Web\ServiceProviderController;
use Modules\Entitlements\Http\Controllers\Web\ServiceTypeController;
use Modules\Feedback\Domain\Models\PublicCaseHandlingUnit;
use Modules\Feedback\Http\Controllers\EmployeeFeedbackQrController;
use Modules\Feedback\Http\Controllers\OrganizationFeedbackQrController;
use Modules\Feedback\Http\Controllers\PublicCaseHandlingUnitController;
use Modules\Feedback\Http\Controllers\PublicFeedbackEmployeePhotoController;
use Modules\Feedback\Http\Controllers\PublicFeedbackOrganizationLogoController;
use Modules\Feedback\Http\Controllers\PublicFeedbackQuestionnaireController;
use Modules\Feedback\Http\Controllers\PublicFeedbackReferralController;
use Modules\Feedback\Http\Controllers\PublicFeedbackReportController;
use Modules\Feedback\Http\Controllers\PublicFeedbackRoutingRuleController;
use Modules\Feedback\Http\Controllers\PublicFeedbackSettingsController;
use Modules\Feedback\Http\Controllers\PublicFeedbackSubjectController;
use Modules\Feedback\Http\Controllers\PublicServiceFeedbackController;
use Modules\Feedback\Http\Controllers\PublicSubmissionListController;
use Modules\Feedback\Http\Controllers\PublicSubmissionTrackingController;
use Modules\Feedback\Http\Controllers\ServiceFeedbackController;
use Modules\Feedback\Http\Controllers\ServiceSubmissionController;
use Modules\Feedback\Http\Middleware\ThrottlePublicSubmissions;
use Modules\IdCards\Application\Services\CardQrSigner;
use Modules\IdCards\Domain\Models\IdCard;
use Modules\IdCards\Http\Controllers\CardPrintBatchController;
use Modules\IdCards\Http\Controllers\CardPrinterProfileController;
use Modules\IdCards\Http\Controllers\CardPrintStationController;
use Modules\IdCards\Http\Controllers\CardReprintController;
use Modules\IdCards\Http\Controllers\CardRequestController;
use Modules\IdCards\Http\Controllers\IdCardBulkPrintController;
use Modules\IdCards\Http\Controllers\IdCardController;
use Modules\IdCards\Http\Controllers\IdCardExportController;
use Modules\IdCards\Http\Controllers\IdCardSettingsController;
use Modules\IdCards\Http\Controllers\IdCardTemplateController;
use Modules\IdCards\Http\Controllers\NfcAdminController;
use Modules\IdCards\Http\Controllers\NfcManagementController;
use Modules\IdCards\Http\Controllers\NfcTerminalController;
use Modules\IdCards\Http\Controllers\PublicIdCheckerController;
use Modules\Providers\Http\Controllers\Portal\ProviderLoginController;
use Modules\Providers\Http\Controllers\Portal\ProviderPasswordResetController;
use Modules\Providers\Http\Controllers\ProviderUserController;
use Modules\PublicComplaints\Http\Controllers\ComplaintDashboardController;
use Modules\PublicSite\Http\Controllers\PublicAnnouncementController;
use Modules\PublicSite\Http\Controllers\PublicHomeController;
use Modules\PublicSite\Http\Controllers\PublicServicesController;
use Modules\PublicSite\Http\Controllers\PublicSiteManagementController;
use Modules\PublicSite\Http\Controllers\PublicSupportController;
use Modules\PublicSite\Http\Controllers\PublicVerifyController;
use Modules\Recruitment\Http\Controllers\VacancyAnnouncementController;
use Modules\Recruitment\Http\Controllers\VacancyApplicationController;
use Modules\TipOffs\Http\Controllers\TipOffDashboardController;
use Modules\Transfer\Http\Controllers\EmployeeTransferPortalController;
use Modules\Transfer\Http\Controllers\PublicTransferAnnouncementController;
use Modules\Transfer\Http\Controllers\TransferAnnouncementController;
use Modules\Transfer\Http\Controllers\TransferApplicationController;
use Modules\Transfer\Http\Controllers\TransferDashboardController;
use Modules\Transfer\Http\Controllers\TransferSettingController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportDashboardController as ProviderTransportDashboardController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportDeviceController as ProviderTransportDeviceController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportDriverController as ProviderTransportDriverController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportExceptionController as ProviderTransportExceptionController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportInvoiceController as ProviderTransportInvoiceController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportReportController as ProviderTransportReportController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportRouteController as ProviderTransportRouteController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportScanController as ProviderTransportScanController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportSettlementController as ProviderTransportSettlementController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportTransactionController as ProviderTransportTransactionController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportTripController as ProviderTransportTripController;
use Modules\Transport\Http\Controllers\ProviderPortal\TransportVehicleController as ProviderTransportVehicleController;
use Modules\Transport\Http\Controllers\TransportContractController;
use Modules\Transport\Http\Controllers\TransportDeviceController;
use Modules\Transport\Http\Controllers\TransportDriverController;
use Modules\Transport\Http\Controllers\TransportEligibilityController;
use Modules\Transport\Http\Controllers\TransportExceptionController;
use Modules\Transport\Http\Controllers\TransportInvoiceController;
use Modules\Transport\Http\Controllers\TransportManualLookupController;
use Modules\Transport\Http\Controllers\TransportOrganizationLookupController;
use Modules\Transport\Http\Controllers\TransportOverviewController;
use Modules\Transport\Http\Controllers\TransportPassController;
use Modules\Transport\Http\Controllers\TransportProviderController;
use Modules\Transport\Http\Controllers\TransportReportController;
use Modules\Transport\Http\Controllers\TransportRouteController;
use Modules\Transport\Http\Controllers\TransportRouteStopController;
use Modules\Transport\Http\Controllers\TransportScanController;
use Modules\Transport\Http\Controllers\TransportScheduleController;
use Modules\Transport\Http\Controllers\TransportSettingsController;
use Modules\Transport\Http\Controllers\TransportSettlementController;
use Modules\Transport\Http\Controllers\TransportTransactionController;
use Modules\Transport\Http\Controllers\TransportTripController;
use Modules\Transport\Http\Controllers\TransportVehicleController;

// Public home — content from Public Site Management. `public.site` shows the
// maintenance notice instead when an administrator switches the site off.
Route::get('/', PublicHomeController::class)->middleware('public.site')->name('home');

// /cafe → the cafeteria's own provider sign-in
Route::get('/cafe', fn () => redirect()->route('provider.portal.cafeteria.login'))->name('cafe.login');

/*
 * /employee and /employee/login → employee sign-in shortcut.
 *
 * Both spellings are served: the sibling portals live at
 * /provider/portal/login and /cafeteria/portal/login, so /employee/login is
 * the address people reach for, and it used to 404.
 *
 * An authenticated visitor is sent to their own portal rather than handed to
 * the `guest` middleware. That middleware's default target is the admin
 * dashboard, which an employee-only account has no permission to view — so
 * the shortcut answered a signed-in employee with a 403.
 */
$employeeLoginShortcut = static fn () => redirect()->route(
    Auth::check() ? 'employee.portal' : 'login'
);

Route::get('/employee', $employeeLoginShortcut)->name('employee.login.redirect');
Route::get('/employee/login', $employeeLoginShortcut)->name('employee.login');

/*
 * Provider Portal — sign-in (guest only, `provider` guard).
 *
 * Cafeteria and transport each have their own sign-in page and look; both
 * sign in to the same guard, so a provider running both keeps one account.
 * /provider/portal/login asks which portal, so existing links keep working,
 * and its POST stays as the undivided sign-in for forms loaded before the split.
 */
Route::middleware('guest:provider')->prefix('provider/portal')->name('provider.portal.')->group(function (): void {
    Route::get('/login', [ProviderLoginController::class, 'create'])->name('login');
    Route::post('/login', [ProviderLoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');

    Route::get('/cafeteria/login', [ProviderLoginController::class, 'createCafeteria'])->name('cafeteria.login');
    Route::post('/cafeteria/login', [ProviderLoginController::class, 'storeCafeteria'])
        ->middleware('throttle:5,1')
        ->name('cafeteria.login.store');

    Route::get('/transport/login', [ProviderLoginController::class, 'createTransport'])->name('transport.login');
    Route::post('/transport/login', [ProviderLoginController::class, 'storeTransport'])
        ->middleware('throttle:5,1')
        ->name('transport.login.store');

    // Self-service reset: a code sent to the account's email or phone.
    Route::get('/forgot-password', [ProviderPasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ProviderPasswordResetController::class, 'send'])
        ->middleware('throttle:5,1')
        ->name('password.send');
    Route::delete('/forgot-password', [ProviderPasswordResetController::class, 'cancel'])->name('password.cancel');
    Route::post('/reset-password', [ProviderPasswordResetController::class, 'reset'])
        ->middleware('throttle:10,1')
        ->name('password.reset');
});

// Cafeteria Provider Portal — authenticated pages (cafeteria_provider guard)
Route::middleware(['auth:provider', 'provider.portal', 'provider.portal.context'])
    ->prefix('provider/portal')
    ->name('provider.portal.')
    ->group(function (): void {
        Route::post('/logout', [ProviderLoginController::class, 'destroy'])->name('logout');
        Route::get('/dashboard', ProviderDashboardController::class)->name('dashboard');
        Route::get('/scan', [ProviderScanController::class, 'index'])->name('scan');
        Route::get('/scan/mobile', [ProviderScanController::class, 'mobile'])->name('scan.mobile');
        Route::post('/scan', [ProviderScanController::class, 'store'])->middleware('throttle:60,1')->name('scan.store');
        Route::get('/scan/today', [ProviderScanController::class, 'today'])->name('scan.today');
        Route::get('/scan/calendar', [ProviderScanController::class, 'calendar'])->name('scan.calendar');
        Route::get('/transactions', [ProviderTransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/export', [ProviderTransactionController::class, 'export'])->middleware('throttle:10,1')->name('transactions.export');
        Route::get('/transactions/export/csv', [ProviderTransactionController::class, 'exportCsv'])->middleware('throttle:10,1')->name('transactions.export.csv');
        Route::get('/transactions/export/xlsx', [ProviderTransactionController::class, 'exportXlsx'])->middleware('throttle:10,1')->name('transactions.export.xlsx');
        Route::get('/transactions/export/pdf', [ProviderTransactionController::class, 'exportPdf'])->middleware('throttle:10,1')->name('transactions.export.pdf');
        Route::get('/transactions/export/payment-claim', [ProviderTransactionController::class, 'exportPaymentClaim'])->middleware('throttle:10,1')->name('transactions.export.payment-claim');
        Route::get('/transactions/export/payment-claim/xlsx', [ProviderTransactionController::class, 'exportPaymentClaimXlsx'])->middleware('throttle:10,1')->name('transactions.export.payment-claim.xlsx');
        Route::get('/transactions/export/payment-claim/pdf', [ProviderTransactionController::class, 'exportPaymentClaimPdf'])->middleware('throttle:10,1')->name('transactions.export.payment-claim.pdf');
        Route::get('/transactions/{transaction}', [ProviderTransactionController::class, 'show'])->name('transactions.show');
        Route::get('/ledger', [ProviderLedgerController::class, 'index'])->name('ledger.index');
        Route::get('/menus', [ProviderMenuController::class, 'index'])->name('menus.index');
        Route::get('/menus/create', [ProviderMenuController::class, 'create'])->name('menus.create');
        Route::post('/menus', [ProviderMenuController::class, 'store'])->name('menus.store');
        Route::get('/menus/{menu}', [ProviderMenuController::class, 'show'])->name('menus.show');
        Route::get('/menus/{menu}/edit', [ProviderMenuController::class, 'edit'])->name('menus.edit');
        Route::match(['put', 'patch'], '/menus/{menu}', [ProviderMenuController::class, 'update'])->name('menus.update');
        Route::post('/menus/{menu}/publish', [ProviderMenuController::class, 'publish'])->name('menus.publish');
        Route::post('/menus/{menu}/close', [ProviderMenuController::class, 'close'])->name('menus.close');
        Route::delete('/menus/{menu}', [ProviderMenuController::class, 'destroy'])->name('menus.destroy');
        Route::get('/orders', [ProviderFoodOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [ProviderFoodOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/confirm', [ProviderFoodOrderController::class, 'confirm'])->name('orders.confirm');
        Route::post('/orders/{order}/prepare', [ProviderFoodOrderController::class, 'prepare'])->name('orders.prepare');
        Route::post('/orders/{order}/serve', [ProviderFoodOrderController::class, 'serve'])->name('orders.serve');
        Route::post('/orders/{order}/reject', [ProviderFoodOrderController::class, 'reject'])->name('orders.reject');
        Route::post('/orders/{order}/cancel', [ProviderFoodOrderController::class, 'cancel'])->name('orders.cancel');
        Route::get('/reports', [ProviderReportController::class, 'index'])->name('reports.index');
        Route::middleware('provider.service:cafeteria')->prefix('cafeteria')->name('cafeteria.')->group(function (): void {
            Route::get('/', ProviderDashboardController::class)->name('dashboard');
            Route::get('/scan', [ProviderScanController::class, 'index'])->name('scan');
            Route::get('/scan/mobile', [ProviderScanController::class, 'mobile'])->name('scan.mobile');
            Route::post('/scan', [ProviderScanController::class, 'store'])->middleware('throttle:60,1')->name('scan.store');
            Route::get('/scan/today', [ProviderScanController::class, 'today'])->name('scan.today');
            Route::get('/scan/calendar', [ProviderScanController::class, 'calendar'])->name('scan.calendar');
            Route::get('/transactions', [ProviderTransactionController::class, 'index'])->name('transactions.index');
            Route::get('/transactions/export', [ProviderTransactionController::class, 'export'])->middleware('throttle:10,1')->name('transactions.export');
            Route::get('/transactions/export/csv', [ProviderTransactionController::class, 'exportCsv'])->middleware('throttle:10,1')->name('transactions.export.csv');
            Route::get('/transactions/export/xlsx', [ProviderTransactionController::class, 'exportXlsx'])->middleware('throttle:10,1')->name('transactions.export.xlsx');
            Route::get('/transactions/export/pdf', [ProviderTransactionController::class, 'exportPdf'])->middleware('throttle:10,1')->name('transactions.export.pdf');
            Route::get('/transactions/export/payment-claim', [ProviderTransactionController::class, 'exportPaymentClaim'])->middleware('throttle:10,1')->name('transactions.export.payment-claim');
            Route::get('/transactions/export/payment-claim/xlsx', [ProviderTransactionController::class, 'exportPaymentClaimXlsx'])->middleware('throttle:10,1')->name('transactions.export.payment-claim.xlsx');
            Route::get('/transactions/export/payment-claim/pdf', [ProviderTransactionController::class, 'exportPaymentClaimPdf'])->middleware('throttle:10,1')->name('transactions.export.payment-claim.pdf');
            Route::get('/transactions/{transaction}', [ProviderTransactionController::class, 'show'])->name('transactions.show');
            Route::get('/ledger', [ProviderLedgerController::class, 'index'])->name('ledger.index');
            Route::get('/menus', [ProviderMenuController::class, 'index'])->name('menus.index');
            Route::get('/menus/create', [ProviderMenuController::class, 'create'])->name('menus.create');
            Route::post('/menus', [ProviderMenuController::class, 'store'])->name('menus.store');
            Route::get('/menus/{menu}', [ProviderMenuController::class, 'show'])->name('menus.show');
            Route::get('/menus/{menu}/edit', [ProviderMenuController::class, 'edit'])->name('menus.edit');
            Route::match(['put', 'patch'], '/menus/{menu}', [ProviderMenuController::class, 'update'])->name('menus.update');
            Route::post('/menus/{menu}/publish', [ProviderMenuController::class, 'publish'])->name('menus.publish');
            Route::post('/menus/{menu}/close', [ProviderMenuController::class, 'close'])->name('menus.close');
            Route::delete('/menus/{menu}', [ProviderMenuController::class, 'destroy'])->name('menus.destroy');
            Route::get('/orders', [ProviderFoodOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [ProviderFoodOrderController::class, 'show'])->name('orders.show');
            Route::post('/orders/{order}/confirm', [ProviderFoodOrderController::class, 'confirm'])->name('orders.confirm');
            Route::post('/orders/{order}/prepare', [ProviderFoodOrderController::class, 'prepare'])->name('orders.prepare');
            Route::post('/orders/{order}/serve', [ProviderFoodOrderController::class, 'serve'])->name('orders.serve');
            Route::post('/orders/{order}/reject', [ProviderFoodOrderController::class, 'reject'])->name('orders.reject');
            Route::post('/orders/{order}/cancel', [ProviderFoodOrderController::class, 'cancel'])->name('orders.cancel');
            Route::get('/reports', [ProviderReportController::class, 'index'])->name('reports.index');
        });
        Route::middleware('provider.service:transport')->prefix('transport')->name('transport.')->group(function (): void {
            Route::get('/', ProviderTransportDashboardController::class)->name('index');
            Route::get('/dashboard', ProviderTransportDashboardController::class)->name('dashboard');
            Route::get('/scan', [ProviderTransportScanController::class, 'index'])->middleware('provider.permission:provider.transport.scan')->name('scan');
            Route::post('/scan', [ProviderTransportScanController::class, 'store'])->middleware(['provider.permission:provider.transport.scan', 'throttle:60,1'])->name('scan.store');
            Route::get('/scan/today', [ProviderTransportScanController::class, 'today'])->middleware('provider.permission:provider.transport.scan')->name('scan.today');
            Route::post('/scan/lookup', TransportManualLookupController::class)->middleware(['provider.permission:provider.transport.manual_exception', 'throttle:30,1'])->name('scan.lookup');
            Route::get('/transactions', [ProviderTransportTransactionController::class, 'index'])->middleware('provider.permission:provider.transport.reports.view')->name('transactions.index');
            Route::get('/transactions/export/csv', [ProviderTransportTransactionController::class, 'exportCsv'])->middleware(['provider.permission:provider.transport.reports.view', 'throttle:10,1'])->name('transactions.export.csv');
            Route::get('/transactions/{transaction}', [ProviderTransportTransactionController::class, 'show'])->middleware('provider.permission:provider.transport.reports.view')->name('transactions.show');
            Route::get('/routes', [ProviderTransportRouteController::class, 'index'])->middleware('provider.permission:provider.transport.routes.manage')->name('routes.index');
            Route::get('/routes/create', [ProviderTransportRouteController::class, 'create'])->middleware('provider.permission:provider.transport.routes.manage')->name('routes.create');
            Route::post('/routes', [ProviderTransportRouteController::class, 'store'])->middleware('provider.permission:provider.transport.routes.manage')->name('routes.store');
            Route::get('/routes/{route}/edit', [ProviderTransportRouteController::class, 'edit'])->middleware('provider.permission:provider.transport.routes.manage')->name('routes.edit');
            Route::patch('/routes/{route}', [ProviderTransportRouteController::class, 'update'])->middleware('provider.permission:provider.transport.routes.manage')->name('routes.update');
            Route::get('/vehicles', [ProviderTransportVehicleController::class, 'index'])->middleware('provider.permission:provider.transport.vehicles.manage')->name('vehicles.index');
            Route::get('/vehicles/create', [ProviderTransportVehicleController::class, 'create'])->middleware('provider.permission:provider.transport.vehicles.manage')->name('vehicles.create');
            Route::post('/vehicles', [ProviderTransportVehicleController::class, 'store'])->middleware('provider.permission:provider.transport.vehicles.manage')->name('vehicles.store');
            Route::get('/vehicles/{vehicle}/edit', [ProviderTransportVehicleController::class, 'edit'])->middleware('provider.permission:provider.transport.vehicles.manage')->name('vehicles.edit');
            Route::patch('/vehicles/{vehicle}', [ProviderTransportVehicleController::class, 'update'])->middleware('provider.permission:provider.transport.vehicles.manage')->name('vehicles.update');
            Route::get('/drivers', [ProviderTransportDriverController::class, 'index'])->middleware('provider.permission:provider.transport.drivers.manage')->name('drivers.index');
            Route::get('/drivers/create', [ProviderTransportDriverController::class, 'create'])->middleware('provider.permission:provider.transport.drivers.manage')->name('drivers.create');
            Route::post('/drivers', [ProviderTransportDriverController::class, 'store'])->middleware('provider.permission:provider.transport.drivers.manage')->name('drivers.store');
            Route::get('/drivers/{driver}/edit', [ProviderTransportDriverController::class, 'edit'])->middleware('provider.permission:provider.transport.drivers.manage')->name('drivers.edit');
            Route::patch('/drivers/{driver}', [ProviderTransportDriverController::class, 'update'])->middleware('provider.permission:provider.transport.drivers.manage')->name('drivers.update');
            Route::get('/trips', [ProviderTransportTripController::class, 'index'])->middleware('provider.permission:provider.transport.trips.manage')->name('trips.index');
            Route::get('/trips/create', [ProviderTransportTripController::class, 'create'])->middleware('provider.permission:provider.transport.trips.manage')->name('trips.create');
            Route::post('/trips', [ProviderTransportTripController::class, 'store'])->middleware('provider.permission:provider.transport.trips.manage')->name('trips.store');
            Route::get('/trips/{trip}/edit', [ProviderTransportTripController::class, 'edit'])->middleware('provider.permission:provider.transport.trips.manage')->name('trips.edit');
            Route::patch('/trips/{trip}', [ProviderTransportTripController::class, 'update'])->middleware('provider.permission:provider.transport.trips.manage')->name('trips.update');
            // Trip board, dispatch and manifests (provider tier: no organization column).
            Route::get('/trips/{trip}', [ProviderTransportTripController::class, 'show'])->middleware('provider.permission:provider.transport.trips.manage')->name('trips.show');
            Route::post('/trips/{trip}/dispatch', [ProviderTransportTripController::class, 'dispatch'])->middleware(['provider.permission:provider.transport.dispatch', 'throttle:60,1'])->name('trips.dispatch');
            Route::get('/trips/{trip}/manifest.pdf', [ProviderTransportTripController::class, 'manifestPdf'])->middleware(['provider.permission:provider.transport.manifests.view', 'throttle:20,1'])->name('trips.manifest.pdf');
            Route::get('/exceptions', [ProviderTransportExceptionController::class, 'index'])->middleware('provider.permission:provider.transport.exceptions.view')->name('exceptions.index');
            Route::get('/devices', [ProviderTransportDeviceController::class, 'index'])->middleware('provider.permission:provider.transport.devices.view')->name('devices.index');
            Route::post('/devices/{device}/revoke', [ProviderTransportDeviceController::class, 'revoke'])->middleware(['provider.permission:provider.transport.devices.view', 'throttle:10,1'])->name('devices.revoke');
            // Invoices and statements (feature transport_settlement).
            Route::middleware('provider.permission:provider.transport.invoices.manage')->group(function (): void {
                Route::get('/invoices', [ProviderTransportInvoiceController::class, 'index'])->name('invoices.index');
                Route::get('/invoices/create', [ProviderTransportInvoiceController::class, 'create'])->name('invoices.create');
                Route::post('/invoices', [ProviderTransportInvoiceController::class, 'store'])->name('invoices.store');
                Route::get('/invoices/{invoice}', [ProviderTransportInvoiceController::class, 'show'])->name('invoices.show');
                Route::get('/invoices/{invoice}/edit', [ProviderTransportInvoiceController::class, 'edit'])->name('invoices.edit');
                Route::match(['put', 'patch'], '/invoices/{invoice}', [ProviderTransportInvoiceController::class, 'update'])->name('invoices.update');
                Route::post('/invoices/{invoice}/submit', [ProviderTransportInvoiceController::class, 'submit'])->name('invoices.submit');
                Route::post('/invoices/{invoice}/withdraw', [ProviderTransportInvoiceController::class, 'withdraw'])->name('invoices.withdraw');
                Route::get('/settlements', [ProviderTransportSettlementController::class, 'index'])->name('settlements.index');
                Route::get('/settlements/{settlement}', [ProviderTransportSettlementController::class, 'show'])->name('settlements.show');
                Route::get('/settlements/{settlement}/statement.pdf', [ProviderTransportSettlementController::class, 'pdf'])->middleware('throttle:20,1')->name('settlements.pdf');
                Route::post('/settlements/{settlement}/disputes', [ProviderTransportSettlementController::class, 'dispute'])->middleware('throttle:20,1')->name('settlements.disputes.store');
            });
            Route::get('/reports', [ProviderTransportReportController::class, 'index'])->middleware('provider.permission:provider.transport.reports.view')->name('reports.index');
        });
        Route::get('/profile', [ProviderProfileController::class, 'show'])->name('profile.show');
        Route::patch('/profile', [ProviderProfileController::class, 'update'])->name('profile.update');
        Route::patch('/profile/password', [ProviderProfileController::class, 'updatePassword'])->middleware('throttle:6,1')->name('profile.password');
    });

// Legacy cafeteria/portal aliases — all redirect into the provider portal; the
// sign-in goes to the cafeteria's own page.
// Login routes are guest-only to prevent CSRF-forgery against authenticated sessions.
Route::prefix('cafeteria/portal')->name('cafeteria.portal.')->group(function (): void {
    Route::middleware('guest:provider')->group(function (): void {
        Route::get('/login', fn () => redirect()->route('provider.portal.cafeteria.login'))->name('login');
        Route::post('/login', fn () => redirect()->route('provider.portal.cafeteria.login'))->name('login.store');
    });
    Route::post('/logout', fn () => redirect()->route('provider.portal.logout'))->name('logout');
    Route::get('/dashboard', fn () => redirect()->route('provider.portal.dashboard'))->name('dashboard');
    Route::get('/scan', fn () => redirect()->route('provider.portal.scan'))->name('scan');
    Route::get('/transactions', fn () => redirect()->route('provider.portal.transactions.index'))->name('transactions.index');
    Route::get('/ledger', fn () => redirect()->route('provider.portal.ledger.index'))->name('ledger.index');
    Route::get('/menus', fn () => redirect()->route('provider.portal.menus.index'))->name('menus.index');
    Route::get('/orders', fn () => redirect()->route('provider.portal.orders.index'))->name('orders.index');
    Route::get('/reports', fn () => redirect()->route('provider.portal.reports.index'))->name('reports.index');
    Route::get('/profile', fn () => redirect()->route('provider.portal.profile.show'))->name('profile.show');
});

// ── Public pages — no auth required ─────────────────────────────────────────
//
// Content pages carry `public.site` (maintenance notice when the site is off).
// Verify / ID checker / service feedback deliberately do not: they are
// operational tools and must stay up during a content outage.
Route::middleware('public.site')->group(function (): void {
    // General notices (Public Site Management) plus open transfer opportunities.
    Route::get('/announcements', [PublicAnnouncementController::class, 'index'])
        ->name('public.announcements');

    // Full list of transfer announcements. Kept under its historical route
    // NAME so every existing route('public.transfer-announcements') link
    // still lands on the transfer list it always meant.
    Route::get('/announcements/transfers', [PublicTransferAnnouncementController::class, 'index'])
        ->name('public.transfer-announcements');

    Route::get('/services', [PublicServicesController::class, 'index'])
        ->name('public.services');

    Route::get('/services/{slug}', [PublicServicesController::class, 'show'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('public.services.show');

    Route::get('/support', [PublicSupportController::class, 'index'])
        ->name('public.support');
});

Route::get('/announcements/transfer/{announcement}', [PublicTransferAnnouncementController::class, 'show'])
    ->name('public.transfer-announcements.show');

// Employee portal + apply routes — auth required, no MFA/verification gate
Route::middleware(['auth', 'force.password', 'admin.access'])->group(function (): void {
    Route::get('/notifications/feed', [NotificationController::class, 'index'])->name('notifications.feed');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
    Route::get('/my-portal', [EmployeePortalController::class, 'index'])
        ->name('employee.portal');

    foreach (['profile', 'employment', 'organization', 'position', 'id-card', 'service-tasks', 'documents', 'requests', 'notifications', 'security'] as $section) {
        Route::get('/my-portal/'.$section, [EmployeeSelfServiceController::class, 'page'])->defaults('section', $section)->name('employee.'.$section);
    }
    Route::get('/my-portal/services', [EmployeePortalController::class, 'myEntitlements'])->name('employee.services');
    // My supervisor and my team (ADR 0025): the signed-in employee's own line, never another's by id.
    Route::get('/my-portal/reporting-line', [EmployeeReportingLineController::class, 'line'])->name('employee.reporting-line');
    // My Committees: the employee's committee seats and the cases before them (ADR 0043).
    Route::get('/my-portal/committees', [EmployeeCommitteesController::class, 'index'])->name('employee.committees');
    Route::get('/my-portal/my-team', [EmployeeReportingLineController::class, 'team'])->name('employee.my-team');
    Route::post('/my-portal/my-team/delegations', [EmployeeReportingLineController::class, 'storeDelegation'])->middleware('throttle:30,1')->name('employee.my-team.delegations.store');
    Route::post('/my-portal/my-team/delegations/{supervisorDelegation}/revoke', [EmployeeReportingLineController::class, 'revokeDelegation'])->whereUuid('supervisorDelegation')->middleware('throttle:30,1')->name('employee.my-team.delegations.revoke');
    // My court cases (court-ms Flow 4): the employee's tribunal cases and court notices.
    Route::get('/my-portal/court-cases', [EmployeeCourtCasesController::class, 'index'])->name('employee.court-cases');
    Route::post('/my-portal/court-cases/notices/read', [EmployeeCourtCasesController::class, 'readNotices'])->middleware('throttle:60,1')->name('employee.court-cases.notices.read');
    // File a case (court-ms Flow 5): employees file here, against an institution registered in EUISIS.
    Route::get('/my-portal/court-cases/file', [EmployeeCourtFilingController::class, 'create'])->name('employee.court-cases.file');
    Route::post('/my-portal/court-cases/file', [EmployeeCourtFilingController::class, 'store'])->middleware('throttle:10,1')->name('employee.court-cases.file.store');
    Route::post('/my-portal/court-cases/colleague', [EmployeeCourtFilingController::class, 'colleague'])->middleware('throttle:30,1')->name('employee.court-cases.colleague');
    // Several parties (court-ms, ADR 0013 #13): invitations to join a case, and applications to intervene.
    Route::post('/my-portal/court-cases/invitations/{party}/respond', [EmployeeCourtPartiesController::class, 'respond'])->whereNumber('party')->middleware('throttle:20,1')->name('employee.court-cases.invitations.respond');
    Route::get('/my-portal/court-cases/intervene', [EmployeeCourtPartiesController::class, 'intervene'])->name('employee.court-cases.intervene');
    Route::post('/my-portal/court-cases/intervene', [EmployeeCourtPartiesController::class, 'storeIntervention'])->middleware('throttle:10,1')->name('employee.court-cases.intervene.store');
    // A case, worked on here (court-ms Flow 6): court-ms's applicant portal is closed.
    Route::prefix('/my-portal/court-cases/{case}')->whereNumber(['case', 'file', 'evidence', 'witness', 'response', 'reply', 'id'])
        ->controller(EmployeeCourtCaseController::class)->name('employee.court-cases.')->group(function (): void {
            Route::get('/', 'show')->name('show');
            Route::get('/correct', 'edit')->name('correct');
            Route::post('/correct', 'correct')->middleware('throttle:10,1')->name('correct.store');
            Route::post('/messages', 'message')->middleware('throttle:30,1')->name('messages.store');
            // An appeal to the appellate court (ADR 0013 #14): asked here, released by the court's registry.
            Route::post('/appeal', 'appeal')->middleware('throttle:10,1')->name('appeal.store');
            Route::post('/files', 'upload')->middleware('throttle:20,1')->name('files.store');
            Route::post('/files/{file}/delete', 'deleteFile')->middleware('throttle:20,1')->name('files.destroy');
            Route::post('/evidences/{evidence}/delete', 'deleteEvidence')->middleware('throttle:20,1')->name('evidences.destroy');
            Route::post('/witnesses/{witness}/delete', 'deleteWitness')->middleware('throttle:20,1')->name('witnesses.destroy');
            Route::get('/download/{kind}/{id?}', 'download')->middleware('throttle:60,1')->name('download');
            Route::get('/responses/{response}', 'response')->name('responses.show');
            Route::post('/responses/{response}/replies', 'storeReply')->middleware('throttle:10,1')->name('replies.store');
            Route::post('/responses/{response}/replies/{reply}/update', 'updateReply')->middleware('throttle:10,1')->name('replies.update');
            Route::post('/responses/{response}/replies/{reply}/delete', 'destroyReply')->middleware('throttle:10,1')->name('replies.destroy');
        });
    Route::get('/my-portal/profile/photo', [EmployeeSelfServiceController::class, 'photo'])->name('employee.photo');
    Route::post('/my-portal/profile', [EmployeeSelfServiceController::class, 'update'])->middleware('throttle:30,1')->name('employee.profile.update');
    // Identity confirmed with Fayda (ADR 0058); both answer 404 while the connection is off.
    Route::get('/my-portal/identity/fayda', [FaydaVerificationController::class, 'start'])->middleware('throttle:10,10')->name('identity.fayda.start');
    Route::get('/identity/fayda/callback', [FaydaVerificationController::class, 'callback'])->middleware('throttle:20,10')->name('identity.fayda.callback');
    Route::post('/my-portal/profile/contact', [EmployeeSelfServiceController::class, 'requestContact'])->middleware('throttle:3,10')->name('employee.contact.request');
    Route::post('/my-portal/profile/contact/confirm', [EmployeeSelfServiceController::class, 'confirmContact'])->middleware('throttle:10,10')->name('employee.contact.confirm');
    Route::post('/my-portal/requests', [EmployeeSelfServiceController::class, 'correction'])->middleware('throttle:10,60')->name('employee.corrections.store');
    Route::get('/my-portal/documents/{document}/download', [EmployeeSelfServiceController::class, 'document'])->whereUuid('document')->name('employee.documents.download');
    Route::post('/my-portal/notifications/{notification}/read', [EmployeeSelfServiceController::class, 'readNotification'])->whereUuid('notification')->name('employee.notifications.read');

    // Old address for My Services; kept so existing links and bookmarks still work.
    Route::get('/my-portal/entitlements', fn () => redirect()->route('employee.services'))
        ->name('employee.entitlements');

    Route::get('/my-portal/transfer-applications', [EmployeeTransferPortalController::class, 'myTransferApplications'])
        ->name('employee.transfer-applications');
    Route::post('/my-portal/transfer-applications/{application}/withdraw', [EmployeeTransferPortalController::class, 'withdrawTransferApplication'])
        ->whereUuid('application')->name('employee.transfer-applications.withdraw');
    Route::get('/my-portal/transfer-application-documents/{document}', [EmployeeTransferPortalController::class, 'downloadTransferApplicationDocument'])
        ->whereUuid('document')->name('employee.transfer-application-documents.download');

    /*
     * Transfer announcements inside the portal. The public pages render in
     * PublicLayout, so following an announcement from /my-portal used to throw
     * the employee out of the signed-in chrome onto the public site.
     */
    /*
     * Paths mirror the public ones — /announcements/transfers for the list and
     * /announcements/transfer/{id} for one of them — so the two halves of the
     * site read the same way. The literal `transfers` and `transfer` segments
     * are distinct, so neither can shadow the other.
     */
    Route::get('/my-portal/announcements/transfers', [EmployeeTransferPortalController::class, 'announcements'])
        ->name('employee.announcements');

    Route::get('/my-portal/announcements/transfer/{announcement}', [EmployeeTransferPortalController::class, 'announcementShow'])
        ->name('employee.announcements.show');

    Route::get('/my-portal/announcements/transfer/{announcement}/apply', [EmployeeTransferPortalController::class, 'announcementApply'])
        ->name('employee.announcements.apply');

    Route::post('/my-portal/announcements/transfer/{announcement}/apply', [EmployeeTransferPortalController::class, 'announcementApplyStore'])
        ->name('employee.announcements.apply.store');

    Route::get('/announcements/transfer/{announcement}/apply', [PublicTransferAnnouncementController::class, 'apply'])
        ->name('public.transfer-announcements.apply');

    Route::post('/announcements/transfer/{announcement}/apply', [PublicTransferAnnouncementController::class, 'storeApply'])
        ->name('public.transfer-announcements.apply.store');

    /*
     * My Work > Daily Activity. The employee is always the signed-in user's
     * own record; no route here accepts an employee id. Dates are Gregorian
     * ISO (Y-m-d) whatever the display calendar.
     */
    Route::prefix('my-portal/daily-activity')->name('employee.daily-activity.')->controller(EmployeeDailyActivityController::class)->group(function (): void {
        Route::get('/', 'entry')->name('entry');
        Route::get('/calendar', 'calendar')->name('calendar');
        Route::get('/history', 'history')->name('history');
        Route::post('/{date}', 'save')->where('date', '\d{4}-\d{2}-\d{2}')->middleware('throttle:60,1')->name('save');
        Route::post('/logs/{log}/attachments', 'uploadAttachment')->whereUuid('log')->middleware('throttle:30,1')->name('attachments.store');
        Route::delete('/attachments/{attachment}', 'destroyAttachment')->whereUuid('attachment')->name('attachments.destroy');
    });

    // Evidence download: owner, reviewer and scoped oversight, per the log policy.
    Route::get('/daily-activities/attachments/{attachment}/download', [DailyActivityAttachmentController::class, 'download'])
        ->whereUuid('attachment')
        ->name('daily-activities.attachments.download');
});

// Announcement detail by slug. Registered after every fixed /announcements/*
// path, and the pattern excludes `transfer` / `transfers`, so a slug can never
// shadow the transfer routes above.
Route::get('/announcements/{slug}', [PublicAnnouncementController::class, 'show'])
    ->where('slug', '(?!transfers?$)[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware('public.site')
    ->name('public.announcements.show');

Route::get('/verify', [PublicVerifyController::class, 'index'])
    ->name('public.verify');

/*
 * Public Global ID Checker — anonymous, OTP-gated.
 *
 * The QR printed on a card opens /id-checker/{card_uuid}. That page reveals
 * only whether the card is active; the holder's details require a one-time
 * code sent to the holder's own email and phone.
 *
 * Rate limits: browsing is generous, issuing a code is tight (it sends real
 * mail/SMS to an employee), and verification is throttled on top of the
 * per-code attempt ceiling enforced in the service.
 */
Route::get('/id-checker', [PublicIdCheckerController::class, 'index'])
    ->middleware('throttle:30,1')
    ->name('id-checker.index');

// Before the card route, which would read "offline" as a card reference.
Route::get('/id-checker/offline', [PublicIdCheckerController::class, 'offline'])
    ->middleware('throttle:30,1')
    ->name('id-checker.offline');

Route::get('/id-checker/{cardUuid}', [PublicIdCheckerController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('id-checker.show');

// A signed QR (ADR 0067) ends in a signature segment; the page is the same.
Route::get('/id-checker/{cardUuid}/{signature}', [PublicIdCheckerController::class, 'show'])
    ->where('signature', CardQrSigner::SEGMENT_PATTERN)
    ->middleware('throttle:30,1')
    ->name('id-checker.show-signed');

// Public keys for checking a card QR's signature without a network.
Route::get('/.well-known/id-card-qr-keys.json', [PublicIdCheckerController::class, 'keys'])
    ->middleware('throttle:30,1')
    ->name('id-checker.keys');

Route::post('/id-checker/{cardUuid}/send-otp', [PublicIdCheckerController::class, 'sendOtp'])
    ->middleware('throttle:id-checker-send-otp')
    ->name('id-checker.send-otp');

Route::post('/id-checker/{cardUuid}/verify-otp', [PublicIdCheckerController::class, 'verifyOtp'])
    ->middleware('throttle:id-checker-verify-otp')
    ->name('id-checker.verify-otp');

/*
 * Public Client Service Feedback — anonymous, no login.
 *
 * The feedback QR on the back of the ID card, separate from the OTP-gated ID
 * Checker QR on the front. Scanning shows the employee's photo and full name
 * — while the employee is active, whatever the card's status — and nothing else: no
 * number, contact, office or role. The token is the only way in; there is no
 * search or list, and `qr.private` keeps the pages out of search engines,
 * Referer headers and shared caches.
 *
 * Rate limits: viewing is generous enough for a busy service desk, submitting
 * is tight and keyed on both token and IP so neither one client nor one desk
 * can be flooded with fabricated ratings.
 */
// Public tracking of a Tip-off or complaint by its reference (no sign-in; status and dates only).
Route::get('/track', [PublicSubmissionTrackingController::class, 'show'])
    ->middleware(['qr.private', 'throttle:30,1'])
    ->name('public-submissions.track');
Route::post('/track', [PublicSubmissionTrackingController::class, 'lookup'])
    ->middleware(['qr.private', 'throttle:10,1'])
    ->name('public-submissions.track.lookup');
// ADR 0035: the complainant accepts a decision or appeals it, after a lookup in the same session.
Route::post('/track/respond', [PublicSubmissionTrackingController::class, 'respond'])
    ->middleware(['qr.private', 'throttle:10,1'])
    ->name('public-submissions.track.respond');

Route::get('/service-feedback/{token}', [PublicServiceFeedbackController::class, 'show'])
    ->middleware(['qr.private', 'throttle:30,1'])
    ->name('service-feedback.show');

Route::post('/service-feedback/{token}', [PublicServiceFeedbackController::class, 'store'])
    ->middleware(['qr.private', ThrottlePublicSubmissions::class])
    ->name('service-feedback.store');

// The employee's photo, through the signed short-lived link the page carries.
Route::get('/service-feedback/{token}/photo', PublicFeedbackEmployeePhotoController::class)
    ->middleware(['qr.private', 'signed:relative', 'throttle:service-feedback-photo'])
    ->name('service-feedback.photo');

// The holder's photo on a cafeteria or provider-portal scan result, through the
// signed short-lived link the result carries (EmployeeScanPhoto). No guard: the
// provider portal signs in on its own guard, and the signature is the grant.
Route::get('/scan-photos/{employee}', ScanPhotoController::class)
    ->middleware(['signed:relative', 'throttle:120,1'])
    ->name('employees.scan-photo');

Route::get('/service-feedback/{token}/{type}', [PublicServiceFeedbackController::class, 'form'])
    ->where('type', 'feedback|suggestion|complaint')
    ->middleware(['qr.private', 'throttle:30,1'])
    ->name('service-feedback.form');

Route::post('/service-feedback/{token}/feedback', [PublicServiceFeedbackController::class, 'storeTypedFeedback'])
    ->middleware(['qr.private', ThrottlePublicSubmissions::class])
    ->name('service-feedback.feedback.store');

Route::post('/service-feedback/{token}/{type}', [PublicServiceFeedbackController::class, 'storeEntry'])
    ->where('type', 'suggestion|complaint')
    ->middleware(['qr.private', ThrottlePublicSubmissions::class])
    ->name('service-feedback.entry.store');

/*
 * Organization public feedback QR — the same three submissions about an
 * institution. /feedback/{token} is the URL printed on the institutional QR
 * sheet (OrganizationFeedbackQrCode::publicUrl()).
 */
Route::get('/feedback/{token}', [PublicServiceFeedbackController::class, 'showOrganization'])
    ->middleware(['qr.private', 'throttle:30,1'])
    ->name('public-feedback.organization.show');

// The institution's logo, by the scanned token: the page never carries the organization id or a storage path.
Route::get('/feedback/{token}/logo', PublicFeedbackOrganizationLogoController::class)
    ->middleware(['qr.private', 'throttle:service-feedback-photo'])
    ->name('public-feedback.organization.logo');

// The staff of one of the scanned institution's work units, searched — the Tip-off form's "person concerned"
// (owner request 2026-11-08). Names and posts only; the token decides the institution.
Route::get('/feedback/{token}/staff', [PublicServiceFeedbackController::class, 'searchOrganizationStaff'])
    ->middleware(['qr.private', 'throttle:30,1'])
    ->name('public-feedback.organization.staff');

// A staff member's photo in that list: signed, short-lived, only for staff of the scanned institution.
Route::get('/feedback/{token}/staff/{employee}/photo', [PublicFeedbackEmployeePhotoController::class, 'organizationStaff'])
    ->whereUuid('employee')
    ->middleware(['qr.private', 'signed:relative', 'throttle:service-feedback-photo'])
    ->name('public-feedback.organization.staff-photo');

// The institution's published services, searched — only for a catalog too large to send with the form.
Route::get('/feedback/{token}/services', [PublicServiceFeedbackController::class, 'searchOrganizationServices'])
    ->middleware(['qr.private', 'throttle:30,1'])
    ->name('public-feedback.organization.services');

Route::get('/feedback/{token}/{type}', [PublicServiceFeedbackController::class, 'formOrganization'])
    ->where('type', 'feedback|suggestion|complaint')
    ->middleware(['qr.private', 'throttle:30,1'])
    ->name('public-feedback.organization.form');

Route::post('/feedback/{token}/feedback', [PublicServiceFeedbackController::class, 'storeOrganizationFeedback'])
    ->middleware(['qr.private', ThrottlePublicSubmissions::class])
    ->name('public-feedback.organization.feedback.store');

Route::post('/feedback/{token}/{type}', [PublicServiceFeedbackController::class, 'storeOrganizationEntry'])
    ->where('type', 'suggestion|complaint')
    ->middleware(['qr.private', ThrottlePublicSubmissions::class])
    ->name('public-feedback.organization.entry.store');

/*
 * Legacy public card verification.
 *
 * This page displayed the organization and card number to anyone who scanned,
 * with no consent from the card holder. It is kept only as a redirect because
 * cards printed before the Global ID Checker carry this URL in their QR — a
 * physical card cannot be patched, so the link has to keep working.
 *
 * Everything now lands on the OTP-gated checker instead.
 */
Route::get('/verify/card/{publicCardUuid}', fn (string $publicCardUuid) => redirect()
    ->route('id-checker.show', $publicCardUuid, 301))
    ->name('id-cards.verify.public')
    ->middleware('throttle:30,1');

// The Core workspace's own entry address (docs/architecture/core-workspace.md): signs in, then lands in Core.
Route::get('/core/login', [CoreWorkspaceController::class, 'login'])->name('core.login');

Route::middleware(['auth', 'verified', 'mfa', 'force.password', 'admin.access'])->group(function (): void {
    // The Core workspace: the master records with their own navigation. Opening it sets the
    // workspace flag; leaving needs no permission, so it works after access is withdrawn.
    Route::get('/core', CoreDashboardController::class)->middleware(['can:core.access', 'core.workspace'])->name('core.dashboard');
    Route::post('/core/exit', [CoreWorkspaceController::class, 'exit'])->name('core.exit');
    // Core-only pages (Core workspace Stage 2). Each also checks the permission of what it shows.
    Route::middleware(['can:core.access', 'core.workspace'])->prefix('core')->name('core.')->group(function (): void {
        Route::get('/assignments', CoreAssignmentController::class)->middleware('can:employees.view')->name('assignments');
        Route::get('/integration', CoreIntegrationCenterController::class)->name('integration');
        Route::get('/audit', CoreAuditCenterController::class)->name('audit');
        Route::get('/data-quality', CoreDataQualityController::class)->middleware('can:audit.view')->name('data-quality');
        Route::get('/settings', CoreSettingsController::class)->middleware('can:system-settings.view')->name('settings');

        // Core addresses for the master-data workspaces (Core Stage 2). The pages stay
        // where they are (DUAL AVAILABLE); entering through /core sets the workspace flag,
        // and each page still checks its own permission and organization scope.
        foreach ([
            'organizations' => '/organizations',
            'units' => '/organization-units',
            'hierarchy' => '/hierarchy-versions',
            'positions' => '/positions',
            'employees' => '/employees',
            'id-cards' => '/id-cards',
        ] as $section => $destination) {
            Route::get('/'.$section, RedirectController::class)
                ->defaults('destination', $destination)
                ->defaults('status', 302)
                ->name($section);
        }
    });

    Route::prefix('system/backup-recovery')->name('backups.')->middleware('throttle:30,1')->group(function (): void {
        Route::get('/', [BackupRecoveryController::class, 'index'])->name('index');
        Route::post('/refresh', [BackupRecoveryController::class, 'refresh'])->middleware('throttle:6,1')->name('refresh');
        // The refresh address stays in the browser when the action ends on an error page or a
        // sign-in; reloading it is a GET, which used to answer 405. It opens the page instead.
        Route::get('/refresh', fn () => to_route('backups.index'));
        Route::post('/requests', [BackupRecoveryController::class, 'store'])->name('requests.store');
        Route::post('/requests/{restoreRequest}', [BackupRecoveryController::class, 'transition'])->whereUuid('restoreRequest')->name('requests.transition');
    });
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('public-site-management')->name('public-site-management.')->controller(PublicSiteManagementController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::put('/settings', 'settings')->name('settings');
        Route::put('/pages/{page}/{section}', 'section')->name('section');
        Route::post('/content/{kind}', 'save')->name('store');
        Route::put('/content/{kind}/{id}', 'save')->name('update');
        Route::post('/content/{kind}/{id}/status', 'transition')->name('transition');
    });

    // Organizations
    Route::get('/organizations', [OrganizationController::class, 'index'])->name('organizations.index');
    Route::post('/organizations', [OrganizationController::class, 'store'])->name('organizations.store');
    Route::post('/organizations/reorder', [OrganizationController::class, 'reorder'])->name('organizations.reorder');
    Route::get('/organizations/create', [OrganizationController::class, 'create'])->name('organizations.create');
    Route::get('/organizations/parent-options', [OrganizationController::class, 'parentOptions'])->name('organizations.parent-options');

    // Organization Structure Import wizard — declared before the
    // /organizations/{organization} wildcard so "import-structure" is not
    // captured as an organization id.
    Route::get('/organizations/import-structure', [OrganizationStructureImportController::class, 'create'])->name('organizations.import-structure.create');
    Route::get('/organizations/import-structure/template', [OrganizationStructureImportController::class, 'template'])->name('organizations.import-structure.template');
    Route::post('/organizations/import-structure/preview', [OrganizationStructureImportController::class, 'preview'])->name('organizations.import-structure.preview');
    Route::post('/organizations/import-structure/confirm', [OrganizationStructureImportController::class, 'confirm'])->name('organizations.import-structure.confirm');

    Route::get('/organizations/{organization}', [OrganizationController::class, 'show'])->withTrashed()->name('organizations.show');
    Route::get('/organizations/{organization}/organogram', [OrganizationController::class, 'organogram'])->name('organizations.organogram');
    Route::get('/organizations/{organization}/edit', [OrganizationController::class, 'edit'])->name('organizations.edit');
    Route::patch('/organizations/{organization}', [OrganizationController::class, 'update'])->name('organizations.update');
    Route::delete('/organizations/{organization}', [OrganizationController::class, 'archive'])->name('organizations.archive');
    Route::patch('/organizations/{organization}/deactivate', [OrganizationController::class, 'deactivate'])->name('organizations.deactivate');
    Route::delete('/organizations/{organization}/destroy', [OrganizationController::class, 'destroy'])->name('organizations.destroy');

    // Organization Types
    Route::get('/organization-types', [OrganizationTypeController::class, 'index'])->name('organization-types.index');
    Route::get('/organization-types/create', [OrganizationTypeController::class, 'create'])->name('organization-types.create');
    Route::post('/organization-types', [OrganizationTypeController::class, 'store'])->name('organization-types.store');
    Route::get('/organization-types/{organizationType}', [OrganizationTypeController::class, 'show'])->name('organization-types.show');
    Route::get('/organization-types/{organizationType}/edit', [OrganizationTypeController::class, 'edit'])->name('organization-types.edit');
    Route::patch('/organization-types/{organizationType}', [OrganizationTypeController::class, 'update'])->name('organization-types.update');
    Route::delete('/organization-types/{organizationType}', [OrganizationTypeController::class, 'destroy'])->name('organization-types.destroy');
    Route::post('/organization-types/{organizationType}/restore', [OrganizationTypeController::class, 'restore'])->name('organization-types.restore');

    // Hierarchy Versions
    Route::get('/hierarchy-versions', [HierarchyVersionController::class, 'index'])->name('hierarchy-versions.index');
    Route::get('/hierarchy-versions/create', [HierarchyVersionController::class, 'create'])->name('hierarchy-versions.create');
    Route::post('/hierarchy-versions', [HierarchyVersionController::class, 'store'])->name('hierarchy-versions.store');
    Route::get('/hierarchy-versions/{hierarchyVersion}', [HierarchyVersionController::class, 'show'])->name('hierarchy-versions.show');
    Route::get('/hierarchy-versions/{hierarchyVersion}/edit', [HierarchyVersionController::class, 'edit'])->name('hierarchy-versions.edit');
    Route::match(['put', 'patch'], '/hierarchy-versions/{hierarchyVersion}', [HierarchyVersionController::class, 'update'])->name('hierarchy-versions.update');
    Route::post('/hierarchy-versions/{hierarchyVersion}/publish', [HierarchyVersionController::class, 'publish'])->name('hierarchy-versions.publish');
    Route::post('/hierarchy-versions/{hierarchyVersion}/return-to-draft', [HierarchyVersionController::class, 'returnToDraft'])->name('hierarchy-versions.return-to-draft');
    Route::post('/hierarchy-versions/{hierarchyVersion}/archive', [HierarchyVersionController::class, 'archive'])->name('hierarchy-versions.archive');
    Route::delete('/hierarchy-versions/{hierarchyVersion}', [HierarchyVersionController::class, 'destroy'])->name('hierarchy-versions.destroy');
    Route::get('/hierarchy-versions/{hierarchyVersion}/tree', [HierarchyVersionController::class, 'tree'])->name('hierarchy-versions.tree');
    Route::get('/hierarchy-versions/{hierarchyVersion}/tree/edit', [HierarchyVersionController::class, 'editTree'])->name('hierarchy-versions.tree.edit');
    Route::get('/hierarchy-versions/{hierarchyVersion}/organization-options', [HierarchyVersionController::class, 'organizationOptions'])->name('hierarchy-versions.organization-options');
    Route::post('/hierarchy-versions/{hierarchyVersion}/edges', [OrganizationEdgeController::class, 'store'])->name('hierarchy-versions.edges.store');
    Route::patch('/hierarchy-versions/{hierarchyVersion}/edges/{organizationEdge}', [OrganizationEdgeController::class, 'update'])->name('hierarchy-versions.edges.update');
    Route::delete('/hierarchy-versions/{hierarchyVersion}/edges/{organizationEdge}', [OrganizationEdgeController::class, 'destroy'])->name('hierarchy-versions.edges.destroy');

    /*
     * Organizational Change Requests.
     *
     * Ordering matters: the fixed segments (create, review-queue,
     * pending-implementation, completed) are declared before the
     * {organizationalChangeRequest} wildcard so they are not swallowed by it.
     */
    /*
     * Daily Activity Register — management side. Each action re-checks its
     * own permission and the record policy; static paths come before {log}.
     */
    Route::prefix('daily-activities')->name('daily-activities.')->group(function (): void {
        Route::get('/dashboard', [DailyActivityController::class, 'dashboard'])->name('dashboard');
        Route::get('/', [DailyActivityController::class, 'index'])->name('index');
        Route::get('/missing', [DailyActivityController::class, 'missing'])->name('missing');
        Route::get('/review-queue', [DailyActivityController::class, 'reviewQueue'])->name('review-queue');
        Route::get('/reports', [DailyActivityController::class, 'reports'])->name('reports');
        Route::get('/reports/export', [DailyActivityController::class, 'export'])->middleware('throttle:20,1')->name('reports.export');
        Route::get('/settings', [DailyActivitySettingController::class, 'index'])->name('settings');
        Route::put('/settings', [DailyActivitySettingController::class, 'update'])->name('settings.update');
        Route::get('/reviewers', [DailyActivityReviewerController::class, 'index'])->name('reviewers.index');
        Route::post('/reviewers', [DailyActivityReviewerController::class, 'store'])->name('reviewers.store');
        Route::put('/reviewers/policy', [DailyActivityReviewerController::class, 'updatePolicy'])->name('reviewers.policy');
        Route::delete('/reviewers/{assignment}', [DailyActivityReviewerController::class, 'destroy'])->whereUuid('assignment')->name('reviewers.destroy');
        Route::get('/{log}', [DailyActivityController::class, 'show'])->whereUuid('log')->name('show');
        Route::post('/{log}/approve', [DailyActivityController::class, 'approve'])->whereUuid('log')->name('approve');
        Route::post('/{log}/return', [DailyActivityController::class, 'returnForCorrection'])->whereUuid('log')->name('return');
        Route::post('/{log}/reopen', [DailyActivityController::class, 'reopen'])->whereUuid('log')->name('reopen');
    });

    Route::get('/organizational-change-requests', [OrganizationalChangeRequestController::class, 'index'])->name('organizational-change-requests.index');
    Route::get('/organizational-change-requests/create', [OrganizationalChangeRequestController::class, 'create'])->name('organizational-change-requests.create');
    Route::get('/organizational-change-requests/review-queue', [OrganizationalChangeRequestController::class, 'reviewQueue'])->name('organizational-change-requests.review-queue');
    Route::get('/organizational-change-requests/pending-implementation', [OrganizationalChangeRequestController::class, 'pendingImplementation'])->name('organizational-change-requests.pending-implementation');
    Route::get('/organizational-change-requests/completed', [OrganizationalChangeRequestController::class, 'completed'])->name('organizational-change-requests.completed');
    Route::post('/organizational-change-requests', [OrganizationalChangeRequestController::class, 'store'])->name('organizational-change-requests.store');
    Route::get('/organizational-change-requests/{organizationalChangeRequest}', [OrganizationalChangeRequestController::class, 'show'])->name('organizational-change-requests.show');
    Route::get('/organizational-change-requests/{organizationalChangeRequest}/edit', [OrganizationalChangeRequestController::class, 'edit'])->name('organizational-change-requests.edit');
    Route::match(['put', 'patch'], '/organizational-change-requests/{organizationalChangeRequest}', [OrganizationalChangeRequestController::class, 'update'])->name('organizational-change-requests.update');
    Route::get('/organizational-change-requests/{organizationalChangeRequest}/implementation', [OrganizationalChangeRequestController::class, 'implementation'])->name('organizational-change-requests.implementation');

    // Requester transitions
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/submit', [OrganizationalChangeRequestController::class, 'submit'])->name('organizational-change-requests.submit');
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/resubmit', [OrganizationalChangeRequestController::class, 'resubmit'])->name('organizational-change-requests.resubmit');
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/cancel', [OrganizationalChangeRequestController::class, 'cancel'])->name('organizational-change-requests.cancel');

    // Review transitions
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/start-review', [OrganizationalChangeRequestController::class, 'startReview'])->name('organizational-change-requests.start-review');
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/request-correction', [OrganizationalChangeRequestController::class, 'requestCorrection'])->name('organizational-change-requests.request-correction');
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/approve', [OrganizationalChangeRequestController::class, 'approve'])->name('organizational-change-requests.approve');
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/reject', [OrganizationalChangeRequestController::class, 'reject'])->name('organizational-change-requests.reject');

    // Implementation transitions
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/assign-implementation', [OrganizationalChangeRequestController::class, 'assignImplementation'])->name('organizational-change-requests.assign-implementation');
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/implement', [OrganizationalChangeRequestController::class, 'implement'])->name('organizational-change-requests.implement');
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/complete', [OrganizationalChangeRequestController::class, 'complete'])->name('organizational-change-requests.complete');
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/return-for-amendment', [OrganizationalChangeRequestController::class, 'returnForAmendment'])->name('organizational-change-requests.return-for-amendment');

    // Attachments
    Route::post('/organizational-change-requests/{organizationalChangeRequest}/attachments', [OrganizationalChangeRequestController::class, 'storeAttachment'])->name('organizational-change-requests.attachments.store');
    Route::get('/organizational-change-requests/{organizationalChangeRequest}/attachments/{attachment}', [OrganizationalChangeRequestController::class, 'downloadAttachment'])->name('organizational-change-requests.attachments.download');

    // Organization Units
    Route::get('/organization-units', [OrganizationUnitController::class, 'index'])->name('organization-units.index');
    Route::get('/organization-units/create', [OrganizationUnitController::class, 'create'])->name('organization-units.create');
    Route::post('/organization-units', [OrganizationUnitController::class, 'store'])->name('organization-units.store');
    Route::get('/organization-units/copy-structure', [OrganizationUnitController::class, 'copyStructureForm'])->name('organization-units.copy-structure.create');
    Route::get('/organization-units/{organizationUnit}', [OrganizationUnitController::class, 'show'])->name('organization-units.show');
    Route::get('/organization-units/{organizationUnit}/relationships', [OrganizationUnitRelationshipController::class, 'index'])->name('organization-units.relationships.index');
    Route::post('/organization-units/{organizationUnit}/relationships', [OrganizationUnitRelationshipController::class, 'store'])->name('organization-units.relationships.store');
    Route::get('/organization-units/{organizationUnit}/relationships/{relationship}', [OrganizationUnitRelationshipController::class, 'show'])->name('organization-units.relationships.show');
    Route::match(['put', 'patch'], '/organization-units/{organizationUnit}/relationships/{relationship}', [OrganizationUnitRelationshipController::class, 'update'])->name('organization-units.relationships.update');
    Route::delete('/organization-units/{organizationUnit}/relationships/{relationship}', [OrganizationUnitRelationshipController::class, 'destroy'])->name('organization-units.relationships.destroy');
    Route::post('/organization-units/{organizationUnit}/relationships/{relationship}/restore', [OrganizationUnitRelationshipController::class, 'restore'])->name('organization-units.relationships.restore');
    Route::get('/organization-units/{organizationUnit}/edit', [OrganizationUnitController::class, 'edit'])->name('organization-units.edit');
    Route::patch('/organization-units/{organizationUnit}', [OrganizationUnitController::class, 'update'])->name('organization-units.update');
    Route::post('/organization-units/{organizationUnit}/archive', [OrganizationUnitController::class, 'archive'])->name('organization-units.archive');
    Route::post('/organization-units/{organizationUnit}/restore', [OrganizationUnitController::class, 'restore'])->name('organization-units.restore');
    Route::post('/organization-units/copy-structure', [OrganizationUnitController::class, 'copyStructure'])->name('organization-units.copy-structure');
    Route::get('/organizations/{organization}/units/options', [OrganizationUnitController::class, 'options'])->name('organizations.units.options');
    Route::get('/organizations/{organization}/units/tree', [OrganizationUnitController::class, 'tree'])->name('organizations.units.tree');

    // Working Days: one institution's year, from its work weeks and the public holidays (ADR 0048)
    Route::get('/working-days', [WorkingDaysController::class, 'calendar'])->name('working-days.calendar');

    // Work weeks per institution, unit and employee (ADR 0046)
    Route::get('/work-weeks', [WorkWeekController::class, 'index'])->name('work-weeks.index');
    Route::get('/work-weeks/schedules/create', [WorkWeekController::class, 'createSchedule'])->name('work-weeks.schedules.create');
    Route::post('/work-weeks/schedules', [WorkWeekController::class, 'storeSchedule'])->name('work-weeks.schedules.store');
    Route::get('/work-weeks/schedules/{workWeekSchedule}/edit', [WorkWeekController::class, 'editSchedule'])->name('work-weeks.schedules.edit');
    Route::patch('/work-weeks/schedules/{workWeekSchedule}', [WorkWeekController::class, 'updateSchedule'])->name('work-weeks.schedules.update');
    Route::get('/work-weeks/assignments/create', [WorkWeekController::class, 'createAssignment'])->name('work-weeks.assignments.create');
    Route::get('/work-weeks/assignments/lookup', [WorkWeekController::class, 'lookup'])->name('work-weeks.assignments.lookup');
    Route::post('/work-weeks/assignments', [WorkWeekController::class, 'storeAssignment'])->name('work-weeks.assignments.store');
    Route::patch('/work-weeks/assignments/{workWeekAssignment}/end', [WorkWeekController::class, 'endAssignment'])->name('work-weeks.assignments.end');

    // Organization Unit Types
    Route::get('/organization-unit-types', [OrganizationUnitTypeController::class, 'index'])->name('organization-unit-types.index');
    Route::get('/organization-unit-types/create', [OrganizationUnitTypeController::class, 'create'])->name('organization-unit-types.create');
    Route::post('/organization-unit-types', [OrganizationUnitTypeController::class, 'store'])->name('organization-unit-types.store');
    Route::get('/organization-unit-types/{organizationUnitType}', [OrganizationUnitTypeController::class, 'show'])->name('organization-unit-types.show');
    Route::get('/organization-unit-types/{organizationUnitType}/edit', [OrganizationUnitTypeController::class, 'edit'])->name('organization-unit-types.edit');
    Route::patch('/organization-unit-types/{organizationUnitType}', [OrganizationUnitTypeController::class, 'update'])->name('organization-unit-types.update');
    Route::post('/organization-unit-types/{organizationUnitType}/archive', [OrganizationUnitTypeController::class, 'archive'])->name('organization-unit-types.archive');
    Route::post('/organization-unit-types/{organizationUnitType}/restore', [OrganizationUnitTypeController::class, 'restore'])->name('organization-unit-types.restore');
    Route::get('/api/organization-unit-types/options', [OrganizationUnitTypeController::class, 'options'])->name('organization-unit-types.options');

    // Employees
    /*
     * Employee CSV import.
     *
     * Declared before /employees/{employee} so the literal `import` segment is
     * not captured as an employee key.
     */
    Route::get('/employees/import', [EmployeeImportController::class, 'create'])->name('employees.import.create');
    Route::post('/employees/import', [EmployeeImportController::class, 'store'])->name('employees.import.store');
    Route::get('/employees/import/template', [EmployeeImportController::class, 'template'])->name('employees.import.template');
    Route::post('/employees/import/cancel', [EmployeeImportController::class, 'cancel'])->name('employees.import.cancel');
    Route::post('/employees/import/{batch}/confirm', [EmployeeImportController::class, 'confirm'])->name('employees.import.confirm');
    Route::get('/employees/import/{batch}/errors', [EmployeeImportController::class, 'errors'])->name('employees.import.errors');

    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::get('/employees/duplicates', [EmployeeDuplicateController::class, 'index'])->name('employees.duplicates');
    Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
    Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
    Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
    Route::patch('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
    // A registration made by mistake; refused once the record has a history (EmployeePolicy@delete, DeleteMistakenEmployeeAction).
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->middleware('throttle:20,1')->name('employees.destroy');
    Route::post('/employees/{employee}/transfers', [EmployeeController::class, 'transfer'])->name('employees.transfer');

    // Occupations
    Route::get('/occupations', [OccupationController::class, 'index'])->name('occupations.index');
    Route::get('/occupations/create', [OccupationController::class, 'create'])->name('occupations.create');
    Route::post('/occupations', [OccupationController::class, 'store'])->name('occupations.store');
    Route::get('/occupations/{occupation}', [OccupationController::class, 'show'])->name('occupations.show');
    Route::get('/occupations/{occupation}/edit', [OccupationController::class, 'edit'])->name('occupations.edit');
    Route::patch('/occupations/{occupation}', [OccupationController::class, 'update'])->name('occupations.update');
    Route::delete('/occupations/{occupation}', [OccupationController::class, 'archive'])->name('occupations.archive');
    Route::post('/occupations/{occupation}/restore', [OccupationController::class, 'restore'])->name('occupations.restore');

    // ISIC Activities
    Route::get('/isic-activities', [IsicActivityController::class, 'index'])->name('isic-activities.index');
    Route::get('/isic-activities/create', [IsicActivityController::class, 'create'])->name('isic-activities.create');
    Route::post('/isic-activities', [IsicActivityController::class, 'store'])->name('isic-activities.store');
    Route::get('/isic-activities/{isicActivity}', [IsicActivityController::class, 'show'])->name('isic-activities.show');
    Route::get('/isic-activities/{isicActivity}/edit', [IsicActivityController::class, 'edit'])->name('isic-activities.edit');
    Route::patch('/isic-activities/{isicActivity}', [IsicActivityController::class, 'update'])->name('isic-activities.update');
    Route::delete('/isic-activities/{isicActivity}', [IsicActivityController::class, 'archive'])->name('isic-activities.archive');
    Route::post('/isic-activities/{isicActivity}/restore', [IsicActivityController::class, 'restore'])->name('isic-activities.restore');

    // Positions
    Route::get('/positions', [PositionController::class, 'index'])->name('positions.index');
    Route::get('/positions/status', [PositionController::class, 'status'])->name('positions.status');
    Route::get('/positions/import', [PositionImportController::class, 'create'])->name('positions.import.create');
    Route::post('/positions/import', [PositionImportController::class, 'store'])->name('positions.import.store');
    Route::get('/positions/import/template', [PositionImportController::class, 'template'])->name('positions.import.template');
    Route::post('/positions/import/cancel', [PositionImportController::class, 'cancel'])->name('positions.import.cancel');
    Route::post('/positions/import/{batch}/confirm', [PositionImportController::class, 'confirm'])->name('positions.import.confirm');
    Route::get('/positions/import/{batch}/errors', [PositionImportController::class, 'errors'])->name('positions.import.errors');
    Route::get('/positions/create', [PositionController::class, 'create'])->name('positions.create');
    Route::post('/positions', [PositionController::class, 'store'])->name('positions.store');
    Route::get('/positions/{position}/move', [PositionController::class, 'move'])->name('positions.move');
    Route::post('/positions/{position}/move', [PositionController::class, 'storeMove'])->name('positions.move.store');
    Route::get('/positions/{position}', [PositionController::class, 'show'])->name('positions.show');
    Route::get('/positions/{position}/edit', [PositionController::class, 'edit'])->name('positions.edit');
    Route::patch('/positions/{position}', [PositionController::class, 'update'])->name('positions.update');
    Route::delete('/positions/{position}', [PositionController::class, 'archive'])->name('positions.archive');
    Route::post('/positions/{position}/restore', [PositionController::class, 'restore'])->name('positions.restore');
    Route::post('/positions/{position}/unlock', [PositionController::class, 'unlock'])->name('positions.unlock');
    Route::post('/positions/{position}/lock', [PositionController::class, 'lock'])->name('positions.lock');
    // Floating employees (ADR 0071): taken off a position by a structure change, not yet placed.
    Route::get('/floating-employees', [FloatingEmployeeController::class, 'index'])->name('floating-employees.index');
    Route::get('/floating-employees/create', [FloatingEmployeeController::class, 'create'])->name('floating-employees.create');
    Route::post('/floating-employees', [FloatingEmployeeController::class, 'store'])->middleware('throttle:30,1')->name('floating-employees.store');
    Route::get('/floating-employees/{period}/place', [FloatingEmployeeController::class, 'place'])->name('floating-employees.place');
    Route::post('/floating-employees/{period}/place', [FloatingEmployeeController::class, 'storePlacement'])->middleware('throttle:30,1')->name('floating-employees.place.store');
    // A placement made on the wrong position is corrected in place (ADR 0072).
    Route::get('/employees/{employee}/correct-position', [EmployeePositionCorrectionController::class, 'create'])->name('employees.correct-position');
    Route::post('/employees/{employee}/correct-position', [EmployeePositionCorrectionController::class, 'store'])->middleware('throttle:30,1')->name('employees.correct-position.store');

    // Reporting lines and supervisor resolution (ADR 0025, docs/reporting-lines.md). Each page re-checks
    // its permission, the organization scope and — for one employee — the reporting relationship.
    Route::prefix('reporting-lines')->name('reporting-lines.')->group(function (): void {
        Route::get('/overview', [ReportingHierarchyController::class, 'index'])->name('overview');
        Route::get('/employees/{employee}', [ReportingHierarchyController::class, 'employee'])->whereUuid('employee')->name('employees.show');
        Route::get('/lookup/employees', [ReportingHierarchyController::class, 'lookupEmployees'])->middleware('throttle:60,1')->name('lookup.employees');
        Route::get('/lookup/positions', [ReportingHierarchyController::class, 'lookupPositions'])->middleware('throttle:60,1')->name('lookup.positions');
        Route::get('/acting', [ActingAppointmentController::class, 'index'])->name('acting.index');
        Route::post('/acting', [ActingAppointmentController::class, 'store'])->middleware('throttle:30,1')->name('acting.store');
        Route::post('/acting/{actingAppointment}/revoke', [ActingAppointmentController::class, 'revoke'])->whereUuid('actingAppointment')->middleware('throttle:30,1')->name('acting.revoke');
        Route::get('/delegations', [SupervisorDelegationController::class, 'index'])->name('delegations.index');
        Route::post('/delegations', [SupervisorDelegationController::class, 'store'])->middleware('throttle:30,1')->name('delegations.store');
        Route::post('/delegations/{supervisorDelegation}/revoke', [SupervisorDelegationController::class, 'revoke'])->whereUuid('supervisorDelegation')->middleware('throttle:30,1')->name('delegations.revoke');
    });
    Route::post('/positions/approve-establishments', [PositionController::class, 'approveEstablishments'])->middleware('throttle:30,1')->name('positions.approve-establishments');
    Route::post('/positions/{position}/approve-establishment', [PositionController::class, 'approveEstablishment'])->name('positions.approve-establishment');

    // Grade Levels
    Route::get('/grade-levels', [GradeLevelController::class, 'index'])->name('grade-levels.index');
    Route::get('/grade-levels/create', [GradeLevelController::class, 'create'])->name('grade-levels.create');
    Route::post('/grade-levels', [GradeLevelController::class, 'store'])->name('grade-levels.store');
    Route::get('/grade-levels/{gradeLevel}', [GradeLevelController::class, 'show'])->name('grade-levels.show');
    Route::get('/grade-levels/{gradeLevel}/edit', [GradeLevelController::class, 'edit'])->name('grade-levels.edit');
    Route::patch('/grade-levels/{gradeLevel}', [GradeLevelController::class, 'update'])->name('grade-levels.update');
    Route::delete('/grade-levels/{gradeLevel}', [GradeLevelController::class, 'archive'])->name('grade-levels.archive');
    Route::post('/grade-levels/{gradeLevel}/restore', [GradeLevelController::class, 'restore'])->name('grade-levels.restore');

    // ── Transfer Module ────────────────────────────────────────────────────
    Route::get('/transfers', TransferDashboardController::class)->name('transfers.dashboard');
    Route::get('/transfers/settings', [TransferSettingController::class, 'show'])->name('transfer-settings.show');
    Route::patch('/transfers/settings', [TransferSettingController::class, 'update'])->name('transfer-settings.update');

    // Transfer Announcements
    Route::get('/transfer-announcements', [TransferAnnouncementController::class, 'index'])->name('transfer-announcements.index');
    Route::get('/transfer-announcements/create', [TransferAnnouncementController::class, 'create'])->name('transfer-announcements.create');
    Route::post('/transfer-announcements', [TransferAnnouncementController::class, 'store'])->name('transfer-announcements.store');
    Route::get('/transfer-announcements/{transferAnnouncement}', [TransferAnnouncementController::class, 'show'])->name('transfer-announcements.show');
    Route::get('/transfer-announcements/{transferAnnouncement}/preview', [TransferAnnouncementController::class, 'preview'])->name('transfer-announcements.preview');
    Route::get('/transfer-announcements/{transferAnnouncement}/edit', [TransferAnnouncementController::class, 'edit'])->name('transfer-announcements.edit');
    Route::patch('/transfer-announcements/{transferAnnouncement}', [TransferAnnouncementController::class, 'update'])->name('transfer-announcements.update');
    Route::post('/transfer-announcements/{transferAnnouncement}/publish', [TransferAnnouncementController::class, 'publish'])->name('transfer-announcements.publish');
    Route::post('/transfer-announcements/{transferAnnouncement}/close', [TransferAnnouncementController::class, 'close'])->name('transfer-announcements.close');
    Route::post('/transfer-announcements/{transferAnnouncement}/cancel', [TransferAnnouncementController::class, 'cancel'])->name('transfer-announcements.cancel');
    Route::delete('/transfer-announcements/{transferAnnouncement}', [TransferAnnouncementController::class, 'destroy'])->name('transfer-announcements.destroy');

    // Transfer Applications
    Route::get('/transfer-applications', [TransferApplicationController::class, 'index'])->name('transfer-applications.index');
    Route::post('/transfer-applications', [TransferApplicationController::class, 'store'])->name('transfer-applications.store');
    Route::get('/transfer-applications/{transferApplication}', [TransferApplicationController::class, 'show'])->name('transfer-applications.show');
    Route::get('/transfer-applications/{transferApplication}/documents/{document}', [TransferApplicationController::class, 'downloadDocument'])
        ->whereUuid('document')->name('transfer-applications.documents.download');
    Route::post('/transfer-applications/{transferApplication}/screen', [TransferApplicationController::class, 'screen'])->name('transfer-applications.screen');
    Route::post('/transfer-applications/{transferApplication}/select', [TransferApplicationController::class, 'select'])->name('transfer-applications.select');
    Route::post('/transfer-applications/{transferApplication}/reject', [TransferApplicationController::class, 'reject'])->name('transfer-applications.reject');
    Route::post('/transfer-applications/{transferApplication}/withdraw', [TransferApplicationController::class, 'withdraw'])->name('transfer-applications.withdraw');
    Route::post('/transfer-applications/{transferApplication}/complete', [TransferApplicationController::class, 'complete'])->name('transfer-applications.complete');
    Route::post('/transfer-applications/{transferApplication}/approve-release', [TransferApplicationController::class, 'approveRelease'])->name('transfer-applications.approve-release');
    Route::post('/transfer-applications/{transferApplication}/reject-release', [TransferApplicationController::class, 'rejectRelease'])->name('transfer-applications.reject-release');
    Route::post('/transfer-applications/{transferApplication}/approve-receiving', [TransferApplicationController::class, 'approveReceiving'])->name('transfer-applications.approve-receiving');
    Route::post('/transfer-applications/{transferApplication}/reject-receiving', [TransferApplicationController::class, 'rejectReceiving'])->name('transfer-applications.reject-receiving');
    Route::post('/transfer-applications/{transferApplication}/approve-final', [TransferApplicationController::class, 'approveFinal'])->name('transfer-applications.approve-final');
    Route::post('/transfer-applications/{transferApplication}/reject-final', [TransferApplicationController::class, 'rejectFinal'])->name('transfer-applications.reject-final');

    // Position Establishments
    Route::get('/position-establishments', [PositionEstablishmentController::class, 'index'])->name('position-establishments.index');
    Route::post('/position-establishments', [PositionEstablishmentController::class, 'store'])->name('position-establishments.store');
    Route::get('/position-establishments/{position_establishment}', [PositionEstablishmentController::class, 'show'])->name('position-establishments.show');
    Route::get('/position-establishments/{position_establishment}/edit', [PositionEstablishmentController::class, 'edit'])->name('position-establishments.edit');
    Route::patch('/position-establishments/{position_establishment}', [PositionEstablishmentController::class, 'update'])->name('position-establishments.update');
    Route::post('/position-establishments/{position_establishment}/approve', [PositionEstablishmentController::class, 'approve'])->name('position-establishments.approve');
    Route::delete('/position-establishments/{position_establishment}', [PositionEstablishmentController::class, 'archive'])->name('position-establishments.archive');

    // Vacancy Announcements
    Route::get('/vacancy-announcements', [VacancyAnnouncementController::class, 'index'])->name('vacancy-announcements.index');
    Route::get('/vacancy-announcements/create', [VacancyAnnouncementController::class, 'create'])->name('vacancy-announcements.create');
    Route::post('/vacancy-announcements', [VacancyAnnouncementController::class, 'store'])->name('vacancy-announcements.store');
    Route::get('/vacancy-announcements/{vacancy_announcement}', [VacancyAnnouncementController::class, 'show'])->name('vacancy-announcements.show');
    Route::get('/vacancy-announcements/{vacancy_announcement}/edit', [VacancyAnnouncementController::class, 'edit'])->name('vacancy-announcements.edit');
    Route::patch('/vacancy-announcements/{vacancy_announcement}', [VacancyAnnouncementController::class, 'update'])->name('vacancy-announcements.update');
    Route::post('/vacancy-announcements/{vacancy_announcement}/publish', [VacancyAnnouncementController::class, 'publish'])->name('vacancy-announcements.publish');
    Route::post('/vacancy-announcements/{vacancy_announcement}/close', [VacancyAnnouncementController::class, 'close'])->name('vacancy-announcements.close');
    Route::delete('/vacancy-announcements/{vacancy_announcement}', [VacancyAnnouncementController::class, 'destroy'])->name('vacancy-announcements.destroy');

    // Vacancy Applications
    Route::get('/vacancy-applications', [VacancyApplicationController::class, 'index'])->name('vacancy-applications.index');
    Route::get('/vacancy-applications/my', [VacancyApplicationController::class, 'myApplications'])->name('vacancy-applications.my-applications');
    Route::post('/vacancy-applications', [VacancyApplicationController::class, 'store'])->name('vacancy-applications.store');
    Route::get('/vacancy-applications/{vacancy_application}', [VacancyApplicationController::class, 'show'])->name('vacancy-applications.show');
    Route::post('/vacancy-applications/{vacancy_application}/withdraw', [VacancyApplicationController::class, 'withdraw'])->name('vacancy-applications.withdraw');
    Route::post('/vacancy-applications/{vacancy_application}/screen', [VacancyApplicationController::class, 'screen'])->name('vacancy-applications.screen');
    Route::post('/vacancy-applications/{vacancy_application}/shortlist', [VacancyApplicationController::class, 'shortlist'])->name('vacancy-applications.shortlist');
    Route::post('/vacancy-applications/{vacancy_application}/select', [VacancyApplicationController::class, 'select'])->name('vacancy-applications.select');
    Route::post('/vacancy-applications/{vacancy_application}/reject', [VacancyApplicationController::class, 'reject'])->name('vacancy-applications.reject');
    Route::post('/vacancy-applications/{vacancy_application}/initiate-transfer', [VacancyApplicationController::class, 'initiateTransfer'])->name('vacancy-applications.initiate-transfer');

    // ID Cards
    Route::get('/id-cards', [IdCardController::class, 'index'])->name('id-cards.index');
    Route::get('/id-cards/settings', [IdCardSettingsController::class, 'index'])->name('id-cards.settings');
    Route::patch('/id-cards/settings', [IdCardSettingsController::class, 'update'])->name('id-cards.settings.update');
    Route::get('/id-cards/reprint-required', [CardReprintController::class, 'reprints'])->name('id-cards.reprint-required');
    Route::get('/employee-corrections', [EmployeePortalReviewController::class, 'corrections'])->name('employee-corrections.index');
    Route::get('/employees/{employee}/private-photo', [EmployeePortalReviewController::class, 'photo'])->name('employees.private-photo');
    Route::post('/employee-corrections/{correction}/review', [EmployeePortalReviewController::class, 'review'])->name('employee-corrections.review');
    Route::post('/id-cards/{card}/prepare-print', [CardReprintController::class, 'prepare'])->name('id-cards.prepare-print');
    Route::get('/id-cards/{card}/print/{snapshot}', [CardReprintController::class, 'preparation'])->name('id-cards.print-preparation');
    Route::get('/id-cards/{card}/print/{snapshot}/{side}', [CardReprintController::class, 'artifact'])->whereIn('side', ['front', 'back'])->name('id-cards.print-artifact');
    Route::post('/id-cards/{card}/print/{snapshot}/confirm', [CardReprintController::class, 'confirm'])->name('id-cards.confirm-print');
    Route::get('/id-cards/{card}', [IdCardController::class, 'show'])->name('id-cards.show');
    Route::get('/id-cards/{card}/preview', [IdCardController::class, 'preview'])->name('id-cards.preview');
    Route::post('/id-cards/{card}/issue', [IdCardController::class, 'issue'])->name('id-cards.issue');
    Route::post('/id-cards/{card}/activate', [IdCardController::class, 'activate'])->name('id-cards.activate');
    Route::post('/id-cards/{card}/report-lost', [IdCardController::class, 'reportLost'])->name('id-cards.report-lost');
    Route::post('/id-cards/{card}/report-damaged', [IdCardController::class, 'reportDamaged'])->name('id-cards.report-damaged');
    Route::post('/id-cards/{card}/replace', [IdCardController::class, 'replace'])->name('id-cards.replace');
    Route::post('/id-cards/{card}/revoke', [IdCardController::class, 'revoke'])->name('id-cards.revoke');
    Route::post('/id-cards/{card}/suspend', [IdCardController::class, 'suspend'])->name('id-cards.suspend');
    Route::post('/id-cards/{card}/reinstate', [IdCardController::class, 'reinstate'])->name('id-cards.reinstate');
    Route::post('/id-cards/{card}/export/audit', [IdCardController::class, 'exportAudit'])->name('id-cards.export.audit');

    // Server-side SVG preview + PNG export (no status change, all actions audited)
    Route::get('/id-cards/{card}/preview/svg/front', [IdCardExportController::class, 'previewFrontSvg'])->name('id-cards.preview.svg.front');
    Route::get('/id-cards/{card}/preview/svg/back', [IdCardExportController::class, 'previewBackSvg'])->name('id-cards.preview.svg.back');
    Route::get('/id-cards/{card}/export/png/front', [IdCardExportController::class, 'exportFrontPng'])->name('id-cards.export.png.front');
    Route::get('/id-cards/{card}/export/png/back', [IdCardExportController::class, 'exportBackPng'])->name('id-cards.export.png.back');
    Route::get('/id-cards/{card}/export/png/both', [IdCardExportController::class, 'exportBothPng'])->name('id-cards.export.png.both');

    // NFC credentials — same admin gate as the ID cards they belong to.
    Route::get('/id-cards/{card}/nfc/provision', [NfcManagementController::class, 'provisionForm'])->name('nfc.provision.create');
    Route::post('/id-cards/{card}/nfc', [NfcManagementController::class, 'provision'])->name('nfc.provision');
    Route::post('/id-cards/{card}/nfc/{credential}/{action}', [NfcManagementController::class, 'transition'])->name('nfc.transition');

    // NFC Management
    Route::get('/nfc-management', [NfcAdminController::class, 'dashboard'])->name('nfc-management.dashboard');
    Route::get('/nfc-management/credentials', [NfcAdminController::class, 'credentials'])->name('nfc-management.credentials.index');
    Route::get('/nfc-management/credentials/{credential}', [NfcAdminController::class, 'credential'])->name('nfc-management.credentials.show');
    Route::get('/nfc-management/logs', [NfcAdminController::class, 'logs'])->name('nfc-management.logs.index');
    Route::get('/nfc-management/terminals', [NfcTerminalController::class, 'index'])->name('nfc-management.terminals.index');
    Route::get('/nfc-management/terminals/create', [NfcTerminalController::class, 'create'])->name('nfc-management.terminals.create');
    Route::post('/nfc-management/terminals', [NfcTerminalController::class, 'store'])->name('nfc-management.terminals.store');
    Route::get('/nfc-management/terminals/{terminal}', [NfcTerminalController::class, 'show'])->name('nfc-management.terminals.show');
    Route::get('/nfc-management/terminals/{terminal}/edit', [NfcTerminalController::class, 'edit'])->name('nfc-management.terminals.edit');
    Route::put('/nfc-management/terminals/{terminal}', [NfcTerminalController::class, 'update'])->name('nfc-management.terminals.update');
    Route::delete('/nfc-management/terminals/{terminal}', [NfcTerminalController::class, 'destroy'])->name('nfc-management.terminals.destroy');

    // Card Requests
    Route::get('/card-requests', [CardRequestController::class, 'index'])->name('card-requests.index');
    Route::get('/card-requests/create', [CardRequestController::class, 'create'])->name('card-requests.create');
    Route::post('/card-requests', [CardRequestController::class, 'store'])->name('card-requests.store');
    // The "all" actions come before the {cardRequest} routes, which would otherwise read "all" as an id.
    Route::post('/card-requests/all/verify', [CardRequestController::class, 'verifyAll'])->name('card-requests.verify-all');
    Route::post('/card-requests/all/approve', [CardRequestController::class, 'approveAll'])->name('card-requests.approve-all');
    Route::post('/card-requests/all/reject', [CardRequestController::class, 'rejectAll'])->name('card-requests.reject-all');
    Route::get('/card-requests/{cardRequest}', [CardRequestController::class, 'show'])->name('card-requests.show');
    Route::post('/card-requests/{cardRequest}/verify', [CardRequestController::class, 'verify'])->name('card-requests.verify');
    Route::post('/card-requests/{cardRequest}/approve', [CardRequestController::class, 'approve'])->name('card-requests.approve');
    Route::post('/card-requests/{cardRequest}/reject', [CardRequestController::class, 'reject'])->name('card-requests.reject');
    Route::post('/card-requests/{cardRequest}/cancel', [CardRequestController::class, 'cancel'])->name('card-requests.cancel');

    // Print Batches
    Route::get('/print-batches', [CardPrintBatchController::class, 'index'])->name('print-batches.index');
    Route::get('/print-batches/create', [CardPrintBatchController::class, 'create'])->name('print-batches.create');
    Route::post('/print-batches', [CardPrintBatchController::class, 'store'])->name('print-batches.store');
    // Bulk printing by organization or unit; before {batch} so it is not read as one.
    Route::get('/print-batches/bulk', [IdCardBulkPrintController::class, 'index'])->name('print-batches.bulk');
    Route::post('/print-batches/bulk', [IdCardBulkPrintController::class, 'store'])->name('print-batches.bulk.store');
    Route::get('/print-batches/{batch}', [CardPrintBatchController::class, 'show'])->name('print-batches.show');
    Route::post('/print-batches/{batch}/mark-printed', [CardPrintBatchController::class, 'markPrinted'])->name('print-batches.mark-printed');
    // Print station: freeze, print or download, then record each card's result.
    Route::get('/print-batches/{batch}/station', [CardPrintStationController::class, 'show'])->name('print-batches.station');
    Route::post('/print-batches/{batch}/station/prepare', [CardPrintStationController::class, 'prepare'])->name('print-batches.prepare');
    Route::post('/print-batches/{batch}/station/profile', [CardPrintStationController::class, 'useProfile'])->name('print-batches.use-profile');
    Route::get('/print-batches/{batch}/station/sheet', [CardPrintStationController::class, 'sheet'])->name('print-batches.sheet');
    Route::get('/print-batches/{batch}/station/download', [CardPrintStationController::class, 'download'])->name('print-batches.download');
    Route::post('/print-batches/{batch}/station/results', [CardPrintStationController::class, 'results'])->name('print-batches.results');
    Route::post('/print-batches/{batch}/station/requeue', [CardPrintStationController::class, 'requeue'])->name('print-batches.requeue');
    Route::post('/printer-profiles', [CardPrinterProfileController::class, 'store'])->name('printer-profiles.store');
    Route::patch('/printer-profiles/{profile}', [CardPrinterProfileController::class, 'update'])->name('printer-profiles.update');
    Route::delete('/printer-profiles/{profile}', [CardPrinterProfileController::class, 'destroy'])->name('printer-profiles.destroy');

    // Legacy ID Card routes (kept for backward compat with existing frontend)
    Route::post('/id-cards/requests', [CardRequestController::class, 'store'])->name('id-cards.requests.store');
    Route::post('/id-cards/requests/{cardRequest}/verify', [CardRequestController::class, 'verify'])->name('id-cards.requests.verify');
    Route::post('/id-cards/requests/{cardRequest}/approve', [CardRequestController::class, 'approve'])->name('id-cards.requests.approve');
    // Legacy incident route
    Route::post('/id-cards/{card}/incident', function (Request $request, IdCard $card) {
        $status = $request->input('status', 'lost');

        return redirect()->route($status === 'damaged' ? 'id-cards.report-damaged' : 'id-cards.report-lost', $card);
    })->name('id-cards.incident');

    // Service Providers & Entitlements
    Route::get('/service-types', [ServiceTypeController::class, 'index'])->name('service-types.index');
    Route::get('/service-types/create', [ServiceTypeController::class, 'create'])->name('service-types.create');
    Route::post('/service-types', [ServiceTypeController::class, 'store'])->name('service-types.store');
    Route::get('/service-types/{serviceType}', [ServiceTypeController::class, 'show'])->name('service-types.show');
    Route::get('/service-types/{serviceType}/edit', [ServiceTypeController::class, 'edit'])->name('service-types.edit');
    Route::patch('/service-types/{serviceType}', [ServiceTypeController::class, 'update'])->name('service-types.update');
    Route::delete('/service-types/{serviceType}', [ServiceTypeController::class, 'archive'])->name('service-types.archive');
    Route::post('/service-types/{serviceType}/restore', [ServiceTypeController::class, 'restore'])->name('service-types.restore');

    Route::get('/service-providers', [ServiceProviderController::class, 'index'])->name('service-providers.index');
    Route::get('/service-providers/create', [ServiceProviderController::class, 'create'])->name('service-providers.create');
    Route::post('/service-providers', [ServiceProviderController::class, 'store'])->name('service-providers.store');
    Route::get('/service-providers/{serviceProvider}', [ServiceProviderController::class, 'show'])->name('service-providers.show');
    Route::get('/service-providers/{serviceProvider}/edit', [ServiceProviderController::class, 'edit'])->name('service-providers.edit');
    Route::patch('/service-providers/{serviceProvider}', [ServiceProviderController::class, 'update'])->name('service-providers.update');
    Route::delete('/service-providers/{serviceProvider}', [ServiceProviderController::class, 'destroy'])->name('service-providers.destroy');
    Route::get('/entitlement-rules', [EntitlementRuleController::class, 'index'])->name('entitlement-rules.index');
    Route::get('/entitlement-rules/create', [EntitlementRuleController::class, 'create'])->name('entitlement-rules.create');
    Route::post('/entitlement-rules', [EntitlementRuleController::class, 'store'])->name('entitlement-rules.store');
    Route::get('/entitlement-rules/{entitlementRule}', [EntitlementRuleController::class, 'show'])->name('entitlement-rules.show');
    Route::get('/entitlement-rules/{entitlementRule}/edit', [EntitlementRuleController::class, 'edit'])->name('entitlement-rules.edit');
    Route::patch('/entitlement-rules/{entitlementRule}', [EntitlementRuleController::class, 'update'])->name('entitlement-rules.update');
    Route::delete('/entitlement-rules/{entitlementRule}', [EntitlementRuleController::class, 'archive'])->name('entitlement-rules.archive');
    Route::post('/entitlement-rules/{entitlementRule}/restore', [EntitlementRuleController::class, 'restore'])->name('entitlement-rules.restore');
    Route::get('/entitlements', [EntitlementController::class, 'index'])->name('entitlements.index');
    Route::post('/entitlements', [EntitlementController::class, 'store'])->name('entitlements.store');

    // Audit Logs
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

    // Administration: Recycle Bin
    Route::get('/recycle-bin', [RecycleBinController::class, 'index'])->name('recycle-bin.index');
    Route::post('/recycle-bin/{type}/{id}/restore', [RecycleBinController::class, 'restore'])->name('recycle-bin.restore');
    Route::delete('/recycle-bin', [RecycleBinController::class, 'forceDeleteAll'])->name('recycle-bin.force-delete-all');
    Route::delete('/recycle-bin/{type}/{id}', [RecycleBinController::class, 'forceDelete'])->name('recycle-bin.force-delete');

    // Administration: Code Rules
    Route::get('/code-rules', [CodeRuleController::class, 'index'])->name('code-rules.index');
    Route::get('/code-rules/create', [CodeRuleController::class, 'create'])->name('code-rules.create');
    Route::post('/code-rules', [CodeRuleController::class, 'store'])->name('code-rules.store');
    Route::post('/code-rules/preview', [CodeRuleController::class, 'preview'])->name('code-rules.preview');
    Route::post('/code-rules/preview-code', [CodeRuleController::class, 'previewCode'])->name('code-rules.preview-code');
    Route::get('/code-rules/{codeRule}', [CodeRuleController::class, 'show'])->name('code-rules.show');
    Route::get('/code-rules/{codeRule}/edit', [CodeRuleController::class, 'edit'])->name('code-rules.edit');
    Route::match(['put', 'patch'], '/code-rules/{codeRule}', [CodeRuleController::class, 'update'])->name('code-rules.update');
    Route::post('/code-rules/{codeRule}/archive', [CodeRuleController::class, 'archive'])->name('code-rules.archive');
    Route::post('/code-rules/{codeRule}/restore', [CodeRuleController::class, 'restore'])->name('code-rules.restore');
    Route::get('/code-rules/{codeRule}/sequences', [CodeRuleController::class, 'sequences'])->name('code-rules.sequences');
    Route::post('/code-rules/{codeRule}/sequences/{sequence}/reset', [CodeRuleController::class, 'resetSequence'])->name('code-rules.sequences.reset');

    // Admin: Users
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::post('/users/{user}/restore', [UserController::class, 'restore'])->name('users.restore');
    Route::post('/users/{user}/assign-roles', [UserController::class, 'assignRoles'])->name('users.assign-roles');

    Route::prefix('users/{user}')->group(function (): void {
        Route::get('/organization-scopes', [UserOrganizationScopeController::class, 'index'])->name('users.organization-scopes.index');
        Route::post('/organization-scopes', [UserOrganizationScopeController::class, 'store'])->name('users.organization-scopes.store');
        Route::put('/organization-scopes/{scope}', [UserOrganizationScopeController::class, 'update'])->name('users.organization-scopes.update');
        Route::delete('/organization-scopes/{scope}', [UserOrganizationScopeController::class, 'destroy'])->name('users.organization-scopes.destroy');
    });

    // Admin: Roles
    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::get('/roles/create', [RoleController::class, 'create'])->name('roles.create');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
    Route::patch('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

    // Admin: Permissions
    Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
    Route::get('/permissions/create', [PermissionController::class, 'create'])->name('permissions.create');
    Route::post('/permissions', [PermissionController::class, 'store'])->name('permissions.store');
    Route::get('/permissions/{permission}', [PermissionController::class, 'show'])->name('permissions.show');
    Route::get('/permissions/{permission}/edit', [PermissionController::class, 'edit'])->name('permissions.edit');
    Route::patch('/permissions/{permission}', [PermissionController::class, 'update'])->name('permissions.update');
    Route::delete('/permissions/{permission}', [PermissionController::class, 'destroy'])->name('permissions.destroy');

    // Admin: System Settings → Event Integration (docs/integration/partner-onboarding.md)
    Route::get('/system-settings/integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::get('/system-settings/integrations/subscriptions/create', [IntegrationController::class, 'create'])->name('integrations.subscriptions.create');
    Route::post('/system-settings/integrations/subscriptions', [IntegrationController::class, 'store'])->name('integrations.subscriptions.store');
    Route::get('/system-settings/integrations/events/{eventId}', [IntegrationController::class, 'event'])->whereUuid('eventId')->name('integrations.events.show');
    Route::get('/system-settings/integrations/subscriptions/{subscription}', [IntegrationController::class, 'show'])->name('integrations.subscriptions.show');
    Route::get('/system-settings/integrations/subscriptions/{subscription}/edit', [IntegrationController::class, 'edit'])->name('integrations.subscriptions.edit');
    Route::patch('/system-settings/integrations/subscriptions/{subscription}', [IntegrationController::class, 'update'])->name('integrations.subscriptions.update');
    Route::post('/system-settings/integrations/subscriptions/{subscription}/rotate-secret', [IntegrationController::class, 'rotateSecret'])->middleware('throttle:10,1')->name('integrations.subscriptions.rotate');
    Route::post('/system-settings/integrations/subscriptions/{subscription}/status', [IntegrationController::class, 'setStatus'])->name('integrations.subscriptions.status');
    Route::post('/system-settings/integrations/subscriptions/{subscription}/test', [IntegrationController::class, 'test'])->middleware('throttle:10,1')->name('integrations.subscriptions.test');
    Route::post('/system-settings/integrations/subscriptions/{subscription}/replay', [IntegrationController::class, 'replay'])->middleware('throttle:10,1')->name('integrations.subscriptions.replay');

    // Admin: System Settings → API Management
    Route::get('/system-settings/api-management', [ApiManagementController::class, 'index'])->name('api-management.index');
    Route::post('/system-settings/api-management', [ApiManagementController::class, 'store'])->name('api-management.store');
    Route::get('/system-settings/api-management/logs', [ApiManagementController::class, 'logs'])->name('api-management.logs');
    Route::get('/system-settings/api-management/docs', [ApiManagementController::class, 'docs'])->name('api-management.docs');
    // Declared before the {externalApplication} route so "endpoints" is not
    // captured as an application id.
    Route::get('/system-settings/api-management/endpoints', [ApiManagementController::class, 'endpoints'])->name('api-management.endpoints');
    Route::post('/system-settings/api-management/endpoints/sync', [ApiManagementController::class, 'syncEndpoints'])->name('api-management.endpoints.sync');
    Route::get('/system-settings/api-management/endpoints/{apiEndpointDefinition}', [ApiManagementController::class, 'showEndpoint'])->name('api-management.endpoints.show');
    Route::patch('/system-settings/api-management/endpoints/{apiEndpointDefinition}', [ApiManagementController::class, 'updateEndpoint'])->name('api-management.endpoints.update');
    Route::get('/system-settings/api-management/{externalApplication}', [ApiManagementController::class, 'show'])->name('api-management.show');
    Route::patch('/system-settings/api-management/{externalApplication}', [ApiManagementController::class, 'update'])->name('api-management.update');
    Route::delete('/system-settings/api-management/{externalApplication}', [ApiManagementController::class, 'destroy'])->name('api-management.destroy');
    Route::post('/system-settings/api-management/{externalApplication}/tokens', [ApiManagementController::class, 'storeToken'])->name('api-management.tokens.store');
    Route::delete('/system-settings/api-management/{externalApplication}/tokens/{tokenId}', [ApiManagementController::class, 'destroyToken'])->name('api-management.tokens.destroy');

    // Admin: System Settings
    // Before ADR 0056 the templates sat under System Settings; old links still arrive.
    Route::redirect('/system-settings/id-card-templates', '/id-card-templates');
    Route::get('/id-card-templates', [IdCardTemplateController::class, 'index'])->name('id-card-templates.index');
    Route::post('/id-card-templates', [IdCardTemplateController::class, 'store'])->name('id-card-templates.store');
    Route::patch('/id-card-templates/{template}', [IdCardTemplateController::class, 'update'])->name('id-card-templates.update');
    Route::delete('/id-card-templates/{template}', [IdCardTemplateController::class, 'destroy'])->name('id-card-templates.destroy');
    Route::post('/id-card-templates/{template}/default', [IdCardTemplateController::class, 'setDefault'])->name('id-card-templates.set-default');
    Route::post('/id-card-templates/{template}/duplicate', [IdCardTemplateController::class, 'duplicate'])->name('id-card-templates.duplicate');
    Route::get('/id-card-templates/{template}/background/{side}', [IdCardTemplateController::class, 'background'])->whereIn('side', ['front', 'back', 'logo-primary', 'logo-secondary', 'seal', 'signature'])->name('id-card-templates.background');
    Route::get('/system-settings', [SystemSettingController::class, 'index'])->name('system-settings.index');
    Route::patch('/system-settings/general', [SystemSettingController::class, 'updateGeneral'])->name('system-settings.general.update');
    Route::patch('/system-settings/localization', [SystemSettingController::class, 'updateLocalization'])->name('system-settings.localization.update');
    Route::patch('/system-settings/notifications', [SystemSettingController::class, 'updateNotifications'])->name('system-settings.notifications.update');
    Route::patch('/system-settings/email', [SystemSettingController::class, 'updateEmail'])->name('system-settings.email.update');
    Route::patch('/system-settings/sms', [SystemSettingController::class, 'updateSms'])->name('system-settings.sms.update');
    Route::patch('/system-settings/telegram', [SystemSettingController::class, 'updateTelegram'])->name('system-settings.telegram.update');
    Route::patch('/system-settings/fayda', [SystemSettingController::class, 'updateFayda'])->name('system-settings.fayda.update');
    Route::post('/system-settings/fayda/key', [SystemSettingController::class, 'generateFaydaKey'])->middleware('throttle:5,1')->name('system-settings.fayda.key');
    Route::post('/system-settings/fayda/check', [SystemSettingController::class, 'checkFayda'])->middleware('throttle:10,1')->name('system-settings.fayda.check');
    Route::patch('/system-settings/security', [SystemSettingController::class, 'updateSecurity'])->name('system-settings.security.update');
    Route::patch('/system-settings/appearance', [SystemSettingController::class, 'updateAppearance'])->name('system-settings.appearance.update');
    Route::patch('/system-settings/field-work-gps', [SystemSettingController::class, 'updateFieldWorkGps'])->name('system-settings.field-work-gps.update');
    Route::patch('/system-settings/situation-room', [SystemSettingController::class, 'updateSituationRoom'])->name('system-settings.situation-room.update');
    Route::patch('/system-settings/intelligence', [SystemSettingController::class, 'updateIntelligence'])->name('system-settings.intelligence.update');
    Route::patch('/system-settings/assistant', [SystemSettingController::class, 'updateAssistant'])->name('system-settings.assistant.update');
    Route::post('/system-settings/test-email', [SystemSettingController::class, 'testEmail'])->name('system-settings.test-email');
    Route::post('/system-settings/test-sms', [SystemSettingController::class, 'testSms'])->name('system-settings.test-sms');
    Route::post('/system-settings/test-telegram', [SystemSettingController::class, 'testTelegram'])->name('system-settings.test-telegram');
    Route::post('/system-settings/test-ai', [SystemSettingController::class, 'testAi'])->middleware('throttle:10,1')->name('system-settings.test-ai');
    Route::get('/system-settings/ai-models', [SystemSettingController::class, 'aiModels'])->middleware('throttle:20,1')->name('system-settings.ai-models');
    Route::post('/system-settings/clear-cache', [SystemSettingController::class, 'clearCache'])->name('system-settings.clear-cache');
    Route::patch('/system-settings/{setting}', [SystemSettingController::class, 'update'])->name('system-settings.update');

    /*
     * Provider portal sign-in accounts (/provider/portal/login). They are not
     * staff users: each service keeps its suppliers' accounts in its own menu
     * (cafeteria suppliers under Cafeteria, transport suppliers under
     * Transport). Users holds only the bureau and institution staff who
     * oversee those services.
     */
    foreach (ProviderUserController::SECTIONS as $providerSection) {
        Route::prefix($providerSection.'/provider-users')->name($providerSection.'.provider-users.')->group(function (): void {
            Route::get('/', [ProviderUserController::class, 'index'])->name('index');
            Route::get('/create', [ProviderUserController::class, 'create'])->name('create');
            Route::post('/', [ProviderUserController::class, 'store'])->name('store');
            Route::get('/{providerUser}', [ProviderUserController::class, 'show'])->withTrashed()->name('show');
            Route::get('/{providerUser}/edit', [ProviderUserController::class, 'edit'])->name('edit');
            Route::patch('/{providerUser}', [ProviderUserController::class, 'update'])->name('update');
            Route::delete('/{providerUser}', [ProviderUserController::class, 'destroy'])->name('destroy');
            Route::post('/{providerUser}/suspend', [ProviderUserController::class, 'suspend'])->name('suspend');
            Route::post('/{providerUser}/activate', [ProviderUserController::class, 'activate'])->name('activate');
            Route::post('/{providerUser}/reset-password', [ProviderUserController::class, 'resetPassword'])->middleware('throttle:20,1')->name('reset-password');
            Route::post('/{providerUser}/restore', [ProviderUserController::class, 'restore'])->withTrashed()->name('restore');
        });
    }
    // The old address under Administration now opens the cafeteria list.
    Route::redirect('/provider-users', '/cafeteria/provider-users');

    // Transport Provider Module
    // Admin-side transport pages are gated by the `transport-*` permission set.
    // (store/update also re-check inside their FormRequests.) The QR scan
    // terminal is available to any authenticated staff user, mirroring the
    // cafeteria scan terminal.
    Route::prefix('transport')->name('transport.')->group(function (): void {
        Route::get('/providers', [TransportProviderController::class, 'index'])->middleware('can:transport-providers.viewAny')->name('providers.index');
        Route::get('/providers/create', [TransportProviderController::class, 'create'])->middleware('can:transport-providers.create')->name('providers.create');
        Route::post('/providers', [TransportProviderController::class, 'store'])->middleware('can:transport-providers.create')->name('providers.store');
        Route::get('/providers/{provider}', [TransportProviderController::class, 'show'])->middleware('can:transport-providers.view')->name('providers.show');
        Route::get('/providers/{provider}/edit', [TransportProviderController::class, 'edit'])->middleware('can:transport-providers.update')->name('providers.edit');
        Route::match(['put', 'patch'], '/providers/{provider}', [TransportProviderController::class, 'update'])->middleware('can:transport-providers.update')->name('providers.update');
        Route::delete('/providers/{provider}', [TransportProviderController::class, 'destroy'])->middleware('can:transport-providers.delete')->name('providers.destroy');
        // The scan screen lists every provider, route and today's trips: operators only.
        Route::get('/scan', [TransportScanController::class, 'index'])->middleware('can:transport-scan.create')->name('scan');
        Route::post('/scan', [TransportScanController::class, 'store'])->middleware(['can:transport-scan.create', 'throttle:60,1'])->name('scan.store');
        Route::get('/scan/today', [TransportScanController::class, 'today'])->middleware('can:transport-scan.create')->name('scan.today');
        Route::post('/scan/lookup', TransportManualLookupController::class)->middleware(['can:transport-scan.manual', 'throttle:30,1'])->name('scan.lookup');
        Route::get('/settings', [TransportSettingsController::class, 'index'])->middleware('can:transport-settings.view')->name('settings.index');
        Route::patch('/settings', [TransportSettingsController::class, 'update'])->middleware('can:transport-settings.update')->name('settings.update');
        Route::get('/routes', [TransportRouteController::class, 'index'])->middleware('can:transport-routes.viewAny')->name('routes.index');
        Route::get('/routes/create', [TransportRouteController::class, 'create'])->middleware('can:transport-routes.create')->name('routes.create');
        Route::post('/routes', [TransportRouteController::class, 'store'])->middleware('can:transport-routes.create')->name('routes.store');
        Route::get('/routes/{route}/edit', [TransportRouteController::class, 'edit'])->middleware('can:transport-routes.update')->name('routes.edit');
        Route::patch('/routes/{route}', [TransportRouteController::class, 'update'])->middleware('can:transport-routes.update')->name('routes.update');
        Route::get('/vehicles', [TransportVehicleController::class, 'index'])->middleware('can:transport-vehicles.viewAny')->name('vehicles.index');
        Route::get('/vehicles/create', [TransportVehicleController::class, 'create'])->middleware('can:transport-vehicles.create')->name('vehicles.create');
        Route::post('/vehicles', [TransportVehicleController::class, 'store'])->middleware('can:transport-vehicles.create')->name('vehicles.store');
        Route::get('/vehicles/{vehicle}/edit', [TransportVehicleController::class, 'edit'])->middleware('can:transport-vehicles.update')->name('vehicles.edit');
        Route::patch('/vehicles/{vehicle}', [TransportVehicleController::class, 'update'])->middleware('can:transport-vehicles.update')->name('vehicles.update');
        Route::get('/drivers', [TransportDriverController::class, 'index'])->middleware('can:transport-drivers.viewAny')->name('drivers.index');
        Route::get('/drivers/create', [TransportDriverController::class, 'create'])->middleware('can:transport-drivers.create')->name('drivers.create');
        Route::post('/drivers', [TransportDriverController::class, 'store'])->middleware('can:transport-drivers.create')->name('drivers.store');
        Route::get('/drivers/{driver}/edit', [TransportDriverController::class, 'edit'])->middleware('can:transport-drivers.update')->name('drivers.edit');
        Route::patch('/drivers/{driver}', [TransportDriverController::class, 'update'])->middleware('can:transport-drivers.update')->name('drivers.update');
        Route::get('/passes', [TransportPassController::class, 'index'])->middleware('can:transport-passes.viewAny')->name('passes.index');
        Route::get('/passes/create', [TransportPassController::class, 'create'])->middleware('can:transport-passes.create')->name('passes.create');
        Route::post('/passes', [TransportPassController::class, 'store'])->middleware('can:transport-passes.create')->name('passes.store');
        Route::get('/passes/{pass}/edit', [TransportPassController::class, 'edit'])->middleware('can:transport-passes.update')->name('passes.edit');
        Route::patch('/passes/{pass}', [TransportPassController::class, 'update'])->middleware('can:transport-passes.update')->name('passes.update');
        Route::get('/reports', [TransportReportController::class, 'index'])->middleware('can:transport-reports.view')->name('reports.index');
        Route::get('/transactions', [TransportTransactionController::class, 'index'])->middleware('can:transport-transactions.viewAny')->name('transactions.index');
        Route::get('/transactions/export', [TransportTransactionController::class, 'export'])->middleware(['can:transport-transactions.export', 'throttle:10,1'])->name('transactions.export');
        Route::get('/transactions/{transaction}', [TransportTransactionController::class, 'show'])->middleware('can:transport-transactions.view')->name('transactions.show');
        Route::post('/transactions/{transaction}/void', [TransportTransactionController::class, 'void'])->middleware('can:transport-transactions.void')->name('transactions.void');
        Route::get('/reports/{type}/export/{format}', [TransportReportController::class, 'export'])->middleware(['can:transport-reports.export', 'throttle:10,1'])->name('reports.export');
        // Scoped organization search for the provider and route forms.
        Route::get('/organizations/lookup', TransportOrganizationLookupController::class)->middleware('throttle:120,1')->name('organizations.lookup');

        // ── Verified usage: the desk, trips and dispatch, stops, schedules ──
        Route::get('/overview', TransportOverviewController::class)->name('overview');
        Route::post('/routes/{route}/stops', [TransportRouteStopController::class, 'store'])->middleware('can:transport-routes.update')->name('routes.stops.store');
        Route::patch('/routes/{route}/stops/{stop}', [TransportRouteStopController::class, 'update'])->middleware('can:transport-routes.update')->name('routes.stops.update');
        Route::delete('/routes/{route}/stops/{stop}', [TransportRouteStopController::class, 'destroy'])->middleware('can:transport-routes.update')->name('routes.stops.destroy');
        Route::get('/schedules', [TransportScheduleController::class, 'index'])->middleware('can:transport-schedules.viewAny')->name('schedules.index');
        Route::get('/schedules/create', [TransportScheduleController::class, 'create'])->middleware('can:transport-schedules.create')->name('schedules.create');
        Route::post('/schedules', [TransportScheduleController::class, 'store'])->middleware('can:transport-schedules.create')->name('schedules.store');
        Route::post('/schedules/plan', [TransportScheduleController::class, 'plan'])->middleware('can:transport-trips.create')->name('schedules.plan');
        Route::post('/schedules/calendar-days', [TransportScheduleController::class, 'storeCalendarDay'])->middleware('can:transport-schedules.update')->name('schedules.calendar-days.store');
        Route::delete('/schedules/calendar-days/{calendarDay}', [TransportScheduleController::class, 'destroyCalendarDay'])->middleware('can:transport-schedules.update')->name('schedules.calendar-days.destroy');
        Route::get('/schedules/{schedule}/edit', [TransportScheduleController::class, 'edit'])->middleware('can:transport-schedules.update')->name('schedules.edit');
        Route::patch('/schedules/{schedule}', [TransportScheduleController::class, 'update'])->middleware('can:transport-schedules.update')->name('schedules.update');
        Route::get('/trips', [TransportTripController::class, 'index'])->middleware('can:transport-trips.viewAny')->name('trips.index');
        Route::get('/trips/create', [TransportTripController::class, 'create'])->middleware('can:transport-trips.create')->name('trips.create');
        Route::post('/trips', [TransportTripController::class, 'store'])->middleware('can:transport-trips.create')->name('trips.store');
        Route::get('/trips/{trip}', [TransportTripController::class, 'show'])->middleware('can:transport-trips.view')->name('trips.show');
        Route::post('/trips/{trip}/dispatch', [TransportTripController::class, 'dispatch'])->middleware('can:transport-trips.dispatch')->name('trips.dispatch');
        Route::get('/trips/{trip}/manifest.pdf', [TransportTripController::class, 'manifestPdf'])->middleware(['can:transport-manifests.view', 'throttle:20,1'])->name('trips.manifest.pdf');
        // ── Eligibility, devices, exceptions ──
        Route::get('/eligibility', [TransportEligibilityController::class, 'index'])->middleware('can:transport-eligibility.viewAny')->name('eligibility.index');
        Route::get('/eligibility/create', [TransportEligibilityController::class, 'create'])->middleware('can:transport-eligibility.create')->name('eligibility.create');
        Route::post('/eligibility', [TransportEligibilityController::class, 'store'])->middleware('can:transport-eligibility.create')->name('eligibility.store');
        Route::get('/eligibility/{eligibility}/edit', [TransportEligibilityController::class, 'edit'])->middleware('can:transport-eligibility.update')->name('eligibility.edit');
        Route::patch('/eligibility/{eligibility}', [TransportEligibilityController::class, 'update'])->middleware('can:transport-eligibility.update')->name('eligibility.update');
        Route::get('/devices', [TransportDeviceController::class, 'index'])->middleware('can:transport-devices.viewAny')->name('devices.index');
        Route::get('/devices/create', [TransportDeviceController::class, 'create'])->middleware('can:transport-devices.create')->name('devices.create');
        Route::post('/devices', [TransportDeviceController::class, 'store'])->middleware('can:transport-devices.create')->name('devices.store');
        Route::post('/devices/{device}/revoke', [TransportDeviceController::class, 'revoke'])->middleware('can:transport-devices.revoke')->name('devices.revoke');
        Route::post('/devices/{device}/rotate', [TransportDeviceController::class, 'rotate'])->middleware('can:transport-devices.update')->name('devices.rotate');
        Route::post('/devices/{device}/status', [TransportDeviceController::class, 'setStatus'])->middleware('can:transport-devices.update')->name('devices.status');
        Route::get('/exceptions', [TransportExceptionController::class, 'index'])->middleware('can:transport-exceptions.viewAny')->name('exceptions.index');
        Route::post('/exceptions/{exception}/review', [TransportExceptionController::class, 'review'])->middleware('can:transport-exceptions.review')->name('exceptions.review');
        // ── Contracts, invoices, settlements (feature transport_settlement) ──
        Route::get('/contracts', [TransportContractController::class, 'index'])->middleware('can:transport-contracts.viewAny')->name('contracts.index');
        Route::get('/contracts/create', [TransportContractController::class, 'create'])->middleware('can:transport-contracts.create')->name('contracts.create');
        Route::post('/contracts', [TransportContractController::class, 'store'])->middleware('can:transport-contracts.create')->name('contracts.store');
        Route::get('/contracts/{contract}', [TransportContractController::class, 'show'])->middleware('can:transport-contracts.view')->name('contracts.show');
        Route::get('/contracts/{contract}/edit', [TransportContractController::class, 'edit'])->middleware('can:transport-contracts.update')->name('contracts.edit');
        Route::match(['put', 'patch'], '/contracts/{contract}', [TransportContractController::class, 'update'])->middleware('can:transport-contracts.update')->name('contracts.update');
        Route::post('/contracts/{contract}/approve', [TransportContractController::class, 'approve'])->middleware('can:transport-contracts.update')->name('contracts.approve');
        Route::post('/contracts/{contract}/versions', [TransportContractController::class, 'newVersion'])->middleware('can:transport-contracts.create')->name('contracts.versions.store');
        Route::post('/contracts/{contract}/end', [TransportContractController::class, 'end'])->middleware('can:transport-contracts.update')->name('contracts.end');
        Route::post('/contracts/{contract}/cancel', [TransportContractController::class, 'cancel'])->middleware('can:transport-contracts.update')->name('contracts.cancel');
        Route::get('/contracts/{contract}/agreement', [TransportContractController::class, 'agreement'])->middleware('can:transport-contracts.view')->name('contracts.agreement');
        Route::get('/invoices', [TransportInvoiceController::class, 'index'])->middleware('can:transport-invoices.viewAny')->name('invoices.index');
        Route::get('/invoices/{invoice}', [TransportInvoiceController::class, 'show'])->middleware('can:transport-invoices.view')->name('invoices.show');
        Route::post('/invoices/{invoice}/review', [TransportInvoiceController::class, 'takeUnderReview'])->middleware('can:transport-invoices.review')->name('invoices.review');
        Route::post('/invoices/{invoice}/return', [TransportInvoiceController::class, 'returnToProvider'])->middleware('can:transport-invoices.review')->name('invoices.return');
        Route::get('/settlements', [TransportSettlementController::class, 'index'])->middleware('can:transport-settlements.viewAny')->name('settlements.index');
        Route::get('/settlements/create', [TransportSettlementController::class, 'create'])->middleware('can:transport-settlements.manage')->name('settlements.create');
        Route::post('/settlements', [TransportSettlementController::class, 'store'])->middleware('can:transport-settlements.manage')->name('settlements.store');
        Route::get('/settlements/{settlement}', [TransportSettlementController::class, 'show'])->middleware('can:transport-settlements.view')->name('settlements.show');
        Route::get('/settlements/{settlement}/statement.pdf', [TransportSettlementController::class, 'pdf'])->middleware(['can:transport-settlements.view', 'throttle:20,1'])->name('settlements.pdf');
        Route::post('/settlements/{settlement}/recompute', [TransportSettlementController::class, 'recompute'])->middleware('can:transport-settlements.manage')->name('settlements.recompute');
        Route::post('/settlements/{settlement}/transition', [TransportSettlementController::class, 'transition'])->middleware('can:transport-settlements.view')->name('settlements.transition');
        Route::post('/settlements/{settlement}/adjustments', [TransportSettlementController::class, 'storeAdjustment'])->middleware('can:transport-settlements.manage')->name('settlements.adjustments.store');
        Route::post('/settlements/{settlement}/adjustments/{adjustment}/decide', [TransportSettlementController::class, 'decideAdjustment'])->middleware('can:transport-settlements.view')->name('settlements.adjustments.decide');
    });

    // Institution Offices — deprecated; GET routes redirect to Organization Units.
    // POST /institution-offices (store) remains active: creates an OrganizationUnit.
    Route::get('/institution-offices', [InstitutionOfficeController::class, 'index'])->name('institution-offices.index');
    Route::get('/institution-offices/create', [InstitutionOfficeController::class, 'create'])->name('institution-offices.create');
    Route::post('/institution-offices', [InstitutionOfficeController::class, 'store'])->name('institution-offices.store');
    Route::get('/institution-offices/{institutionOffice}', [InstitutionOfficeController::class, 'show'])->name('institution-offices.show')->where('institutionOffice', '[0-9a-f\-]{36}');
    Route::get('/institution-offices/{institutionOffice}/edit', [InstitutionOfficeController::class, 'edit'])->name('institution-offices.edit')->where('institutionOffice', '[0-9a-f\-]{36}');
    Route::patch('/institution-offices/{institutionOffice}', [InstitutionOfficeController::class, 'update'])->name('institution-offices.update')->where('institutionOffice', '[0-9a-f\-]{36}');
    Route::delete('/institution-offices/{institutionOffice}', [InstitutionOfficeController::class, 'destroy'])->name('institution-offices.destroy')->where('institutionOffice', '[0-9a-f\-]{36}');
    Route::post('/institution-offices/{institutionOffice}/restore', [InstitutionOfficeController::class, 'restore'])->name('institution-offices.restore')->where('institutionOffice', '[0-9a-f\-]{36}');
    Route::post('/institution-offices/{institutionOffice}/move', [InstitutionOfficeController::class, 'move'])->name('institution-offices.move')->where('institutionOffice', '[0-9a-f\-]{36}');
    // Legacy institution office relationship routes — redirect to org-unit index
    Route::get('/institution-offices/{institutionOffice}/relationships', fn () => redirect()->route('organization-units.index'))->name('institution-offices.relationships.index');
    Route::post('/institution-offices/{institutionOffice}/relationships', fn () => redirect()->route('organization-units.index'))->name('institution-offices.relationships.store');
    Route::get('/institution-offices/{institutionOffice}/relationships/{relationship}', fn () => redirect()->route('organization-units.index'))->name('institution-offices.relationships.show');
    Route::match(['put', 'patch'], '/institution-offices/{institutionOffice}/relationships/{relationship}', fn () => redirect()->route('organization-units.index'))->name('institution-offices.relationships.update');
    Route::delete('/institution-offices/{institutionOffice}/relationships/{relationship}', fn () => redirect()->route('organization-units.index'))->name('institution-offices.relationships.destroy');
    Route::post('/institution-offices/{institutionOffice}/relationships/{relationship}/restore', fn () => redirect()->route('organization-units.index'))->name('institution-offices.relationships.restore');
    // Legacy institution sub-routes — redirect to org-units
    Route::get('/institutions/{organization}/offices', fn () => redirect()->route('organization-units.index'))->name('institutions.offices.index');
    Route::get('/institutions/{organization}/offices/tree', fn ($organization) => redirect()->route('organizations.units.tree', $organization))->name('institutions.offices.tree');
    Route::get('/institutions/{organization}/offices/parent-options', fn ($organization) => redirect()->route('organizations.units.options', $organization))->name('institutions.offices.parent-options');

    Route::get('/reporting-lines', [ReportingLineController::class, 'index'])->name('reporting-lines.index');
    Route::get('/reporting-lines/organizations/{organization}', [ReportingLineController::class, 'organization'])->name('reporting-lines.organizations.show');
    Route::get('/reporting-lines/institution-offices/{institutionOffice}', [ReportingLineController::class, 'institutionOffice'])->name('reporting-lines.institution-offices.show');
    Route::get('/reporting-lines/organization-units/{organizationUnit}', [ReportingLineController::class, 'organizationUnit'])->name('reporting-lines.organization-units.show');

    // Cafeteria Subsidy Module
    Route::prefix('cafeteria')->name('cafeteria.')->group(function (): void {
        Route::get('/', [CafeteriaDashboardController::class, 'index'])->name('dashboard');

        // QR Scan terminal
        Route::get('/scan', [CafeteriaTransactionController::class, 'scan'])->name('scan');
        Route::get('/scan/mobile', [CafeteriaTransactionController::class, 'scanMobile'])->name('scan.mobile');
        Route::get('/scan/calendar', [CafeteriaTransactionController::class, 'calendar'])->name('scan.calendar');
        Route::get('/scan/today', [CafeteriaTransactionController::class, 'today'])->name('scan.today');
        Route::post('/scan', [CafeteriaTransactionController::class, 'processScan'])->middleware('throttle:60,1')->name('scan.process');

        // Transactions
        Route::get('/transactions', [CafeteriaTransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/export/{format}', [CafeteriaTransactionController::class, 'exportStatement'])->whereIn('format', ['pdf', 'xlsx', 'print'])->middleware('throttle:10,1')->name('transactions.export');
        Route::get('/transactions/{cafeteriaTransaction}', [CafeteriaTransactionController::class, 'show'])->name('transactions.show');
        Route::post('/transactions/{cafeteriaTransaction}/reverse', [CafeteriaTransactionController::class, 'reverse'])->name('transactions.reverse');

        // Ledger
        Route::get('/ledger', [CafeteriaSubsidyLedgerController::class, 'index'])->name('ledger.index');

        // Reports
        Route::get('/reports', [CafeteriaReportController::class, 'index'])->name('reports.index');
        Route::post('/reports/generate', [CafeteriaReportController::class, 'generate'])->name('reports.generate');
        Route::get('/reports/{cafeteriaReport}', [CafeteriaReportController::class, 'show'])->name('reports.show');

        // Provider Dashboard
        Route::get('/providers/dashboard', CafeteriaProviderDashboardController::class)->name('providers.dashboard');

        // Providers
        Route::get('/providers', [CafeteriaProviderController::class, 'index'])->name('providers.index');
        Route::get('/providers/create', [CafeteriaProviderController::class, 'create'])->name('providers.create');
        Route::post('/providers', [CafeteriaProviderController::class, 'store'])->name('providers.store');
        Route::get('/providers/{cafeteriaProvider}', [CafeteriaProviderController::class, 'show'])->name('providers.show');
        Route::get('/providers/{cafeteriaProvider}/edit', [CafeteriaProviderController::class, 'edit'])->name('providers.edit');
        Route::patch('/providers/{cafeteriaProvider}', [CafeteriaProviderController::class, 'update'])->name('providers.update');
        Route::delete('/providers/{cafeteriaProvider}', [CafeteriaProviderController::class, 'archive'])->name('providers.archive');
        Route::post('/providers/{cafeteriaProvider}/restore', [CafeteriaProviderController::class, 'restore'])->name('providers.restore');

        // Cafeteria Provider Users (admin CRUD — stored in cafeteria_provider_users, not users table)
        Route::get('/providers/{cafeteriaProvider}/users', [CafeteriaProviderUserController::class, 'index'])->name('providers.users.index');
        Route::get('/providers/{cafeteriaProvider}/users/create', [CafeteriaProviderUserController::class, 'create'])->name('providers.users.create');
        Route::post('/providers/{cafeteriaProvider}/users', [CafeteriaProviderUserController::class, 'store'])->name('providers.users.store');
        Route::get('/providers/{cafeteriaProvider}/users/{providerUser}/edit', [CafeteriaProviderUserController::class, 'edit'])->name('providers.users.edit');
        Route::patch('/providers/{cafeteriaProvider}/users/{providerUser}', [CafeteriaProviderUserController::class, 'update'])->name('providers.users.update');
        Route::post('/providers/{cafeteriaProvider}/users/{providerUser}/reset-password', [CafeteriaProviderUserController::class, 'resetPassword'])->name('providers.users.reset-password');
        Route::post('/providers/{cafeteriaProvider}/users/{providerUser}/suspend', [CafeteriaProviderUserController::class, 'suspend'])->name('providers.users.suspend');
        Route::post('/providers/{cafeteriaProvider}/users/{providerUser}/activate', [CafeteriaProviderUserController::class, 'activate'])->name('providers.users.activate');
        Route::delete('/providers/{cafeteriaProvider}/users/{providerUser}', [CafeteriaProviderUserController::class, 'destroy'])->name('providers.users.destroy');

        // Provider Branches
        Route::get('/providers/{cafeteriaProvider}/branches/create', [CafeteriaProviderBranchController::class, 'create'])->name('providers.branches.create');
        Route::post('/providers/{cafeteriaProvider}/branches', [CafeteriaProviderBranchController::class, 'store'])->name('providers.branches.store');
        Route::get('/providers/{cafeteriaProvider}/branches/{branch}/edit', [CafeteriaProviderBranchController::class, 'edit'])->name('providers.branches.edit');
        Route::patch('/providers/{cafeteriaProvider}/branches/{branch}', [CafeteriaProviderBranchController::class, 'update'])->name('providers.branches.update');
        Route::delete('/providers/{cafeteriaProvider}/branches/{branch}', [CafeteriaProviderBranchController::class, 'archive'])->name('providers.branches.archive');

        // Subsidy Rules
        Route::get('/subsidy-rules', [CafeteriaSubsidyRuleController::class, 'index'])->name('subsidy-rules.index');
        Route::get('/subsidy-rules/create', [CafeteriaSubsidyRuleController::class, 'create'])->name('subsidy-rules.create');
        Route::post('/subsidy-rules', [CafeteriaSubsidyRuleController::class, 'store'])->name('subsidy-rules.store');
        Route::get('/subsidy-rules/{cafeteriaSubsidyRule}/edit', [CafeteriaSubsidyRuleController::class, 'edit'])->name('subsidy-rules.edit');
        Route::patch('/subsidy-rules/{cafeteriaSubsidyRule}', [CafeteriaSubsidyRuleController::class, 'update'])->name('subsidy-rules.update');
        Route::delete('/subsidy-rules/{cafeteriaSubsidyRule}', [CafeteriaSubsidyRuleController::class, 'archive'])->name('subsidy-rules.archive');

        // Public Holidays
        Route::get('/holidays', [PublicHolidayController::class, 'index'])->name('holidays.index');
        Route::get('/holidays/create', [PublicHolidayController::class, 'create'])->name('holidays.create');
        Route::post('/holidays', [PublicHolidayController::class, 'store'])->name('holidays.store');
        Route::get('/holidays/{publicHoliday}/edit', [PublicHolidayController::class, 'edit'])->name('holidays.edit');
        Route::patch('/holidays/{publicHoliday}', [PublicHolidayController::class, 'update'])->name('holidays.update');
        Route::delete('/holidays/{publicHoliday}', [PublicHolidayController::class, 'archive'])->name('holidays.archive');

        // Cafeteria Settings
        Route::get('/settings', [CafeteriaSettingController::class, 'index'])->name('settings.index');
        Route::put('/settings', [CafeteriaSettingController::class, 'update'])->name('settings.update');
        Route::post('/settings/provider-users', [CafeteriaSettingController::class, 'storeProviderUser'])->name('settings.provider-users.store');
        Route::patch('/settings/provider-users/{providerUser}', [CafeteriaSettingController::class, 'updateProviderUser'])->name('settings.provider-users.update');
        Route::delete('/settings/provider-users/{providerUser}', [CafeteriaSettingController::class, 'destroyProviderUser'])->name('settings.provider-users.destroy');

        // Day Rules
        Route::get('/day-rules', [CafeteriaDayRuleController::class, 'index'])->name('day-rules.index');
        Route::patch('/day-rules/{cafeteriaDayRule}', [CafeteriaDayRuleController::class, 'update'])->name('day-rules.update');

        // Special Days
        Route::get('/special-days', [CafeteriaSpecialDayController::class, 'index'])->name('special-days.index');
        Route::get('/special-days/create', [CafeteriaSpecialDayController::class, 'create'])->name('special-days.create');
        Route::post('/special-days', [CafeteriaSpecialDayController::class, 'store'])->name('special-days.store');
        Route::get('/special-days/{cafeteriaSpecialDay}/edit', [CafeteriaSpecialDayController::class, 'edit'])->name('special-days.edit');
        Route::patch('/special-days/{cafeteriaSpecialDay}', [CafeteriaSpecialDayController::class, 'update'])->name('special-days.update');
        Route::delete('/special-days/{cafeteriaSpecialDay}', [CafeteriaSpecialDayController::class, 'archive'])->name('special-days.archive');
        Route::post('/special-days/{cafeteriaSpecialDay}/restore', [CafeteriaSpecialDayController::class, 'restore'])->name('special-days.restore');

        // ── Networks, access, assignments, policies, settlements (docs/cafeteria-policy-architecture.md) ──
        Route::middleware('can:cafeteria_providers.viewAny')->group(function (): void {
            Route::get('/payees', [CafeteriaPayeeController::class, 'index'])->name('payees.index');
        });
        Route::middleware('can:cafeteria_providers.create')->group(function (): void {
            Route::get('/payees/create', [CafeteriaPayeeController::class, 'create'])->name('payees.create');
            Route::post('/payees', [CafeteriaPayeeController::class, 'store'])->name('payees.store');
            Route::get('/payees/{payee}/edit', [CafeteriaPayeeController::class, 'edit'])->name('payees.edit');
            Route::patch('/payees/{payee}', [CafeteriaPayeeController::class, 'update'])->name('payees.update');
        });

        Route::middleware('can:cafeteria_networks.view')->group(function (): void {
            Route::get('/networks', [CafeteriaNetworkController::class, 'index'])->name('networks.index');
        });
        Route::middleware('can:cafeteria_networks.manage')->group(function (): void {
            Route::get('/networks/create', [CafeteriaNetworkController::class, 'create'])->name('networks.create');
            Route::post('/networks', [CafeteriaNetworkController::class, 'store'])->name('networks.store');
            Route::get('/networks/{network}/edit', [CafeteriaNetworkController::class, 'edit'])->name('networks.edit');
            Route::patch('/networks/{network}', [CafeteriaNetworkController::class, 'update'])->name('networks.update');
        });
        Route::get('/networks/{network}', [CafeteriaNetworkController::class, 'show'])->middleware('can:cafeteria_networks.view')->name('networks.show');

        Route::get('/organization-access', [CafeteriaAccessController::class, 'index'])->middleware('can:cafeteria_access.view')->name('access.index');
        Route::middleware('can:cafeteria_access.manage')->group(function (): void {
            Route::get('/organization-access/create', [CafeteriaAccessController::class, 'create'])->name('access.create');
            Route::post('/organization-access', [CafeteriaAccessController::class, 'store'])->name('access.store');
            Route::get('/organization-access/{access}/edit', [CafeteriaAccessController::class, 'edit'])->name('access.edit');
            Route::patch('/organization-access/{access}', [CafeteriaAccessController::class, 'update'])->name('access.update');
            Route::post('/organization-access/{access}/end', [CafeteriaAccessController::class, 'end'])->name('access.end');
        });
        Route::post('/organization-access/{access}/approve', [CafeteriaAccessController::class, 'approve'])->middleware('can:cafeteria_access.approve')->name('access.approve');

        Route::get('/service-assignments', [CafeteriaServiceAssignmentController::class, 'index'])->middleware('can:cafeteria_assignments.view')->name('assignments.index');
        Route::get('/service-assignments/create', [CafeteriaServiceAssignmentController::class, 'create'])->middleware('can:cafeteria_assignments.create')->name('assignments.create');
        Route::post('/service-assignments', [CafeteriaServiceAssignmentController::class, 'store'])->middleware('can:cafeteria_assignments.create')->name('assignments.store');
        Route::get('/service-assignments/{assignment}/edit', [CafeteriaServiceAssignmentController::class, 'edit'])->middleware('can:cafeteria_assignments.update')->name('assignments.edit');
        Route::patch('/service-assignments/{assignment}', [CafeteriaServiceAssignmentController::class, 'update'])->middleware('can:cafeteria_assignments.update')->name('assignments.update');
        Route::post('/service-assignments/{assignment}/approve', [CafeteriaServiceAssignmentController::class, 'approve'])->middleware('can:cafeteria_assignments.approve')->name('assignments.approve');
        Route::post('/service-assignments/{assignment}/end', [CafeteriaServiceAssignmentController::class, 'end'])->middleware('can:cafeteria_assignments.end')->name('assignments.end');

        Route::get('/service-policies', [CafeteriaServicePolicyController::class, 'index'])->middleware('can:cafeteria_policies.view')->name('policies.index');
        Route::get('/service-policies/create', [CafeteriaServicePolicyController::class, 'create'])->middleware('can:cafeteria_policies.create')->name('policies.create');
        Route::post('/service-policies', [CafeteriaServicePolicyController::class, 'store'])->middleware('can:cafeteria_policies.create')->name('policies.store');
        Route::get('/service-policies/{policy}', [CafeteriaServicePolicyController::class, 'show'])->middleware('can:cafeteria_policies.view')->name('policies.show');
        Route::get('/service-policies/{policy}/edit', [CafeteriaServicePolicyController::class, 'edit'])->middleware('can:cafeteria_policies.update_draft')->name('policies.edit');
        Route::patch('/service-policies/{policy}', [CafeteriaServicePolicyController::class, 'update'])->middleware('can:cafeteria_policies.update_draft')->name('policies.update');
        Route::post('/service-policies/{policy}/submit', [CafeteriaServicePolicyController::class, 'submit'])->middleware('can:cafeteria_policies.submit')->name('policies.submit');
        Route::post('/service-policies/{policy}/return', [CafeteriaServicePolicyController::class, 'returnToDraft'])->middleware('can:cafeteria_policies.review')->name('policies.return');
        Route::post('/service-policies/{policy}/approve', [CafeteriaServicePolicyController::class, 'approve'])->middleware('can:cafeteria_policies.approve')->name('policies.approve');
        Route::post('/service-policies/{policy}/activate', [CafeteriaServicePolicyController::class, 'activate'])->middleware('can:cafeteria_policies.activate')->name('policies.activate');
        Route::post('/service-policies/{policy}/end', [CafeteriaServicePolicyController::class, 'end'])->middleware('can:cafeteria_policies.end')->name('policies.end');
        Route::post('/service-policies/{policy}/cancel', [CafeteriaServicePolicyController::class, 'cancel'])->middleware('can:cafeteria_policies.end')->name('policies.cancel');
        Route::post('/service-policies/{policy}/new-version', [CafeteriaServicePolicyController::class, 'newVersion'])->middleware('can:cafeteria_policies.create')->name('policies.new-version');

        Route::get('/settlements', [CafeteriaSettlementController::class, 'index'])->middleware('can:cafeteria_settlements.view')->name('settlements.index');
        Route::middleware('can:cafeteria_settlements.manage')->group(function (): void {
            Route::get('/settlements/create', [CafeteriaSettlementController::class, 'create'])->name('settlements.create');
            Route::post('/settlements', [CafeteriaSettlementController::class, 'store'])->name('settlements.store');
            Route::post('/settlements/{settlement}/finalize', [CafeteriaSettlementController::class, 'finalize'])->name('settlements.finalize');
            Route::post('/settlements/{settlement}/cancel', [CafeteriaSettlementController::class, 'cancel'])->name('settlements.cancel');
        });
        Route::get('/settlements/{settlement}', [CafeteriaSettlementController::class, 'show'])->middleware('can:cafeteria_settlements.view')->name('settlements.show');

        Route::get('/analytics', [CafeteriaAnalyticsController::class, 'index'])->middleware('can:cafeteria_reports.view')->name('analytics.index');
        Route::get('/analytics/export', [CafeteriaAnalyticsController::class, 'export'])->middleware(['can:cafeteria_transactions.export', 'throttle:10,1'])->name('analytics.export');

        // Employee Cafeteria Exclusions
        Route::get('/employee-exclusions', [EmployeeCafeteriaExclusionController::class, 'index'])->name('employee-exclusions.index');
        Route::get('/employee-exclusions/create', [EmployeeCafeteriaExclusionController::class, 'create'])->name('employee-exclusions.create');
        Route::post('/employee-exclusions', [EmployeeCafeteriaExclusionController::class, 'store'])->name('employee-exclusions.store');
        Route::get('/employee-exclusions/{employeeCafeteriaExclusion}', [EmployeeCafeteriaExclusionController::class, 'show'])->name('employee-exclusions.show');
        Route::get('/employee-exclusions/{employeeCafeteriaExclusion}/edit', [EmployeeCafeteriaExclusionController::class, 'edit'])->name('employee-exclusions.edit');
        Route::patch('/employee-exclusions/{employeeCafeteriaExclusion}', [EmployeeCafeteriaExclusionController::class, 'update'])->name('employee-exclusions.update');
        Route::post('/employee-exclusions/{employeeCafeteriaExclusion}/end', [EmployeeCafeteriaExclusionController::class, 'end'])->name('employee-exclusions.end');
        Route::delete('/employee-exclusions/{employeeCafeteriaExclusion}', [EmployeeCafeteriaExclusionController::class, 'archive'])->name('employee-exclusions.archive');
    });
});

// ── Client service feedback administration ─────────────────────────────────────
Route::middleware(['auth', 'verified', 'mfa', 'force.password', 'admin.access'])->group(function (): void {
    /*
     * Client Service Feedback — administrative review.
     *
     * Mounted under /feedback-admin, NOT under /service-feedback. The public
     * QR route is `/service-feedback/{token}` and matches any single segment,
     * so an admin route sharing that prefix would either be shadowed by the
     * public page or, if ordered first, swallow real QR scans. A separate
     * prefix keeps the two URL spaces from ever overlapping.
     */
    /*
     * Feedback services per position.
     *
     * Unrelated to /service-types, which manages entitlements. These rows are
     * the services each POSITION delivers to clients, and they drive the
     * public feedback dropdown.
     */
    Route::get('/position-services', [PositionServiceController::class, 'index'])->name('position-services.index');
    Route::get('/position-services/create', [PositionServiceController::class, 'create'])->name('position-services.create');
    Route::get('/position-services/positions', [PositionServiceController::class, 'positionsForOrganization'])->name('position-services.positions');
    Route::post('/position-services', [PositionServiceController::class, 'store'])->name('position-services.store');
    Route::get('/position-services/{positionService}/edit', [PositionServiceController::class, 'edit'])->name('position-services.edit');
    Route::patch('/position-services/{positionService}', [PositionServiceController::class, 'update'])->name('position-services.update');
    Route::delete('/position-services/{positionService}', [PositionServiceController::class, 'destroy'])->name('position-services.destroy');

    /*
     * Work standards: Sub-Service → Main Task → Task Standard (BPR plan)
     * under a position service. Measures daily work in the Employee Daily
     * Plan & Work Execution Register. Scoped through the owning service.
     */
    Route::get('/position-services/{positionService}/structure', [WorkStructureController::class, 'show'])->name('work-structure.show');
    Route::post('/position-services/{positionService}/sub-services', [WorkStructureController::class, 'storeSubService'])->name('work-structure.sub-services.store');
    Route::patch('/work-structure/sub-services/{subService}', [WorkStructureController::class, 'updateSubService'])->whereUuid('subService')->name('work-structure.sub-services.update');
    Route::delete('/work-structure/sub-services/{subService}', [WorkStructureController::class, 'destroySubService'])->whereUuid('subService')->name('work-structure.sub-services.destroy');
    Route::post('/work-structure/sub-services/{subService}/tasks', [WorkStructureController::class, 'storeTask'])->whereUuid('subService')->name('work-structure.tasks.store');
    Route::patch('/work-structure/tasks/{task}', [WorkStructureController::class, 'updateTask'])->whereUuid('task')->name('work-structure.tasks.update');
    Route::delete('/work-structure/tasks/{task}', [WorkStructureController::class, 'destroyTask'])->whereUuid('task')->name('work-structure.tasks.destroy');
    Route::post('/work-structure/tasks/{task}/standards', [WorkStructureController::class, 'storeStandard'])->whereUuid('task')->name('work-structure.standards.store');
    Route::patch('/work-structure/standards/{standard}', [WorkStructureController::class, 'updateStandard'])->whereUuid('standard')->name('work-structure.standards.update');
    Route::delete('/work-structure/standards/{standard}', [WorkStructureController::class, 'destroyStandard'])->whereUuid('standard')->name('work-structure.standards.destroy');
    Route::post('/work-structure/standards/{standard}/approve', [WorkStructureController::class, 'approveStandard'])->whereUuid('standard')->name('work-structure.standards.approve');
    Route::post('/work-structure/standards/{standard}/retire', [WorkStructureController::class, 'retireStandard'])->whereUuid('standard')->name('work-structure.standards.retire');

    /*
     * Executive Situation Room (docs/situation-room-architecture.md). One room:
     * the category launcher and its categories (SituationRoomController), the
     * Community Voice institution view with its targeted-employee pages and
     * queued exports (CommunityVoiceRoomController), one wall, one Action
     * Register (SituationRoomActionController). Routes gate the grant; every
     * controller resolves the organization scope (403 outside it) before
     * counting. Literal paths come before the {category} wildcard.
     */
    Route::prefix('situation-room')->name('situation-room.')->group(function (): void {
        Route::get('/', [SituationRoomController::class, 'index'])->middleware('can:situation_room.view')->name('index');
        Route::get('/wall', [SituationRoomController::class, 'wall'])->middleware(['can:situation_room.view', 'can:situation_room.wall_mode'])->name('wall');
        Route::get('/reports', [SituationReportController::class, 'index'])->middleware(['can:situation_room.view', 'can:situation_room.export'])->name('reports');
        Route::get('/reports/export', [SituationReportController::class, 'export'])->middleware(['can:situation_room.view', 'throttle:20,1'])->name('reports.export');

        Route::get('/community-voice', [CommunityVoiceRoomController::class, 'index'])->name('community-voice');
        Route::get('/community-voice/organizations/{organization}', [CommunityVoiceRoomController::class, 'organization'])->whereUuid('organization')->name('organization');
        Route::post('/refresh', [CommunityVoiceRoomController::class, 'refresh'])->middleware('throttle:30,1')->name('refresh');
        Route::get('/organization-options', [CommunityVoiceRoomController::class, 'organizationOptions'])->middleware('throttle:120,1')->name('organization-options');
        Route::get('/targeted-employees', [CommunityVoiceRoomController::class, 'targetedEmployees'])->name('employees');
        Route::get('/targeted-employees/{employee}', [CommunityVoiceRoomController::class, 'targetedEmployee'])->whereUuid('employee')->name('employee');
        Route::post('/exports', [CommunityVoiceRoomController::class, 'export'])->middleware('throttle:10,1')->name('exports.store');
        Route::get('/exports/{export}', [CommunityVoiceRoomController::class, 'download'])->whereUuid('export')->name('exports.download');

        Route::get('/actions', [SituationRoomActionController::class, 'index'])->name('actions.index');
        Route::get('/actions/owners', [SituationRoomActionController::class, 'owners'])->middleware('throttle:120,1')->name('actions.owners');
        Route::post('/actions', [SituationRoomActionController::class, 'store'])->name('actions.store');
        Route::patch('/actions/{action}', [SituationRoomActionController::class, 'update'])->whereUuid('action')->name('actions.update');

        Route::get('/data-quality/{check}', [SituationRoomController::class, 'dataQuality'])->middleware('can:situation_room.view')
            ->whereIn('check', DataQualityAnalytics::CHECKS)->name('data-quality');

        Route::get('/area/{section}', [SituationRoomController::class, 'area'])->middleware('can:situation_room.view')
            ->whereIn('section', SituationCategory::AREAS)->name('area');

        Route::get('/{category}', [SituationRoomController::class, 'category'])->middleware('can:situation_room.view')
            ->whereIn('category', array_column(SituationCategory::cases(), 'value'))->name('category');
    });

    Route::get('/feedback-admin/organization-qr', [OrganizationFeedbackQrController::class, 'index'])->name('service-feedback.organization-qr.index');
    // Each module's own settings page; nothing is shared between them.
    foreach (['feedback' => ['feedback-admin', 'service-feedback'], 'suggestion' => ['tip-off-admin', 'tip-offs'], 'complaint' => ['complaint-admin', 'public-complaints']] as $settingsType => [$settingsPrefix, $settingsName]) {
        Route::get("/{$settingsPrefix}/settings", [PublicFeedbackSettingsController::class, 'index'])->defaults('submission_type', $settingsType)->name("{$settingsName}.settings.index");
        Route::put("/{$settingsPrefix}/settings", [PublicFeedbackSettingsController::class, 'update'])->defaults('submission_type', $settingsType)->name("{$settingsName}.settings.update");
    }
    // The organization feedback questionnaire: versions, the one draft, publish and withdraw (city-level).
    Route::get('/feedback-admin/questionnaire', [PublicFeedbackQuestionnaireController::class, 'index'])->name('service-feedback.questionnaire.index');
    Route::post('/feedback-admin/questionnaire', [PublicFeedbackQuestionnaireController::class, 'store'])->name('service-feedback.questionnaire.store');
    Route::get('/feedback-admin/questionnaire/{questionSet}', [PublicFeedbackQuestionnaireController::class, 'edit'])->whereUuid('questionSet')->name('service-feedback.questionnaire.edit');
    Route::put('/feedback-admin/questionnaire/{questionSet}', [PublicFeedbackQuestionnaireController::class, 'update'])->whereUuid('questionSet')->name('service-feedback.questionnaire.update');
    Route::post('/feedback-admin/questionnaire/{questionSet}/publish', [PublicFeedbackQuestionnaireController::class, 'publish'])->whereUuid('questionSet')->name('service-feedback.questionnaire.publish');
    Route::post('/feedback-admin/questionnaire/{questionSet}/retire', [PublicFeedbackQuestionnaireController::class, 'retire'])->whereUuid('questionSet')->name('service-feedback.questionnaire.retire');
    Route::delete('/feedback-admin/questionnaire/{questionSet}', [PublicFeedbackQuestionnaireController::class, 'destroy'])->whereUuid('questionSet')->name('service-feedback.questionnaire.destroy');
    // ADR 0034: the work units that handle public Tip-offs and complaints, their members and signatures.
    // Each module's own admin pages (owner rule 2026-11-08): reports for service feedback stay
    // under /feedback-admin; Tip-offs and complaints have /tip-off-admin and /complaint-admin for
    // their routing rules and reports. The type comes from the address, never a shared page.
    foreach (['feedback' => ['feedback-admin', 'service-feedback'], 'suggestion' => ['tip-off-admin', 'tip-offs'], 'complaint' => ['complaint-admin', 'public-complaints']] as $submissionType => [$prefix, $name]) {
        $reports = $submissionType === 'feedback' ? 'submission-reports' : 'reports';
        Route::prefix($prefix.'/'.$reports)->name($name.'.'.$reports.'.')->controller(PublicFeedbackReportController::class)
            ->group(function () use ($submissionType): void {
                Route::get('/', 'index')->defaults('submission_type', $submissionType)->name('index');
                Route::post('/export', 'export')->defaults('submission_type', $submissionType)->name('export');
                Route::get('/exports/{export}', 'download')->defaults('submission_type', $submissionType)->whereUuid('export')->name('download');
            });
        if ($submissionType === 'feedback') {
            continue; // Rating feedback is reviewed, not routed: no routing rules.
        }
        Route::prefix($prefix.'/routing-rules')->name($name.'.routing-rules.')->controller(PublicFeedbackRoutingRuleController::class)
            ->group(function () use ($submissionType): void {
                Route::get('/', 'index')->defaults('submission_type', $submissionType)->name('index');
                Route::get('/handlers', 'handlers')->defaults('submission_type', $submissionType)->name('handlers');
                Route::get('/create', 'create')->defaults('submission_type', $submissionType)->name('create');
                Route::get('/{rule}/edit', 'edit')->defaults('submission_type', $submissionType)->whereUuid('rule')->name('edit');
                Route::post('/', 'store')->defaults('submission_type', $submissionType)->name('store');
                Route::put('/{rule}', 'update')->defaults('submission_type', $submissionType)->whereUuid('rule')->name('update');
                Route::delete('/{rule}', 'destroy')->defaults('submission_type', $submissionType)->whereUuid('rule')->name('destroy');
            });
    }
    // The overview across every type, beside the all-types list (not any one module's page).
    // The shared addresses used before each module had its own.
    Route::get('/feedback-admin/routing-rules', fn (Request $request) => redirect($request->query('submission_type') === 'complaint' ? '/complaint-admin/routing-rules' : '/tip-off-admin/routing-rules'));
    // ADR 0034: each module's own unit page and its members — /feedback-admin/units (service
    // feedback), /tip-off-admin/units (Tip-offs), /complaint-admin/units (complaints). Never one shared page.
    foreach (['feedback' => 'feedback-admin', 'suggestion' => 'tip-off-admin', 'complaint' => 'complaint-admin'] as $caseType => $prefix) {
        Route::prefix($prefix.'/units')->name(PublicCaseHandlingUnit::ROUTES[$caseType].'.')->controller(PublicCaseHandlingUnitController::class)
            ->group(function () use ($caseType): void {
                Route::get('/', 'index')->defaults('case_type', $caseType)->name('index');
                Route::get('/unit-options', 'unitOptions')->defaults('case_type', $caseType)->name('unit-options');
                Route::post('/', 'store')->defaults('case_type', $caseType)->name('store');
                Route::patch('/{unit}', 'update')->defaults('case_type', $caseType)->whereUuid('unit')->name('update');
                Route::get('/{unit}/staff', 'staff')->defaults('case_type', $caseType)->whereUuid('unit')->name('staff');
                Route::post('/{unit}/members', 'addMember')->defaults('case_type', $caseType)->whereUuid('unit')->name('members.store');
                Route::post('/{unit}/members/{member}', 'updateMember')->defaults('case_type', $caseType)->whereUuid(['unit', 'member'])->name('members.update');
                Route::post('/{unit}/members/{member}/end', 'endMember')->defaults('case_type', $caseType)->whereUuid(['unit', 'member'])->name('members.end');
                Route::get('/{unit}/members/{member}/signature', 'signature')->defaults('case_type', $caseType)->whereUuid(['unit', 'member'])->name('members.signature');
            });
    }
    // ADR 0042: like the employee grievance setup, complaints have three pages — the committees
    // (/complaint-admin/units), the complaint teams and the complaint directorate. Their saving,
    // members and signatures go through the public-complaints.units.* routes above.
    Route::get('/complaint-admin/teams', [PublicCaseHandlingUnitController::class, 'index'])->defaults('case_type', 'complaint')->defaults('kind', 'team')->name('public-complaints.teams.index');
    Route::get('/complaint-admin/directorate', [PublicCaseHandlingUnitController::class, 'index'])->defaults('case_type', 'complaint')->defaults('kind', 'directorate')->name('public-complaints.directorate.index');
    // Addresses used briefly before each module had its own.
    Route::redirect('/feedback-admin/handling-units', '/tip-off-admin/units');
    Route::redirect('/feedback-admin/tip-off-units', '/tip-off-admin/units');
    Route::redirect('/feedback-admin/complaint-units', '/complaint-admin/units');
    Route::get('/feedback-admin/dashboard', [ServiceFeedbackController::class, 'dashboard'])->name('service-feedback.admin.dashboard');
    Route::get('/feedback-admin/reports', [ServiceFeedbackController::class, 'reports'])->name('service-feedback.admin.reports');
    Route::get('/feedback-admin/export', [ServiceFeedbackController::class, 'export'])->name('service-feedback.admin.export');
    Route::get('/feedback-admin', [ServiceFeedbackController::class, 'index'])->name('service-feedback.admin.index');
    Route::get('/feedback-admin/{serviceFeedback}', [ServiceFeedbackController::class, 'show'])->name('service-feedback.admin.show');
    Route::post('/feedback-admin/{serviceFeedback}/review', [ServiceFeedbackController::class, 'review'])->name('service-feedback.admin.review');
    Route::post('/feedback-admin/{serviceFeedback}/hide', [ServiceFeedbackController::class, 'hide'])->name('service-feedback.admin.hide');
    Route::delete('/feedback-admin/{serviceFeedback}', [ServiceFeedbackController::class, 'destroy'])->name('service-feedback.admin.destroy');

    // Every public submission the user may read, and the queue of routed ones with no handler yet.
    // Owner rule 2026-11-08: Tip-offs and complaints are separate modules with nothing shared. Each has
    // its own dashboard, case list, unrouted queue and case pages under its own prefix and route names
    // (tip-offs.* under /tip-off-admin, public-complaints.* under /complaint-admin); the controllers
    // take the module from the route default, never from the address.
    foreach (['suggestion' => ['tip-off-admin', 'tip-offs', TipOffDashboardController::class, 'suggestions'], 'complaint' => ['complaint-admin', 'public-complaints', ComplaintDashboardController::class, 'complaints']] as $caseType => [$casePrefix, $caseName, $caseDashboard, $caseList]) {
        Route::prefix($casePrefix)->name($caseName.'.')->group(function () use ($caseType, $caseDashboard, $caseList): void {
            Route::get('/dashboard', $caseDashboard)->name('dashboard');
            Route::get('/cases', [ServiceSubmissionController::class, $caseList])->name('cases.index');
            Route::get('/unrouted', [PublicSubmissionListController::class, 'unrouted'])->defaults('submission_type', $caseType)->name('unrouted');
            Route::prefix('/cases/{submission}')->whereUuid('submission')->name('cases.')->group(function () use ($caseType): void {
                Route::get('/', [ServiceSubmissionController::class, 'show'])->defaults('type', $caseType)->name('show');
                Route::post('/transition', [ServiceSubmissionController::class, 'transition'])->defaults('type', $caseType)->name('transition');
                Route::post('/assign', [ServiceSubmissionController::class, 'assign'])->defaults('type', $caseType)->name('assign');
                Route::post('/escalate', [ServiceSubmissionController::class, 'escalate'])->defaults('type', $caseType)->name('escalate');
                Route::post('/subjects', [PublicFeedbackSubjectController::class, 'store'])->defaults('type', $caseType)->name('subjects.store');
                Route::delete('/subjects/{subject}', [PublicFeedbackSubjectController::class, 'destroy'])->defaults('type', $caseType)->whereUuid('subject')->name('subjects.destroy');
                Route::post('/referrals', [PublicFeedbackReferralController::class, 'store'])->defaults('type', $caseType)->name('referrals.store');
                Route::patch('/referrals/{referral}', [PublicFeedbackReferralController::class, 'update'])->defaults('type', $caseType)->whereUuid('referral')->name('referrals.update');
                Route::get('/attachments/{attachment}', [ServiceSubmissionController::class, 'download'])->defaults('type', $caseType)->whereUuid('attachment')->name('attachments.download');
            });
        });
    }
    // Old shared addresses (bookmarks, links in earlier notifications) lead to the module's own page.
    $caseModule = fn (?string $type): string => $type === 'suggestion' ? 'tip-offs' : 'public-complaints';
    Route::get('/service-suggestions', fn (Request $request) => redirect()->route('tip-offs.cases.index', $request->query()));
    Route::get('/service-complaints', fn (Request $request) => redirect()->route('public-complaints.cases.index', $request->query()));
    Route::get('/service-suggestions/dashboard', fn () => redirect()->route('tip-offs.dashboard'));
    Route::get('/service-complaints/dashboard', fn () => redirect()->route('public-complaints.dashboard'));
    Route::get('/service-submissions/unrouted', fn (Request $request) => redirect()->route($caseModule($request->query('submission_type')).'.unrouted'));
    Route::get('/service-submissions/{type}/{submission}', fn (string $type, string $submission) => redirect()->route($caseModule($type).'.cases.show', $submission))
        ->where('type', 'suggestion|complaint')->whereUuid('submission');
    Route::get('/service-submissions/{type}/{submission}/attachments/{attachment}', fn (string $type, string $submission, string $attachment) => redirect()->route($caseModule($type).'.cases.attachments.download', [$submission, $attachment]))
        ->where('type', 'suggestion|complaint')->whereUuid(['submission', 'attachment']);

    // Per-employee feedback QR management.
    Route::get('/employees/{employee}/feedback-qr', [EmployeeFeedbackQrController::class, 'show'])->name('employees.feedback-qr.show');
    Route::post('/employees/{employee}/feedback-qr', [EmployeeFeedbackQrController::class, 'generate'])->name('employees.feedback-qr.generate');
    Route::post('/employees/{employee}/feedback-qr/regenerate', [EmployeeFeedbackQrController::class, 'regenerate'])->name('employees.feedback-qr.regenerate');
    Route::post('/employees/{employee}/feedback-qr/revoke', [EmployeeFeedbackQrController::class, 'revoke'])->name('employees.feedback-qr.revoke');
    Route::get('/employees/{employee}/feedback-qr/png', [EmployeeFeedbackQrController::class, 'exportPng'])->name('employees.feedback-qr.png');
    Route::get('/employees/{employee}/feedback-qr/pdf', [EmployeeFeedbackQrController::class, 'exportPdf'])->name('employees.feedback-qr.pdf');

    // Organization public feedback QR (docs/public-feedback.md). Opening the
    // page never mints a code; enable, disable, rotate and revoke are explicit.
    Route::get('/organizations/{organization}/feedback-qr', [OrganizationFeedbackQrController::class, 'show'])->name('organizations.feedback-qr.show');
    Route::post('/organizations/{organization}/feedback-qr', [OrganizationFeedbackQrController::class, 'generate'])->name('organizations.feedback-qr.generate');
    Route::post('/organizations/{organization}/feedback-qr/disable', [OrganizationFeedbackQrController::class, 'disable'])->name('organizations.feedback-qr.disable');
    Route::post('/organizations/{organization}/feedback-qr/enable', [OrganizationFeedbackQrController::class, 'enable'])->name('organizations.feedback-qr.enable');
    Route::post('/organizations/{organization}/feedback-qr/rotate', [OrganizationFeedbackQrController::class, 'rotate'])->name('organizations.feedback-qr.rotate');
    Route::post('/organizations/{organization}/feedback-qr/revoke', [OrganizationFeedbackQrController::class, 'revoke'])->name('organizations.feedback-qr.revoke');
    Route::get('/organizations/{organization}/feedback-qr/png', [OrganizationFeedbackQrController::class, 'exportPng'])->name('organizations.feedback-qr.png');
    Route::get('/organizations/{organization}/feedback-qr/pdf', [OrganizationFeedbackQrController::class, 'exportPdf'])->name('organizations.feedback-qr.pdf');

    // Grievance Management routes live in routes/grievances.php.
});

Route::middleware(['auth', 'force.password', 'admin.access'])->group(function () {
    // Top-bar role switcher: work in one of the account's own roles at a time.
    Route::post('/active-role', ActiveRoleController::class)->middleware('throttle:30,1')->name('active-role.switch');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    // Devices tab: end one of the account's own sessions, or all but this one.
    Route::delete('/profile/devices', [ProfileDeviceController::class, 'destroyOthers'])->middleware('throttle:10,1')->name('profile.devices.destroy-others');
    Route::delete('/profile/devices/{session}', [ProfileDeviceController::class, 'destroy'])->middleware('throttle:10,1')->name('profile.devices.destroy');
    // Telegram notices (ADR 0060): the account's own link, never another person's.
    Route::post('/profile/telegram/link', [TelegramLinkController::class, 'start'])->middleware('throttle:6,1')->name('profile.telegram.link');
    Route::patch('/profile/telegram', [TelegramLinkController::class, 'update'])->middleware('throttle:20,1')->name('profile.telegram.update');
    Route::delete('/profile/telegram', [TelegramLinkController::class, 'destroy'])->middleware('throttle:10,1')->name('profile.telegram.destroy');
});

// Typography check sheet for the PDF renderer (docs/ui-typography.md).
// Never registered in production; a cached production route table omits it.
if (! app()->isProduction()) {
    Route::middleware(['auth'])
        ->get('/dev/typography-test', TypographyTestController::class)
        ->name('dev.typography-test');
}

// Employee Performance Management (EPMS).
require __DIR__.'/performance.php';

// Communication & Collaboration: chat, channels, official announcements.
require __DIR__.'/communication.php';

// Assessment Management: forms, assessments, oversight & compliance.
require __DIR__.'/assessments.php';

require __DIR__.'/grievances.php';

// Employee Discipline — Regulation 201/2018, separate from grievances and public complaints.
require __DIR__.'/discipline.php';

// Field Work Management (docs/field-work-management.md).
require __DIR__.'/field-work.php';

// Service Delivery Monitoring & Support (docs/service-monitoring.md).
require __DIR__.'/service-monitoring.php';

// Letters: the registry, templates and numbering of official correspondence (ADR 0037, docs/letters.md).
require __DIR__.'/letters.php';

// Organization Design & Workforce Planning (docs/organization-design-workforce-planning-plan.md).
require __DIR__.'/organization-design.php';

require __DIR__.'/intelligence.php';
require __DIR__.'/assistant.php';
require __DIR__.'/support.php';
require __DIR__.'/public-assistant.php';

// The court (administrative tribunal) module, brought in from court-ms (ADR 0020).
require __DIR__.'/court.php';

// Cross-cutting platform endpoints (scoped lookups).
require __DIR__.'/platform.php';

require __DIR__.'/auth.php';
