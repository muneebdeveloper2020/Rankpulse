<?php

namespace Tests\Feature;

use App\Services\Serp\SerpProvider;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RankPulseFlowTest extends TestCase
{
    use DatabaseMigrations;

    private function register(string $email, string $organization): void
    {
        $this->post('/register', ['name' => 'Test Owner', 'email' => $email, 'organization' => $organization, 'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123'])->assertRedirect('/dashboard');
    }

    public function test_public_registration_can_be_disabled_before_launch(): void
    {
        config()->set('rankpulse.registration_enabled', false);
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'Visitor', 'email' => 'visitor@example.com'])->assertNotFound();
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_owner_can_be_provisioned_privately_without_public_registration(): void
    {
        config()->set('rankpulse.registration_enabled', false);
        $this->artisan('rankpulse:create-owner')
            ->expectsQuestion('Owner name', 'Pilot Owner')
            ->expectsQuestion('Owner email', 'pilot@example.com')
            ->expectsQuestion('Workspace name', 'Pilot Agency')
            ->expectsQuestion('Password (minimum 12 characters)', 'private-password-123')
            ->expectsQuestion('Confirm password', 'private-password-123')
            ->assertSuccessful();

        $user = DB::table('users')->where('email', 'pilot@example.com')->first();
        $this->assertTrue(Hash::check('private-password-123', $user->password));
        $this->assertSame('Pilot Agency', DB::table('organizations')->value('name'));
        $this->get('/register')->assertNotFound();
    }

    public function test_account_site_keyword_and_tenant_isolation(): void
    {
        $this->register('a@example.com', 'Agency A');
        $this->post('/sites', ['name' => 'Client A', 'domain' => 'https://www.client-a.com/path'])->assertRedirect('/projects/1');
        $siteA = DB::table('sites')->first();
        $this->assertSame('client-a.com', $siteA->domain);
        $this->post('/keywords', ['site_id' => $siteA->id, 'terms' => "running shoes\nrunning shoes", 'country_code' => 'NO', 'language_code' => 'no', 'device' => 'mobile', 'frequency_days' => 1])->assertRedirect('/keywords');
        $this->assertSame(1, DB::table('tracked_keywords')->count());
        $this->get('/dashboard')->assertOk()->assertSee('running shoes');
        $this->post('/logout')->assertRedirect('/login');

        $this->register('b@example.com', 'Agency B');
        $this->get('/sites')->assertOk()->assertDontSee('Client A');
        $this->get('/keywords/1')->assertNotFound();
        $this->post('/keywords', ['site_id' => $siteA->id, 'terms' => 'hacked', 'country_code' => 'US', 'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1])->assertNotFound();
        $this->get('/reports/pdf?site='.$siteA->id)->assertNotFound();
        $this->post('/reports/schedules', ['site_id' => $siteA->id, 'recipient_email' => 'outsider@example.com', 'frequency' => 'weekly'])->assertNotFound();

        $this->post('/sites', ['name' => 'Client B', 'domain' => 'client-b.com']);
        $siteB = DB::table('sites')->where('domain', 'client-b.com')->first();
        $this->post('/keywords', ['site_id' => $siteB->id, 'terms' => 'shoes', 'country_code' => 'US', 'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1]);
        $keywordA = DB::table('tracked_keywords')->where('site_id', $siteA->id)->value('id');
        $keywordB = DB::table('tracked_keywords')->where('site_id', $siteB->id)->value('id');
        DB::table('ranking_checks')->insert([
            ['tracked_keyword_id' => $keywordA, 'check_date' => today(), 'status' => 'completed', 'depth' => 20, 'cost_usd' => 9.99, 'created_at' => now(), 'updated_at' => now()],
            ['tracked_keyword_id' => $keywordB, 'check_date' => today(), 'status' => 'completed', 'depth' => 20, 'cost_usd' => 1.25, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->get('/health')->assertOk()->assertSee('$1.2500')->assertDontSee('$9.9900');
    }

    public function test_provider_collection_is_idempotent_and_extracts_same_serp_competitor(): void
    {
        $this->register('a@example.com', 'Agency A');
        $this->post('/sites', ['name' => 'Client A', 'domain' => 'client-a.com']);
        $siteId = DB::table('sites')->value('id');
        $this->post("/sites/{$siteId}/competitors", ['domain' => 'rival.com']);
        $this->post('/keywords', ['site_id' => $siteId, 'terms' => 'running shoes', 'country_code' => 'US', 'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1]);
        config()->set('rankpulse.dataforseo_login', 'test');
        config()->set('rankpulse.dataforseo_password', 'test');
        $fake = new class implements SerpProvider
        {
            public int $submitted = 0;

            public function submit(array $request): array
            {
                $this->submitted++;

                return ['id' => 'test-task-1', 'cost' => 0.001, 'status' => 'Task Created'];
            }

            public function result(string $taskId): ?array
            {
                return ['status_code' => 20000, 'status_message' => 'Ok', 'result' => [['item_types' => ['organic', 'featured_snippet', 'ai_overview'], 'items' => [
                    ['type' => 'organic', 'rank_group' => 1, 'domain' => 'rival.com', 'url' => 'https://rival.com/a'],
                    ['type' => 'organic', 'rank_group' => 2, 'domain' => 'www.client-a.com', 'url' => 'https://client-a.com/b'],
                ]]]];
            }

            public function readyTasks(): array
            {
                return [];
            }
        };
        $this->app->instance(SerpProvider::class, $fake);
        $this->artisan('rankpulse:collect')->assertSuccessful();
        $this->artisan('rankpulse:collect')->assertSuccessful();
        $this->assertSame(1, $fake->submitted);
        $this->assertSame(1, DB::table('ranking_checks')->count());
        $this->assertSame(2, DB::table('ranking_results')->where('domain', 'client-a.com')->value('position'));
        $this->assertSame(1, DB::table('ranking_results')->where('domain', 'rival.com')->value('position'));
        $this->assertSame(['featured_snippet', 'ai_overview'], json_decode(DB::table('ranking_checks')->value('serp_features'), true));
        $keywordId = DB::table('tracked_keywords')->value('id');
        $checkId = DB::table('ranking_checks')->value('id');
        $this->get("/keywords/{$keywordId}")->assertOk()->assertSee('Featured Snippet')->assertSee('Download JSON');
        $this->get("/keywords/{$keywordId}/evidence/{$checkId}")->assertOk()->assertJsonPath('result.0.item_types.1', 'featured_snippet');
        $this->get('/dashboard')->assertOk()->assertSee('100%');
        $this->post('/logout')->assertRedirect('/login');
        $this->register('b@example.com', 'Agency B');
        $this->get("/keywords/{$keywordId}/evidence/{$checkId}")->assertNotFound();
    }

    public function test_csv_import_pdf_and_scheduled_delivery(): void
    {
        $this->register('reports@example.com', 'Reports Agency');
        $this->post('/sites', ['name' => 'Client', 'domain' => 'client.com']);
        $siteId = DB::table('sites')->value('id');
        $this->post('/keywords/import', ['site_id' => $siteId, 'country_code' => 'SE', 'language_code' => 'sv', 'device' => 'mobile', 'frequency_days' => 7, 'file' => UploadedFile::fake()->createWithContent('keywords.csv', "keyword\nalpha query\nbeta query\n")])->assertRedirect('/keywords');
        $this->assertSame(2, DB::table('tracked_keywords')->count());
        $this->get('/reports/pdf?site='.$siteId.'&days=7')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post('/reports/schedules', ['site_id' => $siteId, 'recipient_email' => 'client@example.com', 'frequency' => 'weekly'])->assertRedirect('/reports');
        DB::table('report_schedules')->update(['next_send_at' => now()->subMinute()]);
        Mail::fake();
        $this->artisan('rankpulse:send-reports')->assertSuccessful();
        $this->assertSame('sent', DB::table('report_deliveries')->value('status'));
        $this->get('/reports')->assertOk()->assertSee('client@example.com');

        DB::table('report_schedules')->update(['next_send_at' => now()->subMinute()]);
        Mail::shouldReceive('raw')->once()->andThrow(new \RuntimeException('SMTP unavailable'));
        $this->artisan('rankpulse:send-reports')->assertSuccessful();
        $this->assertSame('failed', DB::table('report_deliveries')->orderByDesc('id')->value('status'));
        $this->assertTrue(Carbon::parse(DB::table('report_schedules')->value('next_send_at'))->isFuture());

    }
}
