<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\Rbac\ActiveRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The top-bar role switcher: work in another of the account's own roles. */
class ActiveRoleController extends Controller
{
    public function __invoke(Request $request, ActiveRole $activeRole, WriteAuditLogAction $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate(['role_id' => ['required', 'integer']]);

        $previous = $activeRole->current($user, $request->session());
        $role = $activeRole->assigned($user)->first(fn (Role $role): bool => (int) $role->getKey() === (int) $data['role_id']);
        if ($role === null) {
            // Only the account's own roles can be chosen.
            abort(403);
        }

        $activeRole->switchTo($user, $role, $request->session());

        if ($previous === null || ! $previous->is($role)) {
            $audit->execute(
                AuditEventType::ActiveRoleSwitched,
                $user,
                $user,
                oldValues: ['role' => $previous?->name],
                newValues: ['role' => $role->name],
                request: $request,
            );
        }

        // The page that was open may belong to the other role; start from the dashboard.
        return redirect()->route('dashboard')->with('success', __('auth.role_switched', ['role' => $this->label($role)]));
    }

    private function label(Role $role): string
    {
        return app()->getLocale() === 'am' && filled($role->name_am) ? (string) $role->name_am : $role->name;
    }
}
