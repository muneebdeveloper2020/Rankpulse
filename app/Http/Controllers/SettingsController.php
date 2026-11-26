<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    private function membership(Request $request): object
    {
        $membership = DB::table('memberships')->join('organizations', 'organizations.id', '=', 'memberships.organization_id')
            ->where('memberships.user_id', $request->user()->id)
            ->select('memberships.role', 'organizations.id as organization_id', 'organizations.name as organization_name', 'organizations.combination_limit')
            ->first();
        abort_unless($membership, 403);

        return $membership;
    }

    public function index(Request $request): View
    {
        $membership = $this->membership($request);
        $org = (object) ['id' => $membership->organization_id, 'name' => $membership->organization_name, 'combination_limit' => $membership->combination_limit];

        return view('workspace.settings', compact('membership', 'org'));
    }

    public function profile(Request $request): RedirectResponse
    {
        $membership = $this->membership($request);
        $user = $request->user();
        $request->merge(['email' => strtolower((string) $request->input('email'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);
        $email = $data['email'];
        if ($email !== $user->email) {
            $request->validate(['current_password' => ['required', 'current_password:web']]);
        }
        $user->update(['name' => $data['name'], 'email' => $email]);
        $this->audit($membership->organization_id, $user->id, 'profile.updated');

        return back()->with('success', 'Profile updated.');
    }

    public function password(Request $request): RedirectResponse
    {
        $membership = $this->membership($request);
        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        $request->user()->update(['password' => $data['password']]);
        $request->session()->regenerate();
        $this->audit($membership->organization_id, $request->user()->id, 'password.changed');

        return back()->with('success', 'Password changed.');
    }

    public function workspace(Request $request): RedirectResponse
    {
        $membership = $this->membership($request);
        abort_unless($membership->role === 'owner', 403);
        $data = $request->validate(['organization_name' => ['required', 'string', 'max:120']]);
        DB::table('organizations')->where('id', $membership->organization_id)->update(['name' => $data['organization_name'], 'updated_at' => now()]);
        $this->audit($membership->organization_id, $request->user()->id, 'workspace.renamed');

        return back()->with('success', 'Workspace name updated.');
    }

    private function audit(int $organizationId, int $userId, string $event): void
    {
        DB::table('audit_events')->insert([
            'organization_id' => $organizationId, 'user_id' => $userId,
            'event' => $event, 'metadata' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
