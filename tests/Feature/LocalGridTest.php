<?php

namespace Tests\Feature;

use App\Services\LocalGrid;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocalGridTest extends TestCase
{
    use DatabaseMigrations;

    private string $url;

    private array $data = ['keyword' => 'coffee', 'market' => 'Oslo', 'channel' => 'maps', 'target' => 'ChIJ1', 'language' => 'no',
        'lat' => 59.91, 'lng' => 10.75, 'size' => 3, 'spacing' => 500];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->post('/register', ['name' => 'Owner', 'organization' => 'Team', 'email' => 'grid@example.org',
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123'])->assertRedirect('/dashboard');
        $this->post('/sites', ['name' => 'Coffee', 'domain' => 'coffee.com']);
        $this->url = '/projects/'.DB::table('sites')->value('id').'/local-grids';
    }

    public function test_manual_grid_and_access(): void
    {
        $this->get($this->url)->assertOk()->assertSee('Local ranking grids');
        $data = $this->data + ['source' => 'manual'];
        $this->postJson($this->url, $data + ['ranks' => [1]])->assertUnprocessable();
        $this->postJson($this->url, $data + ['ranks' => array_fill(0, 9, 101)])->assertUnprocessable();
        $id = $this->postJson($this->url, $data + ['ranks' => [1, 2, 3, 4, 0, null, 6, 7, 100]])->assertCreated()->json('id');
        $this->getJson("$this->url/$id")->assertOk()->assertJsonPath('points.4.state', 'done')
            ->assertJsonPath('points.5.state', 'pending')->assertJsonPath('points.8.results.own.rank', 100);
        $this->post('/sites', ['name' => 'Other', 'domain' => 'other.com']);
        $other = DB::table('sites')->max('id');
        $this->getJson("/projects/$other/local-grids/$id")->assertNotFound();
        DB::table('memberships')->update(['role' => 'analyst', 'project_access' => 'selected']);
        $this->getJson("$this->url/$id")->assertNotFound();
        $this->postJson($this->url, $data)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_provider_opt_in_and_point_limit(): void
    {
        $data = $this->data + ['source' => 'live'];
        $this->postJson($this->url, $data)->assertStatus(409);
        config(['local_grid.live' => true, 'rankpulse.dataforseo_login' => 'test', 'rankpulse.dataforseo_password' => 'test', 'local_grid.daily_points' => 2]);
        $this->postJson($this->url, $data)->assertUnprocessable();
        $id = $this->postJson($this->url, $data + ['confirmed' => true])->assertCreated()->json('id');
        Http::fake(['api.dataforseo.com/*' => Http::sequence()->push(['tasks' => [['status_code' => 20000, 'result' => [['items' => [
            ['type' => 'maps_search', 'place_id' => 'ChIJ1', 'title' => 'Coffee', 'rank_group' => 3],
            ['type' => 'maps_search', 'place_id' => 'ChIJ2', 'title' => 'Coffee', 'rank_group' => 1],
        ]]]]]])->push([], 500)]);
        $path = "$this->url/$id/point";
        $this->postJson($path, ['index' => 4])->assertOk()->assertJsonPath('results.own.rank', 3)->assertJsonPath('results.r:ChIJ2.rank', 1);
        $this->postJson($path, ['index' => 4])->assertStatus(409);
        $this->postJson($path, ['index' => 0])->assertJsonPath('state', 'failed');
        $this->postJson($path, ['index' => 1])->assertStatus(429);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request[0]['location_coordinate'] === '59.91,10.75,15z');
    }

    public function test_directory_and_workbook(): void
    {
        $profile = ['profile_id' => 'cid:12345', 'keywords' => ['coffee Oslo', 'café'], 'lat' => 59.903045, 'lng' => 10.822432] + $this->data;
        $this->postJson("$this->url/directory", $profile)->assertOk();
        $this->postJson("$this->url/directory", ['target' => 'New label'] + $profile)->assertOk();
        $this->assertDatabaseCount('local_grid_profiles', 1);
        $this->get($this->url)->assertOk()->assertSee('New label');
        $this->post('/sites', ['name' => 'Other', 'domain' => 'other.com']);
        $other = DB::table('sites')->max('id');
        $this->get("/projects/$other/local-grids")->assertOk()->assertDontSee('New label');
        $data = ['size' => 5, 'spacing' => 1500, 'workbook' => '1', 'source' => 'manual'] + $profile;
        $this->assertEquals([59.929994, 10.768691], LocalGrid::coordinates($data, 0));
        $this->postJson($this->url, $data + ['ranks' => array_fill(0, 25, 21)])->assertUnprocessable();
        $this->postJson($this->url, $data + ['ranks' => array_fill(0, 25, 0)])->assertCreated();
        Http::assertNothingSent();
    }

    public function test_worksheet_uses_top_twenty_at_the_computed_point(): void
    {
        config(['local_grid.live' => true, 'rankpulse.dataforseo_login' => 'test', 'rankpulse.dataforseo_password' => 'test']);
        $data = ['size' => 5, 'spacing' => 1500, 'workbook' => '1', 'source' => 'live', 'confirmed' => true,
            'profile_id' => 'cid:12345', 'lat' => 59.903045, 'lng' => 10.822432] + $this->data;
        Http::fake(['api.dataforseo.com/*' => Http::response(['tasks' => [['status_code' => 20000, 'result' => [['items' => [
            ['type' => 'maps_search', 'title' => 'Other', 'cid' => '4321', 'rank_group' => 1],
            ['type' => 'maps_search', 'title' => 'Coffee', 'cid' => '12345', 'rank_group' => 20],
        ]]]]]])]);
        $id = $this->postJson($this->url, $data)->assertCreated()->json('id');
        $this->postJson("$this->url/$id/point", ['index' => 0])->assertOk()->assertJsonPath('results.own.rank', 20);
        Http::assertSent(fn ($request) => $request[0]['location_coordinate'] === '59.929994,10.768691,14z' && $request[0]['depth'] === 20);
        $this->get($this->url)->assertOk()->assertSee('data-profile="cid:12345"', false)->assertSee('data-book="1"', false);
    }

    public function test_serper_maps_profile_and_custom_grid(): void
    {
        config(['local_grid.live' => true, 'local_grid.provider' => 'serper', 'rankpulse.serper_api_key' => null]);
        $data = ['size' => 10, 'source' => 'live', 'confirmed' => true, 'target' => 'Coffee', 'profile_id' => 'cid:10976718686552786280'] + $this->data;
        $this->postJson($this->url, $data)->assertStatus(409);
        config(['rankpulse.serper_api_key' => 'fake']);
        $this->postJson($this->url, ['channel' => 'organic'] + $data)->assertStatus(409);
        $place = ['title' => 'Coffee', 'placeId' => 'ChIJ1', 'cid' => '10976718686552786280', 'position' => 4, 'latitude' => 59.91, 'longitude' => 10.75, 'rating' => 4.7];
        $other = ['title' => 'Coffee', 'placeId' => 'ChIJ2', 'cid' => '123', 'position' => 1];
        Http::fake(['google.serper.dev/maps' => Http::sequence()
            ->push(['places' => [$place]])->push(['places' => [$other, $place]])->push(['places' => [$other]])
            ->push(['places' => array_map(fn ($n) => ['position' => $n, 'cid' => (string) $n, 'placeId' => 'p'.$n] + $other, range(1, 20))])
            ->push(['places' => []])]);
        $this->postJson("$this->url/profiles", ['query' => 'Coffee Oslo'] + $data)->assertOk()->assertJsonPath('0.id', 'ChIJ1');
        $id = $this->postJson($this->url, $data)->assertCreated()->json('id');
        $this->getJson("$this->url/$id")->assertJsonPath('source', 'serper');
        $path = "$this->url/$id/point";
        $this->postJson($path, ['index' => 0])->assertOk()->assertJsonPath('results.own.rank', 4);
        $this->postJson($path, ['index' => 1])->assertJsonPath('state', 'incomplete');
        $this->postJson($path, ['index' => 2])->assertJsonPath('state', 'done')->assertJsonMissingPath('results.own');
        $this->postJson($path, ['index' => 3])->assertJsonPath('state', 'failed');
        Http::assertSent(fn ($r) => $r->hasHeader('X-API-KEY', 'fake') && $r['ll'] === '@59.91,10.75,12z' && $r['hl'] === 'no');
        Http::assertSent(fn ($r) => $r['q'] === 'coffee' && str_ends_with($r['ll'], ',15z'));
        Http::assertSentCount(5);
    }

    public function test_find_and_track_exact_branch(): void
    {
        $path = "$this->url/profiles";
        $search = ['query' => 'Coffee Oslo', 'language' => 'no', 'lat' => 59.91, 'lng' => 10.75];
        $this->postJson($path, $search)->assertStatus(409);
        config(['local_grid.live' => true, 'rankpulse.dataforseo_login' => 'test', 'rankpulse.dataforseo_password' => 'test', 'local_grid.daily_points' => 3]);
        $this->postJson($path, $search)->assertUnprocessable();
        Http::fake(['api.dataforseo.com/*' => Http::response(['tasks' => [['status_code' => 20000, 'result' => [['items' => [
            ['type' => 'maps_search', 'title' => 'Coffee', 'place_id' => 'ChIJ1', 'cid' => '123', 'rank_group' => 1, 'latitude' => 59.92, 'longitude' => 10.76],
            ['type' => 'maps_search', 'title' => 'Coffee', 'place_id' => 'ChIJ2', 'cid' => '9876543210123456789', 'rank_group' => 7, 'latitude' => 59.93, 'longitude' => 10.77, 'address' => 'Main Street'],
        ]]]]]])]);
        $this->postJson($path, $search + ['confirmed' => true])->assertOk()->assertJsonCount(2)
            ->assertJsonPath('1.address', 'Main Street')->assertJsonPath('1.id', 'ChIJ2');
        foreach (['ChIJ2', 'cid:9876543210123456789'] as $id) {
            $grid = $this->postJson($this->url, ['target' => 'Coffee', 'profile_id' => $id, 'source' => 'live', 'confirmed' => true] + $this->data)->assertCreated()->json('id');
            $this->postJson("$this->url/$grid/point", ['index' => 4])->assertOk()->assertJsonPath('results.own.rank', 7);
            $this->getJson("$this->url/$grid")->assertJsonPath('profile_id', $id);
        }
        $this->postJson($path, $search + ['confirmed' => true])->assertStatus(429);
        Http::assertSentCount(3);
    }

    public function test_organic_uses_project_domain_and_excludes_maps(): void
    {
        config(['local_grid.live' => true, 'rankpulse.dataforseo_login' => 'test', 'rankpulse.dataforseo_password' => 'test']);
        $id = $this->postJson($this->url, ['channel' => 'organic', 'source' => 'live', 'confirmed' => true] + $this->data)->assertCreated()->json('id');
        Http::fake(['api.dataforseo.com/*' => Http::response(['tasks' => [['status_code' => 20000, 'result' => [['items' => [
            ['type' => 'maps_search', 'title' => 'Coffee', 'rank_group' => 1],
            ['type' => 'organic', 'domain' => 'www.coffee.com', 'rank_group' => 7],
        ]]]]]])]);
        $this->postJson("$this->url/$id/point", ['index' => 4])->assertOk()->assertJsonPath('results.own.rank', 7);
        Http::assertSent(fn ($request) => $request[0]['location_coordinate'] === '59.91,10.75,100000');
    }
}
