<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminUserSuspensionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_view_users_and_user_details(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $user->update(['profile_photo' => 'profiles/user_test.jpg']);
        $mitra->update([
            'profile_photo' => 'profiles/mitra_test.jpg',
            'qris_image' => 'mitra_qris/qris_test.png',
        ]);

        $this->actingAs($admin, 'web')
            ->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->where('suspendReasons', config('suspend.reasons'))
                ->has('users.data')
                ->where('users.data', fn ($rows) => collect($rows)->contains(
                    fn ($row) => $row['id'] === $user->id && $row['profile_photo_url'] === '/storage/profiles/user_test.jpg'
                ))
            );

        $this->actingAs($admin, 'web')
            ->get("/admin/users/{$mitra->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Show')
                ->where('user.id', $mitra->id)
                ->where('user.name', $mitra->name)
                ->where('user.profile_photo_url', '/storage/profiles/mitra_test.jpg')
                ->where('user.qris_image_url', '/storage/mitra_qris/qris_test.png')
                ->where('suspendReasons', config('suspend.reasons'))
            );
    }

    public function test_suspended_user_is_shown_with_reason_tooltip_in_the_list(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $reason = 'Akun melanggar ketentuan layanan.';
        $user->update([
            'is_active' => false,
            'suspend_reason' => $reason,
        ]);

        $this->actingAs($admin, 'web')
            ->get(route('admin.users.index', [
                'status' => 'suspended',
                'search' => $user->email,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->where('filters.status', 'suspended')
                ->where('filters.search', $user->email)
                ->where('users.data.0.suspend_reason', $reason)
            );
    }

    public function test_suspending_user_requires_a_reason(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();

        $this->actingAs($admin, 'web')
            ->from("/admin/users/{$user->id}")
            ->patch("/admin/users/{$user->id}/toggle-status", [
                'is_active' => 0,
                'suspend_reason' => '',
            ])
            ->assertSessionHasErrors('suspend_reason');

        $this->assertTrue($user->fresh()->is_active);
        $this->assertNull($user->fresh()->suspend_reason);
    }

    public function test_admin_can_suspend_user_and_record_reason_actor_and_time(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $reason = 'Akun melanggar ketentuan layanan.';

        $this->actingAs($admin, 'web')
            ->patch("/admin/users/{$user->id}/toggle-status", [
                'is_active' => 0,
                'suspend_reason' => 'Lainnya',
                'suspend_note' => $reason,
            ])
            ->assertRedirect("/admin/users/{$user->id}")
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertFalse($user->is_active);
        $this->assertSame("Lainnya: {$reason}", $user->suspend_reason);
        $this->assertSame($admin->name, $user->suspended_by);
        $this->assertNotNull($user->suspended_at);
    }

    public function test_admin_can_reactivate_user_and_clear_suspension_details(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $user->update([
            'is_active' => false,
            'suspend_reason' => 'Alasan sebelumnya',
            'suspended_by' => $admin->name,
            'suspended_at' => now(),
        ]);

        $this->actingAs($admin, 'web')
            ->patch("/admin/users/{$user->id}/toggle-status", ['is_active' => 1])
            ->assertRedirect("/admin/users/{$user->id}");

        $user->refresh();
        $this->assertTrue($user->is_active);
        $this->assertNull($user->suspend_reason);
        $this->assertNull($user->suspended_by);
        $this->assertNull($user->suspended_at);
    }

    public function test_toggle_status_accepts_boolean_and_string_active_values(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();

        foreach (['1', 1, true, 'true'] as $activeValue) {
            $user->update([
                'is_active' => false,
                'suspend_reason' => 'Alasan sebelumnya',
                'suspended_by' => $admin->name,
                'suspended_at' => now(),
            ]);

            $this->actingAs($admin, 'web')
                ->patch("/admin/users/{$user->id}/toggle-status", [
                    'is_active' => $activeValue,
                ])
                ->assertRedirect();

            $this->assertTrue($user->fresh()->is_active);
        }
    }

    public function test_suspend_reason_must_be_a_preset_and_other_requires_a_note(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();

        $this->actingAs($admin, 'web')
            ->from("/admin/users/{$user->id}")
            ->patch("/admin/users/{$user->id}/toggle-status", [
                'is_active' => 0,
                'suspend_reason' => 'Alasan tidak terdaftar',
            ])
            ->assertSessionHasErrors('suspend_reason');

        $this->actingAs($admin, 'web')
            ->from("/admin/users/{$user->id}")
            ->patch("/admin/users/{$user->id}/toggle-status", [
                'is_active' => 0,
                'suspend_reason' => 'Lainnya',
            ])
            ->assertSessionHasErrors('suspend_note');

        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_admin_accounts_cannot_be_suspended_through_user_management(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();

        $this->actingAs($admin, 'web')
            ->get("/admin/users/{$admin->id}")
            ->assertNotFound();

        $this->actingAs($admin, 'web')
            ->patch("/admin/users/{$admin->id}/toggle-status", [
                'is_active' => 0,
                'suspend_reason' => 'Testing',
            ])
            ->assertNotFound();

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_admin_cannot_delete_another_admin_via_user_management(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $otherAdmin = User::create([
            'name' => 'Admin Kedua',
            'email' => 'admin2@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->delete("/admin/users/{$otherAdmin->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('users', [
            'id' => $otherAdmin->id,
            'role' => 'admin',
        ]);
    }

    public function test_admin_cannot_delete_user_or_mitra_with_service_request_history(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $customerWithOrder = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitraWithOrder = User::where('email', 'mitra@mogokin.id')->firstOrFail();

        $initialOrderCount = ServiceRequest::where('user_id', $customerWithOrder->id)->count();
        $initialPaidCount = Payment::whereHas('serviceRequest', fn ($q) => $q->where('user_id', $customerWithOrder->id))->count();
        $this->assertGreaterThan(0, $initialOrderCount);
        $this->assertGreaterThan(0, $initialPaidCount);

        $this->actingAs($admin, 'web')
            ->from("/admin/users/{$customerWithOrder->id}")
            ->delete("/admin/users/{$customerWithOrder->id}")
            ->assertRedirect("/admin/users/{$customerWithOrder->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $customerWithOrder->id]);
        $this->assertSame($initialOrderCount, ServiceRequest::where('user_id', $customerWithOrder->id)->count());
        $this->assertSame($initialPaidCount, Payment::whereHas('serviceRequest', fn ($q) => $q->where('user_id', $customerWithOrder->id))->count());

        $this->actingAs($admin, 'web')
            ->from("/admin/users/{$mitraWithOrder->id}")
            ->delete("/admin/users/{$mitraWithOrder->id}")
            ->assertRedirect("/admin/users/{$mitraWithOrder->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $mitraWithOrder->id]);
    }

    public function test_admin_can_delete_user_without_service_request_history(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $freshUser = User::create([
            'name' => 'Akun Uji Hapus',
            'email' => 'hapus@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->delete("/admin/users/{$freshUser->id}")
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $freshUser->id]);
    }

    public function test_suspending_mitra_revokes_tokens_sets_offline_and_excludes_from_overview_map(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $mitra->update([
            'is_online' => true,
            'latitude' => -6.9897,
            'longitude' => 110.4229,
        ]);
        $token = $mitra->createToken('mobile')->plainTextToken;
        $this->assertSame(1, $mitra->tokens()->count());

        $this->actingAs($admin, 'web')
            ->patch("/admin/users/{$mitra->id}/toggle-status", [
                'is_active' => 0,
                'suspend_reason' => config('suspend.reasons_by_role.mitra')[3],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $mitra->refresh();
        $this->assertFalse($mitra->is_active);
        $this->assertFalse((bool) $mitra->is_online);
        $this->assertSame(0, $mitra->tokens()->count());

        // Token lama tidak berlaku lagi (401) saat dipanggil sebagai klien API terpisah
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mitra/earnings')
            ->assertStatus(401);

        // Tidak muncul pada sebaran montir Overview maupun API polling
        $sebaran = $this->actingAs($admin, 'web')
            ->getJson('/admin/montir-sebaran')
            ->assertOk();

        $this->assertNotContains(
            $mitra->id,
            collect($sebaran->json('data'))->pluck('id')->all()
        );
    }

    public function test_inactive_user_and_inactive_admin_are_blocked_by_middleware(): void
    {
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $token = $user->createToken('mobile')->plainTextToken;
        $user->update(['is_active' => false]);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/service-requests')
            ->assertStatus(403);

        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $admin->update(['is_active' => false]);

        $this->actingAs($admin, 'web')
            ->get('/admin/overview')
            ->assertRedirect(route('admin.login'))
            ->assertSessionHas('error');

        $this->assertGuest('web');
    }

    public function test_user_management_uses_two_statuses_active_and_suspended(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $legacyInactive = User::factory()->create([
            'role' => 'user',
            'is_active' => false,
            'suspend_reason' => null,
        ]);
        $suspendedWithReason = User::factory()->create([
            'role' => 'user',
            'is_active' => false,
            'suspend_reason' => 'Pelanggaran tarif atau perilaku',
        ]);

        // Filter status=suspended menampilkan semua akun is_active=false (termasuk data lama tanpa suspend_reason)
        $this->actingAs($admin, 'web')
            ->get(route('admin.users.index', ['status' => 'suspended']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->missing('counts.inactive')
                ->where('counts.suspended', User::whereIn('role', ['user', 'mitra'])->where('is_active', false)->count())
                ->where('users.data', fn ($rows) => collect($rows)->pluck('id')->contains($legacyInactive->id)
                    && collect($rows)->pluck('id')->contains($suspendedWithReason->id))
            );

        // Filter status=1 hanya menampilkan akun aktif
        $this->actingAs($admin, 'web')
            ->get(route('admin.users.index', ['status' => '1']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->where('users.data', fn ($rows) => collect($rows)->every(fn ($row) => $row['is_active'] === true))
            );

        // Pastikan SPA hanya merender 2 status (Aktif & Suspended) tanpa opsi Nonaktif / Akun Dinonaktifkan
        $indexVue = file_get_contents(resource_path('js/pages/Admin/Users/Index.vue'));
        $showVue = file_get_contents(resource_path('js/pages/Admin/Users/Show.vue'));
        $this->assertStringNotContainsString('Akun Dinonaktifkan', $indexVue);
        $this->assertStringNotContainsString('>Nonaktif<', $indexVue);
        $this->assertStringNotContainsString("'Nonaktif'", $indexVue);
        $this->assertStringNotContainsString("'Nonaktif'", $showVue);
    }
}
