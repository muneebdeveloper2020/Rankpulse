<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class RankAlertService
{
    public function record(object $check, object $site, array $current): void
    {
        if (! $site->rank_alerts_enabled) {
            return;
        }

        $previous = DB::table('ranking_checks as c')
            ->join('ranking_results as r', 'r.ranking_check_id', '=', 'c.id')
            ->where('c.tracked_keyword_id', $check->tracked_keyword_id)
            ->where('c.status', 'completed')
            ->where('c.check_date', '<', $check->check_date)
            ->where('r.domain', $site->domain)
            ->orderByDesc('c.check_date')->select('r.position', 'r.ranking_url')->first();

        if (! $previous) {
            return;
        }

        $old = $previous->position === null ? null : (int) $previous->position;
        $new = $current['position'] === null ? null : (int) $current['position'];
        $types = [];
        if ($old !== null && $new !== null && $new - $old >= (int) $site->rank_drop_threshold) {
            $types[] = 'rank_drop';
        }
        if ($old !== null && $old <= 10 && ($new === null || $new > 10)) {
            $types[] = 'left_top_10';
        }
        if ($old !== null && $old <= 20 && ($new === null || $new > 20)) {
            $types[] = 'left_top_20';
        }
        $oldUrl = trim((string) $previous->ranking_url);
        $newUrl = trim((string) ($current['ranking_url'] ?? ''));
        if ($oldUrl !== '' && $newUrl !== '' && $oldUrl !== $newUrl) {
            $types[] = 'url_changed';
        }

        foreach ($types as $type) {
            DB::table('rank_alerts')->insertOrIgnore([
                'site_id' => $site->id, 'tracked_keyword_id' => $check->tracked_keyword_id,
                'ranking_check_id' => $check->id, 'type' => $type,
                'previous_position' => $old, 'current_position' => $new,
                'previous_url' => $oldUrl ?: null, 'current_url' => $newUrl ?: null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
