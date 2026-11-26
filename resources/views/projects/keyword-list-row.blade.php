<tr data-keyword-row="{{ $keyword->id }}">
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
            @if($keyword->latest->ranking_url)
                <a class="row-sub rank-url" href="{{ $keyword->latest->ranking_url }}" target="_blank" rel="noopener noreferrer" title="{{ $keyword->latest->ranking_url }}">{{ \Illuminate\Support\Str::limit(preg_replace('#^https?://(www\.)?#i', '', $keyword->latest->ranking_url), 38) }}</a>
            @endif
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
        @unless($keyword->archived_at || ! $canEdit)
            <button type="button" class="btn-view-detail btn-row-refresh" data-refresh-keyword="{{ $keyword->id }}" data-url="{{ route('projects.keywords.refresh', [$project->id, $keyword->id]) }}" data-term="{{ $keyword->term }}" title="Fetch the latest Google position for this keyword now">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="refresh-icon" aria-hidden="true"><path d="M16.5 10a6.5 6.5 0 1 1-1.9-4.6M16.5 3.5v3.2h-3.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span data-refresh-label>Refresh</span>
            </button>
        @endunless
        <a href="{{ route('keywords.show', $keyword->id) }}" class="btn-view-detail" title="View historical rankings & SERP evidence">
            History →
        </a>
        @unless($keyword->archived_at || ! $canEdit)
            <a href="{{ route('projects.keywords.edit', [$project->id, $keyword->id]) }}" class="btn-view-detail" title="Edit this keyword">Edit</a>
        @endunless
        @if($canEdit)
        <form method="post" action="{{ route('projects.keywords.destroy', [$project->id, $keyword->id]) }}" data-confirm-delete="{{ $keyword->term }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-view-detail btn-row-delete" title="Permanently delete this keyword and its ranking history">Delete</button>
        </form>
        @endif
    </td>
</tr>
