<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Intelligence\IntelligenceNavigation;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every Intelligence page the same frame (sections, areas, queues, AI
 * status) as the `intelligenceNav` prop, so the pages do not each build it.
 * The name carries the module prefix on purpose: a page prop named like a
 * layout prop would replace the layout's.
 */
final class ShareIntelligenceNavigation
{
    public function __construct(private readonly IntelligenceNavigation $navigation) {}

    public function handle(Request $request, Closure $next): Response
    {
        Inertia::share('intelligenceNav', function () use ($request): ?array {
            $user = $request->user();

            return $user instanceof User ? $this->navigation->for($user) : null;
        });

        return $next($request);
    }
}
