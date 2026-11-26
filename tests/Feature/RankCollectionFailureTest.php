<?php

namespace Tests\Feature;

use App\Services\Serp\ProviderSubmissionRejected;
use App\Services\Serp\SerpProvider;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class RankCollectionFailureTest extends TestCase
{
    use DatabaseMigrations;

    private function createKeyword(): void
    {
        $this->post('/register', [
            'name' => 'Owner', 'email' => 'owner@example.com', 'organization' => 'Test Org',
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123',
        ])->assertRedirect('/dashboard');
        $this->post('/sites', ['name' => 'Example', 'domain' => 'example.com'])->assertRedirect('/projects/1');
        $this->post('/keywords', [
            'site_id' => DB::table('sites')->value('id'), 'terms' => 'seo software',
            'country_code' => 'US', 'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1,
        ])->assertRedirect('/keywords');
        config()->set('rankpulse.dataforseo_login', 'test');
        config()->set('rankpulse.dataforseo_password', 'test');
    }

    public function test_explicit_rejection_releases_budget_and_retries_same_check(): void
    {
        $this->createKeyword();
        $fake = new class implements SerpProvider
        {
            public int $submissions = 0;

            public function submit(array $request): array
            {
                $this->submissions++;
                if ($this->submissions === 1) {
                    throw new ProviderSubmissionRejected('Invalid provider request');
                }

                return ['id' => 'accepted-id', 'cost' => 0.001, 'status' => 'Task Created'];
            }

            public function result(string $taskId): ?array
            {
                return null;
            }

            public function readyTasks(): array
            {
                return [];
            }
        };
        $this->app->instance(SerpProvider::class, $fake);

        $this->artisan('rankpulse:collect')->assertSuccessful();
        $this->assertSame('failed', DB::table('ranking_checks')->value('status'));
        $this->assertSame(0, DB::table('provider_daily_budgets')->value('reserved_tasks'));
        $this->assertSame(1, DB::table('ranking_checks')->count());

        DB::table('tracked_keywords')->update(['next_check_at' => now()->subMinute()]);
        $this->artisan('rankpulse:collect')->assertSuccessful();
        $this->assertSame(2, $fake->submissions);
        $this->assertSame('submitted', DB::table('ranking_checks')->value('status'));
        $this->assertSame(2, DB::table('ranking_checks')->value('attempts'));
        $this->assertSame(1, DB::table('ranking_checks')->count());
        $this->assertSame(1, DB::table('provider_daily_budgets')->value('reserved_tasks'));
    }

    public function test_ambiguous_timeout_is_not_reposted(): void
    {
        $this->createKeyword();
        $fake = new class implements SerpProvider
        {
            public int $submissions = 0;

            public function submit(array $request): array
            {
                $this->submissions++;
                throw new RuntimeException('Connection timed out after sending');
            }

            public function result(string $taskId): ?array
            {
                return null;
            }

            public function readyTasks(): array
            {
                return [];
            }
        };
        $this->app->instance(SerpProvider::class, $fake);

        $this->artisan('rankpulse:collect')->assertSuccessful();
        $this->assertSame('submission_unknown', DB::table('ranking_checks')->value('status'));
        DB::table('tracked_keywords')->update(['next_check_at' => now()->subMinute()]);
        $this->artisan('rankpulse:collect')->assertSuccessful();
        $this->assertSame(1, $fake->submissions);
        $this->assertSame(1, DB::table('provider_daily_budgets')->value('reserved_tasks'));
    }

    public function test_malformed_result_cannot_be_recorded_as_outside_depth(): void
    {
        $this->createKeyword();
        $fake = new class implements SerpProvider
        {
            public function submit(array $request): array
            {
                return ['id' => 'bad-result', 'cost' => 0.001, 'status' => 'Task Created'];
            }

            public function result(string $taskId): ?array
            {
                return ['status_code' => 20000, 'result' => [['item_types' => ['organic']]]];
            }

            public function readyTasks(): array
            {
                return [];
            }
        };
        $this->app->instance(SerpProvider::class, $fake);

        $this->artisan('rankpulse:collect')->assertSuccessful();
        $this->assertSame('submitted', DB::table('ranking_checks')->value('status'));
        $this->assertSame(0, DB::table('ranking_results')->count());
        $this->artisan('rankpulse:collect')->assertSuccessful();
        $this->assertSame('failed', DB::table('ranking_checks')->value('status'));
        $this->assertSame(0, DB::table('ranking_results')->count());
    }

    public function test_existing_daily_check_is_not_resubmitted_after_resume(): void
    {
        $this->createKeyword();
        $keywordId = DB::table('tracked_keywords')->value('id');
        DB::table('ranking_checks')->insert([
            'tracked_keyword_id' => $keywordId, 'check_date' => today()->toDateString(),
            'status' => 'completed', 'depth' => 20, 'attempts' => 1,
            'submitted_at' => now()->subHour(), 'completed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tracked_keywords')->where('id', $keywordId)->update(['next_check_at' => now()->subMinute()]);
        $fake = new class implements SerpProvider
        {
            public int $submissions = 0;

            public function submit(array $request): array
            {
                $this->submissions++;

                return ['id' => 'unexpected'];
            }

            public function result(string $taskId): ?array
            {
                return null;
            }

            public function readyTasks(): array
            {
                return [];
            }
        };
        $this->app->instance(SerpProvider::class, $fake);

        $this->artisan('rankpulse:collect')->assertSuccessful();
        $this->assertSame(0, $fake->submissions);
        $this->assertTrue(Carbon::parse(DB::table('tracked_keywords')->value('next_check_at'))->isFuture());
    }
}
