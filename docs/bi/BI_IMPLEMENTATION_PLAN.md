# BI Implementation Readiness Audit & Implementation Plan v1

| Field | Nilai |
|---|---|
| Dokumen | `docs/bi/BI_IMPLEMENTATION_PLAN.md` |
| Versi | 1.3-draft |
| Tanggal | 1 Desember 2026 (finalisasi OP-03, OP-05, OP-07A) |
| Status | **READY FOR OWNER FINAL REVIEW** — audit/readiness & plan dokumentasi saja; **BELUM ADA IMPLEMENTASI**; **BELUM DISETUJUI FINAL OLEH OWNER** |
| Acuan resmi | `docs/bi/BI_FINANCIAL_REDESIGN_SPECIFICATION.md` v1.4.0 (OD-01–OD-09, OOD-01–OOD-11, OQ-01–OQ-04, FD-01A–FD-17, 6 menu Owner, TS-01–TS-40) |
| Batasan | Tidak ada perubahan source code, migration, database, data operasional, API, UI, permission, konfigurasi, commit, atau push. |

## Ringkasan Perubahan v1.2-draft → v1.3-draft

- **OP-03 (FINAL, Opsi A):** Permission granular per tindakan. Owner full access; Admin default-deny finance; permission diberikan individual oleh Owner; tidak ada akses finance implisit karena role Admin; Karyawan/Kurir tidak punya akses pengelolaan keuangan. Matriks §13 difinalisasi sebagai rancangan dokumentasi (nama permission belum diterapkan ke sistem).
- **OP-05 (FINAL, Opsi A):** Akses BI legacy hanya Owner. Legacy yang belum tergantikan hanya dapat diakses Owner; Admin/Karyawan/Kurir ditolak via navigasi, URL langsung, dan endpoint API/backend. Redirect ke fitur baru hanya setelah pengganti tersedia, tervalidasi, dan cakupan fungsi setara. Tidak ada double-write/perubahan makna laporan.
- **OP-07A (FINAL, Opsi A):** Adjustment langsung Owner dapat langsung berlaku setelah konfirmasi eksplisit dan audit trail lengkap. Alur Admin tetap submit -> approval Owner -> apply/reject; Admin pembuat tidak boleh self-approve.
- Memperbarui Decision Register, §10 legacy access, §12 approval workflow, §13 permission matrix, §11 test mapping/go-live gates, §14 risiko, §15 dependensi, §16 DoD, §18 keputusan final/tertunda.
- **Tetap tertunda:** OP-01 tanggal cutover BI, OP-02 nilai/tanggal efektif saldo awal aktual per akun.

## Ringkasan Perubahan v1.1-draft → v1.2-draft

- Menambahkan **OI-07–OI-11** ke Decision Register, termasuk dampak dan acceptance criteria.
- **OI-07:** Permission Admin finance default-deny; tidak ada akses implisit karena role Admin; Owner tetap full access.
- **OI-08:** Bukti pembayaran historis diperluas (transfer/kuitansi/invoice/dokumen verifiable/manual Owner); verifikasi manual wajib audit fields; tanggal bayar tidak boleh diasumsikan; jika tidak pasti tetap belum terverifikasi.
- **OI-09:** Transisi V1/V2 redirect per fitur hanya jika pengganti siap/tervalidasi/setara; legacy tanpa pengganti tetap akses internal terbatas; kriteria kesiapan pengganti didokumentasikan.
- **OI-10:** Akun kas default Tunai/Bank/E-wallet, tetapi desain harus mendukung akun dinamis tambahan; transfer internal tetap netral.
- **OI-11:** Saldo awal create/correct hanya Owner + audit trail; adjustment Admin berpermission hanya bisa mengajukan, wajib approval Owner sebelum berdampak; pembuat tidak boleh self-approve. Sub-keputusan Owner-direct adjustment diselesaikan di v1.3-draft (OP-07A).
- Memperbarui Permission Matrix, prosedur verifikasi historis, cash account design, approval workflow, transition, risk register, dependencies, DoD, go-live gates, test mapping TS-01–TS-40, dan keputusan terbuka.

## 1. Ringkasan Kondisi Implementasi Saat Ini

### 1.1 Temuan utama (berdasarkan audit repository read-only)

**Backend/data model:**
- Skema inti ada: `pesanan`, `detail_pesanan`, `pembayaran`, `refunds/refund_events`, `pengeluaran/expense_categories/expense_status_histories`, `antar_jemput`, `riwayat_status_pesanan`, `payment_attempt_events`, `payment_reconciliations`, `bi_audit_trails`, `discount_allocations`, `customers`, `regions`. Bukti: migrations `2026_11_15_*`, `2026_11_24_000000_create_pengeluaran_table.php`, `2026_11_27_*payment_integrity*`, `2026_11_29_000001_create_bi_v2_master_tables.php`, `2026_11_29_000002_add_bi_v2_fields_to_core_tables.php`, `2026_11_29_000007_add_refund_evidence_fields.php`; models di `backend/app/Models` dan `backend/app/Models/V2`.
- Gap skema besar untuk BI v1.4.0: tidak ada tabel cash account, opening balance, cash ledger, cash transfer, customer advance liability, order adjustment. `pengeluaran` belum punya `paid_at`/status bayar parsial/riwayat pembayaran. `pesanan` belum punya pemisahan revenue pengantaran customer-charged (dan OQ-01 menetapkan tidak dibuat aktif).
- `OrderService::complete()` (V2) menetapkan `status_pesanan=selesai`, `completed_at`, `tanggal_selesai`, `completed_by`, bukti serah terima, riwayat, audit. `PaymentAttemptService::syncReconciliation()` menghitung piutang `total_harga - total_applied` tanpa syarat selesai. `RefundService::pay()` menetapkan `paid_at`. `ExpenseService` punya manual/auto/status/correct/void tapi tidak punya paid_at.

**Backend services/API:**
- V2 BI/finance existing: KPI (`/api/v2/kpi*`), dashboard scoped (`/api/v2/dashboard/owner|operational|courier`), reports RPT-01..RPT-14 (`/api/v2/reports*`), payments attempts/refunds/expenses. Controllers: `BiDashboardController`, `KpiController`, `ReportController`, `ExportController`, `PaymentController`, `RefundController`, `ExpenseController`.
- Perhitungan saat ini masih basis cash/applied lama untuk revenue utama: F-04 `SUM(amount_applied)` berhasil non-void, F-05 `SUM(amount_received)`, F-12 `F-04 - recognizedRefund` (heuristik cancelled-order), F-13 expense `berlaku` by `tanggal`, F-14/RPT-11 "Selisih Pendapatan dan Pengeluaran" = F-12-F-13. Tidak ada cash-flow, tidak ada accrual revenue FD-01A, tidak ada FD-15-17.
- Konflik V1/V2: V1 Dashboard pakai `Pembayaran.sum(jumlah_bayar)`; V1 PaymentController store langsung berhasil tanpa lifecycle attempt penuh; V1 OrderController/PengeluaranController punya perilaku hard-delete/semantik berbeda; V2 memakai void/soft-delete/audit.

**Frontend:**
- Frontend berada di `dashboard/` (bukan `web/`/`frontend/`). BI V2 ada: `/bi/v2/dashboard` (Owner, `bi.finance.view`), `/bi/v2/reports`, `/bi/v2/reports/:report`, `/bi/v2/reports/drilldown`, `/bi/v2/reports/operational`, `/bi/v2/expenses`, `/bi/v2/exports`, payments/refunds/customers/regions/audit.
- 6 menu Owner target belum 1:1: Dashboard Keuangan belum bernama/didedikasikan; Pendapatan tidak ada; Pengeluaran ada; Laba Rugi tidak ada (hanya RPT-11 "Selisih"); Arus Kas tidak ada end-to-end; Laporan ada sebagai workspace generik, bukan paket 6 laporan Owner.
- Komponen reusable: `BiPeriodFilter`, `BiPanel/BiStatePanel/BiDataTable/BiMetricCard/BiReportTable`, `biV2` store, `bi-v2.ts` client, `ReportsWorkspace`, guards/permission patterns.

**Testing:**
- Backend V2 tests ada: `KpiFinanceCoverageTest`, `KpiReportTest`, `ReportCoverageTest`, `RefundTest`, `PaymentIntegrityTest`, `LogisticsExpenseTest`, `ExportEvidenceTest`, `DashboardApiContractTest`, `PermissionAndCompatibilityTest`, `RolePermissionMatrixTest`, `V1RegressionTest`, `OrderIntegrityTest`, `OperationalIntegrationTest`, dll. Unit: `BiPeriodServiceTest`, `DiscountAllocatorTest`, `XlsxWriterCleanupTest`.
- TS-01–TS-40 terdokumentasi di spesifikasi tetapi **tidak ada pemetaan ID TS eksplisit** di test. Coverage domain parsial/tidak langsung; Arus Kas/opening/transfer/DP liability/accrual-cash split/Laba Rugi Owner/correction adjustment belum tercakup end-to-end. Tidak ditemukan test frontend app BI (`dashboard/src` tanpa `*.test/*.spec*`).


## 2. Decision Register Keputusan Owner Implementasi (OI-01–OI-11)

> Keputusan berikut adalah **keputusan Owner implementasi**. Keputusan ini melengkapi rencana implementasi, **tidak mengubah** spesifikasi BI v1.4.0 (OD/OOD/OQ/FD/TS tetap acuan resmi).

| ID | Keputusan | Status | Dampak utama | Referensi |
|---|---|---|---|---|
| OI-01 | **Pengeluaran historis:** pengeluaran tanpa bukti tanggal pembayaran ditandai `belum terverifikasi`; tanggal beban tetap digunakan jika valid; jangan isi `paid_at` berdasarkan asumsi; belum diverifikasi tidak boleh diklaim sebagai arus kas keluar aktual; verifikasi/backfill berdasarkan bukti transaksi. | Final (Owner) | DB skema paid_at/verification, Arus Kas historis, prosedur backfill, testing | FD-06/FD-12, OOD-06 |
| OI-02 | **Saldo awal kas:** input manual oleh Owner; berdasarkan saldo aktual terverifikasi; setiap saldo punya tanggal efektif; perubahan punya audit trail; akun Tunai/Rekening Bank/E-wallet. | Final (Owner) | Tabel opening balance, UI/form, audit trail, gate FD-13 | FD-13, OOD-03/OOD-04 |
| OI-03 | **Transisi V1/V2:** bertahap; sistem lama dipertahankan selama pengembangan/validasi BI baru; navigasi Owner dialihkan setelah BI baru tervalidasi; hindari pencatatan ganda dan perbedaan semantik V1/V2. | Final (Owner) | Strategi rollout, routing/nav, compatibility layer, operasi paralel | OD-01..08, OI-04 |
| OI-04 | **Cakupan rilis pertama:** 6 menu Owner wajib tersedia dan terintegrasi saat BI baru dinyatakan siap go-live; backend/frontend boleh bertahap; go-live melalui validasi menyeluruh. | Final (Owner) | Release scope, go-live gate, urutan backend/frontend, UAT | 6 menu Owner, TS-01–TS-40 |
| OI-05 | **Cutover adjustment:** FD-17 berlaku sejak tanggal cutover BI; koreksi historis sebelum cutover melalui prosedur khusus yang diaudit; jangan ubah periode sumber tanpa mengikuti OOD-10/OQ-03. | Final (Owner) | Cutover policy, adjustment procedure, audit, migrasi koreksi | FD-17, OOD-10, OQ-03 |
| OI-06 | **Hak akses keuangan:** permission granular; Owner akses penuh; Admin berdasarkan permission yang diberikan; Karyawan/Kurir tidak memperoleh akses pengelolaan keuangan. | Final (Owner) | Spatie permission design, API/UI guards, audit, UAT akses | OP-03, §13 |
| OI-07 | **Permission Admin:** Admin tidak memperoleh permission finance secara default. Owner memberikan permission secara individual sesuai kebutuhan tugas. Gunakan prinsip default-deny. Tidak boleh ada akses finance implisit hanya karena pengguna memiliki role Admin. Pertahankan akses penuh Owner. | Final (Owner) | Permission seeding/assignment, middleware/policy, UI guard, test matrix | OI-06, §13 |
| OI-08 | **Bukti pembayaran historis:** verifikasi dapat memakai bukti transfer/kuitansi/invoice/dokumen lain yang dapat diverifikasi; jika tidak ada dokumen formal, Owner dapat verifikasi manual. Verifikasi manual wajib mencatat aktor, waktu verifikasi, alasan, transaksi terkait, hasil verifikasi. Jangan ubah transaksi belum terbukti menjadi terverifikasi tanpa dasar yang dapat dipertanggungjawabkan. Tanggal pembayaran tidak boleh diasumsikan/direkayasa; jika tanggal aktual tidak dapat dipastikan, pertahankan belum terverifikasi dan jangan klaim arus kas aktual. | Final (Owner) | Prosedur backfill, schema verifikasi, audit trail, UI verifikasi, laporan kas | OI-01, §9.3 |
| OI-09 | **Transisi tampilan BI lama:** transisi bertahap dengan redirect menuju fitur BI baru ketika fitur pengganti sudah tersedia dan tervalidasi. Jangan redirect ke fitur baru yang belum siap/belum cakupan fungsi setara. Fitur legacy tanpa pengganti tetap dapat diakses melalui mekanisme internal yang dibatasi. Pastikan tidak terjadi double-write, kehilangan data, atau perubahan makna laporan selama transisi. Dokumentasikan kriteria kesiapan pengganti sebelum redirect diaktifkan. | Final (Owner) | Route redirect, feature readiness checklist, legacy internal access, regression | OI-03, §10 |
| OI-10 | **Akun kas:** akun awal/default Tunai, Bank, dan E-wallet. Owner dapat menambahkan akun kas lain jika diperlukan. Rancangan database, API, validasi, dan laporan harus mendukung akun dinamis. Jangan mengunci implementasi hanya pada tiga akun. Penambahan akun tidak boleh mengubah prinsip transfer internal: transfer bukan pendapatan maupun beban dan tidak mengubah total kas bisnis. | Final (Owner) | Schema cash_accounts dinamis, API CRUD akun, FD-13/15 agregasi dinamis, UI akun | OOD-04, OQ-02, §5 |
| OI-11 | **Persetujuan tindakan sensitif:** Saldo awal: pembuatan/koreksi hanya Owner; setiap perubahan audit trail; Admin tidak boleh dapat kewenangan ini melalui permission umum finance. Penyesuaian transaksi: Admin berpermission khusus boleh mengajukan; wajib disetujui Owner sebelum memengaruhi nilai transaksi/laporan/saldo terkait; catat pembuat, penyetuju, waktu, alasan, nilai sebelum/sesudah, status; Admin pembuat tidak boleh menyetujui sendiri. Owner tetap akses penuh. | Final (Owner) | Approval workflow, permission sensitif, audit trail, API/UI approval | OI-05, OI-07, OP-07A, §12/§13 |
| OP-03 | **Permission granular per tindakan (Opsi A):** Owner akses penuh; Admin tidak mendapat permission finance otomatis; Owner memberi permission Admin secara individual; tidak ada akses finance implisit karena role Admin; Karyawan/Kurir tidak memperoleh akses pengelolaan keuangan. Nama permission adalah rancangan dokumentasi, bukan instruksi ubah permission aktual. | **FINAL (Owner)** | Finalisasi matrix §13, default-deny, guard navigasi/URL/API | OI-06, OI-07, §13 |
| OP-05 | **Akses BI legacy hanya Owner (Opsi A):** Fitur legacy yang belum tergantikan hanya dapat diakses Owner; Admin/Karyawan/Kurir ditolak via navigasi, URL langsung, endpoint API/backend. Fitur legacy yang sudah digantikan hanya diarahkan ke fitur baru setelah siap, tervalidasi, cakupan fungsi setara. Jangan hapus legacy sebelum validasi/cutover sesuai. Tidak ada double-write/perubahan makna laporan. | **FINAL (Owner)** | Legacy access control, redirect readiness, test navigasi/URL/API | OI-03, OI-09, §10 |
| OP-07A | **Adjustment langsung Owner (Opsi A):** Penyesuaian langsung oleh Owner dapat langsung berlaku setelah konfirmasi eksplisit dan pencatatan audit trail lengkap. Alur Admin tetap submit -> menunggu persetujuan -> Owner approve/reject. | **FINAL (Owner)** | Workflow adjustment, audit trail, UI konfirmasi, test apply/approve/reject | OI-11, OQ-03, OOD-10, FD-17, §12 |

### 2.1 Dampak OI-01 — Pengeluaran Historis

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Database | `pengeluaran` perlu field `paid_at` nullable, `payment_status`, `paid_amount`, `payment_verification_status`/metadata verifikasi (usulan), `paid_evidence_ref`, `verified_by/verified_at`. Data historis existing tidak auto-diisi `paid_at`. | Tidak ada migration yang mengisi `paid_at` historis dari asumsi. Field verifikasi tersedia untuk backfill berbasis bukti. |
| Backend | Query Arus Kas/FD-12 hanya menghitung pengeluaran dengan `paid_at` valid dan status verifikasi sesuai aturan. Pengeluaran belum terverifikasi dapat tampil sebagai "beban tercatat, pembayaran belum terverifikasi" tetapi dikecualikan dari Kas Keluar Aktual. | Endpoint cash-flow mengembalikan flag/count pengeluaran belum terverifikasi; FD-12 tidak termasuk baris tanpa bukti paid_at. |
| Frontend | UI Pengeluaran/Arus Kas menampilkan badge "Belum terverifikasi pembayaran"; filter verifikasi; tidak menampilkan angka kas keluar aktual dari data belum terverifikasi. | Owner/Admin tidak bisa menandai terverifikasi tanpa bukti/referensi sesuai prosedur. |
| Migrasi/backfill | Prosedur verifikasi berbasis bukti transaksi; backfill bertahap; audit trail setiap perubahan. | Setiap backfill memiliki bukti, aktor, waktu, before/after. |
| Testing | Test memastikan expense tanpa paid_at terverifikasi tidak masuk FD-12/FD-13; tanggal beban tetap masuk FD-06 jika valid. | TS-32 dan kasus historis belum terverifikasi lulus. |

### 2.2 Dampak OI-02 — Saldo Awal Kas

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Database | `cash_accounts` (Tunai, Rekening Bank, E-wallet) dan `cash_opening_balances` dengan `effective_date`, `amount`, `source_note`, `verified_by/approved_by`, audit. Perubahan saldo awal via adjustment/audit, bukan overwrite senyap. | Setiap akun dapat memiliki saldo awal terverifikasi dengan tanggal efektif; riwayat perubahan tersimpan. |
| Backend | FD-13 tidak "aktual" jika saldo awal akun/periode relevan belum terverifikasi. API opening balance wajib permission, validasi tanggal efektif, audit trail. | Response cash-flow menyertakan `opening_balance_verified=false` dan warning saat belum siap. |
| Frontend | Form input saldo awal Owner-only atau permission khusus; tampilan status verifikasi; blokir klaim saldo akhir aktual jika belum verifikasi. | UI menampilkan warning "Saldo awal belum terverifikasi" dan tidak menampilkan saldo akhir sebagai angka final. |
| Migrasi/data | Tidak ada saldo awal default/assumed. Owner input manual berdasarkan saldo aktual. | Tidak ada seed saldo awal produksi otomatis. |
| Testing | Test FD-13 dengan/ tanpa opening balance terverifikasi; test audit trail perubahan saldo awal. | TS-21/TS-22 diperluas dengan gate verifikasi. |

### 2.3 Dampak OI-03 — Transisi V1/V2

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Backend | V1 dan V2 berjalan paralel selama validasi. Tidak ada perubahan kontrak V1 yang merusak. Adapter/label semantik untuk mencegah angka ganda membingungkan. Satu sumber tulis untuk transaksi baru harus ditetapkan (usulan: operasional tetap jalur existing; BI baru membaca dari sumber yang sama, bukan pencatatan ganda). | Tidak ada double-write. Endpoint V1 tetap lulus regression. |
| Frontend | Navigasi Owner tetap ke V1/legacy sampai validasi BI baru selesai. BI baru dapat diakses terbatas (feature flag/permission/internal) untuk UAT. Setelah validasi, navigasi dialihkan. | Tidak ada dua menu aktif yang membingungkan tanpa label. Cutover navigasi terdokumentasi. |
| Data/migrasi | Tidak ada migrasi destruktif saat paralel. Backfill/verifikasi dilakukan di jalur terkontrol. | Data operasional tidak berubah saat validasi. |
| Testing | Regression V1 + V2 paralel; uji konsistensi angka dengan perbedaan definisi terdokumentasi. | V1RegressionTest dan dashboard/report contract tetap hijau. |

### 2.4 Dampak OI-04 — Cakupan Rilis Pertama

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Scope | 6 menu Owner wajib tersedia dan terintegrasi saat go-live: Dashboard Keuangan, Pendapatan, Pengeluaran, Laba Rugi, Arus Kas, Laporan. Backend/frontend boleh bertahap, tetapi rilis dinyatakan siap hanya setelah semua menu lulus gate. | Tidak ada go-live parsial yang hanya mengekspos sebagian menu tanpa gate. |
| Backend | Semua endpoint FD/Owner menu, audit, permission, export, drilldown siap. | Kontrak API 6 menu lulus integration tests. |
| Frontend | Semua 6 halaman/menu, filter, drilldown, export, empty/error/verification states siap. | UI smoke/UAT untuk 6 menu lulus. |
| Testing | TS-01–TS-40 dipetakan; prioritas kritis lulus; regression V1/V2 lulus; UAT Owner sign-off. | Go-live gate checklist lengkap. |

### 2.5 Dampak OI-05 — Cutover Adjustment

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Database | `order_adjustments` menyimpan `cutover_date` context/policy flag; adjustment sebelum cutover ditolak dari jalur normal FD-17 atau diarahkan ke prosedur khusus. | Adjustment normal hanya berlaku untuk periode koreksi >= cutover policy. |
| Backend | FD-17 aktif sejak tanggal cutover BI (tanggal ditetapkan Owner, tidak diasumsikan). Koreksi sebelum cutover: prosedur khusus teraudit, tidak mengubah periode sumber tanpa OOD-10/OQ-03. | API menolak adjustment pre-cutover pada jalur normal dengan pesan kebijakan; jalur khusus punya audit trail. |
| Frontend | UI adjustment menampilkan tanggal cutover/policy; koreksi pre-cutover diarahkan ke prosedur khusus. | User tidak bisa salah mengirim koreksi pre-cutover sebagai adjustment normal. |
| Prosedur | SOP cutover adjustment: identifikasi kasus, bukti, persetujuan Owner, audit trail, dampak laporan, komunikasi. | Setiap koreksi pre-cutover memiliki record audit lengkap. |
| Testing | Test cutover boundary: sebelum/sesudah cutover; test penolakan perubahan periode sumber. | TS-36-39 plus boundary tests lulus. |

### 2.6 Dampak OI-06 — Hak Akses Keuangan

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Permission | Desain granular Spatie Permission; Owner full access; Admin by granted permissions; Karyawan/Kurir tidak ada akses pengelolaan keuangan. | Matrix permission disetujui Owner sebelum implementasi. |
| Backend | Middleware/policy per aksi sensitif (saldo awal, transfer, adjustment, export, pembayaran pengeluaran, refund). | Endpoint sensitif menolak role/permission tidak sah. |
| Frontend | Route guard, menu visibility, action buttons sesuai permission. | Karyawan/Kurir tidak melihat/mengakses menu pengelolaan keuangan. |
| Audit | Semua aksi keuangan sensitif mencatat aktor, waktu, alasan, before/after. | Audit trail dapat difilter per aksi/aktor/periode. |
| Testing | Role-permission matrix tests; negative tests untuk Karyawan/Kurir/Admin tanpa permission. | Matrix test lulus. |

### 2.7 Dampak OI-07 — Permission Admin Default-Deny

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Permission/Seeding | Admin **tidak** mendapat permission finance default. Assignment finance diberikan individual oleh Owner sesuai kebutuhan tugas. Tidak ada pemberian implisit via role Admin. | Seed/default assignment tidak memberi finance permission ke Admin; audit assignment menunjukkan pemberi, penerima, waktu, permission. |
| Backend | Policy/middleware memeriksa permission eksplisit, bukan sekadar role Admin untuk domain finance sensitif. | Admin tanpa permission finance mendapat 403 pada endpoint finance. |
| Frontend | Menu/aksi finance hanya tampil jika permission eksplisit ada. | Admin tanpa permission tidak melihat menu/aksi finance sensitif. |
| Audit | Perubahan assignment permission finance dicatat. | Audit trail assignment tersedia. |
| Testing | Negative tests: Admin tanpa permission finance ditolak; Admin dengan permission individual tertentu hanya bisa aksi yang diberi. | Matrix test OI-07 lulus. |

### 2.8 Dampak OI-08 — Bukti Pembayaran Historis

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Database | Skema verifikasi pembayaran historis mendukung: tipe bukti (transfer/kuitansi/invoice/dokumen lain/manual_owner), referensi bukti, aktor verifikasi, waktu verifikasi, alasan, transaksi terkait, hasil verifikasi, catatan tanggal tidak pasti. | Field audit verifikasi tersedia; `paid_at` tetap nullable. |
| Backend | Verifikasi manual hanya oleh Owner (atau aktor yang secara eksplisit disetujui Owner via policy; default Owner). Jangan ubah transaksi belum terbukti menjadi terverifikasi. Jika tanggal aktual tidak pasti, status tetap belum terverifikasi dan tidak masuk FD-12. | API menolak verifikasi tanpa dasar/bukti yang tercatat; tanggal tidak pasti tidak mengisi `paid_at` asumtif. |
| Frontend | Form verifikasi mencatat tipe bukti/manual, referensi, alasan, hasil; menampilkan status belum terverifikasi. | UI tidak menyediakan opsi "isi tanggal otomatis/asumsi". |
| Migrasi/backfill | Prosedur backfill menerima bukti formal atau verifikasi manual Owner dengan audit lengkap. | Setiap verifikasi manual punya aktor, waktu, alasan, transaksi terkait, hasil. |
| Testing | Test bukti formal, verifikasi manual valid, penolakan asumsi tanggal, exclusion dari FD-12 saat tidak pasti. | Kasus OI-08 lulus. |

### 2.9 Dampak OI-09 — Transisi Tampilan BI Lama (Redirect Per Fitur)

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Frontend routing | Redirect dilakukan per fitur, hanya ke fitur BI baru yang sudah tersedia, tervalidasi, dan memiliki cakupan fungsi setara. | Tidak ada redirect ke fitur belum siap/tidak setara. |
| Legacy access | Fitur legacy tanpa pengganti tetap dapat diakses melalui mekanisme internal terbatas (permission/role/internal flag). | Akses legacy terbatas terdokumentasi dan diaudit bila perlu. |
| Backend | Tidak ada double-write; endpoint lama tetap sesuai kontrak selama transisi. | Regression V1/V2 lulus. |
| Operasional | Kriteria kesiapan pengganti didokumentasikan sebelum redirect aktif: paritas fungsi, validasi data, permission, UAT, audit trail. | Checklist readiness per fitur ada. |
| Testing | Test redirect hanya aktif saat fitur siap; test legacy access terbatas; test tidak ada double-write/perubahan makna laporan. | OI-09 test lulus. |

### 2.10 Dampak OI-10 — Akun Kas Dinamis

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Database | `cash_accounts` mendukung akun dinamis (bukan enum/hardcode 3 akun). Default seed: Tunai, Bank, E-wallet. Owner dapat menambah akun lain. | CRUD akun mendukung akun tambahan tanpa migration baru per akun. |
| Backend | FD-13/FD-15/Arus Kas agregasi per akun dinamis; transfer internal antar akun apa pun tetap netral (bukan pendapatan/beban, tidak ubah total kas bisnis). | Transfer antar dua akun tambahan mana pun netral terhadap total kas. |
| Frontend | UI Arus Kas, transfer, saldo awal, filter akun mendukung daftar akun dinamis. | Akun tambahan muncul di semua dropdown/filter/report terkait. |
| Validasi | Penambahan akun tidak mengubah prinsip OQ-02/FD-13/FD-15. | Test akun tambahan + transfer lulus. |
| Testing | Test 3 akun default + minimal 1 akun tambahan; transfer internal netral; saldo awal per akun dinamis. | OI-10 test lulus. |

### 2.11 Dampak OI-11 — Approval Workflow Tindakan Sensitif

| Area | Dampak | Acceptance criteria |
|---|---|---|
| Saldo awal | Pembuatan dan koreksi saldo awal hanya Owner. Setiap perubahan audit trail. Admin tidak boleh dapat kewenangan ini via permission umum finance. | Admin ditolak pada create/correct opening balance meski punya finance permission umum. |
| Adjustment | Admin berpermission khusus boleh membuat pengajuan adjustment; wajib approval Owner sebelum berdampak ke nilai transaksi/laporan/saldo. Catat pembuat, penyetuju, waktu, alasan, nilai sebelum/sesudah, status. Admin pembuat tidak boleh self-approve. | Pengajuan tanpa approval Owner tidak mengubah FD/ledger. |
| Owner adjustment | Owner tetap akses penuh. **OP-07A (FINAL, Opsi A):** adjustment dibuat langsung Owner dapat langsung berlaku setelah konfirmasi eksplisit dan pencatatan audit trail lengkap. | Sistem menampilkan before/after/delta; Owner konfirmasi eksplisit; adjustment langsung berlaku; audit trail lengkap tercatat. |
| Audit | Semua pembuatan/koreksi saldo awal dan lifecycle adjustment diaudit. | Audit trail lengkap. |
| Testing | Test Owner-only opening balance; Admin submit adjustment; Owner approve/reject; self-approve ditolak; unapproved adjustment tidak berdampak. | OI-11 test lulus. |

## 3. Gap Analysis Berdasarkan FD, OD, OOD, OQ

### 2.1 Gap per FD

| FD | Target v1.4.0 | Kondisi saat ini (terverifikasi) | Gap | Dampak |
|---|---|---|---|---|
| FD-01A Pendapatan Laundry | Accrual saat `selesai`, nilai final setelah diskon dialokasikan, koreksi periode koreksi | F-03 by order period; F-04/F-12 cash/applied by `COALESCE(verified_at,tanggal_pembayaran)`. `pesanan.total_harga/subtotal/diskon`, `detail_pesanan.alokasi_diskon/netto`, `completed_at/tanggal_selesai` ada. | Belum ada revenue recognition accrual; belum ada adjustment FD-17; perlu aturan kanonik sumber waktu selesai & alokasi diskon komponen. | Kritis - inti redesign. |
| FD-01B Pendapatan Pengantaran | 0 selama antar-jemput gratis; `biaya_aktual` bukan pendapatan; OOD-11 bersyarat | `antar_jemput.biaya_aktual` ada sebagai biaya operasional; tidak ada customer delivery fee. ExpenseService auto dari `biaya_aktual`. | Harus dijaga = 0; jangan buat field customer fee aktif. | Sedang - risiko salah klasifikasi. |
| FD-01 Total Pendapatan Usaha | FD-01A+FD-01B | Tidak ada. | Turunan FD-01A/B. | Kritis. |
| FD-02 Uang Masuk | Penerimaan aktual, kategori wajib OQ-04, exclude transfer | F-05 cash received dari pembayaran berhasil; tidak ada kategori modal/pinjaman/penerimaan lain/DP liability split. | Ledger penerimaan eksternal/kategori belum ada. | Tinggi. |
| FD-03 Refund Dibayar | Dibayar, `paid_at` | RefundService.setPaid; F-11/RPT-06 pakai paid_at. | Umumnya ada; perlu alignment definisi owner menu. | Rendah-Sedang. |
| FD-04 Refund Diakui | Refund dibayar terkait pendapatan diakui | F-12 mengecualikan refund cancelled-order dari recognized reduction (heuristik), bukan linkage accrual revenue. | Perlu keterkaitan ke pendapatan diakui. | Tinggi. |
| FD-05 Pendapatan Bersih | FD-01-FD-04 | F-12 mirip tapi basis cash/applied. | Recompute accrual. | Kritis. |
| FD-06 Beban Usaha | Beban periode terjadinya beban; bayar terpisah | Expense by `tanggal`, `status_pengeluaran=berlaku`; no `paid_at`/partial. | Tambah incurred date semantics, paid_at, partial payment, unpaid state. | Kritis. |
| FD-07 Laba/Rugi | FD-05-FD-06 | F-14/RPT-11 "Selisih Pendapatan dan Pengeluaran" cash/applied. | Redefine sebagai Laba Rugi sederhana accrual. | Kritis. |
| FD-08 Margin Laba | (FD-07/FD-05)*100, null jika FD-05<=0 | Tidak ada. | Turunan. | Sedang. |
| FD-09 Piutang | Sisa tagihan jasa selesai, aging sejak selesai, DP diperhitungkan | Reconciliation/KPI F-09 hitung `total_harga-total_applied` tanpa syarat selesai; RPT-02/03 period-applied lens. | Syarat selesai, posisi akhir periode, aging, DP allocation, adjustment. | Kritis. |
| FD-10 Kewajiban Refund | Disetujui belum dibayar | F-22 menghitung diajukan/disetujui not paid by period end. | Selaraskan scope ke OOD-01 (disetujui belum dibayar) atau dokumentasikan perbedaan; pastikan UI. | Sedang. |
| FD-11 Kas Masuk Eksternal | Penerimaan aktual per akun, kategori wajib, exclude transfer | Tidak ada cash ledger/account. F-05 proxy. | Model ledger, akun, kategori, sumber eksternal. | Kritis. |
| FD-12 Kas Keluar Eksternal | Pembayaran aktual `paid_at`, partial, exclude transfer | Refund paid ada; expense paid_at tidak ada. | Expense payment tracking & cash-out ledger. | Kritis. |
| FD-13 Saldo Akhir Kas per Akun | `Saldo Awal + Kas Masuk Eksternal - Kas Keluar Eksternal + Transfer Masuk - Transfer Keluar` | Tidak ada saldo awal/ledger/transfer. | Implementasi akun kas, opening balance, transfer dua sisi, carry-forward. | Kritis. |
| FD-14 Biaya Aktual Transaksi Batal | Bagian FD-06, cash out saat paid_at | F-21 ada sebagai subset expense; paid_at missing. | Align cash timing with FD-12. | Sedang. |
| FD-15 Transfer Antar Akun | Mutasi internal dua sisi, netral | Tidak ada. | Tabel/model/service/UI/API baru. | Kritis. |
| FD-16 Kewajiban Uang Muka Pelanggan | DP kewajiban sampai selesai/alokasi | DP ada sebagai jenis pembayaran, tapi tidak ada liability ledger. | Model advance/allocations, integrasi selesai/batal/refund. | Kritis. |
| FD-17 Adjustment Koreksi Pesanan | Delta periode koreksi, periode asal tetap, audit trail | BiAuditTrail generik ada; tidak ada order adjustment entity. | Model adjustment, posting periode koreksi, dampak piutang/pembayaran. | Kritis. |

### 2.2 Gap per OD/OOD/OQ

| Keputusan | Status implementasi saat ini | Gap utama |
|---|---|---|
| OD-01..OD-08 | Parsial | Navigasi/label/semantik KPI lama masih cash/applied; Owner dashboard belum 6-menu target. |
| OD-09 Accrual selesai | Belum | Revenue recognition masih cash/applied; perlu selesai timestamp authoritative, nilai final setelah diskon, adjustment. |
| OOD-01 Refund paid_at/kewajiban | Parsial | `paid_at` ada; F-22 scope mencakup diajukan+disetujui; FD-04 linkage accrual belum. |
| OOD-02 Beban bisnis valid | Parsial | Expense validity/void ada; paid_at/partial/unpaid cash separation belum. |
| OOD-03 Saldo awal per akun | Belum | Tidak ada tabel/input/audit saldo awal. |
| OOD-04 3 akun kas | Belum | Tidak ada master akun kas/ledger. |
| OOD-05 Kas masuk aktual + kategori wajib | Belum | Tidak ada kategori modal/pinjaman/penerimaan lain/DP liability; F-05 proxy. |
| OOD-06 Kas keluar paid_at | Belum | Pengeluaran belum punya paid_at/partial. |
| OOD-07 Piutang sejak selesai | Belum | Reconciliation tidak mensyaratkan selesai; aging belum. |
| OOD-08 Laporan Owner sederhana | Parsial | RPT-01..14 ada; paket 6 laporan Owner belum. |
| OOD-09 DP kewajiban | Belum | Tidak ada advance liability ledger. |
| OOD-10 Koreksi periodik audit | Parsial | BiAuditTrail ada; adjustment entity/period-correction belum. |
| OOD-11 Pendapatan pengantaran terpisah | Parsial (kebijakan OQ-01=0) | Harus dipastikan tidak ada pengakuan revenue dari `biaya_aktual`; FD-01B tetap 0. |
| OQ-01 Antar-jemput gratis | Sesuai kebijakan saat ini | Harus dijaga di semua report/KPI/UI; jangan tambah field biaya pelanggan. |
| OQ-02 Transfer antar-akun | Belum | Tidak ada model/UI/API transfer. |
| OQ-03 Koreksi selesai delta periode koreksi | Belum | Tidak ada adjustment model/posting. |
| OQ-04 Kategori penerimaan wajib | Belum | Tidak ada form/ledger kategori. |

## 4. Matriks Fitur: Sudah Tersedia / Perlu Diperbaiki / Perlu Dibuat Baru

| Area/Fitur | Status | Bukti | Catatan implementasi |
|---|---|---|---|
| Order completion timestamps V2 | Tersedia | `OrderService::complete()` | Verifikasi V1 parity & historical completeness. |
| Payment attempt lifecycle V2 | Tersedia | `PaymentAttemptService`, routes `api/v2/payments.php` | Reuse untuk FD-02/11 cash-in operasional. |
| Refund lifecycle + paid_at | Tersedia (perlu alignment) | `RefundService`, `refunds.paid_at` | Selaraskan FD-03/04/10 scope. |
| Expense CRUD/status/correct/void | Tersedia | `ExpenseService`, `ExpenseController`, `Pengeluaran` | Tambah paid_at/partial/incurred semantics. |
| BiAuditTrail generik | Tersedia | `bi_audit_trails`, `BiAuditTrail` | Reuse untuk adjustment/saldo awal/transfer. |
| Report center RPT-01..14 | Tersedia (perlu refactor) | `ReportDefinitionCatalog`, `ReportService`, `ReportDataset` | Pertahankan kompatibilitas internal; tambah Owner reports. |
| KPI F-01..F-22, R-01..R-04, dll | Tersedia (perlu refactor) | `KpiDefinitions`, `KpiSnapshot` | Jangan hapus internal; tambah FD-based Owner KPIs. |
| Dashboard Owner V2 scoped | Tersedia (perlu redesign) | `/api/v2/dashboard/owner`, `BiDashboardController`, `OwnerView.vue` | Ubah ke Dashboard Keuangan Owner 6-KPI. |
| Expense UI V2 | Tersedia | `/bi/v2/expenses`, `Expenses/Index.vue` | Extend paid/unpaid/partial/cash account. |
| Report UI generic workspace | Tersedia | `ReportsWorkspace.vue`, `ReportDetail.vue` | Reuse untuk Laporan Owner & drilldown. |
| Pendapatan Owner page | Perlu dibuat baru | Tidak ditemukan route/menu khusus | FD-01A/01B/01/04/05/02/16 view. |
| Laba Rugi Owner page | Perlu dibuat baru | RPT-11 "Selisih" saja | FD-05/06/07/08. |
| Arus Kas Owner page | Perlu dibuat baru | Tidak ada backend/frontend | FD-11/12/13/15 + saldo awal + akun kas. |
| Dashboard Keuangan menu/IA | Perlu diperbaiki/dibuat baru | Owner dashboard ada tapi bukan nama/struktur target | Rename/map + KPI FD. |
| Laporan 6 paket Owner | Perlu diperbaiki/dibuat baru | RPT-01..14 generik | Tambah paket Owner; keep RPT compat. |
| Cash account master | Perlu dibuat baru | Tidak ada tabel | Tunai/Rekening Bank/E-wallet. |
| Opening balance per akun | Perlu dibuat baru | Tidak ada tabel | Tanggal efektif, audit, carry-forward. |
| Cash ledger & transfers | Perlu dibuat baru | Tidak ada tabel | Dua sisi, exclude FD-11/12. |
| Expense paid_at/partial payment | Perlu dibuat baru | `pengeluaran` belum ada | Pisah beban vs bayar. |
| Customer advance liability | Perlu dibuat baru | Tidak ada tabel | DP kewajiban sampai selesai/batal. |
| Order adjustment/correction | Perlu dibuat baru | BiAuditTrail saja | Delta periode koreksi, audit trail wajib. |
| Payment reconciliation accrual-aware | Perlu diperbaiki | `syncReconciliation()` tanpa syarat selesai | Selaraskan FD-09. |
| V1/V2 finance semantic conflict | Perlu diperbaiki | V1 Dashboard/Pengeluaran/Payment/Order berbeda | Strategi kompatibilitas/deprecation. |
| TS-01..TS-40 automated mapping | Perlu dibuat baru | Spec ada, ID test tidak ada | Traceability matrix + tests. |
| Frontend automated BI tests | Perlu dibuat baru | Tidak ditemukan di `dashboard/src` | Minimal smoke/contract/component tests. |

## 5. Rancangan Kebutuhan Database dan Migrasi

> Rancangan saja. **Tidak ada migration dibuat/dijalankan.**

### 4.1 Tabel/master baru (diusulkan)

| Tabel usulan | Tujuan | Kolom kunci (usulan) | Relasi | Catatan |
|---|---|---|---|---|
| `cash_accounts` | Master akun kas OOD-04/OI-10 | `id`, `code`, `name`, `type` (default: tunai/bank/e-wallet; extensible), `is_default`, `is_active`, `allow_manual_create`/metadata, `created_by`, timestamps, soft/void audit | hasMany opening_balances, ledger_entries, transfers | **Default 3 akun:** Tunai, Bank, E-wallet. **OI-10:** Owner dapat menambah akun kas lain; desain DB/API/validasi/laporan harus dinamis, tidak hardcode 3 akun. Penambahan akun tidak mengubah prinsip transfer internal (FD-15/OQ-02). |
| `cash_opening_balances` | Saldo awal OOD-03/OI-02/OI-11 | `id`, `cash_account_id`, `effective_date`, `amount`, `reason/source`, `evidence_ref`, `created_by/approved_by`, `status`, audit, unique constraint per account+effective policy | belongsTo cash_account | Audit trail wajib; carry-forward policy jelas. **OI-11:** pembuatan/koreksi hanya Owner; Admin tidak boleh lewat permission umum finance. |
| `cash_ledger_entries` | Buku mutasi kas | `id`, `cash_account_id`, `entry_date`, `direction` (in/out), `amount`, `category`, `source_type/source_id`, `counterparty`, `transfer_id` nullable, `external_ref`, `created_by`, `void_at/by/reason`, metadata json | belongsTo account; morph/refs ke pembayaran/refund/pengeluaran/cash_receipt/transfer | Sumber kebenaran Arus Kas. Transfer lewat FD-15, bukan FD-11/12. |
| `cash_transfers` | Transfer antar akun OQ-02/FD-15 | `id`, `from_account_id`, `to_account_id`, `amount`, `transfer_date`, `reference`, `note`, `created_by`, `void_at/by/reason`, audit | belongsTo from/to account; hasTwo ledger entries | Wajib dua sisi, nominal sama, netral total kas. |
| `cash_receipts` | Penerimaan non-pembayaran-pelanggan OOD-05/OQ-04 | `id`, `cash_account_id`, `category` (modal_owner/pinjaman/penerimaan_lain/dp_external?), `amount`, `received_at`, `source`, `reference`, `note`, `created_by`, `void_at/by/reason` | belongsTo account; optional link ke customer/order | Kategori wajib; modal/pinjaman bukan revenue. |
| `customer_advances` / `advance_ledger` | Kewajiban DP OOD-09/FD-16 | `id`, `customer_id/order_id/payment_id`, `amount_received`, `amount_allocated`, `amount_refunded/settled`, `status`, `received_at`, `allocated_at`, audit | belongsTo customer/order/payment | Representasikan liability sampai selesai/batal. |
| `order_adjustments` | Koreksi OQ-03/FD-17/OI-05/OI-11 | `id`, `order_id`, `origin_period_start/end`, `correction_period_start/end`, `field/component`, `before_value`, `after_value`, `delta_value`, `reason`, `submitted_by`, `submitted_at`, `approved_by`, `approved_at`, `rejected_by/rejected_at`, `status` (diajukan/disetujui/ditolak/diterapkan), `is_pre_cutover`, `affected_receivable/payment metadata`, timestamps | belongsTo order; hasMany adjustment_lines | Periode asal tidak berubah; delta periode koreksi; audit trail wajib. **OI-11:** Admin berpermission khusus boleh mengajukan; wajib approval Owner sebelum berdampak; pembuat tidak boleh self-approve. **Keputusan terbuka:** apakah adjustment dibuat langsung Owner boleh langsung berlaku atau perlu persetujuan terpisah. |

### 4.2 Perubahan tabel existing (diusulkan)

| Tabel | Perubahan usulan | Alasan | Risiko |
|---|---|---|---|
| `pengeluaran` | tambah `incurred_at` (date/datetime), `paid_at` nullable, `payment_status` enum (belum_dibayar/sebagian/dibayar), `paid_amount` decimal, `remaining_amount` decimal atau kalkulasi, `cash_account_id` nullable, `payment_reference` | FD-06/FD-12/OOD-06 | Backfill tanggal bayar historis tidak boleh diasumsikan. |
| `pembayaran` | tambah link `cash_account_id`/kategori kas operasional (opsional, tergantung desain ledger) | FD-11, rekonsiliasi kas | Harus selaras dengan attempt lifecycle existing. |
| `refunds` | tambah `cash_account_id`/cash-out ref opsional | FD-12 | `paid_at` sudah ada; jangan duplikasi status. |
| `pesanan` | opsional `revenue_recognized_at`/snapshot; atau gunakan `riwayat_status_pesanan`+`completed_at` sebagai sumber authoritative | FD-01A/A-07 | Perubahan semantik historis sensitif. |
| `payment_reconciliations` | tambah field accrual-aware (piutang berbasis selesai, advance allocated, adjustment impact) atau buat view/service baru | FD-09 | Hindari merusak consumer existing. |

### 4.3 Indeks/constraint penting

- `cash_ledger_entries(cash_account_id, entry_date, void_at)`; unique/guard untuk source idempotency.
- `cash_transfers(from_account_id, to_account_id, transfer_date)`.
- `pengeluaran(payment_status, paid_at, void_at, deleted_at, status_pengeluaran)`.
- `order_adjustments(order_id, correction_period_start, created_at)`.
- Constraint dua sisi transfer: ledger out/in pair harus balance dan referensi sama.

## 6. Rancangan Urutan Pengerjaan Backend

| Tahap | Lingkup | Deliverable | Kompleksitas | Ketergantungan |
|---|---|---|---|---|
| B1. Fondasi cash & expense payment | Tabel cash accounts/opening/ledger/transfer/receipts; pengeluaran `incurred_at/paid_at/payment_status/paid_amount`; service dasar | Model/migration draft, service, audit | Tinggi | Keputusan desain skema; OOD-03/04/05/06/OQ-02/04 |
| B2. Accrual revenue engine | Service FD-01A/01B/01/04/05 berbasis selesai, diskon dialokasikan, refund diakui terkait pendapatan | Query/service teruji, definisi authoritative timestamp | Tinggi | A-07/R-01, data historis selesai, B1 tidak wajib penuh tapi selaras |
| B3. Advance liability & receivable accrual-aware | FD-16/FD-09, alokasi DP saat selesai/batal, reconciliation accrual-aware | Advance ledger, receivable calculator, aging | Tinggi | B2, data pembayaran/DP historis |
| B4. Order adjustment | FD-17/OQ-03 model delta periode koreksi, audit trail, dampak piutang/pembayaran | Adjustment service/API internal, audit events | Tinggi | B2/B3 |
| B5. Arus Kas service | FD-11/12/13/15 aggregator per akun, opening balance carry-forward, kategori wajib | Cash-flow query/service | Tinggi | B1 |
| B6. Laba Rugi & Owner KPI/report package | FD-05/06/07/08, Owner dashboard payload, 6 laporan Owner, kompatibilitas RPT lama | Endpoint baru/versi, report definitions | Sedang-Tinggi | B1-B5 |
| B7. Compatibility & deprecation layer | Mapping KPI/report lama ke FD baru, guard semantik V1/V2, warning labels | Adapter, dokumentasi API, regression tests | Sedang | B6 |

## 7. Rancangan Urutan Pengerjaan Frontend

| Tahap | Lingkup | Deliverable | Kompleksitas | Ketergantungan |
|---|---|---|---|---|
| F1. IA & navigasi Owner BI | Tetapkan 6 menu Owner: Dashboard Keuangan, Pendapatan, Pengeluaran, Laba Rugi, Arus Kas, Laporan; permission mapping | Route/sidebar/menu spec, guard update plan | Sedang | Keputusan Owner IA; backend endpoint plan |
| F2. Dashboard Keuangan | 6 KPI utama FD, tren, perhatian, drilldown | Page + API integration | Sedang | B6 |
| F3. Arus Kas | Saldo awal/akhir, kas masuk/keluar, transfer, akun kas, mutasi | Page + forms read-only/mutasi sesuai izin | Tinggi | B1/B5 |
| F4. Pendapatan | FD-01A/01B/01/04/05/02, DP kewajiban, drilldown | Page + tables/charts | Tinggi | B2/B3/B6 |
| F5. Pengeluaran | Extend existing Expenses: incurred vs paid, paid_at, partial, akun kas, status bayar | Update page/components | Sedang-Tinggi | B1 |
| F6. Laba Rugi | Tabel sederhana FD, margin, tren | Page + report integration | Sedang | B2/B6 |
| F7. Laporan Owner | 6 kartu laporan, preview/export, definisi singkat, periode | Update ReportsWorkspace/routes | Sedang | B6, export service |
| F8. V1/V2 consolidation UI | Label/redirect/deprecation untuk Reports/Laundry dashboard lama | Migration UI plan | Sedang | F1-F7, keputusan Owner |

## 8. Rancangan Integrasi API

| Endpoint/Area | Status saat ini | Arah implementasi |
|---|---|---|
| `GET /api/v2/kpi`, `/kpi/{code}` | Ada | Pertahankan kompatibilitas; tambah FD-based codes/namespaces atau versioned response; jangan ubah makna diam-diam. |
| `GET /api/v2/dashboard/owner` | Ada | Evolusi ke Dashboard Keuangan payload (FD-01A/01B/04/05/06/07/08/09/10/11/12/13) atau endpoint baru. |
| `GET /api/v2/reports`, `/{report}` | Ada RPT-01..14 | Tambah report definitions Owner (Ringkasan, Pendapatan, Pengeluaran, Laba Rugi, Arus Kas, Piutang). Pertahankan RPT IDs. |
| `/api/v2/expenses*` | Ada | Extend payload untuk incurred_at/paid_at/payment_status/paid_amount/cash_account; tambah pembayaran expense partial. |
| `/api/v2/payments*`, `/refunds*` | Ada | Reuse; tambah kategori kas operasional/ledger linkage. |
| Cash accounts/opening balances/ledger/transfers/receipts | Belum ada | Endpoint baru di bawah namespace finance/bi, permission terpisah dan audit trail. |
| Order adjustments | Belum ada | Endpoint baru Owner/Admin terbatas, audit wajib, period-correction posting. |
| V1 `/api/v1/dashboard`, `/expenses`, `/payments`, `/orders` | Ada | Jangan ubah kontrak tanpa migrasi; pertimbangkan adapter/deprecation. |

## 9. Strategi Penanganan Data Historis

### 9.1 Prinsip umum

- Tidak ada asumsi data historis. Data yang tidak dapat diverifikasi ditandai **belum terverifikasi**.
- OI-01 dan OI-02 adalah keputusan Owner final untuk pengeluaran historis dan saldo awal.
- Backfill/verifikasi dilakukan berdasarkan bukti, dengan audit trail.

### 9.2 Matriks data historis

| Item | Strategi | Risiko | Validasi sebelum pakai |
|---|---|---|---|
| Pesanan selesai historis | Gunakan `riwayat_status_pesanan.tanggal_perubahan` sebagai kandidat authoritative; fallback `completed_at`, lalu `tanggal_selesai`. **Belum terverifikasi** kelengkapan historis semua jalur V1. | Periode accrual bergeser. | Query audit: pesanan selesai tanpa riwayat/timestamp; sampling per bulan. |
| Nilai final laundry/diskon | Gunakan `total_harga/subtotal/diskon/alokasi_diskon/netto` existing; validasi konsistensi. | Diskon ganda/terlewat pada data lama. | Rekonsiliasi sample order: subtotal-diskon=total; detail netto sum. |
| Pembayaran/DP historis | Klasifikasikan dari `pembayaran` existing; DP sebelum selesai menjadi kandidat FD-16. | Data lama tidak punya konteks liability penuh. | Cek pembayaran berhasil pada order belum selesai/batal. |
| Refund historis | `paid_at` sudah ada di V2 refunds; verifikasi completeness. | Refund lama tanpa paid_at/metadata. | Hitung refund dibayarkan tanpa paid_at. |
| Pengeluaran historis | `tanggal` beban tetap digunakan jika valid. `paid_at` **tidak boleh diisi asumsi**. Tanpa bukti tanggal pembayaran: tandai `belum terverifikasi` untuk kas keluar aktual. | Arus Kas historis salah jika paid_at diasumsikan. | Lihat prosedur §9.3. |
| Saldo awal akun kas | Tidak boleh diasumsikan. Input manual Owner, saldo aktual terverifikasi, tanggal efektif, audit trail. | Saldo akhir salah. | Lihat prosedur §9.4. |
| Transfer/modal/pinjaman historis | Tidak ada ledger. Jangan rekonstruksi otomatis. | Overclaim kas. | Input manual terkontrol/audit setelah keputusan Owner dan bukti. |
| `biaya_aktual` antar-jemput | Tetap biaya operasional; tidak direkonstruksi sebagai FD-01B. | Melanggar OQ-01. | Rule hardcoded di ETL/report/test guard. |

### 9.3 Prosedur Verifikasi dan Backfill Pengeluaran Historis (OI-01, OI-08)

| Langkah | Tindakan | Bukti wajib | Output |
|---|---|---|---|
| 1. Inventarisasi | Identifikasi pengeluaran historis, status `berlaku`, tanggal beban, sumber, nominal. | Query export read-only (saat implementasi). | Daftar kandidat backfill. |
| 2. Klasifikasi bukti | Pisahkan: (A) bukti formal lengkap, (B) bukti formal parsial, (C) tanpa dokumen formal tapi dapat diverifikasi manual oleh Owner, (D) tidak dapat diverifikasi. | Bukti transfer, kuitansi, invoice, dokumen lain yang dapat diverifikasi. | Status verifikasi. |
| 3. Verifikasi formal | Verifikator berwenang memverifikasi bukti formal. `paid_at` hanya diisi dari bukti. Pembayaran sebagian hanya jika bukti nominal/tanggal tersedia. | Referensi bukti, aktor, waktu, hasil verifikasi. | `paid_at`/`paid_amount` terverifikasi atau tetap belum terverifikasi. |
| 4. Verifikasi manual Owner (OI-08) | Jika tidak ada dokumen formal, **Owner dapat melakukan verifikasi manual**. Wajib catat: aktor, waktu verifikasi, alasan, transaksi terkait, hasil verifikasi. | Audit trail verifikasi manual. | Terverifikasi manual atau tetap belum terverifikasi. |
| 5. Aturan tanggal pembayaran | Tanggal pembayaran **tidak boleh diasumsikan/direkayasa**. Jika tanggal aktual tidak dapat dipastikan, pertahankan status **belum terverifikasi** dan **jangan klaim sebagai arus kas aktual**. | - | Tidak ada `paid_at` asumtif. |
| 6. Pencatatan | Simpan status verifikasi, tipe bukti/manual, aktor, waktu, before/after, referensi bukti/alasan. | Audit trail. | Jejak audit. |
| 7. Perlakuan laporan | Tanggal beban valid tetap dipakai FD-06. Baris belum terverifikasi **tidak** masuk FD-12/Kas Keluar Aktual; tampilkan label "Pembayaran belum terverifikasi". | - | Laporan tidak mengklaim kas keluar aktual palsu. |
| 8. Review berkala | Backfill bertahap; rekap jumlah/nilai belum terverifikasi. | Laporan internal. | Daftar sisa verifikasi. |

**Acceptance criteria OI-01/OI-08:** Tidak ada `paid_at` historis terisi tanpa bukti/dasar terverifikasi; verifikasi manual Owner memiliki aktor, waktu, alasan, transaksi terkait, hasil; tanggal tidak pasti tetap belum terverifikasi; FD-06 tetap memakai tanggal beban valid; FD-12/FD-13 mengecualikan belum terverifikasi.

### 9.4 Prosedur Verifikasi Saldo Awal Kas (OI-02, OI-10, OI-11)

| Langkah | Tindakan | Bukti wajib | Output |
|---|---|---|---|
| 1. Tentukan akun | Default 3 akun: Tunai, Bank, E-wallet. Owner dapat menambah akun kas lain jika diperlukan (OI-10); desain harus dinamis. | Keputusan/aksi Owner. | Master akun kas. |
| 2. Tentukan tanggal efektif | Owner menetapkan tanggal efektif saldo awal per akun. | Tanggal efektif. | Opening balance period anchor. |
| 3. Input manual Owner | **Hanya Owner** dapat membuat saldo awal (OI-11). Saldo aktual terverifikasi. **Jangan asumsi nominal/tanggal.** | Bukti saldo (mutasi bank, cash count, statement e-wallet/dokumen verifiable). | Opening balance terverifikasi. |
| 4. Koreksi | **Hanya Owner** dapat mengoreksi saldo awal (OI-11). Setiap perubahan wajib audit trail. Admin tidak boleh mendapat kewenangan ini via permission umum finance. | Alasan, before/after, aktor, waktu, bukti. | Riwayat perubahan. |
| 5. Gate laporan | FD-13/Arus Kas tidak mengklaim saldo akhir aktual sampai saldo awal akun relevan terverifikasi. | - | Warning/gate UI/API. |

**Acceptance criteria OI-02/OI-10/OI-11:** Saldo awal per akun dinamis punya nominal, tanggal efektif, bukti/sumber, aktor, audit trail; hanya Owner create/correct; tidak ada seed/assumed default; FD-13 gate saat belum terverifikasi; akun tambahan didukung penuh.

## 10. Strategi Transisi V1/V2 dan Pencegahan Duplikasi (OI-03)

### 10.1 Prinsip transisi

- **Bertahap:** backend/frontend BI baru dapat dikembangkan dan diuji paralel tanpa mematikan sistem lama.
- **Sistem lama tetap aktif:** V1/flow existing tetap dipertahankan selama pengembangan dan validasi BI baru. Jangan menghapus fitur legacy sebelum validasi dan cutover yang sesuai.
- **Redirect per fitur (OI-09):** redirect ke fitur BI baru hanya ketika fitur pengganti sudah tersedia, tervalidasi, dan memiliki cakupan fungsi setara. Jangan redirect ke fitur baru yang belum siap/belum setara.
- **Legacy access Owner-only (OP-05, FINAL):** fitur legacy yang belum memiliki pengganti hanya dapat diakses Owner. Admin, Karyawan, dan Kurir tidak dapat mengakses fitur tersebut. Proteksi mencakup navigasi, URL langsung, dan endpoint API/backend.
- **Navigasi Owner dialihkan setelah validasi:** bukan saat kode selesai dibuat.
- **Tidak ada pencatatan ganda/perubahan makna laporan:** satu transaksi operasional tidak boleh dicatat dua kali di dua sistem; definisi laporan tidak boleh berubah tersembunyi selama transisi.

### 10.2 Rencana transisi

| Fase | Kondisi | Aksi | Risiko dicegah |
|---|---|---|---|
| T1. Paralel tersembunyi/internal | BI baru dikembangkan | BI baru dapat diakses role/permission terbatas atau environment internal; V1 tetap default Owner. | Owner melihat angka belum tervalidasi. |
| T2. UAT/validasi | 6 menu siap teknis | Owner/Admin uji dengan data nyata/read-only validasi; bandingkan selisih definisi; catat mismatch bug vs beda definisi. | Go-live prematur. |
| T3. Soft launch | Gate lulus per fitur/menu | Redirect per fitur ke BI baru hanya untuk fitur yang lulus kriteria kesiapan pengganti. Fitur legacy tanpa pengganti tetap akses Owner-only (OP-05), bukan akses internal umum. | Redirect prematur, kehilangan fungsi, akses tidak sah. |
| T4. Go-live Owner | Semua G1-G10 lulus | 6 menu Owner BI baru menjadi navigasi utama; V1 tidak menjadi sumber keputusan utama. | Double source of truth. |
| T5. Pensiun bertahap | Setelah stabil | Rencana deprecation V1 endpoint/UI; jangan hapus data/audit. | Kehilangan jejak historis. |

### 10.3 Pencegahan duplikasi dan konflik semantik

| Risiko | Kontrol |
|---|---|
| Pencatatan ganda transaksi | BI baru membaca dari sumber transaksi operasional existing; modul baru (cash ledger/adjustment/opening) hanya untuk domain yang belum ada. Tidak ada double-write ke V1 dan V2 untuk transaksi yang sama. |
| Definisi berbeda (F-12 cash/applied vs FD-05 accrual) | Label eksplisit; endpoint/field name tidak ambigu; dokumentasi mapping; UI tooltip definisi. |
| Expense V1 hard-delete vs V2 void | Selama paralel, jalur BI baru hanya memakai status/void semantics V2; hard-delete V1 dibatasi/dimonitor. |
| Laporan lama vs baru | RPT-01..14 tetap untuk kompatibilitas internal; paket 6 laporan Owner diberi identitas terpisah. |
| Navigasi ganda | Feature flag/permission/label "Legacy" saat transisi; Owner diarahkan ke menu baru setelah T4. |
| Akses legacy tidak sah | OP-05: guard navigasi, route/frontend guard, middleware API/backend, dan test URL langsung; Admin/Karyawan/Kurir ditolak. |

### 10.4 Kriteria Kesiapan Pengganti Sebelum Redirect (OI-09)

Redirect fitur legacy -> BI baru hanya aktif jika semua kriteria ini lulus:

| Kriteria | Penjelasan |
|---|---|
| Ketersediaan fitur | Fitur BI baru tersedia dan dapat diakses sesuai permission. |
| Cakupan fungsi setara | Fungsi penting fitur legacy tercakup atau ada alternatif yang disetujui Owner. |
| Validasi data/FD | Angka sesuai FD/TS terkait; selisih definisi terdokumentasi. |
| Permission & audit | OI-06/OI-07/OI-11/OP-03/OP-07A diterapkan; audit trail aktif. |
| UAT | Owner melakukan UAT pada skenario relevan; bukti validasi terdokumentasi. |
| No double-write/data loss/meaning change | Tidak ada pencatatan ganda, kehilangan data, atau perubahan makna laporan. |
| Rollback plan | Cara menonaktifkan redirect tanpa kehilangan data. |

### 10.5 Kontrol Akses Legacy BI (OP-05 — FINAL)

| Kontrol | Aturan |
|---|---|
| Cakupan | Fitur legacy yang belum memiliki pengganti hanya dapat diakses Owner. |
| Role ditolak | Admin, Karyawan, Kurir tidak dapat mengakses. |
| Proteksi navigasi | Menu/link legacy tidak tampil untuk non-Owner. |
| Proteksi URL langsung | Route/frontend guard menolak non-Owner yang membuka URL legacy langsung. |
| Proteksi API/backend | Endpoint API/backend legacy BI menolak non-Owner (403/authorization failure). |
| Redirect | Fitur legacy yang sudah digantikan hanya diarahkan ke fitur baru setelah fitur baru tersedia, tervalidasi, dan memiliki cakupan fungsi setara. |
| Lifecycle | Jangan menghapus fitur legacy sebelum validasi dan cutover yang sesuai. |
| Integritas | Tidak ada double-write atau perubahan makna laporan selama transisi. |

**Acceptance criteria OI-03/OI-09/OP-05:** Tidak ada double-write/perubahan makna laporan; V1 tetap berjalan selama validasi; redirect per fitur hanya setelah kriteria kesiapan lulus; legacy belum tergantikan Owner-only; Admin/Karyawan/Kurir ditolak via navigasi, URL langsung, dan endpoint API/backend.

## 11. Strategi Testing dan Validasi

### 11.1 Pemetaan TS-01–TS-40

| TS | Domain | Status test saat ini (audit) | Aksi |
|---|---|---|---|
| TS-01..TS-24 | Accrual/cash/piutang/refund/void/koreksi/aging dasar | **Tidak ada mapping ID eksplisit**. Ada coverage parsial di KpiReportTest, ReportCoverageTest, RefundTest, PaymentIntegrityTest, BiOwnerRemediationTest, V1RegressionTest. | Buat test case bernama/metadata TS-xx; tambah missing assertions FD. |
| TS-25 | Modal Owner kas masuk non-operasional | Belum ada. | Tambah setelah B1/B5; assert kategori OQ-04 dan bukan revenue. |
| TS-26 | Pinjaman diterima | Belum ada. | Tambah setelah B1/B5. |
| TS-27 | Transfer antar-akun | Belum ada. | Tambah FD-13/FD-15; assert netral total kas. |
| TS-28 | DP belum selesai lalu selesai | Belum ada end-to-end liability accrual. | Tambah setelah B3. |
| TS-29 | DP batal refund dibayar | Parsial. | Extend dengan FD-16. |
| TS-30 | Pendapatan pengantaran terpisah | Belum ada sebagai FD; OQ-01 saat ini 0. | Test FD-01B=0 dan guard no customer fee. |
| TS-31 | Biaya kurir dibayar | Parsial logistics expense; paid_at belum. | Tambah setelah expense payment. |
| TS-32 | Beban belum dibayar lalu bayar sebagian | Belum ada. | Kritis setelah B1; assert FD-06 vs FD-12, no duplication. |
| TS-33 | Aging piutang | Belum ada. | Tambah setelah B3. |
| TS-34 | Antar-jemput gratis + biaya aktual kurir | Parsial via logistics expense. | Tambah guard FD-01B=0, FD-06 expense. |
| TS-35 | Pendapatan pengantaran nol tanpa tagihan | Belum ada. | Tambah guard test. |
| TS-36 | Koreksi positif periode koreksi | Belum ada. | Tambah setelah B4; boundary cutover OI-05. |
| TS-37 | Koreksi negatif periode koreksi | Belum ada. | Tambah setelah B4. |
| TS-38 | Koreksi mengubah piutang | Belum ada. | Tambah setelah B4/B3. |
| TS-39 | Koreksi setelah pembayaran diterima | Belum ada. | Tambah setelah B4. |
| TS-40 | Kategori Kas Masuk wajib | Belum ada. | Tambah setelah B1/B5/F3. |

### 11.1b Pemetaan Test Tambahan OI-07–OI-11 / OP-03/05/07A (suplemen TS-01–TS-40)

> TS-01–TS-40 tetap acuan spesifikasi v1.4.0. Tabel ini menambah cakupan uji keputusan implementasi.

| ID Uji | Ref | Fokus | Kriteria lulus |
|---|---|---|---|
| TOI-07-01 | OI-07/OP-03 | Admin default-deny finance | Admin tanpa permission finance ditolak pada fitur finance; penolakan mencakup navigasi/menu, URL langsung, dan API/backend sesuai konteks. |
| TOI-07-02 | OI-07/OP-03 | Karyawan/Kurir ditolak | Karyawan dan Kurir ditolak pada fitur pengelolaan/akses keuangan BI; penolakan mencakup navigasi/menu, URL langsung, dan API/backend sesuai konteks. |
| TOI-07-03 | OI-07/OP-03 | Permission granular per tindakan | Admin dengan permission X hanya bisa aksi X; aksi lain ditolak. |
| TOI-07-04 | OI-07/OP-03 | Tidak ada akses implisit by role Admin | Role Admin saja tanpa permission finance tidak memberi akses. |
| TOI-07-05 | OI-07/OP-03 | Owner tetap punya akses | Owner tetap dapat mengakses fitur BI sesuai haknya, termasuk 6 menu Owner BI dan aksi sensitif yang ditetapkan Owner-only. |
| TOI-08-01 | OI-08 | Bukti formal historis | Transfer/kuitansi/invoice/dokumen verifiable dapat memverifikasi paid_at dengan audit trail. |
| TOI-08-02 | OI-08 | Verifikasi manual Owner | Tanpa dokumen formal, Owner dapat verifikasi manual; wajib aktor, waktu, alasan, transaksi terkait, hasil. |
| TOI-08-03 | OI-08 | Tanggal tidak pasti | Jika tanggal aktual tidak pasti, status tetap belum terverifikasi; `paid_at` tidak diisi; tidak masuk FD-12. |
| TOI-09-01 | OI-09 | Redirect per fitur siap | Redirect aktif hanya untuk fitur dengan readiness criteria lulus. |
| TOI-09-02 | OI-09 | Fitur belum setara | Tidak ada redirect ke fitur belum siap/belum cakupan fungsi setara. |
| TOI-09-03 | OI-09/OP-05 | Legacy Owner-only | Fitur legacy tanpa pengganti hanya dapat diakses Owner. |
| TOI-09-04 | OI-09 | No double-write/data loss/meaning change | Selama transisi tidak ada double-write, kehilangan data, atau perubahan makna laporan. |
| TOI-09-05 | OP-05 | Legacy ditolak via navigasi | Admin tidak melihat/tidak bisa akses legacy lewat navigasi. |
| TOI-09-06 | OP-05 | Legacy ditolak via URL langsung | Admin/Karyawan/Kurir membuka URL legacy langsung -> ditolak. |
| TOI-09-07 | OP-05 | Legacy ditolak via endpoint API/backend | Admin/Karyawan/Kurir memanggil endpoint API/backend legacy -> 403/authorization failure. |
| TOI-10-01 | OI-10 | Akun default + tambahan | Tunai, Bank, E-wallet tersedia; Owner dapat menambah akun lain; akun muncul di API/UI/laporan/filter. |
| TOI-10-02 | OI-10 | Transfer akun dinamis netral | Transfer antar akun apa pun (termasuk akun tambahan) bukan pendapatan/beban dan tidak mengubah total kas bisnis. |
| TOI-11-01 | OI-11/OP-03 | Opening balance Owner-only | Create/correct saldo awal hanya Owner; Admin ditolak meski punya permission finance lain. |
| TOI-11-02 | OI-11/OP-07A | Adjustment submit Admin | Admin dengan `bi.finance.adjustment.submit` dapat mengajukan; status menunggu persetujuan; belum berdampak ke transaksi/laporan/saldo. |
| TOI-11-03 | OI-11/OP-07A | Approval/rejection Owner | Owner menyetujui -> adjustment berlaku; Owner menolak -> nilai tidak berubah dan penolakan tercatat. |
| TOI-11-04 | OI-11/OP-07A | Self-approve ditolak | Admin pembuat tidak boleh menyetujui pengajuannya sendiri. |
| TOI-11-05 | OP-07A | Owner direct adjustment berlaku | Owner pilih transaksi, isi koreksi/alasan, lihat before/after/delta, konfirmasi eksplisit -> langsung berlaku + audit trail lengkap. |
| TOI-11-06 | OP-07A/OQ-03/OOD-10/FD-17 | Konsistensi periode koreksi | Adjustment dicatat pada periode koreksi; periode sumber tidak berubah; delta sesuai FD-17. |

### 11.2 Regression tests Core yang diperlukan

- V1 regression: `/api/v1/dashboard`, `/v1/payments`, `/v1/expenses`, `/v1/orders` kontrak existing.
- V2 regression: KPI/report RPT-01..14, payments/refunds/expenses, exports, permission matrix.
- Data integrity: void/soft-delete, idempotency, duplicate expense, reconciliation.
- BI semantic regression: FD-01A accrual, FD-06/12 separation, FD-13 transfer neutrality, FD-16 DP liability, FD-17 period correction.
- Permission regression (OI-06/OI-07): Owner full; Admin default-deny finance, hanya permission individual eksplisit; Karyawan/Kurir ditolak; tidak ada akses implisit by Admin role.
- Cutover regression (OI-05): pre-cutover adjustment ditolak jalur normal; post-cutover sesuai OQ-03.
- Historical verification regression (OI-01/OI-02/OI-08): expense unpaid/unverified tidak masuk FD-12; verifikasi manual Owner memiliki audit fields; tanggal tidak pasti tidak diasumsikan.
- Approval workflow regression (OI-11): opening balance create/correct Owner-only; Admin submit adjustment but cannot self-approve; unapproved adjustment tidak berdampak; Owner direct adjustment ditandai open decision.
- Cash account dynamic regression (OI-10): 3 akun default + akun tambahan; transfer antar akun apa pun netral total kas.
- Legacy redirect regression (OI-09): redirect hanya fitur siap/setara; legacy tanpa pengganti akses internal terbatas; no double-write/data loss/semantic change.
- Frontend: route guards, permission visibility, report/dashboard contract smoke tests (saat test harness frontend disiapkan).

### 11.3 Go-Live Gate Enam Menu Owner (OI-04)

> **Go-live hanya dapat dinyatakan setelah semua gate berikut lulus.** Backend/frontend boleh dikerjakan bertahap, tetapi rilis tidak boleh parsial.

| Gate | Kriteria lulus | Bukti |
|---|---|---|
| G1. Spesifikasi & keputusan | BI v1.4.0 dan OI-01–OI-11 tercermin dalam implementasi; tidak ada deviasi tanpa persetujuan Owner. | Review dokumen + change log. |
| G2. Data & migrasi | Migrasi diterapkan; saldo awal akun terverifikasi (OI-02/OI-11, Owner-only); pengeluaran historis diklasifikasi terverifikasi/belum terverifikasi (OI-01/OI-08); tidak ada asumsi paid_at/saldo. | Checklist verifikasi data. |
| G3. 6 menu Owner tersedia | Dashboard Keuangan, Pendapatan, Pengeluaran, Laba Rugi, Arus Kas, Laporan tersedia, terintegrasi, permission benar. | UAT menu checklist. |
| G4. Akurasi FD | FD-01A–FD-17 lulus test/validasi sampel; TS prioritas kritis lulus (minimal TS-01-08,21-22,25-29,32-40,36-39 boundary). | Test report + reconciliation. |
| G5. Audit trail & approval | Saldo awal, transfer, adjustment, backfill verifikasi, pembayaran pengeluaran, refund, export sensitif memiliki audit trail. Adjustment mengikuti workflow OP-07A: Owner direct apply setelah konfirmasi eksplisit; Admin submit butuh approval Owner; self-approve ditolak. | Audit log sample. |
| G6. Permission & keamanan | Matrix OP-03/OI-06/OI-07 diterapkan; Admin default-deny finance; permission granular per tindakan; Karyawan/Kurir tidak punya akses pengelolaan keuangan; legacy BI Owner-only (OP-05); negative tests lulus. | Permission test report. |
| G7. V1/V2 transisi & legacy | V1 tetap berjalan; redirect per fitur hanya setelah kriteria kesiapan OI-09; legacy belum tergantikan Owner-only dan terlindungi di navigasi/URL/API; tidak ada double-write/data loss/perubahan makna laporan. | Regression + UAT. |
| G8. Performa & ekspor | Laporan/ekspor sama dengan layar; performa dapat diterima pada data sampel/produksi-like. | Perf test/export check. |
| G9. Akun kas dinamis | 3 akun default + akun tambahan didukung; transfer internal netral (OI-10). | Test akun tambahan. |
| G10. Owner sign-off | Owner meninjau UAT evidence dan menyatakan siap go-live. | Sign-off tertulis. |

## 12. Rancangan Prosedur Cutover Adjustment (OI-05)

### 12.1 Kebijakan

- **Tanggal cutover BI** ditetapkan oleh Owner. **Agent tidak menetapkan tanggal asumtif.**
- FD-17 berlaku **sejak tanggal cutover BI** untuk adjustment normal.
- Koreksi transaksi historis **sebelum cutover** tidak diproses sebagai adjustment normal FD-17; harus melalui **prosedur khusus yang diaudit**.
- Periode sumber tidak boleh diubah tanpa mengikuti OOD-10/OQ-03.

### 12.2 Prosedur adjustment normal (>= cutover)

| Langkah | Tindakan |
|---|---|
| 1 | User berwenang mengajukan adjustment dengan referensi order/transaksi, nilai lama, nilai baru, delta, alasan. |
| 2 | Sistem memvalidasi tanggal cutover, permission, dan dampak (pendapatan/piutang/pembayaran). |
| 3 | Sistem mencatat adjustment di periode koreksi; periode asal tetap. |
| 4 | Audit trail menyimpan before/after/delta/alasan/aktor/waktu/referensi. |
| 5 | Laporan periode koreksi menampilkan adjustment; periode asal tidak berubah. |

### 12.3 Prosedur khusus koreksi pre-cutover

| Langkah | Tindakan | Kontrol |
|---|---|---|
| 1. Identifikasi | Temukan transaksi historis sebelum cutover yang perlu koreksi. | Bukti dan alasan wajib. |
| 2. Klasifikasi | Tentukan apakah koreksi menyentuh periode sumber, saldo, pendapatan, piutang, atau kas. | Patuhi OOD-10/OQ-03. |
| 3. Persetujuan Owner | Owner meninjau dan menyetujui prosedur koreksi. | Persetujuan tercatat. |
| 4. Eksekusi teraudit | Jalankan prosedur khusus (bukan adjustment normal). Jika memengaruhi periode sumber, gunakan mekanisme koreksi/restatement yang disetujui dan diaudit; jangan sunyi ubah periode asal. | Audit trail lengkap. |
| 5. Validasi dampak | Hitung ulang laporan terdampak; bandingkan before/after. | Evidence reconciliation. |
| 6. Komunikasi | Catat dalam release/change log keuangan. | Jejak keputusan. |

### 12.4 Approval Workflow Tindakan Sensitif (OI-11, OP-07A)

#### A. Adjustment dibuat langsung oleh Owner (OP-07A — FINAL, Opsi A)

1. Owner memilih transaksi yang akan dikoreksi.
2. Owner mengisi nilai koreksi dan alasan.
3. Sistem menampilkan nilai sebelum, nilai sesudah, dan delta.
4. Owner memberikan **konfirmasi eksplisit**.
5. Penyesuaian langsung berlaku.
6. Sistem mencatat audit trail lengkap.

#### B. Adjustment diajukan Admin

1. Admin yang memiliki `bi.finance.adjustment.submit` membuat pengajuan.
2. Status pengajuan menjadi **menunggu persetujuan**.
3. Pengajuan **belum mengubah** nilai transaksi, laporan, atau saldo.
4. Owner memeriksa pengajuan.
5. Owner menyetujui atau menolak.
6. Jika disetujui, penyesuaian berlaku.
7. Jika ditolak, nilai transaksi tidak berubah dan penolakan tercatat.

#### C. Kontrol wajib

| Tindakan | Pembuat/Pelaku | Approval | Batasan | Audit wajib |
|---|---|---|---|---|
| Pembuatan saldo awal | Owner saja | Owner-only | Admin tidak boleh dapat kewenangan via permission umum finance | aktor, waktu, akun, nominal, tanggal efektif, bukti, before/after |
| Koreksi saldo awal | Owner saja | Owner-only | Sama seperti pembuatan | aktor, waktu, alasan, before/after, bukti |
| Adjustment langsung Owner | Owner | Konfirmasi eksplisit Owner; langsung berlaku (OP-07A) | Tetap ikuti OQ-03/OOD-10/FD-17 | ID transaksi terkait, nilai sebelum, nilai sesudah, delta, alasan, pembuat/aktor, waktu berlaku, konteks periode koreksi |
| Pengajuan adjustment Admin | Admin dengan `bi.finance.adjustment.submit` | Wajib approval Owner sebelum berdampak | Admin pembuat tidak boleh self-approve | pembuat, waktu pengajuan, alasan, nilai sebelum/sesudah, delta, status |
| Persetujuan/penolakan adjustment | Owner | Owner memutuskan | Keputusan tercatat | penyetuju/penolak, waktu persetujuan/penolakan, alasan/status, referensi pengajuan |

**Aturan konsistensi:** OQ-03 (koreksi delta), OOD-10 (dicatat pada periode koreksi, bukan ubah periode sumber), FD-17 (perhitungan adjustment). Tidak ada adjustment normal pre-cutover (OI-05).

**Acceptance criteria OI-05/OI-11/OP-07A:** Adjustment Owner langsung berlaku hanya setelah konfirmasi eksplisit dan audit trail lengkap; adjustment Admin pending tidak berdampak; approve/reject Owner tercatat; self-approve ditolak; opening balance create/correct Owner-only; audit trail lengkap kedua alur.

## 13. Permission Matrix Granular (OP-03 — FINAL, Opsi A)

> **Status:** OP-03 FINAL (Opsi A). Nama permission berikut adalah **rancangan dokumentasi** untuk implementasi masa depan; **bukan instruksi untuk mengubah permission aktual** saat ini.

### 13.1 Prinsip

- **Owner:** akses penuh terhadap fitur BI. Owner tidak bergantung pada assignment permission Admin.
- **Admin (OI-07/OP-03):** **default-deny** untuk permission finance. Admin tidak mendapat permission finance secara otomatis. Owner memberikan permission kepada Admin secara individual. Tidak boleh ada akses finance implisit hanya karena pengguna memiliki role Admin.
- **Karyawan/Kurir:** tidak memperoleh akses pengelolaan keuangan.
- **Aksi sensitif:** permission spesifik, audit trail, dan kontrol approval sesuai OI-11/OP-07A.

### 13.2 Matriks permission

| Permission | Fungsi | Owner | Admin dengan permission individual | Karyawan | Kurir | Catatan keamanan |
|---|---|---:|---:|---:|---:|---|
| `bi.finance.dashboard.view` | Melihat Dashboard Keuangan | Ya | Ya, jika diberikan Owner | Tidak | Tidak | Default-deny Admin; tidak implisit dari role Admin. |
| `bi.finance.reports.view` | Melihat laporan keuangan pada menu Laporan Owner BI | Ya | Ya, jika diberikan Owner | Tidak | Tidak | Mencakup akses ke paket laporan Owner BI: Ringkasan Keuangan, Pendapatan, Pengeluaran, Laba Rugi, Arus Kas, dan Piutang; ekspor diatur terpisah oleh `bi.export`. |
| `bi.finance.transactions.view` | Melihat detail transaksi keuangan/drilldown | Ya | Ya, jika diberikan Owner | Tidak | Tidak | Read-only; tidak memberi hak mutasi. |
| `bi.finance.cash_in.create` | Mencatat Kas Masuk | Ya | Ya, jika diberikan Owner | Tidak | Tidak | Kategori wajib OQ-04; audit trail wajib. |
| `bi.finance.cash_out.create` | Mencatat Kas Keluar | Ya | Ya, jika diberikan Owner | Tidak | Tidak | Pembayaran aktual; audit trail wajib. |
| `bi.finance.categories.manage` | Mengelola kategori transaksi keuangan | Ya | Ya, jika diberikan Owner | Tidak | Tidak | Perubahan kategori diaudit. |
| `bi.finance.cash_accounts.manage` | Mengelola akun kas (tambah/ubah aktif/nonaktif) | Ya | Ya, jika diberikan Owner | Tidak | Tidak | OI-10: akun dinamis; 3 default. |
| `bi.finance.opening_balance.create` | Menginput saldo awal | Ya | Tidak | Tidak | Tidak | **Owner-only.** Admin tidak boleh dapat via permission umum finance. |
| `bi.finance.opening_balance.correct` | Mengoreksi saldo awal | Ya | Tidak | Tidak | Tidak | **Owner-only.** Audit trail wajib; bukan overwrite senyap. |
| `bi.finance.transfer.create` | Melakukan transfer antar-akun | Ya | Ya, jika diberikan Owner | Tidak | Tidak | FD-15: dua sisi, netral total kas. |
| `bi.finance.expense_payment.manage` | Mengelola pembayaran pengeluaran, termasuk sebagian | Ya | Ya, jika diberikan Owner | Tidak | Tidak | FD-12/OOD-06; paid_at/parsial terverifikasi. |
| `bi.finance.adjustment.submit` | Mengajukan adjustment koreksi | Ya | Ya, jika diberikan Owner | Tidak | Tidak | Admin dapat submit hanya jika diberi permission ini; pengajuan belum berdampak. |
| `bi.finance.adjustment.approve` | Menyetujui/menolak adjustment koreksi | Ya | Tidak | Tidak | Tidak | **Owner-only.** Admin pembuat tidak boleh self-approve. |
| `bi.export` | Mengekspor laporan | Ya | Ya, jika diberikan Owner | Tidak | Tidak | Reuse existing permission name; audit export sensitif. |
| `bi.audit.view` | Melihat audit trail | Ya | Ya, jika diberikan Owner | Tidak | Tidak | Reuse existing permission name; read-only. |
| `bi.finance.legacy.view` | Mengakses fitur BI legacy yang belum tergantikan | Ya | Tidak | Tidak | Tidak | **OP-05:** Owner-only; proteksi navigasi, URL langsung, API/backend. |

### 13.3 Ketentuan khusus

- **Opening balance:** hanya Owner (`create/correct`).
- **Adjustment approval:** hanya Owner (`adjustment.approve`).
- **Adjustment submit:** Admin boleh mengajukan hanya jika Owner memberi `bi.finance.adjustment.submit`.
- **Self-approval:** Admin pembuat tidak dapat menyetujui pengajuannya sendiri.
- **Owner full access:** Owner memiliki akses penuh tanpa harus menerima assignment permission Admin.
- **Legacy BI:** `bi.finance.legacy.view` Owner-only; Admin/Karyawan/Kurir ditolak di navigasi, URL langsung, dan endpoint API/backend.

### 13.4 Catatan kompatibilitas

- Permission existing (`bi.finance.view`, `bi.expenses.*`, `bi.refunds.*`, `bi.payments.*`, `bi.export`, `bi.audit.view`, `bi.reports.operational.view`, `bi.dashboard.view`) dipertahankan untuk kompatibilitas implementasi, tetapi assignment finance ke Admin tetap harus individual/eksplisit (OP-03).
- Nama permission adalah rancangan dokumentasi; tidak ada perubahan permission aktual/sistem saat ini.

**Acceptance criteria OP-03:** Matriks final terdokumentasi; Owner full access; Admin default-deny + individual grant; tidak ada akses implisit role Admin; Karyawan/Kurir tidak punya akses pengelolaan keuangan; opening balance/adjustment approve/legacy view Owner-only; self-approve ditolak.

## 14. Risiko Teknis dan Mitigasi (Diperbarui)

| Risiko | Dampak | Prob. | Mitigasi | Terkait OI |
|---|---:|---:|---|---|
| Semantik ganda cash/applied vs accrual menyebabkan angka konflik | Tinggi | Tinggi | Pisahkan label/endpoint/field; adapter; tooltip definisi; jangan overwrite makna lama diam-diam. | OI-03 |
| `paid_at` pengeluaran historis diasumsikan/direkayasa | Tinggi | Tinggi | OI-01/OI-08: tandai belum terverifikasi; exclude dari FD-12; bukti formal atau verifikasi manual Owner dengan audit fields; tanggal tidak pasti tetap belum terverifikasi. | OI-01/OI-08 |
| Saldo awal kas tidak terverifikasi/diasumsikan | Tinggi | Tinggi | OI-02/OI-11: input/koreksi Owner-only, tanggal efektif, bukti, gate FD-13, audit trail. | OI-02/OI-11 |
| Pencatatan ganda saat paralel V1/V2 | Tinggi | Sedang | OI-03/OI-09: single source of write; redirect per fitur hanya saat siap/setara; no double-write; regression. | OI-03/OI-09 |
| Redirect ke fitur BI baru yang belum setara | Tinggi | Sedang | OI-09: kriteria kesiapan pengganti wajib lulus; legacy tanpa pengganti tetap akses internal terbatas. | OI-09 |
| Go-live parsial tanpa 6 menu | Tinggi | Sedang | OI-04: go-live gate G1-G10; semua 6 menu wajib terintegrasi. | OI-04 |
| Koreksi pre-cutover merusak periode sumber | Tinggi | Sedang | OI-05: cutover boundary; prosedur khusus teraudit; tolak jalur normal pre-cutover. | OI-05 |
| Admin mendapat akses finance implisit by role | Tinggi | Sedang | OI-07: default-deny; permission individual eksplisit; negative tests Admin tanpa permission. | OI-07 |
| Adjustment berdampak tanpa approval/salah self-approve | Tinggi | Sedang | OI-11: submit/approve terpisah; unapproved tidak berdampak; self-approve ditolak; audit trail lengkap. | OI-11 |
| Akun kas hardcode 3 akun menghambat kebutuhan Owner | Sedang | Sedang | OI-10: schema/API/UI/report dinamis; 3 akun default; transfer tetap netral. | OI-10 |
| Permission terlalu lebar/sempit | Tinggi | Sedang | OI-06/OI-07: matriks granular disetujui Owner; negative tests Karyawan/Kurir/Admin; audit trail. | OI-06/OI-07 |
| Transfer/ledger salah masuk FD-11/FD-12 | Tinggi | Sedang | Model dua sisi, constraint, test TS-27/FD-13; berlaku juga untuk akun dinamis. | OI-10 |
| DP liability salah diakui sebagai pendapatan | Tinggi | Sedang | FD-16 ledger terpisah; tests TS-04/28/29. | - |
| Koreksi mengubah periode asal | Tinggi | Sedang | FD-17 posting periode koreksi saja; immutable origin period; audit trail. | OI-05 |
| Refactor KPI/report merusak RPT-01..14 existing | Sedang-Tinggi | Sedang | Compatibility layer, snapshot tests, versioned endpoints. | OI-03 |
| V1 hard-delete/behavior bypass audit | Sedang | Sedang | Batasi V1, migrasi ke V2, audit checks. | OI-03 |
| UI V1/V2 membingungkan Owner | Sedang | Tinggi | IA consolidation, label legacy, redirect per fitur hanya saat siap. | OI-03/OI-09 |
| Performa agregasi ledger/report | Sedang | Sedang | Indexing, materialized summary/snapshot terkontrol, pagination/streaming export. | - |

## 15. Dependensi Antar-Tahap (Diperbarui)

1. **OI-01–OI-11 dan OP-03/OP-05/OP-07A** final. Tertunda: OP-01 tanggal cutover BI, OP-02 nilai/tanggal efektif saldo awal aktual per akun.
2. **Desain skema/kontrak FD** (B1-B4 desain detail) harus disetujui sebelum migration draft; schema harus mendukung akun kas dinamis (OI-10) dan approval workflow (OI-11).
3. **B1 Fondasi kas & expense payment** -> B5 Arus Kas, F3, F5, TS-25/26/27/31/32/40; termasuk field verifikasi paid_at (OI-01/OI-08) dan akun dinamis (OI-10).
4. **B2 Accrual revenue engine** -> B3 Piutang/DP, B4 Adjustment, B6 Laba Rugi/Pendapatan, F2/F4/F6.
5. **B3 Advance liability & receivable** -> FD-09/FD-16 akurat, TS-28/29/33.
6. **B4 Adjustment + OI-05 cutover policy + OI-11 approval** -> TS-36-39, boundary tests, self-approve rejection.
7. **B6 Owner package** -> F2/F4/F6/F7 dan UAT Owner.
8. **OI-02/OI-11 saldo awal Owner-only terverifikasi** -> gate FD-13 sebelum Arus Kas diklaim aktual.
9. **OI-03/OI-09 transisi paralel + redirect per fitur** -> V1 regression wajib sepanjang T1-T4; redirect hanya setelah readiness criteria.
10. **OI-04 go-live gate** -> semua 6 menu + G1-G10 lulus sebelum go-live.
11. **OI-07 default-deny Admin** -> permission seeding/assignment/review sebelum UAT akses.

## 16. Definition of Done per Tahap (Diperbarui)

| Tahap | DoD |
|---|---|
| B1 | Skema cash/expense payment disetujui; migration draft reviewed; service & tests lulus; audit trail aktif; tidak ada asumsi saldo awal historis; paid_at historis hanya berbasis bukti (OI-01/OI-08); cash account dinamis (OI-10). |
| B2 | FD-01A/01/04/05 sesuai TS; sumber waktu selesai terdokumentasi; diskon dialokasikan benar; kompatibilitas KPI lama terdokumentasi. |
| B3 | FD-09/FD-16 benar untuk selesai/belum selesai/batal/DP/refund; aging sejak selesai; reconciliation accrual-aware. |
| B4 | FD-17 hanya posting periode koreksi >= cutover (OI-05); approval workflow OI-11 aktif; unapproved/self-approve ditolak; periode asal immutable; pre-cutover lewat prosedur khusus teraudit; TS-36-39 + boundary lulus. |
| B5 | FD-11/12/13/15 benar termasuk transfer netral untuk akun dinamis (OI-10); saldo awal Owner-only terverifikasi (OI-02/OI-11); expense unpaid/unverified/tanggal tidak pasti tidak masuk FD-12 (OI-01/OI-08); TS-27/25/26/40 lulus. |
| B6 | 6 menu Owner punya endpoint/payload/report sesuai FD; RPT lama tetap berjalan atau adapter terdokumentasi; permission matrix OI-06/OI-07 siap untuk review Owner. |
| F1-F8 | Navigasi/permission/UI sesuai 6 menu Owner; label semantik benar; tidak ada double counting; redirect per fitur hanya setelah readiness OI-09; export sama dengan layar. |
| Testing/UAT | TS-01-40 terpetakan; regression V1/V2 lulus; permission default-deny/negative tests lulus; approval workflow tests lulus; akun dinamis/redirect readiness tests lulus; OI-01/02/05/08/11 gates lulus; Owner sign-off UAT. |

## 17. Estimasi Kompleksitas Relatif (Diperbarui)

| Tahap | Kompleksitas | Alasan |
|---|---|---|
| B1 Fondasi cash & expense payment | Tinggi | Skema baru, ledger, backfill policy OI-01, audit. |
| B2 Accrual revenue engine | Tinggi | Perubahan semantik inti, data historis, diskon/alokasi. |
| B3 Advance liability & receivable accrual | Tinggi | DP lifecycle, selesai/batal/refund, aging. |
| B4 Order adjustment + cutover | Tinggi | FD-17, OI-05 boundary, immutable origin, dampak lintas FD. |
| B5 Arus Kas service | Tinggi | Ledger, opening balance OI-02, transfer neutrality, verifikasi OI-01. |
| B6 Owner KPI/report package | Sedang-Tinggi | Banyak endpoint/report, kompatibilitas, permission. |
| B7 Compatibility/deprecation | Sedang | Adapter & regression V1/V2. |
| F1 IA/navigasi + permission | Sedang | 6 menu, OI-03 transisi, OI-06 guards. |
| F2 Dashboard Keuangan | Sedang | Reuse komponen, payload baru. |
| F3 Arus Kas UI | Tinggi | Akun/transfer/saldo awal/verifikasi/gate. |
| F4 Pendapatan UI | Tinggi | Accrual/cash/DP/refund drilldown. |
| F5 Pengeluaran UI | Sedang-Tinggi | Paid/unpaid/partial/verification status. |
| F6 Laba Rugi UI | Sedang | Struktur sederhana tapi definisi tepat. |
| F7 Laporan Owner UI | Sedang | Reuse workspace, paket 6 laporan. |
| F8 V1/V2 consolidation UI | Sedang | Risiko UX/regression, label legacy. |
| Testing TS mapping & automation | Tinggi | 40 skenario + permission/cutover/verification regression. |

## 18. Keputusan yang Sudah Final dan Keputusan Tertunda

### 18.1 Final (Owner)

- **OD-01–OD-09, OOD-01–OOD-11, OQ-01–OQ-04:** final di spesifikasi BI v1.4.0 (tidak diubah).
- **OI-01–OI-11:** final sebagai keputusan implementasi.
- **OP-03 (FINAL, Opsi A):** Permission granular per tindakan; Owner full access; Admin default-deny finance; permission diberikan individual oleh Owner; tidak ada akses finance implisit karena role Admin; Karyawan/Kurir tidak memperoleh akses pengelolaan keuangan.
- **OP-05 (FINAL, Opsi A):** Akses BI legacy yang belum tergantikan hanya Owner; Admin/Karyawan/Kurir ditolak via navigasi, URL langsung, endpoint API/backend; redirect hanya setelah pengganti siap/tervalidasi/setara; tidak ada hapus legacy sebelum validasi/cutover; tidak ada double-write/perubahan makna laporan.
- **OP-07A (FINAL, Opsi A):** Adjustment langsung Owner langsung berlaku setelah konfirmasi eksplisit dan audit trail lengkap; adjustment Admin submit -> approval/rejection Owner.

### 18.2 Tertunda (butuh keputusan Owner)

| ID | Keputusan dibutuhkan | Mengapa belum bisa diasumsikan | Dampak jika belum ditetapkan |
|---|---|---|---|
| OP-01 | **Tanggal cutover BI** (OI-05) | Tanggal operasional/bisnis; agent dilarang asumsi. | Boundary FD-17, prosedur pre-cutover, dan go-live plan tidak bisa final. |
| OP-02 | **Nilai dan tanggal efektif saldo awal aktual per akun** (OI-02/OI-11) | Data finansial aktual milik Owner; harus berdasarkan bukti. | FD-13/Arus Kas tidak boleh diklaim aktual. |

## 19. Rekomendasi Urutan Implementasi (Ringkas, diperbarui v1.3-draft)

1. **Finalisasi desain teknis + OP-01/OP-02** — skema ledger/adjustment/advance, cutover boundary, nilai/tanggal efektif saldo awal aktual per akun. OP-03/05/07A sudah FINAL.
2. **B1 Fondasi kas + expense payment + verifikasi OI-01/OI-08 + akun dinamis OI-10 + saldo awal Owner-only OI-02/OI-11**.
3. **B2 Accrual revenue engine** (OD-09/FD-01A/05/07).
4. **B3 Advance liability + receivable accrual-aware** (FD-09/16).
5. **B4 Adjustment + cutover OI-05 + approval workflow OP-07A**.
6. **B5/B6 Cash-flow/Laba Rugi/Owner package**.
7. **F1-F7 Frontend 6 menu Owner** dengan permission default-deny OP-03, legacy Owner-only OP-05, redirect readiness OI-09.
8. **T2-T4 UAT, soft launch, go-live gate G1-G10, redirect per fitur tervalidasi** (OI-03/OI-04/OI-09/OP-05).

**Alasan:** OP-03/05/07A mengunci kontrol akses dan workflow; implementasi hanya menunggu OP-01/OP-02 dan eksekusi teknis tervalidasi.

## 20. Audit Evidence Index

- Backend services/routes: `backend/routes/api.php`, `backend/routes/api/v2/*.php`, `backend/app/Services/V2/Order/OrderService.php`, `Payment/PaymentAttemptService.php`, `Payment/RefundService.php`, `Expense/ExpenseService.php`, `Report/ReportDataset.php`, `Report/ReportService.php`, `Report/ReportDefinitionCatalog.php`, `Kpi/KpiSnapshot.php`, `Kpi/KpiDefinitions.php`, `Http/Controllers/Api/V2/*`, `Http/Controllers/Api/V1/*`.
- Backend models/migrations: `backend/database/migrations/2026_11_15_*`, `2026_11_24_000000_create_pengeluaran_table.php`, `2026_11_27_121256_*_add_payment_integrity_fields_to_pembayaran_table.php`, `2026_11_29_000001_create_bi_v2_master_tables.php`, `2026_11_29_000002_add_bi_v2_fields_to_core_tables.php`, `2026_11_29_000007_add_refund_evidence_fields.php`; models `Pesanan`, `DetailPesanan`, `Pembayaran`, `Pengeluaran`, `AntarJemput`, `RiwayatStatusPesanan`, `V2/*`.
- Frontend: `dashboard/src/router/index.ts`, `dashboard/src/components/layout/app-layout/sidebar/data.ts`, `dashboard/src/views/BI/V2/**`, `dashboard/src/services/bi-v2.ts`, `dashboard/src/stores/biV2.ts`, `dashboard/src/views/Dashboard/Laundry.vue`, `dashboard/src/views/Reports/Index.vue`.
- Tests: `backend/tests/Feature/V2/*`, `backend/tests/Feature/BiOwnerRemediationTest.php`, `backend/tests/Unit/V2/*`; tidak ada app frontend BI tests di `dashboard/src`.
- Spec acuan: `docs/bi/BI_FINANCIAL_REDESIGN_SPECIFICATION.md` v1.4.0 (tidak diubah).

---

*Dokumen ini adalah audit kesiapan implementasi dan rencana implementasi v1.3-draft. Keputusan OI-01–OI-11 dan OP-03/OP-05/OP-07A telah dicatat FINAL. OP-01 (tanggal cutover BI) dan OP-02 (nilai/tanggal efektif saldo awal aktual per akun) tetap tertunda. Nama permission adalah rancangan dokumentasi, bukan perubahan permission aktual. Tidak ada perubahan kode, skema, data, API, UI, permission, konfigurasi, commit, atau push. Spesifikasi BI v1.4.0 tidak diubah.*

**Status akhir: READY FOR OWNER FINAL REVIEW**
