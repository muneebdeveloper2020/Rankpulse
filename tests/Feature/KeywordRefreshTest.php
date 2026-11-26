<?php

namespace Tests\Feature;

use App\Services\Serp\SerpProvider;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KeywordRefreshTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('rankpulse.provider', 'serper');
        config()->set('rankpulse.serper_api_key', 'test-serper-key');
    }

    /** @return array{0: int, 1: int} */
    private function setupWorkspace(): array
    {
        $this->post('/register', [
            'name' => 'Owner', 'email' => 'owner@example.com', 'organization' => 'Agency',
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123',
        ])->assertRedirect('/dashboard');
        $this->post('/sites', ['name' => 'Client', 'domain' => 'client.com'])->assertRedirect('/projects/1');
        $siteId = DB::table('sites')->value('id');
        $this->post('/keywords', [
            'site_id' => $siteId, 'terms' => 'running shoes', 'country_code' => 'US',
            'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1,
        ])->assertRedirect('/keywords');

        return [$siteId, DB::table('tracked_keywords')->value('id')];
    }

    /**
     * One Serper page of twenty results with the tracked site at the given position.
     *
     * @return array<string, mixed>
     */
    private function serpWithSiteAt(int $position): array
    {
        $organic = collect(range(1, 20))->map(fn (int $index) => [
            'title' => "Result {$index}", 'snippet' => "Snippet {$index}", 'position' => $index,
            'link' => $index === $position ? 'https://www.client.com/shoes' : "https://other{$index}.example.org/page",
        ])->all();

        return ['searchParameters' => ['q' => 'running shoes'], 'organic' => $organic, 'credits' => 1];
    }

    public function test_keyword_list_offers_a_refresh_button_for_current_keywords_only(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        $this->get("/projects/{$siteId}/keywords")->assertOk()->assertSee("/projects/{$siteId}/keywords/{$keywordId}/refresh");

        $this->patch("/keywords/{$keywordId}/archive")->assertRedirect('/keywords');
        $this->get("/projects/{$siteId}/keywords?status=archived")->assertOk()
            ->assertSee('running shoes')->assertDontSee("/keywords/{$keywordId}/refresh");
        Http::fake();
        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertStatus(409)->assertJson(['state' => 'archived']);
        Http::assertNothingSent();
    }

    public function test_refresh_fetches_a_live_result_and_returns_the_updated_row(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        Http::fake(['google.serper.dev/*' => Http::response($this->serpWithSiteAt(4))]);

        $response = $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh", ['days' => 30])
            ->assertOk()->assertJson(['state' => 'completed', 'message' => '"running shoes" refreshed: now ranking #4.']);
        $this->assertStringContainsString('#4', $response->json('row'));
        $this->assertStringContainsString('client.com/shoes', $response->json('row'));
        $this->assertStringContainsString('1 of 1 checked combinations ranked', $response->json('metrics'));

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('X-API-KEY', 'test-serper-key') && $request['q'] === 'running shoes' && $request['gl'] === 'us');
        $check = DB::table('ranking_checks')->first();
        $this->assertSame('completed', $check->status);
        $this->assertNotNull($check->serp_evidence);
        $result = DB::table('ranking_results')->where('kind', 'site')->first();
        $this->assertSame(4, $result->position);
        $this->assertSame('https://www.client.com/shoes', $result->ranking_url);
        $this->assertSame(1, DB::table('provider_daily_budgets')->value('reserved_tasks'));
        $this->assertTrue(DB::table('audit_events')->where('event', 'keyword.refreshed')->exists());
        $this->get("/projects/{$siteId}/keywords")->assertOk()->assertSee('#4')->assertSee('client.com/shoes');
    }

    public function test_refreshing_again_the_same_day_replaces_the_stored_result_with_a_new_live_one(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        Http::fake(['google.serper.dev/*' => Http::sequence()->push($this->serpWithSiteAt(9))->push($this->serpWithSiteAt(2))]);

        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertOk();
        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertOk()
            ->assertJson(['message' => '"running shoes" refreshed: now ranking #2.']);

        Http::assertSentCount(2);
        $this->assertSame(1, DB::table('ranking_checks')->count());
        $this->assertSame(1, DB::table('ranking_results')->count());
        $this->assertSame(2, DB::table('ranking_results')->value('position'));
        $this->assertEqualsWithDelta(0.002, (float) DB::table('ranking_checks')->value('cost_usd'), 0.00001);
        $this->assertSame(2, DB::table('provider_daily_budgets')->value('reserved_tasks'));
    }

    public function test_site_outside_the_checked_depth_is_reported_as_not_found(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        Http::fake(['google.serper.dev/*' => Http::response($this->serpWithSiteAt(0))]);

        $response = $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertOk()
            ->assertJson(['state' => 'completed', 'message' => '"running shoes" refreshed: not found in the top 20.']);
        $this->assertStringContainsString('Outside top 20', $response->json('row'));
        $this->assertNull(DB::table('ranking_results')->value('position'));
    }

    public function test_provider_rejection_reports_a_clear_error_and_keeps_the_earlier_result(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        Http::fake(['google.serper.dev/*' => Http::sequence()
            ->push($this->serpWithSiteAt(5))
            ->push(['message' => 'Too many requests', 'statusCode' => 429], 429),
        ]);
        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertOk();

        $response = $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertStatus(502)
            ->assertJson(['state' => 'rejected', 'message' => 'Serper is rate limiting requests right now. Wait a minute and refresh again.']);
        $this->assertStringContainsString('#5', $response->json('row'));
        $this->assertSame('completed', DB::table('ranking_checks')->value('status'));
        $this->assertSame(5, DB::table('ranking_results')->value('position'));
        $this->assertSame(1, DB::table('provider_daily_budgets')->value('reserved_tasks'));
    }

    public function test_first_refresh_rejection_is_recorded_as_failed_without_a_rank(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        Http::fake(['google.serper.dev/*' => Http::response(['message' => 'Not enough credits', 'statusCode' => 400], 400)]);

        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertStatus(502)
            ->assertJson(['state' => 'rejected'])->assertJsonPath('message', fn (string $message) => str_contains($message, 'Not enough credits'));
        $check = DB::table('ranking_checks')->first();
        $this->assertSame('failed', $check->status);
        $this->assertStringContainsString('Not enough credits', $check->error_message);
        $this->assertSame(0, DB::table('ranking_results')->count());
        $this->assertSame(0, DB::table('provider_daily_budgets')->value('reserved_tasks'));
    }

    public function test_timeout_is_reported_without_claiming_a_result(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertStatus(504)->assertJson(['state' => 'unknown']);
        $this->assertSame('submission_unknown', DB::table('ranking_checks')->value('status'));
        $this->assertSame(0, DB::table('ranking_results')->count());
    }

    public function test_no_request_is_sent_when_unconfigured_over_budget_or_already_refreshing(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        Http::fake();

        config()->set('rankpulse.serper_api_key', null);
        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertStatus(409)->assertJson(['state' => 'unconfigured']);
        config()->set('rankpulse.serper_api_key', 'test-serper-key');

        $lock = Cache::lock('rankpulse:refresh-keyword:'.$keywordId, 120);
        $this->assertTrue($lock->get());
        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertStatus(409)->assertJson(['state' => 'busy']);
        $lock->release();

        config()->set('rankpulse.daily_task_budget', 0);
        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertStatus(429)->assertJson(['state' => 'budget']);

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('ranking_checks')->count());
    }

    public function test_pending_provider_task_is_collected_later_without_a_second_submission(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        config()->set('rankpulse.provider', 'dataforseo');
        config()->set('rankpulse.dataforseo_login', 'test');
        config()->set('rankpulse.dataforseo_password', 'test');
        $fake = new class implements SerpProvider
        {
            public int $submissions = 0;

            public bool $ready = false;

            public function submit(array $request): array
            {
                $this->submissions++;

                return ['id' => 'task-1', 'cost' => 0.001, 'status' => 'Task Created'];
            }

            public function result(string $taskId): ?array
            {
                return $this->ready ? ['status_message' => 'Ok', 'result' => [['item_types' => ['organic'], 'items' => [
                    ['type' => 'organic', 'rank_group' => 7, 'domain' => 'client.com', 'url' => 'https://client.com/shoes'],
                ]]]] : null;
            }

            public function readyTasks(): array
            {
                return [];
            }
        };
        $this->app->instance(SerpProvider::class, $fake);

        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertStatus(202)->assertJson(['state' => 'pending']);
        $this->assertSame('submitted', DB::table('ranking_checks')->value('status'));

        $fake->ready = true;
        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertOk()
            ->assertJson(['state' => 'completed', 'message' => '"running shoes" refreshed: now ranking #7.']);
        $this->assertSame(1, $fake->submissions);
        $this->assertSame(1, DB::table('provider_daily_budgets')->value('reserved_tasks'));
    }

    public function test_other_workspaces_cannot_refresh_the_keyword(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        Http::fake();
        $this->post('/logout')->assertRedirect('/login');
        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertUnauthorized();

        $this->post('/register', [
            'name' => 'Other', 'email' => 'other@example.com', 'organization' => 'Other Agency',
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123',
        ])->assertRedirect('/dashboard');
        $this->postJson("/projects/{$siteId}/keywords/{$keywordId}/refresh")->assertNotFound();
        Http::assertNothingSent();
    }
}
