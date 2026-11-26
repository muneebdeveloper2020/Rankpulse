<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectWorkflowTest extends TestCase
{
    use DatabaseMigrations;

    private function register(string $email, string $organization): void
    {
        $this->post('/register', [
            'name' => 'Owner', 'email' => $email, 'organization' => $organization,
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123',
        ])->assertRedirect('/dashboard');
    }

    public function test_project_switcher_can_create_a_url_without_leaving_the_page(): void
    {
        $this->register('owner@example.com', 'Agency');
        $this->get('/dashboard')->assertOk()->assertSee('Add New URL')
            ->assertSee('aria-controls="project-create-dialog"', false)
            ->assertSee('data-open-on-errors="false"', false);

        $this->from('/dashboard')->post('/sites', [
            'project_modal' => '1', 'name' => '', 'domain' => 'invalid',
        ])->assertRedirect('/dashboard')->assertSessionHasErrors('name');
        $this->get('/dashboard')->assertOk()->assertSee('data-open-on-errors="true"', false);

        $this->post('/sites', [
            'project_modal' => '1', 'name' => 'My Website', 'domain' => 'https://example.com/about',
        ])->assertRedirect('/projects/1');
        $this->assertSame('example.com', DB::table('sites')->where('id', 1)->value('domain'));
    }

    public function test_new_project_offers_both_tracking_paths_and_keyword_rows_stay_on_project(): void
    {
        $this->register('owner@example.com', 'Agency');
        $this->post('/sites', ['name' => 'Northstar', 'domain' => 'northstar.example'])->assertRedirect('/projects/1');
        $this->get('/dashboard')->assertOk()->assertSee('/projects/1/keywords/new', false);
        $this->get('/projects/1')->assertOk()->assertSee('Add keywords')->assertSee('Add prompts')
            ->assertSee('/projects/1/keywords/new', false)->assertSee('/projects/1/prompts/new', false);
        $this->get('/projects/1/keywords/new')->assertOk()->assertSee('Google organic')->assertSee('Desktop')->assertSee('Mobile');
        $this->get('/projects/1/prompts/new')->assertOk()->assertSee('ChatGPT')->assertSee('Gemini');

        $this->post('/projects/1/keywords', [
            'frequency_days' => 7,
            'rows' => [
                ['term' => 'best running shoes', 'country_code' => 'NO', 'language_code' => 'no', 'desktop' => '1', 'mobile' => '1'],
                ['term' => 'trail shoes', 'country_code' => 'SE', 'language_code' => 'sv', 'mobile' => '1'],
                ['term' => '', 'country_code' => 'US', 'language_code' => 'en', 'desktop' => '1'],
            ],
        ])->assertRedirect('/projects/1/keywords');
        $this->assertSame(3, DB::table('tracked_keywords')->where('site_id', 1)->count());
        $this->assertSame(2, DB::table('tracked_keywords')->where('term', 'best running shoes')->count());
        $this->get('/projects/1/keywords')->assertOk()->assertSee('best running shoes')->assertSee('trail shoes')
            ->assertSee('3')->assertSee('Waiting for provider checks');

        $this->post('/sites', ['name' => 'Second', 'domain' => 'second.example'])->assertRedirect('/projects/2');
        $this->get('/dashboard')->assertOk()->assertSee('Choose project');
        $this->get('/projects/2/keywords')->assertOk()->assertDontSee('best running shoes');
        $this->get('/projects/1')->assertOk()->assertSee('keyword combinations')->assertSee('Northstar');
    }

    public function test_project_keyword_rows_validate_devices_and_project_access_is_tenant_scoped(): void
    {
        $this->register('first@example.com', 'First');
        $this->post('/sites', ['name' => 'Private', 'domain' => 'private.example'])->assertRedirect('/projects/1');
        $this->post('/projects/1/keywords', ['frequency_days' => 1, 'rows' => [
            ['term' => 'keyword', 'country_code' => 'US', 'language_code' => 'en'],
        ]])->assertSessionHasErrors('rows');
        $this->assertSame(0, DB::table('tracked_keywords')->count());
        $this->post('/logout')->assertRedirect('/login');
        $this->register('second@example.com', 'Second');
        $this->get('/projects/1')->assertNotFound();
        $this->get('/projects/1/keywords')->assertNotFound();
        $this->get('/projects/1/keywords/new')->assertNotFound();
        $this->get('/projects/1/prompts/new')->assertNotFound();
        $this->post('/projects/1/keywords', ['frequency_days' => 1, 'rows' => [
            ['term' => 'intrusion', 'country_code' => 'US', 'language_code' => 'en', 'desktop' => '1'],
        ]])->assertNotFound();
    }

    public function test_project_metrics_and_trend_use_only_completed_checks_for_that_project(): void
    {
        $this->register('owner@example.com', 'Agency');
        $this->post('/sites', ['name' => 'Northstar', 'domain' => 'northstar.example']);
        $this->post('/sites', ['name' => 'Second', 'domain' => 'second.example']);
        foreach ([1 => 'northstar keyword', 2 => 'second keyword'] as $siteId => $term) {
            $this->post("/projects/{$siteId}/keywords", ['frequency_days' => 7, 'rows' => [
                ['term' => $term, 'country_code' => 'US', 'language_code' => 'en', 'desktop' => '1'],
            ]]);
            $keywordId = DB::table('tracked_keywords')->where('site_id', $siteId)->value('id');
            $checkId = DB::table('ranking_checks')->insertGetId([
                'tracked_keyword_id' => $keywordId, 'check_date' => today()->toDateString(), 'status' => 'completed',
                'depth' => 20, 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('ranking_results')->insert([
                'ranking_check_id' => $checkId, 'domain' => "{$siteId}.example", 'kind' => 'site',
                'position' => $siteId === 1 ? 3 : 19, 'status' => 'found',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->get('/projects/1/keywords')->assertOk()
            ->assertSee('northstar keyword')->assertDontSee('second keyword')
            ->assertSee('average #3')->assertDontSee('average #19');
        $this->get('/projects/2/keywords')->assertOk()
            ->assertSee('second keyword')->assertDontSee('northstar keyword')
            ->assertSee('average #19')->assertDontSee('average #3');
    }
}
