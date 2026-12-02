<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Show')
                ->where('user.role', 'mitra')
                ->where('user.average_rating', 14 / 3)
            );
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

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->where('counts.all', User::whereIn('role', ['user', 'mitra'])->count())
                ->where('filters.role', '')
                ->has('users.data')
                ->where('suspendReasons', config('suspend.reasons'))
            );
    }

    public function test_admin_can_filter_users_by_role(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.users.index', ['role' => 'mitra']));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->where('filters.role', 'mitra')
                ->has('users.data')
            );
    }

    public function test_admin_can_view_user_detail(): void
    {
        $admin = User::where('role', 'admin')->first();
        $targetUser = User::where('role', 'user')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.users.show', $targetUser->id));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Show')
                ->where('user.id', $targetUser->id)
                ->where('user.name', $targetUser->name)
                ->where('user.email', $targetUser->email)
                ->has('user.vehicles')
            );
    }

    public function test_admin_can_toggle_user_active_status(): void
    {
        $admin = User::where('role', 'admin')->first();
        $targetUser = User::where('role', 'user')->first();
        $this->assertTrue($targetUser->is_active);

        // Sejak revisi UTS, menonaktifkan akun wajib menyertakan alasan suspend sesuai peran.
        $userReason = config('suspend.reasons_by_role.user')[0];
        $response = $this->actingAs($admin, 'web')->patch(route('admin.users.toggle-status', $targetUser->id), [
            'suspend_reason' => $userReason,
            'suspend_note' => 'Ulasan pengujian.',
        ]);

        $response->assertRedirect();
        $this->assertFalse($targetUser->fresh()->is_active);
        $this->assertSame(
            "{$userReason}: Ulasan pengujian.",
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
        $this->actingAs($admin, 'web');

        $bladeContent = view('admin.layouts.app')->render();
        $this->assertStringContainsString('Data Pengguna', $bladeContent);
        $this->assertStringContainsString('Administrator', $bladeContent);
        $this->assertStringNotContainsString('<span>Pengguna</span>', $bladeContent);

        $vueContent = file_get_contents(resource_path('js/layouts/AdminLayout.vue'));
        $this->assertStringContainsString("'Data Pengguna'", $vueContent);
        $this->assertStringNotContainsString("routePrefix: 'admin.administrators.'", $vueContent);
        $this->assertStringNotContainsString('Daftar Administrator', $vueContent);
        $this->assertStringContainsString('Lihat Detail Akun Admin', $vueContent);
        $this->assertStringContainsString('pendingVerificationsCount', $vueContent);
        $this->assertStringContainsString('ToastStack', $vueContent);

        $usersVue = file_get_contents(resource_path('js/pages/Admin/Users/Index.vue'));
        $this->assertStringContainsString('status-modal-backdrop', $usersVue);
        $this->assertStringContainsString('EmptyState', $usersVue);
        $this->assertStringContainsString('TableSkeleton', $usersVue);

        $userDetailVue = file_get_contents(resource_path('js/pages/Admin/Users/Show.vue'));
        $this->assertStringContainsString('Pilih alasan suspend terlebih dahulu.', $userDetailVue);
        $this->assertStringContainsString('Catatan wajib diisi untuk alasan Lainnya.', $userDetailVue);
        $this->assertStringContainsString('@update:model-value="formError = \'\'"', $userDetailVue);
        $this->assertStringContainsString('@input="formError = \'\'"', $userDetailVue);
    }
}
