<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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

        $expectedTotalAmount = (float) Payment::sum('amount');
        $expectedPlatformFee = (float) Payment::sum('platform_fee');
        $expectedMitraEarnings = (float) Payment::sum('mitra_earnings');
        $expectedCount = Payment::count();

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('summary.totalNominal', fn ($val) => abs((float) $val - $expectedTotalAmount) < 0.01)
                ->where('summary.totalPlatformFee', fn ($val) => abs((float) $val - $expectedPlatformFee) < 0.01)
                ->where('summary.totalMitraEarnings', fn ($val) => abs((float) $val - $expectedMitraEarnings) < 0.01)
                ->where('summary.totalTransaksi', $expectedCount)
            );
    }

    public function test_date_filter_is_inclusive_at_both_ends()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $todayStr = Carbon::today()->toDateString();

        $response = $this->actingAs($admin, 'web')->get("/admin/transaksi?start_date={$todayStr}&end_date={$todayStr}");

        $todayPayments = Payment::whereDate('created_at', Carbon::today())->get();

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('filters.start_date', $todayStr)
                ->where('filters.end_date', $todayStr)
                ->where('payments.data', function ($rows) use ($todayPayments) {
                    $codes = collect($rows)->pluck('service_code')->all();
                    foreach ($todayPayments as $payment) {
                        if (! in_array($payment->serviceRequest->service_code, $codes, true)) {
                            return false;
                        }
                    }

                    return ! in_array('MGN-20261018-0001', $codes, true);
                })
            );

        $yesterdayStr = Carbon::yesterday()->toDateString();
        $inclusiveResponse = $this->actingAs($admin, 'web')->get("/admin/transaksi?start_date={$yesterdayStr}&end_date={$todayStr}");
        $inclusiveResponse->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('payments.data', function ($rows) {
                    $codes = collect($rows)->pluck('service_code')->all();

                    return in_array('MGN-20261018-0001', $codes, true)
                        && in_array('MGN-20261019-0001', $codes, true);
                })
            );
    }

    public function test_filter_by_status_and_method()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi?status=paid&method=qris');

        $qrisPaidPayments = Payment::where('payment_status', 'paid')->where('payment_method', 'qris')->get();
        $transferPayment = Payment::where('payment_method', 'transfer_bank')->first();

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('filters.status', 'paid')
                ->where('filters.method', 'qris')
                ->where('payments.data', function ($rows) use ($qrisPaidPayments, $transferPayment) {
                    $codes = collect($rows)->pluck('service_code')->all();
                    foreach ($qrisPaidPayments as $p) {
                        if (! in_array($p->serviceRequest->service_code, $codes, true)) {
                            return false;
                        }
                    }
                    if ($transferPayment && in_array($transferPayment->serviceRequest->service_code, $codes, true)) {
                        return false;
                    }

                    return true;
                })
            );
    }

    public function test_admin_can_search_transactions_by_code_or_user_name()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi?search=MGN-20261019-0001');
        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('filters.search', 'MGN-20261019-0001')
                ->where('payments.data', fn ($rows) => collect($rows)->pluck('service_code')->contains('MGN-20261019-0001'))
            );

        $responseNotFound = $this->actingAs($admin, 'web')->get('/admin/transaksi?search=NONEXISTENTCODE999');
        $responseNotFound->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->has('payments.data', 0)
            );
    }

    public function test_anomaly_detection_flags_inconsistent_transactions()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $payment = Payment::first();
        $payment->platform_fee = 0;
        $payment->save();

        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi');
        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('summary.anomalyCount', fn ($count) => $count >= 1)
                ->where('payments.data', function ($rows) use ($payment) {
                    $row = collect($rows)->firstWhere('id', $payment->id);

                    return $row && $row['is_anomaly'] === true;
                })
            );
    }

    public function test_filter_by_mitra_bengkel()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('role', 'mitra')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi?mitra_id=' . $mitra->id);

        $mitraPayments = Payment::whereHas('serviceRequest', function ($q) use ($mitra) {
            $q->where('mitra_id', $mitra->id);
        })->get();

        $otherPayment = Payment::whereHas('serviceRequest', function ($q) use ($mitra) {
            $q->where('mitra_id', '!=', $mitra->id);
        })->first();

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('filters.mitra_id', (string) $mitra->id)
                ->where('payments.data', function ($rows) use ($mitraPayments, $otherPayment) {
                    $codes = collect($rows)->pluck('service_code')->all();
                    foreach ($mitraPayments as $p) {
                        if (! in_array($p->serviceRequest->service_code, $codes, true)) {
                            return false;
                        }
                    }
                    if ($otherPayment && in_array($otherPayment->serviceRequest->service_code, $codes, true)) {
                        return false;
                    }

                    return true;
                })
            );
    }
}
