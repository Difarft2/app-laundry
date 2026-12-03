# Laporan Owner Review BI V2 — Pemuda Laundry

> **ARCHIVED / SUPERSEDED (3 Dec 2026):** Dokumen historis. Kontrak akses di
> dokumen ini sudah tidak berlaku. Sumber kebenaran RBAC saat ini:
> `docs/audit/FEATURE_MATRIX.md`. Jangan gunakan dokumen ini untuk verifikasi
> izin/role terkini.

| Informasi | Detail |
|---|---|
| Judul | BI V2 Owner Review & Audit Read-Only |
| Produk | Pemuda Laundry |
| Versi dokumen | 1.0.0 |
| Tanggal | 29 November 2026 |
| Branch | `develop` |
| Baseline commit | `6802acee463344999ea7e1b8f91272016f9f85b8` |
| Mode audit | **Read-only pada audit awal.** Bagian 1–5 adalah hasil audit read-only; Bagian 5 mencatat remediasi pasca-persetujuan Owner; Bagian 6 penutup antara; **Bagian 7** mencatat UAT ulang, verifikasi akhir, dan sign-off Owner 29 November 2026. Seluruh eksekusi hanya pada `mysql/laundry_phase1_test`; tidak ada backfill, deploy, migrasi di luar database uji, commit, atau push. |
| Dokumen yang ditinjau | `BI_V2_FINAL_REPORT.md`, `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`, `BI_AUDIT_DECISION_LOG.md`, `BI_IMPLEMENTATION_ROADMAP.md`, `BI_IMPLEMENTATION_READINESS.md`, `prd-2.0.md` |
| Bukti pendukung lain yang dibaca | `BI_V2_OWNER_DECISIONS.md`, `BI_V2_INTERNAL_CONTRACT.md`, `docs/api-docs/v2/README.md`, kode backend/V2, migration, test, route, seeder, dan UI V2 |
| Hasil pengujian | Audit awal mengutip laporan lama: 82 test, 81 passed, 1 failed, 1.491 assertions; V2-only 73/73. Remediasi awal: 92 test, 91 passed, 1 failed (`RolePermissionTest`). **Hasil akhir pasca-UAT (Bagian 7):** fokus remediasi 12/12; full suite **118/118 passed** (2.096 assertions); V1 11/11; V2 94/94; UAT 36 proses/509 langkah tanpa mismatch, FATAL, atau status 0. |
| Status | **UAT Sign-off: Approved / Passed by Owner (29 November 2026).** Remediasi dan UAT ulang selesai secara teknis; 12 temuan `Fixed/Verified`; Q-36 `Accepted Risk` diterima Owner. Backfill dan deployment produksi **belum diotorisasi**; Phase 8 deployment **belum dilaksanakan**. PRD resmi tidak diubah; tidak ada commit atau push. |

---

## 0. Metode dan Batas Pembuktian

Audit ini membedakan tiga tingkat bukti:

| Status | Arti |
|---|---|
| **Terbukti** | Ada bukti langsung berupa kode, migration, route, definisi test/assertion, atau dokumen keputusan yang konsisten. |
| **Sebagian** | Implementasi ada, tetapi sebagian perilaku, cakupan uji, otorisasi negatif, atau rekonsiliasi belum terbukti; atau ada ketidaksesuaian dokumentasi/UI. |
| **Belum dapat diverifikasi** | Tidak dapat dibuktikan tanpa menjalankan sistem/test/migrasi, tanpa akses ke lingkungan produksi, atau tanpa bukti persetujuan formal yang tidak ada pada dokumen yang ditinjau. |

Batas yang berlaku:

1. Audit ini **tidak menjalankan test, migrasi, seeder, backfill, deploy, atau perintah yang menulis database**.
2. Angka test bersumber dari laporan akhir yang sudah ada; audit hanya membaca isi test dan assertion.
3. Route diverifikasi secara read-only dengan `php artisan route:list --env=testing --path=api/v2 --json`: **61 rute**. Seluruhnya memuat middleware `Illuminate\Auth\Middleware\Authenticate:sanctum` dan `Spatie\Permission\Middleware\PermissionMiddleware`.
4. Pemeriksaan `route:list --path=api/v1` dengan filter KPI/report/BI/audit/expense-category **tidak menghasilkan rute**.
5. Status migration bersumber dari laporan akhir (`000001`–`000006` = `Ran` di `laundry_phase1_test`); audit tidak menjalankan `migrate:status`.
6. Bukti runtime aktual, konkurensi, kinerja, dan isi database produksi **tidak dapat diverifikasi** dalam mode ini.

---

## 1. Ringkasan Eksekutif

### 1.1 Kesimpulan

| Area | Kesimpulan |
|---|---|
| Permukaan API | **Sesuai.** 61 endpoint BI seluruhnya di `/api/v2`; tidak ada endpoint BI di `/api/v1`. |
| Keputusan Q-01 s.d. Q-30 | **Sebagian besar sesuai.** 21 keputusan sesuai penuh, 10 sesuai sebagian karena cakupan uji, validasi tulis, pelabelan, otoritas aktor, atau cakupan audit void. |
| Keputusan tambahan Q-31 s.d. Q-36 | **Sebagian besar sesuai.** Q-32 dan Q-34 memiliki catatan verification gap; Q-36 tidak ditegakkan dengan constraint DB. |
| P-01 s.d. P-18 | **Diterapkan sebagai aturan V2, tetapi batas persetujuannya tetap sebagai dasar revisi PRD.** PRD resmi tidak diubah. Bukti persetujuan formal per tahap tidak ditemukan pada dokumen yang ditinjau. |
| Pemisahan V1/V2 | **Diremediasi.** `routes/api.php` hanya menambahkan `require` file rute V2. `SoftDeletes` tetap dipertahankan untuk V2, tetapi V1 destroy kembali memakai `forceDelete()` sesuai kontrak hard-delete `HEAD`. Lihat Bagian 2.4 dan 6. |
| Permission | **Diremediasi.** Enforcement server-side ada pada route dan service scope; `bi.*` kini ditolak di endpoint permission V1 dan uji negatif 4 role ditambahkan. Lihat Bagian 2.5 dan 6. |
| Pembayaran | **Sesuai untuk alur utama.** Expiry, retry, reopen, verifikasi, idempotency, dan anti-double counting memiliki bukti. Beberapa integritas hanya dijamin aplikasi, bukan constraint DB. |
| Pengeluaran & keuangan | **Sesuai untuk basis dan alur utama.** Q-12.5 terbukti. Beberapa laporan dan jalur pembatalan sumber belum diuji. |
| KPI, laporan, ekspor | **Sesuai secara struktural.** 94 KPI terbukti secara statis; 14 laporan ada. Cakupan uji ekspor/rekonsiliasi belum mencakup seluruh kombinasi. |
| Audit trail & keamanan | **Memadai untuk audit dasar.** Jejak actor, waktu, alasan, before/after tersedia. Konkurensi dan constraint DB belum terbukti. |
| Phase 8 | **Belum dilakukan.** UAT, backfill, dry-run, rollback drill, dan deployment produksi masih tertunda. |

### 1.2 Rekomendasi Owner Review

**Rekomendasi: Lanjutkan ke UAT Owner, dengan status “conditional go”.**

UAT boleh dimulai memakai data uji sintetis pada lingkungan terisolasi. Sebelum sign-off produksi, Owner perlu:

1. Memutuskan penanganan temuan `RolePermissionTest` yang gagal (perbarui test lama atau ubah seeder V1).
2. Memutuskan apakah actor completion untuk `dropoff`/`pickup_outlet` boleh diperluas ke `owner/admin/karyawan` karena role `kasir`/`outlet` tidak tersedia di seeder saat ini.
3. Meminta pelabelan ulang metadata KPI yang masih `Sebagian`/`Belum siap` dan istilah UI “Pendapatan bersih” agar konsisten dengan Q-17.
4. Memutuskan apakah perubahan `SoftDeletes` pada model core (yang mengubah delete V1 menjadi soft delete) diterima sebagai pengecualian terhadap kontrak “tanpa perubahan V1”.
5. Memutuskan apakah endpoint V1 `RolePermissionController` perlu dibatasi agar Admin tidak dapat memberi permission `bi.*` kepada Karyawan/Kurir.
6. Memastikan UAT mencakup semua skenario yang ditandai **belum diuji** pada Bagian 2.10.
7. Tidak melanjutkan backfill, deployment, commit, atau push sebelum UAT diterima dan persetujuan Tahap 8 diberikan.

---

## 2. Jawaban atas 10 Pertanyaan Owner

### 2.1 Apakah seluruh requirement BI sudah terimplementasi?

**Jawaban: Sebagian besar ya, tetapi tidak dapat dinyatakan “seluruhnya” tanpa syarat.**

| Domain | Status audit | Bukti | Catatan |
|---|---|---|---|
| Phase 0 — baseline | Terbukti | `BI_V2_FINAL_REPORT.md:29`; guard `backend/app/Providers/BiTestDatabaseGuardProvider.php:15-53` | PRD dan dokumen BI tidak diubah; dua stash tidak disentuh. |
| Phase 1 — transaksi & pembayaran | Terbukti | 10 rute pembayaran; `PaymentAttemptService.php`; `PaymentIntegrityTest` 12/12 | Q-11 validasi tulis dan constraint DB masih menjadi catatan. |
| Phase 2 — pelanggan & wilayah | Terbukti | 5 rute customer, 4 rute region; `CustomerService.php`, `RegionService.php`; `CustomerRegionTest` 10/10 | KPI pelanggan historis bergantung pada review yang sudah diimplementasi, tetapi backfill historis belum dilakukan. |
| Phase 3 — status, refund, audit | Terbukti | 6 rute refund, 5 rute audit; `OrderService.php`, `RefundService.php` | Refund `reject`/`void` belum diuji secara perilaku; Q-16 auto-exclusion belum terbukti. |
| Phase 4 — pengeluaran & diskon | Terbukti | `ExpenseService.php`, `DiscountAllocator.php`; `LogisticsExpenseTest` 8/8; `OrderIntegrityTest` 14/14 | Rekonsiliasi RPT-05 dan RPT-14 belum diuji. |
| Phase 5 — logistik | Terbukti | 8 rute tasks; `LogisticsService.php` | Completion actor sesuai Q-34 dengan perluasan role outlet. |
| Phase 6 — KPI | Terbukti | 94 definisi statis di `KpiDefinitions.php`; `KpiSnapshot.php`; `KpiReportTest` 13/13 | Metadata readiness masih usang; tidak ada `assertCount(94)`. |
| Phase 7 — dashboard, laporan, ekspor | Terbukti Sebagian | 3 dash, 4 report, 61 rute total; `ReportDefinitionCatalog.php` 14 entri; `KpiReportTest` | Ekspor angka hanya diuji untuk RPT-01; label “Laba Bersih” masih ada di UI V1 lama. |
| Phase 8 — validasi/backfill/deploy | **Belum** | `BI_V2_FINAL_REPORT.md:37,219-224`; roadmap `:85` | Sesuai instruksi Owner: tidak dijalankan. |

**Kesimpulan:** tidak ada bukti requirement inti yang **tidak diimplementasikan**, tetapi ada requirement yang hanya **terbukti sebagian** atau **belum diuji**; lihat Bagian 2.10.

---

### 2.2 Apakah seluruh keputusan Q-01 sampai Q-30 sudah sesuai implementasi?

**Jawaban: 21 sesuai penuh, 10 sesuai sebagian, 0 tidak terbukti sama sekali.** Termasuk Q-09.5, sehingga total 31 keputusan. Rincian `Sebagian`: Q-11, Q-12, Q-13, Q-16, Q-17, Q-23, Q-25, Q-26, Q-28, Q-30.

| ID | Keputusan | Assessment | Bukti / catatan |
|---|---|---|---|
| Q-01 | BI spec sebagai dokumen resmi | **Sesuai** | `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md:1-21`; decision log `:50`. |
| Q-02 | `customer_id` + master pelanggan | **Sesuai** | `customers`, `customer_mapping_reviews` di migration `000001:11-31`; `CustomerService.php:31-99`. |
| Q-03 | Multi-layanan per pesanan | **Sesuai** | `detail_pesanan`; `OrderIntegrityTest::test_multi_line_order_has_exact_cent_level_discount_allocation` `:81`. |
| Q-04 | Menunggu → Diproses → Finishing → Selesai | **Sesuai** | `OrderService.php`; `OrderIntegrityTest::test_status_flow_writes_history_and_audit_while_siap_diambil_stays_finishing` `:278`. |
| Q-05 | `siap_diambil` sub-status Finishing | **Sesuai** | Test `:278-325`; KPI O-12/O-13 `KpiDefinitions.php:78-79`. |
| Q-06 | Batal hanya saat Menunggu | **Sesuai** | `OrderIntegrityTest::test_cancel_is_allowed_only_from_menunggu_and_is_audited` `:227`. |
| Q-07 | Refund 100% atas penerimaan, Owner, terpisah | **Sesuai** | `RefundService.php:57-147,153-193`; `RefundTest` cap test `:140`. |
| Q-08 | Owner/Admin verifikasi; Karyawan mencatat | **Sesuai** | Middleware `bi.payments.verify`; `PaymentAttemptService.php:274-434`. Uji negatif Karyawan belum ada. |
| Q-09 | Expiry 1 jam dari pesanan dibuat; reopen Owner | **Sesuai** | `PaymentAttemptService.php:169-186,484-541`; `PermissionAndCompatibilityTest::test_only_owner_can_reopen_expired_attempt...` `:245`. |
| Q-09.5 | Attempt identity, retry, riwayat, anti-double count | **Sesuai** | Migration `000002:41-45,63-65`; `PaymentIntegrityTest::test_retry_creates_new_attempt_on_same_order_and_keeps_history` `:373`; `:440-490`. Constraint DB belum ada. |
| Q-10 | `amount_applied` sebagai basis BI | **Sesuai** | `KpiSnapshot.php:128-132,439-453`; `PermissionAndCompatibilityTest` `:327-355`. |
| Q-11 | `received/applied/change` terpisah | **Sebagian** | Pemisahan dan audit terbukti (`PaymentIntegrityTest:21-80`); validitas `received = applied + change` baru menjadi QD-11 (`KpiSnapshot.php:1148-1152`), bukan validator saat tulis. |
| Q-12 | Pengeluaran otomatis/manual, aktual, anti-duplikasi | **Sebagian** | Trigger dan `duplicate_key` unik terbukti (`LogisticsExpenseTest:127,190`); duplikat melalui `source_type/source_id` jalur manual belum dicegah. |
| Q-13 | Master kategori dikelola Owner | **Sebagian** | Master dan Owner-only terbukti (`ExpenseCategoryService.php:27-30`); bila master kosong ada fallback ke kategori teks (`ExpenseService.php:149-157`) dan belum ada seeder kategori wajib. |
| Q-14 | Diskon proporsional per baris | **Sesuai** | `DiscountAllocator.php:15-89`; `OrderIntegrityTest:81,130,163`. |
| Q-15 | Jenis diskon persen/nominal | **Sesuai** | Migration `000002:13-14`; `OrderIntegrityTest:130,163`; uji diskon berlebih `:192`. |
| Q-16 | Pembayaran pesanan batal lewat refund, bukan pendapatan | **Sebagian** | Endpoint refund ada, tetapi tidak ada bukti pembayaran sudah diterima otomatis dikeluarkan dari pendapatan saat order dibatalkan. Perlu UAT khusus. |
| Q-17 | Periode + istilah Selisih Pendapatan dan Pengeluaran | **Sebagian** | Periode terbukti (`BiPeriodServiceTest`); UI V1 masih memuat “Laba Bersih Bulan Ini” (`OwnerInsights.vue:37`), UI V2 memakai “Pendapatan bersih” (`OwnerView.vue:9`), bukan istilah resmi persis. |
| Q-18 | Wilayah sampai kecamatan/kota | **Sesuai** | `RegionService.php:198-239`; `CustomerRegionTest:150-217`; `ReportDataset.php:846-848`. |
| Q-19 | Pickup landing ditautkan ke pesanan | **Sesuai** | `tasks/{task}/link-order`; `L-08`/`QD-06`; `LogisticsExpenseTest:39-110`. |
| Q-20 | Histori kurir dengan soft delete user | **Sesuai** | `users.deleted_at` migration `000002`; `KpiSnapshot.php:218-223`; `KpiScopeService.php:67-77`. |
| Q-21 | Void/soft delete + audit | **Sesuai** | `OrderService::void`, `ExpenseService::void`; `OrderIntegrityTest:571-605`; `bi_audit_trails` migration `000001:194-209`. |
| Q-22 | Ketepatan waktu dari estimasi & selesai | **Sesuai** | `KpiSnapshot.php:381-402`; `KpiReportTest::test_on_time_late_and_void_orders_are_classified_correctly` `:66`. |
| Q-23 | Konfirmasi selesai sesuai pemenuhan | **Sebagian** | `OrderService::assertCompletionActor` `:648-668` memisahkan delivery vs outlet; aktor outlet diperluas ke owner/admin/karyawan/kasir/outlet karena role kasir/outlet tidak tersedia. Lihat Q-34. |
| Q-24 | Aktivitas individu audit, bukan ranking | **Sesuai** | `KpiDefinitions.php:137`; `ReportDefinitionCatalog.php:177-180`; tidak ada KPI ranking individu. |
| Q-25 | PDF dan Excel wajib | **Sebagian** | Kedua format ada (`ExportService.php`, `XlsxWriter.php`); uji angka hanya untuk RPT-01 (`KpiReportTest:368-428`). |
| Q-26 | Mapping historis review Owner/Admin | **Sebagian** | Mekanisme review tersedia (`CustomerService.php:31-134,140-258`; migration `000004` mengizinkan phone ambigu), tetapi **backfill historis massal belum dibuat**, sehingga KPI pelanggan historis belum final. |
| Q-27 | Master wilayah lokal resmi & terkontrol | **Sesuai** | `regions`, `region_imports`; `RegionService::import` `:96-163`; validasi rantai `:198-239`. |
| Q-28 | Void disimpan, terpisah, tidak masuk KPI | **Diverifikasi untuk cakupan register** | Pengecualian void dari KPI tetap terbukti. Cakupan audit kini seragam: `AuditController::void` menambah entitas `antar_jemput` (`AJ-{id}`, `biaya_aktual`, `status_antar_jemput`) dan `ReportDataset.php` tidak lagi menyaring `deleted_at` pada register void. Bukti: `BiOwnerRemediationTest::test_voided_antar_jemput_appears_in_void_audit_register_and_rpt12` dan `::test_soft_deleted_void_rows_remain_in_rpt12_and_void_audit_register`. `LogisticsService::void` sengaja tidak mengubah write-path (tidak menulis `deleted_at`) agar tugas tidak hilang dari KPI/logistik. QD-13 hard-coded tetap temuan terpisah. |
| Q-29 | Presisi penuh + sisa pembulatan diskon | **Sesuai** | `DiscountAllocator.php:34-81`; test alokasi exact `:81`. |
| Q-30 | Retensi kohort `customer_id` + first valid order | **Diverifikasi untuk makna keputusan; catatan timezone tetap terbuka** | Owner menegaskan `Belum final` hanya penanda data: kohort tetap tampil/dihitung, diberi label, tidak memblokir akses, ekspor, atau tindakan. Bukti: `KpiService.php:183-190`, `ReportDataset.php:797,1304-1308`, `BiOwnerRemediationTest::test_belum_final_cohort_is_a_marker_and_does_not_block_read_or_export`. Perbedaan parsing timezone dan backfill historis tetap di luar remediasi ini. |

#### Keputusan tambahan Q-31 s.d. Q-36

Sumber keputusan: `docs/bi/BI_V2_OWNER_DECISIONS.md:7-12` dan `BI_V2_INTERNAL_CONTRACT.md:16-23`. Keputusan ini **tidak** tercatat di `BI_AUDIT_DECISION_LOG.md` yang berhenti di Q-30 + Q-09.5/Q-12.5; ini adalah catatan dokumentasi, bukan ketidaksesuaian implementasi.

| ID | Assessment | Bukti / catatan |
|---|---|---|
| Q-31 `expired_funds` exempt cap | **Sesuai** | `RefundService.php:27-40,368-419`; `KpiSnapshot.php:462-465`; `ReportDataset.php:1278`; `RefundTest:20-138`. Cap memakai `amount_received` per attempt; bukti penerimaan dana tidak independen dari input klien. |
| Q-32 kohort M+1 | **Diverifikasi untuk makna keputusan** | Owner menegaskan `Belum final` adalah **penanda data**, bukan pembatas akses. `ReportDataset.php:797,1304-1308`, `BiOwnerRemediationTest::test_belum_final_cohort_is_a_marker_and_does_not_block_read_or_export` membuktikan RPT-08 tetap terbaca dan dapat diekspor. Catatan C-09 tidak berlabel tetap menjadi temuan terbuka terpisah. |
| Q-33 refund `paid_at`, F-12 negatif | **Sesuai** | `RefundService.php:242-266`; `KpiReportTest:206-256` membuktikan F-04 tetap 100.000, F-11 120.000, F-12 -20.000. |
| Q-34 bukti + actor completion | **Sebagian** | Bukti/nama penerima wajib (`CompleteOrderRequest.php:21-22`; `OrderService.php:358-367`). Actor delivery = kurir sesuai; actor outlet diperluas ke `owner/admin/karyawan/kasir/outlet` (`OrderService.php:34,648-668`). |
| Q-35 wilayah provinsi→kota→kecamatan, desa opsional | **Sesuai** | `RegionService::validateChain` `:198-239`; migration `000001:66`; level `desa` opsional. |
| Q-36 status legacy read-only | **Diverifikasi — Accepted Risk sesuai keputusan Owner** | Owner memilih **otorisasi aplikasi saja**: V2 menolak transisi/tulisan status lama, tanpa backfill/auto-mapping, tanpa constraint/check/trigger DB. Bukti: `OrderIntegrityTest::test_legacy_statuses_are_read_only_for_v2_transitions` `:547`; `BiOwnerRemediationTest::test_legacy_status_is_rejected_by_v2_without_backfill_or_auto_mapping`; `BI_V2_INTERNAL_CONTRACT.md:23` kini menyatakan eksplisit bahwa jaminan database tidak diberikan. |

---

### 2.3 Apakah proposal P-01 sampai P-18 yang disetujui sudah diterapkan sesuai batas persetujuannya?

**Jawaban: Aturan yang diusulkan terbukti diterapkan pada permukaan V2. Namun, batas persetujuan P-01–P-18 adalah “dasar revisi PRD”, bukan persetujuan implementasi atau pengubahan PRD. PRD resmi memang tidak diubah. Bukti persetujuan formal per tahap tidak ditemukan pada dokumen yang ditinjau.**

| ID | Implementasi V2 | Assessment | Catatan |
|---|---|---|---|
| P-01 | Multi-layanan per nota | **Sesuai** | `detail_pesanan` + test alokasi. |
| P-02 | Alur status baru | **Sesuai** | `OrderService` + `OrderIntegrityTest:278`. |
| P-03 | `siap_diambil` sub-status | **Sesuai** | `sub_status`, O-12/O-13. |
| P-04 | Batal hanya Menunggu | **Sesuai** | `OrderIntegrityTest:227`. |
| P-05 | Refund dari penerimaan, bukan nilai nota | **Sesuai** | `RefundService` cap test `RefundTest:140`. |
| P-06 | Istilah Selisih, bukan Laba Bersih | **Sebagian** | KPI/report memakai istilah benar; UI V1 lama masih “Laba Bersih”, UI V2 memakai “Pendapatan bersih”. |
| P-07 | Jenis, nilai asli, alokasi diskon | **Sesuai** | Migration `000002`, `DiscountAllocator`, test exact allocation. |
| P-08 | Pesanan vs baris layanan | **Sesuai** | O-01/O-02 vs S-01/S-02 di `KpiDefinitions.php`. |
| P-09 | Periode & zona waktu | **Sesuai** | `BiPeriodService`, `BiClock`, unit test. |
| P-10 | PDF + Excel | **Sebagian** | Format tersedia; cakupan uji seluruh laporan belum ada. |
| P-11 | Status pembayaran, expiry, retry, reopen | **Sesuai** | Lihat Q-08/Q-09/Q-09.5. |
| P-12 | Refund 100% dari uang diterima | **Sesuai** | Lihat Q-07/Q-16. |
| P-13 | Pengeluaran otomatis/manual + Q-12.5 | **Sesuai** | Lihat Q-12/Q-12.5. |
| P-14 | Master pelanggan + review historis | **Sesuai** | Lihat Q-02/Q-26. |
| P-15 | Master wilayah lokal | **Sesuai** | Lihat Q-18/Q-27/Q-35. |
| P-16 | Void + audit terpisah | **Sesuai** | Lihat Q-21/Q-28. |
| P-17 | Kohort retensi | **Sebagian** | Lihat Q-30/Q-32. |
| P-18 | Konfirmasi selesai + actor | **Sebagian** | Lihat Q-23/Q-34. |

**Catatan batas penting:** decision log `:41,43,224,231` dan roadmap `:73,85,556` menyatakan persetujuan P tidak otomatis menyetujui implementasi dan setiap tahap memerlukan persetujuan Owner. Dokumen laporan akhir menyatakan implementasi Tahap 1–7 selesai, tetapi tidak memuat bukti *sign-off* per tahap. Ini bukan defect kode; ini adalah **bukti administratif yang belum dapat diverifikasi**.

---

### 2.4 Apakah pemisahan API V1 dan V2 benar-benar konsisten?

**Jawaban: Ya pada level route dan endpoint BI, dengan satu catatan penting pada model core.**

Bukti:

1. `git diff -- backend/routes/api.php` hanya menambahkan sepuluh baris `require __DIR__.'/api/v2/*.php';` dengan komentar “V1 routes above remain untouched”.
2. `route:list --path=api/v2 --json` menghasilkan **61 rute**; seluruhnya memakai `Authenticate:sanctum` dan `PermissionMiddleware`.
3. `route:list --path=api/v1 | grep -iE 'kpi|report|bi/|dashboard/(owner|operational|courier)|audit|expense-categ'` tidak menghasilkan output.
4. `PermissionAndCompatibilityTest::test_v1_endpoints_remain_compatible_and_keep_legacy_revenue_semantics` `:327-373` membuktikan:
   - V1 `/dashboard` tetap memakai `jumlah_bayar` = 250.000;
   - V2 `F-04` memakai `amount_applied` = 100.000;
   - `/api/v1/services`, `/payment-methods`, `/orders`, `/payments` tetap merespons.
5. `BI_V2_INTERNAL_CONTRACT.md:3,10` melarang perubahan V1; model core hanya menerima penambahan backward-compatible.

**Catatan penting — perubahan semantik V1 lewat model core:** meskipun tidak ada controller, route, atau service V1 yang diubah, kelima model core menerima trait `SoftDeletes`: `Pesanan.php:27`, `Pembayaran.php:16`, `Pengeluaran.php:16`, `AntarJemput.php:15`, `User.php:27`. Dampaknya, endpoint V1 yang memanggil `delete()` kini melakukan **soft delete**, bukan hard delete:

- `V1/OrderController.php:581-609` — hapus pesanan;
- `V1/PengeluaranController.php:89-91` — hapus pengeluaran;
- `V1/UserController.php:114-127` — hapus pengguna.

Kontrak `BI_V2_INTERNAL_CONTRACT.md:9` hanya mengizinkan penambahan `fillable`/`cast`/`relasi` yang backward-compatible. Penambahan trait `SoftDeletes` **melebihi batas tersebut** dan mengubah perilaku V1. Ini bukan defect fungsional V2, tetapi adalah penyimpangan kontrak yang memerlukan keputusan Owner: terima sebagai pengecualian yang terdokumentasi, atau kembalikan ke hard delete V1 dan sediakan mekanisme void terpisah untuk V2.

**Status remediasi:** Owner memilih **Opsi B — `forceDelete()` di V1**, tanpa merevisi Q-20/Q-21/Q-28. `SoftDeletes` tetap ada untuk V2; `OrderController::destroy`, `PengeluaranController::destroy`, dan `UserController::destroy` kini memanggil `forceDelete()`. Guard pembayaran V1 memakai `withTrashed()` agar attempt yang di-void V2 tetap memblokir penghapusan, guard owner terakhir secara eksplisit hanya menghitung owner aktif (`whereNull('deleted_at')`), dan generator kode pengeluaran memakai `withTrashed()` agar tidak bentrok dengan kode soft-deleted. Pengecualian kontrak dicatat di `BI_V2_INTERNAL_CONTRACT.md:9-13`. Bukti test: Bagian 6.

**Catatan lain:** perilaku V1 lama masih memuat label “Laba Bersih” di UI. Ini konsisten dengan larangan mengubah V1, tetapi bertentangan dengan keinginan Q-17 jika dibaca sebagai seluruh UI aplikasi. Perlu keputusan Owner apakah ini dikecualikan sebagai legacy.

---

### 2.5 Apakah permission setiap role sudah sesuai kebutuhan bisnis?

**Jawaban: Konfigurasi utama sesuai; beberapa pengujian negatif masih diperlukan di UAT.**

Matriks yang terbukti dari `backend/database/migrations/2026_11_29_000003_add_bi_v2_permissions.php:14-89` dan `BI_V2_INTERNAL_CONTRACT.md:37-46`:

| Role | Hak V2 yang diberikan | Batas penting |
|---|---|---|
| Owner | Semua permission V2 | Satu-satunya yang memiliki `bi.payments.reopen`, `bi.refunds.approve`, `bi.regions.manage`, `bi.expense-categories.manage`. Memiliki `finance.manage`. |
| Admin | Semua kecuali empat permission Owner di atas | Memiliki `bi.payments.verify`, `bi.expenses.manage`, `bi.reports.view`, `bi.export`; `finance.manage` disinkron oleh migration `000006:19-33`. |
| Karyawan | dashboard, reports operasional, payments view/create, logistics view/update/manage, orders view/manage | Tidak punya verify, refund approve, finance, export. |
| Kurir | dashboard, logistics view/update | KPI dibatasi grup logistik dan tugas sendiri oleh `KpiScopeService.php:27-77`; tidak ada KPI keuangan. |

Enforcement berlapis:

- Route middleware: 61/61 rute memakai permission.
- Service scope: `KpiScopeService::codesFor/assertCanView`, `ReportAccessService::assertCanView/assertCanExport`, `BiAccessService::allow/ownerOnly`.
- User-level override masih memungkinkan melalui `hasPermissionTo()` Spatie; ini sesuai catatan final report.

Gap yang perlu dibuktikan saat UAT:

1. Uji negatif Karyawan/Kurir untuk `verify`, `reject`, `refund approve`, `expense-category manage`, `region import`, dan `export` belum ada secara eksplisit.
2. `/api/v2/kpi/definitions` menampilkan **semua** definisi (metadata) kepada pemegang `bi.dashboard.view`; nilai metrik tetap ter-scope. Pastikan metadata dianggap aman untuk Kurir.
3. `ReportAccessService::assertCanView` memeriksa permission, bukan daftar `roles` pada katalog; pemetaan saat ini selaras, tetapi UAT sebaiknya mencoba akses langsung lintas peran.
4. Seeder V1 memberi `users.create` kepada Admin, sementara test lama mengira Admin read-only. Lihat Bagian 3.
5. Endpoint V1 `backend/routes/api.php:227-235` / `RolePermissionController.php:27,55-64,161-171` **tidak membatasi nama permission**. Admin dapat memberi permission `bi.*` — termasuk `bi.payments.reopen`, `bi.refunds.approve`, `bi.regions.manage`, dan `bi.expense-categories.manage` — kepada Karyawan/Kurir. Ini baru sebatas kapabilitas kode (belum ada bukti terjadi di runtime), tetapi melemahkan matriks di atas bila akun dimanipulasi lewat UI V1. Perlu keputusan Owner apakah endpoint V1 perlu dibatasi atau apakah user-level override menjadi satu-satunya mekanisme resmi.
6. Endpoint override V1 hanya melarang target Admin/Owner (`RolePermissionController.php:83-89,148-154`), bukan membatasi nama permission; risikonya sama dengan butir 5.

**Status remediasi butir 5–6:** Owner memilih **tidak ada pengelolaan `bi.*` melalui V1**. `UpdateRolePermissionRequest.php`, `UserPermissionOverrideRequest.php`, dan `RolePermissionController.php` kini menolak semua nama berprefiks `bi.` (validasi 422 + guard 403); daftar permission pada endpoint V1 juga menyembunyikan `bi.*`. Rule status yang sebelumnya bertypo (`in:GRANT REVOKE DENY` / `in:GRANT DENY INHERIT`) diperbaiki menjadi daftar berkoma agar pengelolaan permission core V1 benar-benar berfungsi dan dapat diuji. Bukti: `BiOwnerRemediationTest::test_bi_permissions_are_rejected_by_v1_role_and_user_permission_endpoints`, `::test_v1_core_permission_management_still_works`, `::test_non_admin_roles_cannot_manage_v1_permissions`.

---

### 2.6 Apakah pembayaran, payment attempt, expiry, retry, verifikasi, dan idempotency sudah benar?

**Jawaban: Alur utama sudah benar dan terbukti; beberapa invarian hanya dijamin pada lapisan aplikasi.**

| Aspek | Assessment | Bukti |
|---|---|---|
| Basis uang `amount_applied` | **Sesuai** | `PaymentAttemptService.php:29-45,112-118`; `KpiSnapshot.php:439-453`; test `PermissionAndCompatibilityTest:327-355`. |
| Kode metode `tunai|transfer_bank|qris` | **Sesuai** | `StorePaymentAttemptRequest.php:28-29`; `PaymentAttemptService.php:154-186`. |
| Expiry percobaan awal 1 jam dari order | **Sesuai** | `PaymentAttemptService.php:169-186`; `BiClock.php:31-34`; test `PaymentIntegrityTest:82-107,198-217`. |
| Tunai tanpa expiry | **Sesuai** | `PaymentIntegrityTest::test_cash_payment_has_no_expiry_window` `:350-370`. |
| `id_percobaan`, `parent_attempt_id`, `attempt_no`, `is_latest_attempt` | **Sesuai** | Migration `000002:41-45,63-65`; `PaymentAttemptResource.php:28-31`; retry test `:373-438`. |
| Retry jendela baru dari attempt baru | **Sesuai** | `PaymentAttemptService.php:188-217,635-647`; test expiry `09:05 → 10:05` `:422`. |
| Riwayat attempt tetap ada | **Sesuai** | `GET /payments/attempts/{order}` + `payment_attempt_events`; test `:373-438`. |
| Expired tidak diverifikasi normal | **Sesuai** | `PaymentAttemptService.php:285-295,356-358,379-389`; test `:248-294`. Transisi `kedaluwarsa` + event + audit + recon di-commit sebelum 409. |
| Reopen hanya Owner + alasan + audit | **Sesuai** | `PaymentAttemptService.php:484-541`; `PermissionAndCompatibilityTest:245-325`. |
| Idempotency | **Sesuai** | `idempotency_key` + `payload_hash` (`PaymentAttemptService.php:78-102,666-684`); test `:527-568`. |
| Anti-double counting & piutang | **Sesuai aplikatif** | `lockForUpdate`, `PaymentAttemptService.php:299-313,649-661`; test `:440-525`. Tidak ada constraint DB yang menolak `SUM(amount_applied) > total_harga` untuk tulisan langsung. |
| Pemisahan `received/applied/change` | **Sebagian** | Pemisahan tersimpan dan diaudit; validitas `received = applied + change` hanya berupa QD-11, bukan validator create. |
| Dana attempt expired | **Sebagian** | Default refund terbukti (`RefundTest:20-138`), tetapi nominal berasal dari `amount_received` input klien; tidak ada bukti penerimaan independen. |

Catatan tambahan:

- Constraint DB untuk `attempt_no`/`is_latest_attempt` hanya index non-unik; reset `is_latest_attempt` memakai update tanpa `withTrashed()` (`PaymentAttemptService.php:188-191`).
- `POST /payments` dapat menerima `parent_attempt_id` sembarang attempt pada order yang sama tanpa guard status seperti endpoint `retry` (`PaymentAttemptService.php:126-134`). UAT sebaiknya mencoba skenario ini.

---

### 2.7 Apakah pencatatan pengeluaran dan perhitungan laporan keuangan sudah benar?

**Jawaban: Basis dan alur utama benar; beberapa jalur dan laporan belum terbukti secara uji.**

| Aspek | Assessment | Bukti / catatan |
|---|---|---|
| `biaya_aktual` pada tugas sumber | **Sesuai** | Migration `000002:103-117`; `LogisticsExpenseTest:127,135`. |
| Expense otomatis saat tugas selesai | **Sesuai** | `LogisticsService.php:355-374`; `ExpenseService.php:129-202`; test `:114-188`. |
| Anti-duplikasi otomatis | **Sesuai** | `duplicate_key` unik migration `000002:89`; test `:190-221`. Jalur manual belum dicegah. |
| Nominal aktual > 0 | **Sesuai** | `ExpenseService.php:414-434`; test `:223-275`. |
| Status `berlaku|dibatalkan` independen | **Sesuai** | Migration `000002:83-96`; `ExpenseService.php:204-315`; test `:277-327`. |
| Q-12.5 biaya sudah dikeluarkan & tidak dapat dikembalikan | **Sesuai API, sebagian uji** | `ExpenseService.php:244-254,331-335`; test `:329-429`. Flag dapat di-clear dua langkah melalui update status (`ExpenseService.php:224-226,264-270,282-289`), lalu void menjadi mungkin. |
| Otoritas `finance.manage` | **Sesuai sebagian** | `ExpenseService.php:42-51,229-240`; migration `000006`; uji Karyawan ditolak `:252-274`. Tidak ada uji negatif untuk menandai `biaya_benar_dikeluarkan=true` oleh Karyawan/Kurir. |
| Bukti biaya wajib | **Sesuai** | `StoreExpenseRequest.php:27-29`; `UpdateExpenseStatusRequest.php:20-22`; `ExpenseService.php:235-239,398-412`. Bukti berupa referensi string, bukan lampiran file. |
| F-04/F-05/F-06/F-11/F-12 | **Sesuai** | `KpiSnapshot.php:128-132,439-470`; `KpiReportTest:18-64,206-256`. |
| F-13/F-14/F-21 pada laporan | **Sebagian** | Kode ada (`ReportDataset.php:950-1007,1237-1262`), tetapi tidak ada test RPT-04/RPT-11/RPT-14 untuk rekonsiliasi detail F-21. |
| Refund `paid_at` & F-12 negatif | **Sesuai** | `RefundService.php:242-266`; `KpiReportTest:206-256`. |
| Void exclusion | **Sesuai** | `KpiReportTest:129-204`; `RPT-12`. |

**Kesimpulan keuangan:** angka inti (penerimaan, refund, pengeluaran, selisih) memiliki definisi dan uji. Yang belum terbukti adalah rekonsiliasi detail beberapa laporan dan jalur-jalur manipulasi flag/kategori.

---

### 2.8 Apakah KPI, laporan operasional, ekspor PDF, dan Excel sudah sesuai spesifikasi?

**Jawaban: Struktur sesuai; cakupan uji dan konsistensi metadata perlu diperkuat.**

| Aspek | Assessment | Bukti / catatan |
|---|---|---|
| 94 KPI | **Terbukti statis** | `KpiDefinitions.php`: O 13 (`:67-79`), F 21 (`:81-102`), C 9 (`:104-113`), S 9 (`:115-124`), L 12 (`:126-138`), D 7 (`:140-147`), R 3 (`:149-152`), QD 20 (`:154-174`). Tidak ada test `assertCount(94)`. |
| Periode harian/mingguan/bulanan/tahunan/custom | **Sesuai** | `BiPeriodService.php:11,23-89`; `KpiFilterRequest.php:22-27`; `BiPeriodServiceTest:19-57`. |
| Asia/Jakarta + `Carbon::setTestNow()` | **Sesuai** | `BiClock.php:10-15`; `V2TestCase.php:31-34`; `KpiReportTest:430-468`. |
| Perbandingan periode | **Sesuai** | `KpiService.php:45-59,87-114`; `KpiReportTest:446-467`. |
| Q-32 kohort | **Sebagian** | Lihat Q-30. Ada perbedaan parsing timezone di report; status `Belum final` global. |
| 14 laporan RPT-01..RPT-14 | **Sesuai** | `ReportDefinitionCatalog.php:33-266`. |
| Ringkasan = rincian | **Sebagian** | Arsitektur sumber sama, tetapi `mergeKpi()` dapat mengganti agregat detail dengan nilai KPI (`ReportService.php:149-163,188-197`). Risiko konkret: RPT-05 `nilai_sebelum` `:1270`; RPT-13 count vs rupiah `:1407-1408`. Baru RPT-01 yang diuji (`KpiReportTest:324-366`). |
| PDF & Excel | **Sesuai untuk RPT-01, sebagian secara umum** | `ExportService.php:28-42`; `XlsxWriter.php`; `KpiReportTest:368-428`. Tidak ada uji 14 laporan × 5 periode × 2 format. |
| Header ekspor | **Sesuai** | Judul, periode/filter, waktu cetak, pembuat, definisi ada di `ReportPdfRenderer.php:40-92`, `ExportService.php:75-118`, `XlsxWriter.php:101-108`. Numerator/denominator tidak ikut diekspor. |
| Role visibility & export | **Sesuai** | `ReportController.php:25-63`; `ReportAccessService.php:27-55`; `PermissionAndCompatibilityTest:16-117,195-243`. |
| Metadata readiness KPI | **Sebagian** | Banyak definisi masih berlabel `Sebagian`/`Belum siap` di `KpiDefinitions.php:75-174`, padahal implementasi dan test sudah ada. Ini berpotensi menyesatkan pengguna. |

---

### 2.9 Apakah audit trail dan keamanan data sudah memadai?

**Jawaban: Memadai untuk kebutuhan audit BI V2; bukan bukti keamanan produksi penuh.**

Bukti yang ada:

- Tabel audit: `bi_audit_trails` (`000001:194-209`) dengan `entity_type`, `entity_id`, `action`, `actor_id`, `actor_name`, `reason`, `before`, `after`, `occurred_at`.
- Jejak domain: `payment_attempt_events` (`000001:102-128`), `refund_events` (`000001:159-174`), `expense_status_histories` (`000001:176-192`), `payment_reconciliations` (`000001:211-223`).
- Endpoint audit: 5 rute `/api/v2/audit/*`.
- Void audit: `GET /audit/void` dan RPT-12; `OrderIntegrityTest:571-605`, `LogisticsExpenseTest:431-494`. **Cakupan sudah diremediasi:** `AuditController::void` menyertakan `antar_jemput` dengan referensi `AJ-{id}` dan `ReportDataset.php` tidak lagi mengecualikan `deleted_at` pada register void. `LogisticsService::void` tetap hanya menulis `void_*` dan status `gagal`; write-path tidak diubah agar tugas tidak hilang dari KPI/logistik. Lihat Bagian 6.
- Autorisasi server-side: 61/61 rute V2 ber-`auth:sanctum` + permission; scope lanjutan di `KpiScopeService`, `ReportAccessService`, `BiAccessService`.
- Isolation DB: `BiTestDatabaseGuardProvider.php:15-53` menolak command migrasi/test di luar `mysql/laundry_phase1_test`.

Yang **belum dapat diverifikasi**:

1. Konkurensi/race condition dari `lockForUpdate` dan idempotency secara runtime.
2. Keamanan produksi (network, secrets, backup, retention log, audit log immutability).
3. Apakah user-level permission override sudah ditinjau Owner untuk setiap akun.
4. Apakah data sensitif pelanggan sudah memenuhi kebijakan privasi di luar ruang lingkup BI.
5. Model `BiAuditTrail` adalah Eloquent biasa (`backend/app/Models/V2/BiAuditTrail.php:7-32`); tidak ada bukti pembatasan update/delete pada level DB maupun ACL produksi, sehingga immutable audit log belum terbukti.
6. Apakah pemberian permission `bi.*` melalui endpoint V1 sudah dibatasi; lihat Bagian 2.5 butir 5.

---

### 2.10 Apakah ada requirement yang hanya dibuat sebagian, belum diuji, atau belum diimplementasikan?

**Jawaban: Ya. Berikut daftar konsolidasi.**

| # | Temuan | Klasifikasi | Dampak | Tindakan UAT / keputusan Owner |
|---|---|---|---|---|
| 1 | Phase 8 belum dimulai | Belum diimplementasikan sesuai jadwal | UAT/backfill/deploy tidak ada | Sesuai instruksi; jangan dijalankan sebelum review Owner. |
| 2 | PRD resmi belum diselaraskan dengan P-01–P-18 | Disengaja | Konflik PRD vs V2 tetap ada | Owner setujui revisi PRD terpisah. |
| 3 | Bukti persetujuan formal per tahap tidak ada pada dokumen | Belum dapat diverifikasi | Roadmap `:73,85` tidak terpenuhi secara administratif | Owner dapat mengonfirmasi persetujuan dalam review ini. |
| 4 | `RolePermissionTest::test_admin_only_has_read_permissions` gagal | Pre-existing test/seeder mismatch | Full suite 81/82 | Lihat Bagian 3; perlu keputusan Owner. |
| 5 | Q-11 tidak divalidasi saat tulis | Sebagian | Data `received/applied/change` bisa tidak konsisten | UAT cash dengan kembalian + uji input invalid. |
| 6 | Q-16 auto-exclusion order batal belum terbukti | Sebagian | Pendapatan bisa overstated jika refund belum dibayar | UAT order batal → refund → F-04/F-11/F-12. |
| 7 | Refund `reject`/`void` hanya terbukti sebagai route | Belum diuji | Audit transisi belum terverifikasi | UAT transisi refund lengkap. |
| 8 | Uji negatif permission tidak lengkap | Belum diuji | Risiko bypass peran | UAT matriks role lengkap. |
| 9 | Jalur manual expense dapat mengirim `source_type/source_id` tanpa `duplicate_key` | Sebagian | Duplikasi sumber lewat manual | UAT duplikasi manual + keputusan apakah perlu constraint. |
| 10 | Flag `biaya_benar_dikeluarkan`/`tidak_dapat_dikembalikan` dapat di-clear dua langkah | Sebagian | Biaya batal bisa dibatalkan tidak sesuai Q-12.5 | UAT dua langkah + keputusan aturan. |
| 11 | RPT-04/RPT-05/RPT-11/RPT-13/RPT-14 detail reconciliation belum diuji | Belum diuji | Ringkasan bisa berbeda dari rincian | UAT rekonsiliasi per laporan. |
| 12 | Ekspor belum diuji untuk semua laporan × periode | Belum diuji | Q-25 belum terbukti penuh | UAT matriks ekspor. |
| 13 | `mergeKpi()` dapat menimpa agregat detail | Risiko implementasi | RPT-13 dan RPT-05 berpotensi tidak konsisten | Owner review + UAT angka silang. |
| 14 | Metadata KPI readiness masih usang | Sebagian | Pengguna melihat “Belum siap” pada KPI yang sudah aktif | Putuskan pembaruan metadata (dokumentasi/UI). |
| 15 | Label “Laba Bersih” masih ada di UI V1; V2 memakai “Pendapatan bersih” | Sebagian | Q-17 tidak konsisten secara literal | Putuskan pengecualian legacy / penyesuaian label V2. |
| 16 | Q-34 actor outlet diperluas ke owner/admin/karyawan | Sebagian | Q-34 lebih longgar dari teks keputusan | Konfirmasi mapping role kasir/outlet. |
| 17 | Q-32 timezone & `Belum final` global | Sebagian | Batas bulan kohort bisa berbeda; status `Belum final` tidak memblokir akses | UAT kohort lintas timezone/bulan. |
| 18 | QD-13 hard-coded `0` | Sebagian | Tidak mendeteksi kebocoran void | Tentukan apakah KPI kualitas harus aktif atau informatif. |
| 19 | Constraint DB untuk attempt/over-allocation belum ada | Sebagian | Integritas bergantung aplikasi | UAT konkurensi + keputusan constraint tambahan. |
| 20 | Backfill `amount_applied`, `customer_id`, wilayah, expense historis belum ada | Belum dilakukan | BI historis tidak final | Tahap 8 setelah UAT & persetujuan. |
| 21 | `SoftDeletes` pada 5 model core mengubah delete V1 dari hard ke soft | Penyimpangan kontrak | Perilaku V1 berubah; kontrak hanya mengizinkan fillable/cast/relasi | Owner putuskan: terima sebagai pengecualian atau kembalikan hard delete V1. Lihat Bagian 2.4. |
| 22 | Endpoint V1 `RolePermissionController` dapat memberi permission `bi.*` ke Karyawan/Kurir | Sebagian | Matriks permission V2 dapat dilewati lewat UI V1 | Owner putuskan pembatasan nama permission; UAT akses lintas peran. Lihat Bagian 2.5. |
| 23 | `/api/v2/audit/void` tidak mencakup `antar_jemput`; RPT-12 mengecualikan baris soft-deleted | Sebagian | Sebagian void logistics tidak muncul di register audit | UAT void tugas + rekonsiliasi register; Owner putuskan cakupan Q-28. Lihat Bagian 2.9. |
| 24 | Q-36 “read-only” status legacy bukan constraint DB | Sebagian | Status lama masih bisa ditulis langsung ke DB | Tentukan apakah perlu constraint/check DB atau cukup aplikasi. |

---

## 3. Investigasi `RolePermissionTest::test_admin_only_has_read_permissions`

### 3.1 Fakta

| Bukti | Isi |
|---|---|
| `backend/tests/Feature/RolePermissionTest.php:45-103` | Test bernama `test_admin_only_has_read_permissions` mengharapkan Admin hanya memiliki permission read. `'users.create'` termasuk dalam `$writePermissions` di `:69-70`, sehingga `assertFalse` di `:93-97` gagal bila Admin memilikinya. |
| `backend/database/seeders/RolePermissionSeeder.php:66-114` | `$admin->syncPermissions([...])` secara eksplisit mencakup `users.create` di `:72`, `users.update` `:73`, `users.delete` `:74`, dan permission write lain. |
| `git diff` | Kedua file **tidak memiliki perubahan working tree**. |
| `git log` | Seeder terakhir diubah di `de040a3`; test terakhir diubah di `cb1748f`. |
| Laporan akhir `:20,180,221` | Kegagalan dicatat sebagai pre-existing mismatch, bukan defect V2. |
| Migration V2 `000003`/`000006` | Tidak menambah atau mencabut `users.create`; hanya permission `bi.*` dan sinkronisasi `finance.manage`. |

### 3.2 Klasifikasi

**Klasifikasi: test lama tidak valid terhadap seeder V1 aktif — pre-existing, bukan regressi V2, bukan environment, bukan defect implementasi V2.**

Alasan:

1. Seeder dan test tidak diubah oleh pekerjaan BI V2.
2. Migration V2 tidak menyentuh `users.create`.
3. Kegagalan muncul dari asumsi test (“Admin read-only”) yang bertentangan dengan seeder (“Admin write management”).
4. Test V2 yang relevan (`PermissionAndCompatibilityTest`) terpisah dan lolos 6/6.

### 3.3 Keputusan yang diperlukan Owner

Dua opsi, tanpa implikasi terhadap logika BI V2:

1. **Perbarui test lama** agar mengikuti seeder aktif — mempertahankan perilaku V1 apa adanya.
2. **Ubah seeder V1** agar Admin benar-benar read-only — ini mengubah perilaku V1 dan memerlukan persetujuan eksplisit serta uji ulang seluruh aplikasi V1.

Rekomendasi audit: **opsi 1**, karena kontrak melarang perubahan perilaku V1.

---

## 4. Status Dokumen dan Konsistensi

| Dokumen | Temuan audit |
|---|---|
| `BI_AUDIT_DECISION_LOG.md` | Konsisten untuk Q-01–Q-30 + Q-09.5/Q-12.5. Tidak memuat Q-31–Q-36; keputusan tambahan ada di `BI_V2_OWNER_DECISIONS.md`. Disarankan Owner menautkan atau menggabungkan agar satu sumber keputusan. |
| `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md` | Bagian `7.6.2:427-435` masih menyebut detail Q-12.5 “memerlukan Owner”, padahal Bagian `15.1:984-986` dan decision log `:194-198` menyatakan final. Inkonsistensi internal ringan. |
| `BI_IMPLEMENTATION_READINESS.md` | Sudah diberi catatan `:18` bahwa Bagian 2.2 adalah kondisi pra-implementasi. Tidak diubah pada audit ini. |
| `BI_IMPLEMENTATION_ROADMAP.md` | Konsisten dengan status V2 Tahap 1–7 dan Tahap 8 tertunda. Kriteria sign-off per tahap ada, tetapi bukti pemenuhannya tidak dilampirkan. |
| `BI_V2_FINAL_REPORT.md` | Angka test dan endpoint konsisten dengan kode/route yang dibaca. Beberapa klaim “sesuai” perlu dibaca bersama batas uji pada laporan ini. |
| `prd-2.0.md` | Masih memuat aturan lama sesuai batas persetujuan P-01–P-18 sebagai dasar revisi, bukan PRD final. |

---

## 5. Remediasi Temuan Owner (pasca-persetujuan)

Owner menyetujui remediasi pada 29 November 2026 dengan batasan: tidak menjalankan UAT/backfill/deploy, tidak mengubah PRD resmi, tidak commit/push, dan tidak memperbaiki keputusan bisnis tanpa konfirmasi. Bagian ini adalah bukti pelaksanaan remediasi tersebut. Status yang dipakai hanya: `Open`, `Fixed`, `Verified`, `Accepted Risk`, `Waiting Owner Decision`.

### 5.1 Keputusan Owner yang diterapkan

| Keputusan | Pilihan Owner | Status | Bukti |
|---|---|---|---|
| Q-30/Q-32 `Belum final` | **Hanya penanda data** — kohort tetap tampil/dihitung, diberi label, tidak memblokir akses/ekspor/tindakan | `Verified` | `KpiService.php:183-190`; `ReportDataset.php:797,1304-1308`; `BiOwnerRemediationTest::test_belum_final_cohort_is_a_marker_and_does_not_block_read_or_export` (RPT-08 terbaca + ekspor xlsx 200) |
| Q-36 status legacy / `proses_laundry` | **Otorisasi aplikasi saja** — V2 menolak transisi/tulisan status lama; tanpa backfill/auto-mapping; tanpa constraint DB | `Accepted Risk` | `OrderService::FLOW` `:27-31`; `OrderIntegrityTest:547`; `BiOwnerRemediationTest::test_legacy_status_is_rejected_by_v2_without_backfill_or_auto_mapping`; `BI_V2_INTERNAL_CONTRACT.md:23` menyatakan eksplisit tidak ada jaminan database |
| `SoftDeletes` pada 5 model core | **Opsi B** — V1 kembali `forceDelete()`, V2 tetap soft delete; tanpa revisi Q-20/Q-21/Q-28 | `Verified` | `OrderController.php:609`, `PengeluaranController.php:91`, `UserController.php:127`; test hard-delete V1 dan void V2 tetap lolos |
| Permission `bi.*` via V1 | **Tidak ada via V1** — ditolak di `/role-permission` dan `/user-permission`; matriks BI hanya lewat migration/kontrak | `Verified` | Dua request + controller guard; `BiOwnerRemediationTest::test_bi_permissions_are_rejected_by_v1_role_and_user_permission_endpoints`, `::test_non_admin_roles_cannot_manage_v1_permissions`, `::test_v1_core_permission_management_still_works` |

### 5.2 File yang diubah

| File | Perubahan |
|---|---|
| `backend/app/Http/Requests/Api/V1/Permission/UpdateRolePermissionRequest.php` | Closure rule menolak `permissions.*.name` berprefiks `bi.`; rule status diperbaiki dari `in:GRANT REVOKE DENY` menjadi `in:GRANT,REVOKE,DENY`. |
| `backend/app/Http/Requests/Api/V1/Permission/UserPermissionOverrideRequest.php` | Closure rule menolak `permission_name` berprefiks `bi.`; rule status diperbaiki menjadi `in:GRANT,DENY,INHERIT`. |
| `backend/app/Http/Controllers/Api/V1/RolePermissionController.php` | Guard `assertV1PermissionName()` pada update role dan override user; daftar `index()` dan `showUserOverrides()` menyembunyikan `bi.*`. Permission core V1 tetap normal. |
| `backend/app/Http/Controllers/Api/V1/OrderController.php` | `pembayaran()->withTrashed()->exists()`; guard `refunds` (FK `restrictOnDelete`); `forceDelete()` menggantikan `delete()`. |
| `backend/app/Http/Controllers/Api/V1/PengeluaranController.php` | `forceDelete()`; generator kode memakai `Pengeluaran::withTrashed()`. |
| `backend/app/Http/Controllers/Api/V1/UserController.php` | `forceDelete()`; guard owner terakhir secara eksplisit menghitung hanya owner aktif (`whereNull('deleted_at')`) agar owner soft-deleted tidak membuka jalan menghapus owner aktif terakhir. |
| `backend/app/Http/Controllers/Api/V2/AuditController.php` | Spec kelima `antar_jemput`: `withTrashed()->whereNotNull('void_at')`, referensi `AJ-{id}`, `biaya_aktual`, `status_antar_jemput`, `id_antar_jemput` pada `source_reference`. |
| `backend/app/Services/V2/Report/ReportDataset.php` | Filter `whereNull('deleted_at')` pada `voidRows()` dicabut; baris void soft-deleted tetap masuk RPT-12. |
| `backend/tests/Feature/BiOwnerRemediationTest.php` | 10 test baru: regression V1/V2 permission, negatif 4 role, delete/soft-delete, generator kode, RPT-12 aktif vs soft-deleted, audit void `antar_jemput`, Q-30/Q-32, Q-36. |
| `docs/bi/BI_V2_INTERNAL_CONTRACT.md` | Pengecualian V1 force-delete dan security fix dicatat; Q-36 dinyatakan eksplisit sebagai otorisasi aplikasi saja; `bi.*` dinyatakan tidak dikelola via V1. |
| `docs/bi/BI_OWNER_REVIEW.md` | Bagian 1–5 tetap sebagai catatan audit awal; Bagian 5 ini menambahkan status dan bukti remediasi. |

Catatan: `LogisticsService::void` **tidak diubah**. Menambahkan soft delete di write-path akan menyembunyikan tugas void dari `LogisticsController`, KPI, dan RPT-09. Perbaikan dilakukan di register audit (`AuditController`, `ReportDataset`) sesuai spesifikasi Q-28.

### 5.3 Pengujian wajib dan hasil aktual

Semua perintah dijalankan di `/mnt/Data/coding/app-laundry/backend` dengan `--env=testing`; guard `Tests\TestCase:12-26` menolak koneksi/database selain `mysql/laundry_phase1_test`.

| Pengujian | Perintah | Hasil |
|---|---|---|
| Fokus remediasi | `php artisan test --env=testing --filter=BiOwnerRemediationTest` | **10/10 passed, 126 assertions** |
| Regression penuh | `php artisan test --env=testing` | **92 test, 91 passed, 1 failed, 1.617 assertions**. Satu kegagalan: `RolePermissionTest::test_admin_only_has_read_permissions` — pre-existing, lihat 5.5. |
| Regression V2 | `php artisan test --env=testing --filter=V2` | **74/74 passed, 1.404 assertions** |
| Syntax | `php -l` pada 9 file PHP yang diubah/test | **No syntax errors detected** |

Cakupan test fokus: permission core V1 GRANT/REVOKE/override/INHERIT; penolakan `bi.*` pada grant role dan override user; 403 untuk Owner/Admin-target/Karyawan/Kurir (Owner, Karyawan, Kurir sebagai actor; Admin sebagai actor positif); hard delete order/pengeluaran/user; payment soft-deleted tetap memblokir hapus order; refund FK guard; generator kode mengabaikan baris soft-deleted; owner terakhir tetap dilindungi walau ada owner soft-deleted; RPT-12 memuat order void soft-deleted dan tidak memuat expense aktif; `antar_jemput` void masuk `/audit/void` dan RPT-12; RPT-08 `Belum final` tetap terbaca dan diekspor; transisi status legacy ditolak V2.

### 5.4 Status setiap temuan

> Status pada tabel ini adalah **snapshot saat remediasi awal, sebelum UAT**. Status akhir pasca-UAT ada di Bagian 7; tabel ini sengaja dipertahankan sebagai catatan riwayat.

| # | Temuan | Status | Bukti / catatan |
|---|---|---|---|
| 1 | Phase 8 belum dimulai | `Waiting Owner Decision` | UAT/backfill/deploy sengaja tidak dijalankan; menunggu persetujuan lanjutan. |
| 2 | PRD resmi belum diselaraskan | `Waiting Owner Decision` | PRD resmi tidak diubah sesuai batasan; revisi terpisah perlu persetujuan. |
| 3 | Bukti persetujuan formal per tahap | `Waiting Owner Decision` | Tidak diubah; bukan defect kode. |
| 4 | `RolePermissionTest` gagal | `Waiting Owner Decision` | Baseline Git dibuktikan di 5.5; test/seeder tidak diubah karena pilihan perbaikannya memerlukan Owner. |
| 5 | Q-11 tidak divalidasi saat tulis | `Open` | Masih menjadi skenario UAT. |
| 6 | Q-16 auto-exclusion order batal | `Open` | Masih menjadi skenario UAT. |
| 7 | Refund `reject`/`void` baru sebatas route | `Open` | Masih menjadi skenario UAT. |
| 8 | Uji negatif permission tidak lengkap | `Verified` | `BiOwnerRemediationTest` menambah negatif Owner/Karyawan/Kurir + positif Admin untuk endpoint permission V1; V2 sudah memiliki `PermissionAndCompatibilityTest`. Catatan: matriks UAT lintas endpoint tetap di Bagian 2.5. |
| 9 | Manual expense dapat mengirim source tanpa duplicate key | `Open` | Tidak diubah. |
| 10 | Flag expense dapat di-clear dua langkah | `Open` | Membutuhkan aturan bisnis/UAT. |
| 11 | Rekonsiliasi RPT-04/05/11/13/14 | `Open` | Tidak diubah. |
| 12 | Ekspor semua laporan × periode | `Open` | Remediasi hanya menambah ekspor RPT-08 `Belum final`; matriks lengkap tetap UAT. |
| 13 | `mergeKpi()` berpotensi menimpa agregat | `Open` | Tidak diubah. |
| 14 | Metadata KPI readiness usang | `Open` | Tidak diubah. |
| 15 | Label “Laba Bersih” di UI V1 | `Waiting Owner Decision` | Perlu keputusan pengecualian legacy. |
| 16 | Q-34 actor outlet diperluas | `Waiting Owner Decision` | Perlu konfirmasi mapping role kasir/outlet. |
| 17 | Q-32 timezone & `Belum final` | `Verified` | Makna `Belum final` sudah dikonfirmasi dan diuji tidak memblokir akses/ekspor. Batas timezone lintas bulan tetap catatan UAT. |
| 18 | QD-13 hard-coded `0` | `Open` | Tidak diubah. |
| 19 | Constraint DB attempt/over-allocation | `Open` | Keputusan Q-36 tidak diperluas ke constraint lain. |
| 20 | Backfill historis | `Waiting Owner Decision` | Tahap 8 tertunda sesuai instruksi. |
| 21 | `SoftDeletes` mengubah delete V1 | `Verified` | Opsi B diterapkan; test hard-delete V1 dan void V2 lolos. |
| 22 | Eskalasi `bi.*` via V1 | `Verified` | Ditolak di kedua endpoint; permission core V1 tetap berfungsi; negatif 4 role lolos. |
| 23 | `/audit/void` tanpa `antar_jemput`; RPT-12 buang soft-deleted | `Verified` | Kedua register kini memuat `antar_jemput` dan baris void soft-deleted; write-path logistik tidak diubah. |
| 24 | Q-36 read-only bukan constraint DB | `Accepted Risk` | Owner memilih otorisasi aplikasi saja; dokumen kontrak menyatakan eksplisit tidak ada jaminan database. |

Status keputusan yang terdampak di luar nomor 1–24 (snapshot pra-UAT): Q-30/Q-32 = `Verified` untuk interpretasi penanda data; Q-36 = `Accepted Risk`. Bukti baseline `RolePermissionTest` juga `Verified`, tetapi status temuan #4 pada saat itu tetap `Waiting Owner Decision`; setelah Owner memilih mempertahankan `users.create` Admin, test diselaraskan dan lolos 11/11 (lihat Bagian 7).

### 5.5 Bukti baseline `RolePermissionTest` (bukan asumsi)

| Bukti | Hasil |
|---|---|
| `git diff HEAD -- backend/tests/Feature/RolePermissionTest.php backend/database/seeders/RolePermissionSeeder.php` | **Kosong** — kedua file tidak diubah oleh pekerjaan BI V2 maupun remediasi ini. |
| `git log -1 --format='%h %ad %s' --date=short -- backend/tests/Feature/RolePermissionTest.php` | `cb1748f 2026-11-28 feat: add role and permission management` |
| `git log -1 --format='%h %ad %s' --date=short -- backend/database/seeders/RolePermissionSeeder.php` | `de040a3 2026-11-28 feat: owner dashboard, simplify order statuses, and courier UI improvements` |
| `git merge-base --is-ancestor cb1748f de040a3; echo $?` | `0` — test mendahului seeder dalam riwayat yang sama. |
| `git show de040a3:backend/database/seeders/RolePermissionSeeder.php` `:66-74` | `$admin->syncPermissions([... 'users.create', 'users.update', 'users.delete', ...])` |
| `git show cb1748f:backend/tests/Feature/RolePermissionTest.php` `:69-98` | `users.create` ada di `$writePermissions`, lalu `assertFalse(...)` — kontradiksi dengan seeder. |

Kesimpulan saat remediasi awal: kegagalan `test_admin_only_has_read_permissions` adalah **mismatch test lama vs seeder V1 aktif yang sudah ada sebelum V2**, bukan regresi V2 dan bukan efek remediasi. **Tindak lanjut (Bagian 7):** Owner memilih mempertahankan `users.create` Admin; test diselaraskan dengan seeder additive dan kini lolos dalam regresi V1 11/11.

### 5.6 Batasan yang dipatuhi

- Tidak menjalankan UAT, backfill, dry-run produksi, atau deploy.
- Tidak menjalankan migration di database selain `laundry_phase1_test` (test memakai `RefreshDatabase` + guard `Tests\TestCase`).
- Tidak mengubah `docs/prd/prd-2.0.md` atau PRD resmi lainnya.
- Tidak commit atau push; dua stash existing tidak disentuh.
- Semua pekerjaan existing dipertahankan; perubahan dibatasi pada file yang tercantum di 5.2.
- Keputusan bisnis yang masih ambigu tidak diubah tanpa persetujuan Owner.

---

## 6. Penutup

Audit awal menyimpulkan implementasi BI V2 berada pada `/api/v2` dan sebagian besar keputusan Owner memiliki bukti kode/test. Setelah persetujuan Owner, temuan blocker dan major yang dapat diselesaikan tanpa keputusan bisnis tambahan telah diremediasi dan diuji seperti tercatat di Bagian 5: eskalasi `bi.*` lewat V1 ditutup, kontrak hard-delete V1 dipulihkan dengan tetap mempertahankan `SoftDeletes` untuk V2, register void mencakup `antar_jemput` dan baris soft-deleted, serta makna `Belum final` dan Q-36 ditegaskan sesuai pilihan Owner.

Dokumen ini **bukan sign-off produksi**. Temuan yang memerlukan UAT, backfill, persetujuan PRD, konfirmasi mapping role, atau keputusan administrative tetap berstatus `Open`/`Waiting Owner Decision`. Satu kegagalan full suite (`RolePermissionTest`) tetap `Waiting Owner Decision` karena baseline Git membuktikannya sebagai mismatch lama, bukan regresi, dan memperbaikinya memerlukan pilihan Owner.

Rancangan UAT Owner disajikan terpisah di `docs/bi/BI_UAT_PLAN.md`; hasil eksekusi dan penutupan temuan ada di `docs/bi/BI_UAT_RESULT.md` dan Bagian 7 di bawah.

Catatan penutup ini berlaku pada saat remediasi awal. Status terkini, termasuk UAT yang telah dijalankan ulang, dirangkum di Bagian 7.

---

## 7. UAT ulang dan status akhir (29 November 2026)

Setelah Owner menyetujui remediasi lanjutan, UAT dijalankan ulang dengan data sintetis berpenanda `UAT-` pada field yang dikontrol harness (kode pesanan/pembayaran otomatis tetap memakai generator aplikasi) hanya di `mysql/laundry_phase1_test`. Rincian langkah ada di `docs/bi/BI_UAT_RESULT.md`; bukti mentah ada di `/tmp/opencode/uat/evidence/results.json` (salinan final `results_final.json`).

### 7.1 Hasil eksekusi

| Item | Hasil |
|---|---|
| Proses PHPUnit UAT | 36 (22 skenario + UAT-18 per 14 laporan), dijalankan berurutan |
| Langkah terekam | 509 |
| Mismatch ekspektasi / `FATAL` / status 0 | 0 / 0 / 0 |
| Matriks hak akses UAT-19 | 75/75 sesuai matriks |
| Ekspor UAT-18 | 140 permintaan, `failed_count=0` |
| Full suite | 118/118 passed, 2.096 assertions |
| Regresi V1 / V2 | 11/11 (162 assertions) / 94/94 (1.779 assertions) |
| Migrasi uji | `2026_11_29_000007_add_refund_evidence_fields` additive/nullable, hanya di `laundry_phase1_test` |

Empat mismatch awal (UAT-19 langkah 7, dua langkah UAT-20, UAT-22 langkah 4) berasal dari ekspektasi harness sebelum remediasi: anti-duplikat #9 mengembalikan 409, validasi `bi.*` mengembalikan 422, dan guard delete V1 mengembalikan 422. Ekspektasi diselaraskan dengan keputusan Owner, lalu ketiga skenario dijalankan ulang dan bersih.

### 7.2 Penutupan 12 temuan UAT

| Temuan | Keputusan Owner | Status akhir | Bukti ringkas |
|---|---|---|---|
| UAT-F-01 | #5/#19 | `Fixed/Verified` | `change_amount`/`parent_attempt_id` klien ditolak 422 (UAT-06) |
| UAT-F-02 | #17 | `Fixed/Verified` | Timestamp API V2 ISO UTC eksplisit berakhiran `Z` (UAT-07/08/09) |
| UAT-F-03 | #19 | `Fixed/Verified` | Retry hanya endpoint khusus; parent server-side (UAT-08) |
| UAT-F-04 | #18 | `Fixed/Verified` | Bukti + verifikasi Owner wajib sebelum `pay()` (UAT-10) |
| UAT-F-05 | #10 | `Fixed/Verified` | Flag Q-12.5 satu arah; clear hanya koreksi Owner (UAT-13) |
| UAT-F-06 | #9 | `Fixed/Verified` | Fingerprint server-side 409 + override Owner (UAT-14) |
| UAT-F-07 | #14 | `Fixed/Verified` | 95 KPI diaudit; readiness diperbarui hanya yang terbukti (UAT-15/16) |
| UAT-F-08 | #11/#13 | `Fixed/Verified` | RPT-13 count vs rupiah; `mergeKpi()` tolak unit incompatible (UAT-17) |
| UAT-F-09 | #15 | `Fixed/Verified` | Label `Selisih Pendapatan dan Pengeluaran` di backend/API/UI V2/laporan/PDF/XLSX; UI V1 tidak diubah |
| UAT-F-10 | #18 | `Fixed/Verified` | QD-13 memakai `VoidRegisterService` yang sama dengan RPT-12 (UAT-17/21) |
| UAT-F-11 | #4/#21/#22 | `Fixed/Verified` | Seeder additive; `RolePermissionTest` 11/11; `bi.*` ditolak V1 (UAT-20/22) |
| UAT-F-12 | verifikasi isi | `Fixed/Verified` | Berkas JSON/PDF/XLSX nyata disimpan dan isinya dibaca |

Keputusan lama tetap dipatuhi: Q-30/Q-32 `Belum final` non-blocking; Q-36 `Accepted Risk` (otorisasi aplikasi tanpa constraint DB); V1 `forceDelete()`, V2 soft delete; `bi.*` tidak dikelola lewat V1; semua endpoint BI di `/api/v2`.

### 7.3 Bukti ekspor yang diperiksa

`backend/storage/app/bi-v2-uat-evidence/RPT-01.{json,pdf,xlsx}` dan `RPT-11.{json,pdf,xlsx}`: JSON valid, PDF 1.7 tiga halaman, XLSX OOXML dua sheet (`Ringkasan`, `Detail`). `pdftotext` dan `unzip` menunjukkan prefiks `UAT-` serta label `Selisih Pendapatan dan Pengeluaran`; detail RPT-01 memuat `UAT-ORDER-0001`, `UAT-PAY-0001`, `UAT-REFUND-0001`.

### 7.4 Sign-off Owner dan batasan

Owner resmi menyetujui UAT BI V2 sebagai **Approved / Passed by Owner** pada **29 November 2026**, berdasarkan `BI_UAT_RESULT.md`, `BI_V2_OWNER_DECISIONS.md`, dan `BI_V2_INTERNAL_CONTRACT.md`. Pencatatan ini tidak mengubah hasil pengujian, angka, atau bukti yang sudah tercatat.

- **Q-36 Accepted Risk diterima secara eksplisit:** status legacy dan `proses_laundry` read-only hanya lewat otorisasi aplikasi V2; tidak ada constraint/check/trigger database untuk penulisan langsung di luar aplikasi; tidak ada historical backfill atau auto-mapping status lama.
- Status akhir: Phase 0–7 selesai secara teknis; remediasi `UAT-F-01`…`UAT-F-12` `Fixed/Verified`; UAT-01…UAT-22 `Terverifikasi`; UAT Sign-off `Approved`; Q-36 `Accepted Risk`; historical backfill dan production deployment **belum diotorisasi**; Phase 8 deployment **belum dilaksanakan**.
- Tidak ada production deploy, historical backfill, perubahan PRD resmi, commit, push, merge, stash, reset, checkout worktree, atau migrasi di luar `laundry_phase1_test`; dua stash existing tidak disentuh.
- `RolePermissionSeeder` dijalankan ulang setelah full suite karena `RefreshDatabase` mereset seed; tidak memakai `syncPermissions()`.

| Peran | Nama | Tanggal | Tanda tangan |
|---|---|---|---|
| Owner (sign-off UAT akhir) | Owner | 29 November 2026 | Approved / Passed by Owner |
| Admin/fasilitator | | | |
| Implementor | | | |

Catatan: kolom Owner memakai peran `Owner` karena nama personal tidak tersedia; tidak ada identitas yang ditambahkan.

**Proses berhenti di sini** setelah sign-off dicatat, menunggu instruksi Owner berikutnya. UAT Sign-off tidak sama dengan persetujuan backfill atau deployment.
