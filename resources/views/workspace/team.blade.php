@extends('layouts.app')
@section('title', 'Team & Access')
@section('crumb', 'Team & Access')
@section('content')
<div class="page-head"><div><div class="eyebrow">WORKSPACE &amp; ACCOUNT</div><h1>Team &amp; Access<span class="accent-dot">.</span></h1><p>Choose who can open this workspace, what they can do, and which projects they see.</p></div></div>
@include('workspace.settings-tabs')

<section class="panel">
    <div class="panel-head"><div><div class="eyebrow">PEOPLE</div><h2>Members and invitations</h2></div><span class="helper">{{ $members->count() }} {{ $members->count() === 1 ? 'member' : 'members' }} · {{ $invitations->count() }} {{ $invitations->count() === 1 ? 'invitation' : 'invitations' }}</span></div>
    <div class="table-wrap">
        <table class="team-table">
            <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Project access</th><th>Invitation status</th><th>Actions</th></tr></thead>
            <tbody>
                @foreach($members as $member)
                    <tr>
                        <td class="row-title">{{ $member->name }}@if($member->user_id === auth()->id()) <span class="muted">(you)</span>@endif</td>
                        <td>{{ $member->email }}</td>
                        <td>{{ $member->role_enum->label() }}</td>
                        <td>{{ $member->access_label }}</td>
                        <td><span class="status found">Active</span></td>
                        <td>
                            @if(! $member->manageable)
                                <span class="muted">—</span>
                            @elseif($member->is_last_owner)
                                <span class="muted">Last Owner · cannot be removed or demoted</span>
                            @else
                                <div class="team-actions">
                                    <details class="team-edit">
                                        <summary class="btn btn-sm">Edit</summary>
                                        <form method="post" action="{{ route('settings.team.members.update', $member->id) }}">
                                            @csrf @method('PATCH')
                                            @include('workspace.team-access-fields', ['selectedRole' => $member->role_enum->value, 'selectedAccess' => $member->project_access, 'selectedSites' => $member->site_ids])
                                            <button class="btn primary btn-sm" type="submit">Save access</button>
                                        </form>
                                    </details>
                                    <form method="post" action="{{ route('settings.team.members.destroy', $member->id) }}" data-confirm="Remove {{ $member->name }}? They lose access immediately." onsubmit="return confirm(this.dataset.confirm)">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm" type="submit">Remove</button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
                @foreach($invitations as $invitation)
                    <tr>
                        <td class="row-title">{{ $invitation->name }}</td>
                        <td>{{ $invitation->email }}</td>
                        <td>{{ $invitation->role_enum->label() }}</td>
                        <td>{{ $invitation->access_label }}</td>
                        <td>
                            <span class="status {{ $invitation->status === 'Invited' ? 'waiting' : 'failed' }}">{{ $invitation->status }}</span>
                            <span class="helper">{{ $invitation->status === 'Expired' ? 'Expired' : 'Expires' }} {{ \Illuminate\Support\Carbon::parse($invitation->expires_at)->format('M j, Y H:i') }}</span>
                        </td>
                        <td>
                            @if($invitation->manageable)
                                <div class="team-actions">
                                    <form method="post" action="{{ route('settings.team.invitations.resend', $invitation->id) }}">@csrf<button class="btn btn-sm" type="submit">Resend</button></form>
                                    <form method="post" action="{{ route('settings.team.invitations.revoke', $invitation->id) }}">@csrf @method('DELETE')<button class="btn btn-sm" type="submit">Revoke</button></form>
                                </div>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<div class="section-grid" style="margin-top:18px">
    <section class="detail-stack">
        <div class="panel pad">
            <div class="eyebrow">NEW MEMBER</div><h2 style="font-size:17px">Invite someone</h2>
            <p class="helper">They receive a single-use link that expires after {{ \App\Http\Controllers\TeamController::InvitationDays }} days, and choose their own password.</p>
            <form method="post" action="{{ route('settings.team.invite') }}" style="margin-top:16px">
                @csrf
                <div class="form-grid">
                    <label class="field">Name<input name="name" value="{{ old('name') }}" maxlength="120" required></label>
                    <label class="field">Email<input name="email" type="email" value="{{ old('email') }}" maxlength="255" required></label>
                </div>
                @include('workspace.team-access-fields', ['selectedRole' => old('role', 'analyst'), 'selectedAccess' => old('project_access', 'all'), 'selectedSites' => array_map('intval', (array) old('site_ids', []))])
                <button class="btn primary" type="submit">Send invitation</button>
            </form>
        </div>
        <div class="panel pad">
            <div class="eyebrow">AUDIT LOG</div><h2 style="font-size:17px">Recent access changes</h2>
            @forelse($activity as $event)
                <div class="team-activity"><span>{{ $event->description }}</span><small>{{ $event->actor_name ?? 'Deleted user' }} · {{ \Illuminate\Support\Carbon::parse($event->created_at)->format('M j, Y H:i') }}</small></div>
            @empty
                <p class="helper">Invitations, role changes, and removals appear here.</p>
            @endforelse
        </div>
    </section>
    <aside class="detail-stack">
        <div class="panel pad">
            <div class="eyebrow">ROLES</div><h2 style="font-size:17px">What each role can do</h2>
            @foreach(\App\Services\Access\Role::cases() as $role)
                <div class="team-activity"><span><strong>{{ $role->label() }}</strong></span><small>{{ $role->summary() }}</small></div>
            @endforeach
        </div>
    </aside>
</div>
@endsection
