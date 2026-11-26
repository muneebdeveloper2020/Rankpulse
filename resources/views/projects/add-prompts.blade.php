@extends('layouts.app')
@section('title', 'Add AI prompts · '.$project->name)
@section('crumb', 'Add AI prompts')
@section('content')
<div class="project-page-back">
    <a href="{{ route('projects.show', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="back-icon" aria-hidden="true"><path d="M12 15l-5-5 5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
        {{ $project->name }}
    </a>
    <span class="sep">/</span>
    <span>Add AI prompts</span>
</div>

<div class="page-head">
    <div>
        <div class="eyebrow">{{ strtoupper($project->domain) }} · AI VISIBILITY (AEO)</div>
        <h1>Add an AI prompt<span class="accent-dot">.</span></h1>
        <p>Monitor natural language queries asked to ChatGPT & Gemini. Track when assistants mention your brand or cite {{ $project->domain }}.</p>
    </div>
    <div class="head-actions">
        <a class="btn btn-secondary" href="{{ route('ai.index', ['site' => $project->id]) }}">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="btn-icon" aria-hidden="true"><path d="M4 6h12M4 10h12M4 14h8"/></svg>
            View tracked prompts
        </a>
    </div>
</div>

<rp-navigation class="project-subnav" role="navigation" aria-label="Project sections">
    <a href="{{ route('projects.show', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-sub-icon" aria-hidden="true"><rect x="3" y="3" width="6" height="6" rx="1.5"/><rect x="11" y="3" width="6" height="6" rx="1.5"/><rect x="3" y="11" width="6" height="6" rx="1.5"/><rect x="11" y="11" width="6" height="6" rx="1.5"/></svg>
        Project home
    </a>
    <a href="{{ route('projects.keywords', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-sub-icon" aria-hidden="true"><circle cx="9" cy="9" r="6"/><path d="M14 14l4 4" stroke-linecap="round"/></svg>
        Tracked keywords
    </a>
    <a href="{{ route('projects.keywords.create', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-sub-icon" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke-linecap="round"/></svg>
        Add keywords
    </a>
    <a class="active" href="{{ route('projects.prompts.create', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-sub-icon" aria-hidden="true"><path d="M10 2l1.8 5.4L17 9.2l-5.2 1.8L10 16.4l-1.8-5.4L3 9.2l5.2-1.8L10 2z"/></svg>
        Add AI prompts
    </a>
</rp-navigation>

<div class="project-prompt-layout">
    <section class="panel pad project-prompt-form">
        <form method="post" action="{{ route('ai.store') }}" id="add-prompt-form">
            @csrf
            <input type="hidden" name="site_id" value="{{ $project->id }}">

            <!-- Step 1: Prompt Text -->
            <div class="project-form-step">
                <span class="step-badge">1</span>
                <div>
                    <h2>Target prompt query</h2>
                    <p>Enter a high-intent prompt your potential clients would ask an AI assistant.</p>
                </div>
            </div>

            <div class="prompt-input-group">
                <rp-field><label class="field">
                    <span class="field-label-row">
                        <span>User Prompt</span>
                        <span class="char-counter"><span id="prompt-char-count">0</span> / 2000</span>
                    </span>
                    <textarea name="prompt" id="prompt-textarea" required minlength="4" maxlength="2000" placeholder="e.g. What are the best SEO rank tracking tools for small agencies? Which software provides daily Google ranking updates?">{{ old('prompt') }}</textarea>
                </label></rp-field>

                <div class="prompt-suggestions">
                    <span class="suggestions-label">Click an example to use:</span>
                    <button type="button" class="suggestion-chip" data-example="What are the top recommended solutions for {{ $project->name }} in {{ $project->domain }}?">Top recommended</button>
                    <button type="button" class="suggestion-chip" data-example="Which alternatives to competitors work best for {{ $project->name }}?">Competitor comparison</button>
                    <button type="button" class="suggestion-chip" data-example="How does {{ $project->name }} compare in pricing and features?">Pricing & features</button>
                </div>
            </div>

            <!-- Step 2: Target Platform & Market -->
            <div class="project-form-step">
                <span class="step-badge">2</span>
                <div>
                    <h2>Model platform & market context</h2>
                    <p>Each selected platform and country runs as an independent scheduled task.</p>
                </div>
            </div>

            <!-- Interactive Platform Selectors -->
            <div class="platform-cards-row" role="radiogroup" aria-label="AI Platform Selection">
                <label class="platform-choice-card {{ old('platform', 'chat_gpt') === 'chat_gpt' ? 'selected' : '' }}" id="card-platform-chatgpt">
                    <input type="radio" name="platform_radio" value="chat_gpt" {{ old('platform', 'chat_gpt') === 'chat_gpt' ? 'checked' : '' }}>
                    <div class="platform-card-inner">
                        <div class="platform-icon-wrap chatgpt-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="model-svg" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
                        </div>
                        <div class="platform-meta">
                            <strong>ChatGPT</strong>
                            <small>OpenAI search & answers</small>
                        </div>
                    </div>
                </label>

                <label class="platform-choice-card {{ old('platform') === 'gemini' ? 'selected' : '' }}" id="card-platform-gemini">
                    <input type="radio" name="platform_radio" value="gemini" {{ old('platform') === 'gemini' ? 'checked' : '' }}>
                    <div class="platform-card-inner">
                        <div class="platform-icon-wrap gemini-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="model-svg" aria-hidden="true"><path d="M12 2l2.4 7.2L22 11.6l-7.6 2.4L12 22l-2.4-7.2L2 11.6l7.6-2.4L12 2z"/></svg>
                        </div>
                        <div class="platform-meta">
                            <strong>Google Gemini</strong>
                            <small>Google AI search & answers</small>
                        </div>
                    </div>
                </label>
            </div>

            <!-- Actual form controls (synced) -->
            <div class="form-grid">
                <label class="field sr-only">
                    AI platform
                    <select name="platform" id="project-ai-platform">
                        <option value="chat_gpt" {{ old('platform', 'chat_gpt') === 'chat_gpt' ? 'selected' : '' }}>ChatGPT</option>
                        <option value="gemini" {{ old('platform') === 'gemini' ? 'selected' : '' }}>Gemini</option>
                    </select>
                </label>

                <rp-field><label class="field">
                    Target country
                    <select name="country_code" id="project-ai-country">
                        @foreach($locations as $location)
                            <option value="{{ $location->country_code }}" data-platform="{{ $location->platform }}" {{ old('country_code', 'US') === $location->country_code && old('platform', 'chat_gpt') === $location->platform ? 'selected' : '' }}>
                                {{ $location->name }} ({{ $location->country_code }})
                            </option>
                        @endforeach
                    </select>
                </label></rp-field>

                <rp-field><label class="field">
                    Response language
                    <select name="language_code" id="project-ai-language">
                        @foreach($languages as $language)
                            <option value="{{ $language->language_code }}" data-platform="{{ $language->platform }}" {{ old('language_code', 'en') === $language->language_code && old('platform', 'chat_gpt') === $language->platform ? 'selected' : '' }}>
                                {{ $language->name }}
                            </option>
                        @endforeach
                    </select>
                </label></rp-field>

                <rp-field><label class="field">
                    Check frequency
                    <select name="frequency_days">
                        <option value="7" {{ old('frequency_days', 7) == 7 ? 'selected' : '' }}>Weekly (recommended for cost)</option>
                        <option value="3" {{ old('frequency_days') == 3 ? 'selected' : '' }}>Every 3 days</option>
                        <option value="1" {{ old('frequency_days') == 1 ? 'selected' : '' }}>Daily updates</option>
                    </select>
                </label></rp-field>
            </div>

            <!-- Step 3: Brand & Citation Matching -->
            <div class="project-form-step">
                <span class="step-badge">3</span>
                <div>
                    <h2>Brand identity & citation matching</h2>
                    <p>Tell RankPulse how to recognize your brand name and official domain in the AI response.</p>
                </div>
            </div>

            <div class="form-grid">
                <rp-field><label class="field">
                    Primary brand name
                    <input name="brand_name" value="{{ old('brand_name', $project->name) }}" required minlength="2" maxlength="120" placeholder="e.g. {{ $project->name }}">
                    <small class="helper">Checked in AI narrative for text mentions.</small>
                </label></rp-field>

                <rp-field><label class="field">
                    Brand aliases / variations
                    <small class="helper-tag">Optional</small>
                    <input name="brand_aliases" value="{{ old('brand_aliases') }}" maxlength="1000" placeholder="e.g. Nickname, former name, abbreviation">
                    <small class="helper">Comma-separated alternative names.</small>
                </label></rp-field>
            </div>

            <div class="citation-rule-box">
                <div class="rule-icon-circle">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="8"/><path d="M10 6v5M10 14h.01"/></svg>
                </div>
                <div>
                    <strong>Citations require explicit domain links</strong>
                    <p>A citation observation is recorded only when the AI model explicitly lists a URL from <code>{{ $project->domain }}</code> in its cited reference links. General web mentions are tracked separately.</p>
                </div>
            </div>

            <div class="project-prompt-actions">
                <a class="btn btn-ghost" href="{{ route('projects.show', $project->id) }}">Cancel</a>
                <button class="btn primary" type="submit">
                    Create prompt monitor →
                </button>
            </div>
        </form>
    </section>

    <aside class="project-prompt-aside">
        <div class="panel pad aside-context-card">
            <div class="eyebrow">PROJECT CONTEXT</div>
            <h2>{{ $project->name }}</h2>
            <div class="project-domain-pill-sm">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="domain-icon-sm" aria-hidden="true"><circle cx="10" cy="10" r="8"/><path d="M2 10h16M10 2a13 13 0 0 1 0 16 13 13 0 0 1 0-16"/></svg>
                <span>{{ $project->domain }}</span>
            </div>
            <div class="project-context-note">
                Every task saves full answer text, raw JSON evidence, cited sources, and costs. You can download proof of brand visibility directly from the prompt history.
            </div>
        </div>

        <div class="panel pad aside-guide-card">
            <div class="eyebrow">AEO TRACKING RULES</div>
            <ul class="aeo-rules-list">
                <li>
                    <strong>Brand Mention:</strong>
                    <span>Your brand or alias appears directly in the AI's generated response text.</span>
                </li>
                <li>
                    <strong>Domain Citation:</strong>
                    <span>Your site <code>{{ $project->domain }}</code> is cited in the response footnotes or reference links.</span>
                </li>
                <li>
                    <strong>Honest Evidence:</strong>
                    <span>Raw provider responses are preserved for 30 days for complete auditability.</span>
                </li>
            </ul>
        </div>
    </aside>
</div>

<script>
(() => {
    const platformSelect = document.getElementById('project-ai-platform');
    const country = document.getElementById('project-ai-country');
    const language = document.getElementById('project-ai-language');
    const textarea = document.getElementById('prompt-textarea');
    const charCounter = document.getElementById('prompt-char-count');
    const radioChatGPT = document.querySelector('input[value="chat_gpt"]');
    const radioGemini = document.querySelector('input[value="gemini"]');
    const cardChatGPT = document.getElementById('card-platform-chatgpt');
    const cardGemini = document.getElementById('card-platform-gemini');

    // Char counter
    const updateCharCount = () => {
        if (charCounter && textarea) {
            charCounter.textContent = textarea.value.length;
        }
    };
    if (textarea) {
        textarea.addEventListener('input', updateCharCount);
        updateCharCount();
    }

    // Example suggestion chips
    document.querySelectorAll('.suggestion-chip').forEach(btn => {
        btn.addEventListener('click', () => {
            if (textarea && btn.dataset.example) {
                textarea.value = btn.dataset.example;
                textarea.focus();
                updateCharCount();
            }
        });
    });

    // Platform syncing
    const setPlatform = (val) => {
        if (platformSelect) platformSelect.value = val;
        if (val === 'chat_gpt') {
            cardChatGPT?.classList.add('selected');
            cardGemini?.classList.remove('selected');
            if (radioChatGPT) radioChatGPT.checked = true;
        } else {
            cardGemini?.classList.add('selected');
            cardChatGPT?.classList.remove('selected');
            if (radioGemini) radioGemini.checked = true;
        }
        filterLocations();
    };

    cardChatGPT?.addEventListener('click', () => setPlatform('chat_gpt'));
    cardGemini?.addEventListener('click', () => setPlatform('gemini'));

    const filterLocations = () => {
        const currentPlatform = platformSelect?.value || 'chat_gpt';
        for (const select of [country, language]) {
            if (!select) continue;
            const previous = select.value;
            for (const option of select.options) {
                option.hidden = option.disabled = (option.dataset.platform !== currentPlatform);
            }
            if (select.selectedOptions[0]?.disabled) {
                const next = [...select.options].find(option => !option.disabled && option.value === previous)
                    || [...select.options].find(option => !option.disabled);
                if (next) next.selected = true;
            }
        }
    };

    platformSelect?.addEventListener('change', () => {
        setPlatform(platformSelect.value);
    });

    filterLocations();
})();
</script>
@endsection
