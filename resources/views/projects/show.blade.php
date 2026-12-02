@extends('layouts.app')
@section('title', $project->name)
@section('crumb', $project->name)
@section('content')
<div class="project-hero">
    <div class="project-hero-copy">
        <div class="hero-top-meta">
            <span class="eyebrow">PROJECT WORKSPACE</span>
            <span class="hero-live-pill">
                <span class="status-pulse-dot"></span>
                Active project
            </span>
        </div>
        <h1>{{ $project->name }}<span class="accent-dot">.</span></h1>
        <div class="project-domain-pill">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="domain-icon" aria-hidden="true"><circle cx="10" cy="10" r="8"/><path d="M2 10h16M10 2a13 13 0 0 1 0 16 13 13 0 0 1 0-16"/></svg>
            <span>{{ $project->domain }}</span>
        </div>
        <div class="project-hero-stats">
            <div class="hero-stat-card">
                <span class="stat-number">{{ $keywordCount }}</span>
                <span class="stat-label">keyword {{ $keywordCount === 1 ? 'combination' : 'combinations' }}</span>
            </div>
            <div class="hero-stat-card">
                <span class="stat-number">{{ $promptCount }}</span>
                <span class="stat-label">AI {{ $promptCount === 1 ? 'prompt' : 'prompts' }}</span>
            </div>
        </div>
    </div>
    <div class="project-hero-brand">
        <x-site-image :site="$project" class="project-hero-mark" />
        @if($canEdit)
        <a href="{{ route('sites') }}#logo-{{ $project->id }}">{{ $project->logo_path ? 'Change logo' : 'Upload logo' }}</a>
        @endif
        <a href="#project-settings">Alert settings ↓</a>
    </div>
</div>

@if($canEdit)
<div class="project-section-heading">
    <div>
        <div class="eyebrow">CHOOSE A STARTING POINT</div>
        <h2>What would you like to track?</h2>
        <p>Both tracking methods belong to this project. You can run Google organic checks, AI answer scans, or both simultaneously.</p>
    </div>
    <a class="text-link" href="{{ route('sites') }}">
        <span>All projects</span>
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="arrow-icon" aria-hidden="true"><path d="M5 10h10M11 6l4 4-4 4"/></svg>
    </a>
</div>

<div class="project-choice-grid">
    <a class="project-choice rank" href="{{ route('projects.keywords.create', $project->id) }}">
        <div class="choice-top">
            <span class="project-choice-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
            </span>
            <span class="choice-badge">{{ $keywordCount > 0 ? $keywordCount.' tracked' : 'Recommended first' }}</span>
        </div>
        <span class="project-choice-kicker">GOOGLE SEARCH RANKINGS</span>
        <strong>Add keywords</strong>
        <span class="project-choice-description">
            Track daily and weekly organic Google positions for {{ $project->domain }} across countries, languages, and desktop vs mobile devices. Top {{ config('rankpulse.depth', 20) }} depth with competitor tracking.
        </span>
        <div class="choice-features">
            <span>✓ Top {{ config('rankpulse.depth', 20) }} SERP depth</span>
            <span>✓ Desktop & mobile</span>
            <span>✓ Competitor extraction</span>
        </div>
        <span class="project-choice-footer">
            {{ $keywordCount ? 'Manage & add keywords' : 'Start ranking tracking' }}
            <b aria-hidden="true">↗</b>
        </span>
    </a>

    <a class="project-choice ai" href="{{ route('projects.prompts.create', $project->id) }}">
        <div class="choice-top">
            <span class="project-choice-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l2.4 7.2L22 11.6l-7.6 2.4L12 22l-2.4-7.2L2 11.6l7.6-2.4L12 2z"/></svg>
            </span>
            <span class="choice-badge ai-badge">{{ $promptCount > 0 ? $promptCount.' tracked' : 'AEO / LLM Visibility' }}</span>
        </div>
        <span class="project-choice-kicker">AI ANSWER CITATIONS</span>
        <strong>Add prompts</strong>
        <span class="project-choice-description">
            Track whether ChatGPT and Google Gemini recommend your brand or cite pages on {{ $project->domain }} when answering user queries.
        </span>
        <div class="choice-features">
            <span>✓ ChatGPT & Gemini</span>
            <span>✓ Brand mentions</span>
            <span>✓ Domain citations</span>
        </div>
        <span class="project-choice-footer">
            {{ $promptCount ? 'Manage & add prompts' : 'Start AI visibility tracking' }}
            <b aria-hidden="true">↗</b>
        </span>
    </a>
</div>
@endif

@if($keywordCount || $promptCount)
<div class="project-section-heading project-section-heading-lower">
    <div>
        <div class="eyebrow">RECENT ACTIVITY</div>
        <h2>Project overview & searches</h2>
    </div>
    <div class="section-actions">
        <a class="btn btn-sm" href="{{ route('projects.keywords', $project->id) }}">View keyword table</a>
        <a class="btn btn-sm" href="{{ route('ai.index', ['site' => $project->id]) }}">View AI prompts</a>
    </div>
</div>

<div class="project-activity-grid">
    <section class="panel">
        <div class="panel-head">
            <div>
                <div class="eyebrow">GOOGLE ORGANIC</div>
                <h2>{{ $keywordCount }} keyword {{ $keywordCount === 1 ? 'combination' : 'combinations' }}</h2>
            </div>
            <a class="text-link" href="{{ route('projects.keywords', $project->id) }}">
                <span>Open rankings</span>
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="arrow-icon" aria-hidden="true"><path d="M5 10h10M11 6l4 4-4 4"/></svg>
            </a>
        </div>
        @if($keywords->isEmpty())
            <div class="project-activity-empty">
                <p>No keywords tracked for this site yet.</p>
                @if($canEdit)
                <a class="btn primary btn-sm" href="{{ route('projects.keywords.create', $project->id) }}">Add your first keyword →</a>
                @endif
            </div>
        @else
            <div class="project-activity-list">
                @foreach($keywords as $keyword)
                    <a href="{{ route('keywords.show', $keyword->id) }}">
                        <div class="activity-main">
                            <span class="activity-term">{{ $keyword->term }}</span>
                            <small class="activity-meta">
                                <span class="tag-country">{{ $keyword->country_code }}</span>
                                <span class="tag-lang">{{ strtoupper($keyword->language_code) }}</span>
                                <span class="tag-device">{{ ucfirst($keyword->device) }}</span>
                            </small>
                        </div>
                        <div class="activity-action">
                            <span class="view-pill">View history</span>
                            <b aria-hidden="true">↗</b>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    <section class="panel">
        <div class="panel-head">
            <div>
                <div class="eyebrow">AI VISIBILITY</div>
                <h2>{{ $promptCount }} {{ $promptCount === 1 ? 'prompt' : 'prompts' }}</h2>
            </div>
            <a class="text-link" href="{{ route('ai.index', ['site' => $project->id]) }}">
                <span>Open prompts</span>
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="arrow-icon" aria-hidden="true"><path d="M5 10h10M11 6l4 4-4 4"/></svg>
            </a>
        </div>
        @if($prompts->isEmpty())
            <div class="project-activity-empty">
                <p>No AI prompts tracked for this site yet.</p>
                @if($canEdit)
                <a class="btn primary btn-sm" href="{{ route('projects.prompts.create', $project->id) }}">Add your first prompt →</a>
                @endif
            </div>
        @else
            <div class="project-activity-list">
                @foreach($prompts as $prompt)
                    <a href="{{ route('ai.show', $prompt->id) }}">
                        <div class="activity-main">
                            <span class="activity-term">{{ \Illuminate\Support\Str::limit($prompt->prompt, 72) }}</span>
                            <small class="activity-meta">
                                <span class="platform-chip {{ $prompt->platform }}">{{ $prompt->platform === 'chat_gpt' ? 'ChatGPT' : 'Gemini' }}</span>
                                <span class="tag-country">{{ $prompt->country_code }}</span>
                                <span class="tag-lang">{{ strtoupper($prompt->language_code) }}</span>
                            </small>
                        </div>
                        <div class="activity-action">
                            <span class="view-pill">View citations</span>
                            <b aria-hidden="true">↗</b>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
</div>
@else
<div class="onboarding-guide-card">
    <div class="guide-header">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="guide-icon" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
        <div>
            <strong>How tracking works for {{ $project->name }}</strong>
            <p>Select either "Add keywords" or "Add prompts" above to start your first tracking run.</p>
        </div>
    </div>
    <div class="guide-steps">
        <div class="guide-step">
            <span class="step-num">1</span>
            <div>
                <b>Enter queries or prompts</b>
                <p>Pick countries, languages, and desktop or mobile targets.</p>
            </div>
        </div>
        <div class="guide-step">
            <span class="step-num">2</span>
            <div>
                <b>Automated provider collection</b>
                <p>Scheduled jobs query real Google SERPs and AI models via queued tasks.</p>
            </div>
        </div>
        <div class="guide-step">
            <span class="step-num">3</span>
            <div>
                <b>Transparent rank evidence</b>
                <p>View verified positions, competitor comparisons, and answer citation proofs.</p>
            </div>
        </div>
    </div>
</div>
@endif

<div class="project-alert-grid">
    <section class="panel" aria-labelledby="rank-alerts-heading">
        <div class="panel-head">
            <div>
                <div class="eyebrow">RANK MOVEMENT</div>
                <h2 id="rank-alerts-heading">Alerts</h2>
            </div>
            <span class="muted">Latest 20</span>
        </div>
        @if($alerts->isEmpty())
            <div class="project-activity-empty"><p>No ranking alerts yet. Alerts appear after a completed check changes a previous result.</p></div>
        @else
            <div class="project-activity-list">
                @foreach($alerts as $alert)
                    <a href="{{ route('keywords.show', $alert->tracked_keyword_id) }}">
                        <div class="activity-main">
                            <span class="activity-term">{{ $alert->term }}</span>
                            <small class="activity-meta">{{ $alert->country_code }} · {{ ucfirst($alert->device) }} · {{ $alert->created_at }}</small>
                            @if($alert->type === 'url_changed')
                                <small class="activity-meta">{{ \Illuminate\Support\Str::limit($alert->previous_url, 48) }} → {{ \Illuminate\Support\Str::limit($alert->current_url, 48) }}</small>
                            @endif
                        </div>
                        <div class="activity-action">
                            <span class="view-pill">{{ match($alert->type) { 'rank_drop' => 'Dropped '.$alert->previous_position.' → '.$alert->current_position, 'left_top_10' => 'Left top 10', 'left_top_20' => 'Left top 20', 'url_changed' => 'Ranking URL changed', default => $alert->type } }}</span>
                            <b aria-hidden="true">↗</b>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    <section class="panel" id="project-settings" aria-labelledby="rank-settings-heading">
        <div class="panel-head">
            <div>
                <div class="eyebrow">PROJECT SETTINGS</div>
                <h2 id="rank-settings-heading">Rank alerts</h2>
            </div>
        </div>
        <div class="project-alert-settings">
            <p class="muted">Applies to this project. Each member receives at most one daily email covering their accessible projects.</p>
            @if($canEdit)
                <form method="post" action="{{ route('projects.alert-settings.update', $project->id) }}">
                    @csrf
                    @method('PATCH')
                    <label for="rank-alerts-enabled">Alert status</label>
                    <select id="rank-alerts-enabled" name="rank_alerts_enabled">
                        <option value="1" @selected($project->rank_alerts_enabled)>On</option>
                        <option value="0" @selected(!$project->rank_alerts_enabled)>Off</option>
                    </select>
                    <label for="rank-drop-threshold">Alert when a keyword drops by at least</label>
                    <div class="project-alert-threshold"><input id="rank-drop-threshold" name="rank_drop_threshold" type="number" min="1" max="100" required value="{{ old('rank_drop_threshold', $project->rank_drop_threshold) }}"><span>positions</span></div>
                    <p class="muted">Leaving the top 10 or top 20 and ranking URL changes are also tracked.</p>
                    <button class="btn primary btn-sm" type="submit">Save alert settings</button>
                </form>
            @else
                <p>Alerts {{ $project->rank_alerts_enabled ? 'on' : 'off' }} · Drop threshold: {{ $project->rank_drop_threshold }} positions</p>
            @endif
        </div>
    </section>
</div>

<div class="project-footer-note">
    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="info-note-icon" aria-hidden="true"><circle cx="10" cy="10" r="8"/><path d="M10 9v5M10 6h.01" stroke-linecap="round"/></svg>
    <span>Tracking results appear after successful provider checks. Keyword rankings and AI answer mentions remain separate measurements.</span>
</div>
@endsection
