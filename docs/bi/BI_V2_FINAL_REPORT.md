# Laporan Akhir Implementasi BI V2 — Pemuda Laundry

> **ARCHIVED / SUPERSEDED (3 Dec 2026):** Dokumen historis. Kontrak akses di
> dokumen ini sudah tidak berlaku. Sumber kebenaran RBAC saat ini:
> `docs/audit/FEATURE_MATRIX.md`. Jangan gunakan dokumen ini untuk verifikasi
> izin/role terkini.

| Informasi | Detail |
|---|---|
| Judul | BI V2 Final Verification Report |
| Produk | Pemuda Laundry |
| Versi dokumen | 1.0.0 |
| Tanggal | 29 November 2026 |
| Branch | `develop` |
| Baseline commit | `6802acee463344999ea7e1b8f91272016f9f85b8` |
| Lingkungan uji | `mysql/laundry_phase1_test`, `--env=testing` |
| Status | **Implementasi teknis Tahap 0–7 selesai pada `/api/v2`.** UAT Sign-off: **Approved / Passed by Owner (29 November 2026)**. Q-36 `Accepted Risk`. Angka verifikasi terbaru dan rincian sign-off di `docs/bi/BI_UAT_RESULT.md`; angka historis pada laporan ini sengaja dipertahankan. Backfill dan deployment produksi belum diotorisasi; Phase 8 deployment belum dilaksanakan. |

## 1. Ringkasan Eksekutif

- Seluruh permukaan BI berada di `/api/v2`: **61 rute** terdaftar, semuanya memakai `auth:sanctum` + middleware `permission:`.
- Tidak ada endpoint BI yang masuk ke `/api/v1`; endpoint V1 tetap berfungsi dengan semantik lamanya.
- Test V2: **73/73 passed, 0 failed, 0 skipped, 1.397 assertions**.
- Full test suite backend: **82 test — 81 passed, 1 failed, 0 skipped, 1.491 assertions**.
  - Satu kegagalan bukan defect V2: `tests/Feature/RolePermissionTest.php::test_admin_only_has_read_permissions` menemukan `users.create` pada Admin. Seeder V1 (`RolePermissionSeeder`, commit `de040a3`) memang memberikan izin tersebut, sedangkan test lama (commit `cb1748f`) masih mengasumsikan Admin read-only. Keduanya **tidak diubah** dalam pekerjaan ini, sesuai larangan mengubah perilaku V1.
- `npm run type-check` dan `npm run build` pada `dashboard/` lulus. Build hanya memunculkan peringatan ukuran chunk yang sudah ada sebelumnya.
- `php -l` pada seluruh file PHP yang ditambah/diubah lulus; `git diff --check` lulus.
- Tidak ada commit, push, merge, stash, reset, checkout, clean, deploy, backfill historis, atau perubahan database produksi.

## 2. Status Setiap Phase

| Phase | Status | Keterangan |
|---|---|---|
| 0 — Persiapan & baseline | **Selesai** | PRD v2.0.0 dan dokumen BI dijadikan baseline tanpa diubah; DB uji terisolasi dan guard ditambahkan. |
| 1 — Integritas transaksi & pembayaran | **Selesai (V2)** | `amount_applied` sebagai basis penerimaan, attempt identity, expiry 1 jam, retry/reopen, idempotensi, rekonsiliasi. |
| 2 — Master pelanggan & wilayah | **Selesai (V2)** | `customers`, wilayah provinsi→kota→kecamatan, desa opsional, review pemetaan ambigu; tanpa backfill otomatis. |
| 3 — Status, refund & audit trail | **Selesai (V2)** | Status pesanan V2, void/soft-delete terpisah, refund dengan approval Owner + `paid_at`, `expired_funds` exempt cap, audit trail. |
| 4 — Pengeluaran & diskon | **Selesai (V2)** | Biaya aktual, kategori, status pengeluaran independen Q-12.5, alokasi diskon per baris exact. |
| 5 — Logistik & integrasi wilayah | **Selesai (V2)** | Tugas antar-jemput, biaya aktual, verifikasi, bukti serah terima + nama penerima, wilayah pada tugas. |
| 6 — KPI & rekonsiliasi | **Selesai (V2)** | 94 KPI, basis `amount_applied`, refund pada `paid_at`, kohort bulanan Q-32, perbandingan harian/mingguan/bulanan/tahunan. |
| 7 — Dashboard, laporan & ekspor | **Selesai (V2)** | Dashboard per role, 14 laporan + drill-down, ekspor PDF/XLSX yang angkanya sama dengan ringkasan/rincian. |
| 8 — Validasi akhir, backfill & deployment | **Belum selesai** | UAT Owner, backfill historis, persetujuan deploy, dan deployment produksi **tidak dilakukan**. |

> Implementasi teknis Tahap 1–7 tersedia untuk ditinjau, tetapi tidak menggantikan persetujuan formal Owner per tahap maupun persetujuan Tahap 8.

## 3. Daftar Endpoint V2 (61 rute)

Sumber: `php artisan route:list --env=testing --path=api/v2`.

### Audit (5)
- `GET /api/v2/audit`
- `GET /api/v2/audit/payment-attempts`
- `GET /api/v2/audit/expense-status`
- `GET /api/v2/audit/refunds`
- `GET /api/v2/audit/void`

### Pelanggan (5)
- `GET /api/v2/customers`
- `POST /api/v2/customers`
- `GET /api/v2/customers/mapping-reviews`
- `POST /api/v2/customers/mapping-reviews/{review}/review`
- `GET /api/v2/customers/{customer}`

### Dashboard (3)
- `GET /api/v2/dashboard/owner`
- `GET /api/v2/dashboard/operational`
- `GET /api/v2/dashboard/courier`

### Kategori pengeluaran (2)
- `GET /api/v2/expense-categories`
- `POST /api/v2/expense-categories`

### Pengeluaran (5)
- `GET /api/v2/expenses`
- `POST /api/v2/expenses`
- `GET /api/v2/expenses/{expense}/history`
- `POST /api/v2/expenses/{expense}/status`
- `POST /api/v2/expenses/{expense}/void`

### KPI (3)
- `GET /api/v2/kpi/definitions`
- `GET /api/v2/kpi`
- `GET /api/v2/kpi/{code}`

### Pesanan (6)
- `GET /api/v2/orders`
- `POST /api/v2/orders`
- `GET /api/v2/orders/{order}`
- `POST /api/v2/orders/{order}/status`
- `POST /api/v2/orders/{order}/complete`
- `POST /api/v2/orders/{order}/void`

### Pembayaran (10)
- `GET /api/v2/payments`
- `POST /api/v2/payments`
- `GET /api/v2/payments/attempts/{order}`
- `POST /api/v2/payments/expire-due`
- `POST /api/v2/payments/{payment}/verify`
- `POST /api/v2/payments/{payment}/reject`
- `POST /api/v2/payments/{payment}/expire`
- `POST /api/v2/payments/{payment}/reopen`
- `POST /api/v2/payments/{payment}/retry`
- `GET /api/v2/payments/{payment}/history`

### Refund (6)
- `GET /api/v2/refunds`
- `POST /api/v2/refunds`
- `POST /api/v2/refunds/{refund}/approve`
- `POST /api/v2/refunds/{refund}/reject`
- `POST /api/v2/refunds/{refund}/pay`
- `POST /api/v2/refunds/{refund}/void`

### Wilayah (4)
- `GET /api/v2/regions`
- `GET /api/v2/regions/lookup`
- `GET /api/v2/regions/{region}`
- `POST /api/v2/regions/import`

### Laporan (4)
- `GET /api/v2/reports`
- `GET /api/v2/reports/{report}`
- `GET /api/v2/reports/{report}/drilldown`
- `GET /api/v2/reports/{report}/export`

### Tugas logistik (8)
- `GET /api/v2/tasks`
- `POST /api/v2/tasks`
- `GET /api/v2/tasks/{task}`
- `POST /api/v2/tasks/{task}/verify`
- `POST /api/v2/tasks/{task}/assign`
- `POST /api/v2/tasks/{task}/status`
- `POST /api/v2/tasks/{task}/link-order`
- `POST /api/v2/tasks/{task}/void`

## 4. Perubahan Database (hanya `laundry_phase1_test`)

| Migrasi | Perubahan |
|---|---|
| `2026_11_29_000001_create_bi_v2_master_tables.php` | Tabel baru: `customers`, `customer_mapping_reviews`, `expense_categories`, `regions`, `region_imports`, `discount_allocations`, `payment_attempt_events`, `refunds`, `refund_events`, `expense_status_histories`, `bi_audit_trails`, `payment_reconciliations`. |
| `2026_11_29_000002_add_bi_v2_fields_to_core_tables.php` | Kolom baru pada `pesanan`, `detail_pesanan`, `pembayaran`, `pengeluaran`, `antar_jemput`, `users`; perluasan enum `status_pembayaran` menjadi `berhasil|menunggu|dibatalkan|kedaluwarsa`; index dan foreign key; soft delete/void. |
| `2026_11_29_000003_add_bi_v2_permissions.php` | Permission `bi.*` dan penugasan ke role. |
| `2026_11_29_000004_allow_ambiguous_customer_phone.php` | Unique index `customers.no_hp` dilepas agar kandidat ambigu Q-26 dapat disimpan untuk tinjauan; kode customer tetap unik. |
| `2026_11_29_000005_add_bi_v2_waktu_layanan_estimates.php` | `estimasi_min_jam`, `estimasi_max_jam` pada `waktu_layanan`, dengan guard terhadap duplikasi. |
| `2026_11_29_000006_sync_admin_finance_manage_permission.php` | Menyamkan pemberian `finance.manage` kepada Admin seperti `RolePermissionSeeder`; Owner tetap memilikinya. |

`php artisan migrate:status --env=testing` menunjukkan keenam migrasi berstatus **Ran**. Database lain (`laundry`, `laundry_test`, `app_laundry_test`, produksi) tidak disentuh. Tidak ada backfill data historis.

## 5. Kompatibilitas V1 dan Permission per Role

- Pemeriksaan `route:list --path=api/v1` tidak menemukan rute KPI, laporan, dashboard BI, audit, expense-category, atau endpoint BI lainnya.
- `PermissionAndCompatibilityTest` membuktikan:
  - V1 `/api/v1/dashboard` masih memakai `jumlah_bayar` (250.000 pada data uji) sementara V2 `F-04` memakai `amount_applied` (100.000). Semantik V1 tidak diubah.
  - `/api/v1/services`, `/api/v1/payment-methods`, `/api/v1/orders`, `/api/v1/payments` tetap merespons dan mengembalikan data yang diharapkan.
- Matriks permission V2 (ditegakkan server-side):
  - **Owner**: semua permission V2, termasuk `bi.payments.reopen`, `bi.refunds.approve`, `bi.regions.manage`, `bi.expense-categories.manage`.
  - **Admin**: semua kecuali keempat permission khusus Owner di atas; memiliki `finance.manage` untuk expense manual Q-12.5.
  - **Karyawan**: dashboard/reports operasional, payments view/create, logistics view/update/manage, orders view/manage.
  - **Kurir**: dashboard, logistics view/update; tidak dapat melihat KPI keuangan atau dashboard Owner/Operational.
- Guest mendapat 401 dan user tanpa role mendapat 403 pada semua rute GET V2 yang diuji.
- Satu insiden permission lama (`users.create` pada Admin) tercatat sebagai **pre-existing test/seeder mismatch**, bukan regressi V2; tidak diubah karena menyangkut perilaku V1.

## 6. Hasil Pengujian

### 6.1 Test V2 per modul (sequential, `--env=testing`)

| Modul | Tests | Passed | Assertions |
|---|---:|---:|---:|
| `tests/Feature/V2/CustomerRegionTest.php` | 10 | 10 | 61 |
| `tests/Unit/V2` | 7 | 7 | 27 |
| `tests/Feature/V2/PaymentIntegrityTest.php` | 12 | 12 | 166 |
| `tests/Feature/V2/RefundTest.php` | 3 | 3 | 64 |
| `tests/Feature/V2/OrderIntegrityTest.php` | 14 | 14 | 238 |
| `tests/Feature/V2/LogisticsExpenseTest.php` | 8 | 8 | 203 |
| `tests/Feature/V2/KpiReportTest.php` | 13 | 13 | 266 |
| `tests/Feature/V2/PermissionAndCompatibilityTest.php` | 6 | 6 | 372 |
| **Total V2** | **73** | **73** | **1.397** |

### 6.2 Full suite backend

```text
php artisan test --env=testing
Tests: 82, Passed: 81, Failed: 1, Skipped: 0, Assertions: 1.491
```

Kegagalan tunggal: `Tests\Feature\RolePermissionTest::test_admin_only_has_read_permissions` — `Admin tidak boleh memiliki users.create`. Klasifikasi: **test lama tidak valid terhadap seeder V1 aktif**, bukan defect implementasi V2, bukan masalah environment, dan bukan data DB lain.

### 6.3 Defect yang ditemukan dan diperbaiki

| # | Defect | Klasifikasi | Perbaikan |
|---|---|---|---|
| 1 | Verify/reject attempt kedaluwarsa mengembalikan 409 tanpa menyimpan transisi `kedaluwarsa`, event, audit, dan recon | Defect implementasi | Transisi + event + audit + recon di-commit sebelum 409 |
| 2 | Diskon nominal melebihi subtotal diterima; fallback `$customer` undefined | Defect implementasi | Validasi diskon dan perbaikan variabel |
| 3 | `include_void`/`unassigned` tidak menerima variasi boolean; Admin tidak punya `finance.manage` | Defect implementasi | Parse `$request->boolean()`; migrasi sync `000006` |
| 4 | `ratioResult()` memanggil `withExtra()` dengan satu argumen | Defect implementasi | Argumen `$extra` diteruskan sebagai parameter kedua |
| 5 | `completedTasks()` memakai `static fn` tetapi mereferensikan `$this->window` | Defect implementasi | Closure diubah non-static |
| 6 | `KpiMetricRequest` mewajibkan `code` query padahal kode ada di path | Defect implementasi | `prepareForValidation()` merges route `code` |
| 7 | `ReportPdfRenderer` memakai `BiClock` tanpa import | Defect implementasi | Import `App\Services\V2\Shared\BiClock` |
| 8 | Ekstraksi teks PDF pada test tidak mendekode UTF-16BE | Test tidak valid | Helper test mendekode string PDF UTF-16BE |
| 9 | RPT-10 `pesanan_selesai` diharapkan 3, padahal mengikuti O-02 = 2 | Test tidak valid | Ekspektasi disamakan ke 2 sesuai spesifikasi |

### 6.4 Verifikasi perhitungan dan ekspor

- Transaksi: DP + pelunasan memakai `amount_applied`; `jumlah_bayar` hanya display; kembalian dihitung dari keduanya.
- Refund: dipotong pada periode `paid_at`; `expired_funds` exempt dari cap dan mengurangi F-12; F-12 boleh negatif; F-04 periode asal tidak direstate.
- KPI: perbandingan daily/weekly/monthly/yearly dengan clock terkontrol; void/soft-deleted dikecualikan dari KPI aktif dan tetap muncul di audit void.
- Laporan: ringkasan = agregasi rincian yang sama dengan drill-down; PDF/XLSX mengandung angka yang sama dengan laporan (500.000 / 50.000 / 450.000 dll.).
- Kohort: berdasarkan `customer_id`, observation window M+1, status `Belum final` bila belum lengkap.

## 7. Checklist Verifikasi Diminta

| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Test author KPI/report/permission selesai | **Ya** — konfirmasi author diterima; 19/19 test, 638 assertions |
| 2 | Full suite berurutan pada `laundry_phase1_test` | **Ya** — 82 test, 81 lolos, 1 gagal (pre-existing) |
| 3 | Tidak ada test memakai DB lain | **Ya** — `TestCase` mengassert koneksi `mysql` + `laundry_phase1_test`; `phpunit.xml` mengarah ke DB uji |
| 4 | Setiap kegagalan diinvestigasi dan diklasifikasikan | **Ya** — 9 temuan: 7 defect implementasi, 2 test tidak valid, 1 pre-existing mismatch |
| 5 | Endpoint BI seluruhnya di `/api/v2` | **Ya** — 61 rute; tidak ada rute BI di `/api/v1` |
| 6 | Kompatibilitas V1 dan permission tiap role | **Ya** — lihat Bagian 5; satu mismatch lama dicatat |
| 7 | Perhitungan transaksi/KPI/laporan/ekspor | **Ya** — diverifikasi dengan data uji dan clock terkontrol |
| 8 | Seluruh perubahan Git terjaga | **Ya** — 225 path berubah/untracked; perubahan pre-existing tidak dihapus; tidak ada commit/push |

## 8. Pekerjaan Belum Selesai / Catatan untuk Owner

1. **Tahap 8 belum dimulai**: UAT Owner, backfill historis, dry-run yang disetujui, deployment produksi, dan rollback drill.
2. **PRD resmi belum diselaraskan** dengan P-01–P-18; proposal persetujuan sudah ada tetapi PRD tidak diubah tanpa persetujuan Owner.
3. **Kegagalan test lama `RolePermissionTest`** perlu keputusan Owner: apakah test yang diperbarui atau seeder V1 yang dikoreksi. Tidak ada perubahan yang dilakukan agar perilaku V1 tetap terjaga.
4. **Persetujuan formal implementasi per tahap** masih menjadi prasyarat sebelum fitur V2 dipakai produksi.
5. Plugin/perangkat frontend belum memiliki runner test otomatis; hanya `type-check` dan `build` yang dijalankan.

## 9. Kondisi Git Terakhir

- `git status --porcelain=v1 --untracked-files=all`: **226 path** (211 untracked, 14 modified, 1 deleted; termasuk laporan ini).
- File deleted dan modified pre-existing (mis. `backend/.gitignore`, model core, `backend/phpunit.xml`, `backend/tests/TestCase.php`, `landingpage/server/api/delivery-requests.post.ts`, `AUDIT_REPORT*.md`, dan migration lama yang terhapus) tetap dipertahankan apa adanya.
- Dua stash yang sudah ada tidak disentuh.
- Tidak ada commit, push, merge, stash, reset, checkout, clean, atau branch switch selama pekerjaan ini.

---

**Pekerjaan berhenti di sini untuk menunggu review Owner.**
