# Runbook Operasional Lokal BI V2 — 29 November 2026

| Informasi | Nilai |
|---|---|
| Dokumen | `BI_V2_LOCAL_OPERATIONAL_RUNBOOK_2026-11-29.md` |
| Versi | v1.0.0 |
| Branch / HEAD | `develop`, `6802ace` (tidak diubah) |
| Status | **LOKAL TERVERIFIKASI — PRODUKSI BLOCKED** |
| Acuan | `docs/prd/prd-2.0.md`; `BI_OWNER_OPERATIONAL_DECISION_SHEET_2026-11-29.md` v1.1.0; Q-01–Q-36 tidak diubah |

> **Batasan tegas.** Dokumen ini hanya mencatat pekerjaan dan bukti yang bisa dijalankan di lingkungan uji. Tidak ada domain, host, path aplikasi produksi, kredensial, variabel lingkungan produksi, atau parameter backfill yang diisi perkiraan. Tidak ada perubahan DNS, CORS, Sanctum, `.env` produksi, atau konfigurasi deployment. Klaim `BI V2 INTEGRATED WITH PEMUDA LAUNDRY CORE — VERIFIED` **tidak** dipakai karena gerbang produksi belum selesai.

---

## 1. Lingkungan yang dipakai

| Item | Nilai terverifikasi |
|---|---|
| Database uji | `laundry_phase1_test` (MySQL, `127.0.0.1:3306`) |
| Backend env uji | `backend/.env.testing`: `APP_ENV=testing`, `DB_DATABASE=laundry_phase1_test` |
| Backend env lokal | `backend/.env`: `APP_ENV=local`, `DB_DATABASE=laundry`; **tidak diubah** |
| Isolation | `RefreshDatabase` pada seluruh test V2; `BiTestDatabaseGuardProvider` menolak eksekusi migration di luar target yang sah |
| Guard non-testing | `APP_ENV` bukan `testing` wajib memiliki `BI_DB_MIGRATION_TARGET` yang persis sama dengan DB target + log auditable; tidak ada nilai produksi yang diisi |
| Permukaan API | `/api/v2`, tepat 62 route; 65+ route V1 tetap ada dan diuji regresi |

Perintah verifikasi yang dijalankan:

```bash
cd backend
APP_ENV=testing php artisan test --env=testing
# 148 tests, 148 passed, 4666 assertions

APP_ENV=testing php artisan schedule:list
# */5 * * * * php artisan bi:payments:expire-due ...

cd ../dashboard
npm run type-check && npm run build
# PASS; hanya advisory ukuran chunk > 500 kB (bukan kegagalan)

cd ..
git diff --check
git stash list
# stash@{0} dan stash@{1} utuh
```

Keadaan working tree dipertahankan: `develop @ 6802ace`, 28 modified, 1 deleted, 41 untracked, dua stash utuh. Tidak ada `reset`, `clean`, `stash`, `checkout`, `rebase`, atau `push` yang dijalankan.

---

## 2. Deployment

### 2.1 Lokal / uji — tersedia

- Backend dan frontend dapat dijalankan dan dibangun dari working tree saat ini.
- Kontrak API yang dikonsumsi `dashboard/src/services/bi-v2.ts` diuji langsung lewat HTTP terhadap data yang dibuat di `laundry_phase1_test` (`DashboardApiContractTest.php`): envelope `success/message/data`, `scope`, `scope_detail`, `period`, `groups`, `metrics`, daftar 95 definisi KPI, dan endpoint metrik tunggal.
- Frontend hanya diverifikasi sampai `vue-tsc` dan `vite build`. Tidak ada runner komponen/rendering (Vitest/Jest/Playwright/Cypress) yang terpasang, jadi render UI **tidak** diklaim terverifikasi.

### 2.2 Produksi — **BLOCKED**

Keputusan OPS-14 sudah dicatat: same-origin via reverse proxy, prefix `/api`, satu cookie Sanctum stateful. Namun:

- Domain kanonik belum dipilih.
- DNS, host aplikasi, path aplikasi, dan konfigurasi reverse proxy belum diinventarisasi.
- Tidak ada izin untuk mengubah DNS/CORS/Sanctum/env/deployment.

**Prasyarat pembuka gate:** keputusan domain kanonik + inventarisasi DNS/host/reverse proxy + izin deployment produksi terpisah. Sampai itu, tidak ada perubahan konfigurasi produksi yang dilakukan.

---

## 3. Migration

### 3.1 Lokal / uji — tersedia

- Migration V2 (`000001`–`000006` dan turunannya) dijalankan oleh `RefreshDatabase` di `laundry_phase1_test` tanpa error.
- Guard `BiTestDatabaseGuardProvider` menguji dua cabang: `APP_ENV=testing` dan non-testing dengan target yang tidak cocok/tanpa `BI_DB_MIGRATION_TARGET`.
- Matriks permission diverifikasi untuk ke-62 route dan empat peran (`RolePermissionMatrixTest.php`, 417 assertions): owner/admin/karyawan/kurir, termasuk middleware `permission:...|...` untuk `POST /api/v2/orders/{order}/complete`.
- Perbaikan lokal yang sudah masuk dan diuji:
  - `ReportDataset::sourceStatuses()` kini mengembalikan status per `id_pengeluaran`, bukan per `source_id`; mencegah tabrakan ID antar-jemput/pesanan dan status sumber yang salah.
  - `ReportService::KPI_OVERRIDABLE['RPT-07']` tidak lagi memasukkan `S-03` karena KPI itu bergrain per layanan/satuan dan menimpa agregasi `total_kuantitas`.
  - `V2TestCase::orderWithLines()` kini menyetel `alokasi_diskon` dan `netto` mengikuti `subtotal` yang di-override, sehingga fixture tidak mewarisi nilai acak factory.

### 3.2 Produksi — **BLOCKED**

Keputusan OPS-02/OPS-03: seluruh migration V2 bersifat **forward-only**; pemulihan lewat backup/restore, bukan penulisan ulang `down()`. Alasan teknis sudah terdokumentasi: konversi enum `kedaluwarsa` memicu error 1265, dan rollback index `no_hp` gagal bila ada duplikat (Q-26).

**Prasyarat pembuka gate:**

1. OPS-15: `BI_DB_MIGRATION_TARGET` produksi persis sama dengan DB target dan log auditable tersedia.
2. OPS-12: backup terenkripsi + checksum SHA-256 + manifest + restore drill terverifikasi tersedia sebelum `up()`.
3. Izin migrasi produksi terpisah (bukan bagian dari UAT sign-off).

---

## 4. Recovery

### 4.1 Kebijakan yang sudah diputuskan (OPS-12, belum terverifikasi)

- Backup terenkripsi disimpan **di luar** app server, repo, dan webroot.
- Setiap backup memiliki checksum SHA-256 dan manifest.
- Restore drill dilakukan di lingkungan terisolasi, bukan produksi.
- Changelog operasional bersifat append-only.

### 4.2 Lokal / uji — tersedia

- `RefreshDatabase` memberi pemulihan deterministik untuk test: setiap test mendapat skema bersih di `laundry_phase1_test`.
- Tidak ada perintah `down()` yang dijalankan pada migration V2 di lingkungan mana pun selama sesi ini.

### 4.3 Produksi — **BLOCKED**

Path backup, lokasi terpisah, `RESTORE_TEST_DB`, `CHANGELOG_PATH`, dan bukti restore drill belum ada. Karena migration forward-only, **tidak ada jalur rollback produksi yang sah sebelum backup terverifikasi tersedia**.

---

## 5. Scheduler

### 5.1 Lokal / uji — terverifikasi

- Command: `php artisan bi:payments:expire-due`, actor `system`.
- Jadwal: `*/5 * * * *`, `withoutOverlapping()`, `onOneServer()`.
- Endpoint manual `POST /api/v2/payments/expire-due` memakai `permission:bi.payments.create` dan `throttle:60,1`.
- `OperationalIntegrationTest.php` (4/4 lolos) memverifikasi jadwal, throttle, dan logging error V2 (tanpa body/token).
- Rute dilindungi `auth:sanctum` + permission; logs error menyertakan `request_id`/`X-Request-Id` tanpa payload sensitif.

### 5.2 Produksi — **BLOCKED aktivasi**

- Belum ada approve Owner untuk actor `system`, interval 5 menit, dan strategi overlapping.
- Belum ada entri cron produksi yang sah.
- OPS-06 (threshold alert dan kontak eskalasi) belum diputuskan, sehingga kegagalan scheduler tidak punya tujuan notifikasi produksi.

---

## 6. Monitoring

### 6.1 Lokal / uji — terverifikasi

- Error renderer V2 menambahkan `request_id`/`X-Request-Id`; token dan body request tidak dicatat.
- Test operasional memastikan envelope error konsisten dan tidak membocorkan data sensitif.
- `git diff --check` bersih untuk seluruh perubahan.

### 6.2 Produksi — **BLOCKED**

- Kanal alert, threshold, dan eskalasi (OPS-06) belum ditentukan.
- Tidak ada probe/health check produksi yang disetujui; OPS-16 menentukan apakah probe dipakai untuk smoke test pasca-deploy.
- Tidak ada akses ke sistem logging produksi untuk memverifikasi pengiriman alert.

---

## 7. Phase H (smoke test pasca-deploy) — **BLOCKED**

Phase H tidak bisa dijalankan karena belum ada target deployment sah. Yang sudah disiapkan di lokal hanyalah daftar pemeriksaan yang akan dipakai setelah gate produksi terbuka:

1. Health: `/api/v2/kpi/definitions` dan `/api/v2/reports` mengembalikan envelope sukses untuk peran yang berhak.
2. Kontrak dashboard: `/api/v2/dashboard/{owner|operational|courier}` mengembalikan `scope`, `period`, `groups`, `metrics` sesuai `DashboardApiContractTest.php`.
3. Role matrix: 62 route menolak peran di luar matriks dengan 403 dan guest dengan 401.
4. Regresi Core V1: dashboard, orders, payments, services, payment-methods, expenses, delivery-tasks, role-permission tetap 200 dengan semantik pendapatan legacy (`jumlah_bayar`).
5. Scheduler: jadwal terpasang dan `expire-due` tidak overlap.
6. Export: XLSX/PDF lolos dengan header `X-Report-ID` dan `X-Export-Format`; cleanup XLSX tetap berjalan (OPS-05: tidak ada arsip ekspor permanen).

---

## 8. Bukti integrasi lokal yang sudah terkumpul

| Area | Bukti | Status |
|---|---|---|
| Backend suite | `148/148 passed`, `4666 assertions` | PASS |
| KPI finance coverage | F-07, F-09/F-10, F-15/F-16/F-17, F-21 | PASS |
| Report coverage | RPT-02/03/04/05/07/09/14; source status per expense; RPT-07 drill-down parity | PASS |
| Role matrix | 62 route × 4 peran + guest denial; 417 assertions | PASS |
| Dashboard contract | 3 scope + definitions + single metric; 1850 assertions | PASS |
| Regresi V1 | 13+ endpoint baca, receipt PNG, role/settings admin, V2 grants tidak hilang | PASS |
| Scheduler/throttle/logging | `schedule:list`, throttle `60,1`, error log tanpa body/token | PASS |
| Frontend | `vue-tsc --build` + `vite build` PASS; advisory chunk size | PASS |
| Working tree | 28 M / 1 D / 41 untracked; dua stash utuh; `git diff --check` bersih | TERJAGA |

---

## 9. Pekerjaan produksi yang masih tersisa (ringkasan gate)

| Gate | Status | Yang masih dibutuhkan |
|---|---|---|
| OPS-01 | BLOCKED | Risiko V1 hard delete diterima atau keputusan kompensasi baru |
| OPS-02 / OPS-03 | BLOCKED | Konfirmasi forward-only + izin pemulihan backup |
| OPS-04 | BLOCKED | Approve actor `system`, interval 5 menit, entri cron produksi |
| OPS-05 | BLOCKED | Konfirmasi tidak ada arsip ekspor permanen (cleanup XLSX dipertahankan) |
| OPS-06 | BLOCKED | Kanal alert, threshold, kontak eskalasi |
| OPS-07–OPS-13 | BLOCKED | Tanggal aktivasi V2, cut-off, `BACKFILL_FROM`/`BACKFILL_TO`/`EXCLUDED_PERIODS`, dry-run, eksekusi |
| OPS-12 | BLOCKED | Path backup terenkripsi, lokasi terpisah, `RESTORE_TEST_DB`, `CHANGELOG_PATH`, bukti drill |
| OPS-14 | BLOCKED | Domain kanonik + inventarisasi DNS/host/reverse proxy |
| OPS-15 | BLOCKED | `BI_DB_MIGRATION_TARGET` produksi + log auditable |
| OPS-16 | BLOCKED | Target deployment sah + Phase H smoke test |

**Kesimpulan:** integrasi BI V2 ↔ Core Pemuda Laundry **terverifikasi di lingkungan uji `laundry_phase1_test`**, tetapi **belum siap dinyatakan selesai untuk produksi**. Semua item produksi di atas tetap BLOCKED sampai Owner/operator memberikan target, akses, parameter, dan otorisasi konkret.
