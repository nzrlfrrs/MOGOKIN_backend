<?php

namespace Tests\Feature;

use App\Models\MitraCommissionInvoice;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use App\Services\CommissionBillingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MitraCommissionBillingTest extends TestCase
{
    use RefreshDatabase;

    private function createPaidOrder(User $customer, User $mitra, Vehicle $vehicle, float $amount, Carbon $paidAt): Payment
    {
        $order = ServiceRequest::create([
            'service_code' => 'MGN-' . strtoupper(uniqid()),
            'user_id' => $customer->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor',
            'pickup_address' => 'Jl. Pemuda Semarang',
            'pickup_latitude' => -6.9825,
            'pickup_longitude' => 110.4091,
            'call_fee' => 5000,
            'service_fee' => $amount - 5000,
            'total_amount' => $amount,
        ]);

        return Payment::create([
            'service_request_id' => $order->id,
            'payment_method' => 'qris',
            'payment_status' => 'paid',
            'amount' => $amount,
            'paid_at' => $paidAt,
        ]);
    }

    public function test_generate_monthly_commission_enforce_overdue_and_admin_approval_lifecycle(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);
        $mitra = User::factory()->create([
            'role' => 'mitra',
            'workshop_name' => 'Bengkel Komisi Hebat',
            'is_active' => true,
            'is_online' => true,
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Honda Beat',
            'plate' => 'H 1234 AB',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);

        $this->createPaidOrder($customer, $mitra, $vehicle, 100000, Carbon::create(2026, 10, 12, 10, 0, 0));
        $this->createPaidOrder($customer, $mitra, $vehicle, 50000, Carbon::create(2026, 10, 20, 14, 0, 0));

        $service = app(CommissionBillingService::class);
        $generated = $service->generateForMonth('2026-10');
        $this->assertSame(1, $generated);

        $invoice = MitraCommissionInvoice::where('mitra_id', $mitra->id)
            ->where('period_month', '2026-10')
            ->firstOrFail();

        $this->assertSame(2, $invoice->total_orders);
        $this->assertEquals(150000.0, (float) $invoice->total_revenue);
        $this->assertEquals(15000.0, (float) $invoice->commission_amount);
        $this->assertSame('2026-11-05', $invoice->due_date->format('Y-m-d'));
        $this->assertSame(MitraCommissionInvoice::STATUS_UNPAID, $invoice->status);

        $overdueCount = $service->enforceOverdue(Carbon::create(2026, 11, 6, 9, 0, 0));
        $this->assertSame(1, $overdueCount);

        $invoice->refresh();
        $mitra->refresh();

        $this->assertSame(MitraCommissionInvoice::STATUS_OVERDUE, $invoice->status);
        $this->assertFalse($mitra->is_active);
        $this->assertFalse($mitra->is_online);
        $this->assertSame(MitraCommissionInvoice::OVERDUE_SUSPEND_REASON, $mitra->suspend_reason);

        Sanctum::actingAs($mitra);

        $this->getJson('/api/mitra/commissions')
            ->assertOk()
            ->assertJsonPath('data.is_overdue_locked', true)
            ->assertJsonPath('data.overdue_count', 1)
            ->assertJsonPath('data.invoices.0.period_month', '2026-10');

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $this->postJson("/api/mitra/commissions/{$invoice->id}/proof", [
            'proof' => UploadedFile::fake()->createWithContent('bukti-transfer.png', $pngBytes),
        ])
            ->assertOk()
            ->assertJsonPath('data.status', MitraCommissionInvoice::STATUS_PENDING_REVIEW);

        $invoice->refresh();
        $this->assertNotNull($invoice->payment_proof);
        Storage::disk('local')->assertExists($invoice->payment_proof);

        $this->actingAs($admin)
            ->get(route('admin.komisi.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Commissions/Index')
                ->has('invoices.data', 1)
            );

        $this->actingAs($admin)
            ->post(route('admin.komisi.approve', $invoice->id))
            ->assertRedirect(route('admin.komisi.index'));

        $invoice->refresh();
        $mitra->refresh();

        $this->assertSame(MitraCommissionInvoice::STATUS_PAID, $invoice->status);
        $this->assertNotNull($invoice->paid_at);
        $this->assertTrue($mitra->is_active);
        $this->assertNull($mitra->suspend_reason);
    }

    public function test_mitra_with_overdue_invoice_cannot_go_online_and_duplicate_nik_is_rejected(): void
    {
        Storage::fake('local');

        $mitraOverdue = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => false,
        ]);

        MitraCommissionInvoice::create([
            'mitra_id' => $mitraOverdue->id,
            'period_month' => '2026-09',
            'total_orders' => 3,
            'total_revenue' => 200000,
            'commission_amount' => 20000,
            'due_date' => '2026-10-05',
            'status' => MitraCommissionInvoice::STATUS_OVERDUE,
        ]);

        Verification::create([
            'user_id' => $mitraOverdue->id,
            'id_card_number' => '3374011234567890',
            'id_card_photo' => 'verifications/existing.jpg',
            'workshop_photo' => 'verifications/workshop.jpg',
            'verification_status' => 'approved',
        ]);

        Sanctum::actingAs($mitraOverdue);

        $this->patchJson('/api/mitra/status', ['is_online' => true])
            ->assertForbidden()
            ->assertJsonPath('code', 'commission_overdue');

        $mitraBaru = User::factory()->create(['role' => 'mitra', 'is_active' => true]);
        Sanctum::actingAs($mitraBaru);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $this->postJson('/api/mitra/documents', [
            'type' => 'id_card',
            'id_card_number' => '3374011234567890',
            'file' => UploadedFile::fake()->createWithContent('ktp-baru.png', $pngBytes),
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id_card_number']);
    }

    public function test_reuploading_commission_proof_deletes_old_file_uses_mime_extension_and_guards_unmanaged_paths(): void
    {
        Storage::fake('local');

        $mitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
        ]);

        $invoice = MitraCommissionInvoice::create([
            'mitra_id' => $mitra->id,
            'period_month' => '2026-11',
            'total_orders' => 2,
            'total_revenue' => 150000,
            'commission_amount' => 15000,
            'due_date' => '2026-12-05',
            'status' => MitraCommissionInvoice::STATUS_UNPAID,
        ]);

        Sanctum::actingAs($mitra);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        // Unggah pertama: nama file klien .jpeg namun MIME image/png asli -> ekstensi wajib ikut MIME (.png).
        $this->postJson("/api/mitra/commissions/{$invoice->id}/proof", [
            'proof' => UploadedFile::fake()
                ->createWithContent('bukti-pertama.jpeg', $pngBytes)
                ->mimeType('image/png'),
        ])->assertOk();

        $invoice->refresh();
        $firstPath = $invoice->payment_proof;
        $this->assertNotNull($firstPath);
        $this->assertStringStartsWith('commission_proofs/', $firstPath);
        $this->assertStringEndsWith('.png', $firstPath);
        Storage::disk('local')->assertExists($firstPath);

        // Unggah ulang (re-upload): file baru tersimpan dan file lama terhapus.
        $this->postJson("/api/mitra/commissions/{$invoice->id}/proof", [
            'proof' => UploadedFile::fake()->createWithContent('bukti-kedua.png', $pngBytes),
        ])->assertOk();

        $invoice->refresh();
        $secondPath = $invoice->payment_proof;
        $this->assertNotNull($secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);

        // Guard prefix aman: path di luar commission_proofs/ atau mengandung '..' tidak boleh terhapus.
        Storage::disk('local')->put('outside/keep.png', $pngBytes);
        $invoice->update(['payment_proof' => 'commission_proofs/../outside/keep.png']);

        $this->postJson("/api/mitra/commissions/{$invoice->id}/proof", [
            'proof' => UploadedFile::fake()->createWithContent('bukti-ketiga.png', $pngBytes),
        ])->assertOk();

        Storage::disk('local')->assertExists('outside/keep.png');
    }

    public function test_upload_commission_proof_rolls_back_stored_file_when_db_update_fails(): void
    {
        Storage::fake('local');

        $mitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
        ]);

        $existingPath = 'commission_proofs/existing_proof.png';
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Storage::disk('local')->put($existingPath, $pngBytes);

        $invoice = MitraCommissionInvoice::create([
            'mitra_id' => $mitra->id,
            'period_month' => '2026-11',
            'total_orders' => 1,
            'total_revenue' => 100000,
            'commission_amount' => 10000,
            'due_date' => '2026-12-05',
            'status' => MitraCommissionInvoice::STATUS_UNPAID,
            'payment_proof' => $existingPath,
        ]);

        Sanctum::actingAs($mitra);

        MitraCommissionInvoice::updating(function (): void {
            throw new \RuntimeException('Simulated DB update failure');
        });

        try {
            $this->postJson("/api/mitra/commissions/{$invoice->id}/proof", [
                'proof' => UploadedFile::fake()->createWithContent('bukti-gagal.png', $pngBytes),
            ])->assertStatus(500);
        } finally {
            MitraCommissionInvoice::flushEventListeners();
        }

        // File baru wajib di-rollback (tidak ada orphan), sedangkan file lama tetap utuh.
        $this->assertSame([$existingPath], Storage::disk('local')->files('commission_proofs'));
        Storage::disk('local')->assertExists($existingPath);
    }
}
