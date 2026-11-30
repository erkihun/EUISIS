<?php

declare(strict_types=1);

namespace App\Providers;

use App\Backbone\Adapters\ApplicationAuditTrail;
use App\Backbone\Adapters\BackboneCredentialVerification;
use App\Backbone\Adapters\CalendarWorkingDays;
use App\Backbone\Adapters\CardBasedServiceEligibility;
use App\Backbone\Adapters\ClosurePathOrganizationHierarchy;
use App\Backbone\Adapters\DatabaseUserNotifier;
use App\Backbone\Adapters\EloquentAccessScopeReader;
use App\Backbone\Adapters\EloquentAssignmentContextReader;
use App\Backbone\Adapters\EloquentEmployeeDirectory;
use App\Backbone\Adapters\EloquentOrganizationDirectory;
use App\Backbone\Adapters\EloquentOrganizationLookup;
use App\Backbone\Adapters\EloquentPositionDirectory;
use App\Backbone\Adapters\EloquentUnitDirectory;
use App\Backbone\Adapters\IdCardCredentialLookup;
use App\Backbone\Adapters\IdCardCredentialStatus;
use App\Backbone\Adapters\NoEmployeeFeedbackLinks;
use App\Backbone\Adapters\NoProviderCodeLookup;
use App\Backbone\Adapters\ResolverEmployeeWorkWeek;
use App\Backbone\Contracts\AccessScopeReader;
use App\Backbone\Contracts\AssignmentContextReader;
use App\Backbone\Contracts\AuditTrail;
use App\Backbone\Contracts\CardCredentialStatus;
use App\Backbone\Contracts\CredentialLookup;
use App\Backbone\Contracts\CredentialVerification;
use App\Backbone\Contracts\EmployeeDirectory;
use App\Backbone\Contracts\EmployeeFeedbackLinks;
use App\Backbone\Contracts\EmployeeWorkWeek;
use App\Backbone\Contracts\OrganizationDirectory;
use App\Backbone\Contracts\OrganizationHierarchy;
use App\Backbone\Contracts\OrganizationLookup;
use App\Backbone\Contracts\PositionDirectory;
use App\Backbone\Contracts\ProviderCodeLookup;
use App\Backbone\Contracts\ReportingLines;
use App\Backbone\Contracts\ServiceEligibility;
use App\Backbone\Contracts\UnitDirectory;
use App\Backbone\Contracts\UserNotifier;
use App\Backbone\Contracts\WorkingDays;
use App\Backbone\Observers\BackboneDomainEventObserver;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Services\Calendar\WorkWeekResolver;
use App\Services\ReportingLines\ReportingGraphRepository;
use App\Services\ReportingLines\ReportingLineResolver;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the master identity and organization backbone contracts
 * (docs/architecture/master-backbone.md). Service modules depend on these
 * interfaces; the adapters can later be swapped for API clients if the
 * backbone is ever deployed on its own.
 */
class BackboneServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        EmployeeDirectory::class => EloquentEmployeeDirectory::class,
        AssignmentContextReader::class => EloquentAssignmentContextReader::class,
        OrganizationHierarchy::class => ClosurePathOrganizationHierarchy::class,
        CardCredentialStatus::class => IdCardCredentialStatus::class,
        ServiceEligibility::class => CardBasedServiceEligibility::class,
        CredentialLookup::class => IdCardCredentialLookup::class,
        // Core read contracts (Core foundation Stage 1).
        OrganizationDirectory::class => EloquentOrganizationDirectory::class,
        UnitDirectory::class => EloquentUnitDirectory::class,
        PositionDirectory::class => EloquentPositionDirectory::class,
        CredentialVerification::class => BackboneCredentialVerification::class,
        // Ports that service modules fill (ServiceModuleServiceProvider); without them, no-ops.
        EmployeeFeedbackLinks::class => NoEmployeeFeedbackLinks::class,
        ProviderCodeLookup::class => NoProviderCodeLookup::class,
        // Who supervises whom (ADR 0025). The graph repository keeps one graph per organization and date for the request.
        ReportingLines::class => ReportingLineResolver::class,
        ReportingGraphRepository::class => ReportingGraphRepository::class,
        // Narrow facades for modules that hold references only (no Core model): scope and users by id,
        // organizations in batches, the working calendar, the audit log and notifications.
        AccessScopeReader::class => EloquentAccessScopeReader::class,
        OrganizationLookup::class => EloquentOrganizationLookup::class,
        WorkingDays::class => CalendarWorkingDays::class,
        AuditTrail::class => ApplicationAuditTrail::class,
        UserNotifier::class => DatabaseUserNotifier::class,
    ];

    public function register(): void
    {
        // Work weeks (ADR 0046). Scoped, not singletons: the resolver caches
        // schedules and assignments, which must not outlive a request or job.
        $this->app->scoped(WorkWeekResolver::class);
        $this->app->scoped(EmployeeWorkWeek::class, ResolverEmployeeWorkWeek::class);
    }

    public function boot(): void
    {
        // Backbone domain events (AssignmentChanged, EmployeeChanged); service modules listen.
        EmployeeAssignment::created(fn (EmployeeAssignment $assignment) => app(BackboneDomainEventObserver::class)->assignmentCreated($assignment));
        EmployeeAssignment::updated(fn (EmployeeAssignment $assignment) => app(BackboneDomainEventObserver::class)->assignmentUpdated($assignment));
        EmployeeAssignment::deleted(fn (EmployeeAssignment $assignment) => app(BackboneDomainEventObserver::class)->assignmentDeleted($assignment));
        Employee::created(fn (Employee $employee) => app(BackboneDomainEventObserver::class)->employeeCreated($employee));
        Employee::updated(fn (Employee $employee) => app(BackboneDomainEventObserver::class)->employeeUpdated($employee));
    }
}
