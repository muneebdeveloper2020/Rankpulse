<div class="team-access" data-team-access>
    <label class="field">Role
        <select name="role" required>
            @foreach($assignableRoles as $role)
                <option value="{{ $role->value }}" data-all-projects="{{ $role->seesAllProjects() ? '1' : '0' }}" {{ $selectedRole === $role->value ? 'selected' : '' }}>{{ $role->label() }}</option>
            @endforeach
        </select>
    </label>
    <fieldset class="team-projects">
        <legend>Project access</legend>
        <p class="helper team-all-note">Owners and Administrators always see all projects.</p>
        <label class="team-choice team-scope"><input type="radio" name="project_access" value="all" {{ $selectedAccess !== 'selected' ? 'checked' : '' }}> All projects</label>
        <label class="team-choice team-scope"><input type="radio" name="project_access" value="selected" {{ $selectedAccess === 'selected' ? 'checked' : '' }}> Selected projects</label>
        <div class="team-site-list">
            @forelse($sites as $site)
                <label class="team-choice"><input type="checkbox" name="site_ids[]" value="{{ $site->id }}" {{ in_array((int) $site->id, $selectedSites, true) ? 'checked' : '' }}> <span>{{ $site->name }} <small>{{ $site->domain }}</small></span></label>
            @empty
                <p class="helper">No projects yet.</p>
            @endforelse
        </div>
    </fieldset>
</div>
