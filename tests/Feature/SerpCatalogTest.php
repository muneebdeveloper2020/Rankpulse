<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SerpCatalogTest extends TestCase
{
    use DatabaseMigrations;

    public function test_six_launch_markets_are_available_before_provider_sync(): void
    {
        $this->assertSame(['NO', 'SE', 'DK', 'US', 'AU', 'SA'], array_keys(config('rankpulse.countries')));
    }

    public function test_provider_catalog_adds_more_countries_without_code_changes(): void
    {
        config()->set('rankpulse.dataforseo_login', 'test');
        config()->set('rankpulse.dataforseo_password', 'test');
        Http::fake([
            '*/locations' => Http::response(['status_code' => 20000, 'tasks' => [['result' => [['location_code' => 2554, 'location_name' => 'New Zealand', 'country_iso_code' => 'NZ', 'location_type' => 'Country']]]]]),
            '*/languages' => Http::response(['status_code' => 20000, 'tasks' => [['result' => [['language_code' => 'en', 'language_name' => 'English']]]]]),
        ]);
        $this->artisan('rankpulse:sync-locations')->assertSuccessful();
        $this->assertSame('New Zealand', DB::table('serp_locations')->where('country_code', 'NZ')->value('name'));
        $this->post('/register', ['name' => 'Owner', 'email' => 'owner@example.com', 'organization' => 'Agency', 'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123']);
        $this->post('/sites', ['name' => 'Site', 'domain' => 'example.com']);
        $siteId = DB::table('sites')->value('id');
        $this->get('/keywords')->assertOk()->assertSee('New Zealand');
        $this->post('/keywords', ['site_id' => $siteId, 'terms' => 'test query', 'country_code' => 'NZ', 'language_code' => 'en', 'device' => 'mobile', 'frequency_days' => 1])->assertRedirect('/keywords');
        $this->assertSame(2554, DB::table('tracked_keywords')->value('location_code'));
    }
}
