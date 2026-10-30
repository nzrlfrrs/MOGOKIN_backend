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
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // -------------------------------------------------------------
        // 1. Akun Pengguna (Users)
        // -------------------------------------------------------------

        // 1a. User Pengendara Utama (Jizdan)
        $user1 = User::updateOrCreate(
            ['email' => 'user@mogokin.id'],
            [
                'name' => 'Jizdan Fahrezi',
                'password' => Hash::make('password123'),
                'role' => 'user',
                'phone' => '081234567890',
                'is_active' => true,
                'is_online' => false,
            ]
        );

        // 1b. User Pengendara Tambahan (Rangga)
        $user2 = User::updateOrCreate(
            ['email' => 'user2@mogokin.id'],
            [
                'name' => 'Rangga Permana',
                'password' => Hash::make('password123'),
                'role' => 'user',
                'phone' => '081233445566',
                'is_active' => true,
                'is_online' => false,
            ]
        );

        // 1c. User Pengendara Tambahan (Siti)
        $user3 = User::updateOrCreate(
            ['email' => 'user3@mogokin.id'],
            [
                'name' => 'Siti Aminah',
                'password' => Hash::make('password123'),
                'role' => 'user',
                'phone' => '081277889900',
                'is_active' => true,
                'is_online' => false,
            ]
        );

        // 1d. Mitra 1 - Bengkel Sinar Jaya (Status: Approved, Online)
        $mitra1 = User::updateOrCreate(
            ['email' => 'mitra@mogokin.id'],
            [
                'name' => 'Budi Santoso',
                'password' => Hash::make('password123'),
                'role' => 'mitra',
                'phone' => '081298765432',
                'workshop_name' => 'Bengkel Sinar Jaya',
                'workshop_address' => 'Jl. Pandanaran No. 58, Semarang',
                'latitude' => -6.98970000,
                'longitude' => 110.42290000,
                'is_active' => true,
                'is_online' => true,
            ]
        );

        // 1e. Mitra 2 - Bengkel Berkah Abadi (Status: Pending, Online)
        $mitra2 = User::updateOrCreate(
            ['email' => 'mitra2@mogokin.id'],
            [
                'name' => 'Agus Setiawan',
                'password' => Hash::make('password123'),
                'role' => 'mitra',
                'phone' => '081322334455',
                'workshop_name' => 'Bengkel Berkah Abadi',
                'workshop_address' => 'Jl. Pemuda No. 120, Semarang',
                'latitude' => -6.97540000,
                'longitude' => 110.41820000,
                'is_active' => true,
                'is_online' => true,
            ]
        );

        // 1f. Mitra 3 - Bengkel Hendro Jaya (Status: Rejected, Offline)
        $mitra3 = User::updateOrCreate(
            ['email' => 'mitra3@mogokin.id'],
            [
                'name' => 'Hendro Wijaya',
                'password' => Hash::make('password123'),
                'role' => 'mitra',
                'phone' => '081566778899',
                'workshop_name' => 'Bengkel Hendro Jaya',
                'workshop_address' => 'Jl. Majapahit No. 88, Semarang',
                'latitude' => -6.99820000,
                'longitude' => 110.44210000,
                'is_active' => true,
                'is_online' => false,
            ]
        );

        // 1g. Administrator Internal
        User::updateOrCreate(
            ['email' => 'admin@mogokin.id'],
            [
                'name' => 'Admin MOGOKIN',
                'password' => Hash::make('password123'),
                'role' => 'admin',
                'phone' => '081211112222',
                'is_active' => true,
                'is_online' => false,
            ]
        );

        // -------------------------------------------------------------
        // 2. Data Kendaraan Pengendara (Vehicles)
        // -------------------------------------------------------------

        $vario = Vehicle::updateOrCreate(
            ['plate' => 'H 4821 TGH'],
            [
                'user_id' => $user1->id,
                'name' => 'Honda Vario 160',
                'color' => 'Hitam Doff',
                'is_primary' => true,
            ]
        );

        $nmax = Vehicle::updateOrCreate(
            ['plate' => 'H 1234 ABC'],
            [
                'user_id' => $user1->id,
                'name' => 'Yamaha NMAX 155',
                'color' => 'Biru Metalik',
                'is_primary' => false,
            ]
        );

        $beat = Vehicle::updateOrCreate(
            ['plate' => 'H 5678 XYZ'],
            [
                'user_id' => $user2->id,
                'name' => 'Honda Beat Street',
                'color' => 'Hitam',
                'is_primary' => true,
            ]
        );

        $vespa = Vehicle::updateOrCreate(
            ['plate' => 'H 9900 ZZZ'],
            [
                'user_id' => $user3->id,
                'name' => 'Vespa Primavera 150',
                'color' => 'Putih',
                'is_primary' => true,
            ]
        );

        // -------------------------------------------------------------
        // 3. Berkas Verifikasi Legalitas Mitra (Verifications)
        // -------------------------------------------------------------

        // 3a. Mitra 1: Disetujui (Approved)
        Verification::updateOrCreate(
            ['id_card_number' => '3374011203890001'],
            [
                'user_id' => $mitra1->id,
                'id_card_photo' => 'verifications/ktp_budi.jpg',
                'workshop_photo' => 'verifications/bengkel_sinar_jaya.jpg',
                'business_permit' => 'verifications/nib_sinar_jaya.pdf',
                'mechanic_certificate' => 'verifications/sertifikat_budi.pdf',
                'verification_status' => 'approved',
                'rejection_reason' => null,
                'verified_at' => Carbon::now()->subDays(10),
            ]
        );

        // 3b. Mitra 2: Menunggu Verifikasi (Pending)
        Verification::updateOrCreate(
            ['id_card_number' => '3374022508920002'],
            [
                'user_id' => $mitra2->id,
                'id_card_photo' => 'verifications/ktp_agus.jpg',
                'workshop_photo' => 'verifications/bengkel_berkah_abadi.jpg',
                'business_permit' => 'verifications/nib_berkah_abadi.pdf',
                'mechanic_certificate' => 'verifications/sertifikat_agus.pdf',
                'verification_status' => 'pending',
                'rejection_reason' => null,
                'verified_at' => null,
            ]
        );

        // 3c. Mitra 3: Ditolak (Rejected)
        Verification::updateOrCreate(
            ['id_card_number' => '3374031905850003'],
            [
                'user_id' => $mitra3->id,
                'id_card_photo' => 'verifications/ktp_hendro.jpg',
                'workshop_photo' => 'verifications/bengkel_hendro.jpg',
                'business_permit' => null,
                'mechanic_certificate' => null,
                'verification_status' => 'rejected',
                'rejection_reason' => 'Foto KTP dan tempat fisik bengkel buram dan tidak terbaca jelas.',
                'verified_at' => Carbon::now()->subDays(2),
            ]
        );

        // -------------------------------------------------------------
        // 4. Permintaan Servis, Rincian, Status Log, dan Pembayaran
        // -------------------------------------------------------------

        // Order 1: Selesai & Lunas QRIS (Hari Ini)
        $order1 = ServiceRequest::updateOrCreate(
            ['service_code' => 'MGN-20261019-0001'],
            [
                'user_id' => $user1->id,
                'mitra_id' => $mitra1->id,
                'vehicle_id' => $vario->id,
                'problem_type' => 'ban_bocor',
                'problem_description' => 'Ban belakang bocor kena paku di dekat simpang lima',
                'problem_photo' => 'problems/ban_bocor_1.jpg',
                'diagnosis' => 'Ban tertusuk paku ukuran 5cm, dilakukan tambal tubeless press silikon',
                'inspection_photo' => 'inspections/ban_tambal_1.jpg',
                'pickup_address' => 'Jl. Pahlawan No. 1, Simpang Lima, Semarang',
                'pickup_latitude' => -6.99280000,
                'pickup_longitude' => 110.42080000,
                'call_fee' => 15000.00,
                'service_fee' => 25000.00,
                'total_amount' => 40000.00,
                'created_at' => Carbon::today()->setHour(8)->setMinute(0),
                'updated_at' => Carbon::today()->setHour(9)->setMinute(0),
            ]
        );

        ServiceItem::updateOrCreate(
            ['service_request_id' => $order1->id, 'item_name' => 'Jasa Tambal Tubeless Press'],
            [
                'item_price' => 25000.00,
                'quantity' => 1,
                'subtotal' => 25000.00,
            ]
        );

        // Status logs order 1
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order1->id, 'status' => 'mencari_montir'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(8)->setMinute(0), 'notes' => 'Mencari montir terdekat']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order1->id, 'status' => 'diterima'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(8)->setMinute(10), 'notes' => 'Montir Budi menerima order']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order1->id, 'status' => 'menuju_lokasi'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(8)->setMinute(20), 'notes' => 'Montir bergerak ke lokasi']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order1->id, 'status' => 'tiba'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(8)->setMinute(35), 'notes' => 'Montir tiba di lokasi Simpang Lima']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order1->id, 'status' => 'inspeksi'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(8)->setMinute(40), 'notes' => 'Inspeksi & penambalan ban selesai']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order1->id, 'status' => 'menunggu_pembayaran'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(8)->setMinute(55), 'notes' => 'Menunggu scan QRIS']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order1->id, 'status' => 'selesai'],
            ['is_active' => true, 'status_at' => Carbon::today()->setHour(9)->setMinute(0), 'notes' => 'Pembayaran lunas, servis tuntas']
        );

        Payment::updateOrCreate(
            ['service_request_id' => $order1->id],
            [
                'payment_method' => 'qris',
                'payment_status' => 'paid',
                'amount' => 40000.00,
                'platform_fee' => 4000.00,
                'mitra_earnings' => 36000.00,
                'paid_at' => Carbon::today()->setHour(9)->setMinute(0),
                'created_at' => Carbon::today()->setHour(8)->setMinute(0),
                'updated_at' => Carbon::today()->setHour(9)->setMinute(0),
            ]
        );

        Review::updateOrCreate(
            ['service_request_id' => $order1->id],
            [
                'user_id' => $user1->id,
                'rating' => 5,
                'comment' => 'Pelayanan cepat dan ramah, montir datang tepat waktu!',
            ]
        );

        // Order 2: Selesai & Lunas Transfer Bank (Hari Ini)
        $order2 = ServiceRequest::updateOrCreate(
            ['service_code' => 'MGN-20261019-0002'],
            [
                'user_id' => $user2->id,
                'mitra_id' => $mitra1->id,
                'vehicle_id' => $beat->id,
                'problem_type' => 'aki_mati',
                'problem_description' => 'Motor tiba-tiba mati total di parkiran kampus',
                'problem_photo' => 'problems/aki_mati_2.jpg',
                'diagnosis' => 'Aki drop tegangan hanya 9V, ganti aki kering GS Astra GTZ5S baru',
                'inspection_photo' => 'inspections/aki_ganti_2.jpg',
                'pickup_address' => 'Jl. Prof. Sudarto, Tembalang, Semarang',
                'pickup_latitude' => -7.05050000,
                'pickup_longitude' => 110.43500000,
                'call_fee' => 20000.00,
                'service_fee' => 260000.00,
                'total_amount' => 280000.00,
                'created_at' => Carbon::today()->setHour(10)->setMinute(0),
                'updated_at' => Carbon::today()->setHour(11)->setMinute(15),
            ]
        );

        ServiceItem::updateOrCreate(
            ['service_request_id' => $order2->id, 'item_name' => 'Aki Kering GS Astra GTZ5S'],
            [
                'item_price' => 235000.00,
                'quantity' => 1,
                'subtotal' => 235000.00,
            ]
        );
        ServiceItem::updateOrCreate(
            ['service_request_id' => $order2->id, 'item_name' => 'Jasa Pasang & Kalibrasi'],
            [
                'item_price' => 25000.00,
                'quantity' => 1,
                'subtotal' => 25000.00,
            ]
        );

        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order2->id, 'status' => 'mencari_montir'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(10)->setMinute(0), 'notes' => 'Panggilan darurat Tembalang']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order2->id, 'status' => 'diterima'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(10)->setMinute(10), 'notes' => 'Order diambil']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order2->id, 'status' => 'menuju_lokasi'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(10)->setMinute(25), 'notes' => 'Perjalanan ke Tembalang']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order2->id, 'status' => 'tiba'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(10)->setMinute(45), 'notes' => 'Sampai di lokasi']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order2->id, 'status' => 'inspeksi'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(10)->setMinute(55), 'notes' => 'Pemasangan aki baru']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order2->id, 'status' => 'selesai'],
            ['is_active' => true, 'status_at' => Carbon::today()->setHour(11)->setMinute(15), 'notes' => 'Motor sudah menyala normal']
        );

        Payment::updateOrCreate(
            ['service_request_id' => $order2->id],
            [
                'payment_method' => 'transfer_bank',
                'payment_status' => 'paid',
                'amount' => 280000.00,
                'platform_fee' => 28000.00,
                'mitra_earnings' => 252000.00,
                'paid_at' => Carbon::today()->setHour(11)->setMinute(15),
                'created_at' => Carbon::today()->setHour(10)->setMinute(0),
                'updated_at' => Carbon::today()->setHour(11)->setMinute(15),
            ]
        );

        Review::updateOrCreate(
            ['service_request_id' => $order2->id],
            [
                'user_id' => $user2->id,
                'rating' => 5,
                'comment' => 'Mantap aki langsung dipasang dan motor langsung normal kembali.',
            ]
        );

        // Order 3: Menunggu Pembayaran (Hari Ini)
        $order3 = ServiceRequest::updateOrCreate(
            ['service_code' => 'MGN-20261019-0003'],
            [
                'user_id' => $user3->id,
                'mitra_id' => $mitra1->id,
                'vehicle_id' => $vespa->id,
                'problem_type' => 'mesin_mogok',
                'problem_description' => 'Mesin mogok tidak bisa starter bunyi klotok-klotok',
                'problem_photo' => 'problems/mesin_mogok_3.jpg',
                'diagnosis' => 'Busi mati dan kotoran menyumbat karburator/injektor, pembersihan & ganti busi baru',
                'inspection_photo' => 'inspections/busi_3.jpg',
                'pickup_address' => 'Jl. Gajahmada No. 102, Semarang',
                'pickup_latitude' => -6.98200000,
                'pickup_longitude' => 110.42150000,
                'call_fee' => 15000.00,
                'service_fee' => 65000.00,
                'total_amount' => 80000.00,
                'created_at' => Carbon::today()->setHour(11)->setMinute(30),
                'updated_at' => Carbon::today()->setHour(12)->setMinute(0),
            ]
        );

        ServiceItem::updateOrCreate(
            ['service_request_id' => $order3->id, 'item_name' => 'Busi Iridium Racing'],
            [
                'item_price' => 45000.00,
                'quantity' => 1,
                'subtotal' => 45000.00,
            ]
        );
        ServiceItem::updateOrCreate(
            ['service_request_id' => $order3->id, 'item_name' => 'Jasa Tune Up & Reset Injeksi'],
            [
                'item_price' => 20000.00,
                'quantity' => 1,
                'subtotal' => 20000.00,
            ]
        );

        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'mencari_montir'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(11)->setMinute(30), 'notes' => 'Panggilan di Gajahmada']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'diterima'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(11)->setMinute(35), 'notes' => 'Order dikonfirmasi']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'menuju_lokasi'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(11)->setMinute(40), 'notes' => 'Menuju lokasi']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'tiba'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(11)->setMinute(50), 'notes' => 'Tiba di depan ruko']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'inspeksi'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(11)->setMinute(55), 'notes' => 'Pengerjaan selesai']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order3->id, 'status' => 'menunggu_pembayaran'],
            ['is_active' => true, 'status_at' => Carbon::today()->setHour(12)->setMinute(0), 'notes' => 'Menunggu proses bayar oleh pelanggan']
        );

        Payment::updateOrCreate(
            ['service_request_id' => $order3->id],
            [
                'payment_method' => 'qris',
                'payment_status' => 'pending',
                'amount' => 80000.00,
                'platform_fee' => 8000.00,
                'mitra_earnings' => 72000.00,
                'paid_at' => null,
                'created_at' => Carbon::today()->setHour(11)->setMinute(30),
                'updated_at' => Carbon::today()->setHour(12)->setMinute(0),
            ]
        );

        // Order 4: Sedang Menuju Lokasi (Hari Ini)
        $order4 = ServiceRequest::updateOrCreate(
            ['service_code' => 'MGN-20261019-0004'],
            [
                'user_id' => $user1->id,
                'mitra_id' => $mitra2->id,
                'vehicle_id' => $nmax->id,
                'problem_type' => 'overheat',
                'problem_description' => 'Indikator suhu merah menyala, air radiator menetes',
                'problem_photo' => 'problems/overheat_4.jpg',
                'diagnosis' => null,
                'inspection_photo' => null,
                'pickup_address' => 'Jl. Dr. Cipto No. 45, Semarang',
                'pickup_latitude' => -6.99500000,
                'pickup_longitude' => 110.43200000,
                'call_fee' => 20000.00,
                'service_fee' => 0.00,
                'total_amount' => 20000.00,
                'created_at' => Carbon::today()->setHour(12)->setMinute(15),
                'updated_at' => Carbon::today()->setHour(12)->setMinute(20),
            ]
        );

        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order4->id, 'status' => 'mencari_montir'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(12)->setMinute(15), 'notes' => 'Mencari montir']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order4->id, 'status' => 'diterima'],
            ['is_active' => false, 'status_at' => Carbon::today()->setHour(12)->setMinute(18), 'notes' => 'Montir Agus menerima panggilan']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order4->id, 'status' => 'menuju_lokasi'],
            ['is_active' => true, 'status_at' => Carbon::today()->setHour(12)->setMinute(20), 'notes' => 'Montir sedang dalam perjalanan ke Dr. Cipto']
        );

        Payment::updateOrCreate(
            ['service_request_id' => $order4->id],
            [
                'payment_method' => 'tunai',
                'payment_status' => 'pending',
                'amount' => 20000.00,
                'platform_fee' => 2000.00,
                'mitra_earnings' => 18000.00,
                'paid_at' => null,
                'created_at' => Carbon::today()->setHour(12)->setMinute(15),
                'updated_at' => Carbon::today()->setHour(12)->setMinute(20),
            ]
        );

        // Order 5: Sedang Mencari Montir (Hari Ini)
        $order5 = ServiceRequest::updateOrCreate(
            ['service_code' => 'MGN-20261019-0005'],
            [
                'user_id' => $user2->id,
                'mitra_id' => null,
                'vehicle_id' => $beat->id,
                'problem_type' => 'ban_bocor',
                'problem_description' => 'Ban depan kempes total di Kaligarang',
                'problem_photo' => null,
                'diagnosis' => null,
                'inspection_photo' => null,
                'pickup_address' => 'Jl. Kaligarang No. 12, Semarang',
                'pickup_latitude' => -6.99950000,
                'pickup_longitude' => 110.40100000,
                'call_fee' => 15000.00,
                'service_fee' => 0.00,
                'total_amount' => 15000.00,
                'created_at' => Carbon::today()->setHour(12)->setMinute(30),
                'updated_at' => Carbon::today()->setHour(12)->setMinute(30),
            ]
        );

        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order5->id, 'status' => 'mencari_montir'],
            ['is_active' => true, 'status_at' => Carbon::now()->subMinutes(5), 'notes' => 'Mencari montir di sekitar Kaligarang']
        );

        // Order 6: Transaksi Kemarin (Selesai & Lunas - Untuk Data Historis & Delta Metrik)
        $order6 = ServiceRequest::updateOrCreate(
            ['service_code' => 'MGN-20261018-0001'],
            [
                'user_id' => $user3->id,
                'mitra_id' => $mitra1->id,
                'vehicle_id' => $vespa->id,
                'problem_type' => 'ban_bocor',
                'problem_description' => 'Ban belakang bocor halus di Pemuda',
                'problem_photo' => 'problems/ban_kemarin.jpg',
                'diagnosis' => 'Tambal tubeless press',
                'inspection_photo' => 'inspections/ban_kemarin.jpg',
                'pickup_address' => 'Jl. Pemuda No. 50, Semarang',
                'pickup_latitude' => -6.97800000,
                'pickup_longitude' => 110.41900000,
                'call_fee' => 15000.00,
                'service_fee' => 30000.00,
                'total_amount' => 45000.00,
                'created_at' => Carbon::yesterday()->setHour(14),
                'updated_at' => Carbon::yesterday()->setHour(16),
            ]
        );

        ServiceItem::updateOrCreate(
            ['service_request_id' => $order6->id, 'item_name' => 'Tambal Tubeless Press'],
            [
                'item_price' => 30000.00,
                'quantity' => 1,
                'subtotal' => 30000.00,
            ]
        );

        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order6->id, 'status' => 'mencari_montir'],
            ['is_active' => false, 'status_at' => Carbon::yesterday()->setHour(14), 'notes' => 'Mencari montir']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order6->id, 'status' => 'diterima'],
            ['is_active' => false, 'status_at' => Carbon::yesterday()->setHour(14)->addMinutes(10), 'notes' => 'Order diambil']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order6->id, 'status' => 'menuju_lokasi'],
            ['is_active' => false, 'status_at' => Carbon::yesterday()->setHour(14)->addMinutes(20), 'notes' => 'Menuju lokasi']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order6->id, 'status' => 'tiba'],
            ['is_active' => false, 'status_at' => Carbon::yesterday()->setHour(14)->addMinutes(40), 'notes' => 'Sampai di lokasi']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order6->id, 'status' => 'inspeksi'],
            ['is_active' => false, 'status_at' => Carbon::yesterday()->setHour(15), 'notes' => 'Pengerjaan tambal']
        );
        ServiceStatusLog::updateOrCreate(
            ['service_request_id' => $order6->id, 'status' => 'selesai'],
            ['is_active' => true, 'status_at' => Carbon::yesterday()->setHour(15)->addMinutes(30), 'notes' => 'Selesai']
        );

        Payment::updateOrCreate(
            ['service_request_id' => $order6->id],
            [
                'payment_method' => 'qris',
                'payment_status' => 'paid',
                'amount' => 45000.00,
                'platform_fee' => 4500.00,
                'mitra_earnings' => 40500.00,
                'paid_at' => Carbon::yesterday()->setHour(15)->addMinutes(30),
                'created_at' => Carbon::yesterday()->setHour(14),
                'updated_at' => Carbon::yesterday()->setHour(15)->addMinutes(30),
            ]
        );

        Review::updateOrCreate(
            ['service_request_id' => $order6->id],
            [
                'user_id' => $user3->id,
                'rating' => 4,
                'comment' => 'Cukup cepat dan tertolong di saat darurat malam hari.',
            ]
        );

        // -------------------------------------------------------------
        // 5. Skenario Demo Modul Admin (DemoScenarioSeeder)
        // -------------------------------------------------------------
        $this->call(DemoScenarioSeeder::class);
    }
}
