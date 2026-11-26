<?php

namespace Tests\Feature;

use App\Services\RankingReport;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SettingsAndReportingTest extends TestCase
{
    use DatabaseMigrations;

    private function workspace(): array
    {
        $this->post('/register', [
            'name' => 'Owner', 'email' => 'owner@example.com', 'organization' => 'Agency',
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123',
        ])->assertRedirect('/dashboard');
        $this->post('/sites', ['name' => 'Client', 'domain' => 'client.com'])->assertRedirect('/projects/1');
        $siteId = DB::table('sites')->value('id');
        $this->post('/keywords', [
            'site_id' => $siteId, 'terms' => "alpha query\nbeta query", 'country_code' => 'US',
            'language_code' => 'en', 'device' => 'desktop', 'frequency_days' => 1,
        ])->assertRedirect('/keywords');

        return [$siteId, DB::table('tracked_keywords')->pluck('id', 'term')];
    }

    public function test_profile_workspace_and_password_settings(): void
    {
        $this->workspace();
        $this->get('/settings')->assertOk()->assertSee('Account details');
        $this->patch('/settings/profile', ['name' => 'New Owner', 'email' => 'NEW@example.com'])
            ->assertSessionHasErrors('current_password');
        $this->patch('/settings/profile', [
            'name' => 'New Owner', 'email' => 'NEW@example.com', 'current_password' => 'strong-password-123',
        ])->assertRedirect();
        $this->assertSame('new@example.com', DB::table('users')->value('email'));
        $this->patch('/settings/workspace', ['organization_name' => 'New Agency'])->assertRedirect();
        $this->assertSame('New Agency', DB::table('organizations')->value('name'));
        $this->patch('/settings/password', [
            'current_password' => 'wrong-password', 'password' => 'another-strong-password',
            'password_confirmation' => 'another-strong-password',
        ])->assertSessionHasErrors('current_password');
        $this->patch('/settings/password', [
            'current_password' => 'strong-password-123', 'password' => 'another-strong-password',
            'password_confirmation' => 'another-strong-password',
        ])->assertRedirect();
        $this->assertTrue(Hash::check('another-strong-password', DB::table('users')->value('password')));
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', ['email' => 'NEW@EXAMPLE.COM', 'password' => 'another-strong-password'])
            ->assertRedirect('/dashboard');
        $this->assertSame(3, DB::table('audit_events')->whereIn('event', ['profile.updated', 'workspace.renamed', 'password.changed'])->count());
    }

    public function test_report_selects_latest_completed_check_and_ignores_archived_keywords(): void
    {
        [$siteId, $keywords] = $this->workspace();
        $alphaId = $keywords['alpha query'];
        $betaId = $keywords['beta query'];
        $oldId = DB::table('ranking_checks')->insertGetId([
            'tracked_keyword_id' => $alphaId, 'check_date' => today()->subDay()->toDateString(), 'status' => 'completed',
            'depth' => 20, 'completed_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $newId = DB::table('ranking_checks')->insertGetId([
            'tracked_keyword_id' => $alphaId, 'check_date' => today()->toDateString(), 'status' => 'completed',
            'depth' => 20, 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ranking_results')->insert([
            ['ranking_check_id' => $oldId, 'domain' => 'client.com', 'kind' => 'site', 'position' => 9, 'status' => 'found', 'created_at' => now(), 'updated_at' => now()],
            ['ranking_check_id' => $newId, 'domain' => 'client.com', 'kind' => 'site', 'position' => 3, 'status' => 'found', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('tracked_keywords')->where('id', $betaId)->update(['archived_at' => now(), 'active' => false]);

        $rows = app(RankingReport::class)->rows($siteId, today()->subDays(6)->toDateString(), today()->toDateString());
        $this->assertCount(1, $rows);
        $this->assertSame(3, $rows->first()->position);
        $this->get('/dashboard')->assertOk()->assertViewHas('metrics', function (array $metrics): bool {
            return $metrics['tracked'] === 1 && $metrics['checked'] === 1 && $metrics['found'] === 1;
        });
        $this->get('/reports/pdf?site='.$siteId.'&days=7')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_schedule_can_be_edited_and_archived_without_losing_delivery_history(): void
    {
        [$siteId] = $this->workspace();
        $this->post('/reports/schedules', [
            'site_id' => $siteId, 'recipient_email' => 'client@example.com', 'frequency' => 'weekly',
        ])->assertRedirect('/reports');
        $scheduleId = DB::table('report_schedules')->value('id');
        DB::table('report_deliveries')->insert([
            'report_schedule_id' => $scheduleId, 'recipient_email' => 'client@example.com', 'status' => 'sent', 'sent_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->patch("/reports/schedules/{$scheduleId}", [
            'recipient_email' => 'updated@example.com', 'frequency' => 'monthly',
        ])->assertRedirect();
        $this->assertSame('monthly', DB::table('report_schedules')->value('frequency'));
        $this->delete("/reports/schedules/{$scheduleId}")->assertRedirect();
        $this->assertNotNull(DB::table('report_schedules')->value('archived_at'));
        $this->assertSame(1, DB::table('report_deliveries')->count());
        $this->get('/reports')->assertOk()->assertSee('client@example.com')->assertDontSee('updated@example.com');
        $this->patch("/reports/schedules/{$scheduleId}/toggle")->assertNotFound();
    }
}
