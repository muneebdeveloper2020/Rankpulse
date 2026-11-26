@extends('layouts.app')
@section('title', 'Add keywords · '.$project->name)
@section('crumb', 'Add keywords')
@section('content')
<div class="project-page-back">
    <a href="{{ route('projects.show', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="back-icon" aria-hidden="true"><path d="M12 15l-5-5 5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
        {{ $project->name }}
    </a>
    <span class="sep">/</span>
    <span>Add keywords</span>
</div>

<div class="page-head">
    <div>
        <div class="eyebrow">{{ strtoupper($project->domain) }} · GOOGLE ORGANIC</div>
        <h1>Add keywords<span class="accent-dot">.</span></h1>
        <p>Configure search queries, target markets, and devices. Each selected device creates a distinct tracked combination.</p>
    </div>
    @unless($access->isRestricted())
    <div class="project-cap-widget">
        <div class="cap-header">
            <span class="cap-label">Workspace Capacity</span>
            <span class="cap-slots"><strong>{{ max(0, $org->combination_limit - $usage) }}</strong> left</span>
        </div>
        <div class="cap-progress-track" role="progressbar" aria-valuenow="{{ $usage }}" aria-valuemin="0" aria-valuemax="{{ $org->combination_limit }}" aria-label="Combination usage">
            <div class="cap-progress-bar" style="width: {{ min(100, round(($usage / max(1, $org->combination_limit)) * 100)) }}%"></div>
        </div>
        <div class="cap-footer">
            <span>{{ $usage }} used</span>
            <span>Limit: {{ $org->combination_limit }}</span>
        </div>
    </div>
    @endunless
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
    <a class="active" href="{{ route('projects.keywords.create', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-sub-icon" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke-linecap="round"/></svg>
        Add keywords
    </a>
    <a href="{{ route('projects.prompts.create', $project->id) }}">
        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="nav-sub-icon" aria-hidden="true"><path d="M10 2l1.8 5.4L17 9.2l-5.2 1.8L10 16.4l-1.8-5.4L3 9.2l5.2-1.8L10 2z"/></svg>
        Add AI prompts
    </a>
</rp-navigation>

<form method="post" action="{{ route('projects.keywords.store', $project->id) }}" id="project-keyword-form">
@csrf
<section class="panel keyword-builder">
    <div class="panel-head keyword-builder-head">
        <div>
            <div class="eyebrow">TRACKING SETUP</div>
            <h2>Keywords <span id="row-count" class="badge-count">(0 combinations)</span></h2>
        </div>
        <div class="builder-head-controls">
            <button type="button" class="btn btn-ghost" id="toggle-bulk-paste" aria-expanded="false" aria-controls="bulk-paste-panel">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="btn-icon" aria-hidden="true"><path d="M7 4h6a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM9 2h2a1 1 0 0 1 1 1v1H8V3a1 1 0 0 1 1-1z"/></svg>
                Paste list
            </button>
            <rp-field class="frequency-field"><label class="field">
                <span class="sr-only">Check frequency</span>
                <select name="frequency_days" aria-label="Check frequency">
                    <option value="1" {{ old('frequency_days', 1) == 1 ? 'selected' : '' }}>Daily updates</option>
                    <option value="3" {{ old('frequency_days') == 3 ? 'selected' : '' }}>Every 3 days</option>
                    <option value="7" {{ old('frequency_days') == 7 ? 'selected' : '' }}>Weekly (budget-friendly)</option>
                </select>
            </label></rp-field>
        </div>
    </div>

    <!-- Quick bulk paste drawer -->
    <div id="bulk-paste-panel" class="bulk-paste-panel" hidden>
        <div class="bulk-paste-inner">
            <div class="bulk-paste-header">
                <strong>Paste multiple keywords (one per line)</strong>
                <button type="button" class="btn-close-ghost" id="close-bulk-paste" aria-label="Close paste panel">×</button>
            </div>
            <p class="bulk-paste-desc">Paste search terms below. Each row will inherit the country, language, and device settings of the first row.</p>
            <textarea id="bulk-keywords-input" placeholder="seo rank tracker&#10;google ranking software&#10;local search checker" rows="5"></textarea>
            <div class="bulk-paste-actions">
                <button type="button" class="btn primary btn-sm" id="apply-bulk-keywords">Add to table</button>
                <button type="button" class="btn btn-ghost btn-sm" id="cancel-bulk-paste">Cancel</button>
            </div>
        </div>
    </div>

    <!-- Batch action toolbar -->
    <div class="batch-toolbar">
        <span class="batch-label">Quick actions:</span>
        <button type="button" class="batch-chip" id="batch-apply-first" title="Copy country, language, and devices from row 1 to all rows">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="chip-icon" aria-hidden="true"><path d="M4 4h12v12H4zM4 9h12"/></svg>
            Apply row 1 to all
        </button>
        <button type="button" class="batch-chip" id="batch-all-desktop" title="Check desktop for all rows">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="chip-icon" aria-hidden="true"><rect x="2" y="3" width="16" height="11" rx="2"/></svg>
            All Desktop
        </button>
        <button type="button" class="batch-chip" id="batch-all-mobile" title="Check mobile for all rows">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="chip-icon" aria-hidden="true"><rect x="5" y="2" width="10" height="16" rx="2.5"/></svg>
            All Mobile
        </button>
        <button type="button" class="batch-chip" id="batch-both-devices" title="Check both desktop & mobile for all rows">
            Both devices
        </button>
        <span class="batch-note">
            <span class="note-dot"></span> Google organic · Top {{ config('rankpulse.depth', 20) }} depth
        </span>
    </div>

    <div class="keyword-grid-scroll">
        <table class="keyword-entry-table">
            <thead>
                <tr>
                    <th scope="col">Keyword phrase</th>
                    <th scope="col">Market / Country</th>
                    <th scope="col">Language</th>
                    <th scope="col">Search engine</th>
                    <th scope="col">Devices</th>
                    <th scope="col"><span class="sr-only">Row actions</span></th>
                </tr>
            </thead>
            <tbody id="keyword-rows">
                @php($entryRows = old('rows', [[],[],[]]))
                @foreach($entryRows as $index => $entry)
                    @include('projects.keyword-row', ['index' => $index, 'entry' => $entry])
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="keyword-builder-footer">
        <div class="footer-left">
            <button class="btn btn-secondary" type="button" id="add-keyword-row">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="btn-icon" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke-linecap="round"/></svg>
                Add another row
            </button>
            <span class="keyboard-hint"><kbd>Enter</kbd> in search phrase to add next row</span>
        </div>
        <div class="footer-right">
            <a class="btn btn-ghost" href="{{ route('projects.keywords', $project->id) }}">Cancel</a>
            <button class="btn primary" type="submit" id="save-keywords">
                Save keywords →
            </button>
        </div>
    </div>
</section>
</form>

<template id="keyword-row-template">@include('projects.keyword-row', ['index' => '__INDEX__', 'entry' => []])</template>

<div class="project-import">
    <details>
        <summary>
            <span class="import-summary-title">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="import-icon" aria-hidden="true"><path d="M4 14v2a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-2M10 3v10M6 8l4-4 4 4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Or upload a keyword CSV in bulk
            </span>
            <span class="chevron">⌄</span>
        </summary>
        <div class="project-import-inner">
            <p>Import up to 250 keywords from the first column of your CSV. Configure shared parameters for the imported set below.</p>
            <form method="post" action="{{ route('keywords.import') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="site_id" value="{{ $project->id }}">
                <input type="hidden" name="return_to" value="project">
                <div class="project-import-fields">
                    <label class="field file-field">
                        CSV file
                        <input type="file" name="file" accept=".csv,text/csv" required>
                    </label>
                    <label class="field">
                        Country
                        <select name="country_code">
                            @foreach($countries as $country)
                                <option value="{{ $country->country_code }}" {{ $country->country_code === 'US' ? 'selected' : '' }}>{{ $country->name }} ({{ $country->country_code }})</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        Language
                        <select name="language_code">
                            @foreach($languages as $language)
                                <option value="{{ $language->language_code }}" {{ $language->language_code === 'en' ? 'selected' : '' }}>{{ $language->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        Device
                        <select name="device">
                            <option value="desktop">Desktop only</option>
                            <option value="mobile">Mobile only</option>
                        </select>
                    </label>
                    <label class="field">
                        Frequency
                        <select name="frequency_days">
                            <option value="1">Daily</option>
                            <option value="3">Every 3 days</option>
                            <option value="7">Weekly</option>
                        </select>
                    </label>
                </div>
                <div class="import-submit-row">
                    <button class="btn primary" type="submit">Import CSV into project →</button>
                </div>
            </form>
        </div>
    </details>
</div>

<div class="project-footer-note">
    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="info-note-icon" aria-hidden="true"><circle cx="10" cy="10" r="8"/><path d="M10 9v5M10 6h.01" stroke-linecap="round"/></svg>
    <span>Only completed provider checks produce rankings. Pending and failed checks are shown separately on the project keyword screen.</span>
</div>

<script>
(() => {
    const rows = document.getElementById('keyword-rows');
    const template = document.getElementById('keyword-row-template').innerHTML;
    let nextIndex = {{ $entryRows ? max(array_keys($entryRows))+1 : 0 }};

    const update = () => {
        let count = 0;
        rows.querySelectorAll('tr').forEach(row => {
            const term = row.querySelector('.keyword-term');
            if (term && term.value.trim()) {
                count += row.querySelectorAll('.keyword-device:checked').length;
            }
        });
        const countBadge = document.getElementById('row-count');
        const saveBtn = document.getElementById('save-keywords');
        if (countBadge) countBadge.textContent = `(${count} combination${count === 1 ? '' : 's'})`;
        if (saveBtn) saveBtn.textContent = count ? `Save ${count} combination${count === 1 ? '' : 's'} →` : 'Save keywords →';
    };

    const addRow = (initialTerm = '') => {
        rows.insertAdjacentHTML('beforeend', template.replaceAll('__INDEX__', String(nextIndex++)));
        const newRow = rows.lastElementChild;
        const input = newRow.querySelector('.keyword-term');
        if (initialTerm) {
            input.value = initialTerm;
        } else {
            input.focus();
        }
        update();
        return newRow;
    };

    document.getElementById('add-keyword-row').addEventListener('click', () => addRow());

    // Enter in keyword input adds next row
    rows.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target.classList.contains('keyword-term')) {
            e.preventDefault();
            const currentRow = e.target.closest('tr');
            if (currentRow === rows.lastElementChild) {
                addRow();
            } else {
                const nextRow = currentRow.nextElementSibling;
                if (nextRow) nextRow.querySelector('.keyword-term')?.focus();
            }
        }
    });

    rows.addEventListener('input', update);
    rows.addEventListener('change', event => {
        if (event.target.classList.contains('keyword-device')) {
            const devices = event.target.closest('tr').querySelectorAll('.keyword-device');
            if (![...devices].some(device => device.checked)) event.target.checked = true;
        }
        if (event.target.classList.contains('keyword-country')) {
            const language = event.target.closest('tr').querySelector('.keyword-language');
            const suggested = event.target.selectedOptions[0]?.dataset.language;
            if (suggested && [...language.options].some(option => option.value === suggested)) {
                language.value = suggested;
            }
        }
        update();
    });

    rows.addEventListener('click', event => {
        const duplicate = event.target.closest('.duplicate-row');
        const remove = event.target.closest('.remove-row');
        if (duplicate) {
            const source = duplicate.closest('tr');
            rows.insertAdjacentHTML('beforeend', template.replaceAll('__INDEX__', String(nextIndex++)));
            const target = rows.lastElementChild;
            for (const className of ['keyword-term', 'keyword-country', 'keyword-language']) {
                target.querySelector('.' + className).value = source.querySelector('.' + className).value;
            }
            const sourceDevices = source.querySelectorAll('.keyword-device');
            const targetDevices = target.querySelectorAll('.keyword-device');
            targetDevices.forEach((input, index) => {
                input.checked = sourceDevices[index].checked;
            });
            target.querySelector('.keyword-term').focus();
            update();
        }
        if (remove) {
            remove.closest('tr').remove();
            if (!rows.children.length) addRow();
            update();
        }
    });

    // Quick bulk paste
    const pasteToggle = document.getElementById('toggle-bulk-paste');
    const pastePanel = document.getElementById('bulk-paste-panel');
    const closePaste = document.getElementById('close-bulk-paste');
    const cancelPaste = document.getElementById('cancel-bulk-paste');
    const applyPaste = document.getElementById('apply-bulk-keywords');
    const pasteTextarea = document.getElementById('bulk-keywords-input');

    const togglePastePanel = (show) => {
        if (show === undefined) show = pastePanel.hidden;
        pastePanel.hidden = !show;
        pasteToggle.setAttribute('aria-expanded', String(show));
        if (show) pasteTextarea.focus();
    };

    if (pasteToggle) pasteToggle.addEventListener('click', () => togglePastePanel());
    if (closePaste) closePaste.addEventListener('click', () => togglePastePanel(false));
    if (cancelPaste) cancelPaste.addEventListener('click', () => togglePastePanel(false));

    if (applyPaste) {
        applyPaste.addEventListener('click', () => {
            const text = pasteTextarea.value.trim();
            if (!text) return;
            const terms = text.split('\n').map(t => t.trim()).filter(Boolean);
            if (!terms.length) return;

            // Grab first row settings to copy
            const firstRow = rows.querySelector('tr');
            const countryVal = firstRow ? firstRow.querySelector('.keyword-country').value : 'US';
            const langVal = firstRow ? firstRow.querySelector('.keyword-language').value : 'en';
            const desktopChecked = firstRow ? firstRow.querySelectorAll('.keyword-device')[0].checked : true;
            const mobileChecked = firstRow ? firstRow.querySelectorAll('.keyword-device')[1].checked : false;

            // If first row is empty, fill it first
            let startIdx = 0;
            if (firstRow && !firstRow.querySelector('.keyword-term').value.trim()) {
                firstRow.querySelector('.keyword-term').value = terms[0];
                startIdx = 1;
            }

            for (let i = startIdx; i < terms.length; i++) {
                const newRow = addRow(terms[i]);
                newRow.querySelector('.keyword-country').value = countryVal;
                newRow.querySelector('.keyword-language').value = langVal;
                const devs = newRow.querySelectorAll('.keyword-device');
                if (devs[0]) devs[0].checked = desktopChecked;
                if (devs[1]) devs[1].checked = mobileChecked;
            }

            pasteTextarea.value = '';
            togglePastePanel(false);
            update();
        });
    }

    // Batch actions
    document.getElementById('batch-apply-first')?.addEventListener('click', () => {
        const firstRow = rows.querySelector('tr');
        if (!firstRow) return;
        const countryVal = firstRow.querySelector('.keyword-country').value;
        const langVal = firstRow.querySelector('.keyword-language').value;
        const desktopChecked = firstRow.querySelectorAll('.keyword-device')[0].checked;
        const mobileChecked = firstRow.querySelectorAll('.keyword-device')[1].checked;

        rows.querySelectorAll('tr').forEach((row, i) => {
            if (i === 0) return;
            row.querySelector('.keyword-country').value = countryVal;
            row.querySelector('.keyword-language').value = langVal;
            const devs = row.querySelectorAll('.keyword-device');
            if (devs[0]) devs[0].checked = desktopChecked;
            if (devs[1]) devs[1].checked = mobileChecked;
        });
        update();
    });

    document.getElementById('batch-all-desktop')?.addEventListener('click', () => {
        rows.querySelectorAll('tr').forEach(row => {
            const devs = row.querySelectorAll('.keyword-device');
            if (devs[0]) devs[0].checked = true;
            if (devs[1]) devs[1].checked = false;
        });
        update();
    });

    document.getElementById('batch-all-mobile')?.addEventListener('click', () => {
        rows.querySelectorAll('tr').forEach(row => {
            const devs = row.querySelectorAll('.keyword-device');
            if (devs[0]) devs[0].checked = false;
            if (devs[1]) devs[1].checked = true;
        });
        update();
    });

    document.getElementById('batch-both-devices')?.addEventListener('click', () => {
        rows.querySelectorAll('tr').forEach(row => {
            const devs = row.querySelectorAll('.keyword-device');
            if (devs[0]) devs[0].checked = true;
            if (devs[1]) devs[1].checked = true;
        });
        update();
    });

    update();
})();
</script>
@endsection
