@extends('layouts.app')
@section('title', $keyword->term)
@section('crumb', 'Keyword detail')
@section('content')
<div class="page-head"><div><a class="text-link" href="{{ route('projects.keywords',$keyword->site_id) }}">← {{ $keyword->site_name }} keywords</a><div class="eyebrow" style="margin-top:22px">KEYWORD INTELLIGENCE</div><h1>{{ $keyword->term }}<span class="accent-dot">.</span></h1><p>{{ $keyword->site_name }} · {{ $keyword->site_domain }}</p></div><form method="get" class="range-select"><select name="days" onchange="this.form.submit()" aria-label="Date range"><option value="7" {{ request('days',30)==7?'selected':'' }}>Last 7 days</option><option value="30" {{ request('days',30)==30?'selected':'' }}>Last 30 days</option><option value="90" {{ request('days',30)==90?'selected':'' }}>Last 90 days</option></select></form></div><div class="context-line"><span class="context-pill">{{ $from }} <span>→</span> {{ $to }}</span><span>{{ $keyword->country_name }} · {{ strtoupper($keyword->language_code) }} · {{ ucfirst($keyword->device) }} · Top {{ config('rankpulse.depth') }}</span></div>
<div class="detail-grid">
    @if($canEdit)
    <div style="grid-column:1/-1;display:flex;flex-wrap:wrap;gap:10px;align-items:end">
        @if($keyword->archived_at)
            <span class="status neutral">Archived · history retained</span>
            <form method="post" action="{{ route('keywords.restore',$keyword->id) }}">@csrf @method('PATCH')<button class="btn primary" type="submit">Restore tracking</button></form>
        @else
            <form method="post" action="{{ route('keywords.toggle',$keyword->id) }}">@csrf @method('PATCH')<button class="btn" type="submit">{{ $keyword->active ? 'Pause tracking' : 'Resume tracking' }}</button></form>
            <form method="post" action="{{ route('keywords.frequency',$keyword->id) }}" style="display:flex;gap:7px;align-items:end">@csrf @method('PATCH')<label class="field">Check frequency<select name="frequency_days"><option value="1" {{ $keyword->frequency_days==1?'selected':'' }}>Daily</option><option value="3" {{ $keyword->frequency_days==3?'selected':'' }}>Every 3 days</option><option value="7" {{ $keyword->frequency_days==7?'selected':'' }}>Weekly</option></select></label><button class="btn" type="submit">Save</button></form>
            <form method="post" action="{{ route('keywords.archive',$keyword->id) }}" onsubmit="return confirm('Archive this combination? Ranking history will remain available.');">@csrf @method('PATCH')<button class="btn" type="submit">Archive</button></form>
        @endif
    </div>
    @elseif($keyword->archived_at)
    <div style="grid-column:1/-1"><span class="status neutral">Archived · history retained</span></div>
    @endif
    <div class="detail-stack">
        <section class="panel pad">
            <div class="eyebrow">CURRENT CONTEXT</div><h2 style="font-size:17px">Tracking configuration</h2>
            <div class="data-kv" style="margin-top:23px">
                <div><small>Search engine</small><strong>Google organic</strong></div>
                <div><small>Location</small><strong>{{ $keyword->country_name }}</strong></div>
                <div><small>Language & device</small><strong>{{ strtoupper($keyword->language_code) }} · {{ ucfirst($keyword->device) }}</strong></div>
                <div><small>Frequency</small><strong>Every {{ $keyword->frequency_days }} day{{ $keyword->frequency_days>1?'s':'' }}</strong></div>
            </div>
        </section>
        <section class="panel">
            <div class="panel-head"><div><div class="eyebrow">RECORDED CHECKS</div><h2>Ranking history</h2></div></div>
            @if($history->isEmpty())
                <div class="empty-state"><div class="empty-icon">◴</div><h3>Waiting for first collection</h3><p>The scheduled job will submit your keyword and collect its result once the provider completes it.</p></div>
            @else
                <div class="table-wrap"><table><thead><tr><th>Date</th><th>Status</th><th>Position</th><th>Ranking URL</th><th>Evidence</th></tr></thead><tbody>
                @foreach($history as $check)
                    <tr><td>{{ $check->check_date }}</td><td><span class="status {{ $check->status==='completed'?'found':($check->status==='failed'?'failed':'waiting') }}">{{ str_replace('_',' ',ucfirst($check->status)) }}</span></td><td>{{ $check->position ? '#'.$check->position : ($check->status==='completed'?'Outside top '.$check->depth:'—') }}</td><td>
                        @if($check->ranking_url)
                            <a class="text-link" href="{{ $check->ranking_url }}" target="_blank" rel="noopener noreferrer">Open result ↗</a>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td><td class="muted">
                        @if($check->serp_evidence)
                            <a class="text-link" href="{{ route('keywords.evidence', ['id' => $keyword->id, 'checkId' => $check->id]) }}">Download JSON</a><br>
                        @endif
                        <small>{{ $check->provider_task_id ?: '—' }}</small>
                    </td></tr>
                @endforeach
                </tbody></table></div>
            @endif
        </section>
        @if($serpResults->isNotEmpty())
        <section class="panel">
            <div class="panel-head"><div><div class="eyebrow">LATEST SUCCESSFUL CHECK</div><h2>Search results</h2></div></div>
            <div class="table-wrap"><table><thead><tr><th>#</th><th>Result</th></tr></thead><tbody>
            @foreach($serpResults as $result)
                <tr><td>{{ $result['position'] ? '#'.$result['position'] : '—' }}</td><td>
                    <a class="row-title" href="{{ $result['url'] }}" target="_blank" rel="noopener noreferrer">{{ $result['title'] }}</a>
                    @if($result['is_site']) <span class="status found">Your site</span> @endif
                    <br><small class="muted">{{ \Illuminate\Support\Str::limit($result['url'], 90) }}</small>
                    @if($result['description'])
                        <p class="muted" style="font-size:11px;line-height:1.6;margin:4px 0 0">{{ $result['description'] }}</p>
                    @endif
                </td></tr>
            @endforeach
            </tbody></table></div>
        </section>
        @endif
    </div>
    <aside class="detail-stack">
        <section class="panel pad"><div class="eyebrow">SAME SERP, MORE CONTEXT</div><h2 style="font-size:17px">Competitors</h2><p class="muted" style="font-size:11px;line-height:1.7;margin:12px 0 18px">Competitor positions come from the same provider result. Adding a domain does not trigger an extra check.</p>
            @foreach($competitorResults as $result)
                <div class="site-meta" style="padding:13px 0"><span>{{ $result->domain }}</span><strong>{{ $result->position?'#'.$result->position:'Outside depth' }}</strong></div>
            @endforeach
            @if($competitors->isEmpty())
                <p class="helper">No competitors added for this site yet.</p>
            @endif
            @if($canEdit)<a class="text-link" href="{{ route('sites') }}">Manage competitors →</a>@endif
        </section>
        <section class="panel pad"><div class="eyebrow">LATEST SUCCESSFUL CHECK</div><h2 style="font-size:17px">SERP elements observed</h2>
            @if($serpFeatures->isEmpty())
                <p class="helper">No additional SERP elements recorded in this date range.</p>
            @else
                <div style="display:flex;flex-wrap:wrap;gap:7px;margin-top:14px">
                    @foreach($serpFeatures as $feature)
                        <span class="context-pill">{{ ucwords(str_replace('_', ' ', $feature)) }}</span>
                    @endforeach
                </div>
            @endif
            <p class="helper" style="margin-top:12px">An AI Overview appearing here does not mean your site was mentioned or cited.</p>
        </section>
        <section class="panel pad"><div class="eyebrow">DATA NOTE</div><p class="muted" style="font-size:11px;line-height:1.7;margin:0">A missing rank means the domain was not found within the checked depth. Provider failures remain separate and never become a numerical rank.</p></section>
    </aside>
</div>
@endsection
