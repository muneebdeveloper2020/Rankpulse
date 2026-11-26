<tr class="keyword-entry-row">
    <td class="keyword-entry-main" data-label="Keyword">
        <label class="sr-only" for="term-{{ $index }}">Keyword</label>
        <rp-field class="keyword-input-wrap">
            <svg class="keyword-input-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="9" cy="9" r="6" />
                <path d="M14 14l4 4" stroke-linecap="round" />
            </svg>
            <input id="term-{{ $index }}" class="keyword-term" name="rows[{{ $index }}][term]" value="{{ $entry['term'] ?? '' }}" maxlength="700" placeholder="e.g. best seo tools 2026, rank tracker" autocomplete="off">
        </rp-field>
    </td>
    <td data-label="Country">
        <label class="sr-only" for="country-{{ $index }}">Country</label>
        <rp-field class="table-field"><select id="country-{{ $index }}" class="keyword-country" name="rows[{{ $index }}][country_code]">
            @foreach($countries as $country)
                <option value="{{ $country->country_code }}" data-language="{{ $country->default_language ?? config('rankpulse.countries.'.$country->country_code.'.language_code','en') }}" {{ ($entry['country_code'] ?? 'US')===$country->country_code?'selected':'' }}>{{ $country->name }} ({{ $country->country_code }})</option>
            @endforeach
        </select></rp-field>
    </td>
    <td data-label="Language">
        <label class="sr-only" for="language-{{ $index }}">Language</label>
        <rp-field class="table-field"><select id="language-{{ $index }}" class="keyword-language" name="rows[{{ $index }}][language_code]">
            @foreach($languages as $language)
                <option value="{{ $language->language_code }}" {{ ($entry['language_code'] ?? 'en')===$language->language_code?'selected':'' }}>{{ $language->name }}</option>
            @endforeach
        </select></rp-field>
    </td>
    <td data-label="Search engine">
        <span class="engine-pill" title="Google Organic Search">
            <span class="engine-logo-badge">G</span>
            <span>Google organic</span>
        </span>
    </td>
    <td data-label="Devices">
        <div class="device-pair" role="group" aria-label="Device selection">
            <label class="device-chip" title="Track on Desktop">
                <input type="checkbox" class="keyword-device" name="rows[{{ $index }}][desktop]" value="1" {{ array_key_exists('desktop',$entry) || $entry===[]?'checked':'' }}>
                <span>
                    <svg class="device-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="2" y="3" width="16" height="11" rx="2" />
                        <path d="M8 17h4M10 14v3" stroke-linecap="round" />
                    </svg>
                    <small>Desktop</small>
                </span>
            </label>
            <label class="device-chip" title="Track on Mobile">
                <input type="checkbox" class="keyword-device" name="rows[{{ $index }}][mobile]" value="1" {{ array_key_exists('mobile',$entry)?'checked':'' }}>
                <span>
                    <svg class="device-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="5" y="2" width="10" height="16" rx="2.5" />
                        <circle cx="10" cy="15" r="0.8" fill="currentColor" />
                    </svg>
                    <small>Mobile</small>
                </span>
            </label>
        </div>
    </td>
    <td class="keyword-entry-actions" data-label="Actions">
        <button type="button" class="row-icon duplicate-row" title="Duplicate this keyword row" aria-label="Duplicate row">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <rect x="7" y="7" width="10" height="10" rx="2" />
                <path d="M4 13V5a2 2 0 0 1 2-2h8" stroke-linecap="round" />
            </svg>
        </button>
        <button type="button" class="row-icon remove-row" title="Delete this keyword row" aria-label="Remove row">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M5 5l10 10M15 5L5 15" stroke-linecap="round" />
            </svg>
        </button>
    </td>
</tr>
