<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f8fa">
    <title>@yield('title', 'Overview') · RankPulse</title>
    <link rel="stylesheet" href="{{ asset('css/rankpulse.css') }}">
    <link rel="stylesheet" href="{{ asset('css/trend.css') }}">
    <link rel="stylesheet" href="{{ asset('css/projects.css') }}">
    <link rel="stylesheet" href="{{ asset('css/ui-components.css') }}">
    <script src="{{ asset('js/ui-components.js') }}" defer></script>
</head>
<body>
@php
    $navProjects = $access->sites()->orderBy('name')->get();
    $activeProject = $project ?? $navProjects->firstWhere('id', (int) request()->query('site'));
    $canCreateProjects = $access->can(\App\Services\Access\WorkspaceAccess::CreateProjects);
    $liveDue = !request()->routeIs('grids.*') && $canEdit && \App\Services\Serp\ProviderConfig::answersImmediately() ? app(\App\Services\RankCollectionService::class)->dueCount($org->id, $access->scopeSites()) : 0;
@endphp
<rp-app-shell class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-head">
            <a class="brand" href="{{ route('dashboard') }}" aria-label="RankPulse overview" title="RankPulse overview">
                <span class="brand-mark">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" class="brand-svg" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 3v18M3 12h18"/></svg>
                </span>
                <span>rank<span class="brand-light">pulse</span><small>Search intelligence</small></span>
            </a>
            <button class="sidebar-collapse" type="button" aria-controls="sidebar" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="2.5" y="3" width="15" height="14" rx="2"/><path d="M7 3v14M13 7l-3 3 3 3" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </div>
        <div class="workspace-label">{{ $activeProject ? 'CURRENT PROJECT' : 'WORKSPACE' }}</div>
        <details class="workspace-switcher">
            <summary class="workspace-chip" aria-label="Switch project" title="Switch project">
                @if($activeProject)
                    <x-site-image :site="$activeProject" class="workspace-avatar" />
                @else
                    <span class="workspace-avatar">{{ strtoupper(mb_substr($org->name, 0, 1)) }}</span>
                @endif
                <span class="workspace-name">{{ $activeProject?->name ?? $org->name }}<small>{{ $activeProject?->domain ?? 'All projects' }}</small></span>
                <svg viewBox="0 0 20 20" fill="currentColor" class="chevron" aria-hidden="true"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
            </summary>
            <div class="workspace-options">
                <span>SWITCH PROJECT</span>
                <a href="{{ route('dashboard') }}">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-icon" aria-hidden="true"><rect x="3" y="3" width="6" height="6" rx="1.5"/><rect x="11" y="3" width="6" height="6" rx="1.5"/><rect x="3" y="11" width="6" height="6" rx="1.5"/><rect x="11" y="11" width="6" height="6" rx="1.5"/></svg>
                    <span>All projects overview</span>
                </a>
                @foreach($navProjects as $navProject)
                    <a href="{{ route('projects.show', $navProject->id) }}" class="{{ $activeProject?->id === $navProject->id ? 'selected' : '' }}">
                        <x-site-image :site="$navProject" class="switcher-dot" />
                        <span>{{ $navProject->name }}<small>{{ $navProject->domain }}</small></span>
                    </a>
                @endforeach
                @if($canCreateProjects)
                <button class="switcher-add" type="button" aria-haspopup="dialog" aria-controls="project-create-dialog">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="nav-icon" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke-linecap="round"/></svg>
                    <span>Add New URL</span>
                </button>
                @endif
            </div>
        </details>

        <rp-navigation class="side-nav" role="navigation" aria-label="Primary navigation">
            <div class="nav-label">ANALYZE</div>
            <a class="nav-link {{ request()->routeIs('dashboard','projects.show') ? 'active' : '' }}" href="{{ $activeProject ? route('projects.show', $activeProject->id) : route('dashboard') }}" title="Overview">
                <span class="nav-icon"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="6" height="6" rx="1.5"/><rect x="11" y="3" width="6" height="6" rx="1.5"/><rect x="3" y="11" width="6" height="6" rx="1.5"/><rect x="11" y="11" width="6" height="6" rx="1.5"/></svg></span>
                <span>Overview</span>
            </a>
            <a class="nav-link {{ request()->routeIs('keywords*','projects.keywords*') ? 'active' : '' }}" href="{{ $activeProject ? route('projects.keywords', $activeProject->id) : route('keywords') }}" title="Keywords">
                <span class="nav-icon"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="9" cy="9" r="6"/><path d="M14 14l4 4" stroke-linecap="round"/></svg></span>
                <span>Keywords</span>
            </a>
            @if($gridProject = $activeProject ?? $navProjects->first())
            <a class="nav-link {{ request()->routeIs('grids.*') ? 'active' : '' }}" href="{{ route('grids.index',$gridProject->id) }}" title="Local grids">
                <span class="nav-icon"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.65" aria-hidden="true"><path d="M17 8c0 5-7 10-7 10S3 13 3 8a7 7 0 1 1 14 0Z"/><circle cx="10" cy="8" r="2.4"/></svg></span>
                <span>Local grids</span>
            </a>
            @endif
            <a class="nav-link {{ request()->routeIs('ai.*','projects.prompts*') ? 'active' : '' }}" href="{{ route('ai.index', $activeProject ? ['site' => $activeProject->id] : []) }}" title="AI visibility">
                <span class="nav-icon"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 2l1.8 5.4L17 9.2l-5.2 1.8L10 16.4l-1.8-5.4L3 9.2l5.2-1.8L10 2z"/></svg></span>
                <span>AI visibility</span>
            </a>
            <a class="nav-link {{ request()->routeIs('sites*') ? 'active' : '' }}" href="{{ route('sites') }}" title="Projects &amp; competitors">
                <span class="nav-icon"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="14" height="14" rx="2"/><path d="M3 8h14M8 3v14"/></svg></span>
                <span>Projects & competitors</span>
            </a>

            <div class="nav-label gap">MANAGE</div>
            <a class="nav-link {{ request()->routeIs('reports*') ? 'active' : '' }}" href="{{ route('reports') }}" title="Reports">
                <span class="nav-icon"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 4v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2zM7 7h6M7 11h6M7 15h4"/></svg></span>
                <span>Reports</span>
            </a>
            <a class="nav-link {{ request()->routeIs('health') ? 'active' : '' }}" href="{{ route('health') }}" title="Collection health">
                <span class="nav-icon"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10" cy="10" r="8"/><path d="M10 6v4l2.5 2.5" stroke-linecap="round"/></svg></span>
                <span>Collection health</span>
            </a>
            <a class="nav-link {{ request()->routeIs('settings*') ? 'active' : '' }}" href="{{ route('settings') }}" title="Settings">
                <span class="nav-icon"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10" cy="10" r="3"/><path d="M16 10a6 6 0 0 1-.2 1.5l1.6 1.3-1.4 2.4-2-.8a6 6 0 0 1-1.3.8l-.3 2.1h-2.8l-.3-2.1a6 6 0 0 1-1.3-.8l-2 .8-1.4-2.4 1.6-1.3A6 6 0 0 1 4 10c0-.5.1-1 .2-1.5L2.6 7.2l1.4-2.4 2 .8c.4-.3.9-.6 1.3-.8L7.6 2.7h2.8l.3 2.1c.4.2.9.5 1.3.8l2-.8 1.4 2.4-1.6 1.3c.1.5.2 1 .2 1.5z"/></svg></span>
                <span>Settings</span>
            </a>
            <a class="nav-link" href="{{ route('exports.csv') }}" title="Export data">
                <span class="nav-icon"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 14v2a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-2M10 3v10M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                <span>Export data</span>
            </a>
        </rp-navigation>

        <div class="sidebar-bottom">
            <div class="help-card">
                <span class="help-dot"></span>
                <strong>Clear data, clear decisions.</strong>
                <p>Rankings only appear after a successful provider check.</p>
            </div>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button class="profile" type="submit" aria-label="Sign out" title="Sign out">
                    <span class="profile-avatar">{{ strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    <span>{{ auth()->user()->name }}<small>{{ $access->role->label() }} · Sign out</small></span>
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="profile-arrow" aria-hidden="true"><path d="M6 14l8-8M6 6h8v8"/></svg>
                </button>
            </form>
        </div>
    </aside>

    <div class="sidebar-backdrop" aria-hidden="true"></div>

    <div class="main-area">
        <header class="topbar">
            <button class="mobile-menu" type="button" aria-label="Toggle navigation" aria-controls="sidebar" aria-expanded="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round"/></svg>
            </button>
            <div class="breadcrumb">Workspace <span>›</span> <strong>@yield('crumb', 'Overview')</strong></div>
            <div class="topbar-right">
                <span class="live-indicator {{ \App\Services\Serp\ProviderConfig::configured() ? '' : 'pending' }}">
                    <i></i> {{ \App\Services\Serp\ProviderConfig::configured() ? 'Provider configured' : 'Provider setup pending' }}
                </span>
                <span class="top-avatar">{{ strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            </div>
        </header>
        <main class="content">
            @if(session('success')) <div class="notice success" role="status">{{ session('success') }}</div> @endif
            @if($errors->any()) <div class="notice error" role="alert"><strong>Please check your input.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif
            @if($liveDue > 0)
                <div class="notice loading" id="live-collection" role="status" aria-live="polite" data-url="{{ route('collection.run') }}" data-token="{{ csrf_token() }}" data-health="{{ route('health') }}">
                    <span class="notice-spinner" aria-hidden="true"></span>
                    <span data-live-text>Checking {{ $liveDue }} {{ $liveDue === 1 ? 'keyword' : 'keywords' }} against live Google results&hellip;</span>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</rp-app-shell>
@if($canCreateProjects)
<dialog class="project-create-dialog" id="project-create-dialog" aria-labelledby="project-create-title" data-open-on-errors="{{ old('project_modal') ? 'true' : 'false' }}">
    <div class="project-dialog-head">
        <span class="project-dialog-icon" aria-hidden="true">+</span>
        <button class="project-dialog-close" type="button" aria-label="Close Add New URL" data-dialog-close>×</button>
    </div>
    <h2 id="project-create-title">Add New URL</h2>
    <p>Add a website to this workspace, then choose keywords, AI prompts, or both.</p>
    <form method="post" action="{{ route('sites.add') }}">
        @csrf
        <input type="hidden" name="project_modal" value="1">
        <rp-field>
            <label class="field" for="project-modal-name">Project name
                <input id="project-modal-name" name="name" value="{{ old('project_modal') ? old('name') : '' }}" placeholder="My client website" required maxlength="120" autocomplete="organization">
            </label>
            @if(old('project_modal')) @error('name') <small class="project-dialog-error">{{ $message }}</small> @enderror @endif
        </rp-field>
        <rp-field>
            <label class="field" for="project-modal-domain">Website URL or domain
                <input id="project-modal-domain" name="domain" value="{{ old('project_modal') ? old('domain') : '' }}" placeholder="https://example.com" required maxlength="255" inputmode="url" autocomplete="url">
            </label>
            @if(old('project_modal')) @error('domain') <small class="project-dialog-error">{{ $message }}</small> @enderror @endif
        </rp-field>
        <div class="project-dialog-actions">
            <button class="btn" type="button" data-dialog-close>Cancel</button>
            <button class="btn primary" type="submit">Create project <span aria-hidden="true">→</span></button>
        </div>
    </form>
</dialog>
@endif
@if($liveDue > 0)
<script>
(() => {
    const box = document.getElementById('live-collection');
    if (!box) { return; }
    const text = box.querySelector('[data-live-text]');
    const total = {{ (int) $liveDue }};
    const stop = (message, failed) => {
        box.classList.remove('loading');
        if (failed) { box.classList.add('error'); }
        box.querySelector('.notice-spinner')?.remove();
        text.textContent = message + ' ';
        const link = document.createElement('a');
        link.className = 'text-link';
        link.href = box.dataset.health;
        link.textContent = 'Open Collection health';
        text.append(link);
    };
    const run = async () => {
        let remaining = total, done = 0, idle = 0;
        for (let round = 0; round < 120 && remaining > 0; round++) {
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 125000);
            let response;
            try {
                response = await fetch(box.dataset.url, { method: 'POST', credentials: 'same-origin', signal: controller.signal, headers: { 'X-CSRF-TOKEN': box.dataset.token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            } finally {
                clearTimeout(timer);
            }
            const data = await response.json().catch(() => ({}));
            if (!response.ok) { throw new Error(data.message || 'Live collection failed.'); }
            done += (data.completed || 0);
            const moved = (data.submitted || 0) + (data.completed || 0) + (data.failed || 0) > 0 || data.remaining < remaining;
            idle = moved ? 0 : idle + 1;
            remaining = data.remaining ?? 0;
            if (data.busy) { await new Promise(resolve => setTimeout(resolve, 3000)); }
            if (idle >= (data.busy ? 20 : 2)) { break; }
            text.textContent = 'Checking live Google results… ' + done + ' of ' + total + ' completed';
        }
        if (done > 0) { window.location.reload(); return; }
        stop('No live checks could be completed right now.', false);
    };
    run().catch(error => stop(error.name === 'AbortError' ? 'The live check took too long and was stopped.' : (error.message || 'Live collection failed.'), true));
})();
</script>
@endif
</body>
</html>
