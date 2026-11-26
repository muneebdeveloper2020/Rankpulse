<?php

namespace App\Http\Middleware;

use App\Services\Access\WorkspaceAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class ResolveWorkspaceAccess
{
    /**
     * Load the signed-in user's current workspace role, and sign out anyone whose access was removed.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $access = WorkspaceAccess::forUser((int) $request->user()->id);
        if (! $access) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson()) {
                abort(403, 'Your access to this workspace has been removed.');
            }

            return redirect()->route('login')->withErrors(['email' => 'Your access to this workspace has been removed. Ask a workspace owner for a new invitation.']);
        }
        $request->attributes->set(WorkspaceAccess::class, $access);
        View::share('access', $access);
        View::share('canEdit', $access->can(WorkspaceAccess::EditTracking));

        return $next($request);
    }
}
