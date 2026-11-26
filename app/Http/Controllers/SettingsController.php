<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $org = $this->access($request)->org;

        return view('workspace.settings', compact('org'));
    }

    public function profile(Request $request): RedirectResponse
    {
        $access = $this->access($request);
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
        $this->recordAudit($access->org->id, $user->id, 'profile.updated');

        return back()->with('success', 'Profile updated.');
    }

    public function password(Request $request): RedirectResponse
    {
        $access = $this->access($request);
        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        $request->user()->update(['password' => $data['password']]);
        $request->session()->regenerate();
        $this->recordAudit($access->org->id, $request->user()->id, 'password.changed');

        return back()->with('success', 'Password changed.');
    }

    public function workspace(Request $request): RedirectResponse
    {
        $access = $this->access($request);
        $data = $request->validate(['organization_name' => ['required', 'string', 'max:120']]);
        DB::table('organizations')->where('id', $access->org->id)->update(['name' => $data['organization_name'], 'updated_at' => now()]);
        $this->recordAudit($access->org->id, $request->user()->id, 'workspace.renamed');

        return back()->with('success', 'Workspace name updated.');
    }
}
