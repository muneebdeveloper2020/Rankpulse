<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class LocalGrid
{
    public static function enabled(): bool
    {
        return config('local_grid.live') && filled(config('rankpulse.dataforseo_login'))
            && filled(config('rankpulse.dataforseo_password'));
    }

    public static function coordinates(array $grid, int $index): array
    {
        $n = $grid['size'];
        $mid = ($n - 1) / 2;
        $step = $grid['spacing'] / 111195;

        return [
            round($grid['lat'] + ($mid - intdiv($index, $n)) * $step, 6),
            round($grid['lng'] + ($index % $n - $mid) * $step / cos(deg2rad($grid['lat'])), 6),
        ];
    }

    public function lookup(array $grid, int $index): array
    {
        [$lat, $lng] = self::coordinates($grid, $index);
        $maps = $grid['channel'] === 'maps';
        $channel = $maps ? 'maps' : 'organic';
        $response = Http::withBasicAuth(config('rankpulse.dataforseo_login'), config('rankpulse.dataforseo_password'))
            ->connectTimeout(5)->timeout(40)->post("https://api.dataforseo.com/v3/serp/google/{$channel}/live/advanced", [[
                'keyword' => $grid['keyword'], 'language_code' => $grid['language'],
                'location_coordinate' => "$lat,$lng,".($maps ? '15z' : '100000'),
                'depth' => $maps ? 100 : 20,
            ]])->throw()->json('tasks.0');
        $items = $response['result'][0]['items'] ?? null;
        if (($response['status_code'] ?? null) !== 20000 || ! is_array($items)) {
            throw new RuntimeException('No usable search result.');
        }
        $rows = [];
        foreach ($items as $item) {
            if (($item['type'] ?? '') !== ($maps ? 'maps_search' : 'organic')) {
                continue;
            }
            $rank = (int) ($item['rank_group'] ?? 0);
            $name = $maps ? trim($item['title'] ?? '') : strtolower(preg_replace('/^www\./i', '', $item['domain'] ?? ''));
            if (! $name || $rank < 1 || $rank > ($maps ? 100 : 20)) {
                continue;
            }
            $key = $maps ? (($item['place_id'] ?? '') ?: $name) : $name;
            $matches = $maps ? ($key === $grid['target'] || mb_strtolower($name) === mb_strtolower($grid['target']))
                : ($name === $grid['target'] || str_ends_with($name, '.'.$grid['target']));
            $id = $matches ? 'own' : 'r:'.$key;
            if (! isset($rows[$id]) || $rank < $rows[$id]['rank']) {
                $rows[$id] = ['rank' => $rank, 'name' => $name, 'lat' => $item['latitude'] ?? null, 'lng' => $item['longitude'] ?? null,
                    'address' => $item['address'] ?? null, 'rating' => $item['rating']['value'] ?? null];
            }
        }
        if (! $rows) {
            throw new RuntimeException('No ranked listings returned.');
        }

        return ['state' => 'done', 'results' => $rows];
    }
}
