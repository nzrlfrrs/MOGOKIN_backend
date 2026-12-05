# 6 Swimlane Activity Diagram & Scenario/Integration Testing (Backend & Web Admin)

> **Proyek**: MOGOKIN (Platform Layanan Darurat Montir Panggilan & Bantuan Kendaraan Mogok, PBL-202601-07 Polines)
> **Issue Gitea**: [Backend #147](https://git.informatikapolines.id/kai/mogokin-web-laravel/issues/147) | **Pasangan Mobile**: [Mobile #194](https://git.informatikapolines.id/kai/mogokin-mobile-flutter/issues/194)
> **Versi Terverifikasi**: Backend Laravel 12 `v1.6.13` (`307/307` PHPUnit Passed, `2,436` Assertions)
> **Tanggal Verifikasi**: 5 Desember 2026
> **Galeri Cetak & Ekspor PNG 2x**: [`docs/diagrams/swimlane-backend-uas.html`](diagrams/swimlane-backend-uas.html)

---

## 1. Matriks Pembagian 12 Skenario Lintas Role (Arahan PJ Matkul)

Sesuai arahan PJ Mata Kuliah (Pak Suko), kelompok beranggotakan 4 orang menyusun total **12 skenario** (tepat **3 skenario per anggota**) yang mencakup seluruh peran (**Pengendara**, **Mitra**, **Sistem/API**, dan **Admin Web**), termasuk alur approval dan tata kelola di Web Admin.

| Anggota | Username Gitea | Porsi Backend & Web Admin (`#147`, 6 Skenario) | Porsi Mobile User & Mitra (`#194`, 6 Skenario) | Total |
| :--- | :--- | :--- | :--- | :---: |
| **Jizdan** | `chin` | `SCN-03` Overdue Komisi 403 -> Auto-Reaktivasi<br>`SCN-06` Peta SOS Overview (15 dtk) & Timeline Order | `SCN-12` Ulasan (Edit 24j), Chat 2 Arah, & Pusat Notifikasi | **3** |
| **Raskha** | `kai` | `SCN-02` Tagihan Komisi 10% Bulanan (Generate -> Approve) | `SCN-09` Terima Order Lock 409, OSRM, & Live Tracking 2 dtk<br>`SCN-10` Inspeksi Multi-Foto (Maks 4) & Nota HET | **3** |
| **Rangga** | `Rangga` | `SCN-01` Verifikasi & Approval/Reject KYC (SLA 7 Hari)<br>`SCN-04` Rekonsiliasi Transaksi 10%/90%, CSV, & Cetak A4 | `SCN-07` Registrasi, Login OTP 6-Kotak, FIFO 3 Device, & Reset | **3** |
| **Ifa** | `faizahmuf` | `SCN-05` Manajemen Pengguna (Suspend Preset & Reaktivasi) | `SCN-08` Order SOS Darurat (Preferred 55 dtk -> Broadcast)<br>`SCN-11` Pembayaran Tunai/QRIS/Transfer & Konfirmasi Mitra | **3** |

Dokumen ini membahas secara mendalam **6 skenario Backend & Web Admin (`SCN-01` s.d. `SCN-06`)**. Enam skenario Mobile (`SCN-07` s.d. `SCN-12`) terdokumentasi sinkron pada repository Mobile (`docs/SWIMLANE_SCENARIO_TESTING_MOBILE.md`).

---

## 2. SCN-01: Verifikasi & Approval/Reject Berkas Bengkel Mitra (KYC & SLA 7 Hari)

- **PIC Anggota**: Rangga (`@Rangga`)
- **Aktor / Swimlane**: Mitra (Mobile Flutter), Backend API & Storage, Admin Web (Vue/Inertia), FCM & SLA Engine
- **Prasyarat**: Akun ber-role `mitra` telah mendaftar dan mengunggah berkas legalitas wajib (NIK 16 digit unik, foto KTP `id_card_photo`, foto bengkel `workshop_photo`, opsional NIB `business_permit` dan sertifikat montir `mechanic_certificate`).
- **Artefak Kode Aktual**:
  - API Mitra: `GET /api/mitra/documents`, `GET /api/mitra/documents/{type}`, `POST /api/mitra/documents` (`App\Http\Controllers\Api\MitraDocumentController`)
  - Web Admin: `GET /admin/bengkel`, `GET /admin/bengkel/{id}`, `GET /admin/bengkel/{id}/document/{type}`, `POST /admin/bengkel/{id}/approve`, `POST /admin/bengkel/{id}/reject` (`App\Http\Controllers\Admin\VerificationController`)
  - Model & SLA: `App\Models\Verification::autoRejectExpired()` (batas SLA 7 hari otomatis tolak + push FCM) dan `App\Services\AdminActivityLogger`

![SCN-01 Verifikasi & Approval/Reject Berkas Bengkel Mitra](diagrams/scn-01-kyc-verification.svg)

<details>
<summary>Sumber Diagram Mermaid (SCN-01)</summary>

```mermaid
flowchart TB
    subgraph Mitra["Mitra (Mobile Flutter)"]
        S01((Mulai)) --> M01["Unggah NIK 16 Digit, KTP & Foto Bengkel<br/>POST /api/mitra/documents"]
        E01["Terima Error Validasi 422 / Rollback File"]
        M02["Status Disetujui, Tampil di GET /api/mitra<br/>& Siap Siaga Online"] --> END1((Selesai))
    end
    subgraph Backend["Backend API & Storage"]
        B01["Validasi MIME, NIK Unik & Simpan Privat<br/>MitraDocumentController@upload"]
        D01{"Berkas valid & lengkap?"}
        B02["Simpan verification_status=pending<br/>& Reset created_at SLA"]
        B03["Set approved, is_active=true<br/>& Catat AdminActivityLog"]
    end
    subgraph Admin["Admin Web (Vue/Inertia)"]
        A01["Buka /admin/bengkel & Picu Cek SLA<br/>VerificationController@index"]
        A02["Preview Berkas Inline Modal<br/>GET /admin/bengkel/{id}/document/{type}"]
        D03{"Keputusan Admin?"}
        A03["Klik Setujui<br/>POST /admin/bengkel/{id}/approve"]
    end
    subgraph SLA["FCM & SLA Engine"]
        D02{"Pending > 7 hari?"}
        X01["Auto-Reject SLA 7 Hari<br/>+ Push FCM Kedaluwarsa"] --> END2((Selesai))
        X02["Set rejected, Simpan Alasan Wajib,<br/>is_active=false + Push FCM"] --> END2
    end

    M01 --> B01 --> D01
    D01 -->|Tidak 422| E01
    D01 -->|Ya 201| B02 --> A01 --> D02
    D02 -->|Ya SLA| X01
    D02 -->|Tidak| A02 --> D03
    D03 -->|Tolak + Alasan| X02
    D03 -->|Setujui| A03 --> B03 --> M02
```

</details>

### Tabel Scenario & Integration Testing (SCN-01)

| ID TC | Jenis Uji | Skenario & Langkah Uji Lintas Aktor | Input / Endpoint Aktual | Hasil Diharapkan (HTTP, DB, UI) | Bukti Uji Otomatis (PHPUnit) | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: |
| **TC-01.1** | Happy Path | Mitra mengunggah NIK 16 digit + KTP + Foto Bengkel + NIB, lalu membuka status dokumen & preview terproteksi | `POST /api/mitra/documents`, `GET /api/mitra/documents`, `GET /api/mitra/documents/ktp` | HTTP `200`/`201`, berkas tersimpan dengan ekstensi MIME + random suffix, `verification_status='pending'`, kontrak JSON terkunci | `MitraDocumentApiTest::test_index_returns_locked_contract_for_uploaded_documents`, `test_reupload_uses_mime_extension_random_suffix_and_cleans_up_old_file` | **PASS** |
| **TC-01.2** | Approval E2E | Admin membuka `/admin/bengkel`, memeriksa preview berkas via modal, lalu menyetujui verifikasi bengkel | `GET /admin/bengkel/{id}/document/ktp`, `POST /admin/bengkel/{id}/approve` | `verification_status='approved'`, `users.is_active=true`, push FCM terkirim ke Mitra, audit log tercatat, bengkel tampil di `GET /api/mitra` | `AdminVerificationTest::test_admin_can_approve_verification`, `FcmNotificationTest::test_admin_approving_verification_sends_fcm_to_mitra`, `AdminActivityLogTest::test_verification_approve_and_reject_record_admin_activity_logs` | **PASS** |
| **TC-01.3** | Reject & Guard | Admin menolak verifikasi tanpa alasan vs dengan alasan valid, dan Mitra unggah ulang berkas | `POST /admin/bengkel/{id}/reject` (`rejection_reason` kosong vs diisi), lalu `POST /api/mitra/documents` | Kosong ditolak validasi; alasan valid set `rejected` + `is_active=false` + FCM; unggah ulang mereset `created_at` agar bebas loop auto-reject | `AdminVerificationTest::test_admin_reject_requires_rejection_reason`, `test_admin_can_reject_verification_with_valid_reason`, `MitraOrderHardeningTest::test_reupload_after_rejection_resets_created_at_and_prevents_auto_reject_loop` | **PASS** |
| **TC-01.4** | SLA 7 Hari | Pengajuan `pending` melewati 7 hari saat Admin membuka halaman verifikasi atau via Artisan command | `Verification::autoRejectExpired()`, `GET /admin/bengkel` | Status otomatis berubah menjadi `rejected` dengan alasan SLA 7 hari dan push FCM kedaluwarsa terkirim | `AdminVerificationTest::test_auto_reject_expired_verifications_after_7_days`, `test_auto_reject_triggered_when_admin_visits_verification_page`, `test_artisan_command_auto_rejects_expired_verifications` | **PASS** |
| **TC-01.5** | Security & Guard | Guard non-mitra (`403`), isolasi dokumen lintas mitra, larangan approve berkas kosong/sentinel `'pending'`, dan NIK duplikat | `GET /api/mitra/documents/{type}` (mitra lain), `POST /admin/bengkel/{id}/approve` (foto kosong) | HTTP `403` lintas role/mitra, approve ditolak jika KTP/foto bengkel kosong atau `'pending'`, NIK duplikat ditolak `422` | `MitraDocumentApiTest::test_non_mitra_receives_403_on_index_and_show`, `test_show_serves_owner_file_from_local_and_public_fallback_and_isolates_mitras`, `MitraOrderHardeningTest::test_approve_rejects_pending_sentinel_and_reject_deactivates_approved_mitra`, `MitraCommissionBillingTest::test_mitra_with_overdue_invoice_cannot_go_online_and_duplicate_nik_is_rejected` | **PASS** |

---

## 3. SCN-02: Pembuatan, Upload Bukti, & Verifikasi Tagihan Komisi 10% Bulanan

- **PIC Anggota**: Raskha (`@kai`)
- **Aktor / Swimlane**: Admin Web (Vue/Inertia), Backend Billing & DB, Mitra (Mobile Flutter), FCM & Audit Log
- **Prasyarat**: Terdapat transaksi pembayaran berstatus `paid` pada bulan target dengan potongan `payments.platform_fee` (10% dari total transaksi; tanpa sistem dompet internal).
- **Artefak Kode Aktual**:
  - Web Admin: `GET /admin/komisi`, `POST /admin/komisi/generate`, `GET /admin/komisi/{id}/proof`, `POST /admin/komisi/{id}/approve`, `POST /admin/komisi/{id}/reject` (`App\Http\Controllers\Admin\CommissionController`)
  - API Mitra: `GET /api/mitra/commissions`, `POST /api/mitra/commissions/{id}/proof` (`App\Http\Controllers\Api\MitraCommissionController`)
  - Service & Model: `App\Services\CommissionBillingService` (`GRACE_PERIOD_DAY = 5`, tujuan transfer Bank BRI `0029-01-004512-30-9 a.n. PT MOGOKIN NUSANTARA`), `App\Models\MitraCommissionInvoice`

![SCN-02 Tagihan Komisi 10% Bulanan](diagrams/scn-02-commission-billing.svg)

<details>
<summary>Sumber Diagram Mermaid (SCN-02)</summary>

```mermaid
flowchart TB
    subgraph Admin["Admin Web (Vue/Inertia)"]
        S02((Mulai)) --> A01["Pilih Periode & Generate Tagihan<br/>POST /admin/komisi/generate"]
        A02["Tinjau Bukti Transfer di Modal Preview<br/>GET /admin/komisi/{id}/proof"]
        D01{"Bukti setor valid?"}
        A03["Klik Verifikasi Lunas<br/>POST /admin/komisi/{id}/approve"]
    end
    subgraph Backend["Backend Billing & DB"]
        B01["Agregasi 10% payments.platform_fee paid<br/>CommissionBillingService::generateForMonth()"]
        B02["Terbit Invoice unpaid, Jatuh Tempo Tgl 5<br/>mitra_commission_invoices"]
        B03["Validasi MIME, Rollback jika DB Gagal<br/>& Set pending_review"]
        E01["Set unpaid/overdue + rejection_note<br/>POST /admin/komisi/{id}/reject"]
        B04["Set status=paid, verified_by & paid_at<br/>DB::transaction approvePayment()"]
    end
    subgraph Mitra["Mitra (Mobile Flutter)"]
        M01["Lihat Nominal & Rekening BRI<br/>GET /api/mitra/commissions"]
        M02["Transfer & Unggah Bukti Setor<br/>POST /api/mitra/commissions/{id}/proof"]
        M03["Lihat Catatan Penolakan & Unggah Ulang"]
    end
    subgraph Audit["FCM & Audit Log"]
        X01["Push FCM commission_created<br/>& Audit commission.generated"]
        X02["Catat Audit commission.approved<br/>Status Lunas"] --> END((Selesai))
    end

    A01 --> B01 --> B02 --> X01
    B02 --> M01 --> M02 --> B03 --> A02 --> D01
    D01 -->|Tolak + Catatan| E01 --> M03 -.->|Re-upload| M02
    D01 -->|Valid| A03 --> B04 --> X02
```

</details>

### Tabel Scenario & Integration Testing (SCN-02)

| ID TC | Jenis Uji | Skenario & Langkah Uji Lintas Aktor | Input / Endpoint Aktual | Hasil Diharapkan (HTTP, DB, UI) | Bukti Uji Otomatis (PHPUnit) | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: |
| **TC-02.1** | Happy Path | Admin men-generate tagihan komisi bulanan dari order `paid`, sistem menghitung 10% & jatuh tempo tanggal 5 bulan berikutnya | `POST /admin/komisi/generate` (`period_month`) | Invoice `unpaid` dibuat di `mitra_commission_invoices`, tanggal jatuh tempo tanggal 5 (`Asia/Jakarta`), push FCM `commission_created` terkirim, audit `commission.generated` tercatat | `MitraCommissionBillingTest::test_generate_monthly_commission_enforce_overdue_and_admin_approval_lifecycle`, `FcmNotificationTest::test_commission_created_and_overdue_send_fcm_to_mitra` | **PASS** |
| **TC-02.2** | Upload & Approval | Mitra membaca daftar tagihan, mengunggah foto bukti transfer, Admin preview bukti dan menekan Verifikasi Lunas | `GET /api/mitra/commissions`, `POST /api/mitra/commissions/{id}/proof`, `POST /admin/komisi/{id}/approve` | Status berubah `unpaid` -> `pending_review` -> `paid`; `verified_by` dan `paid_at` terisi; URL bukti relatif aman; audit `commission.approved` tercatat | `MitraCommissionBillingTest::test_generate_monthly_commission_enforce_overdue_and_admin_approval_lifecycle`, `AuditV141BugfixesTest::test_commission_proof_url_is_relative_and_admin_actions_record_audit_trail` | **PASS** |
| **TC-02.3** | File Hygiene | Mitra mengunggah ulang bukti transfer baru, serta skenario kegagalan update DB saat upload | `POST /api/mitra/commissions/{id}/proof` (re-upload & DB exception) | File bukti lama yang dikelola sistem dihapus aman (file unmanaged tidak terhapus), ekstensi mengikuti MIME, dan rollback menghapus file baru bila DB gagal | `MitraCommissionBillingTest::test_reuploading_commission_proof_deletes_old_file_uses_mime_extension_and_guards_unmanaged_paths`, `test_upload_commission_proof_rolls_back_stored_file_when_db_update_fails` | **PASS** |
| **TC-02.4** | Edge Case Tanggal | Generate tagihan bulanan dijalankan pada tanggal 31 (uji overflow bulan Februari/pendek) | `CommissionBillingService::generateForMonth()` pada tgl 31 | Perhitungan `subMonthNoOverflow()` dan `addMonthNoOverflow()` menghasilkan periode & jatuh tempo tanggal 5 yang akurat tanpa loncatan bulan | `AuditV141BugfixesTest::test_commission_billing_handles_day_31_safely_and_prevents_premature_unlock` | **PASS** |

---

## 4. SCN-03: Penanganan Overdue Komisi (Blokir 403 -> Bayar -> Auto-Reaktivasi)

- **PIC Anggota**: Jizdan (`@chin`)
- **Aktor / Swimlane**: Scheduler / Admin, Backend Guard & DB, Mitra (Mobile Flutter), Pengendara (Publik)
- **Prasyarat**: Mitra memiliki minimal satu tagihan komisi `unpaid` dengan `due_date < today` (`Asia/Jakarta`).
- **Artefak Kode Aktual**:
  - Penegakan & Auto-Unlock: `App\Services\CommissionBillingService::enforceOverdue()`, `hasOverdueInvoice()`, `approvePayment()`
  - Guard API: `App\Http\Controllers\Api\MitraOrderController::authorizeVerifiedActiveMitra()` (`HTTP 403`, `code: 'commission_overdue'`), `MitraStatusController::updateStatus()`, `MitraPublicController::index()`, `ServiceRequestController::store()`
  - Bypass Terkontrol: Route `/api/mitra/commissions` dan `/api/mitra/commissions/{id}/proof` ditempatkan di dalam `auth:sanctum` di luar middleware `active`, serta `AuthController::isCommissionOverdueLocked()` mengizinkan login/profil baca saja agar Mitra tetap dapat melunasi tunggakan.

![SCN-03 Penanganan Overdue Komisi](diagrams/scn-03-overdue-commission.svg)

<details>
<summary>Sumber Diagram Mermaid (SCN-03)</summary>

```mermaid
flowchart TB
    subgraph Admin["Scheduler / Admin"]
        S03((Mulai)) --> A01["Cek Invoice unpaid Lewat Tgl 5<br/>enforceOverdue() + Push FCM"]
        A02["Admin Verifikasi Lunas<br/>POST /admin/komisi/{id}/approve"]
    end
    subgraph Backend["Backend Guard & DB"]
        B01["Set status=overdue, is_active=false,<br/>is_online=false, suspend_reason=OVERDUE"]
        E01["Blokir Operasional HTTP 403<br/>code: commission_overdue"]
        B02["Terima Bukti meski is_active=false<br/>Route di luar middleware active"]
        D01{"Masih ada overdue lain?"}
        B03["Auto-Reaktivasi: is_active=true<br/>Hapus suspend_reason/at/by"]
    end
    subgraph Mitra["Mitra (Mobile Flutter)"]
        M01["Tetap Bisa Login, Coba Siaga/Radar<br/>PATCH /status | GET /orders/nearby"]
        M02["Kunci OnlineToggle & Redirect<br/>/mitra/commissions"]
        M03["Unggah Bukti Pelunasan<br/>POST /api/mitra/commissions/{id}/proof"]
        E02["Tetap Terkunci hingga Semua Lunas"] --> END1((Selesai))
    end
    subgraph Publik["Pengendara (Publik)"]
        U01["Bengkel Hilang dari GET /api/mitra<br/>Tolak preferred_mitra_id (422)"]
        U02["Bengkel Tampil Lagi & Siap Order"] --> END2((Selesai))
    end

    A01 --> B01
    B01 --> M01 --> E01 --> M02 --> M03 --> B02 --> A02 --> D01
    B01 --> U01
    D01 -->|Ya| E02
    D01 -->|Tidak| B03 --> U02
```

</details>

### Tabel Scenario & Integration Testing (SCN-03)

| ID TC | Jenis Uji | Skenario & Langkah Uji Lintas Aktor | Input / Endpoint Aktual | Hasil Diharapkan (HTTP, DB, UI) | Bukti Uji Otomatis (PHPUnit) | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: |
| **TC-03.1** | Enforcement & 403 | Invoice melewati jatuh tempo, sistem jalankan `enforceOverdue()`, Mitra mencoba online, buka radar, terima, atau tolak order | `PATCH /api/mitra/status`, `GET /api/mitra/orders/nearby`, `POST .../accept`, `POST .../decline` | Status invoice `overdue`, `is_active=false`, `is_online=false`; seluruh endpoint operasional membalas HTTP `403` (`code: 'commission_overdue'`) | `MitraOverdueAndActiveOrderTest::test_overdue_mitra_is_blocked_from_nearby_accept_and_decline`, `MitraCommissionBillingTest::test_mitra_with_overdue_invoice_cannot_go_online_and_duplicate_nik_is_rejected` | **PASS** |
| **TC-03.2** | Isolasi Publik | Pengendara melihat daftar bengkel publik dan mencoba memilih bengkel yang sedang overdue sebagai `preferred_mitra_id` | `GET /api/mitra`, `POST /api/service-requests` (`preferred_mitra_id`) | Mitra overdue tidak muncul di `GET /api/mitra`, dan pembuatan order ke mitra overdue ditolak HTTP `422` | `MitraOverdueAndActiveOrderTest::test_public_mitra_list_excludes_overdue_mitra_and_aggregates_ratings`, `test_store_service_request_rejects_overdue_preferred_mitra` | **PASS** |
| **TC-03.3** | Akses Pelunasan Terkontrol | Mitra overdue vs Mitra suspend manual mencoba login/OTP/baca profil dan unggah bukti komisi | `POST /api/login`, `GET /api/profile`, `POST /api/mitra/commissions/{id}/proof` | Mitra overdue diizinkan login + ekspos flag lock + upload bukti; Mitra suspend manual tetap diblokir penuh | `WorkflowHardeningGuardsTest::test_mitra_locked_for_overdue_commission_can_login_and_read_profile_while_manual_suspend_is_blocked`, `AuditV141BugfixesTest::test_overdue_locked_mitra_login_otp_and_profile_expose_lock_flags` | **PASS** |
| **TC-03.4** | Auto-Reaktivasi & Guard | Admin approve 1 dari 2 invoice overdue (tetap terkunci) lalu approve invoice overdue terakhir | `POST /admin/komisi/{id}/approve` | Selama masih ada overdue lain akun tetap `is_active=false` (anti premature unlock); saat overdue habis, akun otomatis `is_active=true` dan `suspend_reason=null` | `AuditV141BugfixesTest::test_commission_billing_handles_day_31_safely_and_prevents_premature_unlock`, `MitraCommissionBillingTest::test_generate_monthly_commission_enforce_overdue_and_admin_approval_lifecycle` | **PASS** |

---

## 5. SCN-04: Rekonsiliasi Transaksi 10%/90%, Deteksi Anomali, Export CSV, & Laporan Cetak A4

- **PIC Anggota**: Rangga (`@Rangga`)
- **Aktor / Swimlane**: Admin Web (Vue/Inertia), Backend Transaksi & FinancialService, Output Berkas & Cetak
- **Prasyarat**: Admin terautentikasi sesi web (`auth` + `EnsureUserIsAdmin`) dan terdapat baris transaksi pada tabel `payments`.
- **Artefak Kode Aktual**:
  - Controller: `GET /admin/transaksi`, `GET /admin/transaksi/export-csv`, `GET /admin/transaksi/print` (`App\Http\Controllers\Admin\TransactionController`)
  - Layanan Keuangan: `App\Services\FinancialService::splitPayment()` (10% `platform_fee`, 90% `mitra_earnings`, tanpa dompet internal) & `FinancialService::getAnomalyRawSql()` (toleransi `Rp 0,01`)
  - Frontend SPA: `resources/js/pages/Admin/Transactions/Index.vue` dan template cetak `resources/views/admin/transactions/print.blade.php`

![SCN-04 Rekonsiliasi Transaksi, Export CSV, & Laporan Cetak A4](diagrams/scn-04-transaction-reconciliation.svg)

<details>
<summary>Sumber Diagram Mermaid (SCN-04)</summary>

```mermaid
flowchart TB
    subgraph Admin["Admin Web (Vue/Inertia)"]
        S04((Mulai)) --> A01["Buka /admin/transaksi & Atur Filter<br/>Tanggal WIB, Status, Metode, Mitra, Cari"]
        A02["Tampilkan Tabel & KPI 10%/90%<br/>Tanpa Dompet Internal"]
        D02{"Pilih Aksi Ekspor?"}
    end
    subgraph Backend["Backend Transaksi & Split"]
        B01["Query Terfilter Zona Asia/Jakarta WIB<br/>TransactionController@index"]
        D01{"Selisih split > Rp 0,01?"}
        B02["Stream CSV UTF-8 BOM + Guard Anti-Formula<br/>GET /admin/transaksi/export-csv"]
        B03["Render Laporan A4 & Label Metode<br/>GET /admin/transaksi/print"]
    end
    subgraph Output["Output Berkas & Cetak"]
        E01["Tandai Badge Anomali & anomalyCount<br/>FinancialService::getAnomalyRawSql()"]
        O01["Unduh File .csv Sinkron Filter WIB"] --> END((Selesai))
        O02["Preview & Cetak Laporan Keuangan A4"] --> END
    end

    A01 --> B01 --> D01
    D01 -->|Ya| E01 --> A02
    D01 -->|Normal| A02
    A02 --> D02
    D02 -->|Export CSV| B02 --> O01
    D02 -->|Cetak A4| B03 --> O02
```

</details>

### Tabel Scenario & Integration Testing (SCN-04)

| ID TC | Jenis Uji | Skenario & Langkah Uji Lintas Aktor | Input / Endpoint Aktual | Hasil Diharapkan (HTTP, DB, UI) | Bukti Uji Otomatis (PHPUnit) | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: |
| **TC-04.1** | Split 10%/90% & Summary | Pembayaran tersimpan otomatis terbagi 10% platform dan 90% mitra; halaman `/admin/transaksi` menjumlahkan total sinkron dengan baris | `FinancialService::splitPayment()`, `GET /admin/transaksi` | `platform_fee = 10%`, `mitra_earnings = 90%`, ringkasan KPI `totalNominal`, `totalPlatformFee`, `totalMitraEarnings` tepat sama dengan jumlah baris | `FinancialCalculationTest::test_payment_creation_automatically_calculates_and_persists_split_in_database`, `AdminTransactionTest::test_admin_can_view_transactions_and_summary_matches_sum_of_rows` | **PASS** |
| **TC-04.2** | Filter Multi-Dimensi WIB | Admin memfilter transaksi berdasarkan rentang tanggal WIB (inklusif awal & akhir), status (`paid`/`pending_confirmation`), metode, bengkel mitra, dan kata kunci | `GET /admin/transaksi?start_date=...&end_date=...&status=...&method=...&mitra_id=...&search=...` | Seluruh filter akurat pada batas zona `Asia/Jakarta` (WIB), tidak memunculkan baris di luar kriteria | `AdminTransactionTest::test_date_filter_is_inclusive_at_both_ends`, `test_filter_by_status_and_method`, `test_filter_by_mitra_bengkel`, `test_admin_can_search_transactions_by_code_or_user_name`, `AuditV141BugfixesTest::test_transaction_filter_supports_pending_confirmation` | **PASS** |
| **TC-04.3** | Deteksi Anomali | Terdapat baris `payments` yang nominal split-nya tidak sesuai rumus 10%/90% (selisih > `Rp 0,01`) | `GET /admin/transaksi` + data payment anomali | `anomalyCount` bertambah dan baris terkait ditandai `is_anomaly = true` untuk audit admin | `AdminTransactionTest::test_anomaly_detection_flags_inconsistent_transactions`, `FinancialCalculationTest::test_payment_creation_preserves_custom_anomaly_and_flags_it` | **PASS** |
| **TC-04.4** | Export CSV & Cetak A4 | Admin mengekspor transaksi terfilter ke CSV dan membuka laporan cetak A4; non-admin mencoba mengakses URL ekspor | `GET /admin/transaksi/export-csv`, `GET /admin/transaksi/print` | CSV menyertakan BOM UTF-8, tanggal WIB konsisten, & proteksi formula injection; cetak A4 merender label metode terbaca manusia; non-admin ditolak `403` | `AdminTransactionExportTest::test_admin_can_export_filtered_transactions_as_csv`, `test_admin_can_open_print_report`, `test_print_report_renders_human_readable_filters_and_method_labels`, `test_non_admin_cannot_export_or_print_transactions`, `AdminMetricsAndTimezoneFixTest::test_transaction_table_filter_csv_and_print_use_consistent_asia_jakarta_wib_timezone` | **PASS** |

---

## 6. SCN-05: Manajemen Pengguna (Suspend dengan Alasan Preset & Aktivasi Ulang)

- **PIC Anggota**: Ifa (`@faizahmuf`)
- **Aktor / Swimlane**: Admin Web (Vue/Inertia), Backend UserController & Middleware, Akun User / Mitra, FCM & Audit Log
- **Prasyarat**: Admin login di Web Admin dan mengakses daftar akun `user` / `mitra` pada `/admin/users`.
- **Artefak Kode Aktual**:
  - Controller: `GET /admin/users`, `GET /admin/users/{id}`, `PATCH /admin/users/{id}/toggle-status`, `DELETE /admin/users/{id}` (`App\Http\Controllers\Admin\UserController`)
  - Konfigurasi Preset: `config/suspend.php` (**6 preset User**: order fiktif, batal sepihak, perilaku tidak sopan, gagal bayar/bukti palsu, aktivitas mencurigakan, `Lainnya`; **7 preset Mitra**: rating rendah, ulasan buruk, sering tolak order, pelanggaran HET, dokumen tidak valid, tunggakan komisi, `Lainnya`)
  - Middleware & Audit: `App\Http\Middleware\EnsureUserIsActive` (`active`), `App\Services\AdminActivityLogger`, `App\Services\FcmService`

![SCN-05 Manajemen Pengguna Suspend & Reaktivasi](diagrams/scn-05-user-suspension.svg)

<details>
<summary>Sumber Diagram Mermaid (SCN-05)</summary>

```mermaid
flowchart TB
    subgraph Admin["Admin Web (Vue/Inertia)"]
        S05((Mulai)) --> A01["Buka /admin/users, Filter Role & Detail<br/>Status Aktif / Disuspend"]
        D01{"Target akun admin?"}
        D02{"Pilih Aksi Akun?"}
    end
    subgraph Backend["Backend User & Middleware"]
        E01["Tolak Suspend/Hapus Admin & Diri Sendiri<br/>HTTP 403 / 422"]
        B01["Validasi Alasan Preset per Role<br/>config/suspend.php (Lainnya wajib catatan)"]
        D03{"Alasan valid?"}
        B02["Set is_active=false, is_online=false,<br/>Cabut Semua Token Sanctum"]
        B03["Set is_active=true & Bersihkan<br/>suspend_reason/by/at"]
    end
    subgraph Target["Akun User / Mitra"]
        E02["Tolak Permintaan HTTP 422"]
        T01["API Terblokir 401/403 & Hilang dari Peta<br/>EnsureUserIsActive"]
        T02["Akun Aktif & Bisa Login Ulang"]
    end
    subgraph Audit["FCM & Audit Log"]
        X01["Push FCM Suspend & Audit user.suspended"] --> END((Selesai))
        X02["Push FCM Reaktivasi & Audit user.activated"] --> END
    end

    A01 --> D01
    D01 -->|Ya| E01
    D01 -->|Tidak| D02
    D02 -->|Suspend| B01 --> D03
    D03 -->|Tidak 422| E02
    D03 -->|Ya| B02 --> T01 --> X01
    D02 -->|Aktifkan| B03 --> T02 --> X02
```

</details>

### Tabel Scenario & Integration Testing (SCN-05)

| ID TC | Jenis Uji | Skenario & Langkah Uji Lintas Aktor | Input / Endpoint Aktual | Hasil Diharapkan (HTTP, DB, UI) | Bukti Uji Otomatis (PHPUnit) | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: |
| **TC-05.1** | Suspend E2E | Admin memilih akun User/Mitra lalu men-suspend dengan alasan preset valid; Mitra yang disuspend langsung diuji token & visibilitas petanya | `PATCH /admin/users/{id}/toggle-status` (`is_active=false`, `suspend_reason`) | `is_active=false`, `is_online=false`, seluruh token Sanctum dicabut (`tokens()->delete()`), hilang dari peta Overview, push FCM & audit log `user.suspended` tercatat | `AdminUserSuspensionTest::test_admin_can_suspend_user_and_record_reason_actor_and_time`, `test_suspending_mitra_revokes_tokens_sets_offline_and_excludes_from_overview_map`, `FcmNotificationTest::test_admin_suspend_and_reactivate_send_account_status_fcm`, `AdminActivityLogTest::test_user_suspend_activate_and_delete_record_admin_activity_logs` | **PASS** |
| **TC-05.2** | Validasi Preset | Admin mencoba suspend tanpa alasan, dengan alasan di luar preset, atau memilih `Lainnya` tanpa catatan tambahan | `PATCH /admin/users/{id}/toggle-status` (alasan kosong / non-preset / `Lainnya` kosong) | Permintaan ditolak validasi (`422` / redirect error); status akun tetap `Aktif` | `AdminUserSuspensionTest::test_suspending_user_requires_a_reason`, `test_suspend_reason_must_be_a_preset_and_other_requires_a_note` | **PASS** |
| **TC-05.3** | Reaktivasi | Admin mengaktifkan kembali akun yang disuspend melalui tombol Aktivasi Ulang | `PATCH /admin/users/{id}/toggle-status` (`is_active=true`) | `is_active=true`, seluruh kolom `suspend_reason`, `suspended_by`, `suspended_at` dibersihkan (`null`), push FCM & audit `user.activated` tercatat | `AdminUserSuspensionTest::test_admin_can_reactivate_user_and_clear_suspension_details`, `test_toggle_status_accepts_boolean_and_string_active_values` | **PASS** |
| **TC-05.4** | Proteksi Admin & Riwayat | Admin mencoba suspend/hapus sesama admin atau diri sendiri, serta mencoba hapus akun yang punya riwayat order vs tanpa riwayat order | `PATCH /admin/users/{id}/toggle-status`, `DELETE /admin/users/{id}` | Suspend/hapus akun `admin` dan diri sendiri ditolak; hapus akun dengan riwayat `service_requests` ditolak demi integritas data; akun tanpa riwayat berhasil dihapus | `AdminUserManagementTest::test_admin_cannot_deactivate_self`, `AdminUserSuspensionTest::test_admin_accounts_cannot_be_suspended_through_user_management`, `test_admin_cannot_delete_another_admin_via_user_management`, `test_admin_cannot_delete_user_or_mitra_with_service_request_history`, `test_admin_can_delete_user_without_service_request_history` | **PASS** |

---

## 7. SCN-06: Monitoring Real-Time Peta SOS Overview & Detail Timeline Order

- **PIC Anggota**: Jizdan (`@chin`)
- **Aktor / Swimlane**: Admin Web (Overview.vue & Leaflet), Backend Overview & OrderController, PostgreSQL & Cuaca WIB
- **Prasyarat**: Sesi web Admin aktif; terdapat data bengkel terverifikasi (`approved`) dan pesanan darurat aktif pada database.
- **Artefak Kode Aktual**:
  - Controller: `GET /admin/overview`, `GET /admin/montir-sebaran`, `GET /api/admin/montir-sebaran` (`App\Http\Controllers\Admin\OverviewController`), `GET /admin/orders/{id}` (`App\Http\Controllers\Admin\OrderController`)
  - Frontend SPA: `resources/js/pages/Admin/Overview.vue` (polling `setInterval(fetchMontirSebaran, 15000)` tiap **15 detik**, filter `all`/`online`/`offline`/`sos`, Slide-Over Drawer bengkel, adaptif siang/malam + cuaca WIB, sanitasi HTML popup Leaflet anti-XSS) dan `resources/js/pages/Admin/Orders/Show.vue`

![SCN-06 Monitoring Real-Time Peta SOS Overview & Detail Timeline Order](diagrams/scn-06-overview-monitoring.svg)

<details>
<summary>Sumber Diagram Mermaid (SCN-06)</summary>

```mermaid
flowchart TB
    subgraph Admin["Admin Web (Overview.vue)"]
        S06((Mulai)) --> A01["Buka /admin/overview & Pilih Periode<br/>Hari Ini / 7 Hari / Bulan Ini"]
        A02["Render Peta Leaflet Full-Width<br/>Tema Siang/Malam & Escape HTML Anti-XSS"]
        A03["Polling Otomatis Setiap 15 Detik<br/>GET /admin/montir-sebaran"]
        A04["Update Marker, Filter & Klik Pin SOS<br/>GET /admin/orders/{id}"]
    end
    subgraph Backend["Backend Overview & Order"]
        B01["Hitung KPI Montir, Order, Volume, Fee 10%<br/>OverviewController@index"]
        B02["Balas JSON Sebaran Montir & Pin SOS WIB<br/>Hanya Mitra approved + Order aktif"]
        E01["Hentikan pollTimer & Redirect /admin/login<br/>HTTP 401 X-Session-Expired"]
        B03["Muat User, Mitra, Vehicle, Items, Bukti Bayar<br/>OrderController@show"]
    end
    subgraph Data["PostgreSQL & Cuaca WIB"]
        P01["Ambil Data Bengkel, Order Aktif & WIB"]
        D01{"Sesi Admin valid?"}
        P02["Tampilkan Timeline Status ASC (WIB)<br/>mencari_montir -> selesai"] --> END((Selesai))
    end

    A01 --> B01 --> P01 --> A02 --> A03 --> B02 --> D01
    D01 -->|Tidak 401| E01
    D01 -->|Ya 200| A04 --> B03 --> P02
```

</details>

### Tabel Scenario & Integration Testing (SCN-06)

| ID TC | Jenis Uji | Skenario & Langkah Uji Lintas Aktor | Input / Endpoint Aktual | Hasil Diharapkan (HTTP, DB, UI) | Bukti Uji Otomatis (PHPUnit) | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: |
| **TC-06.1** | KPI & Filter Periode | Admin membuka `/admin/overview` dan mengganti periode (`today`, `week`, `month`) | `GET /admin/overview?period=today|week|month` | Nilai KPI Montir Aktif, Pending Verifikasi, Order, Volume Transaksi, dan Fee 10% akurat tanpa penghitungan ganda pada hari ke-7 (`week`) | `AdminOverviewTest::test_admin_can_view_overview_with_matching_metric_values`, `test_pending_verification_metric_counts_each_application`, `test_period_filter_works_on_overview`, `AdminMetricsAndTimezoneFixTest::test_overview_week_period_does_not_double_count_day_minus_7` | **PASS** |
| **TC-06.2** | Polling Peta 15 Detik | Overview melakukan polling ke `/admin/montir-sebaran`; cek penyaringan mitra `approved` dan order aktif termasuk `menunggu_pembayaran` | `GET /admin/montir-sebaran`, `GET /api/admin/montir-sebaran` | JSON mengembalikan hanya bengkel berstatus `approved`, waktu `Asia/Jakarta` (WIB), dan menyertakan order aktif hingga `menunggu_pembayaran`; endpoint API wajib token admin | `AdminOverviewTest::test_web_montir_sebaran_polling_endpoint_returns_json`, `test_api_montir_sebaran_endpoint_requires_admin_token`, `test_montir_sebaran_only_includes_approved_mitras`, `test_montir_sebaran_includes_orders_waiting_for_payment`, `AuditV141BugfixesTest::test_overview_montir_sebaran_uses_wib_and_activity_log_filters_by_wib_date` | **PASS** |
| **TC-06.3** | Detail Timeline Order | Admin mengklik pin order SOS untuk membuka layar detail order A05 beserta rincian jasa, bukti bayar, dan riwayat status | `GET /admin/orders/{id}` | Menampilkan data Pengendara, Mitra, Kendaraan, `service_items`, URL bukti pembayaran (`payment_proof_url`), dan seluruh `statusLogs` urut kronologis menaik (`ASC`, WIB) | `AdminOrderDetailTest::test_admin_can_view_order_detail_with_cost_breakdown_and_entities`, `test_timeline_displays_all_history_logs_in_ascending_order`, `PaymentProofAndConfirmApiTest::test_admin_order_show_exposes_payment_proof_url` | **PASS** |
| **TC-06.4** | Keamanan Sesi & Anti-XSS | Non-admin mengakses overview/detail order, sesi Inertia kedaluwarsa saat polling, serta uji sanitasi popup Leaflet | `GET /admin/overview` (non-admin / logged-out Inertia), audit template popup `Overview.vue` | Non-admin ditolak (`403`/redirect), sesi kedaluwarsa membalas `401` + `X-Session-Expired` sehingga timer berhenti rapi, dan popup Leaflet bebas interpolasi HTML mentah | `AdminOverviewTest::test_non_admin_cannot_access_overview`, `AdminOrderDetailTest::test_non_admin_cannot_access_order_detail`, `AdminAuthWebTest::test_inertia_guest_request_after_logout_returns_401_with_session_expired_header`, `SecurityAuditFixTest::test_leaflet_popups_do_not_use_raw_template_interpolation` | **PASS** |

---

## 8. Ringkasan Verifikasi Pengujian Otomatis Backend (`v1.6.13`)

Seluruh tabel pengujian di atas terverifikasi langsung terhadap suite otomatis Backend Laravel sebelum rilis UAS:

```bash
cd Project/mogokin_backend
php artisan test --compact
```

- **Hasil Eksekusi Aktual (5 Desember 2026)**: **307 / 307 tests PASSED** (**2,436 assertions**, `0 failures`, `0 skipped`).
- **Cakupan Skenario**: 100% dari 6 skenario Backend & Web Admin (`SCN-01` s.d. `SCN-06`) memiliki bukti uji integrasi PHPUnit yang berjalan dan lulus penuh.
