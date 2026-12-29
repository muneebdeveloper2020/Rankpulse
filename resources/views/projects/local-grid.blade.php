@extends('layouts.app')
@section('title','Local grids · '.$project->name)
@section('crumb','Local grids')
@section('content')
<link rel="stylesheet" href="{{ asset('leaflet-leaflet.css') }}">
<link rel="stylesheet" href="{{ asset('css/local-grid.css') }}?v=2">
<div id="lg" data-url="{{ route('grids.index',$project->id) }}" data-domain="{{ $project->domain }}" data-name="{{ $project->name }}" data-token="{{ csrf_token() }}" data-live="{{ (int)$live }}">
    <header><div><a href="{{ route('projects.show',$project->id) }}">{{ $project->name }}</a><h1>Local ranking grids</h1></div>
    <div class="lg-row">
        <select id="lg-history" aria-label="Scan history">
            @foreach($history as $h)
                <option value="{{ $h->id }}">#{{ $h->id }} · {{ $h->keyword }} · {{ $h->market }} · {{ ucfirst($h->channel) }} · {{ $h->created_at }}</option>
            @endforeach
            <option value="demo">Explore sample grid</option>
        </select>
        @if($canEdit)<button class="btn primary" id="lg-new">+ New grid</button>@endif
    </div></header>
    <div id="lg-message" role="status"></div>
    @if($canEdit)
    <form id="lg-form" class="panel" hidden>
        <header><h2>New grid</h2><button type="button" class="btn" id="lg-cancel">Cancel</button></header>
        <div id="lg-finder">
            <strong>Find a Google Business Profile</strong>
            <div class="lg-row">
                <input id="lg-query" type="search" aria-label="Business name and city" placeholder="Business name and city, e.g. Oslo Dental Clinic, Oslo" maxlength="180">
                <button type="button" class="btn" id="lg-open">Search Google Maps ↗</button>
                @if($live)<button type="button" class="btn primary" id="lg-find">Find here · Paid</button>@endif
            </div>
            @if($live)<p>In-app search uses the grid centre below. Move it near the business first.</p>@endif
            <div id="lg-results"></div>
            <p>Free option · Open the exact listing in Google Maps and copy the full address bar URL. Short sharing links need to be opened first.</p>
            <div class="lg-row">
                <input id="lg-link" aria-label="Google Maps URL or Place ID" placeholder="Paste full Google Maps URL or Place ID" maxlength="8192">
                <button type="button" class="btn" id="lg-use">Use profile</button>
                <a href="https://developers.google.com/maps/documentation/places/web-service/place-id" target="_blank" rel="noopener noreferrer">Find Place ID ↗</a>
            </div>
            <div id="lg-feedback" role="status"></div>
            <div id="lg-picked" hidden><span></span> <button type="button" class="btn" id="lg-clear">Remove profile</button></div>
        </div>
        <input type="hidden" name="profile_id" value="">
        <div class="lg-fields">
            <label>Ranking keyword<input name="keyword" list="lg-terms" required maxlength="200" placeholder="e.g. dentist near me"></label>
            <datalist id="lg-terms">@foreach($terms as $term)<option value="{{ $term }}">@endforeach</datalist>
            <label>Search type<select name="channel"><option value="maps">Google Maps</option><option value="organic">Google organic</option></select></label>
            <label>Business name or domain<input name="target" required maxlength="255" value="{{ $project->name }}"></label>
            <label>Area label<input name="market" required maxlength="100" placeholder="e.g. Oslo centre"></label>
            <label>Centre latitude<input name="lat" type="number" step="any" min="-80" max="80" required></label>
            <label>Centre longitude<input name="lng" type="number" step="any" min="-180" max="180" required></label>
            <label>Language code<input name="language" value="en" required maxlength="8" placeholder="en, no, sv"></label>
            <label>Grid size<select name="size">@foreach([3,5,7,9,10] as $n)<option value="{{ $n }}" @selected($n===5)>{{ $n }} × {{ $n }}</option>@endforeach</select></label>
            <label>Point spacing (m)<input name="spacing" type="number" min="100" max="5000" value="500" required></label>
        </div>
        <p>Enter coordinates or click the map to set the centre. The map starts at the previous grid or Oslo. The area label helps you find the scan later. Use a Place ID to distinguish branches with the same name.</p>
        <div class="lg-row"><button type="button" class="btn" id="lg-import">Import CSV</button><input type="file" hidden id="lg-file" accept=".csv">
        <button class="btn primary" type="submit">Save observations</button>
        @if($live)<button type="button" class="btn" id="lg-run">Run paid scan</button>@else<span>Manual mode · No search credits required</span>@endif</div>
        <p>Click a point to enter a rank. For bulk entry, export this blank grid and fill the rank column. Use 0 for absent and leave unchecked rows blank.</p>
    </form>
    @endif
    <section class="panel lg-main">
        <header><div><span id="lg-source"></span><h2 id="lg-title"></h2><p id="lg-sub"></p></div>
        <div class="lg-row"><button class="btn" id="lg-export">Export CSV</button>@if($canEdit)<button class="btn" id="lg-repeat">Repeat grid</button><button class="btn primary" id="lg-resume" hidden>Continue scan</button>@endif</div></header>
        <div class="lg-row" id="lg-choices"><label>Show<select id="lg-business"></select></label><label>Compare with<select id="lg-compare"></select></label>
        <label><input type="checkbox" id="lg-pins"> Listing locations</label></div>
        <div id="lg-maps"></div>
        <div class="lg-row lg-key"><span>● 1–3</span><span>● 4–10</span><span>● 11–20</span><span>● 21–100</span><span>× Absent</span><span>– Unchecked</span><span>! Failed</span></div>
        <div id="lg-detail"></div>
    </section>
</div>
<script defer src="{{ asset('leaflet-leaflet.js') }}"></script>
<script defer src="{{ asset('js/grid-profile.js') }}?v=2"></script>
<script defer src="{{ asset('js/local-grid.js') }}?v=2"></script>
@endsection
