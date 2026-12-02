<?php

namespace Tests\Feature;

use App\Models\User;
use App\Mail\RankAlertDigest;
use App\Services\RankAlertService;
use App\Services\RankCollectionService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RankAlertsTest extends TestCase
{
    use DatabaseMigrations;

    private int $siteId;
    private int $keywordId;

    protected function setUp(): void
    {
        parent::setUp();
        $orgId = DB::table('organizations')->insertGetId(['name' => 'Agency', 'created_at' => now(), 'updated_at' => now()]);
        $this->siteId = DB::table('sites')->insertGetId(['organization_id' => $orgId, 'name' => 'Client', 'domain' => 'client.com', 'created_at' => now(), 'updated_at' => now()]);
        $this->keywordId = DB::table('tracked_keywords')->insertGetId([
            'site_id' => $this->siteId, 'term' => 'client seo', 'normalized_term' => 'client seo',
            'normalized_term_hash' => hash('sha256', 'client seo'), 'location_code' => 2840,
            'country_code' => 'US', 'language_code' => 'en', 'device' => 'desktop',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function check(string $date, string $status, ?int $position, ?string $url): object
    {
        $id = DB::table('ranking_checks')->insertGetId([
            'tracked_keyword_id' => $this->keywordId, 'check_date' => $date,
            'status' => $status, 'completed_at' => $status === 'completed' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($status === 'completed') {
            DB::table('ranking_results')->insert([
                'ranking_check_id' => $id, 'domain' => 'client.com', 'kind' => 'site',
                'position' => $position, 'ranking_url' => $url, 'status' => $position ? 'ranked' : 'not_found',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return DB::table('ranking_checks')->where('id', $id)->first();
    }

    public function test_only_completed_previous_checks_trigger_distinct_idempotent_alerts(): void
    {
        $this->check('2026-11-25', 'failed', 1, 'https://client.com/failed');
        $this->check('2026-11-26', 'completed', 8, 'https://client.com/old');
        $current = $this->check('2026-11-27', 'completed', 22, 'https://client.com/new');
        $site = DB::table('sites')->where('id', $this->siteId)->first();
        $result = ['position' => 22, 'ranking_url' => 'https://client.com/new'];
        app(RankAlertService::class)->record($current, $site, $result);
        app(RankAlertService::class)->record($current, $site, $result);

        $this->assertEqualsCanonicalizing(['rank_drop', 'left_top_10', 'left_top_20', 'url_changed'],
            DB::table('rank_alerts')->pluck('type')->all());
        $this->assertSame(8, (int) DB::table('rank_alerts')->where('type', 'rank_drop')->value('previous_position'));
    }

    public function test_threshold_and_disabled_project_are_respected(): void
    {
        $this->check('2026-11-26', 'completed', 11, 'https://client.com/');
        $current = $this->check('2026-11-27', 'completed', 14, 'https://client.com/');
        DB::table('sites')->where('id', $this->siteId)->update(['rank_drop_threshold' => 4]);
        $site = DB::table('sites')->where('id', $this->siteId)->first();
        app(RankAlertService::class)->record($current, $site, ['position' => 14, 'ranking_url' => 'https://client.com/']);
        $this->assertSame(0, DB::table('rank_alerts')->count());

        DB::table('sites')->where('id', $this->siteId)->update(['rank_alerts_enabled' => false]);
        $site = DB::table('sites')->where('id', $this->siteId)->first();
        app(RankAlertService::class)->record($current, $site, ['position' => null, 'ranking_url' => null]);
        $this->assertSame(0, DB::table('rank_alerts')->count());
    }

    public function test_daily_digest_sends_once_for_multiple_alerts(): void
    {
        $user = User::factory()->create();
        $orgId = DB::table('sites')->where('id', $this->siteId)->value('organization_id');
        DB::table('memberships')->insert(['organization_id' => $orgId, 'user_id' => $user->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        $this->check('2026-11-26', 'completed', 8, 'https://client.com/old');
        $current = $this->check('2026-11-27', 'completed', 22, 'https://client.com/new');
        app(RankAlertService::class)->record($current, DB::table('sites')->where('id', $this->siteId)->first(), ['position' => 22, 'ranking_url' => 'https://client.com/new']);
        Mail::fake();

        $this->artisan('rankpulse:send-rank-alerts')->assertExitCode(0);
        $this->artisan('rankpulse:send-rank-alerts')->assertExitCode(0);
        Mail::assertSentCount(1);
        Mail::assertSent(RankAlertDigest::class, fn (RankAlertDigest $mail) => $mail->hasTo($user->email)
            && $mail->alerts->count() === 4 && str_contains($mail->render(), 'Ranking URL changed'));
        $this->assertSame(1, DB::table('rank_alert_email_deliveries')->where('status', 'sent')->count());
    }

    public function test_project_page_shows_alerts_and_saves_project_settings(): void
    {
        $user = User::factory()->create();
        $orgId = DB::table('sites')->where('id', $this->siteId)->value('organization_id');
        DB::table('memberships')->insert(['organization_id' => $orgId, 'user_id' => $user->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($user)->get(route('projects.show', $this->siteId))
            ->assertOk()->assertSee('Rank alerts')->assertSee('Save alert settings');

        $this->patch(route('projects.alert-settings.update', $this->siteId), [
            'rank_alerts_enabled' => 0, 'rank_drop_threshold' => 5,
        ])->assertRedirect(route('projects.show', $this->siteId));
        $this->assertSame(0, (int) DB::table('sites')->where('id', $this->siteId)->value('rank_alerts_enabled'));
        $this->assertSame(5, (int) DB::table('sites')->where('id', $this->siteId)->value('rank_drop_threshold'));
    }

    public function test_completed_provider_collection_records_alerts_without_real_api_calls(): void
    {
        config()->set('rankpulse.provider', 'serper');
        config()->set('rankpulse.serper_api_key', 'test-key');
        $this->check(today()->subDay()->toDateString(), 'completed', 8, 'https://client.com/page');
        $firstPage = collect(range(1, 10))->map(fn ($n) => ['title' => "Other {$n}", 'link' => "https://other{$n}.com/"])->all();
        $secondPage = collect(range(11, 20))->map(fn ($n) => ['title' => "Result {$n}", 'link' => $n === 12 ? 'https://client.com/page' : "https://other{$n}.com/"])->all();
        Http::fake(['google.serper.dev/*' => Http::sequence()
            ->push(['searchParameters' => ['q' => 'client seo'], 'organic' => $firstPage, 'credits' => 1])
            ->push(['searchParameters' => ['q' => 'client seo', 'page' => 2], 'organic' => $secondPage, 'credits' => 1]),
        ]);

        $result = app(RankCollectionService::class)->run();
        $this->assertSame(1, $result['completed'], json_encode([
            'run' => $result,
            'checks' => DB::table('ranking_checks')->select('check_date', 'status', 'error_message')->get(),
        ]));
        $this->assertEqualsCanonicalizing(['rank_drop', 'left_top_10'], DB::table('rank_alerts')->pluck('type')->all());
        Http::assertSentCount(2);
    }

    public function test_leaving_top_twenty_when_no_rank_is_found_creates_alert(): void
    {
        $this->check('2026-11-26', 'completed', 19, 'https://client.com/');
        $current = $this->check('2026-11-27', 'completed', null, null);
        app(RankAlertService::class)->record($current, DB::table('sites')->where('id', $this->siteId)->first(),
            ['position' => null, 'ranking_url' => null]);

        $this->assertSame(['left_top_20'], DB::table('rank_alerts')->pluck('type')->all());
    }

    public function test_disabling_a_project_stops_its_unsent_digest(): void
    {
        $user = User::factory()->create();
        $orgId = DB::table('sites')->where('id', $this->siteId)->value('organization_id');
        DB::table('memberships')->insert(['organization_id' => $orgId, 'user_id' => $user->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        $this->check('2026-11-26', 'completed', 8, 'https://client.com/');
        $current = $this->check('2026-11-27', 'completed', 12, 'https://client.com/');
        app(RankAlertService::class)->record($current, DB::table('sites')->where('id', $this->siteId)->first(),
            ['position' => 12, 'ranking_url' => 'https://client.com/']);
        DB::table('sites')->where('id', $this->siteId)->update(['rank_alerts_enabled' => false]);
        Mail::fake();

        $this->artisan('rankpulse:send-rank-alerts')->assertExitCode(0);
        Mail::assertNothingSent();
    }

    public function test_digest_only_contains_projects_the_member_can_access(): void
    {
        $user = User::factory()->create();
        $orgId = DB::table('sites')->where('id', $this->siteId)->value('organization_id');
        $membershipId = DB::table('memberships')->insertGetId([
            'organization_id' => $orgId, 'user_id' => $user->id, 'role' => 'analyst',
            'project_access' => 'selected', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('membership_sites')->insert(['membership_id' => $membershipId, 'site_id' => $this->siteId,
            'created_at' => now(), 'updated_at' => now()]);
        $otherSite = DB::table('sites')->insertGetId(['organization_id' => $orgId, 'name' => 'Hidden client',
            'domain' => 'hidden.com', 'created_at' => now(), 'updated_at' => now()]);
        $otherKeyword = DB::table('tracked_keywords')->insertGetId([
            'site_id' => $otherSite, 'term' => 'hidden term', 'normalized_term' => 'hidden term',
            'normalized_term_hash' => hash('sha256', 'hidden term'), 'location_code' => 2840,
            'country_code' => 'US', 'language_code' => 'en', 'device' => 'desktop',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherCheck = DB::table('ranking_checks')->insertGetId([
            'tracked_keyword_id' => $otherKeyword, 'check_date' => today()->toDateString(),
            'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('rank_alerts')->insert([
            'site_id' => $otherSite, 'tracked_keyword_id' => $otherKeyword, 'ranking_check_id' => $otherCheck,
            'type' => 'rank_drop', 'previous_position' => 2, 'current_position' => 8,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->check('2026-11-26', 'completed', 8, 'https://client.com/');
        $current = $this->check('2026-11-27', 'completed', 12, 'https://client.com/');
        app(RankAlertService::class)->record($current, DB::table('sites')->where('id', $this->siteId)->first(),
            ['position' => 12, 'ranking_url' => 'https://client.com/']);
        Mail::fake();

        $this->artisan('rankpulse:send-rank-alerts')->assertExitCode(0);
        Mail::assertSent(RankAlertDigest::class, fn (RankAlertDigest $mail) =>
            $mail->alerts->isNotEmpty() && $mail->alerts->every(fn ($alert) => $alert->site_id === $this->siteId));
    }
}
