@if($access->can(\App\Services\Access\WorkspaceAccess::ManageTeam))
<rp-navigation class="project-subnav" role="navigation" aria-label="Settings sections">
    <a class="{{ request()->routeIs('settings') ? 'active' : '' }}" href="{{ route('settings') }}">Account &amp; workspace</a>
    <a class="{{ request()->routeIs('settings.team*') ? 'active' : '' }}" href="{{ route('settings.team') }}">Team &amp; Access</a>
</rp-navigation>
@endif
