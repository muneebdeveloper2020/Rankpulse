<?php

namespace Tests\Feature;

use App\Services\Ai\AiProvider;
use App\Services\Serp\ProviderSubmissionRejected;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AiVisibilityFlowTest extends TestCase
{
    use DatabaseMigrations;

    private function prompt(string $platform = 'chat_gpt'): int
    {
        $this->post('/register', [
            'name' => 'Owner', 'email' => 'owner@example.com', 'organization' => 'Agency',
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123',
        ])->assertRedirect('/dashboard');
        $this->post('/sites', ['name' => 'Acme', 'domain' => 'acme.example'])->assertRedirect('/projects/1');
        $this->post('/ai-visibility', [
            'site_id' => DB::table('sites')->value('id'), 'prompt' => 'Which SEO tool should I choose?',
            'brand_name' => 'Acme', 'brand_aliases' => 'Acme Tools', 'platform' => $platform,
            'country_code' => 'US', 'language_code' => 'en', 'frequency_days' => 7,
        ])->assertRedirect();

        return DB::table('ai_prompts')->value('id');
    }

    public function test_prompt_collection_metrics_evidence_and_tenant_isolation(): void
    {
        $id = $this->prompt();
        config()->set('rankpulse.dataforseo_login', 'test');
        config()->set('rankpulse.dataforseo_password', 'test');
        $fake = new class implements AiProvider
        {
            public int $submitted = 0;

            public function submit(string $platform, array $request): array
            {
                $this->submitted++;
                if ($platform !== 'chat_gpt' || $request['location_code'] !== 2840) {
                    throw new RuntimeException('Wrong platform or location');
                }

                return ['id' => 'ai-task-1', 'cost' => 0.004, 'status' => 'Task Created'];
            }

            public function result(string $platform, string $taskId): ?array
            {
                return ['status_message' => 'Ok', 'result' => [[
                    'markdown' => 'Acme is a useful SEO tool. <script>alert(1)</script>',
                    'sources' => [['url' => 'https://acme.example/guide', 'domain' => 'acme.example', 'title' => 'Guide']],
                    'items' => [['type' => 'chat_gpt_text', 'markdown' => 'Acme is useful.']],
                ]]];
            }

            public function readyTasks(string $platform): array
            {
                return [];
            }
        };
        $this->app->instance(AiProvider::class, $fake);
        $this->artisan('rankpulse:collect-ai')->assertSuccessful();
        $this->artisan('rankpulse:collect-ai')->assertSuccessful();
        $this->assertSame(1, $fake->submitted);
        $check = DB::table('ai_checks')->first();
        $this->assertSame('completed', $check->status);
        $this->assertSame(1, $check->brand_mentioned);
        $this->assertSame(1, $check->site_cited);
        $this->assertSame(1, DB::table('ai_sources')->count());
        $this->get('/ai-visibility')->assertOk()->assertSee('100%')->assertSee('Which SEO tool');
        $this->get('/health')->assertOk()->assertSee('AI visibility jobs');
        $csv = $this->get('/exports/ai-visibility.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Acme', $csv);
        $this->assertStringContainsString('Brand mentioned', $csv);
        $this->get("/ai-visibility/{$id}")->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->get("/ai-visibility/{$id}/evidence/{$check->id}")->assertOk()->assertJsonPath('result.0.sources.0.domain', 'acme.example');
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/register', [
            'name' => 'Other', 'email' => 'other@example.com', 'organization' => 'Other',
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123',
        ])->assertRedirect('/dashboard');
        $this->get("/ai-visibility/{$id}")->assertNotFound();
        $this->get("/ai-visibility/{$id}/evidence/{$check->id}")->assertNotFound();
        $this->assertStringNotContainsString('Acme', $this->get('/exports/ai-visibility.csv')->assertOk()->streamedContent());
    }

    public function test_definite_rejection_releases_ai_budget_and_ambiguous_timeout_does_not_repost(): void
    {
        $this->prompt('gemini');
        config()->set('rankpulse.dataforseo_login', 'test');
        config()->set('rankpulse.dataforseo_password', 'test');
        $fake = new class implements AiProvider
        {
            public int $attempts = 0;

            public function submit(string $platform, array $request): array
            {
                $this->attempts++;
                if ($this->attempts === 1) {
                    throw new ProviderSubmissionRejected('Invalid location');
                }
                throw new RuntimeException('Network timeout after submission');
            }

            public function result(string $platform, string $taskId): ?array
            {
                return null;
            }

            public function readyTasks(string $platform): array
            {
                return [];
            }
        };
        $this->app->instance(AiProvider::class, $fake);
        $this->artisan('rankpulse:collect-ai')->assertSuccessful();
        $this->assertSame('failed', DB::table('ai_checks')->value('status'));
        $this->assertSame(0, DB::table('ai_daily_budgets')->value('reserved_tasks'));
        DB::table('ai_prompts')->update(['next_check_at' => now()->subMinute()]);
        $this->artisan('rankpulse:collect-ai')->assertSuccessful();
        $this->assertSame('submission_unknown', DB::table('ai_checks')->value('status'));
        $this->assertSame(1, DB::table('ai_daily_budgets')->value('reserved_tasks'));
        DB::table('ai_prompts')->update(['next_check_at' => now()->subMinute()]);
        $this->artisan('rankpulse:collect-ai')->assertSuccessful();
        $this->assertSame(2, $fake->attempts);
    }
}
