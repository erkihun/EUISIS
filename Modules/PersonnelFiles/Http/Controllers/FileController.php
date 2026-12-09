<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\PersonnelFiles\Application\Services\PersonnelFileAccess;
use Modules\PersonnelFiles\Application\Services\PersonnelFilePresenter;
use Modules\PersonnelFiles\Application\Services\PersonnelFileService;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileStatus;
use Modules\PersonnelFiles\Domain\Models\PersonnelFile;

/**
 * Employee management > Personnel files: the list of files with what needs
 * doing, one file's page, opening files and the file's shelf details.
 */
class FileController extends Controller
{
    public function __construct(
        private readonly PersonnelFileAccess $access,
        private readonly PersonnelFilePresenter $presenter,
        private readonly PersonnelFileService $files,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('personnel_files.view') || $this->access->seesAll($user), 403);

        $search = is_string($request->query('search')) ? trim((string) $request->query('search')) : '';
        $status = in_array($request->query('status'), [PersonnelFileStatus::ACTIVE, PersonnelFileStatus::CLOSED], true) ? (string) $request->query('status') : '';
        $duty = in_array($request->query('duty'), PersonnelFilePresenter::DUTIES, true) ? (string) $request->query('duty') : '';
        $organization = is_string($request->query('organization')) && preg_match('/^[0-9a-f-]{36}$/i', (string) $request->query('organization')) ? (string) $request->query('organization') : '';

        $visible = fn (): Builder => $this->access->constrainFiles(PersonnelFile::query(), $user);

        $files = $visible()
            ->with(['custodian:id,name_en,name_am', 'employee:id,employee_number,status,current_assignment_id', 'employee.currentAssignment:id,organization_id',
                'employee.currentAssignment.organization:id,name_en,name_am', 'openMovements.toOrganization:id,name_en,name_am'])
            ->withCount(['documents as documents_count' => fn (Builder $q) => $q->current()])
            ->when($status !== '', fn (Builder $q) => $q->where('personnel_files.status', $status))
            ->when($organization !== '', fn (Builder $q) => $q->where('personnel_files.custodian_organization_id', $organization))
            ->when($duty !== '', fn (Builder $q) => $this->presenter->applyDuty($q, $duty))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('personnel_files.file_number', ci_like_operator(), $like)
                    ->orWhere('personnel_files.holder_name', ci_like_operator(), $like)
                    ->orWhere('personnel_files.holder_name_en', ci_like_operator(), $like)
                    ->orWhere('personnel_files.holder_employee_number', ci_like_operator(), $like));
            })
            ->orderBy('personnel_files.holder_name')->orderBy('personnel_files.id');

        $dutyCounts = [];
        foreach (PersonnelFilePresenter::DUTIES as $name) {
            $dutyCounts[$name] = $this->presenter->applyDuty($visible(), $name)->count();
        }
        $custodianIds = $visible()->distinct()->pluck('personnel_files.custodian_organization_id')->all();

        $canManage = $user->can('personnel_files.manage');

        return Inertia::render('modules/personnel-files/Index', [
            'personnelFiles' => $files->paginate(25)->withQueryString()->through(fn (PersonnelFile $file): array => $this->presenter->row($file)),
            'personnelFilters' => ['search' => $search, 'status' => $status, 'duty' => $duty, 'organization' => $organization],
            'personnelOrganizations' => Organization::query()->whereIn('id', $custodianIds)->orderBy('name_en')->get(['id', 'name_en', 'name_am'])
                ->map(fn (Organization $o): array => $this->presenter->organization($o))->all(),
            'personnelDutyCounts' => $dutyCounts,
            'personnelMissingCount' => $canManage ? $this->missingQuery($request)->count() : 0,
            'personnelCan' => [
                'open_missing' => $canManage,
                'register_archive' => $this->access->canRegisterArchive($user),
                'settings' => $user->can('personnel_files.settings.manage'),
            ],
            'personnelCentralSet' => $this->access->centralOrganizationId() !== null,
            // Holds the central unit's role but does not work in the central unit: its powers are off for this user.
            'personnelCentralRoleIdle' => ($user->can('personnel_files.view_all') || $user->can('personnel_files.archive.manage'))
                && ! $this->access->isCentralStaff($user),
        ]);
    }

    public function show(Request $request, PersonnelFile $personnelFile): Response
    {
        $user = $request->user();
        abort_unless($this->access->canView($user, $personnelFile), 403);
        $withHistory = $request->boolean('history') && ($user->can('personnel_files.manage') || $this->access->seesAll($user));

        return Inertia::render('modules/personnel-files/Show', [
            'personnelFile' => $this->presenter->file($personnelFile, $user, $withHistory),
            'personnelShowHistory' => $withHistory,
        ]);
    }

    public function open(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless($this->access->canOpenFor($request->user(), $employee), 403);
        $file = $this->files->open($request->user(), $employee);

        return redirect()->route('personnel-files.show', $file)->with('success', __('personnel_files::messages.flash.opened', ['number' => $file->file_number]));
    }

    public function openMissing(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('personnel_files.manage'), 403);
        $opened = $this->files->openMissing($request->user(), PersonnelFileService::OPEN_MISSING_PER_REQUEST);
        // Below the cap the walk reached the end; any employee left has no institution to keep the file.
        $left = $opened >= PersonnelFileService::OPEN_MISSING_PER_REQUEST ? $this->missingQuery($request)->count() : 0;
        $message = $left > 0
            ? __('personnel_files::messages.flash.opened_some', ['count' => $opened, 'left' => $left])
            : __('personnel_files::messages.flash.opened_many', ['count' => $opened]);

        return back()->with('success', $message);
    }

    public function editDetails(Request $request, PersonnelFile $personnelFile): Response
    {
        abort_unless($this->access->canLocate($request->user(), $personnelFile), 403);

        return Inertia::render('modules/personnel-files/FileForm', [
            'personnelFormMode' => 'details',
            'personnelFile' => $this->presenter->row($personnelFile->loadCount(['documents as documents_count' => fn (Builder $q) => $q->current()])) + [
                'location' => ['room' => $personnelFile->location_room, 'shelf' => $personnelFile->location_shelf, 'box' => $personnelFile->location_box],
                'note' => $personnelFile->note,
            ],
        ]);
    }

    public function updateDetails(Request $request, PersonnelFile $personnelFile): RedirectResponse
    {
        abort_unless($this->access->canLocate($request->user(), $personnelFile), 403);
        $data = $request->validate([
            'location_room' => ['nullable', 'string', 'max:64'],
            'location_shelf' => ['nullable', 'string', 'max:64'],
            'location_box' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], __('personnel_files::messages.fields'));
        $this->files->updateDetails($request->user(), $personnelFile, $data);

        return redirect()->route('personnel-files.show', $personnelFile)->with('success', __('personnel_files::messages.flash.details_saved'));
    }

    /** Employees in the user's scope with no file yet (drafts excepted). */
    private function missingQuery(Request $request): Builder
    {
        return $this->access->constrainEmployees(Employee::query(), $request->user())
            ->where('employees.status', '!=', EmployeeStatus::Draft->value)
            ->whereNotIn('employees.id', PersonnelFile::query()->select('employee_id')->whereNotNull('employee_id'));
    }
}
