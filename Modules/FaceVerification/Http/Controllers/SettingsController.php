<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FaceVerification\Application\Services\FaceAccess;
use Modules\FaceVerification\Application\Services\FacePresenter;
use Modules\FaceVerification\Application\Services\FaceSettings;
use Modules\FaceVerification\Application\Services\TemplateVault;
use Modules\FaceVerification\Domain\Models\FaceEnrollment;
use Modules\FaceVerification\Domain\Models\FaceVerificationSetting;

/** The city-wide face verification rules (ADR 0063 §7). Unrestricted administrators only. */
class SettingsController extends Controller
{
    public function __construct(
        private readonly FaceAccess $access,
        private readonly FaceSettings $settings,
        private readonly FacePresenter $presenter,
    ) {}

    public function edit(Request $request, TemplateVault $vault): Response
    {
        abort_unless($this->access->canManageSettings($request->user()), 403);
        $engineKey = (string) config('face_verification.engine.key');

        return Inertia::render('modules/face-verification/Settings', [
            'faceSettings' => $this->presenter->settings($this->settings->current()),
            'faceLimits' => ['min_threshold' => FaceVerificationSetting::MIN_THRESHOLD, 'max_threshold' => FaceVerificationSetting::MAX_THRESHOLD],
            // Whether the deployment is wired, never the values.
            'faceDeployment' => [
                'template_key' => $vault->configured(),
                'engine_key' => strlen($engineKey) >= 32,
                'enrolled' => FaceEnrollment::query()->count(),
            ],
        ]);
    }

    public function update(Request $request, TemplateVault $vault): RedirectResponse
    {
        abort_unless($this->access->canManageSettings($request->user()), 403);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'match_threshold' => ['required', 'numeric', 'between:'.FaceVerificationSetting::MIN_THRESHOLD.','.FaceVerificationSetting::MAX_THRESHOLD],
            'max_failures' => ['required', 'integer', 'between:3,20'],
            'lockout_minutes' => ['required', 'integer', 'between:5,1440'],
            'attempt_retention_days' => ['required', 'integer', 'between:30,730'],
        ]);
        if ($data['enabled'] && ! $vault->configured()) {
            return back()->withErrors(['enabled' => __('face-verification::messages.errors.template_key_missing')]);
        }
        $this->settings->update($data, $request->user(), $request);

        return back()->with('success', __('face-verification::messages.flash.settings_saved'));
    }
}
