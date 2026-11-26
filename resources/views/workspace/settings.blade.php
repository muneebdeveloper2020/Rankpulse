@extends('layouts.app')
@section('title', 'Settings')
@section('crumb', 'Settings')
@section('content')
<div class="page-head"><div><div class="eyebrow">WORKSPACE & ACCOUNT</div><h1>Your settings<span class="accent-dot">.</span></h1><p>Manage your identity and the workspace shown in reports.</p></div></div>
@include('workspace.settings-tabs')
<div class="section-grid">
    <section class="detail-stack">
        <div class="panel pad">
            <div class="eyebrow">YOUR PROFILE</div><h2 style="font-size:17px">Account details</h2>
            <form method="post" action="{{ route('settings.profile') }}" class="form-grid" style="margin-top:18px">@csrf @method('PATCH')
                <label class="field">Name<input name="name" value="{{ old('name', auth()->user()->name) }}" maxlength="120" required></label>
                <label class="field">Email<input name="email" type="email" value="{{ old('email', auth()->user()->email) }}" maxlength="255" required></label>
                <label class="field span-2">Current password <small class="helper">Required only when changing your email address.</small><input name="current_password" type="password" autocomplete="current-password"></label>
                <div class="form-actions"><button class="btn primary" type="submit">Save profile</button></div>
            </form>
        </div>
        <div class="panel pad">
            <div class="eyebrow">SECURITY</div><h2 style="font-size:17px">Change password</h2>
            <form method="post" action="{{ route('settings.password') }}" class="form-grid" style="margin-top:18px">@csrf @method('PATCH')
                <label class="field span-2">Current password<input name="current_password" type="password" autocomplete="current-password" required></label>
                <label class="field">New password<input name="password" type="password" autocomplete="new-password" minlength="12" required></label>
                <label class="field">Confirm new password<input name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required></label>
                <div class="form-actions"><button class="btn primary" type="submit">Change password</button></div>
            </form>
        </div>
    </section>
    <aside class="detail-stack">
        <div class="panel pad">
            <div class="eyebrow">WORKSPACE</div><h2 style="font-size:17px">Report identity</h2>
            <p class="muted" style="font-size:11px;line-height:1.7;margin:9px 0 18px">This name appears in your workspace and PDF reports.</p>
            @if($access->can(\App\Services\Access\WorkspaceAccess::ManageWorkspace))
                <form method="post" action="{{ route('settings.workspace') }}">@csrf @method('PATCH')
                    <label class="field">Workspace name<input name="organization_name" value="{{ old('organization_name', $org->name) }}" maxlength="120" required></label>
                    <button class="btn primary full" style="margin-top:17px" type="submit">Save workspace</button>
                </form>
            @else
                <p>{{ $org->name }}</p><p class="helper">Only a workspace owner can change its name.</p>
            @endif
        </div>
        <div class="panel pad"><div class="eyebrow">PLAN USAGE</div><h2 style="font-size:17px">Tracking capacity</h2><p class="helper">Your workspace can track up to {{ number_format($org->combination_limit) }} keyword, site, market, language, and device combinations.</p><a class="text-link" href="{{ route('health') }}">See current usage →</a></div>
    </aside>
</div>
@endsection
