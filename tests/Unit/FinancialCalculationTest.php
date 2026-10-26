<?php

namespace Tests\Unit;

use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\FinancialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialCalculationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Uji penyimpanan Payment ke database yang secara otomatis menghitung dan menyimpan
     * platform_fee (10%) dan mitra_earnings (90%) via model Payment & FinancialService.
     */
    public function test_payment_creation_automatically_calculates_and_persists_split_in_database(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $vehicle = \App\Models\Vehicle::create([
            'user_id' => $user->id,
            'plate' => 'H 1234 TST',
            'name' => 'Honda Vario 160',
        ]);

        $serviceRequest = ServiceRequest::create([
            'service_code' => 'MGN-20261019-9001',
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Jl. Pemuda No. 1, Semarang',
            'pickup_latitude' => -6.98000000,
            'pickup_longitude' => 110.42000000,
            'call_fee' => 15000.00,
            'service_fee' => 35000.00,
            'total_amount' => 50000.00,
        ]);

        // Simpan payment hanya dengan memberikan nominal total tagihan (amount)
        $payment = Payment::create([
            'service_request_id' => $serviceRequest->id,
            'payment_method' => 'qris',
            'payment_status' => 'paid',
            'amount' => 50000.00,
        ]);

        // Muat ulang langsung dari database baris hasil simpan
        $savedPayment = Payment::find($payment->id);

        $this->assertNotNull($savedPayment);
        $this->assertEquals(5000.00, (float) $savedPayment->platform_fee);
        $this->assertEquals(45000.00, (float) $savedPayment->mitra_earnings);
        $this->assertEquals(50000.00, (float) ($savedPayment->platform_fee + $savedPayment->mitra_earnings));
        $this->assertFalse($savedPayment->isAnomaly());

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'amount' => '50000.00',
            'platform_fee' => '5000.00',
            'mitra_earnings' => '45000.00',
        ]);
    }

    /**
     * Uji penyimpanan nilai custom dengan anomali formula tetap tersimpan dan ditandai oleh isAnomaly().
     */
    public function test_payment_creation_preserves_custom_anomaly_and_flags_it(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $vehicle = \App\Models\Vehicle::create([
            'user_id' => $user->id,
            'plate' => 'H 5678 TST',
            'name' => 'Yamaha NMAX',
        ]);

        $serviceRequest = ServiceRequest::create([
            'service_code' => 'MGN-20261019-9002',
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'aki_mati',
            'pickup_address' => 'Jl. Pandanaran No. 10, Semarang',
            'pickup_latitude' => -6.98500000,
            'pickup_longitude' => 110.42200000,
            'call_fee' => 20000.00,
            'service_fee' => 80000.00,
            'total_amount' => 100000.00,
        ]);

        // Sengaja simpan payment dengan fee menyimpang
        $payment = Payment::create([
            'service_request_id' => $serviceRequest->id,
            'payment_method' => 'transfer_bank',
            'payment_status' => 'paid',
            'amount' => 100000.00,
            'platform_fee' => 5000.00, // Seharusnya 10000.00
            'mitra_earnings' => 95000.00,
        ]);

        $freshPayment = $payment->fresh();
        $this->assertEquals(5000.00, (float) $freshPayment->platform_fee);
        $this->assertTrue($freshPayment->isAnomaly());
    }

    /**
     * Uji unit method murni FinancialService untuk ketepatan formula dan desimal.
     */
    public function test_financial_service_unit_methods(): void
    {
        $oddAmount = 87550.00;
        $split = FinancialService::splitPayment($oddAmount);

        $this->assertSame(8755.00, $split['platform_fee']);
        $this->assertSame(78795.00, $split['mitra_earnings']);
        $this->assertSame($oddAmount, $split['platform_fee'] + $split['mitra_earnings']);
    }
}
