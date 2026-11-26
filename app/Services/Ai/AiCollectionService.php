<?php

namespace App\Services\Ai;

use App\Services\Serp\ProviderSubmissionRejected;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class AiCollectionService
{
    public function __construct(private AiProvider $provider, private AiAnswerAnalyzer $analyzer) {}

    /** @return array{submitted: int, completed: int, failed: int} */
    public function run(): array
    {
        $this->reconcileUnknown();
        $submitted = $this->submitDue();
        [$completed, $failed] = $this->collectSubmitted();
        DB::table('ai_checks')->where('completed_at', '<', now()->subDays((int) config('rankpulse.evidence_retention_days')))
            ->whereNotNull('evidence')->update(['evidence' => null]);

        return compact('submitted', 'completed', 'failed');
    }

    private function hasCredentials(): bool
    {
        return filled(config('rankpulse.dataforseo_login')) && filled(config('rankpulse.dataforseo_password'));
    }

    private function reconcileUnknown(): void
    {
        if (! $this->hasCredentials() || ! DB::table('ai_checks')->where('status', 'submission_unknown')->exists()) {
            return;
        }
        foreach (['chat_gpt', 'gemini'] as $platform) {
            try {
                foreach ($this->provider->readyTasks($platform) as $task) {
                    if (! preg_match('/^rankpulse-ai-(\d+)$/', $task['tag'], $matches)) {
                        continue;
                    }
                    $check = DB::table('ai_checks')->where('id', (int) $matches[1])->where('status', 'submission_unknown')->first();
                    if (! $check || DB::table('ai_prompts')->where('id', $check->ai_prompt_id)->value('platform') !== $platform) {
                        continue;
                    }
                    DB::table('ai_checks')->where('id', $check->id)->where('status', 'submission_unknown')->update([
                        'status' => 'submitted', 'provider_task_id' => $task['id'],
                        'provider_status' => 'Reconciled from ready tasks',
                        'submitted_at' => now(), 'updated_at' => now(),
                    ]);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    private function submitDue(): int
    {
        if (! $this->hasCredentials()) {
            return 0;
        }
        $date = today()->toDateString();
        DB::table('ai_daily_budgets')->insertOrIgnore(['date' => $date, 'reserved_tasks' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $remaining = max(0, (int) config('rankpulse.ai_daily_task_budget') - (int) DB::table('ai_daily_budgets')->where('date', $date)->value('reserved_tasks'));
        $due = DB::table('ai_prompts')->where('active', true)->whereNull('archived_at')->where(function ($query): void {
            $query->whereNull('next_check_at')->orWhere('next_check_at', '<=', now());
        })->orderBy('next_check_at')->limit(min($remaining, (int) config('rankpulse.ai_batch_size')))->get();

        $submitted = 0;
        foreach ($due as $prompt) {
            $checkId = DB::transaction(function () use ($prompt, $date): ?int {
                $budget = DB::table('ai_daily_budgets')->where('date', $date)->lockForUpdate()->first();
                if ($budget->reserved_tasks >= (int) config('rankpulse.ai_daily_task_budget')) {
                    return null;
                }
                $fresh = DB::table('ai_prompts')->where('id', $prompt->id)->lockForUpdate()->first();
                if (! $fresh || ! $fresh->active || $fresh->archived_at || ($fresh->next_check_at && Carbon::parse($fresh->next_check_at)->isFuture())) {
                    return null;
                }
                $existing = DB::table('ai_checks')->where('ai_prompt_id', $fresh->id)->where('check_date', $date)->lockForUpdate()->first();
                if ($existing) {
                    if ($existing->status !== 'failed' || $existing->provider_task_id || $existing->attempts >= 3) {
                        $next = $existing->submitted_at ? Carbon::parse($existing->submitted_at)->addDays((int) $fresh->frequency_days) : now()->addDay();
                        DB::table('ai_prompts')->where('id', $fresh->id)->update(['next_check_at' => $next->isFuture() ? $next : now()->addDay(), 'updated_at' => now()]);

                        return null;
                    }
                    DB::table('ai_checks')->where('id', $existing->id)->update(['status' => 'submitting', 'attempts' => $existing->attempts + 1, 'error_message' => null, 'updated_at' => now()]);
                    $id = $existing->id;
                } else {
                    if (DB::table('ai_checks')->where('ai_prompt_id', $fresh->id)->whereIn('status', ['submitting', 'submitted', 'submission_unknown'])->exists()) {
                        DB::table('ai_prompts')->where('id', $fresh->id)->update(['next_check_at' => now()->addHour(), 'updated_at' => now()]);

                        return null;
                    }
                    $id = DB::table('ai_checks')->insertGetId([
                        'ai_prompt_id' => $fresh->id, 'check_date' => $date, 'status' => 'submitting',
                        'attempts' => 1, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                DB::table('ai_daily_budgets')->where('date', $date)->increment('reserved_tasks');

                return $id;
            });
            if ($checkId === null) {
                continue;
            }
            try {
                $task = $this->provider->submit($prompt->platform, [
                    'keyword' => $prompt->prompt, 'location_code' => (int) $prompt->location_code,
                    'language_code' => $prompt->language_code, 'priority' => 1,
                    'tag' => 'rankpulse-ai-'.$checkId,
                ]);
                DB::transaction(function () use ($checkId, $prompt, $task): void {
                    DB::table('ai_checks')->where('id', $checkId)->update([
                        'status' => 'submitted', 'provider_task_id' => $task['id'],
                        'provider_status' => $task['status'], 'cost_usd' => $task['cost'],
                        'submitted_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('ai_prompts')->where('id', $prompt->id)->update(['next_check_at' => now()->addDays((int) $prompt->frequency_days), 'updated_at' => now()]);
                });
                $submitted++;
            } catch (ProviderSubmissionRejected $exception) {
                DB::transaction(function () use ($checkId, $prompt, $date, $exception): void {
                    DB::table('ai_checks')->where('id', $checkId)->update(['status' => 'failed', 'error_message' => mb_substr($exception->getMessage(), 0, 1000), 'updated_at' => now()]);
                    DB::table('ai_daily_budgets')->where('date', $date)->decrement('reserved_tasks');
                    $attempts = (int) DB::table('ai_checks')->where('id', $checkId)->value('attempts');
                    DB::table('ai_prompts')->where('id', $prompt->id)->update(['next_check_at' => $attempts >= 3 ? now()->addDay() : now()->addHour(), 'updated_at' => now()]);
                });
            } catch (Throwable $exception) {
                DB::table('ai_checks')->where('id', $checkId)->update(['status' => 'submission_unknown', 'error_message' => mb_substr($exception->getMessage(), 0, 1000), 'updated_at' => now()]);
                DB::table('ai_prompts')->where('id', $prompt->id)->update(['next_check_at' => now()->addDays((int) $prompt->frequency_days), 'updated_at' => now()]);
            }
        }

        return $submitted;
    }

    /** @return array{int, int} */
    private function collectSubmitted(): array
    {
        $completed = 0;
        $failed = 0;
        $checks = DB::table('ai_checks')->join('ai_prompts', 'ai_prompts.id', '=', 'ai_checks.ai_prompt_id')
            ->where('ai_checks.status', 'submitted')->select('ai_checks.*', 'ai_prompts.platform')
            ->orderBy('ai_checks.submitted_at')->limit((int) config('rankpulse.ai_batch_size'))->get();
        foreach ($checks as $check) {
            try {
                $task = $this->provider->result($check->platform, $check->provider_task_id);
                if ($task === null) {
                    continue;
                }
                $prompt = DB::table('ai_prompts')->where('id', $check->ai_prompt_id)->first();
                $site = DB::table('sites')->where('id', $prompt->site_id)->first();
                $result = $task['result'][0] ?? null;
                if (! is_array($result)) {
                    throw new \UnexpectedValueException('AI provider returned no structured result.');
                }
                $analysis = $this->analyzer->analyze($result, $prompt->brand_name, json_decode($prompt->brand_aliases ?? '[]', true) ?: [], $site->domain);
                $saved = DB::transaction(function () use ($check, $task, $analysis): bool {
                    $fresh = DB::table('ai_checks')->where('id', $check->id)->lockForUpdate()->first();
                    if ($fresh->status !== 'submitted') {
                        return false;
                    }
                    foreach ($analysis['sources'] as $source) {
                        DB::table('ai_sources')->insert([
                            'ai_check_id' => $check->id, 'domain' => $source['domain'], 'url' => $source['url'],
                            'title' => $source['title'], 'is_own_domain' => $source['is_own_domain'],
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                    DB::table('ai_checks')->where('id', $check->id)->update([
                        'status' => 'completed', 'brand_mentioned' => $analysis['mentioned'], 'site_cited' => $analysis['cited'],
                        'citation_count' => $analysis['citation_count'], 'source_count' => $analysis['source_count'],
                        'answer_text' => $analysis['answer'], 'evidence' => json_encode($task, JSON_THROW_ON_ERROR),
                        'cost_usd' => $fresh->cost_usd ?: ($task['cost'] ?? 0),
                        'provider_status' => $task['status_message'] ?? 'Ok', 'completed_at' => now(), 'updated_at' => now(),
                    ]);

                    return true;
                });
                if ($saved) {
                    $completed++;
                }
            } catch (Throwable $exception) {
                $attempts = (int) $check->attempts + 1;
                DB::table('ai_checks')->where('id', $check->id)->where('status', 'submitted')->update([
                    'status' => $attempts >= 3 ? 'failed' : 'submitted', 'attempts' => $attempts,
                    'error_message' => mb_substr($exception->getMessage(), 0, 1000), 'updated_at' => now(),
                ]);
                if ($attempts >= 3) {
                    $failed++;
                }
            }
        }

        return [$completed, $failed];
    }
}
