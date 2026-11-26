@extends('layouts.app')
@section('title', 'AI prompt')
@section('crumb', 'AI prompt detail')
@section('content')
<div class="page-head"><div><a class="text-link" href="{{ route('ai.index',['site'=>$prompt->site_id]) }}">← {{ $prompt->site_name }} prompts</a><div class="eyebrow" style="margin-top:22px">ANSWER HISTORY</div><h1 style="max-width:820px">{{ $prompt->prompt }}@unless(preg_match('/[.!?]$/u', trim($prompt->prompt)))<span class="accent-dot">.</span>@endunless</h1><p>{{ $prompt->site_name }} · {{ $prompt->platform==='chat_gpt'?'ChatGPT':'Gemini' }} · {{ $prompt->country_code }} / {{ strtoupper($prompt->language_code) }}</p></div><form method="get" class="range-select"><select name="days" onchange="this.form.submit()" aria-label="Date range"><option value="7" {{ request('days',30)==7?'selected':'' }}>Last 7 days</option><option value="30" {{ request('days',30)==30?'selected':'' }}>Last 30 days</option><option value="90" {{ request('days',30)==90?'selected':'' }}>Last 90 days</option></select></form></div>
<div class="context-line"><span class="context-pill">{{ $from }} <span>→</span> {{ $to }}</span><span>Brand: {{ $prompt->brand_name }} · {{ $prompt->site_domain }}</span></div>
@if($canEdit)
<div style="display:flex;flex-wrap:wrap;gap:9px;margin-bottom:17px">
    @if($prompt->archived_at)
        <span class="status neutral">Archived · history retained</span><form method="post" action="{{ route('ai.restore',$prompt->id) }}">@csrf @method('PATCH')<button class="btn primary" type="submit">Restore prompt</button></form>
    @else
        <form method="post" action="{{ route('ai.toggle',$prompt->id) }}">@csrf @method('PATCH')<button class="btn" type="submit">{{ $prompt->active?'Pause':'Resume' }} tracking</button></form>
        <form method="post" action="{{ route('ai.archive',$prompt->id) }}" onsubmit="return confirm('Archive this prompt? Its history will remain available.')">@csrf @method('PATCH')<button class="btn" type="submit">Archive</button></form>
    @endif
</div>
@elseif($prompt->archived_at)
<div style="margin-bottom:17px"><span class="status neutral">Archived · history retained</span></div>
@endif
<div class="detail-grid">
    <section class="detail-stack">
        <div class="panel pad"><div class="eyebrow">LATEST COMPLETED ANSWER</div><h2 style="font-size:17px">What the platform said</h2>
            @if($latest)
                <div style="display:flex;gap:7px;flex-wrap:wrap;margin:13px 0"><span class="status {{ $latest->brand_mentioned?'found':'neutral' }}">{{ $latest->brand_mentioned?'Brand mentioned':'Brand not mentioned' }}</span><span class="status {{ $latest->site_cited?'found':'neutral' }}">{{ $latest->site_cited?'Site cited':'Site not cited' }}</span><span class="context-pill">{{ $latest->source_count }} cited sources</span></div>
                <p class="helper">Collected {{ $latest->completed_at }} UTC. Answer text is escaped and shown as provider evidence, not interpreted as HTML.</p>
                <pre style="white-space:pre-wrap;overflow-wrap:anywhere;background:#f7f8fc;border:1px solid var(--line);border-radius:10px;padding:17px;font:12px/1.7 'DM Sans',sans-serif;color:#33405c;max-height:560px;overflow:auto">{{ $latest->answer_text }}</pre>
            @else
                <div class="empty-state"><div class="empty-icon">✦</div><h3>Waiting for an answer</h3><p>No AI provider check has completed in this date range.</p></div>
            @endif
        </div>
        <div class="panel"><div class="panel-head"><div><div class="eyebrow">RECORDED CHECKS</div><h2>Prompt history</h2></div></div>
            @if($checks->isEmpty())<div class="empty-state"><p>No collection activity in this range.</p></div>@else
                <div class="table-wrap"><table><thead><tr><th>Date</th><th>Status</th><th>Brand</th><th>Site</th><th>Sources</th><th>Cost</th><th>Evidence</th></tr></thead><tbody>
                    @foreach($checks as $check)<tr><td>{{ $check->check_date }}</td><td><span class="status {{ $check->status==='completed'?'found':($check->status==='failed'?'failed':'waiting') }}">{{ str_replace('_',' ',ucfirst($check->status)) }}</span></td><td>{{ $check->status==='completed'?($check->brand_mentioned?'Mentioned':'Absent'):'—' }}</td><td>{{ $check->status==='completed'?($check->site_cited?'Cited':'Absent'):'—' }}</td><td>{{ $check->source_count ?? '—' }}</td><td>${{ number_format($check->cost_usd,4) }}</td><td>@if($check->evidence)<a class="text-link" href="{{ route('ai.evidence',['id'=>$prompt->id,'checkId'=>$check->id]) }}">Download JSON</a>@else<span class="muted">—</span>@endif</td></tr>@endforeach
                </tbody></table></div>
            @endif
        </div>
    </section>
    <aside class="detail-stack">
        <div class="panel pad"><div class="eyebrow">CITATION SOURCES</div><h2 style="font-size:17px">Pages used in the answer</h2>
            @forelse($sources as $source)
                <div class="site-meta" style="display:block;padding:12px 0"><a class="text-link" style="white-space:normal;overflow-wrap:anywhere" href="{{ $source->url }}" target="_blank" rel="noopener noreferrer">{{ $source->title ?: $source->domain }} ↗</a><small style="display:block;margin-top:5px">{{ $source->domain }} @if($source->is_own_domain)· Your site @endif</small></div>
            @empty<p class="helper">No cited sources in the latest completed answer.</p>@endforelse
            <p class="helper" style="margin-top:12px">Retrieved search results are excluded unless the provider marks them as answer sources.</p>
        </div>
        @unless($prompt->archived_at || ! $canEdit)
        <div class="panel pad"><div class="eyebrow">TRACKING SETTINGS</div><h2 style="font-size:17px">Brand matching</h2>
            <form method="post" action="{{ route('ai.update',$prompt->id) }}" style="margin-top:14px">@csrf @method('PATCH')
                <label class="field">Brand name<input name="brand_name" value="{{ $prompt->brand_name }}" required maxlength="120"></label>
                <label class="field" style="margin-top:13px">Aliases · comma separated<input name="brand_aliases" value="{{ implode(', ',json_decode($prompt->brand_aliases ?? '[]',true) ?: []) }}" maxlength="1000"></label>
                <label class="field" style="margin-top:13px">Frequency<select name="frequency_days"><option value="7" {{ $prompt->frequency_days==7?'selected':'' }}>Weekly</option><option value="3" {{ $prompt->frequency_days==3?'selected':'' }}>Every 3 days</option><option value="1" {{ $prompt->frequency_days==1?'selected':'' }}>Daily</option></select></label>
                <button class="btn primary full" style="margin-top:17px" type="submit">Save tracking settings</button>
            </form>
        </div>
        @endunless
        <div class="panel pad"><div class="eyebrow">DATA NOTE</div><p class="helper" style="font-size:11px">AI answers are variable. Mention and citation counts describe the saved answer at its collection time. A cited page and a brand mention are separate events, and neither is a Google organic ranking.</p></div>
    </aside>
</div>
@endsection
