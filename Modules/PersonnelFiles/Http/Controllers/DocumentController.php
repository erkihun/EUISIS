<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\PersonnelFiles\Application\Services\PersonnelFileAccess;
use Modules\PersonnelFiles\Application\Services\PersonnelFilePresenter;
use Modules\PersonnelFiles\Application\Services\PersonnelFileService;
use Modules\PersonnelFiles\Domain\Models\PersonnelFile;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileDocument;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The scanned documents of a personnel file: add (several at once), open,
 * replace and remove. Removal and replacement keep the old document.
 */
class DocumentController extends Controller
{
    public function __construct(
        private readonly PersonnelFileAccess $access,
        private readonly PersonnelFilePresenter $presenter,
        private readonly PersonnelFileService $files,
    ) {}

    public function create(Request $request, PersonnelFile $personnelFile): Response
    {
        abort_unless($this->access->canEdit($request->user(), $personnelFile), 403);

        return Inertia::render('modules/personnel-files/Upload', [
            'personnelFormMode' => 'add',
            'personnelFile' => $this->fileHeader($personnelFile),
            'personnelDocumentTypes' => $this->presenter->documentTypes(),
            'personnelDocument' => null,
            'personnelLimits' => $this->limits(),
        ]);
    }

    public function store(Request $request, PersonnelFile $personnelFile): RedirectResponse
    {
        abort_unless($this->access->canEdit($request->user(), $personnelFile), 403);
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.$this->access->settings()->max_files_per_upload],
            'files.*' => $this->fileRules(),
            ...$this->metaRules(true),
        ], [], $this->attributes());

        $documents = $this->files->addDocuments($request->user(), $personnelFile, $data['files'], $data);

        return redirect()->route('personnel-files.show', $personnelFile)
            ->with('success', __('personnel_files::messages.flash.documents_added', ['count' => count($documents)]));
    }

    /** Opens the document in the browser, or downloads it with ?download=1. Every opening is audited. */
    public function view(Request $request, PersonnelFileDocument $document): StreamedResponse
    {
        $user = $request->user();
        $file = $document->file()->firstOrFail();
        abort_unless($this->access->canView($user, $file), 403);
        // Confidential types open only for the file's records staff and the central unit.
        abort_unless($this->access->canOpenDocument($user, $file, $document->loadMissing('type')), 403);
        // What was replaced or removed is history: for the records staff and the central unit only.
        abort_unless($document->isCurrent() || $user->can('personnel_files.manage') || $this->access->seesAll($user), 403);
        $disk = Storage::disk($document->disk ?: PersonnelFileService::DISK);
        abort_unless($disk->exists($document->path), 404);

        $download = $request->boolean('download');
        $this->files->recordView($user, $document, $file, $download);
        $name = $file->file_number.'-'.preg_replace('/[^\pL\pN._-]+/u', '_', $document->original_name);
        $headers = ['Content-Type' => $document->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];

        return $download
            ? $disk->download($document->path, $name, $headers)
            : $disk->response($document->path, $name, $headers, 'inline');
    }

    public function editReplace(Request $request, PersonnelFileDocument $document): Response
    {
        $file = $document->file()->firstOrFail();
        abort_unless($this->access->canEdit($request->user(), $file) && $document->isCurrent(), 403);

        return Inertia::render('modules/personnel-files/Upload', [
            'personnelFormMode' => 'replace',
            'personnelFile' => $this->fileHeader($file),
            'personnelDocumentTypes' => $this->presenter->documentTypes(),
            'personnelDocument' => $this->presenter->document($document->load('type')),
            'personnelLimits' => $this->limits(),
        ]);
    }

    public function replace(Request $request, PersonnelFileDocument $document): RedirectResponse
    {
        $file = $document->file()->firstOrFail();
        abort_unless($this->access->canEdit($request->user(), $file), 403);
        $data = $request->validate([
            'file' => $this->fileRules(),
            'reason' => ['required', 'string', 'max:500'],
            ...$this->metaRules(false),
        ], [], $this->attributes());

        $this->files->replaceDocument($request->user(), $document, $data['file'], $data, $data['reason']);

        return redirect()->route('personnel-files.show', $file)->with('success', __('personnel_files::messages.flash.document_replaced'));
    }

    public function remove(Request $request, PersonnelFileDocument $document): RedirectResponse
    {
        $file = $document->file()->firstOrFail();
        abort_unless($this->access->canEdit($request->user(), $file), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], $this->attributes());

        $this->files->removeDocument($request->user(), $document, $data['reason']);

        return redirect()->route('personnel-files.show', $file)->with('success', __('personnel_files::messages.flash.document_removed'));
    }

    /** @return array<string, mixed> */
    private function metaRules(bool $typeRequired): array
    {
        return [
            'document_type_id' => [$typeRequired ? 'required' : 'nullable', 'uuid', Rule::exists('personnel_file_document_types', 'id')->where('is_active', true)],
            'title' => ['nullable', 'string', 'max:255'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'document_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'page_count' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    private function attributes(): array
    {
        return (array) __('personnel_files::messages.fields');
    }

    /** @return array<string, mixed> */
    private function fileHeader(PersonnelFile $file): array
    {
        return $this->presenter->row($file->loadCount(['documents as documents_count' => fn (Builder $q) => $q->current()]));
    }

    /** @return array<int, string> one scan: size and format from the settings */
    private function fileRules(): array
    {
        $settings = $this->access->settings();

        return ['required', 'file', 'max:'.$settings->maxUploadKb(), 'mimes:'.implode(',', $settings->acceptedExtensions())];
    }

    /** @return array<string, mixed> what the upload page tells and checks before sending */
    private function limits(): array
    {
        $settings = $this->access->settings();

        return [
            'max_files' => $settings->max_files_per_upload,
            'max_kb' => $settings->maxUploadKb(),
            'formats' => $settings->formats(),
            'accept' => implode(',', $settings->acceptedMimes()),
            'require_page_count' => $settings->require_page_count,
        ];
    }
}
