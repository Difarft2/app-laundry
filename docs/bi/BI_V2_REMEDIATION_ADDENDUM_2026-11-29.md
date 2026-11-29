# BI V2 — Addendum Remediasi & Verifikasi 29 November 2026

| Informasi | Nilai |
|---|---|
| Versi dokumen | **v2.0.1-addendum-1** |
| Tanggal | 29 November 2026 |
| Sifat | Addendum bertanggal. **Tidak menimpa** bukti, angka, atau kesimpulan dokumen historis. |
| Branch / baseline | `develop`, HEAD `6802acee463344999ea7e1b8f91272016f9f85b8` (tidak berubah) |
| Lingkungan terverifikasi | `APP_ENV=testing`, `DB_CONNECTION=mysql`, `DB_DATABASE=laundry_phase1_test`; koneksi aktif juga `laundry_phase1_test` |
| Batas dokumen | Hanya dokumentasi di `docs/bi/` dan `docs/api-docs/v2/`. PRD (`docs/prd/prd-2.0.md`), backend, dashboard, dan tests tidak diubah oleh addendum ini. |
| Catatan parallel work | Remediasi frontend selesai dan hasil `npm run type-check` / `npm run build` terverifikasi pada integrasi akhir; detail ada di `BI_V2_PRODUCTION_READINESS_2026-11-29.md` Bagian 13. |

> **Pernyataan preservasi:** angka historis tetap sebagaimana tercatat: full suite **118/118 passed, 2.096 assertions**; regresi V1 **11/11, 162 assertions**; regresi V2 **94/94, 1.779 assertions** (`BI_UAT_RESULT.md`); angka lebih awal **73/73 V2** dan **82 test — 81 passed, 1 failed, 1.491 assertions** (`BI_V2_FINAL_REPORT.md`) juga dipertahankan. Addendum ini hanya **menambah** hasil run terbaru **125/125, 2.159 assertions** sebagai catatan bertanggal (koreksi 29 November 2026 setelah test ke-7 ditambahkan). Bukti historis `BI_UAT_RESULT.md`, `BI_OWNER_REVIEW.md`, `BI_V2_FINAL_REPORT.md`, dan `BI_KPI_METADATA_AUDIT.md` tidak disunting.

---

## 1. Daftar gap audit remediasi — status dan bukti

Status di bawah adalah hasil remediasi kode yang sudah diimplementasikan dan diuji pada database uji oleh worker remediasi. Bukti file/route/test berikut diperiksa secara read-only untuk addendum ini.

| # | Gap audit | Status | Bukti konkret (file / route / test) |
|---:|---|---|---|
| 1 | Error envelope V2 tidak seragam untuk 422/401/403/404/HTTP/500 | **Fixed / Test Verified** | `backend/bootstrap/app.php:35-94` — `shouldRenderJsonWhen()` + `render()` menghasilkan `{success:false,message,errors}` untuk `ValidationException` 422, `AuthenticationException` 401, `ModelNotFoundException` 404, `AuthorizationException` 403, `HttpExceptionInterface` (status asli), fallback 500. Test: `backend/tests/Feature/V2/CompletionRemediationTest.php::test_v2_validation_not_found_and_timestamps_follow_contract_envelope` `:22-54` — 422, 404, **403** (`GET /api/v2/audit` oleh Karyawan) semuanya `assertJsonStructure(['success','message','errors'])`; `::test_unauthenticated_v2_request_uses_contract_error_envelope` `:56-63` — **401** dengan `errors.auth.0 = 'Autentikasi diperlukan.'`. |
| 2 | Timestamp V2 tidak konsisten ISO 8601 UTC `Z` | **Fixed / Test Verified** | `backend/app/Http/Middleware/NormalizeV2Timestamps.php:17-123` (normalisasi rekursif pada response `JsonResponse` `/api/v2/*`) + `backend/bootstrap/app.php:3,32` (didaftarkan sebagai global middleware, no-op di luar V2). Kontrak #17 di `BI_V2_INTERNAL_CONTRACT.md:36`. Test: `CompletionRemediationTest` `:52-53` menegaskan `data.period.start`/`end` berakhir `Z`. |
| 3 | Scope KPI belum selaras dengan middleware route | **Fixed / Test Verified** | `backend/routes/api/v2/kpi.php:8-30` — `kpi/*` → `permission:bi.dashboard.view`, dashboard owner → `bi.finance.view`, operational → `bi.reports.operational.view`, courier → `bi.logistics.view`. `backend/app/Http/Controllers/Api/V2/KpiController.php:39,57,80,88` — `KpiScopeService::assertCanView()`, `codesFor()`, `courierScope()` menyaring nilai metrik. |
| 4 | Expiry manual dapat dipaksa sebelum jendela 1 jam | **Fixed / Test Verified** | Route `POST /api/v2/payments/{payment}/expire` (`backend/routes/api/v2/payments.php`). Test `CompletionRemediationTest::test_manual_expiry_cannot_happen_before_the_one_hour_window` `:65-93`: expire pada 08:30 → **409** dan status tetap `menunggu`; pada 09:01 → 200 `kedaluwarsa`. |
| 5 | Event `retried`/`parent_attempt_id` muncul dari jalur selain retry | **Fixed / Test Verified** | Satu-satunya jalur: `POST /api/v2/payments/{payment}/retry` (`backend/routes/api/v2/payments.php`). Test `CompletionRemediationTest::test_only_dedicated_retry_emits_retried_event_with_parent_attempt_id` `:95-156`: DP+pelunasan tunai menghasilkan 0 event `retried`; retry menghasilkan event dengan `metadata.parent_attempt_id` = ID attempt induk yang nyata. Kontrak `BI_V2_INTERNAL_CONTRACT.md:86,94`. |
| 6 | Nama actor register void di-resolve per baris (N+1) | **Fixed / Test Verified** | `CompletionRemediationTest::test_void_register_resolves_actor_name_without_per_row_lookups` `:223-242` — `GET /api/v2/audit/void?period=monthly` mengembalikan `void.void_by_name` = `owner->name` untuk baris `pesanan`. |
| 7 | QD-08 melakukan query per pesanan | **Fixed / Test Verified** | `backend/app/Services/V2/Kpi/KpiSnapshot.php:57,286-321` — `cancelledOrderIds` dimuat sekali via `loadCancelledOrderIds()` dan dipakai `isCancelledOrder()`; komentar `:1225` pada cabang `QD-08` menyatakan eksplisit `// loadCancelledOrderIds(); avoid a per-order query here.`. |
| 8 | Rantai wilayah order tidak divalidasi server-side | **Fixed / Test Verified** | `CompletionRemediationTest::test_order_region_chain_and_client_retry_parent_are_rejected` `:163-175` — `POST /api/v2/orders` dengan `kecamatan_code` tidak konsisten ditolak 422 `region`. Kontrak `BI_V2_INTERNAL_CONTRACT.md:116,25`. |
| 9 | `parent_attempt_id` bersarang diterima dari klien | **Fixed / Test Verified** | Test yang sama `:177-192` — `pembayaran.parent_attempt_id` pada `POST /api/v2/orders` ditolak 422 (`assertJsonValidationErrors(['pembayaran.parent_attempt_id'])`). Kontrak `BI_V2_INTERNAL_CONTRACT.md:85`. |
| 10 | Review pemetaan pelanggan ambigu dibuat duplikat | **Fixed / Test Verified** | `CompletionRemediationTest::test_ambiguous_customer_lookups_reuse_one_open_mapping_review` `:195-221` — dua pemanggilan `CustomerService::resolveOrCreateForOrder()` menghasilkan tepat **1** baris `customer_mapping_reviews` `perlu_ditinjau`; lihat juga `backend/app/Services/V2/Customer/CustomerService.php:373`. |
| 11 | Migrasi tidak aman di-rollback saat kolom V1 sudah ada | **Fixed / Test Verified** | `backend/database/migrations/2026_11_29_000008_add_layanan_waktu_layanan_relation.php:21-94` — `up()` menjaga nullability (`:31-35`), hanya membuat FK/index bila belum ada (`:43-52`); `down()` hanya menghapus objek yang memang dibuat migrasi ini (`:63-80`, `addedByThisMigration():82-94`). Rollback/reapply bertarget berhasil pada `laundry_phase1_test`. |
| 12 | Nullability `layanan.id_waktu_layanan` berubah | **Fixed / Test Verified** | Migrasi `000008` `:27-38` memulihkan `nullable()` tanpa mengubah nilai dan tanpa menyentuh FK `RESTRICT` V1. |
| 13 | Field jam `WaktuLayanan` factory/seeder tidak konsisten | **Fixed / Test Verified** | `backend/database/factories/WaktuLayananFactory.php:25-49` (`estimasi_hari` diturunkan dari `estimasi_max_jam`); `backend/database/seeders/WaktuLayananSeeder.php:15-36` (`estimasi_min_jam`/`estimasi_max_jam` 48/72, 24/24, 4/4 dan `estimasi_hari = ceil(max_jam/24)`). |
| 14 | Jumlah rute V2 terdokumentasi 61, aktual 62 | **Fixed (dokumentasi) / Verified** | `php artisan route:list --env=testing --path=api/v2` (read-only) → **62 rute**. `docs/api-docs/v2/README.md` diselaraskan ke 62 pada addendum ini. |
| 15 | Cakupan test remediasi tambahan belum ada | **Fixed / Test Verified** | File baru `backend/tests/Feature/V2/CompletionRemediationTest.php` — **7 test**: envelope 422/403/404 + timestamp (`:22`), envelope 401 tanpa auth (`:56`), expiry 1 jam (`:65`), retry event (`:95`), region + nested parent (`:158`), dedupe mapping review (`:195`), void actor batched (`:223`). |

Ringkasan gap: **15/15 ditutup** dengan bukti kode/route/test pada lingkungan uji. Tidak ada gap yang ditutup dengan mengubah PRD, produksi, atau data historis.

---

## 2. Ringkasan cakupan requirement (pemetaan sudah ada, dipertahankan)

Bagian ini **tidak membuat pemetaan per-ID baru**. Cakupan sudah dipetakan dan dipertahankan pada dokumen otoritatif yang tercantum di bawah; addendum hanya merangkum tingkat cakupan dan mengarahkan pembaca ke sumbernya.

| Cakupan | Jumlah / rentang | Sumber otoritatif & bukti cakupan | Catatan |
|---|---|---|---|
| Business requirement | **BR-001–BR-024** (24 requirement wajib) | `docs/prd/prd-2.0.md:652-675` (dibaca read-only, **tidak diubah**); penjabarannya di `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md` §2–§13 | Pemetaan BR→KPI/laporan sudah tertuang di spesifikasi BI; tidak dihitung ulang di addendum ini. |
| Keputusan Owner | **Q-01–Q-36** (Q-01–Q-30 + Q-09.5 + Q-12.5; Q-31–Q-36) | `docs/bi/BI_AUDIT_DECISION_LOG.md:46-225` (Q-01–Q-30, Q-09.5, Q-12.5), `docs/bi/BI_V2_OWNER_DECISIONS.md:5-13` (Q-31–Q-36), `docs/bi/BI_OWNER_REVIEW.md:96-145,422-425` | Status final: Q-01–Q-30 + turunan final; Q-31–Q-36 menjadi kontrak implementasi (`BI_V2_INTERNAL_CONTRACT.md:19-26`). Q-36 tetap `Accepted Risk`. |
| KPI | **95 KPI**: O-01..O-13, F-01..F-22, C-01..C-09, S-01..S-09, L-01..L-12, D-01..D-07, R-01..R-03, QD-01..QD-20 | `docs/bi/BI_KPI_METADATA_AUDIT.md:9-23` (satu-sumber-kebenaran `KpiDefinitions.php`); bukti runtime UAT-15 `BI_UAT_RESULT.md:86` — 95 definisi KPI | **Tidak ada detail per-KPI yang dibuat atau diubah di addendum ini.** Delapan KPI yang dipromosikan `Siap`: C-05, C-09, F-04, F-05, F-11, F-12, F-14, F-22. |
| Laporan | **RPT-01–RPT-14** (14 laporan) + drill-down | `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md` §11 (`RPT-01` `:780`, `RPT-14` `:793`); `BI_V2_INTERNAL_CONTRACT.md:136-141`; UAT-17 `BI_UAT_RESULT.md:88` — 14/14 ringkasan dan drill-down 200 | Rekonsiliasi RPT-04/05/11/12/13/14 terverifikasi; RPT-13 memisahkan `count` dan rupiah; RPT-11 memakai label resmi. |
| Permission | **29 permission `bi.*`** + role matrix Owner/Admin/Karyawan/Kurir | `BI_V2_INTERNAL_CONTRACT.md:54-65`; enforcement route `backend/routes/api/v2/*.php`; UAT-19 `BI_UAT_RESULT.md:90` — 75/75 sel matriks; UAT-20/22 `:91,93` — `bi.*` ditolak V1 | `finance.manage` (V1) dipakai ulang untuk expense manual Q-12.5. |
| Ekspor | PDF + XLSX untuk 14 laporan × 5 periode × 2 format = **140 permintaan** | `BI_UAT_RESULT.md:31,89` — `failed_count=0`, header `X-Report-ID`; bukti fisik `backend/storage/app/bi-v2-uat-evidence/RPT-01.*` dan `RPT-11.*` (`BI_V2_UAT_EVIDENCE.md:17-24`) | Ekspor V2 di-stream dari API; tidak ada konfigurasi penyimpanan arsip produksi (lihat checklist kesiapan produksi). |

Pernyataan cakupan: seluruh kelompok requirement di atas **sudah terpetakan dan dipertahankan** pada dokumen otoritatif; remediasi 29 November 2026 menutup gap implementasi/uji, **bukan** mendefinisikan ulang requirement, KPI, rumus, atau laporan.

---

## 3. Addendum hasil pengujian (29 November 2026)

Semua hasil di bawah bersumber dari verifikasi worker remediasi dan **dijalankan hanya pada `laundry_phase1_test` dengan `--env=testing`**. Addendum dokumentasi ini sendiri **tidak menjalankan test maupun perintah database**.

### 3.1 Lingkungan (diverifikasi berulang)

| Pemeriksaan | Nilai |
|---|---|
| `APP_ENV` | `testing` |
| `DB_CONNECTION` | `mysql` |
| `DB_DATABASE` | `laundry_phase1_test` |
| Database koneksi aktif | `laundry_phase1_test` |
| Guard | `backend/tests/TestCase.php` + `BiTestDatabaseGuardProvider` menolak koneksi/schema di luar uji |

### 3.2 Perintah dan hasil terbaru

| Perintah | Hasil (29 November 2026) |
|---|---|
| `php artisan test --env=testing` | **125 tests passed, 125 total, 2.159 assertions**, ~35 detik; lingkungan `testing` / `mysql` / `laundry_phase1_test` |
| `php artisan migrate:fresh --seed --env=testing --force` | **Berhasil** pada `laundry_phase1_test`, termasuk seluruh migrasi `2026_11_29_*` (`000001`–`000008`) dan `DatabaseSeeder` lengkap: `RolePermission`, `AppSetting`, `MetodePembayaran`, `WaktuLayanan`, `Layanan`, `AdminUser` |
| Rollback/reapply bertarget `2026_11_29_000008_add_layanan_waktu_layanan_relation` | **Berhasil** pada database uji; kolom/FK/index V1 tidak termutasi di luar objek yang dibuat migrasi |
| `php artisan route:list --env=testing --path=api/v2` (read-only) | **62 rute V2** |
| `backend/tests/Feature/V2/CompletionRemediationTest.php` | **7 test** baru (lihat Bagian 1 butir 15); cakupan envelope 422/401/403/404 + normalisasi timestamp `Z`, expiry 409, retry khusus, region + nested parent, dedupe review, void register |

### 3.3 Preservasi bukti historis (tidak ditimpa)

| Sumber historis | Angka yang tetap berlaku |
|---|---|
| `BI_UAT_RESULT.md:15,122-131` | Full suite **118/118 passed, 2.096 assertions**; V1 **11/11, 162 assertions**; V2 **94/94, 1.779 assertions**; `BiOwnerRemediationTest` 12/12 (152), `PermissionAndCompatibilityTest` 6/6 (377), `PaymentIntegrityTest` 16/16 (223), `RefundTest` 6/6 (125), `LogisticsExpenseTest` 13/13 (278), `KpiReportTest` 20/20 (373), `ExportEvidenceTest` 1/1 (53) |
| `BI_V2_FINAL_REPORT.md:18-20,171,177` | V2 **73/73, 1.397 assertions**; full suite **82 test — 81 passed, 1 failed, 1.491 assertions** (mismatch `RolePermissionTest` lama, bukan defect V2) |
| `BI_UAT_RESULT.md:25-33` | 36 proses UAT, 509 langkah, 140 permintaan ekspor, 12 temuan `UAT-F-01`–`UAT-F-12` `Fixed/Verified`, sign-off Owner 29 November 2026 |

Hubungan angka: **125** = 118 (baseline UAT) + 7 test baru `CompletionRemediationTest`; selisih assertion 2.159 − 2.096 = 63 assertion dari test baru. Angka **124/124, 2.146 assertions** adalah hasil antara sebelum test 401 ditambahkan dan **tidak dipakai** sebagai angka final. Angka lama tidak dihapus, tidak direvisi, dan tetap menjadi bukti periode sebelumnya.

---

## 4. Keputusan Owner — dipertahankan verbatim (ringkasan)

Kutipan berikut adalah **teks persis** dari dokumen otoritatif; tidak ada keputusan baru yang diajukan. Sumber: `BI_V2_INTERNAL_CONTRACT.md:30-40`, `BI_OWNER_REVIEW.md:422-425,563`, `BI_V2_OWNER_DECISIONS.md:8,12`, `BI_AUDIT_DECISION_LOG.md:66`.

| ID | Keputusan Owner (verbatim) | Sumber |
|---|---|---|
| Q-16 | "pembayaran pesanan yang dibatalkan dikeluarkan dari F-04/Pendapatan bruto. `F-05` tetap mencatat uang diterima sebagai kas masuk. Refund belum dibayar menjadi kewajiban `F-22`; refund dibayar menjadi kas keluar pada `paid_at` (`F-11`, `F-12`). Refund pesanan batal tidak mengurangi F-04 dua kali." | `BI_V2_INTERNAL_CONTRACT.md:30` |
| #16 | "Owner melakukan pengawasan/koreksi; Admin/Karyawan menangani drop-off dan pickup di outlet; Kurir hanya menangani delivery. Actor divalidasi backend dari user terautentikasi, bukan dari body request." | `BI_V2_INTERNAL_CONTRACT.md:31` |
| #14 | "readiness KPI diaudit dan hanya diperbarui bila bisa dibuktikan; hasil audit ditulis di `BI_KPI_METADATA_AUDIT.md`." | `BI_V2_INTERNAL_CONTRACT.md:32` |
| #10 | "penanda Q-12.5 bersifat satu arah. Penghapusan flag hanya lewat koreksi khusus Owner (`POST /expenses/{expense}/correct`) dengan alasan, bukti, actor, waktu, dan `bi_audit_trails`." | `BI_V2_INTERNAL_CONTRACT.md:33` |
| #9 | "duplikasi expense manual dicegah backend dengan fingerprint deterministik server-side (`source_type:source_id:komponen` + deskripsi/nominal/tanggal); Owner dapat override dengan alasan dan audit." | `BI_V2_INTERNAL_CONTRACT.md:34` |
| #5/#19 | "klien tidak boleh mengirim `change_amount` atau `parent_attempt_id`. Keduanya dihitung/ditentukan server; retry hanya lewat `POST /payments/{payment}/retry`." | `BI_V2_INTERNAL_CONTRACT.md:35` |
| #17 | "semua timestamp API V2 memakai ISO 8601 UTC eksplisit berakhiran `Z`." | `BI_V2_INTERNAL_CONTRACT.md:36` |
| #11/#13 | "RPT-13 memisahkan entri `count` dan rupiah. `mergeKpi()` menolak penggantian ringkasan bila keluarga satuan tidak sama." | `BI_V2_INTERNAL_CONTRACT.md:37` |
| #15 | "label tetap `Selisih Pendapatan dan Pengeluaran` di backend, API V2, dashboard BI V2, laporan, PDF, Excel, dan dokumentasi. UI V1 lama tidak diubah." | `BI_V2_INTERNAL_CONTRACT.md:38` |
| #18 | "refund `expired_funds` wajib membawa bukti (`evidence_type`, `evidence_reference`, `evidence_detail`) dan verifikasi Owner (`verified_amount`) sebelum dibayar. QD-13 memakai `VoidRegisterService` yang sama dengan RPT-12." | `BI_V2_INTERNAL_CONTRACT.md:39` |
| #4/#21/#22 | "seeder permission V1 bersifat additive (`givePermissionTo()`), tidak `syncPermissions()`. `bi.*` tidak pernah dikelola lewat V1. `users.create` Admin dipertahankan; `RolePermissionTest` diselaraskan dengan seeder." | `BI_V2_INTERNAL_CONTRACT.md:40` |
| Q-30/Q-32 | "**Hanya penanda data** — kohort tetap tampil/dihitung, diberi label, tidak memblokir akses/ekspor/tindakan"; penegasan Q-32: "Kohort bulanan berdasarkan `customer_id` dan first valid order; observation window bulan berikutnya (M+1); returning = minimal satu order valid pada M+1. Kohort yang window-nya belum lengkap diberi status `Belum final`." | `BI_OWNER_REVIEW.md:422`; `BI_V2_OWNER_DECISIONS.md:8` |
| Q-36 | "**Otorisasi aplikasi saja** — V2 menolak transisi/tulisan status lama; tanpa backfill/auto-mapping; tanpa constraint DB" — "Owner tidak meminta constraint/check/trigger database; status lama masih dapat ditulis langsung ke database di luar aplikasi. Ini adalah risiko yang diterima, bukan jaminan database." | `BI_OWNER_REVIEW.md:423`; `BI_V2_INTERNAL_CONTRACT.md:26` |
| V1 `forceDelete()` / V2 soft delete | "**Opsi B** — V1 kembali `forceDelete()`, V2 tetap soft delete; tanpa revisi Q-20/Q-21/Q-28" | `BI_OWNER_REVIEW.md:424` |
| `bi.*` tidak dikelola V1 | "**Tidak ada via V1** — ditolak di `/role-permission` dan `/user-permission`; matriks BI hanya lewat migration/kontrak" | `BI_OWNER_REVIEW.md:425` |
| Semua endpoint `/api/v2` | "Semua endpoint BI berada di prefix `/api/v2`." / "Semua endpoint BI tetap di `/api/v2`." | `BI_V2_INTERNAL_CONTRACT.md:7`; `BI_UAT_RESULT.md:151` |

Keputusan tambahan Q-31, Q-33, Q-34, Q-35 tetap sebagaimana `BI_V2_OWNER_DECISIONS.md:7-12`; tidak diubah oleh addendum ini.

---

## 5. Status — definisi tegas (jangan tertukar)

| Status | Arti | Nilai per 29 November 2026 |
|---|---|---|
| **Implementation Complete** | Gap kode/route/service yang diotorisasi sudah diimplementasikan. | **Ya** — 15 gap Bagian 1; frontend selesai dan terverifikasi (lihat Bagian 6). |
| **Test Verified** | Lolos pada database uji `laundry_phase1_test`, bukan produksi. | **Ya** — 125/125, 2.159 assertions; migrasi+seed dan rollback/reapply berhasil; 62 rute terverifikasi. |
| **Historical Data Ready** | Data historis siap dipakai KPI/produksi. | **NOT READY** — persiapan saja; tidak ada backfill, tidak ada data historis yang dimutasi. Lihat `BI_V2_BACKFILL_PREPARATION_2026-11-29.md`. |
| **Production Ready** | Checklist teknis produksi lengkap dan siap dieksekusi. | **Bersyarat** — checklist di `BI_V2_PRODUCTION_READINESS_2026-11-29.md` tersusun, tetapi deployment/backfill **belum diotorisasi** Owner per item. |
| **Production Deployed** | Artifact berjalan di produksi. | **Tidak** — tidak ada migrasi, seeder, backfill, atau deployment produksi. |
| **Operationally Verified** | Operasi produksi diamati dan divalidasi pasca-deploy. | **Tidak** — Phase H (verifikasi pasca-deploy) belum dijalankan. |

---

## 6. Status item akhir (selesai vs masih menunggu)

- [x] **Frontend type-check/build** — **Lulus / Test Verified**. `npm run type-check` exit 0; `npm run build` exit 0 (`vite v6.4.3`, 1389 modul, ~18s). Bukti: `BI_V2_PRODUCTION_READINESS_2026-11-29.md` Bagian 13. Hanya advisory chunk-size Vite bawaan, bukan error.
- [ ] Persetujuan Owner per item: sumber backfill, rentang tanggal, kontrak mapping, dry-run, rekonsiliasi, backup/recovery, eksekusi akhir.
- [ ] Persetujuan Owner terpisah untuk migrasi produksi dan deployment produksi.
- [ ] Verifikasi operasional Phase H pasca-deploy (belum dijalankan).

## 7. Remediasi frontend BI V2 (integrasi akhir)

Perubahan hanya pada ruang lingkup V2: `dashboard/src/views/BI/V2/**`, `dashboard/src/components/main/bi/v2/**`, `dashboard/src/services/{bi-v2,http-v2}.ts`, `dashboard/src/stores/biV2.ts`, `dashboard/src/types/bi-v2.ts`, `dashboard/src/router/index.ts`, dan `dashboard/src/components/layout/app-layout/sidebar/{data.ts,types.ts,AppSidebar.vue}`. Tidak ada UI V1 yang diubah.

| Gap frontend | Remediasi | Bukti |
|---|---|---|
| Drill-down laporan tidak render | Normalisasi `drilldown_targets` / `drilldown.targets` / `details` di `services/bi-v2.ts`; `BiReportTable.vue` merender target dan baris drill-down; `Drilldown.vue` memakai cache key ter-scoped | `services/bi-v2.ts`, `components/main/bi/v2/BiReportTable.vue`, `views/BI/V2/Reports/Drilldown.vue` |
| Periode `custom` mengirim 422 | Validasi `Y-m-d` + `from <= to` di `stores/biV2.ts`; refresh dinonaktifkan dan pesanan ditampilkan `BiPeriodFilter.vue`; `from`/`to` tidak dikirim untuk periode non-custom | `stores/biV2.ts`, `BiPeriodFilter.vue` |
| Filter definition laporan tidak tampil | `ReportsWorkspace.vue` merender filter dari definisi (select/input/date/default/required/options) dan meneruskannya ke query laporan/drill-down/ekspor | `views/BI/V2/Reports/ReportsWorkspace.vue` |
| Submenu sidebar membocorkan akses | `SubItem.permission` ditambahkan; `AppSidebar.vue` menyaring children dengan `auth.hasPermission()`; izin disamakan persis dengan middleware backend 62 rute | `sidebar/types.ts`, `sidebar/data.ts`, `sidebar/AppSidebar.vue` |
| `meta.permission` router tidak sinkron | Router memakai izin backend eksak; tidak ada `bi.kpi.*` atau `bi.reports.view` yang mengarang | `src/router/index.ts` |
| Cache tidak diinvalidasi setelah mutasi | `invalidatePrefix()` / `invalidatePrefixes()` pada store; semua mutasi V2 memakai prefix ter-scoped | `stores/biV2.ts` + seluruh view mutasi V2 |
| Filter tanggal tidak diteruskan | Payments `tanggal_mulai`/`tanggal_selesai`; expenses `from`/`to`; tidak ada param tak didukung pada customers/refunds/regions | `views/BI/V2/Payments/*`, `views/BI/V2/Expenses/Index.vue` |
| Error validasi hanya generik | `fieldErrorsOf()` / `formatV2FieldErrors()` di `http-v2.ts` + komponen `BiFieldErrors.vue` pada form create/action/correct/import/review/export | `http-v2.ts`, `BiFieldErrors.vue` |
| Unit comparison/trend tercampur | `format.ts` unit-aware; `BiMetricCard.vue` menampilkan `—` bila tidak se-unit dan hanya menghitung delta dari nilai satu keluaran satuan | `components/main/bi/v2/format.ts`, `BiMetricCard.vue` |
| Boolean tampil `true/false` | `formatBiBoolean()` + `isBooleanColumnKey()` merender `Ya`/`Tidak`, termasuk flag koreksi expense | `format.ts`, `services/bi-v2.ts`, tabel V2 |
| Tidak ada form koreksi Owner | `Expenses/Index.vue` menambahkan form `status`, `biaya_benar_dikeluarkan`, `tidak_dapat_dikembalikan`, `bukti_biaya`, `reason`; hanya untuk `bi.expenses.manage` + role Owner; audit trail tetap server-side | `views/BI/V2/Expenses/Index.vue` |

Verifikasi integrasi akhir: `npm run type-check` exit 0; `npm run build` exit 0 (`vite v6.4.3`, 1389 modul, `✓ built in 18.33s`). Advisory ukuran chunk Vite bukan error. Tidak ada klien yang mengirim `change_amount` atau `parent_attempt_id`; retry hanya `biV2Api.retryPayment()`; label `Selisih Pendapatan dan Pengeluaran` tetap eksak; `Belum final` bersifat non-blocking.

---

Tidak ada perintah git, migrasi produksi, seed produksi, backfill, deploy, atau perubahan PRD yang dilakukan dalam penyusunan addendum ini. Dua stash existing tetap utuh; seluruh perubahan kode masih uncommitted.
