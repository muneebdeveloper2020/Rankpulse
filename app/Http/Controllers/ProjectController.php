<?php

namespace App\Http\Controllers;

use App\Services\RankCollectionService;
use App\Services\Serp\ProviderConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class ProjectController extends Controller
{
    private function project(Request $request, int $siteId): array
    {
        $access = $this->access($request);
        $org = $access->org;
        $project = $access->sites()->where('sites.id', $siteId)->first();
        abort_unless($project, 404);

        return [$org, $project];
    }

    private function catalogs(): array
    {
        $countries = DB::table('serp_locations')->orderBy('name')->get();
        if ($countries->isEmpty()) {
            $countries = collect(config('rankpulse.countries'))->map(fn ($country, $code) => (object) [
                'country_code' => $code, 'location_code' => $country['location_code'],
                'name' => $country['name'], 'default_language' => $country['language_code'],
            ])->values();
        }
        $languages = DB::table('serp_languages')->orderBy('name')->get();
        if ($languages->isEmpty()) {
            $languages = collect(['en' => 'English', 'no' => 'Norwegian', 'sv' => 'Swedish', 'da' => 'Danish', 'ar' => 'Arabic'])
                ->map(fn ($name, $code) => (object) ['language_code' => $code, 'name' => $name])->values();
        }

        return [$countries, $languages];
    }

    public function show(Request $request, int $siteId): View
    {
        [$org, $project] = $this->project($request, $siteId);
        $keywordCount = DB::table('tracked_keywords')->where('site_id', $siteId)->whereNull('archived_at')->count();
        $promptCount = DB::table('ai_prompts')->where('site_id', $siteId)->whereNull('archived_at')->count();
        $keywords = DB::table('tracked_keywords')->where('site_id', $siteId)->whereNull('archived_at')->orderByDesc('created_at')->limit(5)->get();
        $prompts = DB::table('ai_prompts')->where('site_id', $siteId)->whereNull('archived_at')->orderByDesc('created_at')->limit(5)->get();
        $alerts = DB::table('rank_alerts')->join('tracked_keywords', 'tracked_keywords.id', '=', 'rank_alerts.tracked_keyword_id')
            ->where('rank_alerts.site_id', $siteId)->orderByDesc('rank_alerts.created_at')->orderByDesc('rank_alerts.id')
            ->limit(20)->select('rank_alerts.*', 'tracked_keywords.term', 'tracked_keywords.device', 'tracked_keywords.country_code')->get();

        return view('projects.show', compact('org', 'project', 'keywordCount', 'promptCount', 'keywords', 'prompts', 'alerts'));
    }

    public function updateAlertSettings(Request $request, int $siteId): RedirectResponse
    {
        [, $project] = $this->project($request, $siteId);
        $data = $request->validate([
            'rank_alerts_enabled' => ['required', 'boolean'],
            'rank_drop_threshold' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        DB::table('sites')->where('id', $project->id)->update([
            'rank_alerts_enabled' => (bool) $data['rank_alerts_enabled'],
            'rank_drop_threshold' => (int) $data['rank_drop_threshold'], 'updated_at' => now(),
        ]);

        return redirect()->route('projects.show', $project->id)->with('success', 'Rank alert settings saved.');
    }

    public function addKeywords(Request $request, int $siteId): View
    {
        [$org, $project] = $this->project($request, $siteId);
        [$countries, $languages] = $this->catalogs();
        $usage = DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')
            ->tap($this->access($request)->scopeSites())->whereNull('tracked_keywords.archived_at')->count();

        return view('projects.add-keywords', compact('org', 'project', 'countries', 'languages', 'usage'));
    }

    public function storeKeywords(Request $request, int $siteId): RedirectResponse
    {
        [$org, $project] = $this->project($request, $siteId);
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:250'],
            'rows.*.term' => ['nullable', 'string', 'max:700'],
            'rows.*.country_code' => ['required', 'string', 'size:2'],
            'rows.*.language_code' => ['required', 'string', 'max:8'],
            'rows.*.desktop' => ['nullable', 'in:1'],
            'rows.*.mobile' => ['nullable', 'in:1'],
            'frequency_days' => ['required', 'integer', 'in:1,3,7'],
        ]);
        [$countries, $languages] = $this->catalogs();
        $countryMap = $countries->keyBy('country_code');
        $languageCodes = $languages->pluck('language_code')->all();
        $entries = [];
        foreach ($data['rows'] as $row) {
            $term = preg_replace('/\s+/u', ' ', trim($row['term'] ?? ''));
            if ($term === '') {
                continue;
            }
            $countryCode = strtoupper($row['country_code']);
            $country = $countryMap->get($countryCode);
            if (! $country || ! in_array($row['language_code'], $languageCodes, true)) {
                return back()->withErrors(['rows' => 'Choose a supported country and language for every keyword.'])->withInput();
            }
            $devices = array_keys(array_filter(['desktop' => (string) ($row['desktop'] ?? '') === '1', 'mobile' => (string) ($row['mobile'] ?? '') === '1']));
            if ($devices === []) {
                return back()->withErrors(['rows' => 'Select desktop, mobile, or both for every keyword.'])->withInput();
            }
            foreach ($devices as $device) {
                $key = hash('sha256', mb_strtolower($term).'|'.$country->location_code.'|'.$row['language_code'].'|'.$device);
                $entries[$key] = ['term' => $term, 'country_code' => $countryCode,
                    'location_code' => $country->location_code, 'language_code' => $row['language_code'], 'device' => $device];
            }
        }
        if ($entries === []) {
            return back()->withErrors(['rows' => 'Enter at least one keyword.'])->withInput();
        }

        [$added, $skipped] = DB::transaction(function () use ($org, $project, $data, $entries): array {
            DB::table('organizations')->where('id', $org->id)->lockForUpdate()->first();
            $used = DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')
                ->where('sites.organization_id', $org->id)->whereNull('tracked_keywords.archived_at')->count();
            $added = 0;
            $skipped = 0;
            foreach ($entries as $entry) {
                $normalized = mb_strtolower($entry['term']);
                $existing = DB::table('tracked_keywords')->where('site_id', $project->id)
                    ->where('normalized_term_hash', hash('sha256', $normalized))->where('search_engine', 'google')
                    ->where('location_code', $entry['location_code'])->where('language_code', $entry['language_code'])
                    ->where('device', $entry['device'])->first();
                if (($existing && ! $existing->archived_at) || $used + $added >= $org->combination_limit) {
                    $skipped++;

                    continue;
                }
                if ($existing) {
                    DB::table('tracked_keywords')->where('id', $existing->id)->update([
                        'archived_at' => null, 'active' => true, 'frequency_days' => $data['frequency_days'],
                        'next_check_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    DB::table('tracked_keywords')->insert([
                        'site_id' => $project->id, 'term' => $entry['term'], 'normalized_term' => $normalized,
                        'normalized_term_hash' => hash('sha256', $normalized), 'search_engine' => 'google',
                        'location_code' => $entry['location_code'], 'country_code' => $entry['country_code'],
                        'language_code' => $entry['language_code'], 'device' => $entry['device'],
                        'frequency_days' => $data['frequency_days'], 'active' => true,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $added++;
            }

            return [$added, $skipped];
        });

        return redirect()->route('projects.keywords', $project->id)->with('success',
            "{$added} tracking combinations activated.".($skipped ? " {$skipped} already existed or exceeded the workspace limit." : '').' Collection runs on the next scheduled job.');
    }

    public function keywords(Request $request, int $siteId): View
    {
        [$org, $project] = $this->project($request, $siteId);
        $days = in_array((int) $request->query('days', 30), [7, 30, 90], true) ? (int) $request->query('days', 30) : 30;
        $status = $request->query('status') === 'archived' ? 'archived' : 'current';
        [$all, $checks, $metrics, $from, $to] = $this->rankingOverview($siteId, $days);
        $current = $all->whereNull('archived_at');
        $trend = $checks->only($current->pluck('id')->all())->flatten(1)->where('status', 'completed')
            ->filter(fn ($check) => $check->position !== null)->groupBy('check_date')->sortKeys()
            ->map(fn ($day, $date) => ['date' => $date, 'average' => round($day->avg('position'), 1)])->values();
        $visible = $all->filter(function ($keyword) use ($request, $status): bool {
            if (($status === 'archived') !== ($keyword->archived_at !== null)) {
                return false;
            }
            if ($request->filled('search') && mb_stripos($keyword->term, (string) $request->query('search')) === false) {
                return false;
            }
            if ($request->filled('country') && $keyword->country_code !== $request->query('country')) {
                return false;
            }

            return ! $request->filled('device') || $keyword->device === $request->query('device');
        })->sortBy('term')->values();
        $page = max(1, (int) $request->query('page', 1));
        $keywords = new LengthAwarePaginator($visible->forPage($page, 50)->values(), $visible->count(), 50, $page,
            ['path' => $request->url(), 'query' => $request->query()]);
        [$countries] = $this->catalogs();

        return view('projects.keywords', compact('org', 'project', 'keywords', 'metrics', 'trend', 'countries', 'status', 'from', 'to', 'days'));
    }

    /**
     * Run a live provider check for one keyword and return its refreshed table row and project metrics.
     */
    public function refreshKeyword(Request $request, RankCollectionService $collector, int $siteId, int $id): JsonResponse
    {
        [$org, $project] = $this->project($request, $siteId);
        $keyword = $this->projectKeyword($siteId, $id);
        if ($keyword->archived_at) {
            return response()->json(['state' => 'archived', 'message' => 'Archived keywords cannot be refreshed. Restore the keyword first.'], 409);
        }
        if (! ProviderConfig::configured()) {
            return response()->json(['state' => 'unconfigured', 'message' => ProviderConfig::label().' is not configured, so no live check could be run.'], 409);
        }

        $lock = Cache::lock('rankpulse:refresh-keyword:'.$keyword->id, 120);
        if (! $lock->get()) {
            return response()->json(['state' => 'busy', 'message' => "\"{$keyword->term}\" is already being refreshed."], 409);
        }

        try {
            set_time_limit(120);
            $outcome = $collector->refreshKeyword((int) $keyword->id);
        } catch (Throwable $exception) {
            report($exception);
            $outcome = ['state' => 'error'];
        } finally {
            $lock->release();
        }

        $days = in_array($request->integer('days', 30), [7, 30, 90], true) ? $request->integer('days', 30) : 30;
        [$all, , $metrics] = $this->rankingOverview($siteId, $days);
        $fresh = $all->firstWhere('id', $keyword->id);
        $provider = ProviderConfig::label();
        $depth = (int) config('rankpulse.depth');
        [$message, $httpStatus] = match ($outcome['state']) {
            'completed' => [$fresh?->latest?->position
                ? "\"{$keyword->term}\" refreshed: now ranking #{$fresh->latest->position}."
                : "\"{$keyword->term}\" refreshed: not found in the top {$depth}.", 200],
            'pending' => ["\"{$keyword->term}\" was submitted to {$provider}. The new position appears as soon as the provider finishes.", 202],
            'busy' => ["\"{$keyword->term}\" is already being checked right now.", 409],
            'budget' => ['Today\'s provider request budget is used up, so no new check was sent. Try again tomorrow.', 429],
            'rejected' => [$this->rejectionMessage($outcome['error'] ?? '', $provider), 502],
            'unknown' => ["{$provider} did not answer in time, so this refresh could not be confirmed. Try again in a moment.", 504],
            'failed' => ["{$provider} returned a result that could not be read, so no new position was stored for \"{$keyword->term}\".", 502],
            'missing' => ['This keyword is no longer available.', 404],
            default => ['The refresh failed unexpectedly. Open Collection health for details.', 500],
        };
        if ($outcome['state'] === 'completed') {
            $this->audit($request, $org->id, 'keyword.refreshed', ['keyword_id' => $keyword->id, 'position' => $fresh?->latest?->position]);
        }

        return response()->json([
            'state' => $outcome['state'],
            'message' => $message,
            'row' => $fresh ? view('projects.keyword-list-row', ['keyword' => $fresh, 'project' => $project])->render() : null,
            'metrics' => view('projects.keyword-metrics', compact('metrics'))->render(),
        ], $httpStatus);
    }

    /**
     * Turn a provider rejection into a message that says what the user can do about it.
     */
    private function rejectionMessage(string $error, string $provider): string
    {
        if (preg_match('/HTTP (\d{3})/', $error, $matches)) {
            $code = (int) $matches[1];
            if ($code === 429) {
                return "{$provider} is rate limiting requests right now. Wait a minute and refresh again.";
            }
            if ($code === 401 || $code === 403) {
                return "{$provider} rejected the configured API credentials. Check the provider settings.";
            }
            if ($code >= 500) {
                return "{$provider} is temporarily unavailable (HTTP {$code}). Try again shortly.";
            }
        }

        return $error !== '' ? mb_substr($error, 0, 300) : "{$provider} rejected the request.";
    }

    /**
     * Load a project's keywords with their latest and previous completed checks in the date range, plus the summary metrics.
     *
     * @return array{0: Collection<int, object>, 1: Collection<int|string, Collection<int, object>>, 2: array{tracked: int, checked: int, found: int, average: float|null, improved: int, declined: int}, 3: string, 4: string}
     */
    private function rankingOverview(int $siteId, int $days): array
    {
        $from = today()->subDays($days - 1)->toDateString();
        $to = today()->toDateString();
        $all = DB::table('tracked_keywords')->where('site_id', $siteId)->get();
        $checks = DB::table('ranking_checks')->leftJoin('ranking_results', function ($join): void {
            $join->on('ranking_results.ranking_check_id', '=', 'ranking_checks.id')->where('ranking_results.kind', 'site');
        })->whereIn('ranking_checks.tracked_keyword_id', $all->pluck('id'))->whereBetween('ranking_checks.check_date', [$from, $to])
            ->select('ranking_checks.*', 'ranking_results.position', 'ranking_results.ranking_url')
            ->orderByDesc('ranking_checks.check_date')->get()->groupBy('tracked_keyword_id');
        foreach ($all as $keyword) {
            $history = $checks->get($keyword->id, collect());
            $keyword->collection = $history->first();
            $completed = $history->where('status', 'completed')->values();
            $keyword->latest = $completed->first();
            $keyword->previous = $completed->skip(1)->first();
            $keyword->movement = $keyword->latest && $keyword->previous && $keyword->latest->position !== null && $keyword->previous->position !== null
                ? $keyword->previous->position - $keyword->latest->position : null;
        }
        $current = $all->whereNull('archived_at');
        $completed = $current->filter(fn ($keyword) => $keyword->latest !== null);
        $found = $completed->filter(fn ($keyword) => $keyword->latest->position !== null);
        $metrics = [
            'tracked' => $current->count(), 'checked' => $completed->count(), 'found' => $found->count(),
            'average' => $found->count() ? round($found->avg(fn ($keyword) => $keyword->latest->position), 1) : null,
            'improved' => $current->filter(fn ($keyword) => $keyword->movement > 0)->count(),
            'declined' => $current->filter(fn ($keyword) => $keyword->movement < 0)->count(),
        ];

        return [$all, $checks, $metrics, $from, $to];
    }

    public function editKeyword(Request $request, int $siteId, int $id): View
    {
        [$org, $project] = $this->project($request, $siteId);
        $keyword = $this->projectKeyword($siteId, $id);
        abort_if($keyword->archived_at, 409);
        [$countries, $languages] = $this->catalogs();

        return view('projects.edit-keyword', compact('org', 'project', 'keyword', 'countries', 'languages'));
    }

    public function updateKeyword(Request $request, int $siteId, int $id): RedirectResponse
    {
        [$org, $project] = $this->project($request, $siteId);
        $keyword = $this->projectKeyword($siteId, $id);
        abort_if($keyword->archived_at, 409);
        $data = $request->validate([
            'term' => ['required', 'string', 'max:700'],
            'country_code' => ['required', 'string', 'size:2'],
            'language_code' => ['required', 'string', 'max:8'],
            'device' => ['required', 'in:desktop,mobile'],
            'frequency_days' => ['required', 'integer', 'in:1,3,7'],
        ]);
        $term = preg_replace('/\s+/u', ' ', trim($data['term']));
        if ($term === '') {
            return back()->withErrors(['term' => 'Enter a keyword.'])->withInput();
        }
        [$countries, $languages] = $this->catalogs();
        $countryCode = strtoupper($data['country_code']);
        $country = $countries->keyBy('country_code')->get($countryCode);
        if (! $country || ! in_array($data['language_code'], $languages->pluck('language_code')->all(), true)) {
            return back()->withErrors(['country_code' => 'Choose a supported country and language.'])->withInput();
        }
        $normalized = mb_strtolower($term);
        $hash = hash('sha256', $normalized);
        $duplicateExists = DB::table('tracked_keywords')->where('site_id', $project->id)->where('id', '!=', $keyword->id)
            ->where('normalized_term_hash', $hash)->where('search_engine', $keyword->search_engine)
            ->where('location_code', $country->location_code)->where('language_code', $data['language_code'])
            ->where('device', $data['device'])->exists();
        if ($duplicateExists) {
            return back()->withErrors(['term' => 'This project already has that keyword for the same country, language, and device (it may be archived).'])->withInput();
        }

        $frequencyDays = (int) $data['frequency_days'];
        $searchChanged = $hash !== $keyword->normalized_term_hash || (int) $country->location_code !== (int) $keyword->location_code
            || $data['language_code'] !== $keyword->language_code || $data['device'] !== $keyword->device;
        $nextCheckAt = $keyword->next_check_at;
        if ($keyword->active && $searchChanged) {
            $nextCheckAt = now();
        } elseif ($keyword->active && $frequencyDays !== (int) $keyword->frequency_days) {
            $lastSubmitted = DB::table('ranking_checks')->where('tracked_keyword_id', $keyword->id)->whereNotNull('submitted_at')->max('submitted_at');
            $nextCheckAt = $lastSubmitted ? Carbon::parse($lastSubmitted)->addDays($frequencyDays) : now();
            if ($nextCheckAt->isPast()) {
                $nextCheckAt = now();
            }
        }
        DB::table('tracked_keywords')->where('id', $keyword->id)->update([
            'term' => $term, 'normalized_term' => $normalized, 'normalized_term_hash' => $hash,
            'location_code' => $country->location_code, 'country_code' => $countryCode,
            'language_code' => $data['language_code'], 'device' => $data['device'],
            'frequency_days' => $frequencyDays, 'next_check_at' => $nextCheckAt, 'updated_at' => now(),
        ]);
        $this->audit($request, $org->id, 'keyword.updated', ['keyword_id' => $keyword->id, 'search_changed' => $searchChanged]);

        return redirect()->route('projects.keywords', $project->id)->with('success',
            'Keyword updated.'.($searchChanged ? ' It is queued for a fresh check; earlier history was recorded for the previous search.' : ''));
    }

    public function destroyKeyword(Request $request, int $siteId, int $id): RedirectResponse
    {
        [$org, $project] = $this->project($request, $siteId);
        $keyword = $this->projectKeyword($siteId, $id);
        DB::table('tracked_keywords')->where('id', $keyword->id)->delete();
        $this->audit($request, $org->id, 'keyword.deleted', [
            'keyword_id' => $keyword->id, 'term' => $keyword->term, 'country_code' => $keyword->country_code,
            'language_code' => $keyword->language_code, 'device' => $keyword->device,
        ]);

        return redirect()->route('projects.keywords', array_filter(['siteId' => $project->id, 'status' => $keyword->archived_at ? 'archived' : null]))
            ->with('success', "Keyword \"{$keyword->term}\" and its ranking history were deleted.");
    }

    private function projectKeyword(int $siteId, int $id): object
    {
        $keyword = DB::table('tracked_keywords')->where('site_id', $siteId)->where('id', $id)->first();
        abort_unless($keyword, 404);

        return $keyword;
    }

    /** @param array<string, mixed> $metadata */
    private function audit(Request $request, int $orgId, string $event, array $metadata): void
    {
        DB::table('audit_events')->insert([
            'organization_id' => $orgId, 'user_id' => $request->user()->id, 'event' => $event,
            'metadata' => json_encode($metadata), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function addPrompts(Request $request, int $siteId): View
    {
        [$org, $project] = $this->project($request, $siteId);
        $locations = DB::table('ai_locations')->orderBy('name')->get();
        $languages = DB::table('ai_languages')->orderBy('name')->get();
        foreach (['chat_gpt', 'gemini'] as $platform) {
            if ($locations->where('platform', $platform)->isEmpty()) {
                $locations = $locations->concat(collect(config('rankpulse.countries'))->map(fn ($country, $code) => (object) [
                    'platform' => $platform, 'country_code' => $code, 'name' => $country['name'],
                ]));
            }
            if ($languages->where('platform', $platform)->isEmpty()) {
                $languages = $languages->concat(collect(['en' => 'English', 'no' => 'Norwegian', 'sv' => 'Swedish', 'da' => 'Danish', 'ar' => 'Arabic'])
                    ->map(fn ($name, $code) => (object) ['platform' => $platform, 'language_code' => $code, 'name' => $name]));
            }
        }

        return view('projects.add-prompts', compact('org', 'project', 'locations', 'languages'));
    }
}
