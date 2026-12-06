<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Intelligence;

use App\Backbone\Contracts\OrganizationDirectory;
use App\Backbone\Data\OrganizationData;
use App\Http\Controllers\Controller;
use App\Models\IntelligenceKnowledgeDocument;
use App\Models\IntelligenceKnowledgeQuestion;
use App\Models\User;
use App\Services\Intelligence\AI\Contracts\LLMGateway;
use App\Services\Intelligence\IntelligenceLabels;
use App\Services\Intelligence\IntelligencePermissions;
use App\Services\Intelligence\IntelligenceSettings;
use App\Services\Intelligence\Knowledge\KnowledgeAssistant;
use App\Services\Intelligence\Knowledge\KnowledgeDocumentService;
use App\Services\Intelligence\Knowledge\KnowledgeRetriever;
use App\Services\OrganizationScope\OrganizationScopeService;
use App\Support\Rbac\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Knowledge Assistant (docs/intelligence-knowledge.md): the question page
 * with the viewer's own recent questions, and — for governance managers —
 * the document list (search and filters), the create / edit form page and
 * the approve / retire / delete actions. An answer comes back as a flash prop of the same page, so
 * the question stays under the form and a reload never replays the POST.
 */
final class KnowledgeController extends Controller
{
    private const PER_PAGE = 25;

    private const RECENT_QUESTIONS = 10;

    public function __construct(
        private readonly KnowledgeAssistant $assistant,
        private readonly KnowledgeRetriever $retriever,
        private readonly KnowledgeDocumentService $documents,
        private readonly IntelligenceSettings $settings,
        private readonly LLMGateway $gateway,
        private readonly OrganizationScopeService $scope,
        private readonly OrganizationDirectory $organizationDirectory,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Intelligence/Knowledge/Index', [
            'labels' => IntelligenceLabels::dictionary(),
            'answer' => $request->session()->get('knowledge_answer'),
            'questions' => IntelligenceKnowledgeQuestion::query()->where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->limit(self::RECENT_QUESTIONS)
                ->get(['id', 'question', 'mode', 'grounded', 'citations', 'created_at'])
                ->map(fn (IntelligenceKnowledgeQuestion $q): array => [
                    'id' => $q->id, 'question' => $q->question, 'mode' => $q->mode, 'grounded' => $q->grounded,
                    'citations' => count($q->citations ?? []), 'asked_at' => $q->created_at->toIso8601String(),
                ])->all(),
            'documents_count' => $this->retriever->visibleDocuments($user)->count(),
            'ai' => $this->gateway->status(),
            'knowledge_enabled' => $this->settings->knowledgeEnabled(),
            'knowledge_outbound' => in_array('knowledge_documents', $this->settings->outboundDataClasses(), true),
            'can' => ['manage' => $user->can(IntelligencePermissions::GOVERNANCE_MANAGE)],
        ]);
    }

    public function ask(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'question' => ['required', 'string', 'min:5', 'max:1000'],
            'locale' => ['nullable', Rule::in(IntelligenceKnowledgeDocument::LANGUAGES)],
        ]);

        $answer = $this->assistant->ask($user, $data['question'], $data['locale'] ?? (string) app()->getLocale());

        return redirect()->route('intelligence.knowledge.index')->with('knowledge_answer', $answer);
    }

    public function documents(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(IntelligenceKnowledgeDocument::STATUSES)],
            'classification' => ['nullable', Rule::in(IntelligenceKnowledgeDocument::CLASSIFICATIONS)],
            'language' => ['nullable', Rule::in(IntelligenceKnowledgeDocument::LANGUAGES)],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $search = trim((string) ($filters['q'] ?? ''));

        $query = IntelligenceKnowledgeDocument::query()
            ->with(['approver:id,name', 'author:id,name', 'organization:id,code,name_en,name_am'])
            ->withCount('chunks')->orderBy('title');
        foreach (['status', 'classification', 'language'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if ($search !== '') {
            $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER(source_path) LIKE ?', [$like]));
        }
        $counts = IntelligenceKnowledgeDocument::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return Inertia::render('Intelligence/Knowledge/Documents', [
            'labels' => IntelligenceLabels::dictionary(),
            'filters' => [
                'status' => $filters['status'] ?? '', 'classification' => $filters['classification'] ?? '',
                'language' => $filters['language'] ?? '', 'q' => $search,
            ],
            'options' => [
                'statuses' => IntelligenceKnowledgeDocument::STATUSES,
                'classifications' => IntelligenceKnowledgeDocument::CLASSIFICATIONS,
                'languages' => IntelligenceKnowledgeDocument::LANGUAGES,
            ],
            'counts' => ['draft' => (int) ($counts['draft'] ?? 0), 'approved' => (int) ($counts['approved'] ?? 0), 'retired' => (int) ($counts['retired'] ?? 0)],
            'documents' => $query->paginate(self::PER_PAGE)->withQueryString()->through(fn (IntelligenceKnowledgeDocument $d): array => [
                'id' => $d->id, 'title' => $d->title, 'slug' => $d->slug, 'source_type' => $d->source_type, 'source_path' => $d->source_path,
                'classification' => $d->classification, 'organization_id' => $d->organization_id, 'required_permission' => $d->required_permission,
                'organization' => $d->organization ? ['code' => $d->organization->code, 'name_en' => $d->organization->name_en, 'name_am' => $d->organization->name_am] : null,
                'language' => $d->language, 'status' => $d->status, 'version' => $d->version, 'chunks' => $d->chunks_count,
                'approved_by' => $d->approver?->name, 'approved_at' => $d->approved_at?->toIso8601String(), 'created_by' => $d->author?->name,
                'updated_at' => $d->updated_at?->toIso8601String(),
            ]),
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Intelligence/Knowledge/DocumentForm', [...$this->formOptions($user), 'document' => null]);
    }

    public function edit(Request $request, IntelligenceKnowledgeDocument $document): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Intelligence/Knowledge/DocumentForm', [
            ...$this->formOptions($user),
            'document' => [
                'id' => $document->id, 'title' => $document->title, 'body' => $document->body, 'classification' => $document->classification,
                'language' => $document->language, 'organization_id' => $document->organization_id, 'required_permission' => $document->required_permission,
                'source_type' => $document->source_type, 'source_path' => $document->source_path, 'status' => $document->status, 'version' => $document->version,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate($this->rules($user));

        $this->documents->create($user, $data);

        return redirect()->route('intelligence.knowledge.documents.index', ['status' => 'draft'])
            ->with('flash', ['message' => __('intelligence_knowledge.flash.document_created'), 'type' => 'success']);
    }

    public function update(Request $request, IntelligenceKnowledgeDocument $document): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            ...array_map(fn (array $rules): array => ['sometimes', ...$rules], $this->rules($user)),
            'status' => ['nullable', Rule::in(['approved', 'retired'])],
        ]);
        $status = $data['status'] ?? null;
        unset($data['status']);

        if ($data !== []) {
            $this->documents->update($user, $document, $data);
        }
        $message = 'document_updated';
        if ($status === 'approved' && $document->status !== 'approved') {
            $this->documents->approve($user, $document);
            $message = 'document_approved';
        } elseif ($status === 'retired' && $document->status !== 'retired') {
            $this->documents->retire($user, $document);
            $message = 'document_retired';
        }
        $flash = ['message' => __('intelligence_knowledge.flash.'.$message), 'type' => 'success'];

        // A save from the edit page returns to the list; a status change stays where it was made.
        return $data !== []
            ? redirect()->route('intelligence.knowledge.documents.index')->with('flash', $flash)
            : back()->with('flash', $flash);
    }

    public function destroy(Request $request, IntelligenceKnowledgeDocument $document): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->documents->delete($user, $document);

        return redirect()->route('intelligence.knowledge.documents.index')->with('flash', ['message' => __('intelligence_knowledge.flash.document_deleted'), 'type' => 'success']);
    }

    /**
     * The choices the document form offers: organizations the actor may scope a
     * document to (their own scope only), and the permission catalog with labels.
     *
     * @return array<string, mixed>
     */
    private function formOptions(User $user): array
    {
        $organizations = collect($this->organizationDirectory->activeFor($user, 1000))
            ->sortBy(fn (OrganizationData $o): string => (string) $o->nameEn)
            ->map(fn (OrganizationData $o): array => ['id' => $o->organizationUuid, 'code' => $o->code, 'name_en' => $o->nameEn, 'name_am' => $o->nameAm])
            ->values()
            ->all();

        return [
            'labels' => IntelligenceLabels::dictionary(),
            'options' => [
                'classifications' => IntelligenceKnowledgeDocument::CLASSIFICATIONS,
                'languages' => IntelligenceKnowledgeDocument::LANGUAGES,
                'organizations' => $organizations,
                'permissions' => array_values(array_map(fn (array $entry): array => [
                    'name' => $entry['name'], 'label_en' => $entry['label_en'] ?? null, 'label_am' => $entry['label_am'] ?? null,
                ], PermissionCatalog::all())),
            ],
            'scoped' => ! $this->scope->isUnrestricted($user),
        ];
    }

    /** @return array<string, list<mixed>> */
    private function rules(User $user): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:200000'],
            'classification' => ['required', Rule::in(IntelligenceKnowledgeDocument::CLASSIFICATIONS)],
            'language' => ['required', Rule::in(IntelligenceKnowledgeDocument::LANGUAGES)],
            'organization_id' => [
                'nullable', 'uuid', Rule::exists('organizations', 'id'),
                // The actor may scope a document only to an organization they can reach themselves.
                fn (string $attribute, mixed $value, \Closure $fail) => $this->scope->canAccessOrganization($user, (string) $value) || $fail(__('intelligence_knowledge.validation.organization_out_of_scope')),
            ],
            'required_permission' => [
                'nullable', 'string', 'max:120',
                fn (string $attribute, mixed $value, \Closure $fail) => PermissionCatalog::has((string) $value) || $fail(__('intelligence_knowledge.validation.unknown_permission')),
            ],
        ];
    }
}
