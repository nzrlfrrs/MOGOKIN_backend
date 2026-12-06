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
        $response->assertSee('placeholder="Masukkan email administrator"', false);
        $response->assertDontSee('admin@mogokin.id', false);
        $response->assertSee('placeholder="••••••••"', false);
        $response->assertSee('btn-toggle-password');
        $response->assertSee('toggleAdminPassword');
        $response->assertSee('toggle-password-btn');
        $response->assertSee('images/illustration_admin_login.png', false);

        $illustrationPath = public_path('images/illustration_admin_login.png');
        $this->assertFileExists($illustrationPath);
        $dimensions = getimagesize($illustrationPath);
        $this->assertIsArray($dimensions);
        $this->assertSame(1200, $dimensions[0]);
        $this->assertSame(675, $dimensions[1]);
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

    public function test_admin_remember_me_survives_logout_from_another_session()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $recallerName = auth()->guard('web')->getRecallerName();

        $loginResponse = $this->post('/admin/login', [
            'email' => 'admin@mogokin.id',
            'password' => 'password123',
            'remember' => '1',
        ]);

        $loginResponse->assertRedirect('/admin/overview');
        $rawRecallerCookie = $loginResponse->getCookie($recallerName, false);
        $this->assertNotNull($rawRecallerCookie, 'Cookie remember_web harus diterbitkan saat Ingat sesi saya dicentang.');

        $originalRememberToken = $admin->fresh()->remember_token;
        $this->assertNotEmpty($originalRememberToken);

        // Simulasikan perangkat/tab lain menekan Keluar (/admin/logout)
        auth()->forgetGuards();
        $this->app['session']->flush();

        $otherLogout = $this->actingAs($admin->fresh(), 'web')->post('/admin/logout');
        $otherLogout->assertRedirect('/admin/login');

        // Token remember_token di DB tidak boleh di-rotate oleh logout perangkat lain
        $this->assertSame($originalRememberToken, $admin->fresh()->remember_token);

        // Saat browser asli membuka kembali /admin/login hanya membawa cookie remember_web
        auth()->forgetGuards();
        $this->app['session']->flush();

        $revisitLogin = $this->withCredentials()
            ->withUnencryptedCookie($recallerName, $rawRecallerCookie->getValue())
            ->get('/admin/login');
        $revisitLogin->assertRedirect('/admin/overview');

        auth()->forgetGuards();
        $this->app['session']->flush();

        $revisitOverview = $this->withCredentials()
            ->withUnencryptedCookie($recallerName, $rawRecallerCookie->getValue())
            ->get('/admin/overview');
        $revisitOverview->assertStatus(200);
    }

    public function test_inertia_guest_request_after_logout_returns_401_with_session_expired_header()
    {
        $response = $this->withHeaders([
            'X-Inertia' => 'true',
        ])->get('/admin/overview');

        $response->assertStatus(401);
        $response->assertHeader('X-Mogokin-Session-Expired', '1');
        $response->assertJson([
            'success' => false,
        ]);

        $loginInertia = $this->withHeaders([
            'X-Inertia' => 'true',
        ])->get('/admin/login');

        $loginInertia->assertStatus(401);
        $loginInertia->assertHeader('X-Mogokin-Session-Expired', '1');
    }

    public function test_admin_login_shows_session_expired_notice_when_query_flag_present()
    {
        $response = $this->get('/admin/login?session_expired=1');

        $response->assertStatus(200);
        $response->assertHeader('X-Mogokin-Auth-Page', 'login');
        $response->assertSee('Sesi administrator Anda telah berakhir. Silakan masuk kembali untuk melanjutkan.');
    }
}
