<?php

namespace Tests\Feature;

use App\Models\AdminActivityLog;
use App\Models\User;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_approve_and_reject_record_admin_activity_logs(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $mitra = User::factory()->create([
            'role' => 'mitra',
            'workshop_name' => 'Bengkel Audit Jaya',
            'is_active' => false,
        ]);

        $verification = Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => '3374010101010001',
            'id_card_photo' => 'verifications/ktp.jpg',
            'workshop_photo' => 'verifications/workshop.jpg',
            'verification_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.bengkel.approve', $verification->id))
            ->assertRedirect(route('admin.bengkel.show', $verification->id));

        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_id' => $admin->id,
            'action' => 'verification.approved',
            'target_type' => 'verification',
            'target_id' => $verification->id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.bengkel.reject', $verification->id), [
                'rejection_reason' => 'Foto KTP buram dan tidak terbaca',
            ])
            ->assertRedirect(route('admin.bengkel.show', $verification->id));

        $rejectLog = AdminActivityLog::where('action', 'verification.rejected')->first();
        $this->assertNotNull($rejectLog);
        $this->assertSame($admin->id, $rejectLog->admin_id);
        $this->assertSame('Foto KTP buram dan tidak terbaca', $rejectLog->metadata['reason'] ?? null);
    }

    public function test_user_suspend_activate_and_delete_record_admin_activity_logs(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create([
            'role' => 'user',
            'name' => 'Target Audit',
            'email' => 'target-audit@mogokin.test',
            'is_active' => true,
        ]);

        $reason = config('suspend.reasons')[0];

        $this->actingAs($admin)
            ->patch(route('admin.users.toggle-status', $target->id), [
                'is_active' => false,
                'suspend_reason' => $reason,
                'suspend_note' => 'Pelanggaran berulang',
            ])
            ->assertRedirect();

        $suspendLog = AdminActivityLog::where('action', 'user.suspended')->first();
        $this->assertNotNull($suspendLog);
        $this->assertSame($target->id, $suspendLog->target_id);
        $this->assertStringContainsString('Pelanggaran berulang', (string) ($suspendLog->metadata['reason'] ?? ''));

        $this->actingAs($admin)
            ->patch(route('admin.users.toggle-status', $target->id), [
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_id' => $admin->id,
            'action' => 'user.activated',
            'target_type' => 'user',
            'target_id' => $target->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $target->id))
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_id' => $admin->id,
            'action' => 'user.deleted',
            'target_type' => 'user',
            'target_id' => $target->id,
        ]);
    }

    public function test_admin_can_view_and_filter_activity_logs_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $nonAdmin = User::factory()->create(['role' => 'user']);

        AdminActivityLog::record(
            action: 'verification.approved',
            targetType: 'verification',
            targetId: 10,
            targetLabel: 'Bengkel Maju (maju@test.id)',
            metadata: ['workshop_name' => 'Bengkel Maju'],
            adminId: $admin->id,
        );

        AdminActivityLog::record(
            action: 'user.suspended',
            targetType: 'user',
            targetId: 20,
            targetLabel: 'User Bandel (bandel@test.id)',
            metadata: ['reason' => 'Spam order'],
            adminId: $admin->id,
        );

        $this->actingAs($nonAdmin)
            ->get(route('admin.aktivitas.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.aktivitas.index', ['action' => 'user.suspended']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/ActivityLogs/Index')
                ->has('logs.data', 1)
                ->where('logs.data.0.action', 'user.suspended')
                ->where('filters.action', 'user.suspended')
            );
    }
}
