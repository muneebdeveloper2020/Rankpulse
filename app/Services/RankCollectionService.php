<?php

namespace App\Services;

use App\Services\Serp\ProviderConfig;
use App\Services\Serp\ProviderSubmissionRejected;
use App\Services\Serp\SerpProvider;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class RankCollectionService
{
    public function __construct(private SerpProvider $provider, private RankExtractor $extractor) {}

    /** @return array{submitted: int, completed: int, failed: int} */
    public function run(): array
    {
        $this->reconcileUnknown();
        $submitted = $this->submitDue();
        [$completed, $failed] = $this->collectSubmitted();
        DB::table('ranking_checks')->where('completed_at', '<', now()->subDays((int) config('rankpulse.evidence_retention_days')))->whereNotNull('serp_evidence')->update(['serp_evidence' => null]);

        return compact('submitted', 'completed', 'failed');
    }

    /**
     * Number of this workspace's keywords the next collection run would submit, or zero when today's task cap is used up.
     */
    public function dueCount(int $organizationId): int
    {
        if (! ProviderConfig::configured()) {
            return 0;
        }
        $reserved = (int) DB::table('provider_daily_budgets')->where('date', today()->toDateString())->value('reserved_tasks');
        if ($reserved >= (int) config('rankpulse.daily_task_budget')) {
            return 0;
        }

        return DB::table('tracked_keywords')->join('sites', 'sites.id', '=', 'tracked_keywords.site_id')
            ->where('sites.organization_id', $organizationId)->where('tracked_keywords.active', true)->whereNull('tracked_keywords.archived_at')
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

    private function submitDue(): int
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

        $due = DB::table('tracked_keywords')->where('active', true)->whereNull('archived_at')->where(function ($query): void {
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
                $task = $this->provider->submit([
                    'keyword' => $keyword->term,
                    'location_code' => (int) $keyword->location_code,
                    'language_code' => $keyword->language_code,
                    'device' => $keyword->device,
                    'depth' => (int) config('rankpulse.depth'),
                    'priority' => 1,
                    'tag' => 'rankpulse-check-'.$checkId,
                ]);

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
    private function collectSubmitted(): array
    {
        $completed = 0;
        $failed = 0;
        $checks = DB::table('ranking_checks')->where('status', 'submitted')->orderBy('submitted_at')->limit((int) config('rankpulse.batch_size'))->get();

        foreach ($checks as $check) {
            try {
                $task = $this->provider->result($check->provider_task_id);
                if ($task === null) {
                    continue;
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
                    DB::table('ranking_checks')->where('id', $check->id)->where('status', 'submitted')->update([
                        'status' => 'completed',
                        'provider_status' => $task['status_message'] ?? 'Ok',
                        'serp_evidence' => json_encode($task, JSON_THROW_ON_ERROR),
                        'serp_features' => json_encode($features, JSON_THROW_ON_ERROR),
                        'completed_at' => now(),
                        'updated_at' => now(),
                    ]);
                });
                $completed++;
            } catch (Throwable $exception) {
                $attempts = (int) $check->attempts + 1;
                DB::table('ranking_checks')->where('id', $check->id)->update([
                    'status' => $attempts >= 3 ? 'failed' : 'submitted',
                    'attempts' => $attempts,
                    'error_message' => mb_substr($exception->getMessage(), 0, 1000),
                    'updated_at' => now(),
                ]);
                if ($attempts >= 3) {
                    $failed++;
                }
            }
        }

        return [$completed, $failed];
    }
}
