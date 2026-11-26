<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KeywordManagementTest extends TestCase
{
    use DatabaseMigrations;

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

    public function test_frequency_archive_restore_and_competitor_removal(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        $this->patch("/keywords/{$keywordId}/frequency", ['frequency_days' => 7])->assertRedirect();
        $this->assertSame(7, DB::table('tracked_keywords')->value('frequency_days'));

        $this->patch("/keywords/{$keywordId}/archive")->assertRedirect('/keywords');
        $this->assertNotNull(DB::table('tracked_keywords')->value('archived_at'));
        $this->assertSame(0, DB::table('tracked_keywords')->where('active', true)->count());
        $this->get('/keywords')->assertOk()->assertDontSee('running shoes</a>', false);
        $this->get('/keywords?status=archived')->assertOk()->assertSee('running shoes');
        $this->get('/dashboard')->assertOk()->assertDontSee('running shoes');

        $this->post('/keywords', [
            'site_id' => $siteId, 'terms' => 'RUNNING SHOES', 'country_code' => 'US',
            'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 3,
        ])->assertRedirect('/keywords');
        $this->assertSame(1, DB::table('tracked_keywords')->count());
        $this->assertNull(DB::table('tracked_keywords')->value('archived_at'));
        $this->assertSame(3, DB::table('tracked_keywords')->value('frequency_days'));

        $this->post("/sites/{$siteId}/competitors", ['domain' => 'rival.com'])->assertRedirect();
        $competitorId = DB::table('competitors')->value('id');
        $this->delete("/sites/{$siteId}/competitors/{$competitorId}")->assertRedirect();
        $this->assertSame(0, DB::table('competitors')->count());
    }

    public function test_project_keyword_can_be_edited_from_the_project_keyword_list(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        $this->get("/projects/{$siteId}/keywords")->assertOk()
            ->assertSee("/projects/{$siteId}/keywords/{$keywordId}/edit")->assertSee('Delete');
        $this->get("/projects/{$siteId}/keywords/{$keywordId}/edit")->assertOk()->assertSee('running shoes');

        $this->patch("/projects/{$siteId}/keywords/{$keywordId}", [
            'term' => '  Trail   Shoes ', 'country_code' => 'US', 'language_code' => 'en',
            'device' => 'mobile', 'frequency_days' => 7,
        ])->assertRedirect("/projects/{$siteId}/keywords");

        $keyword = DB::table('tracked_keywords')->find($keywordId);
        $this->assertSame('Trail Shoes', $keyword->term);
        $this->assertSame('trail shoes', $keyword->normalized_term);
        $this->assertSame(hash('sha256', 'trail shoes'), $keyword->normalized_term_hash);
        $this->assertSame('mobile', $keyword->device);
        $this->assertSame(7, (int) $keyword->frequency_days);
        $this->assertNotNull($keyword->next_check_at);
        $this->assertTrue(DB::table('audit_events')->where('event', 'keyword.updated')->exists());
    }

    public function test_project_keyword_edit_rejects_duplicates_and_unsupported_markets(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        $this->post('/keywords', [
            'site_id' => $siteId, 'terms' => 'trail shoes', 'country_code' => 'US',
            'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1,
        ])->assertRedirect('/keywords');

        $this->patch("/projects/{$siteId}/keywords/{$keywordId}", [
            'term' => 'TRAIL SHOES', 'country_code' => 'US', 'language_code' => 'en',
            'device' => 'desktop', 'frequency_days' => 1,
        ])->assertSessionHasErrors('term');
        $this->patch("/projects/{$siteId}/keywords/{$keywordId}", [
            'term' => 'running shoes', 'country_code' => 'ZZ', 'language_code' => 'en',
            'device' => 'desktop', 'frequency_days' => 1,
        ])->assertSessionHasErrors('country_code');
        $this->assertSame('running shoes', DB::table('tracked_keywords')->where('id', $keywordId)->value('term'));
    }

    public function test_project_keyword_delete_removes_keyword_and_history_for_owner_only(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        DB::table('ranking_checks')->insert([
            'tracked_keyword_id' => $keywordId, 'check_date' => today()->toDateString(), 'status' => 'completed',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->post('/logout')->assertRedirect('/login');
        $this->post('/register', [
            'name' => 'Other', 'email' => 'other@example.com', 'organization' => 'Other Agency',
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123',
        ])->assertRedirect('/dashboard');
        $this->delete("/projects/{$siteId}/keywords/{$keywordId}")->assertNotFound();
        $this->patch("/projects/{$siteId}/keywords/{$keywordId}", [
            'term' => 'hijacked', 'country_code' => 'US', 'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1,
        ])->assertNotFound();
        $this->assertSame(1, DB::table('tracked_keywords')->count());

        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', ['email' => 'owner@example.com', 'password' => 'strong-password-123'])->assertRedirect();
        $this->delete("/projects/{$siteId}/keywords/{$keywordId}")->assertRedirect("/projects/{$siteId}/keywords");
        $this->assertSame(0, DB::table('tracked_keywords')->count());
        $this->assertSame(0, DB::table('ranking_checks')->count());
        $this->assertTrue(DB::table('audit_events')->where('event', 'keyword.deleted')->exists());
    }

    public function test_archived_combination_cannot_be_restored_over_limit_or_by_other_org(): void
    {
        [$siteId, $keywordId] = $this->setupWorkspace();
        DB::table('organizations')->update(['combination_limit' => 1]);
        $this->patch("/keywords/{$keywordId}/archive")->assertRedirect('/keywords');
        $this->post('/keywords', [
            'site_id' => $siteId, 'terms' => 'trail shoes', 'country_code' => 'US',
            'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1,
        ])->assertRedirect('/keywords');
        $this->patch("/keywords/{$keywordId}/restore")->assertSessionHasErrors('limit');
        $this->assertNotNull(DB::table('tracked_keywords')->where('id', $keywordId)->value('archived_at'));

        $this->post('/logout')->assertRedirect('/login');
        $this->post('/register', [
            'name' => 'Other', 'email' => 'other@example.com', 'organization' => 'Other Agency',
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123',
        ])->assertRedirect('/dashboard');
        $this->patch("/keywords/{$keywordId}/restore")->assertNotFound();
        $this->patch("/keywords/{$keywordId}/frequency", ['frequency_days' => 1])->assertNotFound();
    }
}
