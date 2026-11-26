<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteLogoTest extends TestCase
{
    use DatabaseMigrations;

    private function register(string $email): void
    {
        $this->post('/register', [
            'name' => 'Owner', 'email' => $email, 'organization' => 'Agency',
            'password' => 'strong-password-123', 'password_confirmation' => 'strong-password-123',
        ])->assertRedirect('/dashboard');
    }

    public function test_uploaded_logo_is_private_and_can_be_removed(): void
    {
        Storage::fake('local');
        $this->register('owner@example.com');
        $this->post('/sites', ['name' => 'Northstar', 'domain' => 'northstar.example']);

        $this->get('/projects/1')->assertOk()->assertSee('rp-site-image', false)
            ->assertSee('data-domain="northstar.example"', false);
        $this->get('/sites')->assertOk()->assertSee('Logo image')->assertSee('/sites/1/logo', false);
        $this->post('/sites/1/logo', ['logo' => UploadedFile::fake()->image('brand.png', 120, 120)])
            ->assertRedirect('/projects/1');

        $path = DB::table('sites')->where('id', 1)->value('logo_path');
        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);
        $this->get('/projects/1/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/projects/1')->assertOk()->assertSee('data-logo-url=', false);

        $this->post('/sites/1/logo', ['logo' => UploadedFile::fake()->image('replacement.png', 160, 160)])
            ->assertRedirect('/projects/1');
        $replacement = DB::table('sites')->where('id', 1)->value('logo_path');
        $this->assertNotSame($path, $replacement);
        Storage::disk('local')->assertMissing($path);
        Storage::disk('local')->assertExists($replacement);

        $this->delete('/sites/1/logo')->assertRedirect('/projects/1');
        $this->assertNull(DB::table('sites')->where('id', 1)->value('logo_path'));
        Storage::disk('local')->assertMissing($replacement);
        $this->get('/projects/1/logo')->assertNotFound();
    }

    public function test_logo_upload_rejects_unsafe_types_and_other_workspaces(): void
    {
        Storage::fake('local');
        $this->register('first@example.com');
        $this->post('/sites', ['name' => 'Private', 'domain' => 'private.example']);
        $this->post('/sites/1/logo', ['logo' => UploadedFile::fake()->create('markup.svg', 10, 'image/svg+xml')])
            ->assertSessionHasErrors('logo');
        $this->assertNull(DB::table('sites')->where('id', 1)->value('logo_path'));

        $this->post('/logout');
        $this->register('second@example.com');
        $this->post('/sites/1/logo', ['logo' => UploadedFile::fake()->image('brand.png')])->assertNotFound();
        $this->get('/projects/1/logo')->assertNotFound();
        $this->delete('/sites/1/logo')->assertNotFound();
    }
}
