<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Http\Controllers;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\KnowledgeSharing\Application\Services\KnowledgeAccess;
use Modules\KnowledgeSharing\Application\Services\KnowledgePresenter;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeCategory;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeSetting;

/** Knowledge sharing > Settings. The central institution keeps the categories and the time limit for review. */
class SettingsController extends Controller
{
    public function __construct(
        private readonly KnowledgeAccess $access,
        private readonly KnowledgePresenter $presenter,
        private readonly WriteAuditLogAction $audit,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($this->access->canManage($request->user()), 403);

        return Inertia::render('modules/knowledge-sharing/Settings', [
            'knowledgeSettings' => ['review_days' => KnowledgeSetting::current()->review_days],
            'knowledgeCategories' => KnowledgeCategory::query()->orderBy('sort_order')->orderBy('name_en')->get()
                ->map(fn (KnowledgeCategory $category): array => (array) $this->presenter->category($category))->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManage($user), 403);
        $data = $request->validate(['review_days' => ['required', 'integer', 'min:1', 'max:60']], [], ['review_days' => __('knowledge_sharing::messages.fields.review_days')]);

        $setting = KnowledgeSetting::current();
        $old = ['review_days' => $setting->review_days];
        $setting->forceFill(['review_days' => (int) $data['review_days'], 'updated_by' => $user->getKey()])->save();
        $this->audit->execute(AuditEventType::KnowledgeSettingsChanged, $user, $setting, null, $old, ['review_days' => $setting->review_days]);

        return back()->with('success', __('knowledge_sharing::messages.flash.settings_saved'));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManage($user), 403);

        $category = KnowledgeCategory::query()->create($this->category($request));
        $this->audit->execute(AuditEventType::KnowledgeCategorySaved, $user, $category, null, null, $category->only(['name_am', 'name_en', 'sort_order', 'is_active']));

        return back()->with('success', __('knowledge_sharing::messages.flash.category_saved'));
    }

    public function updateCategory(Request $request, KnowledgeCategory $category): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManage($user), 403);

        $old = $category->only(['name_am', 'name_en', 'sort_order', 'is_active']);
        $category->fill($this->category($request))->save();
        $this->audit->execute(AuditEventType::KnowledgeCategorySaved, $user, $category, null, $old, $category->only(['name_am', 'name_en', 'sort_order', 'is_active']));

        return back()->with('success', __('knowledge_sharing::messages.flash.category_saved'));
    }

    /** @return array{name_am: string, name_en: string, sort_order: int, is_active: bool} */
    private function category(Request $request): array
    {
        $data = $request->validate([
            'name_am' => ['required', 'string', 'max:150'],
            'name_en' => ['required', 'string', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['required', 'boolean'],
        ], [], [
            'name_am' => __('knowledge_sharing::messages.fields.name_am'), 'name_en' => __('knowledge_sharing::messages.fields.name_en'),
            'sort_order' => __('knowledge_sharing::messages.fields.sort_order'),
        ]);

        return [
            'name_am' => trim($data['name_am']), 'name_en' => trim($data['name_en']),
            'sort_order' => (int) ($data['sort_order'] ?? 0), 'is_active' => (bool) $data['is_active'],
        ];
    }
}
