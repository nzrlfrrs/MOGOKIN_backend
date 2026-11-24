<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_mitra_detail_displays_average_rating_from_received_reviews(): void
    {
        $admin = User::where('role', 'admin')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();

        $response = $this->actingAs($admin, 'web')
            ->get(route('admin.users.show', $mitra->id));

        $response->assertOk()
            ->assertSee('Rata-rata Rating Mitra', false)
            ->assertSee('4.7 / 5', false);
    }

    public function test_non_admin_cannot_access_user_management(): void
    {
        $customer = User::where('role', 'user')->first();

        $response = $this->actingAs($customer, 'web')->get(route('admin.users.index'));

        $response->assertStatus(403);
    }

    public function test_admin_can_view_user_list_and_metrics(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.users.index'));

        $response->assertStatus(200);
        $response->assertSee('Manajemen Data Pengguna', false);
        $response->assertSee('Total Pengguna', false);
        $response->assertSee('Pengendara (User)', false);
    }

    public function test_admin_can_filter_users_by_role(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.users.index', ['role' => 'mitra']));

        $response->assertStatus(200);
        $response->assertSee('Mitra Bengkel', false);
    }

    public function test_admin_can_view_user_detail(): void
    {
        $admin = User::where('role', 'admin')->first();
        $targetUser = User::where('role', 'user')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.users.show', $targetUser->id));

        $response->assertStatus(200);
        $response->assertSee($targetUser->name, false);
        $response->assertSee($targetUser->email, false);
    }

    public function test_admin_can_toggle_user_active_status(): void
    {
        $admin = User::where('role', 'admin')->first();
        $targetUser = User::where('role', 'user')->first();
        $this->assertTrue($targetUser->is_active);

        // Sejak revisi UTS, menonaktifkan akun wajib menyertakan alasan suspend.
        $response = $this->actingAs($admin, 'web')->patch(route('admin.users.toggle-status', $targetUser->id), [
            'suspend_reason' => 'Ulasan buruk dari pelanggan',
            'suspend_note' => 'Ulasan pengujian.',
        ]);

        $response->assertRedirect();
        $this->assertFalse($targetUser->fresh()->is_active);
        $this->assertSame(
            'Ulasan buruk dari pelanggan: Ulasan pengujian.',
            $targetUser->fresh()->suspend_reason
        );
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin, 'web')->patch(route('admin.users.toggle-status', $admin->id));

        $response->assertNotFound();
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_admin_sidebar_has_clean_navigation_without_duplicate_pengguna_menu(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.overview'));

        $response->assertStatus(200);
        $response->assertSee('Data Pengguna', false);
        $response->assertSee('Administrator', false);
        // Pastikan tidak ada menu duplikat 'Pengguna' standalone
        $response->assertDontSee('<span>Pengguna</span>', false);
    }
}
