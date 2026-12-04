# Audit & Simplification BI Pemuda Laundry — BI V2 (Read-Only)

> **ARCHIVED / SUPERSEDED (3 Dec 2026):** Dokumen historis. Kontrak akses di
> dokumen ini sudah tidak berlaku. Sumber kebenaran RBAC saat ini:
> `docs/audit/FEATURE_MATRIX.md`. Jangan gunakan dokumen ini untuk verifikasi
> izin/role terkini.

- **Tanggal audit:** 2026-12-01
- **Direktif:** Owner Directive — Audit & Simplifikasi Business Intelligence Pemuda Laundry
- **Cakupan:** Frontend BI V2, backend (controller/service/repository/API), database (tabel, relasi, migration, seeder, integritas), dokumentasi & pengujian; diverifikasi terhadap kode, bukan hanya dokumen.
- **Sifat pekerjaan:** **READ-ONLY.** Tidak ada perubahan kode, migration, skema DB, API, frontend, seeder, data, KPI, atau laporan; tidak ada commit/push/deploy; tidak ada proses yang mengubah environment. Audit ini **bukan** persetujuan implementasi. **STOP** — menunggu persetujuan Owner.
- **Sumber utama kode:**
  - Frontend: `dashboard/src/views/BI/V2/**`, `dashboard/src/components/main/bi/v2/**`, `dashboard/src/router/index.ts`, `dashboard/src/services/bi-v2.ts`, `dashboard/src/stores/biV2.ts`, `dashboard/src/types/bi-v2.ts`.
  - Backend: `backend/app/Http/Controllers/Api/V2/**` (`BiDashboardController`, `KpiController`, `ReportController`, `PaymentController`, `PaymentAttemptController`, `RefundController`, `ExpenseController`, `OrderController`, `LogisticsController`, `CustomerController`, `RegionController`, `AuditController`, ekspor laporan), `backend/routes/api/v2/*.php`, `backend/app/Services/V2/**`, `backend/app/Models/**`, `backend/app/Models/V2/**`.
  - KPI: `backend/app/Services/V2/Kpi/KpiDefinitions.php`, `KpiService.php`, `KpiSnapshot.php`, `KpiScopeService.php`.
  - Laporan: `backend/app/Services/V2/Report/ReportDefinitionCatalog.php`, `ReportService.php`, `ReportDataset.php`, `ReportKpiBridge.php`, `ReportAccessService.php`, `VoidRegisterService.php`.
  - Periode/angka/audit: `BiPeriodService`, `BiClock` (Asia/Jakarta), `BiNumberService`, `BiAccessService`, `BiAuditService`, `DiscountAllocator`.
  - Ekspor: `ExportService`, `XlsxWriter`, `ReportPdfRenderer`.
  - Keuangan lain: `ExpenseService`, `ExpenseCategoryService`, `PaymentAttemptService`, `RefundService`, `OrderService`, `LogisticsService`.
  - DB: `backend/database/migrations/*` (khususnya `2026_11_24_000000_create_pengeluaran_table`, `2026_11_27_121256_...add_payment_integrity_fields_to_pembayaran_table`, `2026_11_29_000001_create_bi_v2_master_tables`, `2026_11_29_000002_add_bi_v2_fields_to_core_tables`, `2026_11_29_000003_add_bi_v2_permissions`, `2026_11_29_000004_allow_ambiguous_customer_phone`, `2026_11_29_000005_add_bi_v2_waktu_layanan_estimates`, `2026_11_29_000007_add_refund_evidence_fields`); seeder `DemoDatasetSeeder`, `RolePermissionSeeder`.
- **Sumber utama dokumen:** `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`, `docs/bi/BI_KPI_METADATA_AUDIT.md`, `docs/bi/PRD_ALIGNMENT_PROPOSAL_v2.0.0.md` (P-01..P-18), `docs/bi/BI_AUDIT_DECISION_LOG.md` (Q-01..Q-30 + lanjutan), `docs/bi/BI_V2_OWNER_DECISIONS.md` (Q-31..Q-36), `docs/bi/BI_V2_INTERNAL_CONTRACT.md`, `docs/bi/BI_V2_FINAL_REPORT.md`, `docs/bi/BI_V2_TEST_MATRIX.md`, `docs/bi/BI_UAT_*`, `docs/bi/BI_V2_UAT_EVIDENCE.md`, `docs/bi/BI_V2_REMEDIATION_ADDENDUM_2026-11-29.md`, `docs/bi/BI_V2_PRODUCTION_READINESS_2026-11-29.md`, `docs/bi/BI_V2_BACKFILL_PREPARATION_2026-11-29.md`, `docs/bi/BI_DATA_READINESS_AUDIT.md`, `docs/bi/BI_IMPLEMENTATION_ROADMAP.md`, `docs/bi/BI_OWNER_REVIEW.md`, `docs/bi/BI_OWNER_OPERATIONAL_DECISION_SHEET_2026-11-29.md`, `docs/bi/BI_FINAL_OPERATIONAL_GAP_CLOSURE_2026-11-29.md`.

---

## A. Executive Summary

### Kondisi BI V2 saat ini (fakta dari kode & dokumen)

BI V2 adalah implementasi yang **lengkap secara teknis dan sangat matang secara proses**, namun **jauh lebih luas dari kebutuhan Owner usaha laundry UMKM yang baru disahkan**. Inti keuangan sudah benar, tetapi jumlah menu, KPI, laporan, dan analitik melampaui target enam menu.

1. **Navigasi saat ini bukan enam menu.** Frontend `/bi/v2` (`Home.vue`) menampilkan **12 bagian** (berdasarkan permission): Dashboard Owner; Dashboard Operasional; Dashboard Kurir; Laporan; Laporan Operasional; Ekspor; Pembayaran & Attempt; Refund; Pengeluaran; Pelanggan; Region; Audit. Target Owner = **6 menu**: Dashboard Keuangan; Pendapatan; Pengeluaran; Laba Rugi; Arus Kas; Laporan.
2. **95 KPI** (`KpiDefinitions`, disahkan `BI_KPI_METADATA_AUDIT`): Orders O-01..O-13 (13); Finance F-01..F-22 (22); Customers C-01..C-09 (9); Services S-01..S-09 (9); Logistics L-01..L-12 (12); Discounts D-01..D-07 (7); Refunds R-01..R-03 (3); Data Quality QD-01..QD-20 (20). **Hanya sebagian kecil yang relevan untuk BI keuangan UMKM.** Banyak KPI operasional/logistik/pelanggan, KPI diskon berlapis, dan KPI kualitas data internal.
3. **14 laporan** (`ReportDefinitionCatalog` RPT-01..RPT-14): 7 finansial, 3 operasional, 1 pelanggan, 1 logistik, 1 audit void, 1 pengeluaran/audit sumber, 1 percobaan pembayaran. Beberapa **menimpa scope satu sama lain** (mis. RPT-01/RPT-02/RPT-11 saling tumpang tindih; RPT-04 + RPT-14 overlap pengeluaran; RPT-03 + piutang di RPT-02; refund di RPT-01/RPT-06/RPT-11).
4. **Logika keuangan inti sudah ketat & sesuai keputusan Owner sebelumnya** (diperiksa di `KpiSnapshot::financeMetric` + `KpiDefinitions` + kontrak internal): pendapatan diakui dari `amount_applied` pembayaran **berhasil & tidak void**; pembayaran pesanan **dibatalkan dikeluarkan dari pendapatan** (Q-16); **kas masuk** dipisah dari pendapatan (F-04 vs F-05); **kembalian tunai bukan pendapatan**; **pending/kedaluwarsa tidak mengurangi piutang & bukan pendapatan** (F-08/F-18 display-only); **refund kas keluar pada `paid_at`** (Q-33); **refund pesanan batal tidak mengurangi pendapatan dua kali**; **refund `expired_funds`** kelas khusus + bukti + verifikasi Owner (Q-31); **refund 100% dari pembayaran berhasil, batal piutang=0** (P-05/P-12); **total pengeluaran** hanya `status_pengeluaran=berlaku`, tidak void, **otomatis + manual**, termasuk **biaya tidak dapat dikembalikan dari transaksi batal** (P-13/Q-12.5, F-21); **status pengeluaran independen** dari status sumber; **anti-duplikasi** (`duplicate_key`, `source_type`+`source_id`, `komponen`); **riwayat koreksi tidak hilang** (`bi_audit_trails`, `payment_attempt_events`, `refund_events`, `expense_status_histories`, `riwayat_status_pesanan`, **void** bukan hard delete, RPT-12); **laba/rugi operasional** F-14 = **F-12 − F-13**, diberi label resmi **"Selisih Pendapatan dan Pengeluaran", bukan laba bersih akuntansi**; **periode** `daily/weekly/monthly/yearly/custom`, Asia/Jakarta, inklusif, + perbandingan; **ekspor PDF+XLSX** dengan angka sama (PDF=XLSX=dashboard); **role & permission** server-side.
5. **Ekspor** matang (`ExportService`, `XlsxWriter`, `ReportPdfRenderer`), UAT 140 permintaan failed_count=0, ringkasan=drill-down, PDF=XLSX. Namun ekspor hanya untuk 14 laporan lama; **tidak ada Laporan Arus Kas** untuk diekspor.
6. **Pengujian & dokumentasi kuat.** Suite historis hijau (mis. 118/118 → 125/125 passed; V1 11/11; V2 94/94; UAT 36 proses/509 langkah/140 ekspor). BI sangat terdokumentasi (P-01..P-18, Q-01..Q-36, kontrak internal, UAT, remediasi, backfill, production readiness). **Catatan ketat:** angka historis adalah bukti dokumen; pada audit ini **tidak menjalankan test/database** (read-only) dan tidak mengasumsikan hijau hari ini; rekomendasi `BI_DATA_READINESS_AUDIT` (temuan F-01..F-24 lama) sebagian sudah ditutup V2 tetapi **integritas data aktual DB produksi tidak diverifikasi**.
7. **Konflik terpenting dengan target Owner.** Direktif baru menamai menu **"Laba Rugi"** dengan *laba/rugi* + **margin keuntungan** + *perbandingan antarperiode*; implementasi & keputusan Owner sebelumnya **P-06** melarang label **"Laba Bersih"** dan memakai **"Selisih Pendapatan dan Pengeluaran"**, menegaskan **"bukan laba bersih akuntansi"**. Ini **tidak boleh diubah diam-diam**. **Arus Kas** sebagai menu **tidak ada**; **saldo kas**/**opening balance**/**arus kas per periode** **tidak dihitung** (hanya komponen kas masuk/keluar + rekonsiliasi tunai). **Margin keuntungan** **tidak ada KPI**. **Pengeluaran rutin vs tidak rutin** **tidak didukung** data. Semua ini masuk **J. Risks & Required Owner Decisions**.
8. **Rekomendasi singkat.** Pertahankan **inti keuangan & integritas data**; sederhanakan 12 menu → 6; sederhanakan 95 KPI → set keuangan inti + tampilkan sisanya hanya di area audit internal bila perlu; **tidak menghapus data historis**; **tidak menghapus KPI/laporan tanpa persetujuan Owner**; gabung duplikasi; hentikan memaksa penamaan laba; **tambahkan** (setelah Owner setuju) **Arus Kas + saldo kas + margin** bila diinginkan. Ini adalah **audit & usulan**, bukan perombakan.

---

## B. Existing BI Inventory

### B.1 Halaman / rute Frontend (dashboard/src/router/index.ts; basis `/bi/v2`)

| Rute | Komponen | Fungsi | Permission (ringkas) |
|---|---|---|---|
| `/bi/v2` | `BI/V2/Home.vue` | Landing 12 bagian (filter permission) | beragam `bi.*` |
| `/bi/v2/dashboard` | `BI/V2/Dashboard/OwnerView.vue` | Dashboard Owner (scope finance) | `bi.dashboard.view` + `bi.finance.view` |
| `/bi/v2/dashboard/operational` | `BI/V2/Dashboard/OperationalView.vue` | Dashboard Operasional | `bi.dashboard.view` + `bi.reports.operational.view` |
| `/bi/v2/dashboard/courier` | `BI/V2/Dashboard/CourierView.vue` | Dashboard Kurir | `bi.dashboard.view` + `bi.logistics.view` |
| (`ScopedDashboard.vue`) | komponen | Switcher scope owner/operational/courier; KPI grid per grup; BiPeriodFilter | sesuai scope |
| `/bi/v2/reports` | `BI/V2/Reports/Index.vue` | Katalog laporan + drill-down | `bi.reports.view`/operational + ekspor |
| `/bi/v2/reports/operational` | `BI/V2/Reports/Operational.vue` | Laporan operasional karyawan | `bi.reports.operational.view` |
| `/bi/v2/reports/:report` | `BI/V2/Reports/ReportDetail.vue` | Detail laporan + ekspor | sesuai laporan |
| `/bi/v2/reports/:report/drilldown` | `BI/V2/Reports/Drilldown.vue` | Drill-down | sesuai laporan |
| `/bi/v2/reports/operational/:report/drilldown` | `BI/V2/Reports/Drilldown.vue` | Drill-down operasional | `bi.reports.operational.view` |
| (`ReportsWorkspace.vue`) | komponen | Workspace laporan | - |
| `/bi/v2/exports` | `BI/V2/Exports/Index.vue` | Unduh PDF/XLSX | `bi.export` |
| `/bi/v2/payments` | `BI/V2/Payments/Index.vue` | Riwayat pembayaran | `bi.payments.view` |
| `/bi/v2/payments/attempts` | `BI/V2/Payments/Attempts.vue` | Riwayat percobaan pembayaran | `bi.payments.view` |
| `/bi/v2/payments/:payment/history` | `BI/V2/Payments/PaymentHistory.vue` | Riwayat/events per pembayaran | `bi.payments.view` |
| `/bi/v2/refunds` | `BI/V2/Payments/Refunds.vue` | Pengajuan/persetujuan/pembayaran refund | `bi.refunds.*` |
| `/bi/v2/expenses` | `BI/V2/Expenses/Index.vue` | Pengeluaran manual/otomatis, kategori, status, riwayat | `bi.expenses.*` |
| `/bi/v2/customers` | `BI/V2/Customers/Index.vue` | Master pelanggan + tinjauan pemetaan | `bi.customers.*` |
| `/bi/v2/regions` | `BI/V2/Regions/Index.vue` | Master wilayah + import | `bi.regions.*` |
| `/bi/v2/audit` | `BI/V2/Audit/Index.vue` | Jejak audit pembayaran/pengeluaran/refund/void | `bi.audit.view` |

### B.2 Komponen BI V2 (dashboard/src/components/main/bi/v2)

`BiPanel`, `BiSectionPanel`, `BiMetricCard`, `BiMetricGrid`, `BiDataTable`, `BiReportTable`, `BiPeriodFilter`, `BiStatePanel`, `BiFieldErrors`, `format.ts`. **Grafik:** tidak ditemukan komponen chart/apex/echarts pada pencarian BI V2; visualisasi = **kartu metrik + tabel + breakdown**, bukan grafik garis/batang. Relevan karena target Owner meminta "grafik keuangan relevan" (lihat Gap Analysis). Store `biV2.ts`, service `bi-v2.ts`, types `bi-v2`.

### B.3 Filter & rentang periode

`BiPeriodFilter` + `BiPeriodService`. Periode `daily | weekly | monthly | yearly | custom`, `from`/`to`, **minggu Senin–Minggu**, **Asia/Jakarta**, **batas inklusif** awal/akhir, `compare`, `previous_start/previous_end`. Filter tambahan per KPI/laporan (`only`, `metode`, `kategori`, `layanan`, `satuan`, `kohort`, `wilayah`, `kurir`, `jenis`, `status`, `tipe_diskon`, `jenis_data`, `sumber`, `status_pengeluaran`, dll.). Default laporan `monthly`. Several report `filters` are marked `required` in catalog but report still runs with defaults in practice; verified against `ReportDefinitionCatalog`, not re-tested live.

### B.4 Backend (API & service)

Routes `routes/api/v2/*.php`. Controllers `app/Http/Controllers/Api/V2`. Services `app/Services/V2`. Tidak ada Repository terpisah; query agregasi dibangun di `KpiSnapshot`, `ReportDataset`, `ReportKpiBridge`, service Eloquent. `mergeKpi()` menolak penggantian ringkasan bila keluarga unit berbeda; `RPT-13` memisah `count` vs rupiah. `KpiService::all($filters)`, `definitions()`. `ReportService::definitions()`, `RPT-01..RPT-14`, drilldown, `KPI_OVERRIDABLE`. `ReportAccessService`. `VoidRegisterService` (QD-13 = RPT-12). `BiAccessService` + `KpiScopeService`. 

### B.5 KPI groups & scope (KpiScopeService)

- `bi.finance.view` → semua 95 KPI. `operational` (`bi.reports.operational.view`) → orders + services + logistics + `F-08,F-18,F-19,F-20`. `kurir` → logistics saja + `courier_id`. Tanpa permission → 403.
- Finance group `F-01..F-22` tampil di Dashboard Owner & laporan keuangan; orders/services/logistics di operational/courier & laporan operasional; QD di audit/rekonsiliasi.

### B.6 Database (model & migration; read-only, tidak query produksi)

Core: `pesanan`, `detail_pesanan`, `metode_pembayaran`, `pembayaran`, `layanan`, `waktu_layanan`, `proses_laundry`, `riwayat_proses_laundry`, `riwayat_status_pesanan`, `antar_jemput`, `riwayat_antar_jemput`, `users`. BI V2: `customers`, `customer_mapping_reviews`, `expense_categories`, `regions`, `region_imports`, `discount_allocations`, `payment_attempt_events`, `payment_reconciliations`, `refunds`, `refund_events`, `pengeluaran`, `expense_status_histories`, `bi_audit_trails`. `pengeluaran` (migration 2026-11-24 + BI V2 fields) punya `kategori_id`, `nominal`, `jumlah`, `tanggal`, `is_automatic`, `source_type`, `source_id`, `komponen`, `duplicate_key`, `status_pengeluaran`, `biaya_benar_dikeluarkan`, `tidak_dapat_dikembalikan`, `bukti_biaya`, `void_*`. `pembayaran` punya `jumlah_bayar`, `amount_applied`, `amount_received`, `change_amount`, `status`, `verified_at`, `expires_at`, `parent_attempt_id`, `attempt_no`, `is_latest_attempt`, `reopened_at`, `id_percobaan`, `void_*`. `refunds` punya `nominal`, `metode`, `status`, `jenis_refund`, `paid_at`, `evidence_*`, `verified_amount`, `void_*`, `id_pembayaran`. Void: `deleted_at`/`void_at`/`void_by`/`void_reason`; **soft-delete, bukan hard delete**; data historis tidak dihapus karena simplifikasi.

### B.7 Migration & seeder

BI V2 ditambahkan **additif** (tidak menghapus data lama): create BI master tables; add BI fields ke core tables; payment integrity; refund evidence; BI permissions; `proses_laundry` status `finishing`; historical legacy dibiarkan read-only tanpa backfill/auto-mapping (Q-36); `DemoDatasetSeeder` hanya untuk lingkungan uji (tidak dijalankan). Backfill punya rencana `BI_V2_BACKFILL_PREPARATION` (**belum** dieksekusi). Migration lama status legacy tidak direstate.

### B.8 Dokumentasi & pengujian (verifikasi kode + dokumen)

Spesifikasi `BI_REQUIREMENTS_SPECIFICATION_v2.0.0`; `BI_KPI_METADATA_AUDIT` (95); `BI_V2_INTERNAL_CONTRACT`; keputusan Owner `P-01..P-18`, `Q-01..Q-36`, Q-09.5/Q-12.5/Q-29/Q-30, Q-16/Q-31..Q-33; PRD `docs/prd/prd-2.0.md` baseline (tidak diubah); `PRD_ALIGNMENT_PROPOSAL` (P-01..P-18 disetujui sebagai dasar revisi, implementasi teknis belum otomatis disetujui). Tes: `BI_V2_TEST_MATRIX` (38 skenario + tambahan), feature/unit tests (`KpiReportTest`, `PaymentIntegrityTest`, `RefundTest`, `LogisticsExpenseTest`, `OrderIntegrityTest`, `DiscountAllocatorTest`, `BiPeriodServiceTest`, `PermissionAndCompatibilityTest`, `ExportEvidenceTest`, ...), UAT `BI_UAT_*`, `BI_V2_UAT_EVIDENCE`, remediasi & production readiness. **Hasil historis hijau**; tidak di-re-run pada audit ini.

---

## C. KPI Audit Matrix — seluruh 95 KPI

**Klasifikasi** (menuju target 6 menu keuangan UMKM; **rekomendasi advisory, bukan penghapusan**; **tidak ada KPI yang dikurangi di tahap audit**; **data tidak dihapus**; perlu persetujuan Owner):

- **KEEP** = penting untuk Owner keuangan.
- **SIMPLIFY** = penting tetapi presentasi/label terlalu rumit → sederhanakan tampilan.
- **MERGE** = duplikasi/overlap → gabung ke indikator lebih sederhana (nilai tetap dihitung di backend bila diperlukan).
- **REMOVE** = di luar scope BI keuangan UMKM → keluarkan dari menu BI (bukan hapus data; modul operasional boleh tetap di luar BI).
- **REVIEW** = perlu keputusan Owner / validasi data.

**Status implementasi** dari `KpiDefinitions` readiness + verifikasi kode: **Siap / Sebagian / Belum siap**. **Lokasi tampilan** = scope `KpiScopeService` + KPI grid `ScopedDashboard` + laporan yang mereferensi KPI (`kpis[]`); rendering per-template tidak seluruhnya di-re-scan baris-per-baris. **Basis**: finance group `basis=amount_applied`. Periode/timezone semua `Asia/Jakarta`.

### C.1 Grup Orders O-01..O-13 (Pesanan & operasional)

| ID | Nama KPI | Definisi bisnis & rumus | Sumber data | Lokasi tampilan | Status | Manfaat Owner | Duplikasi | Rekomendasi |
|---|---|---|---|---|---|---|---|---|
| O-01 | Jumlah pesanan masuk | `COUNT(id_pesanan)` `tanggal_masuk`; termasuk yang kemudian batal; tidak void | `pesanan` | Operational + RPT-07/RPT-10 | Siap | Volume usaha | Beda grain dari S-01 (P-08); jangan dijumlahkan dgn baris layanan | **REMOVE** dari BI keuangan (opsional tetap di operasional) |
| O-02 | Jumlah pesanan selesai | `COUNT` `status_pesanan=selesai` `tanggal_selesai` | `pesanan` | Operational + RPT-10 | Siap | Throughput | Overlap O-01; O-03 batal | **REMOVE** |
| O-03 | Jumlah pesanan batal | `COUNT` transisi `dibatalkan` `tanggal_perubahan` | `riwayat_status_pesanan`+`pesanan` | Operational + RPT-10 | Siap | Risiko batal; biaya aktual batal F-21 | Relevan utk biaya batal F-21; metrik operasional | **REMOVE** dari BI keuangan; **KEEP** link ke F-21 |
| O-04 | Pesanan aktif | `COUNT` menunggu/diproses/finishing | `pesanan` | Operational | Siap | Beban kerja | O-11 | **REMOVE** |
| O-05 | Distribusi status | `COUNT` per status; `siap_diambil`→finishing | `pesanan` | Operational | Sebagian | Snapshot produksi | O-11/O-12 | **REMOVE** |
| O-06 | Rata-rata nilai pesanan | `SUM(total_harga)/COUNT` tidak batal/void | `pesanan` | Operational | Siap | Nilai transaksi | Turunan F-03/O-01 | **REMOVE** |
| O-07 | Lead time pesanan | `AVG(tanggal_selesai-tanggal_masuk)` jam | `pesanan` | Operational | Sebagian | Kecepatan | P-18 estimasi vs konfirmasi | **REMOVE** |
| O-08 | Ketepatan waktu | `COUNT(tanggal_selesai<=estimasi_selesai)` | `pesanan` | Operational + RPT-10 | Sebagian | Kualitas layanan | Basis P-18 | **REMOVE** |
| O-09 | Tingkat tepat waktu | `COUNT(tepat)/COUNT(bisa dinilai)` | `pesanan` | Operational + RPT-10 | Sebagian | KPI operasional | O-08/O-10 | **REMOVE** |
| O-10 | Pesanan tidak dapat dinilai | `COUNT` tanpa estimasi/tanggal selesai | `pesanan` | Operational | Siap | Kualitas data | QD-07 | **REMOVE** |
| O-11 | Antrean per status | `COUNT` aktif per status | `pesanan` | Operational + RPT-10 | Siap | Beban kerja | O-04/O-05 | **REMOVE** |
| O-12 | WIP | `COUNT` diproses/finishing | `pesanan` | Operational + RPT-10 | Siap | WIP | O-11 | **REMOVE** |
| O-13 | Pesanan siap diserahkan | `COUNT` `siap_diambil` | `pesanan` | Operational | Sebagian | Kesiapan antar | sub-status finishing (P-03) | **REMOVE** |

### C.2 Grup Finance F-01..F-22 (Keuangan) — inti UMKM

| ID | Nama KPI | Definisi bisnis & rumus | Sumber data | Lokasi tampilan | Status | Manfaat Owner | Duplikasi | Rekomendasi |
|---|---|---|---|---|---|---|---|---|
| F-01 | Nilai pesanan bruto | `SUM(subtotal)` `detail_pesanan`, tidak batal/void | `pesanan`+`detail_pesanan` | Owner + RPT-02 | Siap | Pendapatan kotor | F-02/F-03 | **SIMPLIFY**; utama utk Pendapatan |
| F-02 | Total diskon | `SUM(diskon)` tidak batal/void | `pesanan` | Owner + RPT-02/RPT-05 + D-02 | Sebagian | Kebocoran pendapatan | **D-02 duplikat**; S-05 alokasi | **MERGE→D-02/SIMPLIFY** |
| F-03 | Nilai pesanan neto | `SUM(total_harga)` tidak batal/void | `pesanan` | Owner + RPT-02 | Siap | Pendapatan order | F-01−F-02; **pendapatan diakui=F-04/F-12 bukan F-03** | **SIMPLIFY** |
| F-04 | Penerimaan bruto | `SUM(amount_applied)` berhasil non-void, pesanan tdk batal; `COALESCE(verified_at,tanggal_pembayaran)` | `pembayaran`+`pesanan` | Owner + RPT-01/RPT-02/RPT-11/RPT-13 | Siap | Pendapatan/uang diterima order | F-12 menyesuaikan refund; F-05 kas mentah; **Q-16** | **KEEP** |
| F-05 | Uang diterima | `SUM(amount_received)` berhasil non-void termasuk batal; **kas masuk bukan pendapatan** | `pembayaran` | Owner + RPT-01 + Arus Kas(kas masuk) | Siap | Kas masuk riil | **bukan pendapatan**; F-04/F-06 | **KEEP** (pisahkan pendapatan vs kas) |
| F-06 | Kembalian tunai | `SUM(change_amount)` tunai berhasil; **bukan pendapatan** | `pembayaran` | Owner + RPT-01 + Arus Kas | Sebagian | Rekonsiliasi tunai | QD-11 | **KEEP/SIMPLIFY** |
| F-07 | Pembayaran per metode | `SUM(amount_applied)` per metode berhasil non-void | `pembayaran`+`metode_pembayaran` | Owner + RPT-01 + Pendapatan + Arus Kas | Sebagian | Metode pembayaran | RPT-01 | **KEEP** (Pendapatan berdasarkan metode) |
| F-08 | Pembayaran pending | `COUNT`+`SUM(jumlah_bayar)` `menunggu` <1 jam; nominal **display-only** | `pembayaran` | Owner-ops + RPT-13 + Pembayaran | Sebagian | Piutang/attempt | F-18; **bukan pendapatan** | **SIMPLIFY**; opsional |
| F-09 | Total piutang | `SUM(max(0,total_harga−SUM(amount_applied)))` order aktif s/d akhir periode; batal→0 | `pesanan`+`pembayaran` | Owner + Pendapatan + RPT-02/RPT-03 | Sebagian | Pembayaran belum lunas | F-10 jumlah | **KEEP** |
| F-10 | Jumlah pesanan belum lunas | `COUNT` aktif piutang>0 | `pesanan`+`pembayaran` | Owner + Pendapatan + RPT-03 | Sebagian | Pelunasan | F-09 | **KEEP** (atau MERGE dgn F-09) |
| F-11 | Refund | `SUM(nominal)` `dibayarkan` non-void `paid_at`; `expired_funds`; batal; **kas keluar bukan ↓F-04** | `refunds` | Owner + RPT-01/RPT-06/RPT-11 + R-02 + Arus Kas(kas keluar) | Siap | Penyesuaian kas/refund | **R-02 duplikat** | **KEEP/MERGE→R-02** |
| F-12 | Pendapatan aktual | **F-04 − refund dibayar `paid_at`** order tdk batal; refund batal tdk ↓2x; **boleh negatif**; "sudah termasuk penyesuaian refund" (Q-33) | `pembayaran`+`refunds`+`pesanan` | Owner + Pendapatan + Laba Rugi + RPT-01/RPT-11 | Siap | Pendapatan riil | F-11 | **KEEP** (pendapatan diakui utk laba) |
| F-13 | Total pengeluaran | `SUM(jumlah)` `berlaku` non-void **otomatis+manual**; termasuk biaya tak-kembali batal | `pengeluaran` | Owner + Pengeluaran + Laba Rugi + RPT-04/RPT-11/RPT-14 + Arus Kas | Sebagian | Beban usaha | F-21 bagian; RPT-04/14 | **KEEP** |
| F-14 | Selisih Pendapatan dan Pengeluaran | **F-12 − F-13**; refund `paid_at`; **bukan laba bersih akuntansi**; label resmi P-06 | `pembayaran`+`refunds`+`pengeluaran`+`pesanan` | Owner + RPT-11 | Siap | Laba/rugi operasional | RPT-11 | **KEEP + konflik nama menu "Laba Rugi"→Owner** |
| F-15 | Collection rate | **F-04 / F-03** | `pembayaran`+`pesanan` | Owner | Sebagian | Realisasi pendapatan | F-09 | **REMOVE/SIMPLIFY** |
| F-16 | Rata-rata pembayaran per pesanan | **F-04 / COUNT(DISTINCT id_pesanan)** | `pembayaran` | Owner | Sebagian | Nilai kas/order | O-06 | **REMOVE** |
| F-17 | Rasio refund | **F-11 / F-04** | `refunds`+`pembayaran` | Owner | Sebagian | Kualitas/refund | R-01 | **SIMPLIFY/REMOVE** |
| F-18 | Percobaan kedaluwarsa | `COUNT`+`SUM(jumlah_bayar)` transfer/QRIS >1 jam; **bukan pendapatan** | `pembayaran` | Owner-ops + RPT-13 + Pembayaran | Sebagian | Retry/risiko kas | F-08; refund `expired_funds` Q-31 | **SIMPLIFY/REMOVE** dari BI keuangan |
| F-19 | Pembukaan kembali pembayaran | `COUNT` kedaluwarsa `reopened` Owner | `pembayaran`+`payment_attempt_events` | Owner-ops + RPT-13 + Audit | Sebagian | Kontrol/audit | `payment_attempt_events` | **REMOVE** dari BI keuangan (audit) |
| F-20 | Percobaan pembayaran ulang | `COUNT parent_attempt_id` + pesanan unik | `pembayaran` | Owner-ops + RPT-13 + Pembayaran | Sebagian | Retry | QD-18 | **REMOVE** dari BI keuangan |
| F-21 | Biaya aktual dari transaksi batal | `SUM(jumlah)` `berlaku` sumber batal `tidak_dapat_dikembalikan`; **bagian F-13** | `pengeluaran`+sumber | Owner + Pengeluaran + RPT-04/RPT-14 | Sebagian | Biaya sunk cost batal | **F-13**; rincian saja | **MERGE→F-13 + rincian** |
| F-22 | Kewajiban refund | `SUM(nominal)` `diajukan/disetujui` s/d akhir & belum `paid_at`; **bukan kas keluar** | `refunds` | Owner + RPT-06/RPT-11 + Refund | Siap | Komitmen refund | R-01; **bukan F-11 kas** | **KEEP** (Laba Rugi/Arus Kas catatan; kewajiban bukan kas) |

### C.3 Grup Customers C-01..C-09 (Pelanggan/kohort)

| ID | Nama KPI | Rumus | Sumber | Lokasi | Status | Manfaat | Duplikasi | Rekomendasi |
|---|---|---|---|---|---|---|---|---|
| C-01 | Pelanggan aktif | `COUNT(DISTINCT customer_id)` order valid periode | `pesanan`+`customers` | Customers + RPT-08 | Belum siap | Retensi | C-03 | **REMOVE** dari BI keuangan |
| C-02 | Pelanggan baru | first valid lifetime periode | `pesanan`+`customers` | Customers + RPT-08 | Belum siap | Akuisisi | C-03 | **REMOVE** |
| C-03 | Pelanggan berulang | **C-01−C-02** | `pesanan`+`customers` | Customers + RPT-08 | Belum siap | Retensi | C-04 | **REMOVE** |
| C-04 | Repeat rate | **C-03/C-01** | `pesanan`+`customers` | Customers + RPT-08 | Belum siap | Retensi | - | **REMOVE** |
| C-05 | Retensi kohort | kohort bulanan `customer_id`, first valid, **M+1**, "Belum final" (Q-32) | `pesanan`+`customers` | Customers + RPT-08 | Siap | Retensi | C-09 | **REMOVE** dari BI keuangan |
| C-06 | Frekuensi pesanan | order valid / `COUNT(DISTINCT customer_id)` | `pesanan` | Customers + RPT-08 | Belum siap | Frekuensi | - | **REMOVE** |
| C-07 | Nilai seumur hidup | `SUM(total_harga)` kumulatif; **nilai order bukan kas** | `pesanan`+`customers` | Customers + RPT-08 | Belum siap | Customer value | **bukan kas/laba** | **REMOVE** |
| C-08 | Pelanggan tanpa customer_id | `COUNT` null | `pesanan` | Customers | Belum siap | Kualitas data | QD-03 | **REMOVE** (audit) |
| C-09 | Ukuran kohort | `COUNT(DISTINCT customer_id)` kohort | `pesanan`+`customers` | Customers + RPT-08 | Siap | Kohort | C-05 | **REMOVE** |

### C.4 Grup Services S-01..S-09 (Layanan)

| ID | Nama KPI | Rumus | Sumber | Lokasi | Status | Manfaat | Duplikasi | Rekomendasi |
|---|---|---|---|---|---|---|---|---|
| S-01 | Jumlah baris layanan | `COUNT(id_detail_pesanan)` non-void | `detail_pesanan`+`pesanan` | Operational + RPT-07 + Pendapatan | Siap | Volume layanan | grain P-08 vs O-01 | **KEEP→Pendapatan berdasarkan layanan** (SIMPLIFY) |
| S-02 | Jumlah pesanan per layanan | `COUNT(DISTINCT id_pesanan)` per layanan | `detail_pesanan`+`pesanan` | Operational + RPT-07 | Siap | Popularitas | S-07 | **MERGE→S-07/SIMPLIFY** |
| S-03 | Total kuantitas | `SUM(jumlah)` per satuan & layanan; **satuan beda tdk digabung** | `detail_pesanan`+`pesanan` | Operational + RPT-07 + S-07 | Siap | Volume per satuan | RPT-13 salah unit sebelumnya | **KEEP (SIMPLIFY, satuan terpisah)** utk Pendapatan berdasarkan layanan |
| S-04 | Nilai bruto layanan | `SUM(subtotal)` snapshot per layanan | `detail_pesanan`+`pesanan` | RPT-07 + Pendapatan | Siap | Pendapatan per layanan | S-06 | **KEEP→Pendapatan berdasarkan layanan** |
| S-05 | Diskon dialokasikan | `SUM(alokasi_diskon)` proporsional presisi, sisa deterministik (Q-29) | `pesanan`+`detail_pesanan`+`discount_allocations` | RPT-05/RPT-07 | Sebagian | Rekonsiliasi diskon | D-07/S-09=0 | **SIMPLIFY/REMOVE** dari BI keuangan |
| S-06 | Nilai neto layanan | **S-04−S-05** | `detail_pesanan`+`pesanan` | RPT-07 + Pendapatan | Sebagian | Pendapatan per layanan | S-04−S-05 | **KEEP→Pendapatan berdasarkan layanan (SIMPLIFY)** |
| S-07 | Layanan populer | peringkat metrik eksplisit (pesanan/baris/kuantitas/nilai; default kuantitas) | `detail_pesanan`+`pesanan` | Operational + RPT-07 | Sebagian | Best seller | S-01/02/03 | **SIMPLIFY→Pendapatan per layanan** |
| S-08 | Tren layanan | `SUM(subtotal)`+`SUM(jumlah)` per periode | `detail_pesanan`+`pesanan` | Operational + RPT-07 | Siap | Tren | S-04 | **REMOVE/SIMPLIFY** |
| S-09 | Selisih alokasi diskon | `SUM(alokasi)-diskon`=0 | `pesanan`+`detail_pesanan`+`discount_allocations` | (QD rekonsiliasi) | Belum siap | Integritas diskon | D-07 | **REMOVE** dari menu; simpan check internal |

### C.5 Grup Logistics L-01..L-12 (Antar-jemput)

| ID | Nama KPI | Rumus | Sumber | Lokasi | Status | Manfaat | Duplikasi | Rekomendasi |
|---|---|---|---|---|---|---|---|---|
| L-01 | Permintaan pickup | `COUNT` landing | `antar_jemput` | Courier + RPT-09 | Siap | Volume logistik | L-02 | **REMOVE** dari BI keuangan |
| L-02 | Pickup terverifikasi | `COUNT` landing non-gagal | `antar_jemput` | Courier + RPT-09 | Siap | Kualitas | L-08 | **REMOVE** |
| L-03 | Pickup ditolak | `COUNT` `gagal` `id_kurir` null | `antar_jemput` | Courier + RPT-09 | Siap | Kualitas | L-12 | **REMOVE** |
| L-04 | Tugas pickup selesai | `COUNT` selesai `tanggal_selesai` | `antar_jemput` | Courier + RPT-09 | Siap | Throughput | L-01 | **REMOVE** |
| L-05 | Tugas pengantaran selesai | `COUNT` selesai | `antar_jemput` | Courier + RPT-09 | Siap | Throughput | - | **REMOVE** |
| L-06 | Rata-rata durasi pickup | `AVG(tanggal_selesai-jadwal)` | `antar_jemput` | Courier + RPT-09 | Sebagian | Kecepatan | - | **REMOVE** |
| L-07 | Rata-rata durasi pengantaran | `AVG(tanggal_selesai-jadwal)` | `antar_jemput` | Courier + RPT-09 | Sebagian | Kecepatan | - | **REMOVE** |
| L-08 | Konversi pickup→pesanan | `COUNT(id_pesanan)/COUNT(terverifikasi)` | `antar_jemput` | Courier + RPT-09 | Sebagian | Konversi | P-15 | **REMOVE** |
| L-09 | Distribusi wilayah | `COUNT` per kecamatan/kota | `antar_jemput`+`regions` | Courier + RPT-09 | Sebagian | Wilayah | - | **REMOVE** |
| L-10 | Biaya logistik | `SUM(jumlah)` pengeluaran otomatis berlaku sumber tugas; fallback `biaya_aktual` | `antar_jemput`+`pengeluaran` | Courier + RPT-09 + **F-13** | Sebagian | Beban logistik | **F-13**; biaya antar-jemput | **REMOVE** dari menu; biaya tetap di **Pengeluaran/F-13** |
| L-11 | Aktivitas kurir | `COUNT` per `id_kurir`; **audit bukan ranking** | `antar_jemput`+`users` | Courier + RPT-09 | Siap | Jejak | - | **REMOVE** |
| L-12 | Tugas gagal | `COUNT` `gagal` per jenis | `antar_jemput` | Courier + RPT-09 | Siap | Kualitas | L-03 | **REMOVE** |

### C.6 Grup Discounts D-01..D-07 (Diskon)

| ID | Nama KPI | Rumus | Sumber | Lokasi | Status | Manfaat | Duplikasi | Rekomendasi |
|---|---|---|---|---|---|---|---|---|
| D-01 | Jumlah pesanan diskon | `COUNT diskon>0` | `pesanan` | Owner | Siap | Diskon prevalensi | - | **SIMPLIFY/REMOVE** |
| D-02 | Total diskon | `SUM(diskon)` tidak batal/void | `pesanan` | Owner + RPT-05 | Sebagian | Kebocoran | **F-02 duplikat** | **MERGE→F-02** |
| D-03 | Diskon persentase | `COUNT`+`SUM` `tipe_diskon=persen` (P-07) | `pesanan` | Owner + RPT-05 | Sebagian | Jenis diskon | - | **REMOVE** |
| D-04 | Diskon nominal | `COUNT`+`SUM` `tipe_diskon=nominal` | `pesanan` | Owner + RPT-05 | Sebagian | Jenis diskon | - | **REMOVE** |
| D-05 | Rata-rata diskon | **D-02/D-01** | `pesanan` | Owner + RPT-05 | Siap | Rata-rata | turunan | **REMOVE** |
| D-06 | Rasio diskon | **D-02/F-01** | `pesanan` | Owner + RPT-05 | Siap | Rasio | F-02/F-01 | **REMOVE** |
| D-07 | Ketepatan alokasi diskon | `COUNT` alokasi<>diskon=0 | `pesanan`+`detail_pesanan`+`discount_allocations` | RPT-05 | Sebagian | Integritas | S-09 | **REMOVE** dari menu; check internal |

### C.7 Grup Refunds R-01..R-03 (Refund)

| ID | Nama KPI | Rumus | Sumber | Lokasi | Status | Manfaat | Duplikasi | Rekomendasi |
|---|---|---|---|---|---|---|---|---|
| R-01 | Jumlah refund | `COUNT` non-void; komitmen terpisah; kas=`dibayarkan` | `refunds` | Owner + RPT-06 | Sebagian | Volume refund | F-22 | **SIMPLIFY/REMOVE** |
| R-02 | Total refund | `SUM(nominal)` `dibayarkan` `paid_at` | `refunds` | Owner + RPT-06 | Sebagian | Refund kas | **F-11 duplikat** | **MERGE→F-11** |
| R-03 | Refund per metode | `SUM(nominal)` `dibayarkan` per metode | `refunds` | Owner + RPT-06 | Sebagian | Metode refund | F-07 | **SIMPLIFY/REMOVE** |

### C.8 Grup Data Quality QD-01..QD-20 (Kualitas data)

Semua QD berfungsi sebagai **rekonsiliasi/integritas internal**, bukan indikator keuangan untuk Owner UMKM. Rekomendasi: **REMOVE dari menu BI keuangan**; **KEEP sebagai check internal / area Audit & rekonsiliasi** (tidak menghapus data). Status: Siap/Sebagian sesuai `KpiDefinitions`. Ringkasan:

| ID | Nama | Tujuan check | Rekomendasi |
|---|---|---|---|
| QD-01 | Pembayaran berhasil tanpa `amount_applied` | pendapatan hilang | internal/REMOVE |
| QD-02 | `amount_applied<>jumlah_bayar` | bisa wajar (kembalian) | internal/REMOVE |
| QD-03 | Pesanan tanpa `customer_id` | kualitas pelanggan | REMOVE dari BI keuangan |
| QD-04 | Pengeluaran tanpa kategori master | kategori | internal |
| QD-05 | Pengeluaran otomatis tanpa sumber | duplikasi/integritas | internal |
| QD-06 | Tugas tanpa pesanan | logistik | REMOVE |
| QD-07 | Selesai tanpa `tanggal_selesai` | KPI operasional | REMOVE |
| QD-08 | Pembayaran batal tanpa refund | kewajiban refund | **internal; relevan Owner** (REVIEW) |
| QD-09 | Duplikasi pengeluaran sumber | **anti-duplikasi** | internal |
| QD-10 | Refund melebihi pembayaran | **integritas kas** | internal |
| QD-11 | Rekonsiliasi tunai `amount_received−amount_applied−change=0` | **kas** | internal; relevan Arus Kas |
| QD-12 | Kedaluwarsa diverifikasi tanpa reopen | audit pembayaran | REMOVE dari BI keuangan |
| QD-13 | Data void masuk KPI | **void** + RPT-12 | internal/audit |
| QD-14 | Pemetaan pelanggan belum ditinjau | pelanggan | REMOVE |
| QD-15 | Wilayah tidak terpetakan | logistik | REMOVE |
| QD-16 | Pengeluaran otomatis tanpa nominal/bukti | **biaya aktual** | internal |
| QD-17 | Double counting percobaan (`amount_applied>total`) | **anti-double-count** | internal |
| QD-18 | Percobaan ulang tanpa identitas/tautan | audit pembayaran | REMOVE |
| QD-19 | Status pengeluaran mengikuti sumber | **Q-12.5 status independen** | internal |
| QD-20 | Biaya aktual transaksi batal hilang | **F-21** biaya batal | internal; relevan Owner |

**Ringkasan KPI:** total **95**. Relevan **KEEP** inti keuangan (mis. F-04,F-05,F-07,F-09,F-10,F-11/F-12/F-13/F-14,F-22,F-06, pendapatan per layanan S-01/03/04/06) ~12–16; **SIMPLIFY** ~10; **MERGE** ~8 (F-02/D-02; F-11/R-02; F-21→F-13; D-07/S-09→check; S-02→S-07; F-12/F-14 rekonsiliasi; dll.); **REMOVE dari menu BI keuangan** (tetap di modul/audit/operasional & data tetap ada) ~50+; **REVIEW** ~5 (nama Laba Rugi/margin/Arus Kas/saldo kas/pengeluaran rutin + QD-08/QD-20 + pembulatan). **Tidak ada KPI yang dihapus pada audit.**

---

## D. Report Audit Matrix — seluruh 14 laporan (RPT-01..RPT-14) → 6 menu

`ReportDefinitionCatalog`. Semua punya filter periode (`daily/weekly/monthly/yearly/custom` + `from/to`), drill-down, ekspor PDF+XLSX (owner/admin `bi.export`), `definitions`, `access`, KPI link. **kind**: financial/operational/customer/audit.

| ID | Nama | Tujuan bisnis (saat ini) | KPI | Kind | Drilldown | Ekspor | Pemetaan → menu baru | Rekomendasi |
|---|---|---|---|---|---|---|---|---|
| RPT-01 | Laporan Uang Aktual | Penerimaan bruto/tunai/transfer/QRIS/DP/pelunasan/refund/neto; `amount_applied`; `paid_at`; kembalian info | F-04,F-05,F-06,F-07,F-11,F-12 | financial | pembayaran,refund | PDF+XLSX | **Pendapatan** + **Arus Kas** + **Laporan→Pendapatan/Arus Kas** | **KEEP/SIMPLIFY**; overlap RPT-02/RPT-11 |
| RPT-02 | Laporan Nilai Pesanan | Nilai bruto/diskon/neto/pembayaran/DP/sisa tagihan/status lunas; order `tanggal_masuk` vs pembayaran | F-01,F-02,F-03,F-04,F-09 | financial | pesanan | PDF+XLSX | **Pendapatan** + **Laporan→Pendapatan** | **KEEP/SIMPLIFY**; pisahkan piutang→RPT-03 |
| RPT-03 | Laporan Piutang | Total piutang, jumlah belum lunas, sisa tagihan/order; pending/cancel/kedaluwarsa tdk kurangi; refund tdk nambah | F-09,F-10 | financial | pesanan,pembayaran | PDF+XLSX | **Pendapatan (belum lunas)** + **Laporan** | **KEEP** |
| RPT-04 | Laporan Pengeluaran | Total pengeluaran per kategori/tanggal/jenis/sumber/status; berlaku vs dibatalkan; F-21 bukan pengurang | F-13,F-21 | financial | pengeluaran,transaksi_sumber | PDF+XLSX | **Pengeluaran** + **Laporan→Pengeluaran** | **KEEP/SIMPLIFY**; **MERGE dgn RPT-14** |
| RPT-05 | Laporan Diskon | Pesanan diskon/total/jenis/sebelum-sesudah/alokasi baris; alokasi=diskon | D-01,D-02,D-03,D-04,D-05,S-05 | financial | pesanan,baris_layanan | PDF+XLSX | (tidak ada menu diskon) → rincian **Pendapatan** | **SIMPLIFY→detail**; **REMOVE** dari 6 menu (data tetap) |
| RPT-06 | Laporan Refund | Jumlah/nominal/metode/`paid_at`/order; semua refund batal; `expired_funds`; F-22 komitmen | R-01,R-02,F-11,F-22 | financial | refund | PDF+XLSX | **Pendapatan** + **Arus Kas** + **Laporan**; refund dalam pendapatan/laba | **KEEP/SIMPLIFY** |
| RPT-07 | Laporan Layanan | Pesanan/baris/kuantitas/bruto/neto/tren per layanan; satuan beda tdk digabung | O-01,S-01,S-03,S-04,S-05,S-06 | operational | baris_layanan | PDF+XLSX | **Pendapatan berdasarkan layanan** + **Laporan** | **KEEP** (fokus pendapatan per layanan) |
| RPT-08 | Laporan Pelanggan | Pelanggan aktif/baru/berulang/frekuensi/nilai/kohort; kohort M+1 | C-01..C-07 | customer | pelanggan,pesanan | PDF+XLSX | **tidak ada menu** | **REMOVE** dari BI keuangan (data pelanggan tetap) |
| RPT-09 | Laporan Logistik | Pickup/antar/status/durasi/wilayah/konversi/biaya; kurir audit | L-04,L-05,L-06,L-07,L-08,L-10,L-12 | operational | tugas | PDF+XLSX | **tidak ada menu**; biaya→**Pengeluaran/F-13** | **REMOVE**; biaya logistik tetap di Pengeluaran |
| RPT-10 | Laporan Operasional | Pesanan masuk/selesai/batal/antrean/WIP/ketepatan; siap_diambil sub-status | O-01,O-02,O-03,O-04,O-08,O-09,O-11,O-12 | operational | pesanan | PDF+XLSX | **tidak ada menu** | **REMOVE** dari BI keuangan |
| RPT-11 | Laporan Selisih | Pendapatan aktual/refund/pengeluaran + **Selisih Pendapatan dan Pengeluaran** (F-12−F-13); F-05 kas; F-04 batal; F-22; **bukan laba akuntansi**; label P-06 | F-04,F-11,F-12,F-13,F-14,F-22 | financial | komponen | PDF+XLSX | **Laba Rugi** + **Laporan→Laba Rugi** | **KEEP + konflik nama/margin→Owner** |
| RPT-12 | Laporan Audit Data Void | Pesanan/pembayaran/pengeluaran/refund/tugas void; void_at Asia/Jakarta; tdk KPI aktif | QD-13 | audit | data_void | PDF+XLSX | **tidak ada menu** → audit internal | **REMOVE** dari 6 menu (simpan audit) |
| RPT-13 | Laporan Percobaan Pembayaran | Pending/sisa waktu/kedaluwarsa/ulang/reopen; **count vs rupiah terpisah**; display-only; F-04 dasar | F-08,F-18,F-19,F-20,F-04 | financial | percobaan,riwayat,audit | PDF+XLSX | **Pendapatan** (rincian) + audit | **SIMPLIFY→detail**; **REMOVE** dari 6 menu inti |
| RPT-14 | Laporan Status Pengeluaran | Berlaku/dibatalkan; biaya benar-benar dikeluarkan; status sumber; independen; tak-kembali tetap berlaku | F-13,F-21 | financial | pengeluaran,transaksi_sumber | PDF+XLSX | **Pengeluaran** + **Laporan→Pengeluaran** | **MERGE→RPT-04** |

**Ringkasan laporan:** total **14**. KEEP/SIMPLIFY inti keuangan: RPT-01,02,03,04,06,07,11. REMOVE dari menu 6: RPT-05,08,09,10,12,13,14 (data & ekspor lama tidak dihapus; sebagian MERGE RPT-14→RPT-04; SIMPLIFY RPT-13→detail). **Laporan baru dibutuhkan:** **Laporan Arus Kas** (tidak ada); **Laporan Laba Rugi** formal + **margin** + **perbandingan antarperiode** bila Owner setuju nama "Laba Rugi"; **Laporan Pengeluaran Rutin vs Tidak Rutin** hanya bila data mendukung (tidak ada sekarang); **Laporan Saldo Kas/Rekonsiliasi Kas** bila saldo kas dikelola. **Tidak ada laporan yang dihapus pada audit.**

---

## E. Financial Logic Audit

Prinsip keras Owner yang **wajib dipertahankan** (verifikasi kode + keputusan): (1) seluruh komponen pengeluaran tercatat; (2) pengeluaran bernominal dari sistem **otomatis**; (3) operasional tanpa nominal sistem via **form Owner/Admin**; (4) **tidak ada double counting** otomatis vs manual; (5) **riwayat koreksi tetap tertelusuri**; (6) **data historis tidak dihapus** karena simplifikasi; (7) **role & permission tetap**. **Pisahkan:** pendapatan diakui ≠ kas diterima; piutang pelanggan; beban/pengeluaran; uang keluar; saldo kas; laba/rugi. **Jangan** menyamakan pendapatan dgn kas atau laba dgn saldo kas. **Tidak mengubah** kebijakan pengakuan pendapatan/beban/refund/koreksi tanpa keputusan Owner.

### E.1 Pendapatan (revenue recognition) — diperiksa di `KpiSnapshot`, `KpiDefinitions`, `OrderService`, `PaymentAttemptService`, `ReportDefinitionCatalog`

- **Diakui** = `SUM(amount_applied)` pembayaran **berhasil** non-void; pesanan **dibatalkan dikeluarkan** (Q-16); tanggal `COALESCE(verified_at,tanggal_pembayaran)`; **F-04**; refund **tidak mengurangi F-04**; **F-12 = F-04 − refund `paid_at`** (refund order batal tdk ↓2x; boleh negatif; Q-33); **kas diterima F-05 terpisah**; kembalian F-06 bukan pendapatan; **pending F-08 & kedaluwarsa F-18 bukan pendapatan & tdk kurangi piutang**; **cap `amount_applied ≤ total_harga`**, satu attempt dihitung sekali, **tidak double count**, idempotency; `menunggu/dibatalkan/kedaluwarsa` tdk dihitung; verifikasi role (Karyawan hanya catat; Owner/Admin verifikasi); **reopen hanya Owner + alasan + audit**; **refund `expired_funds`** kelas khusus + bukti + `verified_amount` Owner (Q-31); **order value** F-01/F-02/F-03 **bukan** kas/laba. **Nilai order vs kas order-level dipisah.** **Piutang F-09** `max(0,total_harga−SUM(amount_applied))` order aktif s/d akhir; **pesanan batal piutang=0**; pending/kedaluwarsa tdk kurangi; **refund tdk nambah piutang**; **F-10** count. **Pendapatan per metode F-07**; **per layanan S-01..S-06** (snapshot; satuan beda tdk digabung; diskon dialokasi presisi deterministik Q-29; alokasi=diskon D-07/S-09=0); **diskon F-02/D-*** **bukan** kas. **Layanan revenue grain** `detail_pesanan`, order grain `pesanan` (P-01/P-08) tdk dijumlahkan.
- **Pengakuan order:** order multi-layanan (P-01); batal hanya `menunggu` (P-04); void order tdk KPI/revenue (P-16); `selesai` perlu bukti serah terima + `completed_at/by` (P-18/Q-34); legacy tdk di-restate (Q-36); status F-04 tdk di-restate periode asal (Q-33).
- **Risiko/kesalahan potensial:** (a) **nama pendapatan** — F-03 (nilai order) vs F-04 (kas) vs F-12 (setelah refund); Owner target "pendapatan" harus dipetakan eksplisit ke **F-12** (atau F-04) agar tidak salah; (b) **F-08/F-18 nominal display-only** jangan dijumlahkan ke pendapatan; (c) **refund** memakai `paid_at` bukan `approved_at`; (d) **`expired_funds`** dana masuk lalu keluar — pastikan F-05/F-11/F-12 konsisten; (e) **QD-01/QD-02/QD-17** kualitas data; (f) **rounding** `BiNumberService::money` 2dp + alokasi diskon deterministik; metode pembulatan akhir **tidak diverifikasi baris-per-baris**; (g) **periode** filter konsisten `BiPeriodService`; (h) **timezone** Asia/Jakarta. **Kebijakan tidak diubah.**

### E.2 Pengeluaran (expenses) — `Pengeluaran`, `ExpenseService`, `LogisticsService`, `PengeluaranController`, P-13/Q-12.5

- `pengeluaran` semua komponen usaha; **nominal aktual saja**; `berlaku` vs `dibatalkan` **independen** dari sumber; **total F-13 hanya `berlaku` non-void**; **otomatis + manual**; anti-duplikasi `duplicate_key` + `source_type`+`source_id`+`komponen`; **tidak ada catatan ganda otomatis vs manual**; **riwayat status `expense_status_histories`**; **audit `bi_audit_trails`**; **koreksi** (status/void, bukti); sumber antar-jemput/task, biaya aktual; **`tidak_dapat_dikembalikan`**; `biaya_benar_dikeluarkan`; **pembatalan hanya bila biaya belum dikeluarkan**; **biaya sudah dikeluarkan & tak-kembali tetap `berlaku`, nominal aktual, masuk F-13 & F-14** (F-21 rincian, **bukan pengurang**); kategori `expense_categories`; bukti `bukti_biaya`; pelaku/waktu/alasan; **kurir lapor; Owner/Admin `finance.manage` tetapkan biaya dikeluarkan**; bukti nota/kuitansi/transfer. **Layanan bahan/listrik/operasional dll tercatat sebagai pengeluaran manual bila tak ada nominal sistem.**
- **Pencatatan otomatis** saat task selesai; **manual** Owner/Admin; **duplikat ditolak**; `jumlah` `min:0` (temuan lama F-21; sarankan `>0` nanti Owner); **kas keluar ≠ beban** selalu (mis. biaya tak-kembali; refund kas keluar bukan beban kembali; pending pembayaran bukan kas).
- **Risiko:** pengeluaran rutin vs tidak rutin **tidak didukung**; **tidak ada `is_recurring`**; **tidak ada saldo kas**; kategori beban belum diklasifikasi beban pokok vs operasional; QD-04/05/09/16/19/20 kualitas data. **Tidak mengubah kebijakan.**

### E.3 Laba / Rugi (profit & loss)

- **Implementasi existing:** **F-14 "Selisih Pendapatan dan Pengeluaran" = F-12 − F-13**; **bukan laba bersih akuntansi**; RPT-11 "Laporan Selisih"; **label resmi P-06 melarang "Laba Bersih"**; pendapatan **F-12**; beban **F-13**; **tidak ada margin keuntungan KPI**; **tidak ada perbandingan antarperiode khusus laba** di luar filter `compare`/`previous_*`; **tidak ada "Total beban usaha" klasifikasi** (hanya kategori pengeluaran); **tidak ada COGS/laba kotor**; **tidak ada menu "Laba Rugi"**; **F-22 kewajiban refund bukan kurangi laba**; **pending bukan**; **F-05 kas bukan laba**; **C-07 nilai pelanggan bukan laba**; **L-10 biaya logistik** sudah di F-13.
- **Konflik:** Direktif baru Owner menamai menu **"Laba Rugi"** + laba/rugi + **margin** + **perbandingan antarperiode**. Berbeda dengan **P-06** (label "Selisih Pendapatan dan Pengeluaran", bukan "Laba Bersih"). **Tidak boleh rename/membuat laba akuntansi tanpa keputusan Owner** karena **mengubah kebijakan pengakuan pendapatan/beban**. Masuk **J**.
- **Rumus yang *bisa* dipakai bila Owner setuju (tidak diimplementasikan):** Laba/Rugi operasional = **F-12 − F-13** (=F-14); Margin = **(F-12 − F-13)/F-12 ×100%** (atau definisi Owner; F-12=0→N/A); Perbandingan antarperiode = periode ini vs `previous_*`; **tetap bukan laba bersih akuntansi** kecuali Owner menetapkan beban lengkap/COGS/ppn/tax/aset/dll. **Saat ini tidak dihitung.**

### E.4 Arus Kas (cash flow)

- **Ada komponen:** kas masuk **F-05** & **F-04**; kas keluar **F-11 refund** & **F-13 pengeluaran**; kembalian **F-06**; **QD-11 rekonsiliasi tunai `amount_received−amount_applied−change=0`**; **F-07 per metode**; **`payment_reconciliations`** + `PaymentReconciliation` model + `PaymentReconciliation` **tabel** (rekonsiliasi pembayaran; UAT/seeder) **namun tidak ada endpoint/UI khusus & tidak terpakai KPI**; F-08/F-18 pending tdk kas; **kewajiban F-22 bukan kas keluar**; pembayaran batal→refund kas keluar `paid_at`.
- **Tidak ada:** **menu Arus Kas**; **saldo kas**; **opening balance/saldo awal**; **tabel kas/bank**; **arus kas per periode** (net cash flow = kas masuk − kas keluar); **rekonsiliasi sumber pembayaran penuh sebagai fitur**; **Laporan Arus Kas**; ekspor arus kas. **"Rekonsiliasi sumber pembayaran apabila didukung implementasi"** → **sebagian didukung** (`payment_reconciliations`, QD-11, F-07, audit) tetapi **tidak lengkap sebagai menu**.
- **Rumus yang *bisa* disusun dari data bila Owner setuju (tidak diimplementasikan):** Uang masuk = **F-05/F-04** (non-void berhasil); Uang keluar = **F-11 + F-13** (+ lain bila ada); Saldo kas = **saldo awal + kas masuk − kas keluar**; tetap **pisahkan kas vs pendapatan vs piutang vs kewajiban**; **QD-11** check. **Tidak dihitung saat ini karena saldo awal & definisi kas bank belum ada.** **Kebijakan kas tidak diubah; keputusan Owner diperlukan.**

### E.5 Risiko kesalahan perhitungan keuangan (temuan)

1. **Nama pendapatan/laba ambigu** (F-01/F-03/F-04/F-05/F-12 vs "Laba Bersih"/"Laba Rugi") → salah komunikasi Owner. **Mitigasi: label resmi; keputusan Owner.**
2. **Kas vs pendapatan vs piutang vs kewajiban vs saldo kas** sering tertukar → **pisahkan**; jangan jumlahkan F-08/F-18/F-22 ke pendapatan; jangan bandingkan laba vs saldo kas. **Sudah benar di kode.**
3. **Refund policy kompleks** (`paid_at`, `expired_funds`, order batal, bukti, void, cap, no-double) → risiko salah baca; **sudah ditangani** tetapi perlu rekonsiliasi berkala + **QD-10/QD-08**.
4. **Pengeluaran batal & biaya tak-kembali (Q-12.5)** → risiko understate beban; **F-21** + `tidak_dapat_dikembalikan` + status independen + anti-duplikasi + bukti; **QD-19/QD-20**; kebijakan sebelum rilis Owner.
5. **Double counting pembayaran** (`amount_applied` vs `amount_received` vs `jumlah_bayar`, retry, expired, reopen, cash change, two success attempts) → **cap, satu attempt sekali, idempotency, QD-01/02/11/17/18**; **sudah ditangani**; tetap verifikasi data DB (tidak dilakukan read-only).
6. **Data void/koreksi** → hard delete vs void; **void tdk KPI/revenue**; RPT-12; **riwayat koreksi**; **tidak ada hard delete keuangan**; **legacy tdk restate**.
7. **Anti-duplikasi pengeluaran** otomatis vs manual → `duplicate_key`, source; **QD-09/QD-05**; sudah ditangani.
8. **Periode/timezone** → Asia/Jakarta, inklusif, minggu Senin–Minggu, basis tanggal per KPI (order `tanggal_masuk`, pembayaran `verified_at/tanggal`, refund `paid_at`, pengeluaran `tanggal`, void `void_at`); **rekonsiliasi s/d akhir periode F-09/F-22**; **tidak di-assume live**.
9. **Rounding** → `money` 2dp + alokasi diskon presisi deterministik; **metode pembulatan akhir perlu verifikasi/test Owner**; RPT-13 unit split.
10. **Data readiness/historical** → `BI_DATA_READINESS_AUDIT` temuan lama; **backfill belum eksekusi**; **DB produksi tidak diperiksa**; **legacy read-only**; **duplikasi data historis** tidak dibuktikan; **QD kualitas**.
11. **Margin & total beban** tidak ada → **gap**, perlu Owner.
12. **Saldo kas/arus kas** tidak ada → **gap**, perlu Owner.
13. **Pengeluaran rutin** tidak ada → **gap**, perlu Owner.
14. **Periode pengeluaran vs kas** dsb; **Laba Rugi periode sama** F-12/F-13 `periode yang sama`; **F-14 = F-12 − F-13**; **margin menunggu definisi**.

---

## F. Data Source & Dependency Map

Per menu target. (API `/api/v2/...`, permission server-side; tidak mengubah API.)

### F.1 Dashboard Keuangan (saat ini Dashboard Owner `/bi/v2/dashboard`)
- **API:** `/api/v2/bi/dashboard/owner` (`BiDashboardController::owner`, `bi.dashboard.view`+`bi.finance.view`); `/api/v2/kpi`, `/api/v2/kpi/definitions`, `/api/v2/kpi/{code}`, `/api/v2/kpi/finance`; `/api/v2/reports...`.
- **KPI inti:** F-04,F-12,F-13,F-14 (+F-05,F-09,F-10,F-11,F-22,F-07; pendapatan per layanan S-*). **Tabel:** `pembayaran`,`pesanan`,`detail_pesanan`,`refunds`,`pengeluaran`,`metode_pembayaran`,`expense_categories`,`pesanan` status. **Periode `BiPeriodService`.**
- **Catatan:** **tidak ada chart**; kartu+tabel+breakdown. **Dashboard Operasional/Kurir tidak target** untuk versi simplified. **Arus Kas/Laba Rugi belum sebagai blok terpisah.**

### F.2 Pendapatan
- **API:** `/api/v2/payments*`, `/api/v2/payments/attempts*`, `/api/v2/refunds*` (data sumber), `/api/v2/reports/RPT-01|02|03|06|07`, `/api/v2/kpi*`; order `/api/v2/orders*`.
- **KPI:** F-01,F-02,F-03,F-04,F-05,F-06,F-07,F-09,F-10,F-11,F-12,F-22,S-01,S-02,S-03,S-04,S-05,S-06,S-07,S-08,F-08/F-18 (display),D-*. **Tabel:** `pembayaran`,`payment_attempt_events`,`payment_reconciliations`,`refunds`,`refund_events`,`pesanan`,`detail_pesanan`,`metode_pembayaran`,`layanan`,`discount_allocations`. **Lunas/belum lunas** F-09/F-10 + RPT-03. **Pencatatan** di modul pesanan/pembayaran (bukan BI). 

### F.3 Pengeluaran
- **API:** `/api/v2/expenses`, `/api/v2/expenses/{id}`, `.../status`, `.../history`, `/api/v2/expense-categories`, `.../restore`; `/api/v2/reports/RPT-04|RPT-14`, `/api/v2/kpi` F-13/F-21. **`bi.expenses.*`, `bi.expense-categories.manage`, `finance.manage`.**
- **KPI:** F-13,F-21 (+QD-04/05/09/16/19/20). **Tabel:** `pengeluaran`,`expense_categories`,`expense_status_histories`,`bi_audit_trails`, sumber `antar_jemput`,`pesanan`,`logistics`,`users`. **Otomatis+manual; anti-duplikasi; status independen; kategori; riwayat.** **Pengeluaran rutin tidak ada.**

### F.4 Laba Rugi (saat ini RPT-11/F-14)
- **API:** `/api/v2/kpi` F-12,F-13,F-14 (+F-04,F-11,F-22), `/api/v2/reports/RPT-11`. **Tabel:** `pembayaran`,`refunds`,`pengeluaran`,`pesanan`. **Pendapatan F-12; beban F-13; hasil F-14; margin tidak ada; perbandingan `compare`+`previous_*`.** **Konflik nama P-06 vs Owner baru → J.**

### F.5 Arus Kas (tidak ada menu; data tersebar)
- **Data:** kas masuk `pembayaran` (`amount_received`,`amount_applied`,`change_amount`,`verified_at`,status) F-04/F-05/F-06; kas keluar `refunds.paid_at` F-11 + `pengeluaran.jumlah` F-13; rekonsiliasi `payment_reconciliations` + QD-11 + F-07; void; **tidak ada saldo kas/opening balance/tabel kas**; **tidak ada `/api/v2/cash*`/`/arus-kas`.** **Perlu Owner + implementasi setelah persetujuan.**

### F.6 Laporan (`/bi/v2/reports`, `/bi/v2/exports`)
- **API:** `/api/v2/reports`, `/api/v2/reports/definitions`, `/api/v2/reports/{report}`, `.../drilldown`, `.../export`, `/api/v2/exports...`; ekspor PDF+XLSX; `bi.reports.view`, `bi.reports.operational.view`, `bi.finance.view`, `bi.export`. **14 laporan** peta D; **Laporan Arus Kas belum**; **Laba Rugi formal/margin belum** (RPT-11 terdekat). **Filter periode konsisten.**

---

## G. Target BI Structure (pemetaan implementasi lama → 6 menu Owner)

Target enam menu (direktif). Pemetaan **rekomendasi**, tidak diimplementasi.

| Menu baru | Kebutuhan Owner | Implementasi lama terkait | Pemetaan KPI/laporan | Status |
|---|---|---|---|---|
| **1. Dashboard Keuangan** | Ringkasan; pendapatan; pengeluaran; laba/rugi; indikator utama; grafik relevan | Dashboard Owner `/bi/v2/dashboard`; (excl. Operational/Courier) | F-04/F-12 pendapatan; F-13 pengeluaran; F-14 laba/rugi; F-05 kas; F-09/F-10 piutang; F-11 refund; F-22 kewajiban; F-07 metode; periode `compare`; **grafik belum ada** | **Sebagian** (kartu/tabel, no chart; menu ekstra) |
| **2. Pendapatan** | Catat & analisis; per periode; per layanan; per metode; lunas/belum lunas; riwayat | Pembayaran, Attempts, PaymentHistory, Refunds(view), RPT-01/02/03/06/07/13, F-*, S-*; data order/payment | F-04/F-12/F-05/F-07; S-01/03/04/06; F-09/F-10; F-11; riwayat `pembayaran`+events; **RPT-01/02/03/06/07** | **Sebagian–Siap** (keuangan kuat; menu simplified belum) |
| **3. Pengeluaran** | Catat semua; otomatis; manual Owner/Admin; kategori; riwayat/analisis; rutin & tidak rutin jika data | `/bi/v2/expenses`, RPT-04, RPT-14, F-13, F-21 | F-13/F-21; kategori; otomatis+manual; status; riwayat; **rutin tidak ada**; merge RPT-14→RPT-04 | **Sebagian** |
| **4. Laba Rugi** | Pendapatan diakui; total beban; laba/rugi; margin; perbandingan antarperiode | F-14 + RPT-11 (label "Selisih Pendapatan dan Pengeluaran"); `compare` | F-12 pendapatan; F-13 beban; F-14 hasil; **margin tidak ada**; **nama konflik P-06 vs Owner → J**; total beban tidak klasifikasi | **Sebagian + konflik** |
| **5. Arus Kas** | Uang masuk; uang keluar; saldo kas; pergerakan periode; rekonsiliasi sumber bila didukung | F-04/F-05/F-06/F-11/F-13 + `payment_reconciliations`+QD-11; **tidak ada menu** | **saldo kas/opening/arus periode tidak ada**; rekonsiliasi sebagian; kas masuk F-05/F-04; kas keluar F-11+F-13 | **Gap** |
| **6. Laporan** | Laporan pendapatan; pengeluaran; laba rugi; arus kas; filter periode; ekspor bila didukung | `/bi/v2/reports` RPT-01..14 + `/bi/v2/exports` PDF+XLSX; drilldown | Laporan pendapatan RPT-01/02/03/07; pengeluaran RPT-04; laba rugi RPT-11; **arus kas belum**; filter+ekspor; menu lama luar → REMOVE | **Sebagian** |

**Tidak dipertahankan dalam 6 menu (data tetap, hanya keluar menu):** Dashboard Operasional, Dashboard Kurir, Laporan Operasional, RPT-08/09/10, pelanggan/region/logistik KPIs, diskon berlapis, void audit RPT-12, RPT-13, RPT-05, RPT-14(merge), audit trail (bisa audit internal), customer/region modules. **Tidak ada data dihapus.**

---

## H. Gap Analysis (kebutuhan baru vs implementasi lama)

### H.1 Terhadap target 6 menu
| Kebutuhan Owner | Status | Keterangan |
|---|---|---|
| 6 menu sederhana | **Belum** | 12 bagian saat ini; operasional/kurir/pelanggan/region/audit ekstra |
| Dashboard Keuangan + indikator + grafik relevan | **Sebagian** | kartu+tabel; **tidak ada grafik** |
| Pendapatan: periode/layanan/metode; lunas & belum lunas; riwayat | **Sebagian–Siap** | backend kuat; navigasi simplified belum; sumber pendapatan terpisah order/kas |
| Pengeluaran semua komponen; otomatis; manual; kategori; riwayat/analisis | **Sebagian** | kuat; **tidak ada pengeluaran rutin**; klasifikasi beban belum |
| Pengeluaran rutin & tidak rutin "apabila data mendukung" | **Tidak tersedia** | tidak ada `is_recurring`/recurring expense |
| Laba Rugi: pendapatan; total beban; hasil; **margin**; **perbandingan** | **Sebagian + konflik** | F-14 (F-12−F-13) ada; **margin tidak ada**; **nama "Laba Rugi" vs P-06 "Selisih"→Owner**; **total beban tidak klasifikasi**; bukan laba akuntansi |
| **Arus Kas**: uang masuk; uang keluar; **saldo kas**; pergerakan periode; rekonsiliasi sumber | **Gap** | komponen kas ada; **tidak ada saldo kas/opening/tabel kas/menu**; rekonsiliasi `payment_reconciliations`+QD-11 sebagian; **tidak ada Laporan Arus Kas** |
| Laporan: pendapatan; pengeluaran; laba rugi; **arus kas**; filter periode; ekspor | **Sebagian** | 14 laporan + PDF/XLSX; **Laporan Arus Kas belum**; Laba Rugi=RPT-11 (nama konflik); pengeluaran RPT-04/14; pendapatan RPT-01/02/03/07 |

### H.2 Aturan keuangan wajib — status
Semua 7 aturan (§7 direktif) **terpenuhi & dipertahankan**; pisahkan pendapatan diakui/kas diterima/piutang/beban/kas keluar/saldo kas/laba — **saldo kas** belum ditampilkan (gap); **laba vs saldo kas dipisah**. **Kebijakan pengakuan pendapatan/beban/refund/koreksi tidak diubah.**

---

## I. Simplification Proposal

Rekomendasi **advisory**; **tidak diimplementasikan**; **tidak menghapus data/KPI/laporan** tanpa persetujuan Owner; **riwayat koreksi & data historis tetap**; role/permission tetap.

### I.1 Fitur — KEEP / SIMPLIFY / MERGE / REMOVE
| Fitur | Rekomendasi | Alasan bisnis |
|---|---|---|
| Inti keuangan F-04/F-12/F-13/F-14 + F-05/F-07/F-09/F-10/F-11/F-22 | **KEEP** | Owner butuh pendapatan/kas/piutang/refund/pengeluaran/laba; UMKM sederhana |
| Pendapatan per layanan & per metode | **KEEP** | eksplisit direktif |
| Pengeluaran otomatis + manual + kategori + status + riwayat + anti-duplikasi + bukti | **KEEP** | wajib keuangan; integritas |
| Refund Owner + evidence + `expired_funds` + no-double + void | **KEEP** | kas & laba benar |
| Void/soft-delete + koreksi + audit trail + RPT-12 | **KEEP** (bisa dari menu) | data historis & riwayat; jangan hard delete |
| Dashboard Owner → Dashboard Keuangan saja | **SIMPLIFY** | fokus keuangan UMKM |
| 12 menu → 6 menu | **SIMPLIFY** | target Owner |
| 95 KPI → set keuangan inti (+sisa di audit internal) | **SIMPLIFY** | tidak memaksa 95 |
| 14 laporan → 6 laporan inti (Pendapatan/Pengeluaran/Laba Rugi/Arus Kas + format) | **SIMPLIFY** | target Laporan |
| Label `Selisih Pendapatan dan Pengeluaran` vs `Laba Rugi` | **REVIEW→Owner** | konflik P-06; **jangan rename diam-diam** |
| KPI diskon berlapis D-01..D-07 + S-05 + F-02/D-02 | **MERGE→total diskon + rincian** | duplikasi; diskon bukan fokus Owner utama |
| F-02 & D-02 | **MERGE** | total diskon sama |
| F-11 & R-02 | **MERGE→F-11** | total refund sama |
| F-21 → rincian F-13 | **MERGE** | F-21 bagian F-13, bukan pengurang |
| RPT-04 + RPT-14 | **MERGE** | pengeluaran sama |
| RPT-01 + RPT-02 + RPT-11 overlap | **SIMPLIFY** | pendapatan/selisih duplikasi |
| RPT-05 diskon | **SIMPLIFY→detail** / **REMOVE menu** | diskon bukan menu; data tetap |
| RPT-13 percobaan | **SIMPLIFY→detail** / **REMOVE menu** | bukan fokus Owner; count vs rupiah rapi |
| QD-* | **REMOVE menu; KEEP internal check** | kualitas data, bukan KPI Owner |
| Operasional O-*, Logistik L-*, Pelanggan C-* | **REMOVE dari BI keuangan** | di luar scope; modul/data tetap |
| Dashboard Operasional & Kurir | **REMOVE dari BI simplified** | operasional, bukan keuangan |
| RPT-08/09/10/12 | **REMOVE menu** | operasional/pelanggan/logistik/void audit |
| Ekspor | **KEEP** | laporan ekspor PDF/XLSX sudah didukung |
| Periode filter | **KEEP** | Asia/Jakarta, inklusif, compare |
| Role & permission | **KEEP** | §7 + server-side |
| **Arus Kas menu + saldo kas** | **GAP→Owner; tidak ada sekarang** | target Owner menyebut; data saldo belum ada |
| **Margin keuntungan** | **GAP→Owner; tidak ada** | target Owner menyebut; definisi perlu |
| **Pengeluaran rutin** | **REVIEW→Owner; tidak ada** | hanya bila data mendukung |
| Chart/grafik keuangan | **GAP→Owner; tidak ada** | target Owner menyebut; sekarang kartu/tabel |

**Prinsip:** simplifikasi **UI/KPI/laporan**, **bukan** menghapus riwayat koreksi, data historis, pengeluaran, refund, pembayaran, void, atau audit; **tidak** memaksa penyamaan pendapatan=kas=laba=saldo.

---

## J. Risks & Required Owner Decisions

### J.1 Risiko
1. **Penamaan laba konflik:** P-06 vs direktif baru "Laba Rugi". Salah label → Owner kira laba akuntansi. F-14 eksplisit "bukan laba bersih akuntansi". 
2. **Margin tidak ada.** 
3. **Arus Kas/saldo kas tidak ada.** Saldo awal & sumber kas/bank tidak diketahui. 
4. **Total beban usaha tidak diklasifikasi** (beban pokok vs operasional; tidak ada COGS). 
5. **Kas vs pendapatan vs piutang vs kewajiban vs saldo kas** tertukar. 
6. **Refund kompleks** (paid_at, expired_funds, order batal, bukti, cap, no-double, void). 
7. **Pengeluaran batal & biaya tak-kembali** (Q-12.5) understate beban bila salah. 
8. **Anti-duplikasi otomatis vs manual.** 
9. **Void/koreksi vs data historis.** 
10. **Rounding & precision.** Metode pembulatan akhir perlu verifikasi. 
11. **Periode/timezone & basis tanggal** per KPI. 
12. **Data readiness / legacy / backfill** tidak dieksekusi; **DB produksi tidak diperiksa**; duplikasi data historis tidak dibuktikan. 
13. **Regression UAT historis** tidak di-re-run (read-only). 
14. **Pengeluaran rutin** tidak ada. 
15. **Tidak ada grafik**. 
16. **Filter `required` vs default** laporan perlu konsistensi. 
17. **Role/permission simplified** tetap server-side. 
18. **Hapus KPI/laporan tidak boleh diam-diam;** data historis tetap.

### J.2 Keputusan Owner yang diperlukan (menunggu persetujuan; tidak diasumsikan)
1. **Setujui 6 menu** & pemetaan §G + simplifikasi §I (termasuk **REMOVE dari menu** vs tetap audit). 
2. **Nama menu Laba Rugi:** apakah mengganti label P-06 "Selisih Pendapatan dan Pengeluaran"? **Setujui/beri label**; jika tidak, pakai nama menu "Laba Rugi" tetapi KPI tetap label Selisih. 
3. **Definisi laba:** operasional **F-12−F-13** (=F-14) atau **laba bersih akuntansi**? **Tidak boleh diubah tanpa Owner.** 
4. **Margin keuntungan:** formula (mis. (F-12−F-13)/F-12) + denominator + N/A bila F-12=0 + basis; apakah "margin" diinginkan karena saat ini tidak ada? 
5. **Perbandingan antarperiode:** basis (`previous_*`), periode sama-length, %Δ; laba periode ini vs sebelumnya. 
6. **Total beban usaha:** klasifikasi kategori; apakah COGS/laba kotor dibutuhkan atau cukup total pengeluaran operasional? 
7. **Arus Kas:** setujui menu; **definisi kas**; **sumber kas** (tunai/bank/QRIS/transfer; apakah `amount_applied` vs `amount_received`; kembalian); **saldo awal/opening balance**; apakah **tabel kas/bank** baru dibutuhkan; **rekonsiliasi sumber** scope; net cash flow. 
8. **Saldo kas:** apakah dihitung & ditampilkan? Butuh saldo awal + semua kas masuk/keluar; saat ini tidak ada. 
9. **Pengeluaran rutin vs tidak rutin:** apakah ditambahkan? Butuh field `is_recurring`/kategori; hanya bila data mendukung. 
10. **Laporan Arus Kas** + ekspor: setujui bila Arus Kas disetujui. 
11. **Kebijakan pengakuan pendapatan/beban/refund/koreksi:** konfirmasi **tetap** sesuai Q-16/P-01..P-18/Q-31..Q-33/Q-12.5/Q-21/Q-28; **tidak ada perubahan** tanpa keputusan Owner. 
12. **Cancelled-order payment & refund timing:** konfirmasi Q-16 + Q-33 (pendapatan batal dikeluarkan; kas `F-05` tetap; refund `paid_at`; F-04 tdk direstate; F-22). 
13. **Piutang & pending:** konfirmasi F-09/F-10 + pending/kedaluwarsa tdk kurangi piutang; pesanan batal piutang=0. 
14. **Pengeluaran status & biaya batal:** konfirmasi Q-12.5 (independen; hanya batal bila biaya belum dikeluarkan; biaya tak-kembali tetap `berlaku` + bukti + penanda; F-21 rincian F-13). 
15. **Refund `expired_funds`:** konfirmasi Q-31. 
16. **Kualitas data & backfill:** apakah jalankan rekonsiliasi QD & backfill `BI_V2_BACKFILL_PREPARATION` (terpisah, persetujuan Owner; read-only sekarang)? 
17. **Rounding:** konfirmasi metode pembulatan akhir & uji. 
18. **Role & permission simplified:** konfirmasi mapping permission 6 menu tetap server-side (`bi.finance.view`,`bi.reports.view`,`bi.expenses.*`,`bi.export`,`finance.manage`,`bi.audit.view`, dll); **hak akses tetap**. 
19. **Grafik keuangan:** jenis grafik yang relevan (tidak ada sekarang). 
20. **Tidak menghapus KPI/laporan/data** tanpa persetujuan eksplisit; historical tetap.

---

## K. Implementation Roadmap (setelah Owner menyetujui audit; **belum diimplementasikan**; read-only sekarang)

Tahapan **rekomendasi** (setiap tahap persetujuan Owner terpisah; tidak mengubah kebijakan keuangan tanpa keputusan):

1. **Tahap 0 — Kunci definisi Owner.** Selesaikan J.2 (nama Laba Rugi vs P-06; definisi laba; margin; perbandingan; total beban; **Arus Kas & saldo kas**; sumber kas; saldo awal; pengeluaran rutin; kebijakan kas/refund; kebijakan data). Catat sebagai addendum keputusan Owner. **Tidak ada kode.**
2. **Tahap 1 — Verifikasi & rekonsiliasi (read-only→uji terkendali).** Verifikasi integritas data (QD-*), duplikasi, void, `amount_applied`, anti-duplikasi pengeluaran, refund; uji rounding; review `BI_DATA_READINESS_AUDIT`; **backfill hanya dengan persetujuan Owner** + baseline `BI_V2_BACKFILL_PREPARATION`; jangan hapus historis.
3. **Tahap 2 — Penyederhanaan navigasi 6 menu.** Restruktur 12→6; pertahankan permission; **tidak menghapus rute/data lama** sampai Owner setuju; label konsisten (P-06 keputusan J).
4. **Tahap 3 — KPI simplified.** Tampilkan set keuangan inti di Dashboard/Pendapatan/Pengeluaran/Laba Rugi/Arus Kas; pindahkan QD & operasional ke audit internal; **MERGE** duplikasi (F-02/D-02; F-11/R-02; F-21→F-13; RPT-04/14; dll); **tidak hapus KPI** tanpa Owner.
5. **Tahap 4 — Laporan 6 inti + ekspor.** Laporan Pendapatan/Pengeluaran/Laba Rugi/Arus Kas; filter periode; PDF/XLSX parity; **Laporan Arus Kas** setelah Tahap kas; pertahankan laporan lama tersembunyi sampai Owner setuju.
6. **Tahap 5 — Laba Rugi + margin + perbandingan** per keputusan Owner (label; total beban; margin; compare); jangan klaim laba akuntansi tanpa klasifikasi penuh.
7. **Tahap 6 — Arus Kas + saldo kas + rekonsiliasi kas** setelah keputusan sumber kas/saldo awal; bila perlu skema baru **hanya dengan persetujuan Owner**; rekonsiliasi `payment_reconciliations`/QD-11; **tidak ada perubahan skema saat ini**.
8. **Tahap 7 — Pengeluaran rutin** bila Owner setuju & data mendukung (field baru hanya persetujuan).
9. **Tahap 8 — Grafik keuangan** relevan.
10. **Tahap 9 — Regression/UAT + rekonsiliasi final** (95 KPI & 14 laporan + 6 menu; dashboard=laporan=ekspor=drill-down; ringkasan=drill-down; PDF=XLSX; void audit; riwayat koreksi; permission); update docs. **Tidak ada commit/push/deploy.**

---

## Lampiran: Kriteria Penyelesaian audit ini (§10 direktif) — checklist

- [x] Seluruh menu & fitur BI diinventarisasi (B). 
- [x] **Seluruh 95 KPI dipetakan** (C). 
- [x] **Seluruh 14 laporan dipetakan** + mapping 6 menu (D). 
- [x] Logika perhitungan keuangan diperiksa (E). 
- [x] Sumber data & dependensi diidentifikasi (F). 
- [x] Kebutuhan baru dibandingkan implementasi lama (G,H). 
- [x] Rekomendasi simplifikasi + alasan bisnis (I). 
- [x] Risiko & keputusan Owner dicatat (J). 
- [x] Roadmap (K). 
- [x] **Tidak ada perubahan implementasi selama audit (read-only).** 

**STOP.** Audit selesai; **menunggu persetujuan Owner** sebelum implementasi perubahan apa pun.
