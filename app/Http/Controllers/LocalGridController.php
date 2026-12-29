<?php

namespace App\Http\Controllers;

use App\Services\LocalGrid;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class LocalGridController extends Controller
{
    private function site(Request $request, int $siteId): object
    {
        return $this->access($request)->sites()->where('sites.id', $siteId)->firstOrFail();
    }

    public function index(Request $request, int $siteId)
    {
        $project = $this->site($request, $siteId);
        $org = $this->access($request)->org;
        $history = DB::table('local_grids')->where('site_id', $siteId)->latest('id')
            ->get(['id', 'keyword', 'profile_id', 'workbook', 'target', 'market', 'channel', 'size', 'spacing', 'source', 'created_at']);
        $live = LocalGrid::enabled();
        $terms = DB::table('tracked_keywords')->where('site_id', $siteId)->whereNull('archived_at')->distinct()->pluck('term');

        $directory = DB::table('local_grid_profiles')->where('site_id', $siteId)->orderBy('target')->get();

        return view('projects.local-grid', compact('org', 'project', 'history', 'live', 'terms', 'directory'));
    }

    public function remember(Request $request, int $siteId)
    {
        $this->site($request, $siteId);
        $data = $request->validate([
            'target' => 'required|string|max:255', 'market' => 'required|string|max:100',
            'profile_id' => ['required', 'string', 'max:255', 'regex:/^(?:cid:[0-9]{1,20}|[a-zA-Z0-9_-]+)$/D'],
            'language' => ['required', 'regex:/^[a-z]{2,3}(-[a-zA-Z]{2,4})?$/'],
            'lat' => 'required|numeric|between:-80,80', 'lng' => 'required|numeric|between:-180,180',
            'keywords' => 'present|array|list|max:100', 'keywords.*' => 'required|string|max:200|distinct:ignore_case',
        ]);
        $data['keywords'] = json_encode($data['keywords'], JSON_THROW_ON_ERROR);
        DB::table('local_grid_profiles')->upsert([$data + ['site_id' => $siteId, 'created_at' => now(), 'updated_at' => now()]],
            ['site_id', 'profile_id'], ['target', 'market', 'lat', 'lng', 'keywords', 'language', 'updated_at']);

        return response()->json($data);
    }

    public function read(Request $request, int $siteId, int $grid)
    {
        $this->site($request, $siteId);
        $row = DB::table('local_grids')->where('site_id', $siteId)->where('id', $grid)->firstOrFail();
        $row->points = json_decode($row->points, true);

        return response()->json($row);
    }

    private function reserve(): void
    {
        $day = today()->toDateString();
        DB::table('local_grid_usage')->insertOrIgnore(['day' => $day]);
        abort_unless(DB::table('local_grid_usage')->where('day', $day)->where('used', '<', config('local_grid.daily_points'))->increment('used'), 429, 'Daily grid limit reached.');
    }

    public function profiles(Request $request, int $siteId, LocalGrid $provider)
    {
        $this->site($request, $siteId);
        abort_unless(LocalGrid::enabled(), 409);
        $data = $request->validate([
            'query' => 'required|string|min:2|max:180',
            'language' => ['required', 'regex:/^[a-z]{2,3}(-[a-zA-Z]{2,4})?$/'],
            'lat' => 'required|numeric|between:-80,80', 'lng' => 'required|numeric|between:-180,180',
            'confirmed' => 'accepted',
        ]);
        $this->reserve();
        try {
            return response()->json($provider->profiles($data));
        } catch (Throwable $e) {
            return response()->json(['message' => 'Profile search failed. Check your provider settings.'], 502);
        }
    }

    public function save(Request $request, int $siteId)
    {
        $project = $this->site($request, $siteId);
        $data = $request->validate([
            'keyword' => 'required|string|max:200', 'market' => 'required|string|max:100',
            'channel' => 'required|in:maps,organic', 'target' => 'required|string|max:255',
            'language' => ['required', 'regex:/^[a-z]{2,3}(-[a-zA-Z]{2,4})?$/'],
            'lat' => 'required|numeric|between:-80,80', 'lng' => 'required|numeric|between:-180,180',
            'size' => 'required|integer|in:3,5,7,9,10', 'spacing' => 'required|integer|between:100,5000',
            'source' => 'required|in:manual,live',
            'workbook' => 'sometimes|boolean',
            'profile_id' => ['nullable', 'string', 'max:255', 'regex:/^(?:cid:[0-9]{1,20}|[a-zA-Z0-9_-]+)$/D'],
        ]);
        $book = ! empty($data['workbook']);
        if ($book && ($data['channel'] !== 'maps' || (int) $data['size'] !== 5)) {
            throw ValidationException::withMessages(['size' => 'The worksheet requires a 5 × 5 Maps grid.']);
        }
        $count = $data['size'] ** 2;
        if (abs(LocalGrid::coordinates($data, 0)[1]) > 180 || abs(LocalGrid::coordinates($data, $count - 1)[1]) > 180) {
            throw ValidationException::withMessages(['lng' => 'Choose a grid that stays on one side of the date line.']);
        }
        if ($data['channel'] === 'organic') {
            $data['profile_id'] = null;
            $data['target'] = strtolower(preg_replace('/^www\./i', '', $project->domain));
        }
        if ($data['source'] === 'live') {
            abort_unless(LocalGrid::enabled(), 409, 'Live grids are disabled.');
            if (LocalGrid::serper()) {
                abort_unless($data['channel'] === 'maps', 409, 'Serper grids support Maps only.');
                $data['source'] = 'serper';
            }
            $request->validate(['confirmed' => 'accepted']);
            $points = array_fill(0, $count, ['state' => 'pending']);
        } else {
            $request->validate(['ranks' => "required|array|list|size:{$count}", 'ranks.*' => 'nullable|integer|between:0,'.($book ? 20 : 100)]);
            $points = array_map(fn ($rank) => $rank === null ? ['state' => 'pending'] : [
                'state' => 'done', 'results' => $rank ? ['own' => ['rank' => (int) $rank, 'name' => $data['target']]] : [],
            ], $request->input('ranks'));
            if (! in_array('done', array_column($points, 'state'))) {
                throw ValidationException::withMessages(['ranks' => 'Record at least one result before saving.']);
            }
        }
        $id = DB::table('local_grids')->insertGetId($data + ['site_id' => $siteId, 'points' => json_encode($points, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id], 201);
    }

    public function point(Request $request, int $siteId, int $grid, LocalGrid $provider)
    {
        $this->site($request, $siteId);
        abort_unless(LocalGrid::enabled(), 409);
        $index = (int) $request->validate(['index' => 'required|integer|between:0,99'])['index'];
        $query = DB::table('local_grids')->where('site_id', $siteId)->where('id', $grid)->where('source', LocalGrid::serper() ? 'serper' : 'live');
        $row = DB::transaction(function () use ($query, $index) {
            $row = (clone $query)->lockForUpdate()->firstOrFail();
            $points = json_decode($row->points, true);
            abort_unless(($points[$index]['state'] ?? '') === 'pending', 409, 'Point already requested.');
            $this->reserve();
            $points[$index] = ['state' => 'requested', 'time' => time()];
            $query->update(['points' => json_encode($points, JSON_THROW_ON_ERROR)]);

            return $row;
        });
        try {
            $point = $provider->lookup((array) $row, $index);
        } catch (Throwable $e) {
            $point = ['state' => 'failed'];
        }
        DB::transaction(function () use ($query, $index, $point) {
            $points = json_decode((clone $query)->lockForUpdate()->firstOrFail()->points, true);
            $points[$index] = $point;
            $query->update(['points' => json_encode($points, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        });

        return response()->json($point);
    }
}
