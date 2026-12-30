@extends('layouts.app')
@section('title','Local grids · '.$project->name)
@section('crumb','Local grids')
@section('content')
<link rel="stylesheet" href="{{ asset('leaflet-leaflet.css') }}">
<link rel="stylesheet" href="{{ asset('css/local-grid.css') }}?v=6">
<div id="lg" data-provider="{{ config('local_grid.provider') }}" data-url="{{ route('grids.index',$project->id) }}" data-domain="{{ $project->domain }}" data-name="{{ $project->name }}" data-token="{{ csrf_token() }}" data-live="{{ (int)$live }}">
    <header><div><a href="{{ route('projects.show',$project->id) }}">{{ $project->name }}</a><h1>Local ranking grids</h1></div>
    <div class="lg-row">
        <select id="lg-history" aria-label="Scan history">
            @foreach($history as $h)
                <option value="{{ $h->id }}" data-profile="{{ $h->profile_id }}" data-keyword="{{ $h->keyword }}" data-book="{{ (int)$h->workbook }}">#{{ $h->id }} · {{ $h->keyword }} · {{ $h->market }} · {{ ucfirst($h->channel) }} · {{ $h->created_at }}</option>
            @endforeach
            @if($canEdit && $history->isEmpty())<option value="empty" disabled selected>Scan history</option>@endif
            <option value="demo">Explore sample grid</option>
        </select>
        @if($canEdit)<button class="btn primary" id="lg-new">+ New grid</button>@endif
    </div></header>
    <div id="lg-message" role="status"></div>
    @if($canEdit)
    <section class="panel" id="lg-shortcuts" data-directory="{{ $directory->toJson() }}">
        <header><h2>Check a local keyword</h2><small>{{ $live ? 'Live checks available' : 'Manual mode' }}</small></header>
        <div class="lg-fields" id="lg-quick">
            <label @if($directory->count() < 5) hidden @endif>Filter locations<input type="search" id="lg-filter" placeholder="Name or address"></label>
            <label>Business<select id="lg-locations"></select></label>
            <label>Keyword<input id="lg-saved-terms" list="lg-quick-terms" placeholder="Choose or type a keyword" maxlength="200"></label>
            <datalist id="lg-quick-terms"></datalist>
            <button id="lg-start" class="btn primary" type="button">Open grid</button>
        </div>
        <p id="lg-hint"></p>
        <div class="lg-row"><small id="lg-latest" role="status"></small><button class="btn" type="button" id="lg-view" hidden>View latest result</button></div>
    </section>
    <form id="lg-form" class="panel" hidden>
        <header><h2>Grid setup</h2><button type="button" class="btn" id="lg-cancel">Cancel</button></header>
        <div class="lg-setup">
            <div id="lg-finder">
                <div id="lg-lookup">
                    <label>Business<input id="lg-query" type="search" placeholder="Name and city, or paste a Google Maps link" maxlength="8192" autocomplete="off"></label>
                    <div class="lg-row">
                        <button type="button" class="btn" id="lg-open">Search Google Maps ↗</button>
                        @if($live)<button type="button" class="btn" id="lg-find">Find here · Paid</button>@endif
                        <button type="button" class="btn" id="lg-use" hidden>Use profile</button>
                    </div>
                    <small id="lg-search-tip"></small>
                    <div id="lg-results"></div>
                </div>
                <div id="lg-picked" hidden><div><b>Business</b><span></span></div><button type="button" class="btn" id="lg-clear">Change</button></div>
                <div id="lg-feedback" role="status"></div>
            </div>
            <label>Keyword<input name="keyword" list="lg-terms" required maxlength="200" placeholder="e.g. dentist near me"></label>
            <datalist id="lg-terms">@foreach($terms as $term)<option value="{{ $term }}">@endforeach</datalist>
        </div>
        <input type="hidden" name="profile_id" value="">
        <input type="hidden" name="workbook" value="0">
        <details id="lg-advanced">
            <summary>Grid settings <small id="lg-summary"></small></summary>
        <div class="lg-row" id="lg-modes">
            <button type="button" class="btn" id="lg-book">Reset to 5 × 5</button>
            <button type="button" class="btn" id="lg-standard">Custom</button>
            <small id="lg-width"></small>
        </div>
        <div class="lg-fields">
            <label>Search type<select name="channel"><option value="maps">Google Maps</option><option value="organic">Google organic</option></select></label>
            <label>Business name or domain<input name="target" required maxlength="255" value="{{ $project->name }}" placeholder="Match by name only"></label>
            <label>Area name<input name="market" maxlength="100" placeholder="e.g. Oslo centre"></label>
            <label>Centre latitude<input name="lat" type="number" step="any" min="-80" max="80" required></label>
            <label>Centre longitude<input name="lng" type="number" step="any" min="-180" max="180" required></label>
            <label>Language code<input name="language" value="en" required maxlength="8" placeholder="en, no, sv"></label>
            <label>Grid size<select name="size">@foreach([3,5,7,9,10] as $n)<option value="{{ $n }}" @selected($n===5)>{{ $n }} × {{ $n }}</option>@endforeach</select></label>
            <label>Point spacing (m)<input name="spacing" type="number" min="100" max="5000" value="500" required></label>
        </div>
            <p>Click the map to move the centre. For an exact match, paste a full Maps link or <a href="https://developers.google.com/maps/documentation/places/web-service/place-id" target="_blank" rel="noopener noreferrer">find a Place ID ↗</a>.</p>
        </details>
        <details id="lg-remember" hidden>
            <summary>Save business &amp; keywords</summary>
            <label>More keywords, one per line<textarea id="lg-list" rows="3"></textarea></label>
            <div class="lg-row"><button class="btn" type="button" id="lg-store">Save to project</button><small id="lg-saved" role="status"></small></div>
        </details>
        <div class="lg-actions">
            <span id="lg-mode-help"></span>
            <div class="lg-row">
                <button type="button" class="btn" id="lg-import">Import CSV</button><input type="file" hidden id="lg-file" accept=".csv">
                <button type="button" class="btn" id="lg-enter">Enter ranks</button>
                <button class="btn primary" id="lg-save" type="submit" hidden>Save results</button>
                @if($live)<button type="button" class="btn primary" id="lg-run">Run paid scan</button>@endif
            </div>
        </div>
    </form>
    @endif
    <section class="panel lg-main" id="lg-main">
        <header><div><span id="lg-source"></span><h2 id="lg-title"></h2><p id="lg-sub"></p></div>
        <div class="lg-row"><button class="btn" id="lg-export">Export CSV</button>@if($canEdit)<button class="btn" id="lg-repeat">Repeat grid</button><button class="btn primary" id="lg-resume" hidden>Continue scan</button>@endif</div></header>
        <div class="lg-row" id="lg-choices"><label>Show<select id="lg-business"></select></label><label>Compare with<select id="lg-compare"></select></label>
        <label><input type="checkbox" id="lg-pins"> Listing locations</label></div>
        <div id="lg-maps"></div>
        <div class="lg-row lg-key"><span>● 1–3</span><span>● 4–10</span><span>● 11–20</span><span>● 21–100</span><span>× Absent</span><span>– Unchecked</span><span>! Failed</span></div>
        <div id="lg-detail"></div>
        <div id="lg-sheet" hidden></div>
    </section>
</div>
<script defer src="{{ asset('leaflet-leaflet.js') }}"></script>
<script defer src="{{ asset('js/grid-profile.js') }}?v=2"></script>
<script defer src="{{ asset('js/local-grid.js') }}?v=6"></script>
@endsection
