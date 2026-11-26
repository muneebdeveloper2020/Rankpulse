<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InvitationController extends Controller
{
    public function show(Request $request, string $token): View|Response
    {
        $invitation = $this->find($token);
        if ($problem = $this->problem($invitation)) {
            return $this->unavailable($problem);
        }
        if (Auth::check()) {
            return response()->view('auth.invitation-unavailable', [
                'message' => 'You are signed in as '.Auth::user()->email.'. Sign out, then open the invitation link again to accept it.', 'signedIn' => true,
            ], 409);
        }
        $workspaceName = DB::table('organizations')->where('id', $invitation->organization_id)->value('name');
        $role = Role::fromStored($invitation->role);

        return view('auth.accept-invitation', compact('invitation', 'workspaceName', 'role', 'token'));
    }

    public function accept(Request $request, string $token): RedirectResponse|Response
    {
        if (Auth::check()) {
            return response()->view('auth.invitation-unavailable', [
                'message' => 'Sign out before accepting an invitation for another account.', 'signedIn' => true,
            ], 409);
        }
        if ($problem = $this->problem($this->find($token))) {
            return $this->unavailable($problem);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $outcome = DB::transaction(function () use ($token, $data): User|string {
            $invitation = DB::table('invitations')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if ($problem = $this->problem($invitation)) {
                return $problem;
            }
            $user = User::where('email', $invitation->email)->first();
            if ($user && DB::table('memberships')->where('user_id', $user->id)->exists()) {
                return 'This email is already assigned to a workspace, so the invitation can no longer be accepted.';
            }
            if ($user) {
                $user->forceFill(['name' => $data['name'], 'password' => $data['password'], 'remember_token' => Str::random(60)])->save();
            } else {
                $user = User::create(['name' => $data['name'], 'email' => $invitation->email, 'password' => $data['password']]);
            }
            $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();

            $role = Role::fromStored($invitation->role);
            $projectAccess = $role->seesAllProjects() ? 'all' : $invitation->project_access;
            $membershipId = DB::table('memberships')->insertGetId([
                'organization_id' => $invitation->organization_id, 'user_id' => $user->id, 'role' => $role->value,
                'project_access' => $projectAccess, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($projectAccess === 'selected') {
                $siteIds = DB::table('invitation_sites')->join('sites', 'sites.id', '=', 'invitation_sites.site_id')
                    ->where('invitation_sites.invitation_id', $invitation->id)->where('sites.organization_id', $invitation->organization_id)->pluck('sites.id');
                foreach ($siteIds as $siteId) {
                    DB::table('membership_sites')->insert(['membership_id' => $membershipId, 'site_id' => $siteId, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            DB::table('invitations')->where('id', $invitation->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            $this->recordAudit((int) $invitation->organization_id, (int) $user->id, 'member.joined', [
                'invitation_id' => $invitation->id, 'email' => $invitation->email, 'role' => $role->value,
            ]);

            return $user;
        });
        if (is_string($outcome)) {
            return $this->unavailable($outcome);
        }

        Auth::login($outcome);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', 'Welcome to RankPulse. Your account is ready.');
    }

    private function find(string $token): ?object
    {
        return DB::table('invitations')->where('token_hash', hash('sha256', $token))->first();
    }

    /**
     * Why an invitation cannot be used, or null when it is still valid.
     */
    private function problem(?object $invitation): ?string
    {
        return match (true) {
            $invitation === null, $invitation->revoked_at !== null => 'This invitation link is not valid. Ask the person who invited you for a new one.',
            $invitation->accepted_at !== null => 'This invitation link has already been used. Sign in with the password you chose.',
            Carbon::parse($invitation->expires_at)->isPast() => 'This invitation link has expired. Ask the person who invited you to send a new one.',
            default => null,
        };
    }

    private function unavailable(string $message): Response
    {
        return response()->view('auth.invitation-unavailable', ['message' => $message, 'signedIn' => false], 410);
    }
}
