# Skrip Roleplay Demo UAS & Verifikasi Akun Live Azure - MOGOKIN

**Proyek**: MOGOKIN (Platform Layanan Darurat Montir Panggilan & Bantuan Kendaraan Mogok)  
**Tim**: PBL-202601-07 D3 Teknik Informatika POLINES  
**Server Produksi**: `https://mogokin-api.indonesiacentral.cloudapp.azure.com` (Azure Indonesia Central / Jakarta, Dokploy + PostgreSQL 16 + HTTPS)  
**Tanggal Audit Live Terakhir**: 10 Desember 2026  

---

## 1. Pembagian Peran 4 Anggota Tim

| Peran Demo | Anggota Tim | Perangkat | Fokus Tampilan Saat Presentasi |
| :--- | :--- | :--- | :--- |
| **Pengendara (User)** | **Jizdan (`chin`)** | HP Android 1 (screen mirror ke proyektor) | Alur darurat SOS, peta radar bengkel, tracking OSRM real-time, chat, bayar QRIS, rating |
| **Montir / Mitra Bengkel** | **Rangga (`Rangga`)** | HP Android 2 (screen mirror berdampingan) | Status siaga, tunggakan komisi 10% (`is_overdue_locked`), terima order, navigasi, kirim nota inspeksi |
| **Administrator Web** | **Raskha (`kai`)** | Laptop / Layar Utama Proyektor | Dashboard `/admin/overview`, verifikasi KYC `/admin/bengkel`, ACC komisi `/admin/komisi`, rekonsiliasi `/admin/transaksi`, rilis APK `/admin/app-release` |
| **Narrator / Moderator & QA** | **Ifa (`faizahmuf`)** | Laptop pendamping + catatan waktu | Pengantar arsitektur, jembatan dialog antarbabak, penjaga durasi 10-12 menit, jawaban bisnis/keamanan & fallback |

---

## 2. Hasil Verifikasi Live Server & Akun Demo Azure (10 Des 2026)

Seluruh endpoint utama produksi Azure telah diuji langsung dan merespons normal:

| Endpoint Live Azure | Status HTTP | Hasil Terverifikasi |
| :--- | :---: | :--- |
| `GET /up` | `200 OK` | Container `app` dan koneksi PostgreSQL sehat |
| `GET /admin/login` + `POST /admin/login` | `200 OK` | Sesi admin mendarat di `/admin/overview` |
| `GET /admin/overview`, `/admin/bengkel`, `/admin/komisi`, `/admin/transaksi`, `/admin/users` | `200 OK` | Seluruh modul SPA Inertia + Vue 3 siap tayang |
| `GET /api/app-version` | `200 OK` | In-App Auto-Update aktif lengkap dengan SHA-256 & binary APK |
| `GET /api/mitra` | `200 OK` | Tarif HET aktif: `base_fee Rp10.000` (2 km pertama) + `Rp2.500/km`, flat 24 jam |
| `POST /api/login` (role `admin`) | `403 Forbidden` | Guard lintas peran aktif (`"Admin masuk lewat web dashboard"`) |

### Matriks Akun Demo Terverifikasi di Azure

> **Catatan**: Seluruh akun demo hasil seeder di server produksi Azure memakai kata sandi **`password123`**.

| Peran | Email | Kata Sandi | Kondisi Terverifikasi di Azure | Kegunaan Saat Demo |
| :--- | :--- | :--- | :--- | :--- |
| **Admin Web** | `admin@mogokin.id` | `password123` | Aktif di `/admin/login`; ditolak di Mobile (`403`) | Verifikasi KYC, ACC komisi, pantau peta & transaksi |
| **Pengendara Utama** | `user@mogokin.id` | `password123` | Aktif (`Jizdan Fahrezi`), 2 motor (`Honda Vario 160 H 4821 TGH`, `Yamaha NMAX 155 H 1234 ABC`), 11 riwayat | Demo SOS utama, riwayat lengkap, ganti motor utama |
| **Pengendara Cadangan** | `demo.user@mogokin.id` | `password123` | Aktif (`Bintang Pratama`), 1 motor (`Yamaha Aerox 155 Connected H 1122 DM`), 3 riwayat | Cadangan jika akun utama masih memiliki order aktif |
| **Mitra 1 (Bertagihan Komisi)** | `mitra@mogokin.id` | `password123` | `Bengkel Sinar Jaya`, KYC `approved`, **`is_overdue_locked: true`** (Invoice `#1` Nov 2026: **Rp57.999,9** dari 9 order / omzet Rp579.999) | Demo kunci otomatis tunggakan komisi + buka kunci setelah ACC Admin |
| **Mitra 2 (Bertagihan Komisi)** | `demo.mitra.approved@mogokin.id` | `password123` | `Bengkel Demo Presisi`, KYC `approved`, **`is_overdue_locked: true`** (Invoice `#2` Nov 2026: **Rp15.000** dari 1 order / omzet Rp150.000) | Cadangan demo setor komisi 10% (nominal bulat Rp15.000) |
| **Mitra 3 (KYC Pending)** | `demo.mitra.pending@mogokin.id` | `password123` | `Bengkel Demo Cahyo Motor`, KYC `pending`, `is_active: false` (`403` saat login sebelum ACC) | Demo verifikasi dokumen KYC di `/admin/bengkel` |

- **Rekening Tujuan Setor Komisi 10% (Tampil di Aplikasi Mitra)**: `Bank BRI 0029-01-004512-30-9` a.n. `PT MOGOKIN NUSANTARA (PBL POLINES)`.
- **Bengkel Online Siap Terima Order Langsung**: Pastikan minimal 1 akun mitra yang tidak terkunci komisi (misalnya setelah ACC Invoice `#1`/`#2` pada Babak 1, atau bengkel aktif `Blackwater Automatic`) dalam kondisi toggle **Online** sebelum Babak 2 dimulai.

---

## 3. Skenario & Dialog Roleplay End-to-End (Durasi Target: 10-12 Menit)

### Babak 0: Pembukaan & Arsitektur Produksi (00:00 - 01:00)
- **Ifa (Narrator)**:
  > "Selamat pagi/siang Bapak/Ibu dosen penguji. Kami dari tim PBL-202601-07 mempersembahkan **MOGOKIN**, platform darurat panggilan montir motor berbasis lokasi real-time. Sistem ini berjalan penuh di cloud **Microsoft Azure Jakarta** lewat Dokploy, menggunakan **Laravel 12 + PostgreSQL 16 + Inertia Vue 3** untuk Web Admin, serta **Flutter Multi-Role** (Pengendara & Mitra dalam satu APK) dengan push notification Firebase dan rute jalan raya OSRM."
- **Raskha (Admin)** menampilkan `/admin/overview` di proyektor:
  > "Ini panel kendali admin live di Azure. Semua transaksi, peta sebaran montir, status KYC bengkel, hingga distribusi update APK in-app dikelola terpusat dari sini."

### Babak 1: Tata Kelola Mitra - KYC & Kunci Otomatis Komisi 10% (01:00 - 03:30)
- **Ifa (Narrator)**:
  > "Sebelum montir bisa menerima panggilan darurat, MOGOKIN menerapkan dua gerbang kualitas: verifikasi dokumen KYC bengkel dan kepatuhan setor komisi platform 10%."
- **Raskha (Admin)** membuka `/admin/bengkel`, memilih `Bengkel Demo Cahyo Motor` (`demo.mitra.pending@mogokin.id`):
  > "Bengkel baru yang mendaftar tidak bisa langsung aktif sebelum KTP, foto bengkel, dan legalitas diverifikasi admin. Di sini admin bisa melihat dokumen langsung dan melakukan Approve atau Reject dengan alasan terstruktur." *(Cukup tunjukkan detail & tombol aksi, atau klik Approve bila ingin mengaktifkan akun demo).*
- **Rangga (Mitra)** login ke aplikasi Mobile dengan `demo.mitra.approved@mogokin.id` / `password123` (atau `mitra@mogokin.id`):
  > "Saya masuk sebagai pemilik **Bengkel Demo Presisi**. Karena masih memiliki tagihan komisi periode November 2026 sebesar **Rp15.000** yang melewati jatuh tempo, sistem otomatis menyalakan status **terkunci komisi** sehingga bengkel tidak muncul di radar pengendara dan tidak bisa menerima order baru."
- **Rangga (Mitra)** membuka menu **Komisi / Pendapatan**, lalu unggah foto bukti transfer ke rekening BRI MOGOKIN:
  > "Saya transfer Rp15.000 sesuai nominal komisi 10% lalu unggah bukti transfer langsung dari aplikasi."
- **Raskha (Admin)** membuka `/admin/komisi`, meninjau bukti transfer, lalu klik **Setujui (Approve)**:
  > "Bukti setor masuk real-time di Web Admin. Begitu saya klik **Setujui**, status invoice berubah lunas dan kunci akun bengkel langsung terbuka otomatis."
- **Rangga (Mitra)** refresh dashboard dan menyalakan toggle **Siaga Online**:
  > "Akun Bengkel Demo Presisi sudah terbuka kembali, toggle Online aktif, dan bengkel saya sekarang muncul di radar pengendara."

### Babak 2: Panggilan Darurat SOS Pengendara & Radar Haversine (03:30 - 05:30)
- **Jizdan (Pengendara)** login dengan `user@mogokin.id` / `password123`, memperlihatkan Beranda (kartu lokasi GPS, kendaraan utama `Honda Vario 160`, dan tombol SOS):
  > "Misalnya saya mengalami **Ban Bocor** di jalan. Saya cukup ketuk tombol darurat atau kartu kendala cepat **Ban Bocor**, unggah foto kondisi ban, dan konfirmasi titik GPS. Sistem langsung menampilkan estimasi ongkos panggil transparan sesuai HET resmi: Rp10.000 untuk 2 km pertama dan Rp2.500 per km berikutnya."
- **Jizdan (Pengendara)** menekan **Panggil Montir Sekarang** (`POST /api/service-requests`):
  > "Order langsung dibuat dengan kode unik `MGN-YYYYMMDD-XXXX` dan masuk status **Mencari Montir**."
- **Ifa (Narrator)**:
  > "Di sisi server, radius pencarian memakai rumus **Haversine** dan saat montir menerima order, backend memakai **`lockForUpdate()`** pada PostgreSQL sehingga mustahil terjadi race condition dua montir mengambil satu order bersamaan."

### Babak 3: Penerimaan Order, Navigasi OSRM & Chat Real-Time (05:30 - 07:30)
- **Rangga (Mitra)** menerima notifikasi order masuk, menekan **Terima Order**, lalu **Berangkat ke Lokasi**:
  > "Order darurat masuk di radar saya lengkap dengan jarak dan foto kendala. Saya terima dan langsung klik **Menuju Lokasi**."
- **Jizdan (Pengendara)** memperlihatkan layar **Lacak Montir** (`/mechanic-tracking`):
  > "Di HP pengendara, status otomatis bergeser ke **Menuju Lokasi** disertai rute jalan raya asli dari OSRM dan pergerakan penanda montir menuju titik mogok."
- **Jizdan & Rangga** mengirim 1 pesan chat singkat (mis. *"Saya di depan minimarket, jaket hitam"* -> *"Siap pak, 3 menit sampai"*):
  > "Komunikasi langsung berjalan di ruang chat terikat kode order, lengkap dengan notifikasi push FCM."
- **Rangga (Mitra)** klik **Tiba di Lokasi**, lalu **Mulai Inspeksi**.

### Babak 4: Inspeksi Transparan, Pembayaran QRIS & Split 90/10 (07:30 - 09:30)
- **Rangga (Mitra)** mengisi diagnosis (`Ban belakang tertusuk paku, tambal tubeless`), tambah item rincian jasa (`Tambal Tubeless Press Rp25.000`), unggah foto hasil, lalu klik **Kirim Rincian Biaya**:
  > "Semua biaya jasa dan sparepart diinput rinci agar transparan dan anti-getok harga."
- **Jizdan (Pengendara)** melihat rincian tagihan (ongkos panggil + jasa servis), memilih **QRIS** (atau Tunai), lalu konfirmasi **Bayar Sekarang**:
  > "Rincian biaya tampil jelas di layar pengendara. Setelah saya bayar, status pesanan langsung berubah menjadi **Selesai**."
- **Jizdan (Pengendara)** memberi **Rating Bintang 5** dan komentar singkat.
- **Ifa (Narrator)**:
  > "Saat pembayaran terekam, `FinancialService::splitPayment()` langsung membagi otomatis **90% pendapatan bersih mitra** dan **10% komisi platform**."

### Babak 5: Rekonsiliasi Web Admin, Audit Trail & Guard Keamanan (09:30 - 11:00)
- **Raskha (Admin)** membuka `/admin/transaksi`, menunjukkan order yang baru selesai lengkap dengan split 90%/10% dan tombol **Ekspor CSV / Cetak Laporan**, lalu membuka `/admin/aktivitas` dan `/admin/app-release`:
  > "Transaksi yang barusan diselesaikan langsung tercatat otomatis di laporan keuangan lengkap dengan porsi komisi 10%, tercatat di log aktivitas admin, dan kami juga sudah menyediakan fitur **In-App Auto-Update APK** sehingga pengguna cukup klik update langsung di dalam aplikasi."
- **Jizdan / Ifa** menutup demo dengan menyorot guard keamanan (login `admin@mogokin.id` di Mobile ditolak `403`, reset sandi & OTP memiliki rate-limit dan pencabutan token Sanctum otomatis).

---

## 4. Checklist Persiapan H-1 & Plan B Fallback

### Checklist Wajib 30 Menit Sebelum Presentasi
1. Jalankan pemeriksaan cepat `GET https://mogokin-api.indonesiacentral.cloudapp.azure.com/up` (pastikan `HTTP 200`).
2. Pastikan kedua HP Android (Pengendara & Mitra) terpasang APK rilis terbaru (cek menu **Akun -> Cek Pembaruan Aplikasi**).
3. Pastikan HP Pengendara (`user@mogokin.id`) tidak memiliki order menggantung yang lupa diselesaikan; jika ada, selesaikan atau batalkan dulu, atau pakai akun cadangan `demo.user@mogokin.id`.
4. Siapkan 1 foto bukti ban/motor dan 1 foto bukti transfer sampel di galeri HP agar unggah foto di Babak 1, 2, dan 4 berlangsung < 5 detik.
5. Buka tab browser proyektor ke `/admin/login` (sudah login `admin@mogokin.id`) agar perpindahan ke `/admin/overview`, `/admin/bengkel`, `/admin/komisi`, dan `/admin/transaksi` mulus.

### Plan B Jika Terjadi Kendala Saat Live
- **GPS ruangan lambat / tidak akurat**: aktifkan koneksi Wi-Fi + lokasi akurasi tinggi, atau gunakan tombol geser pin manual di peta pilih titik.
- **Akun `mitra@mogokin.id` sudah terlanjur dibuka saat gladi bersih**: gunakan akun cadangan `demo.mitra.approved@mogokin.id` untuk demonstrasi alur buka kunci komisi 10% (atau sebaliknya).
- **Koneksi proyektor HP putus**: lanjutkan alur melalui tab Web Admin (`/admin/orders/{id}` menampilkan timeline penuh 7 tahap status, foto kendala, foto inspeksi, nota item, dan pembayaran secara real-time).
