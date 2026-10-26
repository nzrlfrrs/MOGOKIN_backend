<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTransactionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_admin_cannot_access_transactions()
    {
        $user = User::where('email', 'user@mogokin.id')->first();

        $response = $this->actingAs($user, 'web')->get('/admin/transaksi');

        $response->assertStatus(403);
    }

    public function test_admin_can_view_transactions_and_summary_matches_sum_of_rows()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi');

        $response->assertStatus(200);

        // Hitung manual di database
        $expectedTotalAmount = Payment::sum('amount');
        $expectedPlatformFee = Payment::sum('platform_fee');
        $expectedMitraEarnings = Payment::sum('mitra_earnings');
        $expectedCount = Payment::count();

        // Verifikasi angka di view
        $response->assertSee(number_format($expectedTotalAmount, 0, ',', '.'));
        $response->assertSee(number_format($expectedPlatformFee, 0, ',', '.'));
        $response->assertSee(number_format($expectedMitraEarnings, 0, ',', '.'));
        $response->assertSee((string) $expectedCount);
    }

    public function test_date_filter_is_inclusive_at_both_ends()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $todayStr = Carbon::today()->toDateString();

        // Filter dari hari ini sampai hari ini (inklusif)
        $response = $this->actingAs($admin, 'web')->get("/admin/transaksi?start_date={$todayStr}&end_date={$todayStr}");

        $response->assertStatus(200);

        $todayPayments = Payment::whereDate('created_at', Carbon::today())->get();

        foreach ($todayPayments as $payment) {
            $response->assertSee($payment->serviceRequest->service_code);
        }

        // Transaksi kemarin (MGN-20261018-0001) tidak boleh muncul bila filter hanya hari ini
        $response->assertDontSee('MGN-20261018-0001');

        // Jika rentang diperluas dari kemarin sampai hari ini, keduanya harus muncul
        $yesterdayStr = Carbon::yesterday()->toDateString();
        $inclusiveResponse = $this->actingAs($admin, 'web')->get("/admin/transaksi?start_date={$yesterdayStr}&end_date={$todayStr}");
        $inclusiveResponse->assertStatus(200);
        $inclusiveResponse->assertSee('MGN-20261018-0001');
        $inclusiveResponse->assertSee('MGN-20261019-0001');
    }

    public function test_filter_by_status_and_method()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi?status=paid&method=qris');

        $response->assertStatus(200);

        // Hanya transaksi paid ber-metode QRIS yang tampil
        $qrisPaidPayments = Payment::where('payment_status', 'paid')->where('payment_method', 'qris')->get();
        foreach ($qrisPaidPayments as $p) {
            $response->assertSee($p->serviceRequest->service_code);
        }

        // Transaksi metode transfer_bank tidak boleh muncul
        $transferPayment = Payment::where('payment_method', 'transfer_bank')->first();
        if ($transferPayment) {
            $response->assertDontSee($transferPayment->serviceRequest->service_code);
        }
    }

    public function test_admin_can_search_transactions_by_code_or_user_name()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        // Cari kode spesifik
        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi?search=MGN-20261019-0001');
        $response->assertStatus(200);
        $response->assertSee('MGN-20261019-0001');

        // Cari query yang tidak ada
        $responseNotFound = $this->actingAs($admin, 'web')->get('/admin/transaksi?search=NONEXISTENTCODE999');
        $responseNotFound->assertStatus(200);
        $responseNotFound->assertDontSee('MGN-20261019-0001');
    }

    public function test_anomaly_detection_flags_inconsistent_transactions()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        // Buat anomali buatan: ubah platform_fee dari pembayaran pertama menjadi 0 padahal amount > 0
        $payment = Payment::first();
        $payment->platform_fee = 0;
        $payment->save();

        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi');
        $response->assertStatus(200);

        // Harus melihat banner peringatan anomali formula
        $response->assertSee('Peringatan Rekonsiliasi:');
        $response->assertSee('transaksi dengan anomali formula');
        $response->assertSee('Anomali Formula');
    }

    public function test_filter_by_mitra_bengkel()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('role', 'mitra')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi?mitra_id=' . $mitra->id);
        $response->assertStatus(200);

        // Hanya transaksi yang terkait mitra ini yang dihitung & ditampilkan
        $mitraPayments = Payment::whereHas('serviceRequest', function ($q) use ($mitra) {
            $q->where('mitra_id', $mitra->id);
        })->get();

        foreach ($mitraPayments as $p) {
            $response->assertSee($p->serviceRequest->service_code);
        }

        // Transaksi mitra lain (jika ada) tidak boleh ditampilkan
        $otherPayment = Payment::whereHas('serviceRequest', function ($q) use ($mitra) {
            $q->where('mitra_id', '!=', $mitra->id);
        })->first();

        if ($otherPayment) {
            $response->assertDontSee($otherPayment->serviceRequest->service_code);
        }
    }
}


