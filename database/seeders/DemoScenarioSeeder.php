<?php

namespace Database\Seeders;

use App\Models\Payment;
use App\Models\Review;
use App\Models\ServiceItem;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use App\Services\FinancialService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoScenarioSeeder extends Seeder
{
    /**
     * Jalankan seeder skenario demo untuk pengujian modul admin.
     * Menggunakan model Eloquent dan FinancialService::splitPayment().
     * Dibuat sepenuhnya idempoten (bisa dijalankan berkali-kali tanpa duplikasi data).
     */
    public function run(): void
    {
        $baseDate = Carbon::now()->subDays(10);

        // -------------------------------------------------------------
        // 1. Akun Pengguna & Kendaraan Demo
        // -------------------------------------------------------------
        $demoUser = User::updateOrCreate(
            ['email' => 'demo.user@mogokin.id'],
            [
                'name' => 'Bintang Pratama',
                'password' => Hash::make('password123'),
                'role' => 'user',
                'phone' => '081299881122',
                'is_active' => true,
                'is_online' => false,
            ]
        );

        $demoVehicle = Vehicle::updateOrCreate(
            ['plate' => 'H 1122 DM'],
            [
                'user_id' => $demoUser->id,
                'name' => 'Yamaha Aerox 155 Connected',
                'color' => 'Hitam Doff',
                'is_primary' => true,
            ]
        );

        // -------------------------------------------------------------
        // 2. Bengkel 1: Terverifikasi (Approved)
        // -------------------------------------------------------------
        $bengkelApproved = User::updateOrCreate(
            ['email' => 'demo.mitra.approved@mogokin.id'],
            [
                'name' => 'Bambang Sudiro',
                'password' => Hash::make('password123'),
                'role' => 'mitra',
                'phone' => '081388776655',
                'workshop_name' => 'Bengkel Demo Presisi',
                'workshop_address' => 'Jl. MT Haryono No. 15, Semarang',
                'latitude' => -6.98500000,
                'longitude' => 110.42800000,
                'is_active' => true,
                'is_online' => false, // false agar tidak mengubah montir siaga online overview
            ]
        );

        Verification::updateOrCreate(
            ['id_card_number' => '3374090101910001'],
            [
                'user_id' => $bengkelApproved->id,
                'id_card_photo' => 'verifications/demo_ktp_bambang.jpg',
                'workshop_photo' => 'verifications/demo_bengkel_presisi.jpg',
                'business_permit' => 'verifications/demo_nib_presisi.pdf',
                'mechanic_certificate' => 'verifications/demo_cert_bambang.pdf',
                'verification_status' => 'approved',
                'rejection_reason' => null,
                'verified_at' => $baseDate->copy()->subDays(2),
            ]
        );

        // -------------------------------------------------------------
        // 3. Bengkel 2: Menunggu Persetujuan / ACC (Pending)
        // -------------------------------------------------------------
        $bengkelPending = User::updateOrCreate(
            ['email' => 'demo.mitra.pending@mogokin.id'],
            [
                'name' => 'Cahyo Utomo',
                'password' => Hash::make('password123'),
                'role' => 'mitra',
                'phone' => '081399001122',
                'workshop_name' => 'Bengkel Demo Cahyo Motor',
                'workshop_address' => 'Jl. Veteran No. 40, Semarang',
                'latitude' => -6.99100000,
                'longitude' => 110.41500000,
                'is_active' => false,
                'is_online' => false,
            ]
        );

        Verification::updateOrCreate(
            ['id_card_number' => '3374090202920002'],
            [
                'user_id' => $bengkelPending->id,
                'id_card_photo' => 'verifications/demo_ktp_cahyo.jpg',
                'workshop_photo' => 'verifications/demo_bengkel_cahyo.jpg',
                'business_permit' => null,
                'mechanic_certificate' => null,
                'verification_status' => 'pending',
                'rejection_reason' => null,
                'verified_at' => null,
            ]
        );

        // -------------------------------------------------------------
        // 4. Tiga Order Demo dengan Status Berbeda
        //    (Order 1: diterima, Order 2: menuju_lokasi, Order 3: selesai lengkap dengan payment & review)
        // -------------------------------------------------------------

        // Order 1: Status 'diterima'
        $order1 = ServiceRequest::updateOrCreate(
            ['service_code' => 'DEMO-SRV-001'],
            [
                'user_id' => $demoUser->id,
                'mitra_id' => $bengkelApproved->id,
                'vehicle_id' => $demoVehicle->id,
                'problem_type' => 'ban_bocor',
                'problem_description' => 'Ban belakang bocor di dekat Simpang Lima',
                'problem_photo' => null,
                'diagnosis' => null,
                'inspection_photo' => null,
                'pickup_address' => 'Jl. Pahlawan, Semarang',
                'pickup_latitude' => -6.99200000,
                'pickup_longitude' => 110.42100000,
                'call_fee' => 15000.00,
                'service_fee' => 0.00,
                'total_amount' => 15000.00,
                'created_at' => $baseDate->copy()->setHour(8)->setMinute(0),
                'updated_at' => $baseDate->copy()->setHour(8)->setMinute(15),
            ]
        );

        ServiceStatusLog::where('service_request_id', $order1->id)->update(['is_active' => false]);
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order1->id, 'status' => 'mencari_montir'],
            [
                'is_active' => false,
                'status_at' => $baseDate->copy()->setHour(8)->setMinute(0),
                'notes' => 'Mencari montir demo',
            ]
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order1->id, 'status' => 'diterima'],
            [
                'is_active' => true,
                'status_at' => $baseDate->copy()->setHour(8)->setMinute(15),
                'notes' => 'Montir demo menerima order',
            ]
        );

        // Order 2: Status 'menuju_lokasi'
        $order2 = ServiceRequest::updateOrCreate(
            ['service_code' => 'DEMO-SRV-002'],
            [
                'user_id' => $demoUser->id,
                'mitra_id' => $bengkelApproved->id,
                'vehicle_id' => $demoVehicle->id,
                'problem_type' => 'aki_mati',
                'problem_description' => 'Motor mogok aki tekor tidak bisa distarter',
                'problem_photo' => null,
                'diagnosis' => null,
                'inspection_photo' => null,
                'pickup_address' => 'Jl. Pandanaran No. 20, Semarang',
                'pickup_latitude' => -6.98800000,
                'pickup_longitude' => 110.42300000,
                'call_fee' => 20000.00,
                'service_fee' => 0.00,
                'total_amount' => 20000.00,
                'created_at' => $baseDate->copy()->setHour(9)->setMinute(0),
                'updated_at' => $baseDate->copy()->setHour(9)->setMinute(20),
            ]
        );

        ServiceStatusLog::where('service_request_id', $order2->id)->update(['is_active' => false]);
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order2->id, 'status' => 'mencari_montir'],
            [
                'is_active' => false,
                'status_at' => $baseDate->copy()->setHour(9)->setMinute(0),
                'notes' => 'Mencari montir',
            ]
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order2->id, 'status' => 'diterima'],
            [
                'is_active' => false,
                'status_at' => $baseDate->copy()->setHour(9)->setMinute(10),
                'notes' => 'Montir menerima order',
            ]
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order2->id, 'status' => 'menuju_lokasi'],
            [
                'is_active' => true,
                'status_at' => $baseDate->copy()->setHour(9)->setMinute(20),
                'notes' => 'Montir sedang menuju lokasi pelanggan',
            ]
        );

        // Order 3: Status 'selesai' lengkap dengan Payment split & Review
        $order3 = ServiceRequest::updateOrCreate(
            ['service_code' => 'DEMO-SRV-003'],
            [
                'user_id' => $demoUser->id,
                'mitra_id' => $bengkelApproved->id,
                'vehicle_id' => $demoVehicle->id,
                'problem_type' => 'lainnya',
                'problem_description' => 'Rantai motor putus di tanjakan Gombel',
                'problem_photo' => 'problems/demo_rantai.jpg',
                'diagnosis' => 'Rantai aus dan putus, diganti rantai baru + sambungan',
                'inspection_photo' => 'inspections/demo_rantai_baru.jpg',
                'pickup_address' => 'Jl. Setiabudi No. 10, Gombel, Semarang',
                'pickup_latitude' => -7.02500000,
                'pickup_longitude' => 110.42200000,
                'call_fee' => 20000.00,
                'service_fee' => 130000.00,
                'total_amount' => 150000.00,
                'created_at' => $baseDate->copy()->setHour(10)->setMinute(0),
                'updated_at' => $baseDate->copy()->setHour(11)->setMinute(30),
            ]
        );

        ServiceItem::updateOrCreate(
            ['service_request_id' => $order3->id, 'item_name' => 'Rantai Motor Heavy Duty 428'],
            [
                'item_price' => 110000.00,
                'quantity' => 1,
                'subtotal' => 110000.00,
            ]
        );
        ServiceItem::updateOrCreate(
            ['service_request_id' => $order3->id, 'item_name' => 'Jasa Pasang & Setel Rantai'],
            [
                'item_price' => 20000.00,
                'quantity' => 1,
                'subtotal' => 20000.00,
            ]
        );

        ServiceStatusLog::where('service_request_id', $order3->id)->update(['is_active' => false]);
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'mencari_montir'],
            ['is_active' => false, 'status_at' => $baseDate->copy()->setHour(10)->setMinute(0), 'notes' => 'Mencari montir']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'diterima'],
            ['is_active' => false, 'status_at' => $baseDate->copy()->setHour(10)->setMinute(10), 'notes' => 'Order diambil']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'menuju_lokasi'],
            ['is_active' => false, 'status_at' => $baseDate->copy()->setHour(10)->setMinute(25), 'notes' => 'Menuju ke tanjakan Gombel']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'tiba'],
            ['is_active' => false, 'status_at' => $baseDate->copy()->setHour(10)->setMinute(50), 'notes' => 'Tiba di lokasi motor mogok']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'inspeksi'],
            ['is_active' => false, 'status_at' => $baseDate->copy()->setHour(11)->setMinute(0), 'notes' => 'Pemasangan rantai baru selesai']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'menunggu_pembayaran'],
            ['is_active' => false, 'status_at' => $baseDate->copy()->setHour(11)->setMinute(20), 'notes' => 'Menunggu pembayaran QRIS']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'selesai'],
            ['is_active' => true, 'status_at' => $baseDate->copy()->setHour(11)->setMinute(30), 'notes' => 'Servis tuntas & lunas']
        );

        // Pembagian transaksi via FinancialService::splitPayment()
        $split = FinancialService::splitPayment(150000.00);

        Payment::updateOrCreate(
            ['service_request_id' => $order3->id],
            [
                'payment_method' => 'qris',
                'payment_status' => 'paid',
                'amount' => $split['amount'],
                'platform_fee' => $split['platform_fee'],
                'mitra_earnings' => $split['mitra_earnings'],
                'paid_at' => $baseDate->copy()->setHour(11)->setMinute(30),
                'created_at' => $baseDate->copy()->setHour(10)->setMinute(0),
                'updated_at' => $baseDate->copy()->setHour(11)->setMinute(30),
            ]
        );

        Review::updateOrCreate(
            ['service_request_id' => $order3->id],
            [
                'user_id' => $demoUser->id,
                'rating' => 5,
                'comment' => 'Penanganan sangat cepat dan tanggap saat rantai putus di tanjakan Gombel!',
            ]
        );

        if (! app()->runningUnitTests()) {
            app(\App\Services\UasMitraAssetSyncService::class)->syncAll();
        }
    }
}
