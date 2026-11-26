@extends('layouts.app')
@section('title', 'Keywords · '.$project->name)
@section('crumb', 'Project keywords')
@section('content')
<div class="project-page-back">
    <a href="{{ route('projects.show', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="back-icon" aria-hidden="true"><path d="M12 15l-5-5 5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
        {{ $project->name }}
    </a>
    <span class="sep">/</span>
    <span>Keywords</span>
</div>

<div class="page-head">
    <div>
        <div class="eyebrow">{{ strtoupper($project->domain) }} · GOOGLE ORGANIC</div>
        <h1>Project keywords<span class="accent-dot">.</span></h1>
        <p>Google organic rankings for <strong>{{ $project->name }}</strong> across tracked markets, languages, and device profiles.</p>
    </div>
    <div class="head-actions">
        <a class="btn btn-secondary" href="{{ route('exports.csv', ['site' => $project->id]) }}" title="Download CSV for this project">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="btn-icon" aria-hidden="true"><path d="M4 14v2a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-2M10 3v10M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>
            Export CSV
        </a>
        <a class="btn btn-ghost" href="{{ route('projects.prompts.create', $project->id) }}">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="btn-icon" aria-hidden="true"><path d="M10 2l1.8 5.4L17 9.2l-5.2 1.8L10 16.4l-1.8-5.4L3 9.2l5.2-1.8L10 2z"/></svg>
            Add AI prompts
        </a>
        <a class="btn primary" href="{{ route('projects.keywords.create', $project->id) }}">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="btn-icon" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke-linecap="round"/></svg>
            Add keywords
        </a>
    </div>
</div>

<rp-navigation class="project-subnav" role="navigation" aria-label="Project sections">
    <a href="{{ route('projects.show', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-sub-icon" aria-hidden="true"><rect x="3" y="3" width="6" height="6" rx="1.5"/><rect x="11" y="3" width="6" height="6" rx="1.5"/><rect x="3" y="11" width="6" height="6" rx="1.5"/><rect x="11" y="11" width="6" height="6" rx="1.5"/></svg>
        Project home
    </a>
    <a class="active" href="{{ route('projects.keywords', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-sub-icon" aria-hidden="true"><circle cx="9" cy="9" r="6"/><path d="M14 14l4 4" stroke-linecap="round"/></svg>
        Tracked keywords
    </a>
    <a href="{{ route('projects.keywords.create', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-sub-icon" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke-linecap="round"/></svg>
        Add keywords
    </a>
    <a href="{{ route('ai.index', ['site' => $project->id]) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-sub-icon" aria-hidden="true"><path d="M10 2l1.8 5.4L17 9.2l-5.2 1.8L10 16.4l-1.8-5.4L3 9.2l5.2-1.8L10 2z"/></svg>
        AI visibility
    </a>
</rp-navigation>

<div class="context-line">
    <span class="context-pill">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="pill-cal-icon" aria-hidden="true"><rect x="3" y="4" width="14" height="13" rx="2"/><path d="M3 8h14M7 2v3M13 2v3"/></svg>
        <span>{{ $from }}</span>
        <span class="sep">→</span>
        <span>{{ $to }}</span>
    </span>
    <span class="context-meta">Google organic · Checked depth: Top {{ config('rankpulse.depth') }} · Desktop & mobile measured independently</span>
</div>

<div class="metrics">
    <div class="metric-card">
        <div class="metric-label">
            <span>Tracked combinations</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="6" height="6" rx="1.5"/><rect x="11" y="3" width="6" height="6" rx="1.5"/><rect x="3" y="11" width="6" height="6" rx="1.5"/><rect x="11" y="11" width="6" height="6" rx="1.5"/></svg>
            </span>
        </div>
        <strong>{{ $metrics['tracked'] }}</strong>
        <small>Active keywords for this project</small>
        <div class="metric-bar purple"></div>
    </div>

    <div class="metric-card">
        <div class="metric-label">
            <span>Visibility in Top {{ config('rankpulse.depth') }}</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 17l6-6 4 4 4-8M17 7h-4M17 7v4" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
        </div>
        <strong>{{ $metrics['checked'] ? round(100 * $metrics['found'] / $metrics['checked']) . '%' : '—' }}</strong>
        <small>{{ $metrics['found'] }} of {{ $metrics['checked'] }} checked combinations ranked</small>
        <div class="metric-bar teal"></div>
    </div>

    <div class="metric-card">
        <div class="metric-label">
            <span>Average position</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="7"/><circle cx="10" cy="10" r="3"/></svg>
            </span>
        </div>
        <strong>{{ $metrics['average'] ? '#' . $metrics['average'] : '—' }}</strong>
        <small>Calculated among found rankings only</small>
        <div class="metric-bar blue"></div>
    </div>

    <div class="metric-card">
        <div class="metric-label">
            <span>Rank movement</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 14l3-3 3 3M7 6l3 3 3-3" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
        </div>
        <strong class="movement-summary">
            <span class="move up" title="Keywords improved">
                <svg viewBox="0 0 16 16" fill="currentColor" class="move-arrow" aria-hidden="true"><path d="M8 3.5l4.5 5h-3v4h-3v-4h-3z"/></svg>
                {{ $metrics['improved'] }}
            </span>
            <span class="move down" title="Keywords declined">
                <svg viewBox="0 0 16 16" fill="currentColor" class="move-arrow" aria-hidden="true"><path d="M8 12.5l-4.5-5h3v-4h3v4h3z"/></svg>
                {{ $metrics['declined'] }}
            </span>
        </strong>
        <small>Movement since previous completed check</small>
        <div class="metric-bar amber"></div>
    </div>
</div>

<section class="panel project-trend">
    <div class="panel-head">
        <div>
            <div class="eyebrow">RANKING TREND</div>
            <h2>Average observed position</h2>
        </div>
        <form method="get" class="range-form">
            <input type="hidden" name="status" value="{{ $status }}">
            @if(request('search'))<input type="hidden" name="search" value="{{ request('search') }}">@endif
            @if(request('country'))<input type="hidden" name="country" value="{{ request('country') }}">@endif
            @if(request('device'))<input type="hidden" name="device" value="{{ request('device') }}">@endif
            <rp-segmented class="days-pill-group" role="group" aria-label="Trend date range">
                <button type="submit" name="days" value="7" class="days-chip {{ request('days', 30) == 7 ? 'active' : '' }}">7D</button>
                <button type="submit" name="days" value="30" class="days-chip {{ request('days', 30) == 30 ? 'active' : '' }}">30D</button>
                <button type="submit" name="days" value="90" class="days-chip {{ request('days', 30) == 90 ? 'active' : '' }}">90D</button>
            </rp-segmented>
        </form>
    </div>

    @if($trend->isEmpty())
        <div class="project-chart-empty">
            <span class="empty-chart-orb">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 17l6-6 4 4 4-8M17 7h-4M17 7v4" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <h3>{{ $metrics['tracked'] ? 'Waiting for provider checks' : 'No keywords tracked yet' }}</h3>
            <p>{{ $metrics['tracked'] ? 'Your keywords are configured. The trend chart populates automatically as scheduled provider jobs finish.' : 'Add your first keywords to begin recording historical Google positions.' }}</p>
            <a class="btn primary" href="{{ $metrics['tracked'] ? route('health') : route('projects.keywords.create', $project->id) }}">
                {{ $metrics['tracked'] ? 'Check collection health →' : 'Add keywords →' }}
            </a>
        </div>
    @else
        @php
            $plotPoints = $trend->map(function ($point, $index) use ($trend) {
                $x = $trend->count() === 1 ? 500 : 65 + 870 * $index / ($trend->count() - 1);
                $y = 26 + 173 * ($point['average'] - 1) / max(1, config('rankpulse.depth') - 1);
                return ['x' => round($x, 1), 'y' => round($y, 1), 'date' => $point['date'], 'average' => $point['average']];
            });
            $line = $plotPoints->map(fn ($point) => $point['x'] . ',' . $point['y'])->implode(' ');
        @endphp
        <div class="project-chart-wrap">
            <svg class="project-line-chart" viewBox="0 0 1000 245" role="img" aria-label="Observed average Google position over time">
                <defs>
                    <linearGradient id="project-rank-fill" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#6c66ef" stop-opacity=".22"/>
                        <stop offset="100%" stop-color="#6c66ef" stop-opacity=".01"/>
                    </linearGradient>
                    <filter id="glow" x="-20%" y="-20%" width="140%" height="140%">
                        <feDropShadow dx="0" dy="2" stdDeviation="3" flood-color="#685fe9" flood-opacity="0.35"/>
                    </filter>
                </defs>
                <!-- Grid lines -->
                <line x1="65" y1="26" x2="935" y2="26" class="chart-gridline" />
                <line x1="65" y1="108" x2="935" y2="108" class="chart-gridline" />
                <line x1="65" y1="199" x2="935" y2="199" class="chart-gridline" />
                <text x="20" y="30" class="chart-axis-label">#1</text>
                <text x="14" y="112" class="chart-axis-label">#10</text>
                <text x="14" y="203" class="chart-axis-label">#20</text>
                @if($plotPoints->count() > 1)
                    <polygon class="chart-area" points="65,220 {{ $line }} 935,220"/>
                    <polyline class="chart-line" points="{{ $line }}" filter="url(#glow)"/>
                @endif
                @foreach($plotPoints as $point)
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="5" class="chart-dot">
                        <title>{{ $point['date'] }} · average #{{ $point['average'] }}</title>
                    </circle>
                @endforeach
            </svg>
            <div class="project-chart-dates">
                <span>{{ $trend->first()['date'] }}</span>
                <span class="chart-summary-badge">{{ $trend->count() }} observed {{ $trend->count() === 1 ? 'day' : 'days' }} in range</span>
                <span>{{ $trend->last()['date'] }}</span>
            </div>
        </div>
    @endif
</section>

<section class="panel project-keyword-list">
    <div class="panel-head">
        <div>
            <div class="eyebrow">KEYWORD LIBRARY</div>
            <h2>Tracked searches <span class="badge-count">({{ $keywords->total() }})</span></h2>
        </div>
        <div class="panel-head-actions">
            @if(request('search') || request('country') || request('device') || request('status') === 'archived')
                <a href="{{ route('projects.keywords', $project->id) }}" class="btn-reset-filters">Clear filters ×</a>
            @endif
        </div>
    </div>

    <form method="get" class="filter-bar project-keyword-filters">
        <div class="search-input-wrap">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="search-icon" aria-hidden="true"><circle cx="9" cy="9" r="6"/><path d="M14 14l4 4"/></svg>
            <input name="search" value="{{ request('search') }}" placeholder="Search queries..." aria-label="Search keywords">
        </div>
        <select name="country" aria-label="Filter by country">
            <option value="">All countries</option>
            @foreach($countries as $country)
                <option value="{{ $country->country_code }}" {{ request('country') === $country->country_code ? 'selected' : '' }}>{{ $country->name }} ({{ $country->country_code }})</option>
            @endforeach
        </select>
        <select name="device" aria-label="Filter by device">
            <option value="">All devices</option>
            <option value="desktop" {{ request('device') === 'desktop' ? 'selected' : '' }}>Desktop only</option>
            <option value="mobile" {{ request('device') === 'mobile' ? 'selected' : '' }}>Mobile only</option>
        </select>
        <select name="status" aria-label="Tracking status">
            <option value="current" {{ $status === 'current' ? 'selected' : '' }}>Active keywords</option>
            <option value="archived" {{ $status === 'archived' ? 'selected' : '' }}>Archived</option>
        </select>
        <input type="hidden" name="days" value="{{ request('days', 30) }}">
        <button class="btn btn-secondary btn-filter" type="submit">Filter</button>
    </form>

    @if($keywords->isEmpty())
        <div class="empty-state">
            <div class="empty-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
            </div>
            <h3>No keywords match your filter</h3>
            <p>{{ $status === 'archived' ? 'No archived keywords match the selected criteria.' : 'Add keywords to this project or adjust your filters above.' }}</p>
            <a class="btn primary" href="{{ route('projects.keywords.create', $project->id) }}">Add keywords to project →</a>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Keyword phrase</th>
                        <th scope="col">Market</th>
                        <th scope="col">Device</th>
                        <th scope="col">Observed Rank</th>
                        <th scope="col">Movement</th>
                        <th scope="col">Collection State</th>
                        <th scope="col">Last Check</th>
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($keywords as $keyword)
                        <tr>
                            <td>
                                <a class="row-title" href="{{ route('keywords.show', $keyword->id) }}">{{ $keyword->term }}</a>
                                <small class="row-sub">{{ $project->domain }}</small>
                            </td>
                            <td>
                                <span class="country-tag">{{ $keyword->country_code }}</span>
                                <span class="lang-tag">{{ strtoupper($keyword->language_code) }}</span>
                            </td>
                            <td>
                                <span class="device-badge {{ $keyword->device }}">
                                    @if($keyword->device === 'desktop')
                                        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" class="badge-icon" aria-hidden="true"><rect x="1" y="2" width="14" height="9" rx="1.5"/><path d="M6 14h4M8 11v3"/></svg>
                                        Desktop
                                    @else
                                        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" class="badge-icon" aria-hidden="true"><rect x="4" y="1" width="8" height="14" rx="2"/><circle cx="8" cy="12" r="0.8" fill="currentColor"/></svg>
                                        Mobile
                                    @endif
                                </span>
                            </td>
                            <td>
                                @if($keyword->latest?->position)
                                    <span class="rank-badge rank-top">
                                        #{{ $keyword->latest->position }}
                                    </span>
                                @elseif($keyword->latest)
                                    <span class="status neutral" title="Checked top {{ $keyword->latest->depth }}, not ranked">
                                        Outside top {{ $keyword->latest->depth }}
                                    </span>
                                @else
                                    <span class="status waiting">Waiting check</span>
                                @endif
                            </td>
                            <td>
                                @if($keyword->movement === null)
                                    <span class="muted">—</span>
                                @elseif($keyword->movement > 0)
                                    <span class="move up" title="Moved up {{ $keyword->movement }} positions">
                                        ↑ {{ $keyword->movement }}
                                    </span>
                                @elseif($keyword->movement < 0)
                                    <span class="move down" title="Dropped {{ abs($keyword->movement) }} positions">
                                        ↓ {{ abs($keyword->movement) }}
                                    </span>
                                @else
                                    <span class="move flat" title="No change in position">—</span>
                                @endif
                            </td>
                            <td>
                                @if($keyword->archived_at)
                                    <span class="status neutral">Archived</span>
                                @elseif(!$keyword->active)
                                    <span class="status waiting">Paused</span>
                                @else
                                    <span class="status {{ $keyword->collection?->status === 'completed' ? 'found' : ($keyword->collection?->status === 'failed' || $keyword->collection?->status === 'submission_unknown' ? 'failed' : 'waiting') }}">
                                        <span class="status-indicator-dot"></span>
                                        {{ $keyword->collection?->status ? str_replace('_', ' ', ucfirst($keyword->collection->status)) : 'Waiting' }}
                                    </span>
                                @endif
                            </td>
                            <td class="muted">
                                {{ $keyword->latest?->completed_at ? \Carbon\Carbon::parse($keyword->latest->completed_at)->format('M j, Y H:i') : 'Pending first run' }}
                            </td>
                            <td class="row-actions-cell">
                                <a href="{{ route('keywords.show', $keyword->id) }}" class="btn-view-detail" title="View historical rankings & SERP evidence">
                                    History →
                                </a>
                                @unless($keyword->archived_at)
                                    <a href="{{ route('projects.keywords.edit', [$project->id, $keyword->id]) }}" class="btn-view-detail" title="Edit this keyword">Edit</a>
                                @endunless
                                <form method="post" action="{{ route('projects.keywords.destroy', [$project->id, $keyword->id]) }}" data-confirm-delete="{{ $keyword->term }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-view-detail btn-row-delete" title="Permanently delete this keyword and its ranking history">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $keywords->links() }}</div>
    @endif
</section>

<div class="project-footer-note">
    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="info-note-icon" aria-hidden="true"><circle cx="10" cy="10" r="8"/><path d="M10 9v5M10 6h.01" stroke-linecap="round"/></svg>
    <span>A missing rank means the site was outside the checked top {{ config('rankpulse.depth') }} in a completed result. Pending or failed checks are never treated as missing ranks.</span>
</div>

<script>
document.querySelectorAll('form[data-confirm-delete]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!confirm(`Delete "${form.dataset.confirmDelete}"? Its ranking history will be permanently removed. This cannot be undone.`)) {
            event.preventDefault();
        }
    });
});
</script>
@endsection
