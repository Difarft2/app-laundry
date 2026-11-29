# BI V2 — Hasil Eksekusi UAT Ulang (UAT-01 s.d. UAT-22)

| Item | Nilai |
|---|---|
| Tanggal eksekusi | 29 November 2026 (clock simulasi mencakup 2026-11-01 s.d. 2027-02-01); UAT ulang setelah remediasi dijalankan berurutan pada hari yang sama |
| Rencana acuan | `docs/bi/BI_UAT_PLAN.md` |
| Keputusan acuan | `docs/bi/BI_V2_OWNER_DECISIONS.md`, `docs/bi/BI_V2_INTERNAL_CONTRACT.md`, `docs/bi/BI_KPI_METADATA_AUDIT.md` |
| Lingkungan | Backend `APP_ENV=testing`, koneksi `mysql/laundry_phase1_test`, guard `BiTestDatabaseGuardProvider` aktif; diverifikasi dengan `php artisan --env=testing tinker` sebelum operasi DB |
| Perintah uji | Per skenario: `UAT_SCENARIO=<n> php -d memory_limit=1G vendor/bin/phpunit /tmp/opencode/uat/UatExecutionTest.php`; UAT-18 per laporan dengan `UAT_EXPORT_REPORT=<01..14>`; dijalankan **berurutan**, tidak paralel |
| Data uji | Seluruh data sintetis diberi penanda `UAT-` pada field yang dikontrol harness (pelanggan, pengguna, wilayah, kategori, tugas, deskripsi). Kode pesanan/pembayaran otomatis tetap mengikuti generator aplikasi; tidak ada data produksi yang dipakai, tidak ada backfill historis |
| Bukti aktif | `/tmp/opencode/uat/evidence/results.json` = salinan final `/tmp/opencode/uat/evidence/results_final.json` (36 proses, 509 langkah, respons lengkap + ID entity + clock) |
| Arsip perbandingan | `results_before_remediation.json`, `results_pre_remediation_rerun.json` (baseline sebelum perbaikan) |
| Bukti berkas ekspor | `backend/storage/app/bi-v2-uat-evidence/RPT-01.{json,pdf,xlsx}` dan `RPT-11.{json,pdf,xlsx}` |
| HEAD saat penulisan | `6802acee463344999ea7e1b8f91272016f9f85b8` (tidak berubah; tidak ada commit/push/merge) |
| Regression otomatis | Full suite **118/118 passed** (2.096 assertion); regresi V1 **11/11** (162 assertion); regresi V2 **94/94** (1.779 assertion) |

> **Pernyataan penting:** status teknis di bawah adalah hasil verifikasi pasca-remediasi dan **tidak diubah** oleh sign-off. Owner telah memberikan **Approved / Passed by Owner** pada **29 November 2026**; pencatatan ini tidak mengubah angka, hasil pengujian, atau bukti yang sudah tercatat. UAT Sign-off **tidak** sama dengan persetujuan backfill, migrasi produksi, deployment produksi, commit, push, atau perubahan PRD resmi.

---

## 1. Ringkasan eksekutif

| Item | Hasil |
|---|---:|
| Proses PHPUnit UAT | 36 (22 skenario + UAT-18 per 14 laporan) |
| Langkah terekam | 509 |
| `extra.match=false` | 0 |
| Status `FATAL` | 0 |
| Respons dengan status 0 (token/aktor gagal) | 0 |
| Permintaan matriks UAT-19 | 75, seluruhnya sesuai matriks |
| Permintaan ekspor UAT-18 | 140 (14 laporan × 5 periode × 2 format), `failed_count=0` per laporan |
| Temuan `UAT-F-01` s.d. `UAT-F-12` | 12 ditutup sebagai `Fixed/Verified` |
| Bypass permission `bi.*` / role spoofing | 0 keberhasilan |

Seluruh 35 proses awal lolos tanpa FATAL; empat mismatch pada UAT-19/20/22 berasal dari ekspektasi harness lama (anti-duplikat #9, validasi 422 untuk `bi.*`, dan guard 422 pada delete V1), bukan kegagalan runtime. Ekspektasi diselaraskan dengan kontrak yang disetujui, lalu UAT-19/20/22 dijalankan ulang. Hasil final: 36 proses bersih.

---

## 2. Matriks hasil

Status “Terverifikasi” berarti langkah dan angka sesuai kontrak pasca-remediasi; penutupan UAT final tetap menunggu Owner.

| ID | Judul singkat | Status teknis | Temuan | Status temuan |
|---|---|---|---|---|
| UAT-01 | Drop-off multi-layanan & diskon presisi | Terverifikasi | — | — |
| UAT-02 | Produksi, `siap_diambil`, completion outlet | Terverifikasi | UAT-F-09 | Fixed/Verified |
| UAT-03 | Antar-jemput kurir & actor completion | Terverifikasi | — | — |
| UAT-04 | Pembatalan dibayar & Q-16 | Terverifikasi | — | Keputusan diterapkan |
| UAT-05 | Status legacy read-only | Terverifikasi | — | Accepted Risk (Q-36) |
| UAT-06 | Tunai, nominal terpisah, idempotency | Terverifikasi | UAT-F-01 | Fixed/Verified |
| UAT-07 | Transfer/QRIS pending & expiry | Terverifikasi | UAT-F-02 | Fixed/Verified |
| UAT-08 | Retry & riwayat attempt | Terverifikasi | UAT-F-02, UAT-F-03 | Fixed/Verified |
| UAT-09 | Reopen attempt hanya Owner | Terverifikasi | UAT-F-02 | Fixed/Verified |
| UAT-10 | Refund `expired_funds` | Terverifikasi | UAT-F-04 | Fixed/Verified |
| UAT-11 | Workflow refund lengkap | Terverifikasi | — | — |
| UAT-12 | Expense otomatis & anti-duplikasi | Terverifikasi | — | — |
| UAT-13 | Status expense independen (Q-12.5) | Terverifikasi | UAT-F-05 | Fixed/Verified |
| UAT-14 | Expense manual & fallback kategori | Terverifikasi | UAT-F-06 | Fixed/Verified |
| UAT-15 | Katalog KPI & scope per role | Terverifikasi | UAT-F-07 | Fixed/Verified |
| UAT-16 | Periode, perbandingan, kohort M+1 | Terverifikasi | UAT-F-07 | Fixed/Verified |
| UAT-17 | Rekonsiliasi RPT-01 s.d. RPT-14 | Terverifikasi | UAT-F-08, UAT-F-09, UAT-F-10 | Fixed/Verified |
| UAT-18 | Ekspor PDF/XLSX 14×5×2 | Terverifikasi | UAT-F-12 | Fixed/Verified |
| UAT-19 | Matriks hak akses | Terverifikasi | — | — |
| UAT-20 | Permission `bi.*` lewat endpoint V1 | Terverifikasi | UAT-F-11 | Fixed/Verified |
| UAT-21 | Audit trail & register void | Terverifikasi | UAT-F-10 | Fixed/Verified |
| UAT-22 | Boundary V1/V2 & regresi | Terverifikasi | UAT-F-11 | Fixed/Verified |

---

## 3. Detail per skenario (hasil aktual pasca-remediasi)

- **UAT-01 (11 langkah):** pesanan drop-off tiga baris dibuat 201; subtotal, diskon, alokasi diskon, riwayat status, dan audit actor `UAT-ADMIN` terverifikasi.
- **UAT-02 (23 langkah):** transisi `diproses→finishing`, sub-status `siap_diambil`, batal/selesai tanpa bukti ditolak 422; completion oleh karyawan/admin 200; kurir 403; spoof role oleh kurir 403.
- **UAT-03 (22 langkah):** seluruh status tugas dan biaya aktual tercatat; `delivery` hanya kurir (karyawan 403), `pickup` oleh kurir 403; spoof role ditolak; L-08 dengan pembagi nol tetap `Belum dapat dihitung`.
- **UAT-04 (20 langkah):** sesuai Q-16, F-04 turun 60.000 saat pembatalan (`cancelled=60000`), F-05 tetap mencatat kas masuk 60.000; F-22 kewajiban refund 60.000 sebelum dibayar; refund dibayar pada `paid_at` Desember sebagai F-11/F-12; F-04 November tidak di-restate dan tidak ada double count.
- **UAT-05 (6 langkah):** transisi ke `proses_laundry` ditolak 422, status tetap `menunggu`, audit tercatat; enforcement hanya aplikasi, tanpa constraint DB (Q-36 `Accepted Risk`).
- **UAT-06 (13 langkah):** tunai 70.000 menghasilkan `amount_applied=61.200` dan `change_amount=8.800`; replay idempotency mengembalikan ID sama; payload beda dengan key sama 409; `change_amount` dan `parent_attempt_id` dari klien ditolak 422 dan tidak membuat pembayaran.
- **UAT-07 (21 langkah):** `expires_at` tampil sebagai ISO UTC eksplisit yang setara 10:00 WIB; verifikasi Owner/Admin 200, Karyawan/Kurir 403; verifikasi attempt kedaluwarsa 409 dengan event, audit, dan rekonsiliasi tetap tersimpan.
- **UAT-08 (18 langkah):** retry hanya lewat endpoint khusus menghasilkan `attempt_no=2` dan `parent_attempt_id` dari server; riwayat menampilkan attempt #1; `POST /payments` dengan `parent_attempt_id` ditolak 422 tanpa attempt baru.
- **UAT-09 (12 langkah):** reopen oleh Admin 403, tanpa alasan 422, oleh Owner 200; `expires_at`/`reopened_at` ISO UTC eksplisit setara 11:01 WIB; audit dan F-19 bertambah.
- **UAT-10 (19 langkah):** `expired_funds` tanpa bukti ditolak 422; approve tanpa `verified_amount` ditolak 422; dengan bukti dan verifikasi Owner 200; nominal melebihi `verified_amount` 422; F-11/R-02/F-12 dan RPT-06/RPT-11 tercatat pada `paid_at`.
- **UAT-11 (24 langkah):** request→approve→pay→reject→void dengan actor Owner; Admin/Karyawan 403; event, audit, F-11/F-12, dan RPT-06 konsisten; F-04 periode asal tidak direstate.
- **UAT-12 (13 langkah):** satu expense otomatis per tugas dengan `duplicate_key` stabil; pemanggilan kedua tidak menambah baris; F-13/F-14 dan RPT-11 sesuai.
- **UAT-13 (18 langkah):** clear flag lewat `status` ditolak 422; void setelah bypass ditolak 422; koreksi oleh Admin 403; koreksi Owner dengan `bukti_biaya` 200; void setelah koreksi 200; riwayat dan audit lengkap.
- **UAT-14 (16 langkah):** duplikat manual dengan sumber/kategori/nominal/tanggal/deskripsi sama ditolak 409; sumber berbeda diterima 201; override Owner dengan alasan 201 + audit; override Admin 403; kategori nonaktif/teks bebas 422.
- **UAT-15 (22 langkah):** 95 definisi KPI; readiness `Siap` untuk C-05, C-09, F-04, F-05, F-11, F-12, F-14, F-22; scope Karyawan/Kurir benar; tanpa izin 403 dan tamu 401; L-08 tetap `null` untuk pembagi nol.
- **UAT-16 (19 langkah):** kelima periode 200; kohort dengan observasi belum lengkap berlabel `Belum final` tetapi tetap terbaca/diekspor; pada 2027-02-01 observasi lengkap dan status data `final`; batas tengah malam sesuai.
- **UAT-17 (40 langkah):** 14/14 ringkasan dan drill-down 200; RPT-04/05/11/12/13/14 rekonsiliasi; label RPT-11 dan UI V2 = `Selisih Pendapatan dan Pengeluaran`, UI V1 tidak diubah; RPT-13 memisahkan `pending`/`kedaluwarsa` (count) dari nominal (rupiah, display-only); QD-13 pada RPT-12 nilainya sama dengan ringkasan void.
- **UAT-18 (14 proses, 140 permintaan):** semua ekspor 200 dengan header `X-Report-ID`; `failed_count=0`; ekspor Karyawan/Kurir 403. Bukti fisik RPT-01/RPT-11 JSON/PDF/XLSX disimpan dan isinya diverifikasi (lihat Bagian 5).
- **UAT-19 (75 langkah):** seluruh sel matriks sesuai (verify/reject, reopen, refund, expense, kategori, region, ekspor, KPI, tugas, GET tanpa izin/tamu); payload expense dibuat unik per aktor agar anti-duplikat tidak menyamarkan hasil hak akses.
- **UAT-20 (11 langkah):** `bi.*` via V1 ditolak 422 oleh validasi; GET V1 oleh Owner/Karyawan 403; `users.approve` GRANT/REVOKE/INHERIT via V1 berfungsi 200; Karyawan tetap 403 saat approve refund; daftar permission V1 tidak menampilkan `bi.*`.
- **UAT-21 (18 langkah):** endpoint audit 200; register void memuat `pesanan`, `pembayaran`, `pengeluaran`, `refund`, `antar_jemput`; RPT-12 dan QD-13 memakai register yang sama; PATCH/DELETE audit 404.
- **UAT-22 (15 langkah):** lima endpoint V1 200 setelah seeder additive; fixture `jumlah_bayar` vs `amount_applied` terbukti; V2 F-04 memakai `amount_applied`; hard delete V1 berhasil (`deleted_at=null`, baris hilang); hapus pesanan dengan pembayaran/refund ditolak 422; `RolePermissionTest` 11/11 passed; Q-36 tetap `Accepted Risk`.

---

## 4. Penutupan temuan UAT

| ID | Severity awal | Keputusan | Perbaikan yang diverifikasi | Bukti |
|---|---|---|---|---|
| UAT-F-01 | Major | #5/#19 | `change_amount` dan `parent_attempt_id` dari klien ditolak 422; keduanya dihitung server | UAT-06 langkah 6–7; `PaymentIntegrityTest` 16/16 |
| UAT-F-02 | Minor | #17 | Semua timestamp API V2 memakai ISO 8601 UTC eksplisit berakhiran `Z`; expiry 1 jam tidak berubah | UAT-07/08/09; `FormatsUtcTimestamp`; `PaymentIntegrityTest` |
| UAT-F-03 | Major | #19 | Retry hanya lewat `POST /payments/{payment}/retry`; induk tidak eligible ditolak 409 | UAT-08 langkah 1/5; `PaymentIntegrityTest` |
| UAT-F-04 | Minor | #18 | Refund `expired_funds` wajib bukti + verifikasi Owner sebelum dibayar | UAT-10; migrasi `2026_11_29_000007`; `RefundTest` 6/6 |
| UAT-F-05 | Major | #10 | Flag Q-12.5 satu arah; clear hanya koreksi Owner dengan alasan, bukti, aktor, waktu, audit | UAT-13 langkah 5–8; `POST /expenses/{expense}/correct` |
| UAT-F-06 | Major | #9 | Fingerprint duplikat server-side, 409; override Owner dengan alasan + audit | UAT-14 langkah 1; `ExpenseService`; `LogisticsExpenseTest` 13/13 |
| UAT-F-07 | Minor | #14 | Readiness KPI diaudit dan diperbarui hanya yang terbukti; hasil audit ditulis | UAT-15/16; `BI_KPI_METADATA_AUDIT.md` (95 KPI) |
| UAT-F-08 | Major | #11/#13 | RPT-13 memisahkan count dan rupiah; `mergeKpi()` menolak unit incompatible | UAT-17; `KpiReportTest` 20/20 |
| UAT-F-09 | Minor | #15 | Label `Selisih Pendapatan dan Pengeluaran` di backend, API, dashboard V2, laporan, PDF, XLSX | UAT-17 langkah 3; `ExportEvidenceTest`; UI V1 tidak diubah |
| UAT-F-10 | Minor | #18 | QD-13 memakai `VoidRegisterService` yang sama dengan RPT-12 | UAT-17/21; `total_data_void` = nilai `kpi_reference` |
| UAT-F-11 | Major | #4/#21/#22 | Seeder V1 additive (`givePermissionTo()`, tanpa `syncPermissions()`); `users.create` Admin dipertahankan; `RolePermissionTest` diselaraskan; `bi.*` ditolak V1 | UAT-20/22; `RolePermissionTest` 11/11; `PermissionAndCompatibilityTest` 6/6 |
| UAT-F-12 | Minor | verifikasi isi berkas | Berkas JSON/PDF/XLSX nyata disimpan dan dibuka; isi mengandung prefiks `UAT-` dan label resmi | Lihat Bagian 5; `ExportEvidenceTest` 1/1 |

Status akhir semua temuan: **Fixed/Verified**. Tidak ada temuan `Open` yang memblokir penutupan teknis UAT.

---

## 5. Regression dan bukti ekspor

| Pengujian | Hasil |
|---|---|
| `php -d memory_limit=1G vendor/bin/phpunit` | 118 tests, 118 passed, 2.096 assertions |
| `vendor/bin/phpunit tests/Feature/RolePermissionTest.php tests/Unit/ExampleTest.php` | 11/11 passed, 162 assertions |
| `vendor/bin/phpunit tests/Unit/V2 tests/Feature/V2` | 94/94 passed, 1.779 assertions |
| `BiOwnerRemediationTest` | 12/12 passed, 152 assertions |
| `PermissionAndCompatibilityTest` | 6/6 passed, 377 assertions |
| `PaymentIntegrityTest` | 16/16 passed, 223 assertions |
| `RefundTest` | 6/6 passed, 125 assertions |
| `LogisticsExpenseTest` | 13/13 passed, 278 assertions |
| `KpiReportTest` | 20/20 passed, 373 assertions |
| `ExportEvidenceTest` (`UAT_WRITE_EXPORT_EVIDENCE=1`) | 1/1 passed, 53 assertions |
| `php -l` seluruh file PHP backend + harness UAT | No syntax errors detected |

Migrasi baru `2026_11_29_000007_add_refund_evidence_fields` dijalankan hanya di `laundry_phase1_test` (`--env=testing`), bersifat additive/nullable. `RolePermissionSeeder` dijalankan ulang setelah full suite karena `RefreshDatabase` mereset seed.

Bukti berkas di `backend/storage/app/bi-v2-uat-evidence/`:

| Berkas | Verifikasi |
|---|---|
| `RPT-01.json`, `RPT-11.json` | JSON valid; memuat `UAT-OWNER-EVIDENCE`, `UAT-ORDER-0001`/`UAT-PAY-0001`/`UAT-REFUND-0001` pada RPT-01 dan label `Selisih Pendapatan dan Pengeluaran` pada RPT-11 |
| `RPT-01.pdf`, `RPT-11.pdf` | `file` → PDF 1.7, 3 halaman; `pdftotext` memuat `UAT-OWNER-EVIDENCE`, label resmi, dan definisi perhitungan |
| `RPT-01.xlsx`, `RPT-11.xlsx` | `file` → Microsoft Excel 2007+; `unzip` → dua sheet `Ringkasan` dan `Detail`; sheet 1 memuat `UAT-OWNER-EVIDENCE`; sheet 2 RPT-01 memuat kode `UAT-ORDER-0001`, `UAT-PAY-0001`, `UAT-REFUND-0001` |

---

## 6. Batasan yang dipatuhi dan keputusan Owner

- Hanya `laundry_phase1_test` yang dipakai untuk migrasi, seeder, test, dan UAT; tidak ada operasi mutasi pada database `laundry`.
- V1 tetap hard delete (`forceDelete()`), V2 tetap soft delete; permission `bi.*` tidak pernah dikelola lewat V1.
- Seeder V1 additive; tidak ada `syncPermissions()` yang mencabut grant V2.
- Semua endpoint BI tetap di `/api/v2`.
- Tidak ada production deploy, historical backfill, perubahan PRD resmi, commit, push, merge, stash, reset, atau checkout worktree. Dua stash existing tidak disentuh.
- Q-30/Q-32 (`Belum final`) tetap non-blocking; Q-36 tetap `Accepted Risk` (otorisasi aplikasi saja, tanpa constraint DB).
- Keputusan bisnis yang sudah ditetapkan Owner tidak diubah lagi; tidak ada keputusan baru yang diajukan selain sign-off akhir.

---

## 7. Penutup dan Sign-off Owner

Eksekusi UAT ulang selesai: 36 proses, 509 langkah, tanpa mismatch/FATAL/status 0; 12 temuan `UAT-F-01` s.d. `UAT-F-12` berstatus `Fixed/Verified`; regression 118/118 passed. Berdasarkan hasil tersebut, Owner memberikan **UAT Sign-off: Approved / Passed by Owner** pada **29 November 2026**.

### 7.1 Pernyataan penerimaan Owner

- UAT-01 s.d. UAT-22 diterima sebagai **Terverifikasi**; temuan `UAT-F-01` s.d. `UAT-F-12` berstatus **Fixed/Verified**.
- **Q-36 Accepted Risk diterima secara eksplisit:** status legacy dan `proses_laundry` bersifat read-only melalui otorisasi aplikasi V2; tidak ada constraint, check, atau trigger database untuk mencegah penulisan status legacy langsung di luar aplikasi; tidak dilakukan historical backfill atau auto-mapping status lama. Risiko tersebut diterima sesuai keputusan Owner.
- **Historical backfill belum diotorisasi; production deployment belum diotorisasi; Phase 8 deployment belum dilaksanakan.** UAT Sign-off tidak memberikan otorisasi lanjutan di luar pencatatan keputusan ini.

### 7.2 Status akhir

| Komponen | Status |
|---|---|
| BI V2 implementation Phase 0–7 | Selesai secara teknis |
| Remediasi UAT-F-01 sampai UAT-F-12 | Fixed/Verified |
| UAT-01 sampai UAT-22 | Terverifikasi |
| UAT Sign-off Owner | Approved / Passed by Owner (29 November 2026) |
| Q-36 | Accepted Risk (diterima Owner) |
| Historical backfill | Belum diotorisasi |
| Production deployment | Belum diotorisasi |
| Phase 8 deployment | Belum dilaksanakan |

### 7.3 Tanda tangan

| Peran | Nama | Tanggal | Tanda tangan |
|---|---|---|---|
| Owner (sign-off UAT akhir) | Owner | 29 November 2026 | Approved / Passed by Owner |
| Admin/fasilitator | | | |
| Implementor | | | |

Catatan: kolom Owner dicatat memakai peran `Owner` karena nama personal tidak tersedia; tidak ada identitas yang ditambahkan.
