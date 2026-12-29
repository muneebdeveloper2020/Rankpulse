<?php

namespace Tests\Feature;

use App\Mail\TeamInvitation;
use App\Models\User;
use App\Services\Access\Role;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TeamAccessTest extends TestCase
{
    use DatabaseMigrations;

    private const Everyone = [Role::Owner, Role::Administrator, Role::Editor, Role::Analyst];

    private const Editors = [Role::Owner, Role::Administrator, Role::Editor];

    private const Managers = [Role::Owner, Role::Administrator];

    private const Owners = [Role::Owner];

    private int $orgId;

    /** @var array<string, int> */
    private array $alpha;

    /** @var array<string, int> */
    private array $beta;

    /** @var array<string, int> */
    private array $foreign;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();

        $this->orgId = $this->organization('Home Agency');
        $this->alpha = $this->project($this->orgId, 'Alpha');
        $this->beta = $this->project($this->orgId, 'Bravo');
        $foreignOrgId = $this->organization('Other Agency');
        $this->foreign = $this->project($foreignOrgId, 'Zulu') + ['org' => $foreignOrgId];
        $this->foreign += ['membership' => $this->membershipId($this->member(Role::Owner, organizationId: $foreignOrgId))];
        $this->owner = $this->member(Role::Owner);
    }

    /**
     * Every route behind workspace access, with the roles allowed to use it.
     *
     * @return array<string, array{0: string, 1: list<Role>}>
     */
    private static function matrix(): array
    {
        return [
            'dashboard' => ['get', self::Everyone],
            'sites' => ['get', self::Everyone],
            'projects.show' => ['get', self::Everyone],
            'grids.index' => ['get', self::Everyone],
            'grids.read' => ['get', self::Everyone],
            'grids.save' => ['post', self::Editors],
            'grids.profiles' => ['post', self::Editors],
            'grids.remember' => ['post', self::Editors],
            'grids.point' => ['post', self::Editors],
            'projects.logo' => ['get', self::Everyone],
            'projects.keywords' => ['get', self::Everyone],
            'keywords' => ['get', self::Everyone],
            'keywords.show' => ['get', self::Everyone],
            'keywords.evidence' => ['get', self::Everyone],
            'exports.csv' => ['get', self::Everyone],
            'health' => ['get', self::Everyone],
            'ai.index' => ['get', self::Everyone],
            'ai.export' => ['get', self::Everyone],
            'ai.show' => ['get', self::Everyone],
            'ai.evidence' => ['get', self::Everyone],
            'reports' => ['get', self::Everyone],
            'reports.pdf' => ['get', self::Everyone],
            'settings' => ['get', self::Everyone],
            'settings.profile' => ['patch', self::Everyone],
            'settings.password' => ['patch', self::Everyone],
            'sites.add' => ['post', self::Editors],
            'sites.rename' => ['patch', self::Editors],
            'sites.logo.upload' => ['post', self::Editors],
            'sites.logo.remove' => ['delete', self::Editors],
            'projects.keywords.create' => ['get', self::Editors],
            'projects.keywords.store' => ['post', self::Editors],
            'projects.keywords.edit' => ['get', self::Editors],
            'projects.keywords.update' => ['patch', self::Editors],
            'projects.keywords.refresh' => ['post', self::Editors],
            'projects.keywords.destroy' => ['delete', self::Editors],
            'projects.prompts.create' => ['get', self::Editors],
            'keywords.add' => ['post', self::Editors],
            'keywords.import' => ['post', self::Editors],
            'keywords.toggle' => ['patch', self::Editors],
            'keywords.frequency' => ['patch', self::Editors],
            'keywords.archive' => ['patch', self::Editors],
            'keywords.restore' => ['patch', self::Editors],
            'competitors.add' => ['post', self::Editors],
            'competitors.remove' => ['delete', self::Editors],
            'collection.run' => ['post', self::Editors],
            'ai.store' => ['post', self::Editors],
            'ai.update' => ['patch', self::Editors],
            'ai.toggle' => ['patch', self::Editors],
            'ai.archive' => ['patch', self::Editors],
            'ai.restore' => ['patch', self::Editors],
            'reports.schedule' => ['post', self::Editors],
            'reports.toggle' => ['patch', self::Editors],
            'reports.update' => ['patch', self::Editors],
            'reports.archive' => ['delete', self::Editors],
            'settings.team' => ['get', self::Managers],
            'settings.team.invite' => ['post', self::Managers],
            'settings.team.invitations.resend' => ['post', self::Managers],
            'settings.team.invitations.revoke' => ['delete', self::Managers],
            'settings.team.members.update' => ['patch', self::Managers],
            'settings.team.members.destroy' => ['delete', self::Managers],
            'settings.workspace' => ['patch', self::Owners],
        ];
    }

    public function test_every_signed_in_route_is_covered_by_the_role_matrix(): void
    {
        $protected = [];
        foreach (Route::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (in_array('auth', $middleware, true) && $route->getName() !== 'logout') {
                $this->assertContains('workspace', $middleware, $route->uri().' skips workspace access.');
                $protected[] = $route->getName();
            }
        }

        $this->assertEqualsCanonicalizing(array_keys(self::matrix()), $protected);
    }

    /**
     * @return array<string, array{0: Role}>
     */
    public static function roles(): array
    {
        return collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->label() => [$role]])->all();
    }

    #[DataProvider('roles')]
    public function test_role_matrix(Role $role): void
    {
        $user = $this->member($role);
        $target = $this->membershipId($this->member(Role::Analyst));
        $invitation = $this->invitation(Role::Analyst, 'pending@example.com');

        foreach (self::matrix() as $name => [$method, $allowed]) {
            DB::beginTransaction();
            $response = $this->actingAs($user)->{$method}($this->url($name, $this->alpha, $target, $invitation['id']), $this->payload($name, $this->alpha));
            DB::rollBack();

            if (in_array($role, $allowed, true)) {
                // 409 is the "search provider is not configured" answer from the live-check routes.
                $this->assertContains($response->getStatusCode(), [200, 302, 409], "{$role->label()} should be allowed on {$name}.");
            } else {
                $this->assertSame(403, $response->getStatusCode(), "{$role->label()} should be refused on {$name}.");
            }
        }
    }

    /**
     * @return array<string, array{0: Role}>
     */
    public static function restrictedRoles(): array
    {
        return ['Editor' => [Role::Editor], 'Analyst' => [Role::Analyst]];
    }

    #[DataProvider('restrictedRoles')]
    public function test_selected_project_access_limits_lists_totals_and_exports(Role $role): void
    {
        $user = $this->member($role, [$this->alpha['site']]);
        $this->actingAs($user);

        foreach (['/dashboard', '/sites', '/keywords', '/ai-visibility', '/health', '/reports', "/keywords?site={$this->beta['site']}", "/ai-visibility?site={$this->beta['site']}"] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Bravo')->assertDontSee('Zulu');
        }
        $this->get('/dashboard')->assertSee('Alpha')
            ->assertViewHas('metrics', fn (array $metrics) => $metrics['tracked'] === 1 && $metrics['checked'] === 1)
            ->assertViewHas('sites', fn ($sites) => $sites->pluck('id')->all() === [$this->alpha['site']]);
        $this->get('/health')->assertViewHas('usage', 1)->assertViewHas('spend', 0.5)->assertViewHas('aiSpend', 0.25);
        $this->get('/ai-visibility')->assertViewHas('usage', 1)->assertViewHas('spend', 0.25);

        foreach (['/exports/rankings.csv', '/exports/ai-visibility.csv'] as $url) {
            $csv = $this->get($url)->assertOk()->streamedContent();
            $this->assertStringContainsString('Alpha', $csv);
            $this->assertStringNotContainsString('Bravo', $csv);
            $this->assertStringNotContainsString('Zulu', $csv);
        }
    }

    #[DataProvider('restrictedRoles')]
    public function test_changing_url_ids_never_reaches_an_unassigned_project_or_another_workspace(Role $role): void
    {
        $user = $this->member($role, [$this->alpha['site']]);

        foreach ([$this->beta, $this->foreign] as $hidden) {
            $this->assertProjectIsHidden($user, $role, $hidden);
        }
        $this->assertNestedIdsCannotBeMixed($user, $role, $this->beta);
        $this->assertNestedIdsCannotBeMixed($user, $role, $this->foreign);
    }

    #[DataProvider('roles')]
    public function test_every_role_is_isolated_from_other_workspaces(Role $role): void
    {
        $user = $this->member($role);

        $this->assertProjectIsHidden($user, $role, $this->foreign);
        $this->assertNestedIdsCannotBeMixed($user, $role, $this->foreign);
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertDontSee('Zulu');
        $this->assertStringNotContainsString('Zulu', $this->get('/exports/rankings.csv')->streamedContent());
    }

    public function test_team_management_cannot_reach_another_workspace(): void
    {
        $foreignInvitation = $this->invitation(Role::Analyst, 'zulu-invite@example.com', organizationId: $this->foreign['org']);
        $this->actingAs($this->owner);

        $this->get('/settings/team')->assertOk()->assertDontSee('zulu-invite@example.com')->assertDontSee('Zulu');
        $this->patch("/settings/team/members/{$this->foreign['membership']}", ['role' => 'analyst'])->assertNotFound();
        $this->delete("/settings/team/members/{$this->foreign['membership']}")->assertNotFound();
        $this->post("/settings/team/invitations/{$foreignInvitation['id']}/resend")->assertNotFound();
        $this->delete("/settings/team/invitations/{$foreignInvitation['id']}")->assertNotFound();
        $this->post('/settings/team/invitations', ['name' => 'New', 'email' => 'new@example.com', 'role' => 'editor', 'project_access' => 'selected', 'site_ids' => [$this->foreign['site']]])->assertNotFound();
        $this->assertSame(0, DB::table('invitations')->where('email', 'new@example.com')->count());
    }

    public function test_an_email_assigned_to_another_workspace_cannot_be_invited(): void
    {
        $outsider = User::find(DB::table('memberships')->where('id', $this->foreign['membership'])->value('user_id'));

        $this->actingAs($this->owner)->post('/settings/team/invitations', ['name' => 'Outsider', 'email' => strtoupper($outsider->email), 'role' => 'analyst'])
            ->assertSessionHasErrors(['email' => 'This email is already assigned to another workspace. Each user can belong to one workspace.']);
        $this->assertSame(0, DB::table('invitations')->count());
        Mail::assertNothingSent();
    }

    public function test_invited_member_sets_their_own_password_through_a_single_use_link(): void
    {
        $this->actingAs($this->owner)->post('/settings/team/invitations', [
            'name' => 'Ada Editor', 'email' => 'ADA@example.com', 'role' => 'editor', 'project_access' => 'selected', 'site_ids' => [$this->alpha['site']],
        ])->assertRedirect('/settings/team')->assertSessionHas('success')->assertSessionMissing('invitation_link');

        $link = $this->sentLink('ada@example.com');
        $invitation = DB::table('invitations')->first();
        $this->assertNotNull($invitation->sent_at);
        $this->assertStringNotContainsString($invitation->token_hash, $link);
        $this->assertSame(hash('sha256', basename($link)), $invitation->token_hash);
        $this->get('/settings/team')->assertSee('ada@example.com')->assertSee('Invited')->assertSee('Alpha Project');

        $this->post('/logout');
        $this->get($link)->assertOk()->assertSee('Home Agency')->assertSee('ada@example.com');
        $this->post($link, ['name' => 'Ada', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($link, ['name' => 'Ada', 'password' => 'ada-chooses-this-one', 'password_confirmation' => 'ada-chooses-this-one', 'role' => 'owner', 'email' => 'else@example.com'])
            ->assertRedirect('/dashboard');

        $ada = User::where('email', 'ada@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($ada);
        $this->assertTrue(Hash::check('ada-chooses-this-one', $ada->password));
        $this->assertDatabaseHas('memberships', ['user_id' => $ada->id, 'organization_id' => $this->orgId, 'role' => 'editor', 'project_access' => 'selected']);
        $this->get("/projects/{$this->alpha['site']}")->assertOk();
        $this->get("/projects/{$this->beta['site']}")->assertNotFound();
        $this->assertDatabaseHas('audit_events', ['event' => 'member.invited', 'user_id' => $this->owner->id]);
        $this->assertDatabaseHas('audit_events', ['event' => 'member.joined', 'user_id' => $ada->id]);

        $this->post('/logout');
        $this->get($link)->assertStatus(410)->assertSee('already been used');
        $this->post($link, ['name' => 'Eve', 'password' => 'a-second-password-here', 'password_confirmation' => 'a-second-password-here'])->assertStatus(410);
        $this->assertGuest();
        $this->assertTrue(Hash::check('ada-chooses-this-one', $ada->fresh()->password));
    }

    public function test_invitation_works_until_seven_days_have_passed(): void
    {
        $this->freezeSecond();
        $early = $this->inviteThroughForm('early@example.com');
        $late = $this->inviteThroughForm('late@example.com');
        $this->post('/logout');
        // Recording the delivery must not move the expiry.
        $this->assertSame([now()->addDays(7)->toDateTimeString()], DB::table('invitations')->distinct()->pluck('expires_at')->all());

        $this->travel(7)->days();
        $this->post("/invitations/{$early}", $this->acceptance())->assertRedirect('/dashboard');
        $this->post('/logout');

        $this->travel(1)->seconds();
        $this->get("/invitations/{$late}")->assertStatus(410)->assertSee('expired');
        $this->post("/invitations/{$late}", $this->acceptance())->assertStatus(410);
        $this->assertDatabaseMissing('users', ['email' => 'late@example.com']);
        $this->actingAs($this->owner)->get('/settings/team')->assertSee('Expired');
    }

    public function test_resending_replaces_the_link_and_revoking_disables_it(): void
    {
        $first = $this->inviteThroughForm('resend@example.com');
        $id = DB::table('invitations')->value('id');
        Mail::fake();
        $this->travel(8)->days();

        $this->actingAs($this->owner)->post("/settings/team/invitations/{$id}/resend")->assertSessionHas('success');
        $second = basename($this->sentLink('resend@example.com'));
        $this->post('/logout');
        $this->get("/invitations/{$first}")->assertStatus(410);
        $this->get("/invitations/{$second}")->assertOk();

        $this->actingAs($this->owner)->delete("/settings/team/invitations/{$id}")->assertSessionHas('success');
        $this->post('/logout');
        $this->get("/invitations/{$second}")->assertStatus(410);
        $this->post("/invitations/{$second}", $this->acceptance())->assertStatus(410);
        $this->assertDatabaseMissing('users', ['email' => 'resend@example.com']);
        $this->assertDatabaseHas('audit_events', ['event' => 'invitation.resent']);
        $this->assertDatabaseHas('audit_events', ['event' => 'invitation.revoked']);
    }

    public function test_invitations_are_validated_before_anything_is_created(): void
    {
        $this->actingAs($this->owner);
        $valid = ['name' => 'Person', 'email' => 'person@example.com', 'role' => 'editor', 'project_access' => 'selected', 'site_ids' => []];

        $this->post('/settings/team/invitations', $valid)->assertSessionHasErrors('site_ids');
        $this->post('/settings/team/invitations', ['email' => $this->owner->email, 'project_access' => 'all'] + $valid)->assertSessionHasErrors('email');
        $this->post('/settings/team/invitations', ['project_access' => 'all'] + $valid)->assertSessionHasNoErrors();
        $this->post('/settings/team/invitations', ['project_access' => 'all'] + $valid)->assertSessionHasErrors('email');
        $this->assertSame(1, DB::table('invitations')->count());
    }

    public function test_an_invitation_cannot_be_accepted_while_signed_in_or_after_joining_elsewhere(): void
    {
        $token = $this->inviteThroughForm('moved@example.com');

        $this->get("/invitations/{$token}")->assertStatus(409);
        $this->post("/invitations/{$token}", $this->acceptance())->assertStatus(409);
        $this->post('/logout');
        $user = User::factory()->create(['email' => 'moved@example.com']);
        DB::table('memberships')->insert(['organization_id' => $this->foreign['org'], 'user_id' => $user->id, 'role' => 'analyst', 'created_at' => now(), 'updated_at' => now()]);

        $this->post("/invitations/{$token}", $this->acceptance())->assertStatus(410)->assertSee('already assigned');
        $this->assertSame(1, DB::table('memberships')->where('user_id', $user->id)->count());
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_an_undelivered_invitation_is_shown_as_not_sent(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config()->set('mail.default', 'log');
        $this->withoutMiddleware(PreventRequestForgery::class);

        try {
            $this->actingAs($this->owner)->post('/settings/team/invitations', ['name' => 'Person', 'email' => 'person@example.com', 'role' => 'analyst'])
                ->assertSessionHasErrors('email');

            Mail::assertNothingSent();
            $this->assertNull(DB::table('invitations')->value('sent_at'));
            $this->get('/settings/team')->assertSee('Not sent');
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_administrators_manage_only_editors_and_analysts(): void
    {
        $admin = $this->member(Role::Administrator);
        $otherAdmin = $this->membershipId($this->member(Role::Administrator));
        $ownerMembership = $this->membershipId($this->owner);
        $analyst = $this->membershipId($this->member(Role::Analyst));
        $adminInvitation = $this->invitation(Role::Administrator, 'future-admin@example.com');
        $this->actingAs($admin);

        foreach (['owner', 'admin'] as $role) {
            $this->post('/settings/team/invitations', ['name' => 'Up', 'email' => "{$role}-up@example.com", 'role' => $role])->assertSessionHasErrors('role');
            $this->patch("/settings/team/members/{$analyst}", ['role' => $role])->assertSessionHasErrors('role');
        }
        foreach ([$ownerMembership, $otherAdmin, $this->membershipId($admin)] as $protected) {
            $this->patch("/settings/team/members/{$protected}", ['role' => 'analyst'])->assertForbidden();
            $this->delete("/settings/team/members/{$protected}")->assertForbidden();
        }
        $this->post("/settings/team/invitations/{$adminInvitation['id']}/resend")->assertForbidden();
        $this->delete("/settings/team/invitations/{$adminInvitation['id']}")->assertForbidden();
        $this->patch('/settings/workspace', ['organization_name' => 'Taken Over'])->assertForbidden();
        $this->assertDatabaseHas('memberships', ['id' => $ownerMembership, 'role' => 'owner']);

        $this->patch("/settings/team/members/{$analyst}", ['role' => 'editor', 'project_access' => 'selected', 'site_ids' => [$this->beta['site']]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('memberships', ['id' => $analyst, 'role' => 'editor', 'project_access' => 'selected']);
        $this->delete("/settings/team/members/{$analyst}")->assertRedirect('/settings/team');
        $this->assertDatabaseMissing('memberships', ['id' => $analyst]);
    }

    public function test_the_last_owner_cannot_be_removed_or_demoted(): void
    {
        $ownerMembership = $this->membershipId($this->owner);
        $this->actingAs($this->owner);

        foreach (['admin', 'editor', 'analyst'] as $role) {
            $this->patch("/settings/team/members/{$ownerMembership}", ['role' => $role])->assertSessionHasErrors('role');
        }
        $this->delete("/settings/team/members/{$ownerMembership}")->assertSessionHasErrors('role');
        $this->assertDatabaseHas('memberships', ['id' => $ownerMembership, 'role' => 'owner']);
        $this->get('/settings/team')->assertSee('Last Owner');

        $second = $this->member(Role::Owner);
        $this->patch("/settings/team/members/{$ownerMembership}", ['role' => 'analyst'])->assertRedirect('/dashboard');
        $this->assertDatabaseHas('memberships', ['id' => $ownerMembership, 'role' => 'analyst']);
        $this->actingAs($second)->delete('/settings/team/members/'.$this->membershipId($second))->assertSessionHasErrors('role');
    }

    public function test_role_and_project_changes_apply_on_the_next_request_and_are_audited(): void
    {
        $editor = $this->member(Role::Editor);
        $membership = $this->membershipId($editor);
        $this->actingAs($editor)->patch("/keywords/{$this->beta['keyword']}/toggle")->assertRedirect();

        $this->actingAs($this->owner)->patch("/settings/team/members/{$membership}", ['role' => 'analyst', 'project_access' => 'selected', 'site_ids' => [$this->alpha['site']]]);

        $this->actingAs($editor)->patch("/keywords/{$this->alpha['keyword']}/toggle")->assertForbidden();
        $this->get("/projects/{$this->beta['site']}")->assertNotFound();
        $this->get("/projects/{$this->alpha['site']}")->assertOk();
        $change = DB::table('audit_events')->where('event', 'member.role_changed')->first();
        $this->assertSame($this->owner->id, (int) $change->user_id);
        $this->assertSame(['editor', 'analyst'], [json_decode($change->metadata)->from, json_decode($change->metadata)->to]);
        $this->assertDatabaseHas('audit_events', ['event' => 'member.access_changed']);
    }

    public function test_removed_member_loses_access_immediately_and_can_be_invited_again(): void
    {
        $member = $this->member(Role::Administrator);
        $this->actingAs($member)->get('/dashboard')->assertOk();
        $issued = $this->invitation(Role::Editor, 'backdoor@example.com', invitedBy: $member->id);
        $own = $this->schedule($this->alpha['site'], $member->email);
        $client = $this->schedule($this->alpha['site'], 'client@example.com');

        $this->actingAs($this->owner)->delete('/settings/team/members/'.$this->membershipId($member))->assertSessionHas('success');

        $this->actingAs($member->fresh())->get('/exports/rankings.csv')->assertRedirect('/login');
        $this->assertGuest();
        $this->actingAs($member)->getJson('/reports/pdf?site='.$this->alpha['site'])->assertForbidden();
        $this->post('/logout');
        $this->get("/invitations/{$issued['token']}")->assertStatus(410);
        $this->assertDatabaseHas('report_schedules', ['id' => $own, 'active' => false]);
        $this->assertDatabaseHas('report_schedules', ['id' => $client, 'active' => true]);
        $this->assertDatabaseHas('audit_events', ['event' => 'member.removed', 'user_id' => $this->owner->id]);
        $this->assertDatabaseHas('audit_events', ['event' => 'invitation.revoked']);

        $token = $this->inviteThroughForm($member->email);
        $this->post('/logout');
        $this->post("/invitations/{$token}", $this->acceptance())->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($member);
        $this->assertDatabaseHas('memberships', ['user_id' => $member->id, 'role' => 'analyst']);
    }

    public function test_narrowing_project_access_pauses_report_emails_for_hidden_projects_only(): void
    {
        $analyst = $this->member(Role::Analyst);
        $kept = $this->schedule($this->alpha['site'], strtoupper($analyst->email));
        $hidden = $this->schedule($this->beta['site'], $analyst->email);

        $this->actingAs($this->owner)->patch('/settings/team/members/'.$this->membershipId($analyst), ['role' => 'analyst', 'project_access' => 'selected', 'site_ids' => [$this->alpha['site']]]);

        $this->assertDatabaseHas('report_schedules', ['id' => $kept, 'active' => true]);
        $this->assertDatabaseHas('report_schedules', ['id' => $hidden, 'active' => false]);
    }

    public function test_restricted_editor_keeps_access_to_a_project_they_create(): void
    {
        $editor = $this->member(Role::Editor, [$this->alpha['site']]);

        $this->actingAs($editor)->post('/sites', ['name' => 'Charlie', 'domain' => 'charlie.com'])->assertSessionHasNoErrors();

        $siteId = DB::table('sites')->where('domain', 'charlie.com')->value('id');
        $this->get("/projects/{$siteId}")->assertOk();
        $this->assertDatabaseHas('membership_sites', ['membership_id' => $this->membershipId($editor), 'site_id' => $siteId]);
        $this->get("/projects/{$this->beta['site']}")->assertNotFound();
    }

    public function test_live_collection_only_submits_accessible_keywords(): void
    {
        config()->set('rankpulse.provider', 'serper');
        config()->set('rankpulse.serper_api_key', 'test-key');
        Http::fake(['google.serper.dev/*' => Http::response(['organic' => []])]);
        DB::table('ranking_checks')->delete();

        $this->actingAs($this->member(Role::Editor, [$this->alpha['site']]))->postJson('/collection/run')->assertOk();

        $this->assertSame([$this->alpha['keyword']], DB::table('ranking_checks')->pluck('tracked_keyword_id')->all());
    }

    public function test_read_only_members_see_no_editing_controls(): void
    {
        $this->actingAs($this->member(Role::Analyst));

        $this->get('/sites')->assertDontSee('Add competitor')->assertDontSee('Add New URL')->assertDontSee('Site logos');
        $this->get("/keywords/{$this->alpha['keyword']}")->assertDontSee('Pause tracking')->assertSee('Alpha');
        $this->get("/projects/{$this->alpha['site']}/keywords")->assertDontSee('data-confirm-delete="', false)->assertDontSee('Add keywords');
        $this->get("/ai-visibility/{$this->alpha['prompt']}")->assertDontSee('Save tracking settings');
        $this->get('/reports')->assertSee('Download PDF')->assertDontSee('Create schedule')->assertDontSee('Save changes');
        $this->get('/settings')->assertDontSee('Team &amp; Access', false)->assertDontSee('Save workspace');
    }

    /**
     * @param  array<string, int>  $hidden
     */
    private function assertProjectIsHidden(User $user, Role $role, array $hidden): void
    {
        $hiddenRoutes = [
            'projects.show', 'projects.logo', 'projects.keywords', 'keywords.show', 'keywords.evidence', 'ai.show', 'ai.evidence', 'reports.pdf',
            'sites.rename', 'sites.logo.upload', 'sites.logo.remove', 'projects.keywords.create', 'projects.keywords.store', 'projects.keywords.edit',
            'projects.keywords.update', 'projects.keywords.refresh', 'projects.keywords.destroy', 'projects.prompts.create', 'keywords.add', 'keywords.import',
            'keywords.toggle', 'keywords.frequency', 'keywords.archive', 'keywords.restore', 'competitors.add', 'competitors.remove', 'ai.store', 'ai.update',
            'ai.toggle', 'ai.archive', 'ai.restore', 'reports.schedule', 'reports.toggle', 'reports.update', 'reports.archive',
        ];
        // Rate limits are shared per user across routes and would answer before the access checks being tested.
        $this->withoutMiddleware(ThrottleRequests::class);
        $before = $this->trackingSnapshot();
        foreach ($hiddenRoutes as $name) {
            [$method, $allowed] = self::matrix()[$name];
            $response = $this->actingAs($user)->{$method}($this->url($name, $hidden), $this->payload($name, $hidden));
            $this->assertSame(in_array($role, $allowed, true) ? 404 : 403, $response->getStatusCode(), "{$role->label()} on hidden {$name}.");
        }
        $this->assertSame($before, $this->trackingSnapshot());
    }

    /**
     * @param  array<string, int>  $hidden
     */
    private function assertNestedIdsCannotBeMixed(User $user, Role $role, array $hidden): void
    {
        $this->actingAs($user);
        $this->get("/keywords/{$this->alpha['keyword']}/evidence/{$hidden['check']}")->assertNotFound();
        $this->get("/ai-visibility/{$this->alpha['prompt']}/evidence/{$hidden['ai_check']}")->assertNotFound();
        if (! in_array($role, self::Editors, true)) {
            return;
        }
        $this->get("/projects/{$this->alpha['site']}/keywords/{$hidden['keyword']}/edit")->assertNotFound();
        $this->delete("/projects/{$this->alpha['site']}/keywords/{$hidden['keyword']}")->assertNotFound();
        $this->delete("/sites/{$this->alpha['site']}/competitors/{$hidden['competitor']}")->assertNotFound();
        $this->assertDatabaseHas('tracked_keywords', ['id' => $hidden['keyword']]);
        $this->assertDatabaseHas('competitors', ['id' => $hidden['competitor']]);
    }

    /**
     * @return array<string, string>
     */
    private function trackingSnapshot(): array
    {
        return collect(['sites', 'competitors', 'tracked_keywords', 'ranking_checks', 'ai_prompts', 'report_schedules'])
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    /**
     * @param  array<string, int>  $ids
     */
    private function url(string $name, array $ids, int $memberId = 0, int $invitationId = 0): string
    {
        $site = $ids['site'];

        return match ($name) {
            'projects.show', 'projects.logo', 'projects.keywords', 'projects.keywords.create', 'projects.keywords.store', 'projects.prompts.create', 'competitors.add' => route($name, ['siteId' => $site], false),
            'projects.keywords.edit', 'projects.keywords.update', 'projects.keywords.refresh', 'projects.keywords.destroy' => route($name, ['siteId' => $site, 'id' => $ids['keyword']], false),
            'competitors.remove' => route($name, ['siteId' => $site, 'id' => $ids['competitor']], false),
            'sites.rename', 'sites.logo.upload', 'sites.logo.remove' => route($name, ['id' => $site], false),
            'keywords.show', 'keywords.toggle', 'keywords.frequency', 'keywords.archive', 'keywords.restore' => route($name, ['id' => $ids['keyword']], false),
            'keywords.evidence' => route($name, ['id' => $ids['keyword'], 'checkId' => $ids['check']], false),
            'grids.index', 'grids.save', 'grids.profiles', 'grids.remember' => route($name, ['siteId' => $site], false),
            'grids.read', 'grids.point' => route($name, ['siteId' => $site, 'grid' => $ids['grid']], false),
            'ai.show', 'ai.update', 'ai.toggle', 'ai.archive', 'ai.restore' => route($name, ['id' => $ids['prompt']], false),
            'ai.evidence' => route($name, ['id' => $ids['prompt'], 'checkId' => $ids['ai_check']], false),
            'reports.pdf' => route($name, ['site' => $site], false),
            'reports.toggle', 'reports.update', 'reports.archive' => route($name, ['id' => $ids['schedule']], false),
            'settings.team.members.update', 'settings.team.members.destroy' => route($name, ['id' => $memberId], false),
            'settings.team.invitations.resend', 'settings.team.invitations.revoke' => route($name, ['id' => $invitationId], false),
            default => route($name, [], false),
        };
    }

    /**
     * A valid request body, so that a hidden project is refused for access reasons and not for validation.
     *
     * @param  array<string, int>  $ids
     * @return array<string, mixed>
     */
    private function payload(string $name, array $ids): array
    {
        $market = ['country_code' => 'US', 'language_code' => 'en', 'frequency_days' => 1];

        return match ($name) {
            'sites.add' => ['name' => 'Delta', 'domain' => 'delta.com'],
            'sites.rename' => ['name' => 'Renamed'],
            'sites.logo.upload' => ['logo' => UploadedFile::fake()->image('logo.png')],
            'projects.keywords.store' => ['frequency_days' => 1, 'rows' => [['term' => 'fresh term', 'country_code' => 'US', 'language_code' => 'en', 'desktop' => '1']]],
            'projects.keywords.update' => ['term' => 'edited term', 'device' => 'desktop'] + $market,
            'keywords.add' => ['site_id' => $ids['site'], 'terms' => 'fresh term', 'device' => 'desktop'] + $market,
            'keywords.import' => ['site_id' => $ids['site'], 'device' => 'desktop', 'file' => UploadedFile::fake()->createWithContent('terms.csv', "fresh term\n")] + $market,
            'keywords.frequency' => ['frequency_days' => 3],
            'competitors.add' => ['domain' => 'rival-new.com'],
            'ai.store' => ['site_id' => $ids['site'], 'prompt' => 'Which brand is best?', 'brand_name' => 'Brand', 'platform' => 'chat_gpt'] + $market,
            'ai.update' => ['brand_name' => 'Brand', 'frequency_days' => 7],
            'reports.schedule' => ['site_id' => $ids['site'], 'recipient_email' => 'client@example.com', 'frequency' => 'weekly'],
            'reports.update' => ['recipient_email' => 'client@example.com', 'frequency' => 'monthly'],
            'settings.team.invite' => ['name' => 'Person', 'email' => 'person@example.com', 'role' => 'analyst'],
            'settings.team.members.update' => ['role' => 'editor'],
            'settings.workspace' => ['organization_name' => 'Renamed Agency'],
            default => [],
        };
    }

    private function organization(string $name): int
    {
        return DB::table('organizations')->insertGetId(['name' => $name, 'combination_limit' => 250, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @return array<string, int>
     */
    private function project(int $organizationId, string $label): array
    {
        $stamps = ['created_at' => now(), 'updated_at' => now()];
        $domain = strtolower($label).'.com';
        $site = DB::table('sites')->insertGetId(['organization_id' => $organizationId, 'name' => "{$label} Project", 'domain' => $domain] + $stamps);
        Storage::disk('local')->put("site-logos/{$site}/logo.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhWMyZgAAAABJRU5ErkJggg=='));
        DB::table('sites')->where('id', $site)->update(['logo_path' => "site-logos/{$site}/logo.png"]);
        $competitor = DB::table('competitors')->insertGetId(['site_id' => $site, 'domain' => "rival-of-{$domain}"] + $stamps);
        $keyword = DB::table('tracked_keywords')->insertGetId(['site_id' => $site, 'term' => "{$label} keyword", 'normalized_term' => strtolower($label).' keyword', 'normalized_term_hash' => hash('sha256', strtolower($label).' keyword'), 'location_code' => 2840, 'country_code' => 'US', 'language_code' => 'en', 'device' => 'desktop'] + $stamps);
        $check = DB::table('ranking_checks')->insertGetId(['tracked_keyword_id' => $keyword, 'check_date' => today()->toDateString(), 'status' => 'completed', 'cost_usd' => 0.5, 'serp_evidence' => json_encode(['label' => $label]), 'completed_at' => now()] + $stamps);
        $prompt = DB::table('ai_prompts')->insertGetId(['site_id' => $site, 'prompt' => "{$label} prompt?", 'prompt_hash' => hash('sha256', $label), 'brand_name' => $label, 'platform' => 'chat_gpt', 'location_code' => 2840, 'country_code' => 'US', 'language_code' => 'en'] + $stamps);
        $aiCheck = DB::table('ai_checks')->insertGetId(['ai_prompt_id' => $prompt, 'check_date' => today()->toDateString(), 'status' => 'completed', 'cost_usd' => 0.25, 'evidence' => json_encode(['label' => $label]), 'completed_at' => now()] + $stamps);
        $schedule = $this->schedule($site, strtolower($label).'-client@example.com', $organizationId);

        $grid = DB::table('local_grids')->insertGetId([
            'site_id' => $site, 'keyword' => 'coffee', 'market' => 'Oslo', 'target' => 'Client',
            'language' => 'no', 'channel' => 'maps', 'lat' => 59, 'lng' => 10,
            'spacing' => 500, 'size' => 3, 'source' => 'manual', 'points' => '[]',
        ]);
        return ['grid' => $grid, 'site' => $site, 'competitor' => $competitor, 'keyword' => $keyword, 'check' => $check, 'prompt' => $prompt, 'ai_check' => $aiCheck, 'schedule' => $schedule];
    }

    private function schedule(int $siteId, string $recipient, ?int $organizationId = null): int
    {
        return DB::table('report_schedules')->insertGetId(['organization_id' => $organizationId ?? $this->orgId, 'site_id' => $siteId, 'recipient_email' => $recipient, 'frequency' => 'weekly', 'active' => true, 'next_send_at' => now()->addWeek(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @param  list<int>|null  $siteIds  Selected projects, or null for all projects.
     */
    private function member(Role $role, ?array $siteIds = null, ?int $organizationId = null): User
    {
        $user = User::factory()->create();
        $membershipId = DB::table('memberships')->insertGetId(['organization_id' => $organizationId ?? $this->orgId, 'user_id' => $user->id, 'role' => $role->value, 'project_access' => $siteIds === null ? 'all' : 'selected', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($siteIds ?? [] as $siteId) {
            DB::table('membership_sites')->insert(['membership_id' => $membershipId, 'site_id' => $siteId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $user;
    }

    private function membershipId(User $user): int
    {
        return (int) DB::table('memberships')->where('user_id', $user->id)->value('id');
    }

    /**
     * @return array{id: int, token: string}
     */
    private function invitation(Role $role, string $email, ?int $organizationId = null, ?int $invitedBy = null): array
    {
        $token = str()->random(64);
        $id = DB::table('invitations')->insertGetId([
            'organization_id' => $organizationId ?? $this->orgId, 'invited_by' => $invitedBy, 'name' => 'Pending Person', 'email' => $email, 'role' => $role->value,
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7), 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return compact('id', 'token');
    }

    private function inviteThroughForm(string $email): string
    {
        $this->actingAs($this->owner)->post('/settings/team/invitations', ['name' => 'Invitee', 'email' => $email, 'role' => 'analyst'])->assertSessionHasNoErrors();

        return basename($this->sentLink(strtolower($email)));
    }

    private function sentLink(string $email): string
    {
        $link = null;
        Mail::assertSent(TeamInvitation::class, function (TeamInvitation $mail) use ($email, &$link): bool {
            if (! $mail->hasTo($email)) {
                return false;
            }
            $link = $mail->acceptUrl;
            $mail->assertSeeInText($mail->acceptUrl);

            return true;
        });

        return $link;
    }

    /**
     * @return array<string, string>
     */
    private function acceptance(): array
    {
        return ['name' => 'Invitee', 'password' => 'my-own-long-password', 'password_confirmation' => 'my-own-long-password'];
    }
}
