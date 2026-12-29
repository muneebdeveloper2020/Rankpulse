<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class LocalGrid
{
    public static function enabled(): bool
    {
        return config('local_grid.live') && match (config('local_grid.provider')) {
            'serper' => filled(config('rankpulse.serper_api_key')),
            'dataforseo' => filled(config('rankpulse.dataforseo_login')) && filled(config('rankpulse.dataforseo_password')),
            default => false,
        };
    }

    public static function serper(): bool
    {
        return config('local_grid.provider') === 'serper';
    }

    private function serperMaps(string $keyword, string $language, string $coordinates): array
    {
        $response = Http::withHeaders(['X-API-KEY' => config('rankpulse.serper_api_key')])
            ->withoutRedirecting()->connectTimeout(5)->timeout(35)
            ->post('https://google.serper.dev/maps', [
                'q' => $keyword, 'hl' => $language, 'll' => '@'.$coordinates,
            ])->throw();
        $payload = json_decode($response->body(), true, 512, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR);
        if (! is_array($payload['places'] ?? null) || ! array_is_list($payload['places'])) {
            throw new RuntimeException('Invalid Serper Maps result.');
        }

        return array_map(static fn (array $place) => [
            'type' => 'maps_search', 'rank_group' => $place['position'] ?? null,
            'title' => $place['title'] ?? null, 'address' => $place['address'] ?? null,
            'place_id' => $place['placeId'] ?? null, 'cid' => $place['cid'] ?? null,
            'latitude' => $place['latitude'] ?? null, 'longitude' => $place['longitude'] ?? null,
            'rating' => ['value' => $place['rating'] ?? null],
        ], $payload['places']);
    }

    public static function coordinates(array $grid, int $index): array
    {
        $n = $grid['size'];
        $mid = ($n - 1) / 2;
        $step = $grid['spacing'] / (! empty($grid['workbook']) ? 111320 : 111195);

        return [
            round($grid['lat'] + ($mid - intdiv($index, $n)) * $step, 6),
            round($grid['lng'] + ($index % $n - $mid) * $step / cos(deg2rad($grid['lat'])), 6),
        ];
    }

    public function profiles(array $data): array
    {
        $items = $this->items('maps', $data['query'], $data['language'], round($data['lat'], 6).','.round($data['lng'], 6).',12z', 10);
        $profiles = [];
        foreach ($items as $item) {
            if (($item['type'] ?? '') !== 'maps_search' || empty($item['title']) || ! isset($item['latitude'], $item['longitude'])) {
                continue;
            }
            $id = ($item['place_id'] ?? '') ?: (! empty($item['cid']) ? 'cid:'.$item['cid'] : null);
            if ($id) {
                $profiles[$id] = ['id' => $id, 'name' => $item['title'], 'address' => $item['address'] ?? '',
                    'lat' => $item['latitude'], 'lng' => $item['longitude'], 'rating' => $item['rating']['value'] ?? null];
            }
        }

        return array_values($profiles);
    }

    private function items(string $channel, string $keyword, string $language, string $coordinates, int $depth): array
    {
        if (self::serper()) {
            if ($channel !== 'maps') {
                throw new RuntimeException('Serper grids support Maps only.');
            }

            return $this->serperMaps($keyword, $language, $coordinates);
        }
        $response = Http::withBasicAuth(config('rankpulse.dataforseo_login'), config('rankpulse.dataforseo_password'))
            ->connectTimeout(5)->timeout(40)->post("https://api.dataforseo.com/v3/serp/google/{$channel}/live/advanced", [[
                'keyword' => $keyword, 'language_code' => $language,
                'location_coordinate' => $coordinates, 'depth' => $depth,
            ]])->throw()->json('tasks.0');
        $items = $response['result'][0]['items'] ?? null;
        if (($response['status_code'] ?? null) !== 20000 || ! is_array($items)) {
            throw new RuntimeException('No usable search result.');
        }

        return $items;
    }

    public function lookup(array $grid, int $index): array
    {
        [$lat, $lng] = self::coordinates($grid, $index);
        $maps = $grid['channel'] === 'maps';
        $book = ! empty($grid['workbook']);
        $depth = $maps && ! $book && ! self::serper() ? 100 : 20;
        $items = $this->items($maps ? 'maps' : 'organic', $grid['keyword'], $grid['language'], "$lat,$lng,".($maps ? ($book ? '14z' : '15z') : '100000'), $depth);
        $rows = [];
        $positions = [];
        foreach ($items as $item) {
            if (($item['type'] ?? '') !== ($maps ? 'maps_search' : 'organic')) {
                continue;
            }
            $rank = (int) ($item['rank_group'] ?? 0);
            $name = $maps ? trim($item['title'] ?? '') : strtolower(preg_replace('/^www\./i', '', $item['domain'] ?? ''));
            if (! $name || $rank < 1 || $rank > $depth) {
                continue;
            }
            $key = $maps ? (($item['place_id'] ?? '') ?: $name) : $name;
            if (self::serper()) {
                $identity = empty($grid['profile_id']) ? 'title' : (str_starts_with($grid['profile_id'], 'cid:') ? 'cid' : 'place_id');
                if (filled($item[$identity] ?? null)) {
                    $positions[$rank] = true;
                }
            }
            $matches = $maps ? ($key === $grid['target'] || mb_strtolower($name) === mb_strtolower($grid['target']))
                : ($name === $grid['target'] || str_ends_with($name, '.'.$grid['target']));
            $id = $matches ? 'own' : 'r:'.$key;
            if ($maps && ! empty($grid['profile_id'])) {
                $matches = str_starts_with($grid['profile_id'], 'cid:')
                    ? $grid['profile_id'] === 'cid:'.($item['cid'] ?? '')
                    : $grid['profile_id'] === ($item['place_id'] ?? null);
                $id = $matches ? 'own' : 'r:'.$key;
            }
            if (! isset($rows[$id]) || $rank < $rows[$id]['rank']) {
                $rows[$id] = ['rank' => $rank, 'name' => $name, 'lat' => $item['latitude'] ?? null, 'lng' => $item['longitude'] ?? null,
                    'address' => $item['address'] ?? null, 'rating' => $item['rating']['value'] ?? null];
            }
        }
        if (self::serper() && $rows && ! isset($rows['own']) && count($positions) < 20) {
            return ['state' => 'incomplete', 'results' => $rows];
        }
        if (! $rows) {
            throw new RuntimeException('No ranked listings returned.');
        }

        return ['state' => 'done', 'results' => $rows];
    }
}
