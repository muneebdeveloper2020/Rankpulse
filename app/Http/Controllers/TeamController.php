<?php

namespace App\Http\Controllers;

use App\Mail\TeamInvitation;
use App\Services\Access\Role;
use App\Services\Access\WorkspaceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class TeamController extends Controller
{
    public const InvitationDays = 7;

    public function index(Request $request): View
    {
        $access = $this->access($request);
        $org = $access->org;
        $sites = DB::table('sites')->where('organization_id', $org->id)->orderBy('name')->get();
        $siteNames = $sites->pluck('name', 'id')->all();

        $members = DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $org->id)
            ->select('memberships.*', 'users.name', 'users.email')->orderBy('users.name')->get();
        $memberSites = DB::table('membership_sites')->whereIn('membership_id', $members->pluck('id'))->get()->groupBy('membership_id');
        $ownerCount = $members->where('role', Role::Owner->value)->count();
        foreach ($members as $member) {
            $member->role_enum = Role::fromStored($member->role);
            $member->site_ids = $memberSites->get($member->id, collect())->pluck('site_id')->map(fn ($id) => (int) $id)->all();
            $member->access_label = $this->accessLabel($member->role_enum, $member->project_access, $member->site_ids, $siteNames);
            $member->is_last_owner = $member->role_enum === Role::Owner && $ownerCount <= 1;
            $member->manageable = $access->role->canManage($member->role_enum);
        }

        $invitations = DB::table('invitations')->where('organization_id', $org->id)->whereNull('accepted_at')->whereNull('revoked_at')->orderByDesc('created_at')->get();
        $invitationSites = DB::table('invitation_sites')->whereIn('invitation_id', $invitations->pluck('id'))->get()->groupBy('invitation_id');
        foreach ($invitations as $invitation) {
            $invitation->role_enum = Role::fromStored($invitation->role);
            $siteIds = $invitationSites->get($invitation->id, collect())->pluck('site_id')->map(fn ($id) => (int) $id)->all();
            $invitation->access_label = $this->accessLabel($invitation->role_enum, $invitation->project_access, $siteIds, $siteNames);
            $invitation->status = match (true) {
                Carbon::parse($invitation->expires_at)->isPast() => 'Expired',
                $invitation->sent_at === null => 'Not sent',
                default => 'Invited',
            };
            $invitation->manageable = $access->role->canManage($invitation->role_enum);
        }

        $activity = DB::table('audit_events')->leftJoin('users', 'users.id', '=', 'audit_events.user_id')
            ->where('audit_events.organization_id', $org->id)
            ->where(function ($query): void {
                $query->where('audit_events.event', 'like', 'member.%')->orWhere('audit_events.event', 'like', 'invitation.%');
            })
            ->select('audit_events.*', 'users.name as actor_name')->orderByDesc('audit_events.id')->limit(15)->get();
        foreach ($activity as $event) {
            $event->description = $this->describe($event->event, json_decode($event->metadata ?? '{}', true) ?: []);
        }

        $assignableRoles = $access->role->manageableRoles();

        return view('workspace.team', compact('org', 'sites', 'members', 'invitations', 'activity', 'assignableRoles'));
    }

    public function invite(Request $request): RedirectResponse
    {
        $access = $this->access($request);
        $org = $access->org;
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
        ] + $this->roleRules($access));
        [$role, $projectAccess, $siteIds] = $this->resolveAccessInput($access, $data);

        $existingMembership = DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')
            ->whereRaw('lower(users.email) = ?', [$data['email']])->select('memberships.organization_id')->first();
        if ($existingMembership) {
            return back()->withErrors(['email' => (int) $existingMembership->organization_id === (int) $org->id
                ? 'This person is already a member of this workspace.'
                : 'This email is already assigned to another workspace. Each user can belong to one workspace.'])->withInput();
        }

        $token = Str::random(64);
        $invitationId = DB::transaction(function () use ($org, $request, $data, $role, $projectAccess, $siteIds, $token): ?int {
            DB::table('organizations')->where('id', $org->id)->lockForUpdate()->first();
            $pendingExists = DB::table('invitations')->where('organization_id', $org->id)->where('email', $data['email'])
                ->whereNull('accepted_at')->whereNull('revoked_at')->exists();
            if ($pendingExists) {
                return null;
            }
            $invitationId = DB::table('invitations')->insertGetId([
                'organization_id' => $org->id, 'invited_by' => $request->user()->id, 'name' => $data['name'], 'email' => $data['email'],
                'role' => $role->value, 'project_access' => $projectAccess, 'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(self::InvitationDays), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($siteIds as $siteId) {
                DB::table('invitation_sites')->insert(['invitation_id' => $invitationId, 'site_id' => $siteId, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->recordAudit($org->id, $request->user()->id, 'member.invited', [
                'invitation_id' => $invitationId, 'email' => $data['email'], 'role' => $role->value, 'project_access' => $projectAccess, 'site_ids' => $siteIds,
            ]);

            return $invitationId;
        });
        if ($invitationId === null) {
            return back()->withErrors(['email' => 'This email already has an invitation. Resend or revoke it instead.'])->withInput();
        }

        return $this->deliver($request, $org, $invitationId, $token, 'Invitation created');
    }

    public function resendInvitation(Request $request, int $id): RedirectResponse
    {
        $access = $this->access($request);
        $invitation = $this->pendingInvitation($access, $id);
        $token = Str::random(64);
        DB::table('invitations')->where('id', $invitation->id)->update([
            'token_hash' => hash('sha256', $token), 'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(self::InvitationDays), 'sent_at' => null, 'updated_at' => now(),
        ]);
        $this->recordAudit($access->org->id, $request->user()->id, 'invitation.resent', ['invitation_id' => $invitation->id, 'email' => $invitation->email]);

        return $this->deliver($request, $access->org, (int) $invitation->id, $token, 'A new invitation link was created, replacing the previous one,');
    }

    public function revokeInvitation(Request $request, int $id): RedirectResponse
    {
        $access = $this->access($request);
        $invitation = $this->pendingInvitation($access, $id);
        DB::table('invitations')->where('id', $invitation->id)->update(['revoked_at' => now(), 'updated_at' => now()]);
        $this->recordAudit($access->org->id, $request->user()->id, 'invitation.revoked', ['invitation_id' => $invitation->id, 'email' => $invitation->email]);

        return back()->with('success', "The invitation for {$invitation->email} was revoked. Its link no longer works.");
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $access = $this->access($request);
        $org = $access->org;
        $data = $request->validate($this->roleRules($access));
        [$role, $projectAccess, $siteIds] = $this->resolveAccessInput($access, $data);

        $outcome = DB::transaction(function () use ($request, $access, $org, $id, $role, $projectAccess, $siteIds): ?array {
            DB::table('organizations')->where('id', $org->id)->lockForUpdate()->first();
            $member = $this->manageableMember($access, $id);
            $previousRole = Role::fromStored($member->role);
            if ($previousRole === Role::Owner && $role !== Role::Owner && $this->ownerCount($org->id) <= 1) {
                return null;
            }
            $previousSiteIds = DB::table('membership_sites')->where('membership_id', $member->id)->pluck('site_id')->map(fn ($siteId) => (int) $siteId)->sort()->values()->all();
            $newSiteIds = collect($siteIds)->sort()->values()->all();
            DB::table('memberships')->where('id', $member->id)->update(['role' => $role->value, 'project_access' => $projectAccess, 'updated_at' => now()]);
            DB::table('membership_sites')->where('membership_id', $member->id)->delete();
            foreach ($newSiteIds as $siteId) {
                DB::table('membership_sites')->insert(['membership_id' => $member->id, 'site_id' => $siteId, 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($previousRole !== $role) {
                $this->recordAudit($org->id, $request->user()->id, 'member.role_changed', [
                    'member_user_id' => $member->user_id, 'email' => $member->email, 'from' => $previousRole->value, 'to' => $role->value,
                ]);
                $this->revokeInvitations($org->id, $request->user()->id, (int) $member->user_id, $role);
            }
            if ($member->project_access !== $projectAccess || $previousSiteIds !== $newSiteIds) {
                $this->recordAudit($org->id, $request->user()->id, 'member.access_changed', [
                    'member_user_id' => $member->user_id, 'email' => $member->email, 'project_access' => $projectAccess, 'site_ids' => $newSiteIds,
                ]);
            }
            $paused = $projectAccess === 'selected' ? $this->pauseReportSchedules($org->id, $request->user()->id, $member->email, $newSiteIds) : 0;

            return ['member' => $member, 'paused' => $paused];
        });
        if ($outcome === null) {
            return back()->withErrors(['role' => 'A workspace needs at least one Owner. Make another member an Owner before changing this role.']);
        }

        $member = $outcome['member'];
        $losesTeamAccess = (int) $member->user_id === $access->userId && $role->manageableRoles() === [];

        return redirect()->route($losesTeamAccess ? 'dashboard' : 'settings.team')
            ->with('success', "Access updated for {$member->name}. The change applies immediately.".$this->pausedNotice($outcome['paused']));
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $access = $this->access($request);
        $org = $access->org;
        $outcome = DB::transaction(function () use ($request, $access, $org, $id): ?array {
            DB::table('organizations')->where('id', $org->id)->lockForUpdate()->first();
            $member = $this->manageableMember($access, $id);
            if (Role::fromStored($member->role) === Role::Owner && $this->ownerCount($org->id) <= 1) {
                return null;
            }
            DB::table('memberships')->where('id', $member->id)->delete();
            $this->recordAudit($org->id, $request->user()->id, 'member.removed', ['member_user_id' => $member->user_id, 'email' => $member->email, 'role' => $member->role]);
            $this->revokeInvitations($org->id, $request->user()->id, (int) $member->user_id, null, $member->email);
            $paused = $this->pauseReportSchedules($org->id, $request->user()->id, $member->email, []);

            return ['member' => $member, 'paused' => $paused];
        });
        if ($outcome === null) {
            return back()->withErrors(['role' => 'The last Owner cannot be removed. Make another member an Owner first.']);
        }

        return redirect()->route('settings.team')
            ->with('success', "{$outcome['member']->name} was removed and can no longer open this workspace.".$this->pausedNotice($outcome['paused']));
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function roleRules(WorkspaceAccess $access): array
    {
        return [
            'role' => ['required', Rule::in(array_map(fn (Role $role) => $role->value, $access->role->manageableRoles()))],
            'project_access' => ['nullable', 'in:all,selected'],
            'site_ids' => ['nullable', 'array', 'max:500'],
            'site_ids.*' => ['integer'],
        ];
    }

    /**
     * Normalize the submitted role and project access. Project ids from another workspace are reported as not found.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Role, 1: string, 2: list<int>}
     */
    private function resolveAccessInput(WorkspaceAccess $access, array $data): array
    {
        $role = Role::from($data['role']);
        if ($role->seesAllProjects() || ($data['project_access'] ?? 'all') !== 'selected') {
            return [$role, 'all', []];
        }
        $requested = array_values(array_unique(array_map('intval', $data['site_ids'] ?? [])));
        if ($requested === []) {
            throw ValidationException::withMessages(['site_ids' => 'Choose at least one project, or give access to all projects.']);
        }
        $siteIds = DB::table('sites')->where('organization_id', $access->org->id)->whereIn('id', $requested)->pluck('id')->map(fn ($id) => (int) $id)->all();
        abort_unless(count($siteIds) === count($requested), 404);

        return [$role, 'selected', $siteIds];
    }

    private function manageableMember(WorkspaceAccess $access, int $membershipId): object
    {
        $member = DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $access->org->id)->where('memberships.id', $membershipId)
            ->select('memberships.*', 'users.name', 'users.email')->first();
        abort_unless($member, 404);
        abort_unless($access->role->canManage(Role::fromStored($member->role)), 403, 'Your role cannot change this member.');

        return $member;
    }

    private function pendingInvitation(WorkspaceAccess $access, int $id): object
    {
        $invitation = DB::table('invitations')->where('organization_id', $access->org->id)->where('id', $id)
            ->whereNull('accepted_at')->whereNull('revoked_at')->first();
        abort_unless($invitation, 404);
        abort_unless($access->role->canManage(Role::fromStored($invitation->role)), 403, 'Your role cannot change this invitation.');

        return $invitation;
    }

    private function ownerCount(int $organizationId): int
    {
        return DB::table('memberships')->where('organization_id', $organizationId)->where('role', Role::Owner->value)->count();
    }

    /**
     * Revoke pending invitations that a removed or demoted member may no longer grant,
     * along with any pending invitation addressed to a removed member.
     */
    private function revokeInvitations(int $organizationId, int $actorId, int $memberUserId, ?Role $newRole, ?string $removedEmail = null): void
    {
        $pending = DB::table('invitations')->where('organization_id', $organizationId)->whereNull('accepted_at')->whereNull('revoked_at')->get();
        foreach ($pending as $invitation) {
            $noLongerGrantable = (int) $invitation->invited_by === $memberUserId && ! $newRole?->canManage(Role::fromStored($invitation->role));
            $addressedToRemoved = $removedEmail !== null && $invitation->email === mb_strtolower($removedEmail);
            if ($noLongerGrantable || $addressedToRemoved) {
                DB::table('invitations')->where('id', $invitation->id)->update(['revoked_at' => now(), 'updated_at' => now()]);
                $this->recordAudit($organizationId, $actorId, 'invitation.revoked', ['invitation_id' => $invitation->id, 'email' => $invitation->email]);
            }
        }
    }

    /**
     * Pause report emails addressed to a member for projects they can no longer open.
     *
     * @param  list<int>  $accessibleSiteIds
     */
    private function pauseReportSchedules(int $organizationId, int $actorId, string $email, array $accessibleSiteIds): int
    {
        $scheduleIds = DB::table('report_schedules')->where('organization_id', $organizationId)->where('active', true)->whereNull('archived_at')
            ->whereRaw('lower(recipient_email) = ?', [mb_strtolower($email)])->whereNotIn('site_id', $accessibleSiteIds)->pluck('id');
        if ($scheduleIds->isEmpty()) {
            return 0;
        }
        DB::table('report_schedules')->whereIn('id', $scheduleIds)->update(['active' => false, 'updated_at' => now()]);
        $this->recordAudit($organizationId, $actorId, 'member.report_schedules_paused', ['email' => $email, 'schedule_ids' => $scheduleIds->all()]);

        return $scheduleIds->count();
    }

    private function pausedNotice(int $paused): string
    {
        return $paused === 0 ? '' : " Report schedules emailing them were paused: {$paused}.";
    }

    /**
     * Email the single-use link. Only the token's hash is stored, so the link exists nowhere but in that email.
     */
    private function deliver(Request $request, object $org, int $invitationId, string $token, string $summary): RedirectResponse
    {
        $invitation = DB::table('invitations')->where('id', $invitationId)->first();
        $redirect = redirect()->route('settings.team');
        if (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true)) {
            return $redirect->withErrors(['email' => "{$summary} but nothing was emailed because no mail transport is configured. Set up email, then choose Resend."]);
        }
        try {
            Mail::to($invitation->email)->send(new TeamInvitation(
                $invitation->name, $org->name, Role::fromStored($invitation->role)->label(), $request->user()->name,
                route('invitations.show', $token), Carbon::parse($invitation->expires_at)->toFormattedDateString(),
            ));
        } catch (Throwable $exception) {
            report($exception);

            return $redirect->withErrors(['email' => "{$summary} but the email to {$invitation->email} could not be sent. Check the mail settings, then choose Resend."]);
        }
        DB::table('invitations')->where('id', $invitationId)->update(['sent_at' => now(), 'updated_at' => now()]);

        return $redirect->with('success', "{$summary} and emailed to {$invitation->email}.");
    }

    /**
     * @param  list<int>  $siteIds
     * @param  array<int, string>  $siteNames
     */
    private function accessLabel(Role $role, string $projectAccess, array $siteIds, array $siteNames): string
    {
        if ($role->seesAllProjects() || $projectAccess !== 'selected') {
            return 'All projects';
        }
        $names = array_values(array_intersect_key($siteNames, array_flip($siteIds)));
        if ($names === []) {
            return 'No projects selected';
        }

        return count($names) <= 2 ? implode(', ', $names) : $names[0].', '.$names[1].' +'.(count($names) - 2).' more';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function describe(string $event, array $metadata): string
    {
        $who = (string) ($metadata['email'] ?? 'a member');
        $label = fn (?string $role): string => Role::fromStored($role)->label();

        return match ($event) {
            'member.invited' => "Invited {$who} as ".$label($metadata['role'] ?? null),
            'member.joined' => "{$who} accepted the invitation as ".$label($metadata['role'] ?? null),
            'member.role_changed' => "Changed {$who} from ".$label($metadata['from'] ?? null).' to '.$label($metadata['to'] ?? null),
            'member.access_changed' => "Changed project access for {$who} to ".(($metadata['project_access'] ?? 'all') === 'selected' ? 'selected projects ('.count($metadata['site_ids'] ?? []).')' : 'all projects'),
            'member.removed' => "Removed {$who}",
            'member.report_schedules_paused' => "Paused report emails to {$who}",
            'invitation.resent' => "Sent a new invitation link to {$who}",
            'invitation.revoked' => "Revoked the invitation for {$who}",
            default => $event,
        };
    }
}
