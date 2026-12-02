<?php

namespace App\Services;

use App\Services\Serp\ProviderConfig;
use App\Services\Serp\ProviderSubmissionRejected;
use App\Services\Serp\SerpProvider;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

class RankCollectionService
{
    public function __construct(private SerpProvider $provider, private RankExtractor $extractor) {}

    /** @return array{submitted: int, completed: int, failed: int} */
    public function run(?Closure $siteScope = null): array
    {
        $this->reconcileUnknown();
        $submitted = $this->submitDue($siteScope);
        [$completed, $failed] = $this->collectSubmitted($siteScope);
        DB::table('ranking_checks')->where('completed_at', '<', now()->subDays((int) config('rankpulse.evidence_retention_days')))->whereNotNull('serp_evidence')->update(['serp_evidence' => null]);

        return compact('submitted', 'completed', 'failed');
    }

    private function siteIds(Closure $siteScope): Builder
    {
        return DB::table('sites')->select('sites.id')->tap($siteScope);
    }

    /**
     * Number of this workspace's keywords the next collection run would submit, or zero when today's task cap is used up.
     */
    public function dueCount(int $organizationId, ?Closure $siteScope = null): int
    {
        if (! ProviderConfig::configured()) {
            return 0;
        }
        $reserved = (int) DB::table('provider_daily_budgets')->where('date', today()->toDateString())->value('reserved_tasks');
        if ($reserved >= (int) config('rankpulse.daily_task_budget')) {
            return 0;
        }

        return DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')
            ->where('sites.organization_id', $organizationId)->when($siteScope !== null, fn ($query) => $query->tap($siteScope))->where('tracked_keywords.active', true)->whereNull('tracked_keywords.archived_at')
            ->where(function ($query): void {
                $query->whereNull('tracked_keywords.next_check_at')->orWhere('tracked_keywords.next_check_at', '<=', now());
            })->count();
    }

    private function reconcileUnknown(): void
    {
        if (! ProviderConfig::configured() || ! DB::table('ranking_checks')->where('status', 'submission_unknown')->exists()) {
            return;
        }

        try {
            foreach ($this->provider->readyTasks() as $task) {
                if (! preg_match('/^rankpulse-check-(\d+)$/', $task['tag'], $matches)) {
                    continue;
                }
                DB::table('ranking_checks')->where('id', (int) $matches[1])->where('status', 'submission_unknown')->update(['status' => 'submitted', 'provider_task_id' => $task['id'], 'provider_status' => 'Reconciled from ready tasks', 'submitted_at' => now(), 'updated_at' => now()]);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function submitDue(?Closure $siteScope): int
    {
        if (! ProviderConfig::configured()) {
            return 0;
        }

        $date = today()->toDateString();
        DB::table('provider_daily_budgets')->insertOrIgnore(['date' => $date, 'reserved_tasks' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $remaining = max(0, (int) config('rankpulse.daily_task_budget') - (int) DB::table('provider_daily_budgets')->where('date', $date)->value('reserved_tasks'));
        $limit = min((int) config('rankpulse.batch_size'), $remaining);
        if ($limit < 1) {
            return 0;
        }

        $due = DB::table('tracked_keywords')->when($siteScope !== null, fn ($query) => $query->whereIn('site_id', $this->siteIds($siteScope)))->where('active', true)->whereNull('archived_at')->where(function ($query): void {
            $query->whereNull('next_check_at')->orWhere('next_check_at', '<=', now());
        })->orderBy('next_check_at')->limit($limit)->get();

        $submitted = 0;
        foreach ($due as $keyword) {
            $checkId = DB::transaction(function () use ($keyword, $date): ?int {
                $budget = DB::table('provider_daily_budgets')->where('date', $date)->lockForUpdate()->first();
                if ($budget->reserved_tasks >= (int) config('rankpulse.daily_task_budget')) {
                    return null;
                }
                $freshKeyword = DB::table('tracked_keywords')->where('id', $keyword->id)->lockForUpdate()->first();
                if (! $freshKeyword || ! $freshKeyword->active || $freshKeyword->archived_at || ($freshKeyword->next_check_at && Carbon::parse($freshKeyword->next_check_at)->isFuture())) {
                    return null;
                }
                $existing = DB::table('ranking_checks')->where('tracked_keyword_id', $keyword->id)->where('check_date', today()->toDateString())->lockForUpdate()->first();
                if ($existing !== null) {
                    if ($existing->status !== 'failed' || $existing->provider_task_id !== null || $existing->attempts >= 3) {
                        $nextDue = $existing->submitted_at
                            ? Carbon::parse($existing->submitted_at)->addDays((int) $freshKeyword->frequency_days)
                            : now()->addDay();
                        if ($nextDue->isPast()) {
                            $nextDue = now()->addDay();
                        }
                        DB::table('tracked_keywords')->where('id', $freshKeyword->id)->update(['next_check_at' => $nextDue, 'updated_at' => now()]);

                        return null;
                    }
                    DB::table('ranking_checks')->where('id', $existing->id)->update([
                        'status' => 'submitting',
                        'attempts' => $existing->attempts + 1,
                        'error_message' => null,
                        'updated_at' => now(),
                    ]);
                    DB::table('provider_daily_budgets')->where('date', $date)->increment('reserved_tasks');

                    return $existing->id;
                }
                $id = DB::table('ranking_checks')->insertGetId([
                    'tracked_keyword_id' => $keyword->id,
                    'check_date' => $date,
                    'status' => 'submitting',
                    'depth' => (int) config('rankpulse.depth'),
                    'attempts' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('provider_daily_budgets')->where('date', $date)->increment('reserved_tasks');

                return $id;
            });

            if ($checkId === null) {
                continue;
            }

            try {
                $task = $this->provider->submit($this->taskRequest($keyword, $checkId));

                DB::transaction(function () use ($checkId, $keyword, $task): void {
                    DB::table('ranking_checks')->where('id', $checkId)->update([
                        'status' => 'submitted',
                        'provider_task_id' => $task['id'],
                        'provider_status' => $task['status'] ?? null,
                        'cost_usd' => $task['cost'] ?? 0,
                        'submitted_at' => now(),
                        'updated_at' => now(),
                    ]);
                    DB::table('tracked_keywords')->where('id', $keyword->id)->update(['next_check_at' => now()->addDays((int) $keyword->frequency_days), 'updated_at' => now()]);
                });
                $submitted++;
            } catch (ProviderSubmissionRejected $exception) {
                DB::transaction(function () use ($checkId, $keyword, $date, $exception): void {
                    DB::table('ranking_checks')->where('id', $checkId)->update([
                        'status' => 'failed',
                        'error_message' => mb_substr($exception->getMessage(), 0, 1000),
                        'updated_at' => now(),
                    ]);
                    DB::table('provider_daily_budgets')->where('date', $date)->decrement('reserved_tasks');
                    $attempts = DB::table('ranking_checks')->where('id', $checkId)->value('attempts');
                    DB::table('tracked_keywords')->where('id', $keyword->id)->update(['next_check_at' => $attempts >= 3 ? now()->addDay() : now()->addHour(), 'updated_at' => now()]);
                });
            } catch (Throwable $exception) {
                DB::table('ranking_checks')->where('id', $checkId)->update([
                    'status' => 'submission_unknown',
                    'error_message' => mb_substr($exception->getMessage(), 0, 1000),
                    'updated_at' => now(),
                ]);
                DB::table('tracked_keywords')->where('id', $keyword->id)->update(['next_check_at' => now()->addDays((int) $keyword->frequency_days), 'updated_at' => now()]);
            }
        }

        return $submitted;
    }

    /** @return array{int, int} */
    private function collectSubmitted(?Closure $siteScope): array
    {
        $completed = 0;
        $failed = 0;
        $checks = DB::table('ranking_checks')->where('status', 'submitted')->when($siteScope !== null, fn ($query) => $query->whereIn('tracked_keyword_id', DB::table('tracked_keywords')->select('id')->whereIn('site_id', $this->siteIds($siteScope))))->orderBy('submitted_at')->limit((int) config('rankpulse.batch_size'))->get();

        foreach ($checks as $check) {
            try {
                if (! $this->storeResult($check)) {
                    continue;
                }
                $completed++;
            } catch (Throwable $exception) {
                if ($this->recordResultFailure($check, $exception)) {
                    $failed++;
                }
            }
        }

        return [$completed, $failed];
    }

    /**
     * Refresh one keyword on demand: run a live provider check for today and store whatever it returns.
     *
     * A check that is already waiting on the provider is only collected, never submitted a second time,
     * and a completed check keeps its stored result whenever the new attempt does not reach the provider.
     *
     * @return array{state: 'completed'|'pending'|'busy'|'budget'|'rejected'|'unknown'|'failed'|'missing', error?: string}
     */
    public function refreshKeyword(int $keywordId): array
    {
        $date = today()->toDateString();
        DB::table('provider_daily_budgets')->insertOrIgnore(['date' => $date, 'reserved_tasks' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $claim = DB::transaction(function () use ($keywordId, $date): array {
            $budget = DB::table('provider_daily_budgets')->where('date', $date)->lockForUpdate()->first();
            $keyword = DB::table('tracked_keywords')->where('id', $keywordId)->lockForUpdate()->first();
            if (! $keyword || $keyword->archived_at) {
                return ['state' => 'missing'];
            }
            $existing = DB::table('ranking_checks')->where('tracked_keyword_id', $keyword->id)->where('check_date', $date)->lockForUpdate()->first();
            if ($existing && $existing->status === 'submitting' && Carbon::parse($existing->updated_at)->gt(now()->subMinutes(5))) {
                return ['state' => 'busy'];
            }
            if ($existing && $existing->status === 'submitted' && $existing->provider_task_id !== null) {
                return ['state' => 'collect', 'check' => $existing];
            }
            if ($budget->reserved_tasks >= (int) config('rankpulse.daily_task_budget')) {
                return ['state' => 'budget'];
            }
            if ($existing) {
                DB::table('ranking_checks')->where('id', $existing->id)->update(['status' => 'submitting', 'attempts' => 1, 'error_message' => null, 'updated_at' => now()]);
                $checkId = (int) $existing->id;
            } else {
                $checkId = DB::table('ranking_checks')->insertGetId([
                    'tracked_keyword_id' => $keyword->id,
                    'check_date' => $date,
                    'status' => 'submitting',
                    'depth' => (int) config('rankpulse.depth'),
                    'attempts' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('provider_daily_budgets')->where('date', $date)->increment('reserved_tasks');

            return ['state' => 'submit', 'check_id' => $checkId, 'previous' => $existing, 'keyword' => $keyword];
        });

        if ($claim['state'] === 'collect') {
            return $this->collectRefreshed($claim['check']);
        }
        if ($claim['state'] !== 'submit') {
            return ['state' => $claim['state']];
        }

        $checkId = $claim['check_id'];
        $previous = $claim['previous'];
        $keyword = $claim['keyword'];

        try {
            $task = $this->provider->submit($this->taskRequest($keyword, $checkId));
        } catch (ProviderSubmissionRejected $exception) {
            DB::transaction(function () use ($checkId, $previous, $date, $exception): void {
                $this->releaseRefresh($checkId, $previous, 'failed', $exception->getMessage());
                DB::table('provider_daily_budgets')->where('date', $date)->decrement('reserved_tasks');
            });

            return ['state' => 'rejected', 'error' => $exception->getMessage()];
        } catch (Throwable $exception) {
            report($exception);
            $this->releaseRefresh($checkId, $previous, 'submission_unknown', $exception->getMessage());

            return ['state' => 'unknown', 'error' => $exception->getMessage()];
        }

        DB::transaction(function () use ($checkId, $previous, $keyword, $task): void {
            DB::table('ranking_checks')->where('id', $checkId)->update([
                'status' => 'submitted',
                'provider_task_id' => $task['id'],
                'provider_status' => $task['status'] ?? null,
                'cost_usd' => (float) ($previous->cost_usd ?? 0) + (float) ($task['cost'] ?? 0),
                'submitted_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tracked_keywords')->where('id', $keyword->id)->update(['next_check_at' => now()->addDays((int) $keyword->frequency_days), 'updated_at' => now()]);
        });

        return $this->collectRefreshed(DB::table('ranking_checks')->where('id', $checkId)->first());
    }

    /** @return array{state: 'completed'|'pending'|'failed', error?: string} */
    private function collectRefreshed(object $check): array
    {
        try {
            return ['state' => $this->storeResult($check) ? 'completed' : 'pending'];
        } catch (Throwable $exception) {
            $this->recordResultFailure($check, $exception);

            return ['state' => 'failed', 'error' => $exception->getMessage()];
        }
    }

    /**
     * Give up a refresh attempt: a check that was already completed keeps its stored result, anything else records the failure.
     */
    private function releaseRefresh(int $checkId, ?object $previous, string $status, string $error): void
    {
        $restore = $previous !== null && $previous->status === 'completed';
        DB::table('ranking_checks')->where('id', $checkId)->update([
            'status' => $restore ? 'completed' : $status,
            'attempts' => $restore ? $previous->attempts : 1,
            'error_message' => $restore ? $previous->error_message : mb_substr($error, 0, 1000),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function taskRequest(object $keyword, int $checkId): array
    {
        return [
            'keyword' => $keyword->term,
            'location_code' => (int) $keyword->location_code,
            'language_code' => $keyword->language_code,
            'device' => $keyword->device,
            'depth' => (int) config('rankpulse.depth'),
            'priority' => 1,
            'tag' => 'rankpulse-check-'.$checkId,
        ];
    }

    /**
     * Fetch a submitted check's provider result and store its rankings. Returns false while the provider is still working.
     */
    private function storeResult(object $check): bool
    {
        $task = $this->provider->result($check->provider_task_id);
        if ($task === null) {
            return false;
        }

        $keyword = DB::table('tracked_keywords')->where('id', $check->tracked_keyword_id)->first();
        $site = DB::table('sites')->where('id', $keyword->site_id)->first();
        $competitors = DB::table('competitors')->where('site_id', $site->id)->pluck('domain')->all();
        $domains = array_values(array_unique(array_merge([$site->domain], $competitors)));
        $result = $task['result'][0] ?? null;
        if (! is_array($result) || ! array_key_exists('items', $result) || ! is_array($result['items'])) {
            throw new \UnexpectedValueException('Provider result has no usable SERP items.');
        }
        $items = $result['items'];
        $itemTypes = is_array($result['item_types'] ?? null) ? $result['item_types'] : array_column($items, 'type');
        $features = array_values(array_unique(array_filter($itemTypes, fn ($type) => is_string($type) && $type !== '' && $type !== 'organic' && mb_strlen($type) <= 64)));
        $results = $this->extractor->extract($items, $domains, (int) $check->depth);

        DB::transaction(function () use ($check, $site, $results, $features, $task): void {
            foreach ($results as $domain => $result) {
                DB::table('ranking_results')->updateOrInsert(
                    ['ranking_check_id' => $check->id, 'domain' => $domain],
                    ['kind' => $domain === $site->domain ? 'site' : 'competitor', 'position' => $result['position'], 'ranking_url' => $result['ranking_url'], 'status' => $result['status'], 'created_at' => now(), 'updated_at' => now()]
                );
            }
            $updated = DB::table('ranking_checks')->where('id', $check->id)->where('status', 'submitted')->update([
                'status' => 'completed',
                'provider_status' => $task['status_message'] ?? 'Ok',
                'serp_evidence' => json_encode($task, JSON_THROW_ON_ERROR),
                'serp_features' => json_encode($features, JSON_THROW_ON_ERROR),
                'completed_at' => now(),
                'updated_at' => now(),
            ]);
            if ($updated && isset($results[$site->domain])) {
                app(RankAlertService::class)->record($check, $site, $results[$site->domain]);
            }
        });

        return true;
    }

    /**
     * Count a failed attempt to read a check's result. Returns true once the check has given up.
     */
    private function recordResultFailure(object $check, Throwable $exception): bool
    {
        $attempts = (int) $check->attempts + 1;
        DB::table('ranking_checks')->where('id', $check->id)->update([
            'status' => $attempts >= 3 ? 'failed' : 'submitted',
            'attempts' => $attempts,
            'error_message' => mb_substr($exception->getMessage(), 0, 1000),
            'updated_at' => now(),
        ]);

        return $attempts >= 3;
    }
}
