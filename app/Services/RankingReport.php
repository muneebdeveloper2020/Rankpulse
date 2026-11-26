<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RankingReport
{
    public function rows(int $siteId, string $from, string $to): Collection
    {
        return DB::table('tracked_keywords')->leftJoin('ranking_checks', function ($join) use ($from, $to): void {
            $join->on('ranking_checks.tracked_keyword_id', '=', 'tracked_keywords.id')
                ->whereBetween('ranking_checks.check_date', [$from, $to])
                ->where('ranking_checks.status', 'completed');
        })->leftJoin('ranking_results', function ($join): void {
            $join->on('ranking_results.ranking_check_id', '=', 'ranking_checks.id')
                ->where('ranking_results.kind', 'site');
        })->where('tracked_keywords.site_id', $siteId)
            ->whereNull('tracked_keywords.archived_at')
            ->select('tracked_keywords.id as keyword_id', 'tracked_keywords.term', 'tracked_keywords.country_code', 'tracked_keywords.language_code', 'tracked_keywords.device', 'ranking_checks.check_date', 'ranking_checks.completed_at', 'ranking_checks.depth', 'ranking_results.position')
            ->orderBy('tracked_keywords.term')
            ->orderByDesc('ranking_checks.completed_at')
            ->get()
            ->unique('keyword_id');
    }
}
