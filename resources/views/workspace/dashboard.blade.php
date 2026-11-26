@extends('layouts.app')
@section('title', 'Overview')
@section('crumb', 'Overview')
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">PERFORMANCE OVERVIEW</div>
        <h1>Your search landscape<span class="accent-dot">.</span></h1>
        <p>Google organic rankings across all tracked projects and markets. Every metric is tied to a completed provider task.</p>
    </div>
    <div class="head-actions">
        <form method="get" class="range-form">
            <rp-segmented class="days-pill-group" role="group" aria-label="Date range selector">
                <button type="submit" name="days" value="7" class="days-chip {{ request('days', 30) == 7 ? 'active' : '' }}">7D</button>
                <button type="submit" name="days" value="30" class="days-chip {{ request('days', 30) == 30 ? 'active' : '' }}">30D</button>
                <button type="submit" name="days" value="90" class="days-chip {{ request('days', 30) == 90 ? 'active' : '' }}">90D</button>
            </rp-segmented>
        </form>
        @if(! $canEdit)
        @elseif($sites->count() === 1)
            <a class="btn primary" href="{{ route('projects.keywords.create', $sites->first()->id) }}">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="btn-icon" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke-linecap="round"/></svg>
                Add keywords
            </a>
        @else
            <a class="btn primary" href="{{ route('sites') }}">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="btn-icon" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke-linecap="round"/></svg>
                Choose project
            </a>
        @endif
    </div>
</div>

<div class="context-line">
    <span class="context-pill">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="pill-cal-icon" aria-hidden="true"><rect x="3" y="4" width="14" height="13" rx="2"/><path d="M3 8h14M7 2v3M13 2v3"/></svg>
        <span>{{ $from }}</span>
        <span class="sep">→</span>
        <span>{{ $to }}</span>
    </span>
    <span class="context-meta">Top {{ config('rankpulse.depth') }} organic Google results · Desktop & mobile measured independently</span>
</div>

<div class="metrics">
    <div class="metric-card">
        <div class="metric-label">
            <span>Tracked combinations</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="6" height="6" rx="1.5"/><rect x="11" y="3" width="6" height="6" rx="1.5"/><rect x="3" y="11" width="6" height="6" rx="1.5"/><rect x="11" y="11" width="6" height="6" rx="1.5"/></svg>
            </span>
        </div>
        <strong>{{ number_format($metrics['tracked']) }}</strong>
        <small>Keyword × site × location × language × device</small>
        <div class="metric-bar purple"></div>
    </div>

    <div class="metric-card">
        <div class="metric-label">
            <span>Found in top {{ config('rankpulse.depth') }}</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 17l6-6 4 4 4-8M17 7h-4M17 7v4" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
        </div>
        <strong>{{ $metrics['found_percent'] === null ? '—' : $metrics['found_percent'].'%' }}</strong>
        <small>{{ $metrics['checked'] ? $metrics['found'].' of '.$metrics['checked'].' successfully checked combinations' : 'Waiting for first completed check' }}</small>
        <div class="metric-bar teal"></div>
    </div>

    <div class="metric-card">
        <div class="metric-label">
            <span>Average observed rank</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="7"/><circle cx="10" cy="10" r="3"/></svg>
            </span>
        </div>
        <strong>{{ $metrics['average_rank'] ? '#' . $metrics['average_rank'] : '—' }}</strong>
        <small>Among found combinations only</small>
        <div class="metric-bar blue"></div>
    </div>

    <div class="metric-card">
        <div class="metric-label">
            <span>Checks in progress</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="8"/><path d="M10 6v4l2.5 2.5" stroke-linecap="round"/></svg>
            </span>
        </div>
        <strong>{{ $metrics['pending'] }}</strong>
        <small>Submitted or awaiting provider results</small>
        <div class="metric-bar amber"></div>
    </div>
</div>

<div class="section-grid">
    <section class="panel panel-main">
        <div class="panel-head">
            <div>
                <div class="eyebrow">RANKING ACTIVITY</div>
                <h2>Tracked searches</h2>
            </div>
            <a class="text-link" href="{{ route('keywords') }}">
                <span>View all keywords</span>
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="arrow-icon" aria-hidden="true"><path d="M5 10h10M11 6l4 4-4 4"/></svg>
            </a>
        </div>

        @if($keywords->isEmpty())
            <div class="empty-state">
                <div class="empty-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                </div>
                <h3>Start tracking your search visibility</h3>
                <p>Create a project site and add your focus keywords. Observed rankings appear as soon as scheduled provider jobs finish.</p>
                @if($canEdit)
                <a class="btn primary" href="{{ route('sites') }}">Set up your first project →</a>
                @endif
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
                            <th scope="col">Last Check</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($keywords->take(12) as $keyword)
                            <tr>
                                <td>
                                    <a class="row-title" href="{{ route('keywords.show', $keyword->id) }}">{{ $keyword->term }}</a>
                                    <small class="row-sub">{{ $keyword->site_name }}</small>
                                </td>
                                <td>
                                    <span class="country-tag">{{ $keyword->country_code }}</span>
                                    <span class="muted">{{ $keyword->country_name }}</span>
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
                                    @if($keyword->current && $keyword->current->position)
                                        <span class="rank-badge rank-top">#{{ $keyword->current->position }}</span>
                                    @elseif($keyword->current)
                                        <span class="status neutral" title="Checked top {{ $keyword->current->depth }}, not found">
                                            Outside top {{ $keyword->current->depth }}
                                        </span>
                                    @else
                                        <span class="status waiting">Waiting</span>
                                    @endif
                                </td>
                                <td>
                                    @if($keyword->movement === null)
                                        <span class="muted">—</span>
                                    @elseif($keyword->movement > 0)
                                        <span class="move up" title="Moved up {{ $keyword->movement }} positions">
                                            <svg viewBox="0 0 16 16" fill="currentColor" class="move-arrow" aria-hidden="true"><path d="M8 3.5l4.5 5h-3v4h-3v-4h-3z"/></svg>
                                            {{ $keyword->movement }}
                                        </span>
                                    @elseif($keyword->movement < 0)
                                        <span class="move down" title="Dropped {{ abs($keyword->movement) }} positions">
                                            <svg viewBox="0 0 16 16" fill="currentColor" class="move-arrow" aria-hidden="true"><path d="M8 12.5l-4.5-5h3v-4h3v4h3z"/></svg>
                                            {{ abs($keyword->movement) }}
                                        </span>
                                    @else
                                        <span class="move flat">—</span>
                                    @endif
                                </td>
                                <td class="muted">
                                    {{ $keyword->current?->completed_at ? \Carbon\Carbon::parse($keyword->current->completed_at)->diffForHumans() : 'Pending first check' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <aside class="panel insight-panel">
        <div class="eyebrow">COLLECTION HEALTH</div>
        <h2>Execution status</h2>

        <div class="insight-stat">
            <span class="insight-orb">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="model-svg" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>
            </span>
            <div>
                <strong>{{ $metrics['checked'] }} / {{ $metrics['tracked'] }}</strong>
                <small>Checks completed in date range</small>
            </div>
        </div>

        <div class="insight-divider"></div>
        <p>RankPulse strictly distinguishes <strong>pending</strong>, <strong>outside top 20</strong>, and <strong>provider errors</strong>. Zero ranks or placeholder positions are never faked.</p>
        <a href="{{ route('health') }}" class="text-link">
            <span>View diagnostics & budget</span>
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="arrow-icon" aria-hidden="true"><path d="M5 10h10M11 6l4 4-4 4"/></svg>
        </a>
        <div class="insight-note">
            <span>Provider Engine</span>
            <strong>{{ \App\Services\Serp\ProviderConfig::engineLabel() }}</strong>
        </div>
    </aside>
</div>

@include('workspace.trend')
@endsection
