@extends('layouts.app')
@section('title', 'Edit keyword · '.$project->name)
@section('crumb', 'Edit keyword')
@section('content')
<div class="project-page-back">
    <a href="{{ route('projects.keywords', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="back-icon" aria-hidden="true"><path d="M12 15l-5-5 5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
        {{ $project->name }} keywords
    </a>
    <span class="sep">/</span>
    <span>Edit keyword</span>
</div>

<div class="page-head">
    <div>
        <div class="eyebrow">{{ strtoupper($project->domain) }} · GOOGLE ORGANIC</div>
        <h1>Edit keyword<span class="accent-dot">.</span></h1>
        <p>Changing the phrase, country, language, or device starts tracking a different search. Existing history is kept and a fresh check is queued.</p>
    </div>
</div>

<form method="post" action="{{ route('projects.keywords.update', [$project->id, $keyword->id]) }}" class="panel project-prompt-form">
    @csrf
    @method('PATCH')
    <div class="form-grid">
        <label class="field span-2">
            Keyword phrase
            <input name="term" value="{{ old('term', $keyword->term) }}" maxlength="700" required autocomplete="off">
        </label>
        <label class="field">
            Country
            <select name="country_code">
                @foreach($countries as $country)
                    <option value="{{ $country->country_code }}" {{ old('country_code', $keyword->country_code) === $country->country_code ? 'selected' : '' }}>{{ $country->name }} ({{ $country->country_code }})</option>
                @endforeach
            </select>
        </label>
        <label class="field">
            Language
            <select name="language_code">
                @foreach($languages as $language)
                    <option value="{{ $language->language_code }}" {{ old('language_code', $keyword->language_code) === $language->language_code ? 'selected' : '' }}>{{ $language->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="field">
            Device
            <select name="device">
                <option value="desktop" {{ old('device', $keyword->device) === 'desktop' ? 'selected' : '' }}>Desktop</option>
                <option value="mobile" {{ old('device', $keyword->device) === 'mobile' ? 'selected' : '' }}>Mobile</option>
            </select>
        </label>
        <label class="field">
            Check frequency
            <select name="frequency_days">
                <option value="1" {{ old('frequency_days', $keyword->frequency_days) == 1 ? 'selected' : '' }}>Daily</option>
                <option value="3" {{ old('frequency_days', $keyword->frequency_days) == 3 ? 'selected' : '' }}>Every 3 days</option>
                <option value="7" {{ old('frequency_days', $keyword->frequency_days) == 7 ? 'selected' : '' }}>Weekly</option>
            </select>
        </label>
    </div>
    <div class="project-prompt-actions">
        <a class="btn btn-ghost" href="{{ route('projects.keywords', $project->id) }}">Cancel</a>
        <button class="btn primary" type="submit">Save changes</button>
    </div>
</form>
@endsection
