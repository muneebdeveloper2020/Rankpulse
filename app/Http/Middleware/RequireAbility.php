<?php

namespace App\Http\Middleware;

use App\Services\Access\WorkspaceAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAbility
{
    /**
     * Reject the request unless the member's current role grants the ability.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $access = $request->attributes->get(WorkspaceAccess::class);
        abort_unless($access instanceof WorkspaceAccess && $access->can($ability), 403, 'Your role does not allow this action.');

        return $next($request);
    }
}
