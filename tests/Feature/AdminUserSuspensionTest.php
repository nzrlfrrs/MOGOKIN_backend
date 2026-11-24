<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->actingAs($admin, 'web')
            ->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->where('suspendReasons', config('suspend.reasons'))
                ->has('users.data')
            );

        $this->actingAs($admin, 'web')
            ->get("/admin/users/{$user->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Show')
                ->where('user.id', $user->id)
                ->where('user.name', $user->name)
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
}
