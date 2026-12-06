<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Controllers;

use App\Actions\SystemSettings\UpdateSystemSettingsGroupAction;
use App\Http\Controllers\Controller;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\IdCards\Http\Requests\UpdateIdCardSettingsRequest;

/**
 * ID Cards → Settings (ADR 0056): the defaults every card shares — header
 * names, what the card shows, the back notice and the verification QR.
 * Before the module had a home of its own this was a tab of System Settings;
 * the stored keys and the permission are the same.
 */
class IdCardSettingsController extends Controller
{
    public function __construct(private readonly SystemSettingsService $settings) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canManage = $user->can('system-settings.manageIdCards');
        // Whoever could read the old tab can still read the page; only its keeper can change it.
        abort_unless($canManage || $user->can('system-settings.view'), 403);

        return Inertia::render('IdCards/Settings', [
            'fields' => $this->settings->getGroupForAdmin(SystemSettingsRegistry::GROUP_ID_CARDS),
            'can' => [
                'manage' => $canManage,
                'viewTemplates' => $user->can('id_card_templates.view'),
            ],
        ]);
    }

    public function update(UpdateIdCardSettingsRequest $request, UpdateSystemSettingsGroupAction $update): RedirectResponse
    {
        // The shared action audits every changed key (old and new values).
        $update->execute(SystemSettingsRegistry::GROUP_ID_CARDS, $request->validated(), $request->user());

        return back()->with('flash', ['message' => __('settings.messages.id_cards_updated'), 'type' => 'success']);
    }
}
