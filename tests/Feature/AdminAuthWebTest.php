<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_login_screen_can_be_rendered()
    {
        $response = $this->get('/admin/login');

        $response->assertStatus(200);
        $response->assertSee('MOGOKIN');
        $response->assertSee('ADMIN');
        $response->assertSee('Masuk ke Portal Internal');
    }

    public function test_admin_login_form_renders_placeholders_and_password_toggle()
    {
        $response = $this->get('/admin/login');

        $response->assertStatus(200);
        $response->assertSee('placeholder="admin@mogokin.id"', false);
        $response->assertSee('placeholder="••••••••"', false);
        $response->assertSee('btn-toggle-password');
        $response->assertSee('toggleAdminPassword');
        $response->assertSee('toggle-password-btn');
    }

    public function test_guest_accessing_admin_overview_is_redirected_to_admin_login()
    {
        $response = $this->get('/admin/overview');

        $response->assertRedirect('/admin/login');
    }

    public function test_admin_root_redirects_to_admin_overview()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin');

        $response->assertRedirect('/admin/overview');
    }

    public function test_admin_can_login_with_correct_credentials()
    {
        $response = $this->post('/admin/login', [
            'email' => 'admin@mogokin.id',
            'password' => 'password123',
        ]);

        $response->assertRedirect('/admin/overview');
        $this->assertAuthenticated('web');
        $this->assertEquals('admin', auth()->user()->role);
    }

    public function test_admin_login_fails_with_invalid_credentials()
    {
        $response = $this->from('/admin/login')->post('/admin/login', [
            'email' => 'admin@mogokin.id',
            'password' => 'wrongpassword',
        ]);

        $response->assertRedirect('/admin/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_non_admin_user_is_rejected_at_admin_login()
    {
        $response = $this->from('/admin/login')->post('/admin/login', [
            'email' => 'user@mogokin.id',
            'password' => 'password123',
        ]);

        $response->assertRedirect('/admin/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_non_admin_user_accessing_admin_route_gets_403_forbidden()
    {
        $user = User::where('email', 'user@mogokin.id')->first();

        $response = $this->actingAs($user, 'web')->get('/admin/overview');

        $response->assertStatus(403);
    }

    public function test_admin_can_logout()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->post('/admin/logout');

        $response->assertRedirect('/admin/login');
        $this->assertGuest('web');
    }
}
