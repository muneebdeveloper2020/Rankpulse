<?php

namespace App\Http\Controllers;

use App\Services\Access\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

abstract class Controller
{
    /**
     * The signed-in member's workspace, role, and accessible projects for this request.
     */
    protected function access(Request $request): WorkspaceAccess
    {
        $access = $request->attributes->get(WorkspaceAccess::class);
        abort_unless($access instanceof WorkspaceAccess, 403);

        return $access;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    protected function recordAudit(int $organizationId, ?int $userId, string $event, array $metadata = []): void
    {
        DB::table('audit_events')->insert([
            'organization_id' => $organizationId, 'user_id' => $userId, 'event' => $event,
            'metadata' => json_encode((object) $metadata), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
