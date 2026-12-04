<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTransactionExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_export_filtered_transactions_as_csv(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $paidPayment = Payment::with('serviceRequest')
            ->where('payment_status', 'paid')
            ->firstOrFail();
        $unpaidPayment = Payment::with('serviceRequest')
            ->where('payment_status', '!=', 'paid')
            ->firstOrFail();

        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi/export-csv?status=paid');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Kode Order', $csv);
        $this->assertStringContainsString($paidPayment->serviceRequest->service_code, $csv);
        $this->assertStringNotContainsString($unpaidPayment->serviceRequest->service_code, $csv);
    }

    public function test_admin_can_open_print_report(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $paidPayment = Payment::with('serviceRequest')
            ->where('payment_status', 'paid')
            ->firstOrFail();
        $unpaidPayment = Payment::with('serviceRequest')
            ->where('payment_status', '!=', 'paid')
            ->firstOrFail();

        $response = $this->actingAs($admin, 'web')->get('/admin/transaksi/print?status=paid');

        $response->assertOk();
        $response->assertSee('Laporan Transaksi');
        $response->assertSee($paidPayment->serviceRequest->service_code);
        $response->assertDontSee($unpaidPayment->serviceRequest->service_code);
        $response->assertSee('Platform 10%');
        $response->assertSee('Mitra 90%');
        $response->assertSee('Total Keseluruhan');
        $response->assertSee('alt="Logo MOGOKIN"', false);
        $response->assertSee('data:image/png;base64,', false);
        $response->assertDontSee('M5 24V8h4.6', false);
    }

    public function test_print_report_renders_human_readable_filters_and_method_labels(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $payment = Payment::with('serviceRequest.mitra')
            ->where('payment_status', 'paid')
            ->firstOrFail();

        $payment->update(['payment_method' => 'transfer_bank']);
        $mitra = $payment->serviceRequest->mitra;
        $mitraLabel = $mitra->workshop_name ?: $mitra->name;

        $response = $this->actingAs($admin, 'web')->get(
            '/admin/transaksi/print?status=paid&method=transfer_bank&mitra_id=' . $mitra->id
        );

        $response->assertOk();
        $response->assertSee('Status');
        $response->assertSee('Lunas');
        $response->assertSee('Transfer Bank');
        $response->assertSee($mitraLabel);
        $response->assertDontSee('mitra_id:');
        $response->assertDontSee('>transfer_bank<', false);
    }

    public function test_non_admin_cannot_export_or_print_transactions(): void
    {
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();

        $this->actingAs($user, 'web')
            ->get('/admin/transaksi/export-csv')
            ->assertForbidden();

        $this->actingAs($user, 'web')
            ->get('/admin/transaksi/print')
            ->assertForbidden();
    }
}
