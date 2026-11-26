@extends('layouts.app')
@section('title', 'AI visibility')
@section('crumb', 'AI visibility')
@section('content')
<div class="page-head"><div><div class="eyebrow">ANSWER INTELLIGENCE</div><h1>AI visibility<span class="accent-dot">.</span></h1><p>Measure brand mentions and cited pages in collected ChatGPT and Gemini answers.</p></div><div style="display:flex;gap:9px;flex-wrap:wrap">@if($canEdit && request()->filled('site') && $sites->contains('id',(int) request('site')))<a class="btn primary" href="{{ route('projects.prompts.create',(int) request('site')) }}">＋ Add prompt</a>@endif<a class="btn" href="{{ route('ai.export',['days'=>request('days',30)]) }}">Export CSV ↓</a><a class="btn" href="{{ route('health') }}">Collection health →</a></div></div>
<div class="context-line"><span class="context-pill">{{ $from }} <span>→</span> {{ $to }}</span><span>Prompt answers are measured separately from Google organic rank.</span></div>
<div class="metrics">
    <div class="metric-card"><span class="metric-label">Tracked prompts <span class="metric-icon">✦</span></span><strong>{{ $metrics['tracked'] }}</strong><small>{{ $metrics['checked'] }} completed in selected range</small><div class="metric-bar purple"></div></div>
    <div class="metric-card"><span class="metric-label">Brand mentioned <span class="metric-icon">◉</span></span><strong>{{ $metrics['checked'] ? round(100*$metrics['mentioned']/$metrics['checked']) . '%' : '—' }}</strong><small>{{ $metrics['mentioned'] }} of {{ $metrics['checked'] }} completed prompt answers</small><div class="metric-bar teal"></div></div>
    <div class="metric-card"><span class="metric-label">Site cited <span class="metric-icon">↗</span></span><strong>{{ $metrics['checked'] ? round(100*$metrics['cited']/$metrics['checked']) . '%' : '—' }}</strong><small>{{ $metrics['cited'] }} answers cited your site</small><div class="metric-bar blue"></div></div>
    <div class="metric-card"><span class="metric-label">Provider spend <span class="metric-icon">$</span></span><strong>${{ number_format($spend,3) }}</strong><small>Recorded tasks in selected range</small><div class="metric-bar amber"></div></div>
</div>
<div class="section-grid">
    <section class="detail-stack">
        <div class="panel">
            <div class="panel-head"><div><div class="eyebrow">PROMPT LIBRARY</div><h2>Tracked questions</h2></div><span class="helper">{{ $access->isRestricted() ? $usage.' in your projects' : $usage.' / '.config('rankpulse.ai_prompt_limit').' active slots' }}</span></div>
            <form method="get" class="filter-bar" style="padding:17px 20px 0">
                <select name="platform" aria-label="Filter by AI platform"><option value="">Both platforms</option><option value="chat_gpt" {{ $platform==='chat_gpt'?'selected':'' }}>ChatGPT</option><option value="gemini" {{ $platform==='gemini'?'selected':'' }}>Gemini</option></select>
                <select name="site" aria-label="Filter by site"><option value="">All sites</option>@foreach($sites as $site)<option value="{{ $site->id }}" {{ request('site')==$site->id?'selected':'' }}>{{ $site->name }}</option>@endforeach</select>
                <select name="status" aria-label="Tracking status"><option value="current" {{ $status==='current'?'selected':'' }}>Current</option><option value="archived" {{ $status==='archived'?'selected':'' }}>Archived</option></select>
                <select name="days" aria-label="Date range"><option value="7" {{ request('days',30)==7?'selected':'' }}>Last 7 days</option><option value="30" {{ request('days',30)==30?'selected':'' }}>Last 30 days</option><option value="90" {{ request('days',30)==90?'selected':'' }}>Last 90 days</option></select>
                <button class="btn" type="submit">Apply</button>
            </form>
            @if($prompts->isEmpty())
                <div class="empty-state"><div class="empty-icon">✦</div><h3>No prompts in this view</h3><p>Add a question to begin measuring answer visibility. Results appear only after a provider check completes.</p></div>
            @else
                <div class="table-wrap"><table><thead><tr><th>Prompt & site</th><th>Platform</th><th>Market</th><th>Mention</th><th>Citation</th><th>Collection</th></tr></thead><tbody>
                @foreach($prompts as $prompt)
                    <tr><td><a class="row-title" href="{{ route('ai.show',$prompt->id) }}">{{ \Illuminate\Support\Str::limit($prompt->prompt,70) }}</a><small class="row-sub">{{ $prompt->site_name }} · {{ $prompt->brand_name }}</small></td><td>{{ $prompt->platform==='chat_gpt'?'ChatGPT':'Gemini' }}</td><td><span class="country-tag">{{ $prompt->country_code }}</span> {{ strtoupper($prompt->language_code) }}</td><td>@if($prompt->latest)<span class="status {{ $prompt->latest->brand_mentioned?'found':'neutral' }}">{{ $prompt->latest->brand_mentioned?'Mentioned':'Not mentioned' }}</span>@else<span class="muted">—</span>@endif</td><td>@if($prompt->latest)<span class="status {{ $prompt->latest->site_cited?'found':'neutral' }}">{{ $prompt->latest->site_cited?'Cited':'Not cited' }}</span>@else<span class="muted">—</span>@endif</td><td>@if($prompt->archived_at)<span class="status neutral">Archived</span>@elseif(!$prompt->active)<span class="status waiting">Paused</span>@else<span class="status {{ $prompt->collection?->status==='completed'?'found':($prompt->collection?->status==='failed'?'failed':'waiting') }}">{{ $prompt->collection?->status ? str_replace('_',' ',ucfirst($prompt->collection->status)) : 'Waiting' }}</span>@endif</td></tr>
                @endforeach
                </tbody></table></div>
            @endif
        </div>
        <div class="panel pad"><div class="eyebrow">HOW THIS IS COUNTED</div><p class="helper" style="font-size:11px">A mention means the tracked brand name or alias appears in the answer text or matching provider brand entity. A citation means an explicitly listed answer source points to the tracked site. Web search results that were retrieved but not cited are excluded. These are observations from a specific prompt, platform, market, language, and time.</p></div>
    </section>
    <aside class="detail-stack">
        @if($canEdit)
        <div class="panel pad"><div class="eyebrow">ADD A PROMPT</div><h2 style="font-size:17px">Track an AI answer</h2>
            @if($sites->isEmpty())<p class="helper">First <a class="text-link" href="{{ route('sites') }}">add a site</a>.</p>@else
            <form method="post" action="{{ route('ai.store') }}" id="ai-add-form" style="margin-top:17px">@csrf
                <label class="field">Site<select name="site_id" required>@foreach($sites as $site)<option value="{{ $site->id }}" {{ old('site_id',request('site'))==$site->id?'selected':'' }}>{{ $site->name }} · {{ $site->domain }}</option>@endforeach</select></label>
                <label class="field" style="margin-top:13px">Question<textarea name="prompt" required minlength="4" maxlength="2000" placeholder="Which SEO rank tracker is best for a small agency?">{{ old('prompt') }}</textarea></label>
                <label class="field" style="margin-top:13px">Brand name<input name="brand_name" required maxlength="120" value="{{ old('brand_name') }}" placeholder="Your brand"></label>
                <label class="field" style="margin-top:13px">Other brand names <small class="helper">Optional · separate with commas</small><input name="brand_aliases" maxlength="1000" value="{{ old('brand_aliases') }}" placeholder="Brand abbreviation, former name"></label>
                <label class="field" style="margin-top:13px">Platform<select name="platform" id="ai-platform"><option value="chat_gpt">ChatGPT</option><option value="gemini">Gemini</option></select></label>
                <label class="field" style="margin-top:13px">Country<select name="country_code" id="ai-country" required>@foreach($locations as $location)<option value="{{ $location->country_code }}" data-platform="{{ $location->platform }}" data-language="{{ config('rankpulse.countries.'.$location->country_code.'.language_code','en') }}" {{ $location->country_code==='US'&&$location->platform==='chat_gpt'?'selected':'' }}>{{ $location->name }}</option>@endforeach</select></label>
                <label class="field" style="margin-top:13px">Language<select name="language_code" id="ai-language" required>@foreach($languages as $language)<option value="{{ $language->language_code }}" data-platform="{{ $language->platform }}" {{ $language->language_code==='en'&&$language->platform==='chat_gpt'?'selected':'' }}>{{ $language->name }}</option>@endforeach</select></label>
                <label class="field" style="margin-top:13px">Frequency<select name="frequency_days"><option value="7">Weekly · lower cost</option><option value="3">Every 3 days</option><option value="1">Daily</option></select></label>
                <button class="btn primary full" style="margin-top:17px" type="submit">Track prompt <span>→</span></button>
            </form>
            <script>
                const platform = document.getElementById('ai-platform'), country = document.getElementById('ai-country'), language = document.getElementById('ai-language');
                function filterAiOptions() { for (const select of [country,language]) { const previous=select.value; for (const option of select.options) { option.hidden = option.disabled = option.dataset.platform !== platform.value; } if (select.selectedOptions[0]?.disabled) { const replacement=[...select.options].find(option=>!option.disabled&&option.value===previous) || [...select.options].find(option=>!option.disabled); if(replacement) replacement.selected=true; } } }
                platform.addEventListener('change',filterAiOptions);
                country.addEventListener('change',()=>{ const wanted=country.selectedOptions[0]?.dataset.language; const option=[...language.options].find(option=>!option.disabled&&option.value===wanted); if(option) option.selected=true; });
                filterAiOptions();
            </script>
            @endif
        </div>
        @endif
        <div class="panel pad"><div class="eyebrow">COST CONTROL</div><p class="helper" style="font-size:11px">A separate daily cap of {{ config('rankpulse.ai_daily_task_budget') }} AI tasks protects your provider balance. Each platform, prompt, and location is a separate paid task. Weekly checks are the default.</p></div>
    </aside>
</div>
@endsection
