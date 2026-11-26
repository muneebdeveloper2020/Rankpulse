@extends('layouts.app')
@section('title', 'Keywords')
@section('crumb', 'Keywords')
@section('content')
<div class="page-head"><div><div class="eyebrow">RANK TRACKING</div><h1>Every keyword, in context<span class="accent-dot">.</span></h1><p>One row per site, keyword, location, language, and device combination.</p></div><a class="btn" href="{{ route('exports.csv',['days'=>request('days',30)]) }}">⇩ Export CSV</a></div>

@if($canEdit)
<section class="panel pad" style="margin-bottom:18px">
    <div class="panel-head" style="padding:0 0 19px;margin-bottom:19px"><div><div class="eyebrow">NEW TRACKING COMBINATIONS</div><h2>Add keywords</h2></div><span class="context-pill">{{ $access->isRestricted() ? $usage.' in your projects' : $usage.' / '.$org->combination_limit.' used' }}</span></div>
    @if($sites->isEmpty())
        <p class="muted">First <a class="text-link" href="{{ route('sites') }}">add a site →</a> to organize your keywords.</p>
    @else
        <form method="post" action="{{ route('keywords.add') }}" id="add-keywords">@csrf
            <div class="form-grid">
                <label class="field">Site<select name="site_id" id="site-select" required>@foreach($sites as $site)<option value="{{ $site->id }}" {{ old('site_id')==$site->id?'selected':'' }}>{{ $site->name }} · {{ $site->domain }}</option>@endforeach</select></label>
                <label class="field">Country<select name="country_code" id="country-select" required>@foreach($countries as $country)<option value="{{ $country->country_code }}" data-language="{{ $country->default_language ?? config('rankpulse.countries.'.$country->country_code.'.language_code','en') }}" {{ old('country_code','US')==$country->country_code?'selected':'' }}>{{ $country->name }}</option>@endforeach</select></label>
                <label class="field">Language<select name="language_code" id="language-select" required>@foreach($languages as $language)<option value="{{ $language->language_code }}" {{ old('language_code','en')==$language->language_code?'selected':'' }}>{{ $language->name }}</option>@endforeach</select></label>
                <label class="field">Device<select name="device" id="device-select" required><option value="desktop">Desktop</option><option value="mobile">Mobile</option></select></label>
                <label class="field">Frequency<select name="frequency_days" id="frequency-select" required><option value="1">Daily</option><option value="3">Every 3 days</option><option value="7">Weekly</option></select></label>
                <label class="field span-2">Keywords · one per line<textarea name="terms" id="terms" required placeholder="best running shoes&#10;trail running shoes&#10;lightweight running shoes">{{ old('terms') }}</textarea><span class="helper">Each unique line creates one potential billable combination for the selected market and device. Existing combinations and workspace limits are checked before saving.</span><span class="helper" id="preview-count" aria-live="polite">0 potential combinations</span></label>
            </div><div class="form-actions"><button class="btn primary" type="submit">＋ Add combinations</button></div>
        </form>
        <form method="post" action="{{ route('keywords.import') }}" enctype="multipart/form-data" id="csv-form" style="margin-top:20px;border-top:1px solid var(--line);padding-top:18px">@csrf
            <input type="hidden" name="site_id"><input type="hidden" name="country_code"><input type="hidden" name="language_code"><input type="hidden" name="device"><input type="hidden" name="frequency_days">
            <label class="field">Import CSV · first column contains keywords<input type="file" name="file" accept=".csv,text/csv" required></label><p class="helper">Uses the site, country, language, device, and frequency selected above. Up to 250 rows per import.</p><button class="btn" type="submit" style="margin-top:9px">Import CSV</button>
        </form>
        <script>
            const terms = document.getElementById('terms');
            terms.addEventListener('input', () => { const count = new Set(terms.value.split(/\r?\n/).map(value => value.trim().toLowerCase()).filter(Boolean)).size; document.getElementById('preview-count').textContent = count + ' potential combination' + (count === 1 ? '' : 's'); });
            document.getElementById('country-select').addEventListener('change', function () { document.getElementById('language-select').value = this.selectedOptions[0].dataset.language; });
            document.getElementById('csv-form').addEventListener('submit', function () { for (const name of ['site_id','country_code','language_code','device','frequency_days']) { this.elements[name].value = document.getElementById('add-keywords').elements[name].value; } });
        </script>
    @endif
</section>
@endif

<section class="panel">
    <div class="panel-head"><div><div class="eyebrow">YOUR DATASET</div><h2>Tracked combinations</h2></div><span class="muted" style="font-size:11px">{{ $keywords->total() }} results · {{ $from }} to {{ $to }}</span></div>
    <form method="get" class="filter-bar" style="padding:17px 20px 0">
        <input name="search" value="{{ request('search') }}" placeholder="Search keywords" aria-label="Search keywords">
        <select name="site" aria-label="Filter by site"><option value="">All sites</option>@foreach($sites as $site)<option value="{{ $site->id }}" {{ request('site')==$site->id?'selected':'' }}>{{ $site->name }}</option>@endforeach</select>
        <select name="country" aria-label="Filter by country"><option value="">All countries</option>@foreach($countries as $country)<option value="{{ $country->country_code }}" {{ request('country')==$country->country_code?'selected':'' }}>{{ $country->name }}</option>@endforeach</select>
        <select name="device" aria-label="Filter by device"><option value="">Both devices</option><option value="desktop" {{ request('device')==='desktop'?'selected':'' }}>Desktop</option><option value="mobile" {{ request('device')==='mobile'?'selected':'' }}>Mobile</option></select>
        <select name="status" aria-label="Tracking status"><option value="current" {{ $status==='current'?'selected':'' }}>Current</option><option value="archived" {{ $status==='archived'?'selected':'' }}>Archived</option></select>
        <select name="days" aria-label="Date range"><option value="7" {{ request('days',30)==7?'selected':'' }}>Last 7 days</option><option value="30" {{ request('days',30)==30?'selected':'' }}>Last 30 days</option><option value="90" {{ request('days',30)==90?'selected':'' }}>Last 90 days</option></select>
        <select name="sort" aria-label="Sort by"><option value="keyword">Keyword</option><option value="site" {{ request('sort')==='site'?'selected':'' }}>Site</option><option value="rank" {{ request('sort')==='rank'?'selected':'' }}>Rank</option><option value="movement" {{ request('sort')==='movement'?'selected':'' }}>Movement</option></select>
        <select name="direction" aria-label="Sort direction"><option value="asc">Ascending</option><option value="desc" {{ request('direction')==='desc'?'selected':'' }}>Descending</option></select>
        <button class="btn" type="submit">Apply</button>
    </form>
    @if($keywords->isEmpty())
        <div class="empty-state"><div class="empty-icon">⌕</div><h3>No keywords in this view</h3><p>Try another filter or add tracked combinations above.</p></div>
    @else
        <div class="table-wrap"><table><thead><tr><th>Keyword & site</th><th>Market</th><th>Device</th><th>Rank</th><th>Movement</th><th>Collection</th><th>Last success</th></tr></thead><tbody>
        @foreach($keywords as $keyword)
            <tr><td><a class="row-title" href="{{ route('keywords.show',['id'=>$keyword->id,'days'=>request('days',30)]) }}">{{ $keyword->term }}</a><small class="row-sub">{{ $keyword->site_name }}</small></td><td><span class="country-tag">{{ $keyword->country_code }}</span> {{ strtoupper($keyword->language_code) }}</td><td>{{ ucfirst($keyword->device) }}</td><td>@if($keyword->last_success?->position)<span class="rank-number">#{{ $keyword->last_success->position }}</span>@elseif($keyword->last_success)<span class="status neutral">Outside top {{ $keyword->last_success->depth }}</span>@else<span class="muted">—</span>@endif</td><td>@if($keyword->movement===null)<span class="muted">—</span>@elseif($keyword->movement>0)<span class="move up">↑ {{ $keyword->movement }}</span>@elseif($keyword->movement<0)<span class="move down">↓ {{ abs($keyword->movement) }}</span>@else<span class="move flat">—</span>@endif</td><td>@if($keyword->archived_at)<span class="status neutral">Archived</span>@elseif(!$keyword->active)<span class="status waiting">Paused</span>@else<span class="status {{ $keyword->current?->status==='completed'?'found':($keyword->current?->status==='failed'?'failed':'waiting') }}">{{ $keyword->current?->status ? str_replace('_',' ',ucfirst($keyword->current->status)) : 'Not scheduled' }}</span>@endif</td><td class="muted">{{ $keyword->last_success?->completed_at ? \Carbon\Carbon::parse($keyword->last_success->completed_at)->format('M j, Y H:i') : '—' }}</td></tr>
        @endforeach
        </tbody></table></div><div class="pagination">{{ $keywords->links() }}</div>
    @endif
</section>
@endsection
