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
