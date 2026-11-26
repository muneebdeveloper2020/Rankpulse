<?php

namespace App\Services\Serp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SerperProvider implements SerpProvider
{
    /** Serper answers searches immediately, so the response is held here until the collector stores it. */
    private const RESULT_TTL_HOURS = 24;

    private const RESULTS_PER_PAGE = 10;

    /** @var array<string, string> Serper response sections mapped to the SERP element names the app records. */
    private const FEATURES = [
        'answerBox' => 'answer_box',
        'knowledgeGraph' => 'knowledge_graph',
        'peopleAlsoAsk' => 'people_also_ask',
        'topStories' => 'top_stories',
        'places' => 'local_pack',
        'images' => 'images',
        'videos' => 'video',
        'shopping' => 'shopping',
        'relatedSearches' => 'related_searches',
    ];

    public function __construct(private SerperService $serper) {}

    /** @param array<string, mixed> $request @return array<string, mixed> */
    public function submit(array $request): array
    {
        $keyword = (string) ($request['keyword'] ?? '');
        $language = (string) ($request['language_code'] ?? 'en');
        $device = ($request['device'] ?? 'desktop') === 'mobile' ? 'mobile' : 'desktop';
        $depth = max(1, (int) ($request['depth'] ?? config('rankpulse.depth')));
        $country = $this->countryCode((int) ($request['location_code'] ?? 0));

        $items = [];
        $features = [];
        $credits = 0;
        $maxPages = (int) ceil($depth / self::RESULTS_PER_PAGE) + 1;
        for ($page = 1; $page <= $maxPages && count($items) < $depth; $page++) {
            $response = $this->serper->search($keyword, $country, $language, $device, $page);
            $credits += (int) ($response['credits'] ?? 1);
            if ($page === 1) {
                $features = array_values(array_intersect_key(self::FEATURES, $response));
            }
            if ($response['organic'] === []) {
                break;
            }
            foreach ($response['organic'] as $organic) {
                $url = is_string($organic['link'] ?? null) ? $organic['link'] : null;
                $rank = count($items) + 1;
                $items[] = [
                    'type' => 'organic',
                    'rank_group' => $rank,
                    'rank_absolute' => $rank,
                    'page' => $page,
                    'domain' => $url ? (string) parse_url($url, PHP_URL_HOST) : '',
                    'title' => is_string($organic['title'] ?? null) ? $organic['title'] : null,
                    'description' => is_string($organic['snippet'] ?? null) ? $organic['snippet'] : null,
                    'url' => $url,
                ];
            }
        }

        $id = 'serper-'.Str::uuid()->toString();
        $cost = round($credits * (float) config('rankpulse.serper_cost_per_credit'), 6);
        Cache::put($this->cacheKey($id), [
            'id' => $id,
            'provider' => 'serper',
            'status_code' => 20000,
            'status_message' => 'Ok',
            'cost' => $cost,
            'credits' => $credits,
            'data' => ['keyword' => $keyword, 'gl' => strtolower($country), 'hl' => strtolower($language), 'device' => $device, 'depth' => $depth, 'tag' => $request['tag'] ?? null],
            'result' => [[
                'keyword' => $keyword,
                'datetime' => now()->toIso8601String(),
                'item_types' => array_merge(['organic'], $features),
                'items_count' => count($items),
                'items' => $items,
            ]],
        ], now()->addHours(self::RESULT_TTL_HOURS));

        return ['id' => $id, 'cost' => $cost, 'status' => 'Live search completed'];
    }

    /** @return array<string, mixed>|null */
    public function result(string $taskId): ?array
    {
        $task = Cache::get($this->cacheKey($taskId));
        if (! is_array($task) || ! is_array($task['result'] ?? null)) {
            throw new RuntimeException('Serper search result is no longer available for this check.');
        }

        return $task;
    }

    /** @return array<int, array{id: string, tag: string}> */
    public function readyTasks(): array
    {
        return [];
    }

    private function countryCode(int $locationCode): string
    {
        foreach (config('rankpulse.countries') as $code => $country) {
            if ((int) $country['location_code'] === $locationCode) {
                return (string) $code;
            }
        }

        $code = DB::table('serp_locations')->where('location_code', $locationCode)->value('country_code');
        if (! is_string($code) || ! preg_match('/^[A-Za-z]{2}$/', $code)) {
            throw new ProviderSubmissionRejected('Serper rejected search: unsupported location '.$locationCode.'.');
        }

        return $code;
    }

    private function cacheKey(string $taskId): string
    {
        return 'rankpulse:serper-result:'.$taskId;
    }
}
