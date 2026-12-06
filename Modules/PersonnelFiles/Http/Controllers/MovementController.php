<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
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
use Modules\PersonnelFiles\Domain\Models\PersonnelFileMovement;

/**
 * The paper moving between institutions: sending a file to the institution
 * the employee serves now, closing a file (and sending it to the central
 * unit), receiving and cancelling, and the list of files on their way.
 */
class MovementController extends Controller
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
        $direction = in_array($request->query('direction'), ['incoming', 'outgoing'], true) ? (string) $request->query('direction') : 'incoming';
        $status = in_array($request->query('status'), [PersonnelFileStatus::IN_TRANSIT, PersonnelFileStatus::RECEIVED, PersonnelFileStatus::CANCELLED], true)
            ? (string) $request->query('status') : PersonnelFileStatus::IN_TRANSIT;
        $scoped = $this->access->seesAll($user) ? null : $this->access->scopedOrganizationIds($user);
        $column = $direction === 'incoming' ? 'to_organization_id' : 'from_organization_id';

        $movements = $this->access->constrainMovements(PersonnelFileMovement::query(), $user)
            ->when($scoped !== null, fn (Builder $q) => $q->whereIn('personnel_file_movements.'.$column, $scoped))
            ->where('personnel_file_movements.status', $status)
            ->with(['file:id,file_number,holder_name,holder_name_en,holder_employee_number,status', 'fromOrganization:id,name_en,name_am',
                'toOrganization:id,name_en,name_am', 'sender:id,name', 'receiver:id,name'])
            ->orderByDesc('sent_at');

        return Inertia::render('modules/personnel-files/Movements', [
            'personnelMovements' => $movements->paginate(25)->withQueryString()->through(fn (PersonnelFileMovement $m): array => [
                ...$this->presenter->movement($m),
                'file' => ['id' => (string) $m->file->id, 'file_number' => $m->file->file_number, 'holder_name' => $m->file->holder_name,
                    'holder_name_en' => $m->file->holder_name_en, 'employee_number' => $m->file->holder_employee_number],
                'can_receive' => $this->access->canReceive($user, $m),
                'can_cancel' => $this->access->canCancel($user, $m),
            ]),
            'personnelFilters' => ['direction' => $direction, 'status' => $status],
            'personnelOverdueDays' => $this->access->settings()->transit_overdue_days,
        ]);
    }

    public function editSend(Request $request, PersonnelFile $personnelFile): Response
    {
        abort_unless($this->access->canSend($request->user(), $personnelFile), 403);

        return $this->form('send', $personnelFile);
    }

    public function send(Request $request, PersonnelFile $personnelFile): RedirectResponse
    {
        abort_unless($this->access->canSend($request->user(), $personnelFile), 403);
        $data = $this->validateDispatch($request);
        $this->files->send($request->user(), $personnelFile, $data['dispatch_reference'] ?? null, $data['note'] ?? null);

        return redirect()->route('personnel-files.show', $personnelFile)->with('success', __('personnel_files::messages.flash.sent'));
    }

    public function editClose(Request $request, PersonnelFile $personnelFile): Response
    {
        abort_unless($this->access->canClose($request->user(), $personnelFile), 403);

        return $this->form('close', $personnelFile);
    }

    public function close(Request $request, PersonnelFile $personnelFile): RedirectResponse
    {
        abort_unless($this->access->canClose($request->user(), $personnelFile), 403);
        $data = $request->validate([
            'closure_reason' => ['required', Rule::in(PersonnelFileStatus::CLOSURE_REASONS)],
            'closed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'closure_note' => ['nullable', 'required_if:closure_reason,other', 'string', 'max:1000'],
            'dispatch_reference' => ['nullable', 'string', 'max:100'],
        ], ['closure_note.required_if' => __('personnel_files::messages.errors.closure_note_required')], (array) __('personnel_files::messages.fields'));
        $movement = $this->files->close($request->user(), $personnelFile, $data);

        return redirect()->route('personnel-files.show', $personnelFile)
            ->with('success', __($movement === null ? 'personnel_files::messages.flash.closed' : 'personnel_files::messages.flash.closed_and_sent'));
    }

    public function editSendToArchive(Request $request, PersonnelFile $personnelFile): Response
    {
        abort_unless(! $personnelFile->isActive() && $this->access->canEdit($request->user(), $personnelFile), 403);

        return $this->form('archive', $personnelFile);
    }

    public function sendToArchive(Request $request, PersonnelFile $personnelFile): RedirectResponse
    {
        abort_unless($this->access->canEdit($request->user(), $personnelFile), 403);
        $data = $this->validateDispatch($request);
        $this->files->sendToArchive($request->user(), $personnelFile, $data['dispatch_reference'] ?? null, $data['note'] ?? null);

        return redirect()->route('personnel-files.show', $personnelFile)->with('success', __('personnel_files::messages.flash.sent'));
    }

    public function editReceive(Request $request, PersonnelFileMovement $movement): Response
    {
        abort_unless($this->access->canReceive($request->user(), $movement), 403);
        $file = $movement->file()->firstOrFail();

        return Inertia::render('modules/personnel-files/FileForm', [
            'personnelFormMode' => 'receive',
            'personnelFile' => $this->header($file),
            'personnelMovement' => $this->presenter->movement($movement->load(['fromOrganization', 'toOrganization', 'sender:id,name'])),
        ]);
    }

    public function receive(Request $request, PersonnelFileMovement $movement): RedirectResponse
    {
        abort_unless($this->access->canReceive($request->user(), $movement), 403);
        $data = $request->validate([
            'receive_note' => ['nullable', 'string', 'max:1000'],
            'location_room' => ['nullable', 'string', 'max:64'],
            'location_shelf' => ['nullable', 'string', 'max:64'],
            'location_box' => ['nullable', 'string', 'max:64'],
        ], [], (array) __('personnel_files::messages.fields'));
        $this->files->receive($request->user(), $movement, $data);

        return redirect()->route('personnel-files.show', $movement->personnel_file_id)->with('success', __('personnel_files::messages.flash.received'));
    }

    public function cancel(Request $request, PersonnelFileMovement $movement): RedirectResponse
    {
        abort_unless($this->access->canCancel($request->user(), $movement), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], (array) __('personnel_files::messages.fields'));
        $this->files->cancel($request->user(), $movement, $data['reason']);

        return back()->with('success', __('personnel_files::messages.flash.cancelled'));
    }

    private function form(string $mode, PersonnelFile $file): Response
    {
        $employee = $file->employee;
        $central = $this->access->centralOrganizationId();
        $suggested = null;
        if ($employee !== null && in_array($employee->status, PersonnelFileService::SEPARATED, true)) {
            $suggested = match ($employee->status->value) {
                'retired' => 'retired', 'deceased' => 'deceased', 'terminated' => 'terminated', 'transferred' => 'transferred_out', default => null,
            };
        }

        return Inertia::render('modules/personnel-files/FileForm', [
            'personnelFormMode' => $mode,
            'personnelFile' => $this->header($file),
            'personnelCentral' => $central === null ? null : $this->presenter->organization(Organization::query()->find($central)),
            'personnelCentralUnit' => $this->presenter->unit($this->access->settings()->centralUnit),
            'personnelSuggestedReason' => $suggested,
            'personnelGoesToCentral' => $central !== null && (string) $file->custodian_organization_id !== $central,
            'personnelRules' => [
                'require_dispatch_reference' => $this->access->settings()->require_dispatch_reference,
                'require_required_types_to_close' => $this->access->settings()->require_required_types_to_close,
                'missing_required' => $mode === 'close' && $file->isActive()
                    ? $file->missingRequiredTypes()->map(fn ($t): array => ['id' => (string) $t->id, 'name_en' => $t->name_en, 'name_am' => $t->name_am])->all() : [],
            ],
            'today' => now('Africa/Addis_Ababa')->toDateString(),
        ]);
    }

    /** @return array<string, mixed> */
    private function header(PersonnelFile $file): array
    {
        return $this->presenter->row($file->loadCount(['documents as documents_count' => fn (Builder $q) => $q->current()]));
    }

    /** @return array<string, mixed> */
    private function validateDispatch(Request $request): array
    {
        return $request->validate([
            'dispatch_reference' => [$this->access->settings()->require_dispatch_reference ? 'required' : 'nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], (array) __('personnel_files::messages.fields'));
    }
}
