<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminMetricsAndTimezoneFixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_transaction_table_filter_csv_and_print_use_consistent_asia_jakarta_wib_timezone(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $customer = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $vehicle = Vehicle::where('user_id', $customer->id)->firstOrFail();

        // 2026-11-24 18:30:00 UTC === 2026-11-25 01:30:00 WIB
        $utcTime = Carbon::create(2026, 11, 24, 18, 30, 0, 'UTC');

        $order = ServiceRequest::create([
            'service_code' => 'MGN-WIB-0001',
            'user_id' => $customer->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Simpang Lima Semarang',
            'pickup_latitude' => -6.9897,
            'pickup_longitude' => 110.4229,
            'call_fee' => 5000,
            'service_fee' => 45000,
            'total_amount' => 50000,
        ]);

        $payment = new Payment([
            'service_request_id' => $order->id,
            'payment_method' => 'qris',
            'payment_status' => 'paid',
            'amount' => 50000,
            'platform_fee' => 5000,
            'mitra_earnings' => 45000,
            'paid_at' => $utcTime,
        ]);
        $payment->created_at = $utcTime;
        $payment->updated_at = $utcTime;
        $payment->save();

        // Filter berdasarkan tanggal WIB (2026-11-25) harus menyertakan transaksi 18:30 UTC (01:30 WIB)
        $indexResp = $this->actingAs($admin, 'web')
            ->get('/admin/transaksi?start_date=2026-11-25&end_date=2026-11-25&search=MGN-WIB-0001');

        $indexResp->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('payments.data.0.service_code', 'MGN-WIB-0001')
                ->where('payments.data.0.created_at_date', '25/11/2026')
                ->where('payments.data.0.created_at_time', '01:30')
            );

        $csvResp = $this->actingAs($admin, 'web')
            ->get('/admin/transaksi/export-csv?start_date=2026-11-25&end_date=2026-11-25&search=MGN-WIB-0001');
        $csvResp->assertOk();
        $this->assertStringContainsString('25/11/2026 01:30 WIB', $csvResp->streamedContent());

        $printResp = $this->actingAs($admin, 'web')
            ->get('/admin/transaksi/print?start_date=2026-11-25&end_date=2026-11-25&search=MGN-WIB-0001');
        $printResp->assertOk();
        $printResp->assertSee('25/11/2026 01:30');
    }

    public function test_invalid_query_parameters_and_non_numeric_route_ids_do_not_trigger_500(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();

        $this->actingAs($admin, 'web')
            ->get('/admin/transaksi?start_date=not-a-date&end_date=bad&mitra_id=abc&search[]=arr')
            ->assertOk();

        $this->actingAs($admin, 'web')
            ->get('/admin/transaksi/print?start_date=bad&search[]=arr')
            ->assertOk();

        $this->actingAs($admin, 'web')
            ->get('/admin/users?search[]=arr&status[]=0')
            ->assertOk();

        $this->actingAs($admin, 'web')
            ->get('/admin/bengkel?search[]=arr')
            ->assertOk();

        $this->actingAs($admin, 'web')->get('/admin/orders/abc')->assertNotFound();
        $this->actingAs($admin, 'web')->get('/admin/users/abc')->assertNotFound();
        $this->actingAs($admin, 'web')->get('/admin/bengkel/abc')->assertNotFound();
    }

    public function test_notification_limit_is_clamped_between_1_and_500(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();

        $this->actingAs($admin, 'web')
            ->get('/admin/notifikasi?limit=-1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notifications/Index')
                ->where('limit', 1)
                ->has('logs', 1)
            );

        $this->actingAs($admin, 'web')
            ->get('/admin/notifikasi?limit=9999')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notifications/Index')
                ->where('limit', 500)
            );

        $this->actingAs($admin, 'web')
            ->get('/admin/notifikasi?limit=abc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notifications/Index')
                ->where('limit', 100)
            );
    }

    public function test_overview_week_period_does_not_double_count_day_minus_7(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $customer = User::where('email', 'user@mogokin.id')->firstOrFail();
        $vehicle = Vehicle::where('user_id', $customer->id)->firstOrFail();

        $beforeResp = $this->actingAs($admin, 'web')->get('/admin/overview?period=week');
        $beforeProps = $beforeResp->viewData('page')['props'];
        $baseOrderCount = $beforeProps['orderCount'];
        $baseDelta = $beforeProps['orderDelta'];

        // Order tepat di hari -7 (periode lalu) hanya menambah prevOrderCount, bukan orderCount
        $sevenDaysAgo = Carbon::now()->subDays(7)->setTime(12, 0, 0);
        $order = new ServiceRequest([
            'service_code' => 'MGN-WEEK-7',
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'aki_mati',
            'pickup_address' => 'Semarang Barat',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.40,
            'call_fee' => 5000,
            'service_fee' => 0,
            'total_amount' => 5000,
        ]);
        $order->created_at = $sevenDaysAgo;
        $order->updated_at = $sevenDaysAgo;
        $order->save();

        $this->actingAs($admin, 'web')
            ->get('/admin/overview?period=week')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Overview')
                ->where('orderCount', $baseOrderCount)
                ->where('orderDelta', $baseDelta - 1)
            );
    }

    public function test_verification_earnings_exclude_unpaid_and_user_metrics_match_filters(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $customer = User::where('email', 'user@mogokin.id')->firstOrFail();
        $vehicle = Vehicle::where('user_id', $customer->id)->firstOrFail();
        $verification = $mitra->latestVerification;

        $expectedPaidEarnings = (float) Payment::where('payment_status', 'paid')
            ->whereHas('serviceRequest', fn ($q) => $q->where('mitra_id', $mitra->id))
            ->sum('mitra_earnings');

        // Tambah payment pending yang tidak boleh ikut dihitung ke totalEarnings mitra
        $unpaidOrder = ServiceRequest::create([
            'service_code' => 'MGN-UNPAID-1',
            'user_id' => $customer->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'mesin_mogok',
            'pickup_address' => 'Tembalang',
            'pickup_latitude' => -7.05,
            'pickup_longitude' => 110.44,
            'call_fee' => 5000,
            'service_fee' => 95000,
            'total_amount' => 100000,
        ]);
        Payment::create([
            'service_request_id' => $unpaidOrder->id,
            'payment_method' => 'qris',
            'payment_status' => 'pending',
            'amount' => 100000,
            'platform_fee' => 10000,
            'mitra_earnings' => 90000,
        ]);

        $this->actingAs($admin, 'web')
            ->get("/admin/bengkel/{$verification->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Show')
                ->where('summary.totalEarnings', fn ($val) => abs((float) $val - $expectedPaidEarnings) < 0.01)
            );

        // Hitung ulasan diterima mitra di Users/Show harus cocok dengan jumlah review order mitra
        $expectedMitraReviewCount = Review::whereHas('serviceRequest', fn ($q) => $q->where('mitra_id', $mitra->id))->count();
        $this->assertGreaterThan(0, $expectedMitraReviewCount);

        $this->actingAs($admin, 'web')
            ->get("/admin/users/{$mitra->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Show')
                ->where('user.reviews_count', $expectedMitraReviewCount)
            );

        $beforeInactive = User::whereIn('role', ['user', 'mitra'])->where('is_active', false)->whereNull('suspend_reason')->count();
        $beforeSuspended = User::whereIn('role', ['user', 'mitra'])->where('is_active', false)->whereNotNull('suspend_reason')->count();

        // counts.inactive hanya menghitung non-suspended (whereNull('suspend_reason')) agar cocok dengan status=0
        $customer->update([
            'is_active' => false,
            'suspend_reason' => 'Pelanggaran tarif atau perilaku',
        ]);

        $this->actingAs($admin, 'web')
            ->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->where('counts.inactive', $beforeInactive)
                ->where('counts.suspended', $beforeSuspended + 1)
            );
    }

    public function test_admin_css_and_vue_spa_fixes_are_in_place(): void
    {
        $css = file_get_contents(resource_path('css/admin.css'));
        $this->assertStringContainsString('.btn-success', $css);
        $this->assertStringContainsString('.btn-danger', $css);

        $txVue = file_get_contents(resource_path('js/pages/Admin/Transactions/Index.vue'));
        $this->assertStringContainsString('props.filters?.start_date', $txVue);

        $verShowVue = file_get_contents(resource_path('js/pages/Admin/Verifications/Show.vue'));
        $this->assertStringNotContainsString('resetSlaTimer', $verShowVue);

        $overviewVue = file_get_contents(resource_path('js/pages/Admin/Overview.vue'));
        $this->assertStringContainsString('markersLayer = null;', $overviewVue);
        $this->assertStringContainsString('() => props.montirList', $overviewVue);
    }
}
