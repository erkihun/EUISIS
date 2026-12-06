<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\PersonnelFiles\Application\Services\PersonnelFileAccess;
use Modules\PersonnelFiles\Application\Services\PersonnelFilePresenter;
use Modules\PersonnelFiles\Application\Services\PersonnelFileService;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileStatus;
use Modules\PersonnelFiles\Domain\Models\PersonnelFile;

/**
 * The central unit registers the files of people who left before the
 * system existed: closed from the start, held by the central institution.
 */
class ArchiveController extends Controller
{
    public function __construct(
        private readonly PersonnelFileAccess $access,
        private readonly PersonnelFilePresenter $presenter,
        private readonly PersonnelFileService $files,
    ) {}

    public function create(Request $request): Response
    {
        abort_unless($this->access->canRegisterArchive($request->user()), 403);

        return Inertia::render('modules/personnel-files/RegisterArchive', [
            'personnelOrganizations' => Organization::query()->orderBy('name_en')->get(['id', 'name_en', 'name_am'])
                ->map(fn (Organization $o): array => $this->presenter->organization($o))->all(),
            'personnelClosureReasons' => PersonnelFileStatus::CLOSURE_REASONS,
            'today' => now('Africa/Addis_Ababa')->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->canRegisterArchive($request->user()), 403);
        $data = $request->validate([
            'holder_name' => ['required', 'string', 'max:255'],
            'holder_name_en' => ['nullable', 'string', 'max:255'],
            'holder_employee_number' => ['nullable', 'string', 'max:64'],
            'last_organization_id' => ['required', 'uuid', Rule::exists('organizations', 'id')],
            'closure_reason' => ['required', Rule::in(PersonnelFileStatus::CLOSURE_REASONS)],
            'closed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'closure_note' => ['nullable', 'string', 'max:1000'],
            'location_room' => ['nullable', 'string', 'max:64'],
            'location_shelf' => ['nullable', 'string', 'max:64'],
            'location_box' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], (array) __('personnel_files::messages.fields'));

        // An employee number the system knows links the file to that (separated) employee.
        $number = trim((string) ($data['holder_employee_number'] ?? ''));
        if ($number !== '') {
            $employee = Employee::query()->where('employee_number', $number)->first();
            if ($employee !== null) {
                if (! in_array($employee->status, PersonnelFileService::SEPARATED, true)) {
                    return back()->withErrors(['holder_employee_number' => __('personnel_files::messages.errors.still_serving')])->withInput();
                }
                if (PersonnelFile::query()->where('employee_id', $employee->id)->exists()) {
                    return back()->withErrors(['holder_employee_number' => __('personnel_files::messages.errors.already_has_file')])->withInput();
                }
                $data['employee_id'] = $employee->id;
            }
        }

        $file = $this->files->registerArchive($request->user(), $data);

        return redirect()->route('personnel-files.show', $file)->with('success', __('personnel_files::messages.flash.registered', ['number' => $file->file_number]));
    }
}
