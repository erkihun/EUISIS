<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Rbac\ActiveRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A person with several roles sees and does the work of the active role only
 * (ActiveRole). Runs in the web group before HandleInertiaRequests and before
 * every route permission check, so menus, pages and policies agree.
 */
class ApplyActiveRole
{
    public function __construct(private readonly ActiveRole $activeRole) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->hasSession() ? $request->user() : null;
        if ($user instanceof User) {
            $this->activeRole->apply($user, $request->session());
        }

        return $next($request);
    }
}
