<?php

namespace Tests\Feature;

use App\Services\Serp\ProviderSubmissionRejected;
use App\Services\Serp\SerperProvider;
use App\Services\Serp\SerperService;
use App\Services\Serp\SerpProvider;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SerperProviderTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('rankpulse.provider', 'serper');
        config()->set('rankpulse.serper_api_key', 'test-serper-key');
    }

    /** @return array<int, array<string, mixed>> */
    private function organic(string $prefix, int $count): array
    {
        return collect(range(1, $count))->map(fn (int $index) => [
            'title' => "{$prefix} result {$index}", 'link' => "https://{$prefix}{$index}.example.org/page", 'snippet' => "Snippet {$prefix} {$index}", 'position' => $index,
        ])->all();
    }

    public function test_search_pages_are_merged_into_absolute_ranks_with_key_sent_only_in_header(): void
    {
        Http::fake(['google.serper.dev/*' => Http::sequence()
            ->push(['searchParameters' => ['q' => 'seo'], 'organic' => $this->organic('a', 8), 'peopleAlsoAsk' => [['question' => 'x']], 'credits' => 1])
            ->push(['searchParameters' => ['q' => 'seo', 'page' => 2], 'organic' => $this->organic('b', 10), 'credits' => 1])
            ->push(['searchParameters' => ['q' => 'seo', 'page' => 3], 'organic' => $this->organic('c', 10), 'credits' => 1]),
        ]);

        $provider = app(SerpProvider::class);
        $this->assertInstanceOf(SerperProvider::class, $provider);
        $task = $provider->submit(['keyword' => 'seo', 'location_code' => 2578, 'language_code' => 'no', 'device' => 'mobile', 'depth' => 20, 'tag' => 'rankpulse-check-1']);
        $this->assertSame(0.003, $task['cost']);

        $result = $provider->result($task['id'])['result'][0];
        $this->assertSame(['organic', 'people_also_ask'], $result['item_types']);
        $this->assertSame(range(1, 28), array_column($result['items'], 'rank_group'));
        $this->assertSame('b1.example.org', $result['items'][8]['domain']);
        $this->assertSame('b result 1', $result['items'][8]['title']);
        $this->assertSame('Snippet b 1', $result['items'][8]['description']);

        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => $request->url() === 'https://google.serper.dev/search'
            && $request->hasHeader('X-API-KEY', 'test-serper-key')
            && $request['q'] === 'seo' && $request['gl'] === 'no' && $request['hl'] === 'no' && $request['device'] === 'mobile'
            && ! str_contains($request->body(), 'test-serper-key'));
    }

    public function test_missing_key_makes_no_network_call(): void
    {
        config()->set('rankpulse.serper_api_key', null);
        Http::fake();
        try {
            app(SerperService::class)->search('seo', 'US', 'en');
            $this->fail('Expected a configuration error.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('credentials are not configured', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_provider_errors_are_rejections_and_timeouts_stay_unknown(): void
    {
        Http::fake(['google.serper.dev/*' => Http::response(['message' => 'Unauthorized.', 'statusCode' => 403], 403)]);
        try {
            app(SerperService::class)->search('seo', 'US', 'en');
            $this->fail('Expected a rejection.');
        } catch (ProviderSubmissionRejected $exception) {
            $this->assertStringContainsString('HTTP 403 Unauthorized.', $exception->getMessage());
        }

        Http::fake(fn () => throw new ConnectionException('timed out'));
        try {
            app(SerperService::class)->search('seo', 'US', 'en');
            $this->fail('Expected an unknown outcome.');
        } catch (ProviderSubmissionRejected) {
            $this->fail('A timeout must not be classified as a definite rejection.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('outcome of this search is unknown', $exception->getMessage());
        }
    }

    public function test_live_collection_endpoint_stores_real_positions_and_search_results(): void
    {
        $this->post('/register', ['name' => 'Owner', 'email' => 'owner@example.com', 'organization' => 'Agency', 'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123']);
        $this->post('/sites', ['name' => 'Client', 'domain' => 'a3.example.org']);
        $siteId = DB::table('sites')->value('id');
        $this->post('/keywords', ['site_id' => $siteId, 'terms' => 'seo', 'country_code' => 'US', 'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1]);
        $keywordId = DB::table('tracked_keywords')->value('id');
        $this->get('/dashboard')->assertOk()->assertSee('Checking 1 keyword against live Google results');

        Http::fake(['google.serper.dev/*' => Http::sequence()
            ->push(['searchParameters' => ['q' => 'seo'], 'organic' => $this->organic('a', 10), 'credits' => 1])
            ->push(['searchParameters' => ['q' => 'seo'], 'organic' => $this->organic('b', 10), 'credits' => 1]),
        ]);
        $this->postJson('/collection/run')->assertOk()->assertJson(['submitted' => 1, 'completed' => 1, 'failed' => 0, 'remaining' => 0]);

        $this->assertSame('completed', DB::table('ranking_checks')->value('status'));
        $this->assertSame(3, DB::table('ranking_results')->where('kind', 'site')->value('position'));
        $this->assertEqualsWithDelta(0.002, (float) DB::table('ranking_checks')->value('cost_usd'), 0.00001);
        $this->get("/keywords/{$keywordId}")->assertOk()->assertSee('a result 3')->assertSee('Snippet b 10')->assertSee('Your site');
        $this->get('/dashboard')->assertOk()->assertDontSee('against live Google results');

        $this->post('/logout');
        $this->postJson('/collection/run')->assertUnauthorized();
    }

    public function test_rejected_search_is_recorded_as_failed_without_a_rank(): void
    {
        $this->post('/register', ['name' => 'Owner', 'email' => 'owner@example.com', 'organization' => 'Agency', 'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123']);
        $this->post('/sites', ['name' => 'Client', 'domain' => 'client.com']);
        $this->post('/keywords', ['site_id' => DB::table('sites')->value('id'), 'terms' => 'seo', 'country_code' => 'US', 'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1]);
        Http::fake(['google.serper.dev/*' => Http::response(['message' => 'Not enough credits', 'statusCode' => 400], 400)]);

        $this->postJson('/collection/run')->assertOk()->assertJson(['submitted' => 0, 'completed' => 0, 'remaining' => 0]);
        $check = DB::table('ranking_checks')->first();
        $this->assertSame('failed', $check->status);
        $this->assertStringContainsString('Not enough credits', $check->error_message);
        $this->assertSame(0, DB::table('ranking_results')->count());
        $this->assertSame(0, DB::table('rank_alerts')->count());
    }
}
