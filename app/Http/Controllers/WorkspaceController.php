<?php

namespace App\Http\Controllers;

use App\Services\RankCollectionService;
use App\Services\RankExtractor;
use App\Services\Serp\ProviderConfig;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class WorkspaceController extends Controller
{
    private function org(Request $request): object
    {
        $org = DB::table('organizations')->join('memberships', 'organizations.id', '=', 'memberships.organization_id')->where('memberships.user_id', $request->user()->id)->select('organizations.*')->first();
        abort_unless($org, 403);

        return $org;
    }

    private function site(Request $request, int $id): object
    {
        $site = DB::table('sites')->where('organization_id', $this->org($request)->id)->where('id', $id)->first();
        abort_unless($site, 404);

        return $site;
    }

    private function keyword(Request $request, int $id): object
    {
        $keyword = DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $this->org($request)->id)->where('tracked_keywords.id', $id)->select('tracked_keywords.*', 'sites.name as site_name', 'sites.domain as site_domain')->first();
        abort_unless($keyword, 404);

        return $keyword;
    }

    /** @return array{string, string} */
    private function range(Request $request): array
    {
        $days = (int) $request->query('days', 30);
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;

        return [today()->subDays($days - 1)->toDateString(), today()->toDateString()];
    }

    public function dashboard(Request $request): View
    {
        $org = $this->org($request);
        [$from, $to] = $this->range($request);
        $sites = DB::table('sites')->where('organization_id', $org->id)->orderBy('name')->get();
        $keywords = DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $org->id)->whereNull('tracked_keywords.archived_at')->select('tracked_keywords.*', 'sites.name as site_name', 'sites.domain as site_domain')->orderBy('tracked_keywords.term')->get();
        $checks = DB::table('ranking_checks')->join('tracked_keywords', 'tracked_keywords.id', '=', 'ranking_checks.tracked_keyword_id')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->leftJoin('ranking_results', function ($join): void {
            $join->on('ranking_results.ranking_check_id', '=', 'ranking_checks.id')->where('ranking_results.kind', 'site');
        })->where('sites.organization_id', $org->id)->whereNull('tracked_keywords.archived_at')->whereBetween('ranking_checks.check_date', [$from, $to])->where('ranking_checks.status', 'completed')->select('ranking_checks.*', 'ranking_results.position', 'ranking_results.ranking_url')->orderByDesc('ranking_checks.completed_at')->get()->groupBy('tracked_keyword_id');
        $latest = $checks->map(fn ($history) => $history->first());
        $found = $latest->filter(fn ($check) => $check->position !== null);
        $metrics = [
            'tracked' => $keywords->count(), 'checked' => $latest->count(), 'found' => $found->count(),
            'found_percent' => $latest->count() ? round(100 * $found->count() / $latest->count(), 1) : null,
            'average_rank' => $found->count() ? round($found->avg('position'), 1) : null,
            'pending' => DB::table('ranking_checks')->join('tracked_keywords', 'tracked_keywords.id', '=', 'ranking_checks.tracked_keyword_id')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $org->id)->whereNull('tracked_keywords.archived_at')->whereIn('ranking_checks.status', ['submitting', 'submitted'])->count(),
            'improved' => 0, 'declined' => 0, 'unchanged' => 0, 'newly_found' => 0, 'lost' => 0,
        ];
        foreach ($keywords as $keyword) {
            $keyword->country_name = DB::table('serp_locations')->where('country_code', $keyword->country_code)->value('name') ?? config('rankpulse.countries.'.$keyword->country_code.'.name', $keyword->country_code);
            $history = $checks->get($keyword->id, collect());
            $keyword->current = $history->first();
            $previous = $history->skip(1)->first();
            $keyword->movement = $keyword->current && $previous && $keyword->current->position !== null && $previous->position !== null ? $previous->position - $keyword->current->position : null;
            if ($keyword->current && $previous) {
                if ($keyword->current->position !== null && $previous->position === null) {
                    $metrics['newly_found']++;
                } elseif ($keyword->current->position === null && $previous->position !== null) {
                    $metrics['lost']++;
                } elseif ($keyword->movement > 0) {
                    $metrics['improved']++;
                } elseif ($keyword->movement < 0) {
                    $metrics['declined']++;
                } elseif ($keyword->movement === 0) {
                    $metrics['unchanged']++;
                }
            }
        }

        $trend = $checks->flatten(1)->groupBy('check_date')->sortKeys()->map(function ($daily) {
            $found = $daily->filter(fn ($check) => $check->position !== null)->count();

            return ['date' => $daily->first()->check_date, 'found' => $found, 'checked' => $daily->count(), 'percent' => round(100 * $found / $daily->count())];
        })->values();

        return view('workspace.dashboard', compact('org', 'sites', 'keywords', 'metrics', 'trend', 'from', 'to'));
    }

    public function sites(Request $request): View
    {
        $org = $this->org($request);
        $sites = DB::table('sites')->where('organization_id', $org->id)->orderBy('name')->get();
        foreach ($sites as $site) {
            $site->keyword_count = DB::table('tracked_keywords')->where('site_id', $site->id)->whereNull('archived_at')->count();
            $site->prompt_count = DB::table('ai_prompts')->where('site_id', $site->id)->whereNull('archived_at')->count();
            $site->competitors = DB::table('competitors')->where('site_id', $site->id)->get();
        }

        return view('workspace.sites', compact('org', 'sites'));
    }

    public function addSite(Request $request, RankExtractor $extractor): RedirectResponse
    {
        $org = $this->org($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'domain' => ['required', 'string', 'max:255']]);
        $domain = $extractor->normalizeDomain($data['domain']);
        if (! preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/', $domain)) {
            return back()->withErrors(['domain' => 'Enter a valid domain such as example.com.'])->withInput();
        }
        if (DB::table('sites')->where('organization_id', $org->id)->where('domain', $domain)->exists()) {
            return back()->withErrors(['domain' => 'This site is already in your workspace.'])->withInput();
        }
        $id = DB::table('sites')->insertGetId(['organization_id' => $org->id, 'name' => $data['name'], 'domain' => $domain, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $org->id, 'site.created', ['site_id' => $id]);

        return redirect()->route('projects.show', $id)->with('success', 'Project created. Choose keywords or AI prompts to start tracking.');
    }

    public function renameSite(Request $request, int $id): RedirectResponse
    {
        $site = $this->site($request, $id);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        DB::table('sites')->where('id', $site->id)->update(['name' => $data['name'], 'updated_at' => now()]);
        $this->audit($request, $site->organization_id, 'site.renamed', ['site_id' => $site->id]);

        return back()->with('success', 'Site name updated.');
    }

    public function uploadSiteLogo(Request $request, int $id): RedirectResponse
    {
        $site = $this->site($request, $id);
        $request->validate(['logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024']]);
        $path = $request->file('logo')->store("site-logos/{$site->id}", 'local');
        abort_unless(is_string($path), 500);

        try {
            DB::table('sites')->where('id', $site->id)->update(['logo_path' => $path, 'updated_at' => now()]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        if ($site->logo_path) {
            Storage::disk('local')->delete($site->logo_path);
        }
        $this->audit($request, $site->organization_id, 'site.logo_uploaded', ['site_id' => $site->id]);

        return redirect()->route('projects.show', $site->id)->with('success', 'Project logo updated.');
    }

    public function removeSiteLogo(Request $request, int $id): RedirectResponse
    {
        $site = $this->site($request, $id);
        DB::table('sites')->where('id', $site->id)->update(['logo_path' => null, 'updated_at' => now()]);
        if ($site->logo_path) {
            Storage::disk('local')->delete($site->logo_path);
        }
        $this->audit($request, $site->organization_id, 'site.logo_removed', ['site_id' => $site->id]);

        return redirect()->route('projects.show', $site->id)->with('success', 'Uploaded logo removed. The site favicon will be shown when available.');
    }

    public function siteLogo(Request $request, int $siteId): StreamedResponse
    {
        $site = $this->site($request, $siteId);
        $path = $site->logo_path;
        abort_unless(is_string($path) && str_starts_with($path, "site-logos/{$site->id}/"), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);
        $mime = Storage::disk('local')->mimeType($path);
        abort_unless(in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true), 404);

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function keywords(Request $request): View
    {
        $org = $this->org($request);
        [$from, $to] = $this->range($request);
        $countries = DB::table('serp_locations')->orderBy('name')->get();
        if ($countries->isEmpty()) {
            $countries = collect(config('rankpulse.countries'))->map(fn ($country, $code) => (object) ['country_code' => $code, 'location_code' => $country['location_code'], 'name' => $country['name'], 'default_language' => $country['language_code']])->values();
        }
        $languages = DB::table('serp_languages')->orderBy('name')->get();
        if ($languages->isEmpty()) {
            $languages = collect(['en' => 'English', 'no' => 'Norwegian', 'sv' => 'Swedish', 'da' => 'Danish', 'ar' => 'Arabic'])->map(fn ($name, $code) => (object) ['language_code' => $code, 'name' => $name])->values();
        }
        $sites = DB::table('sites')->where('organization_id', $org->id)->orderBy('name')->get();
        $usage = DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $org->id)->whereNull('tracked_keywords.archived_at')->count();
        $query = DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $org->id)->select('tracked_keywords.*', 'sites.name as site_name', 'sites.domain as site_domain');
        $status = $request->query('status') === 'archived' ? 'archived' : 'current';
        if ($status === 'archived') {
            $query->whereNotNull('tracked_keywords.archived_at');
        } else {
            $query->whereNull('tracked_keywords.archived_at');
        }
        if ($request->filled('site')) {
            $query->where('sites.id', (int) $request->query('site'));
        }
        if ($request->filled('country')) {
            $query->where('tracked_keywords.country_code', $request->query('country'));
        }
        if ($request->filled('device')) {
            $query->where('tracked_keywords.device', $request->query('device'));
        }
        if ($request->filled('search')) {
            $query->where('tracked_keywords.term', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $request->query('search')).'%');
        }
        $items = $query->get();
        $checks = DB::table('ranking_checks')->leftJoin('ranking_results', function ($join): void {
            $join->on('ranking_results.ranking_check_id', '=', 'ranking_checks.id')->where('ranking_results.kind', 'site');
        })->whereIn('ranking_checks.tracked_keyword_id', $items->pluck('id'))->whereBetween('ranking_checks.check_date', [$from, $to])->select('ranking_checks.*', 'ranking_results.position', 'ranking_results.ranking_url')->orderByDesc('ranking_checks.check_date')->get()->groupBy('tracked_keyword_id');
        foreach ($items as $keyword) {
            $history = $checks->get($keyword->id, collect());
            $keyword->current = $history->first();
            $completed = $history->where('status', 'completed')->values();
            $keyword->last_success = $completed->first();
            $keyword->movement = $completed->count() > 1 && $completed[0]->position !== null && $completed[1]->position !== null ? $completed[1]->position - $completed[0]->position : null;
        }
        $sort = in_array($request->query('sort'), ['keyword', 'site', 'rank', 'movement'], true) ? $request->query('sort') : 'keyword';
        $direction = $request->query('direction') === 'desc' ? -1 : 1;
        $sorted = $items->all();
        usort($sorted, function ($a, $b) use ($sort, $direction): int {
            $left = match ($sort) {
                'site' => $a->site_name, 'rank' => $a->last_success?->position, 'movement' => $a->movement, default => $a->term
            };
            $right = match ($sort) {
                'site' => $b->site_name, 'rank' => $b->last_success?->position, 'movement' => $b->movement, default => $b->term
            };
            if ($left === null && $right !== null) {
                return 1;
            }
            if ($right === null && $left !== null) {
                return -1;
            }

            return $direction * (($left <=> $right) ?: ($a->id <=> $b->id));
        });
        $page = max(1, (int) $request->query('page', 1));
        $keywords = new LengthAwarePaginator(array_slice($sorted, ($page - 1) * 50, 50), count($sorted), 50, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('workspace.keywords-v2', compact('org', 'sites', 'countries', 'languages', 'keywords', 'usage', 'status', 'from', 'to'));
    }

    public function addKeywords(Request $request): RedirectResponse
    {
        $org = $this->org($request);
        $data = $request->validate(['site_id' => ['required', 'integer'], 'terms' => ['required', 'string', 'max:25000'], 'country_code' => ['required', 'string', 'size:2'], 'language_code' => ['required', 'string', 'max:8'], 'device' => ['required', 'in:desktop,mobile'], 'frequency_days' => ['required', 'integer', 'in:1,3,7']]);
        $data['country_code'] = strtoupper($data['country_code']);
        $site = $this->site($request, (int) $data['site_id']);
        $catalogCountry = DB::table('serp_locations')->where('country_code', strtoupper($data['country_code']))->first();
        $country = $catalogCountry ? ['location_code' => $catalogCountry->location_code] : config('rankpulse.countries.'.$data['country_code']);
        $languageValid = DB::table('serp_languages')->exists()
            ? DB::table('serp_languages')->where('language_code', $data['language_code'])->exists()
            : in_array($data['language_code'], ['en', 'no', 'sv', 'da', 'ar'], true);
        if ($country === null || ! $languageValid) {
            return back()->withErrors(['country_code' => 'Choose a supported country and language.'])->withInput();
        }
        $terms = collect(preg_split('/\r\n|\r|\n/', $data['terms']))->map(fn ($term) => trim($term))->filter()->unique(fn ($term) => mb_strtolower($term))->values();
        if ($terms->isEmpty() || $terms->count() > 250 || $terms->contains(fn ($term) => mb_strlen($term) > 700)) {
            return back()->withErrors(['terms' => 'Enter 1 to 250 keywords, one per line, each at most 700 characters.'])->withInput();
        }
        $added = DB::transaction(function () use ($org, $site, $data, $country, $terms): int {
            DB::table('organizations')->where('id', $org->id)->lockForUpdate()->first();
            $used = DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $org->id)->whereNull('tracked_keywords.archived_at')->count();
            $added = 0;
            foreach ($terms as $term) {
                $normalized = mb_strtolower($term);
                $hash = hash('sha256', $normalized);
                $existing = DB::table('tracked_keywords')->where('site_id', $site->id)->where('normalized_term_hash', $hash)->where('search_engine', 'google')->where('location_code', $country['location_code'])->where('language_code', $data['language_code'])->where('device', $data['device'])->first();
                if (($existing && ! $existing->archived_at) || $used + $added >= $org->combination_limit) {
                    continue;
                }
                if ($existing) {
                    DB::table('tracked_keywords')->where('id', $existing->id)->update(['archived_at' => null, 'active' => true, 'frequency_days' => $data['frequency_days'], 'next_check_at' => now(), 'updated_at' => now()]);
                    $added++;

                    continue;
                }
                DB::table('tracked_keywords')->insert(['site_id' => $site->id, 'term' => $term, 'normalized_term' => $normalized, 'normalized_term_hash' => $hash, 'search_engine' => 'google', 'location_code' => $country['location_code'], 'country_code' => $data['country_code'], 'language_code' => $data['language_code'], 'device' => $data['device'], 'frequency_days' => $data['frequency_days'], 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
                $added++;
            }

            return $added;
        });
        $this->audit($request, $org->id, 'keywords.added', ['site_id' => $site->id, 'count' => $added]);

        $destination = $request->input('return_to') === 'project' ? route('projects.keywords', $site->id) : route('keywords');

        return redirect($destination)->with('success', "{$added} tracking combinations activated. Collection runs on the next scheduled job.");
    }

    public function keywordDetail(Request $request, int $id, RankExtractor $extractor): View
    {
        $org = $this->org($request);
        $keyword = $this->keyword($request, $id);
        $project = $this->site($request, $keyword->site_id);
        $keyword->country_name = DB::table('serp_locations')->where('country_code', $keyword->country_code)->value('name') ?? config('rankpulse.countries.'.$keyword->country_code.'.name', $keyword->country_code);
        [$from, $to] = $this->range($request);
        $history = DB::table('ranking_checks')->leftJoin('ranking_results', function ($join): void {
            $join->on('ranking_results.ranking_check_id', '=', 'ranking_checks.id')->where('ranking_results.kind', 'site');
        })->where('tracked_keyword_id', $id)->whereBetween('check_date', [$from, $to])->select('ranking_checks.*', 'ranking_results.position', 'ranking_results.ranking_url')->orderByDesc('check_date')->get();
        $latestCompleted = $history->firstWhere('status', 'completed');
        $serpFeatures = collect(json_decode($latestCompleted->serp_features ?? '[]', true) ?: []);
        $serpResults = collect(json_decode($latestCompleted->serp_evidence ?? 'null', true)['result'][0]['items'] ?? [])
            ->filter(fn ($item) => is_array($item) && ($item['type'] ?? null) === 'organic' && is_string($item['url'] ?? null) && preg_match('#^https?://#i', $item['url']) === 1)
            ->take((int) config('rankpulse.depth'))
            ->map(function (array $item) use ($extractor, $keyword): array {
                $domain = $extractor->normalizeDomain((string) ($item['domain'] ?? $item['url']));

                return [
                    'position' => is_numeric($item['rank_group'] ?? null) ? (int) $item['rank_group'] : null,
                    'title' => is_string($item['title'] ?? null) && $item['title'] !== '' ? $item['title'] : $item['url'],
                    'description' => is_string($item['description'] ?? null) ? $item['description'] : null,
                    'url' => $item['url'],
                    'domain' => $domain,
                    'is_site' => $domain === $keyword->site_domain || str_ends_with($domain, '.'.$keyword->site_domain),
                ];
            })->values();
        $competitors = DB::table('competitors')->where('site_id', $keyword->site_id)->get();
        $competitorResults = DB::table('ranking_results')->join('ranking_checks', 'ranking_checks.id', '=', 'ranking_results.ranking_check_id')->where('ranking_checks.tracked_keyword_id', $id)->where('ranking_results.kind', 'competitor')->whereIn('ranking_results.domain', $competitors->pluck('domain'))->whereIn('ranking_checks.id', $history->pluck('id'))->orderByDesc('ranking_checks.check_date')->get()->unique('domain');

        return view('workspace.keyword-detail', compact('org', 'project', 'keyword', 'history', 'serpFeatures', 'serpResults', 'competitors', 'competitorResults', 'from', 'to'));
    }

    public function downloadEvidence(Request $request, int $id, int $checkId): Response
    {
        $this->keyword($request, $id);
        $check = DB::table('ranking_checks')->where('id', $checkId)->where('tracked_keyword_id', $id)->first();
        abort_unless($check && $check->serp_evidence, 404);

        return response($check->serp_evidence, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rankpulse-serp-'.$check->id.'.json"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function toggleKeyword(Request $request, int $id): RedirectResponse
    {
        $keyword = $this->keyword($request, $id);
        abort_if($keyword->archived_at, 409);
        $active = ! (bool) $keyword->active;
        DB::table('tracked_keywords')->where('id', $keyword->id)->update(['active' => $active, 'next_check_at' => $active ? now() : $keyword->next_check_at, 'updated_at' => now()]);
        $this->audit($request, $this->site($request, $keyword->site_id)->organization_id, $active ? 'keyword.resumed' : 'keyword.paused', ['keyword_id' => $keyword->id]);

        return back()->with('success', $active ? 'Tracking resumed.' : 'Tracking paused. Existing history is kept.');
    }

    public function updateFrequency(Request $request, int $id): RedirectResponse
    {
        $keyword = $this->keyword($request, $id);
        abort_if($keyword->archived_at, 409);
        $days = (int) $request->validate(['frequency_days' => ['required', 'integer', 'in:1,3,7']])['frequency_days'];
        $lastSubmitted = DB::table('ranking_checks')->where('tracked_keyword_id', $id)->whereNotNull('submitted_at')->max('submitted_at');
        $nextDue = $lastSubmitted ? Carbon::parse($lastSubmitted)->addDays($days) : now();
        if ($nextDue->isPast()) {
            $nextDue = now();
        }
        DB::table('tracked_keywords')->where('id', $id)->update(['frequency_days' => $days, 'next_check_at' => $nextDue, 'updated_at' => now()]);
        $this->audit($request, $this->site($request, $keyword->site_id)->organization_id, 'keyword.frequency_changed', ['keyword_id' => $id, 'frequency_days' => $days]);

        return back()->with('success', 'Tracking frequency updated.');
    }

    public function archiveKeyword(Request $request, int $id): RedirectResponse
    {
        $keyword = $this->keyword($request, $id);
        if (! $keyword->archived_at) {
            DB::table('tracked_keywords')->where('id', $id)->update(['active' => false, 'archived_at' => now(), 'next_check_at' => null, 'updated_at' => now()]);
            $this->audit($request, $this->site($request, $keyword->site_id)->organization_id, 'keyword.archived', ['keyword_id' => $id]);
        }

        return redirect()->route('keywords')->with('success', 'Combination archived. Its history remains available.');
    }

    public function restoreKeyword(Request $request, int $id): RedirectResponse
    {
        $keyword = $this->keyword($request, $id);
        if (! $keyword->archived_at) {
            return back()->with('success', 'Combination is already current.');
        }
        $org = $this->org($request);
        $restored = DB::transaction(function () use ($org, $id): bool {
            DB::table('organizations')->where('id', $org->id)->lockForUpdate()->first();
            $used = DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $org->id)->whereNull('tracked_keywords.archived_at')->count();
            if ($used >= $org->combination_limit) {
                return false;
            }
            DB::table('tracked_keywords')->where('id', $id)->update(['active' => true, 'archived_at' => null, 'next_check_at' => now(), 'updated_at' => now()]);

            return true;
        });
        if (! $restored) {
            return back()->withErrors(['limit' => 'Archive another combination or increase the workspace limit before restoring this one.']);
        }
        $this->audit($request, $org->id, 'keyword.restored', ['keyword_id' => $id]);

        return redirect()->route('keywords.show', $id)->with('success', 'Combination restored and queued for the next check.');
    }

    public function importKeywords(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $file = fopen($request->file('file')->getRealPath(), 'r');
        $terms = [];
        while (($row = fgetcsv($file)) !== false && count($terms) <= 250) {
            $term = trim((string) ($row[0] ?? ''));
            if ($term !== '' && mb_strtolower($term) !== 'keyword') {
                $terms[] = $term;
            }
        }
        fclose($file);
        if (count($terms) > 250) {
            return back()->withErrors(['file' => 'Import at most 250 keywords at a time.']);
        }
        $request->merge(['terms' => implode("\n", $terms)]);

        return $this->addKeywords($request);
    }

    public function addCompetitor(Request $request, int $siteId, RankExtractor $extractor): RedirectResponse
    {
        $site = $this->site($request, $siteId);
        $data = $request->validate(['domain' => ['required', 'string', 'max:255']]);
        $domain = $extractor->normalizeDomain($data['domain']);
        if (! preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/', $domain) || $domain === $site->domain) {
            return back()->withErrors(['domain' => 'Enter a competitor domain different from your site.']);
        }
        DB::table('competitors')->updateOrInsert(['site_id' => $site->id, 'domain' => $domain], ['created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $site->organization_id, 'competitor.added', ['site_id' => $site->id, 'domain' => $domain]);

        return back()->with('success', 'Competitor added. Positions will be extracted from the next SERP checks.');
    }

    public function removeCompetitor(Request $request, int $siteId, int $id): RedirectResponse
    {
        $site = $this->site($request, $siteId);
        $competitor = DB::table('competitors')->where('id', $id)->where('site_id', $siteId)->first();
        abort_unless($competitor, 404);
        DB::table('competitors')->where('id', $id)->delete();
        $this->audit($request, $site->organization_id, 'competitor.removed', ['site_id' => $siteId, 'domain' => $competitor->domain]);

        return back()->with('success', 'Competitor removed from future checks. Historical ranking evidence is kept.');
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $org = $this->org($request);
        [$from, $to] = $this->range($request);
        $rows = DB::table('ranking_checks')->join('tracked_keywords', 'tracked_keywords.id', '=', 'ranking_checks.tracked_keyword_id')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->leftJoin('ranking_results', function ($join): void {
            $join->on('ranking_results.ranking_check_id', '=', 'ranking_checks.id')->where('ranking_results.kind', 'site');
        })->where('sites.organization_id', $org->id)->whereBetween('ranking_checks.check_date', [$from, $to])->select('sites.name as site', 'sites.domain', 'tracked_keywords.term', 'tracked_keywords.country_code', 'tracked_keywords.language_code', 'tracked_keywords.device', 'ranking_checks.check_date', 'ranking_checks.status', 'ranking_checks.depth', 'ranking_results.position', 'ranking_results.ranking_url')->orderBy('ranking_checks.check_date')->get();

        return response()->streamDownload(function () use ($rows): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Site', 'Domain', 'Keyword', 'Country', 'Language', 'Device', 'Check date', 'Collection status', 'Checked depth', 'Position', 'Ranking URL']);
            foreach ($rows as $row) {
                fputcsv($file, array_map(fn ($value) => is_string($value) && preg_match('/^[=+\-@]/', $value) ? "'".$value : $value, array_values((array) $row)));
            }
            fclose($file);
        }, "rankpulse-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function health(Request $request): View
    {
        $org = $this->org($request);
        $usage = DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $org->id)->whereNull('tracked_keywords.archived_at')->count();
        $checks = DB::table('ranking_checks')->join('tracked_keywords', 'tracked_keywords.id', '=', 'ranking_checks.tracked_keyword_id')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $org->id)->select('ranking_checks.*', 'tracked_keywords.term')->orderByDesc('ranking_checks.created_at')->limit(30)->get();
        $spend = DB::table('ranking_checks')->join('tracked_keywords', 'tracked_keywords.id', '=', 'ranking_checks.tracked_keyword_id')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $org->id)->whereDate('ranking_checks.check_date', today())->sum('ranking_checks.cost_usd');
        $projectedMonthlyChecks = DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')->where('sites.organization_id', $org->id)->whereNull('tracked_keywords.archived_at')->where('tracked_keywords.active', true)->pluck('frequency_days')->sum(fn ($days) => (int) ceil(30 / max(1, (int) $days)));
        $aiChecks = DB::table('ai_checks')->join('ai_prompts', 'ai_prompts.id', '=', 'ai_checks.ai_prompt_id')->join('sites', 'sites.id', '=', 'ai_prompts.site_id')
            ->where('sites.organization_id', $org->id)->select('ai_checks.*', 'ai_prompts.prompt', 'ai_prompts.platform')
            ->orderByDesc('ai_checks.created_at')->limit(30)->get();
        $aiSpend = DB::table('ai_checks')->join('ai_prompts', 'ai_prompts.id', '=', 'ai_checks.ai_prompt_id')->join('sites', 'sites.id', '=', 'ai_prompts.site_id')
            ->where('sites.organization_id', $org->id)->whereDate('ai_checks.check_date', today())->sum('ai_checks.cost_usd');
        $projectedMonthlyAiChecks = DB::table('ai_prompts')->join('sites', 'sites.id', '=', 'ai_prompts.site_id')
            ->where('sites.organization_id', $org->id)->whereNull('ai_prompts.archived_at')->where('ai_prompts.active', true)
            ->pluck('frequency_days')->sum(fn ($days) => (int) ceil(30 / max(1, (int) $days)));

        return view('workspace.health', compact('org', 'usage', 'checks', 'spend', 'projectedMonthlyChecks', 'aiChecks', 'aiSpend', 'projectedMonthlyAiChecks'));
    }

    /**
     * Submit and collect a small batch of due checks now, for providers that answer searches immediately.
     */
    public function runCollection(Request $request, RankCollectionService $collector): JsonResponse
    {
        $org = $this->org($request);
        if (! ProviderConfig::configured()) {
            return response()->json(['message' => 'The search provider is not configured.'], 409);
        }

        $lock = Cache::lock('rankpulse:collect-now', 120);
        if (! $lock->get()) {
            return response()->json(['busy' => true, 'submitted' => 0, 'completed' => 0, 'failed' => 0, 'remaining' => $collector->dueCount($org->id)], 202);
        }

        try {
            set_time_limit(120);
            config()->set('rankpulse.batch_size', min(3, (int) config('rankpulse.batch_size')));
            $result = $collector->run();
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Live collection failed. Open Collection health for details.'], 502);
        } finally {
            $lock->release();
        }

        return response()->json($result + ['busy' => false, 'remaining' => $collector->dueCount($org->id)]);
    }

    /** @param array<string, mixed> $metadata */
    private function audit(Request $request, int $orgId, string $event, array $metadata): void
    {
        DB::table('audit_events')->insert(['organization_id' => $orgId, 'user_id' => $request->user()->id, 'event' => $event, 'metadata' => json_encode($metadata), 'created_at' => now(), 'updated_at' => now()]);
    }
}
