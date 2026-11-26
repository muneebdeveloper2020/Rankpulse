<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiVisibilityController extends Controller
{
    private function org(Request $request): object
    {
        $org = DB::table('organizations')->join('memberships', 'organizations.id', '=', 'memberships.organization_id')
            ->where('memberships.user_id', $request->user()->id)->select('organizations.*')->first();
        abort_unless($org, 403);

        return $org;
    }

    private function prompt(Request $request, int $id): object
    {
        $prompt = DB::table('ai_prompts')->join('sites', 'sites.id', '=', 'ai_prompts.site_id')
            ->where('sites.organization_id', $this->org($request)->id)->where('ai_prompts.id', $id)
            ->select('ai_prompts.*', 'sites.name as site_name', 'sites.domain as site_domain')->first();
        abort_unless($prompt, 404);

        return $prompt;
    }

    private function range(Request $request): array
    {
        $days = in_array((int) $request->query('days', 30), [7, 30, 90], true) ? (int) $request->query('days', 30) : 30;

        return [today()->subDays($days - 1)->toDateString(), today()->toDateString()];
    }

    public function index(Request $request): View
    {
        $org = $this->org($request);
        [$from, $to] = $this->range($request);
        $sites = DB::table('sites')->where('organization_id', $org->id)->orderBy('name')->get();
        $locations = DB::table('ai_locations')->orderBy('name')->get();
        foreach (['chat_gpt', 'gemini'] as $catalogPlatform) {
            if ($locations->where('platform', $catalogPlatform)->isEmpty()) {
                $locations = $locations->concat(collect(config('rankpulse.countries'))->map(fn ($country, $code) => (object) [
                    'platform' => $catalogPlatform, 'country_code' => $code, 'location_code' => $country['location_code'], 'name' => $country['name'],
                ]));
            }
        }
        $languages = DB::table('ai_languages')->orderBy('name')->get();
        foreach (['chat_gpt', 'gemini'] as $catalogPlatform) {
            if ($languages->where('platform', $catalogPlatform)->isEmpty()) {
                $languages = $languages->concat(collect(['en' => 'English', 'no' => 'Norwegian', 'sv' => 'Swedish', 'da' => 'Danish', 'ar' => 'Arabic'])
                    ->map(fn ($name, $code) => (object) ['platform' => $catalogPlatform, 'language_code' => $code, 'name' => $name]));
            }
        }
        $platform = in_array($request->query('platform'), ['chat_gpt', 'gemini'], true) ? $request->query('platform') : null;
        $status = $request->query('status') === 'archived' ? 'archived' : 'current';
        $query = DB::table('ai_prompts')->join('sites', 'sites.id', '=', 'ai_prompts.site_id')
            ->where('sites.organization_id', $org->id)->select('ai_prompts.*', 'sites.name as site_name', 'sites.domain as site_domain');
        $status === 'archived' ? $query->whereNotNull('ai_prompts.archived_at') : $query->whereNull('ai_prompts.archived_at');
        if ($platform) {
            $query->where('ai_prompts.platform', $platform);
        }
        if ($request->filled('site')) {
            $query->where('sites.id', (int) $request->query('site'));
        }
        $prompts = $query->orderBy('ai_prompts.prompt')->get();
        $checks = DB::table('ai_checks')->whereIn('ai_prompt_id', $prompts->pluck('id'))
            ->whereBetween('check_date', [$from, $to])->orderByDesc('completed_at')->get()->groupBy('ai_prompt_id');
        foreach ($prompts as $prompt) {
            $prompt->latest = $checks->get($prompt->id, collect())->firstWhere('status', 'completed');
            $prompt->collection = $checks->get($prompt->id, collect())->sortByDesc('created_at')->first();
        }
        $completed = $prompts->filter(fn ($prompt) => $prompt->latest !== null);
        $metrics = [
            'tracked' => $prompts->count(), 'checked' => $completed->count(),
            'mentioned' => $completed->filter(fn ($prompt) => $prompt->latest->brand_mentioned)->count(),
            'cited' => $completed->filter(fn ($prompt) => $prompt->latest->site_cited)->count(),
            'sources' => $completed->sum(fn ($prompt) => (int) $prompt->latest->source_count),
        ];
        $usage = DB::table('ai_prompts')->join('sites', 'sites.id', '=', 'ai_prompts.site_id')->where('sites.organization_id', $org->id)->whereNull('ai_prompts.archived_at')->count();
        $spend = DB::table('ai_checks')->join('ai_prompts', 'ai_prompts.id', '=', 'ai_checks.ai_prompt_id')->join('sites', 'sites.id', '=', 'ai_prompts.site_id')
            ->where('sites.organization_id', $org->id)->whereBetween('ai_checks.check_date', [$from, $to])->sum('ai_checks.cost_usd');

        return view('ai.index', compact('org', 'sites', 'locations', 'languages', 'prompts', 'metrics', 'usage', 'spend', 'status', 'platform', 'from', 'to'));
    }

    public function store(Request $request): RedirectResponse
    {
        $org = $this->org($request);
        $data = $request->validate([
            'site_id' => ['required', 'integer'], 'prompt' => ['required', 'string', 'min:4', 'max:2000'],
            'brand_name' => ['required', 'string', 'min:2', 'max:120'], 'brand_aliases' => ['nullable', 'string', 'max:1000'],
            'platform' => ['required', 'in:chat_gpt,gemini'], 'country_code' => ['required', 'string', 'size:2'],
            'language_code' => ['required', 'string', 'max:8'], 'frequency_days' => ['required', 'integer', 'in:1,3,7'],
        ]);
        $site = DB::table('sites')->where('organization_id', $org->id)->where('id', $data['site_id'])->first();
        abort_unless($site, 404);
        $countryCode = strtoupper($data['country_code']);
        $location = DB::table('ai_locations')->where('platform', $data['platform'])->where('country_code', $countryCode)->first();
        if (DB::table('ai_locations')->where('platform', $data['platform'])->exists()) {
            $locationCode = $location?->location_code;
        } else {
            $locationCode = config('rankpulse.countries.'.$countryCode.'.location_code');
        }
        $languageValid = DB::table('ai_languages')->where('platform', $data['platform'])->exists()
            ? DB::table('ai_languages')->where('platform', $data['platform'])->where('language_code', $data['language_code'])->exists()
            : in_array($data['language_code'], ['en', 'no', 'sv', 'da', 'ar'], true);
        if (! $locationCode || ! $languageValid) {
            return back()->withErrors(['country_code' => 'Choose a supported country and language for this platform.'])->withInput();
        }
        $aliases = $this->aliases($data['brand_aliases'] ?? '');
        if ($aliases === null) {
            return back()->withErrors(['brand_aliases' => 'Enter at most 10 aliases, each 2 to 120 characters.'])->withInput();
        }
        $promptText = trim(preg_replace('/\s+/u', ' ', $data['prompt']));
        $hash = hash('sha256', mb_strtolower($promptText));
        $id = DB::transaction(function () use ($org, $site, $data, $countryCode, $locationCode, $aliases, $promptText, $hash): ?int {
            DB::table('organizations')->where('id', $org->id)->lockForUpdate()->first();
            $existing = DB::table('ai_prompts')->where('site_id', $site->id)->where('prompt_hash', $hash)
                ->where('platform', $data['platform'])->where('location_code', $locationCode)
                ->where('language_code', $data['language_code'])->first();
            if ($existing && ! $existing->archived_at) {
                return $existing->id;
            }
            $used = DB::table('ai_prompts')->join('sites', 'sites.id', '=', 'ai_prompts.site_id')
                ->where('sites.organization_id', $org->id)->whereNull('ai_prompts.archived_at')->count();
            if ($used >= (int) config('rankpulse.ai_prompt_limit')) {
                return null;
            }
            if ($existing) {
                DB::table('ai_prompts')->where('id', $existing->id)->update([
                    'brand_name' => trim($data['brand_name']), 'brand_aliases' => json_encode($aliases),
                    'frequency_days' => $data['frequency_days'], 'active' => true,
                    'archived_at' => null, 'next_check_at' => now(), 'updated_at' => now(),
                ]);

                return $existing->id;
            }

            return DB::table('ai_prompts')->insertGetId([
                'site_id' => $site->id, 'prompt' => $promptText, 'prompt_hash' => $hash,
                'brand_name' => trim($data['brand_name']), 'brand_aliases' => json_encode($aliases),
                'platform' => $data['platform'], 'location_code' => $locationCode,
                'country_code' => $countryCode, 'language_code' => $data['language_code'],
                'frequency_days' => $data['frequency_days'], 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        if ($id === null) {
            return back()->withErrors(['limit' => 'Your AI prompt limit is reached. Archive a prompt before adding another.'])->withInput();
        }

        return redirect()->route('ai.show', $id)->with('success', 'AI prompt saved. Its first check runs after provider setup and the next scheduled collection.');
    }

    public function show(Request $request, int $id): View
    {
        $org = $this->org($request);
        $prompt = $this->prompt($request, $id);
        $project = DB::table('sites')->where('organization_id', $org->id)->where('id', $prompt->site_id)->first();
        [$from, $to] = $this->range($request);
        $checks = DB::table('ai_checks')->where('ai_prompt_id', $id)->whereBetween('check_date', [$from, $to])->orderByDesc('check_date')->get();
        $latest = $checks->firstWhere('status', 'completed');
        $sources = $latest ? DB::table('ai_sources')->where('ai_check_id', $latest->id)->orderByDesc('is_own_domain')->get() : collect();

        return view('ai.show', compact('org', 'project', 'prompt', 'checks', 'latest', 'sources', 'from', 'to'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $prompt = $this->prompt($request, $id);
        abort_if($prompt->archived_at, 409);
        $data = $request->validate([
            'brand_name' => ['required', 'string', 'min:2', 'max:120'],
            'brand_aliases' => ['nullable', 'string', 'max:1000'],
            'frequency_days' => ['required', 'integer', 'in:1,3,7'],
        ]);
        $aliases = $this->aliases($data['brand_aliases'] ?? '');
        if ($aliases === null) {
            return back()->withErrors(['brand_aliases' => 'Enter at most 10 aliases, each 2 to 120 characters.']);
        }
        $last = DB::table('ai_checks')->where('ai_prompt_id', $id)->whereNotNull('submitted_at')->max('submitted_at');
        $next = $last ? Carbon::parse($last)->addDays((int) $data['frequency_days']) : now();
        DB::table('ai_prompts')->where('id', $id)->update([
            'brand_name' => trim($data['brand_name']), 'brand_aliases' => json_encode($aliases),
            'frequency_days' => $data['frequency_days'], 'next_check_at' => $next->isFuture() ? $next : now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'AI tracking settings updated.');
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        $prompt = $this->prompt($request, $id);
        abort_if($prompt->archived_at, 409);
        $active = ! (bool) $prompt->active;
        DB::table('ai_prompts')->where('id', $id)->update(['active' => $active, 'next_check_at' => $active ? now() : $prompt->next_check_at, 'updated_at' => now()]);

        return back()->with('success', $active ? 'AI prompt resumed.' : 'AI prompt paused.');
    }

    public function archive(Request $request, int $id): RedirectResponse
    {
        $this->prompt($request, $id);
        DB::table('ai_prompts')->where('id', $id)->update(['active' => false, 'archived_at' => now(), 'next_check_at' => null, 'updated_at' => now()]);

        return redirect()->route('ai.index')->with('success', 'AI prompt archived. Its history remains available.');
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $prompt = $this->prompt($request, $id);
        if (! $prompt->archived_at) {
            return back()->with('success', 'AI prompt is already current.');
        }
        $org = $this->org($request);
        $restored = DB::transaction(function () use ($org, $id): bool {
            DB::table('organizations')->where('id', $org->id)->lockForUpdate()->first();
            $used = DB::table('ai_prompts')->join('sites', 'sites.id', '=', 'ai_prompts.site_id')
                ->where('sites.organization_id', $org->id)->whereNull('ai_prompts.archived_at')->count();
            if ($used >= (int) config('rankpulse.ai_prompt_limit')) {
                return false;
            }
            DB::table('ai_prompts')->where('id', $id)->update(['active' => true, 'archived_at' => null, 'next_check_at' => now(), 'updated_at' => now()]);

            return true;
        });
        if (! $restored) {
            return back()->withErrors(['limit' => 'Archive another AI prompt before restoring this one.']);
        }

        return redirect()->route('ai.show', $id)->with('success', 'AI prompt restored.');
    }

    public function evidence(Request $request, int $id, int $checkId): Response
    {
        $this->prompt($request, $id);
        $check = DB::table('ai_checks')->where('id', $checkId)->where('ai_prompt_id', $id)->first();
        abort_unless($check && $check->evidence, 404);

        return response($check->evidence, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rankpulse-ai-'.$checkId.'.json"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $org = $this->org($request);
        [$from, $to] = $this->range($request);
        $rows = DB::table('ai_checks')->join('ai_prompts', 'ai_prompts.id', '=', 'ai_checks.ai_prompt_id')
            ->join('sites', 'sites.id', '=', 'ai_prompts.site_id')
            ->where('sites.organization_id', $org->id)->whereBetween('ai_checks.check_date', [$from, $to])
            ->select('sites.name as site', 'sites.domain', 'ai_prompts.prompt', 'ai_prompts.platform',
                'ai_prompts.country_code', 'ai_prompts.language_code', 'ai_checks.check_date',
                'ai_checks.status', 'ai_checks.brand_mentioned', 'ai_checks.site_cited',
                'ai_checks.citation_count', 'ai_checks.source_count', 'ai_checks.cost_usd')
            ->orderBy('ai_checks.check_date')->get();

        return response()->streamDownload(function () use ($rows): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Site', 'Domain', 'Prompt', 'Platform', 'Country', 'Language', 'Check date', 'Status', 'Brand mentioned', 'Site cited', 'Own citations', 'Answer sources', 'Provider cost USD']);
            foreach ($rows as $row) {
                $fields = array_values((array) $row);
                foreach (['brand_mentioned', 'site_cited'] as $key) {
                    $fields[array_search($key, array_keys((array) $row), true)] = $row->$key === null ? '' : ($row->$key ? 'Yes' : 'No');
                }
                fputcsv($file, array_map(fn ($value) => is_string($value) && preg_match('/^[=+\-@]/', $value) ? "'".$value : $value, $fields));
            }
            fclose($file);
        }, "rankpulse-ai-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function aliases(string $input): ?array
    {
        $aliases = collect(preg_split('/[,\r\n]+/', $input))->map(fn ($value) => trim($value))->filter()->unique(fn ($value) => mb_strtolower($value))->values()->all();
        if (count($aliases) > 10 || collect($aliases)->contains(fn ($alias) => mb_strlen($alias) < 2 || mb_strlen($alias) > 120)) {
            return null;
        }

        return $aliases;
    }
}
