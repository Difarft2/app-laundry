# PHASE 0 — Testing Readiness Report

**Status akhir Phase 0:** SELESAI SECARA ADMINISTRATIF — **BELUM SIAP UNTUK EKSEKUSI**.

Agent berhenti di sini dan menunggu persetujuan/Owner decision. Tidak ada automated test, manual UAT, migrasi, seeder, backfill, deployment, reset DB, cleanup, merge, atau perubahan implementasi yang dilakukan.

| Atribut | Nilai |
|---|---|
| Phase | 0 — Testing Readiness Audit |
| Tanggal audit | 29 November 2026 |
| Branch | `feature/bi-v2-core-integration` |
| Commit baseline | `a3fabce` |
| PRD resmi | `docs/prd/prd-2.0.md` — status **Draft kebutuhan bisnis** (`:12`); tidak diubah |
| keputusan Owner terdahulu | Q-01..Q-30, Q-09.5, Q-12.5, P-01..P-18, Q-31..Q-36 dipertahankan |
| Database target | `mysql/laundry_phase1_test` (konfigurasi statik; tidak diakses untuk eksekusi) |
| Test yang dijalankan | **0** |
| Baseline skenario | 69 (CORE-01..CORE-34, BI2-01..BI2-35), semua `NOT RUN` |
| Desain tambahan | 20 usulan (`SEC-*`, `INT-*`, `UI-*`, `REG-*`), menunggu persetujuan; tidak masuk 69 |
| Ringkasan otomatis | [SUMMARY.md](SUMMARY.md) |

---

## 1. Ringkasan untuk Owner

Phase 0 berhasil memetakan sistem pengujian yang sudah ada dan menyiapkan tempat pencatatan hasil. Namun eksekusi **tidak boleh dimulai** karena:

1. **17 keputusan BLOCKING** belum dijawab pada `docs/testing/OWNER_TESTING_DECISION_SHEET.md`.
2. Ekspektasi permission bentrok antara `docs/test-accounts.md` dan seeder/migrasi aktual (Q-C1/Q-O3, F-008).
3. Akun negatif `UAT-TANPAIZIN`/`UAT-TAMU`, URL backend testing, dan `VITE_API_BASE_URL` belum dikonfirmasi (Q-O2).
4. Jam terkontrol, akun/override uji, bukti refund, berkas wilayah, dan kuota tmp belum disetujui/disconfirmed (Q-C8, Q-O9, Q-O10, Q-O11, Q-O15).
5. Konflik scheduler expiry antara kode dan dokumentasi belum ditetapkan (Q-C6/Q-O18, F-005/F-006).
6. Dashboard belum memiliki automated test runner dan tidak ada file `*.test.*`/`*.spec.*` (lihat Bagian 3.2).

Rekomendasi agent untuk setiap blocker tersedia pada decision sheet, tetapi **kolom Keputusan Owner sengaja kosong**. Agent tidak memilih salah satu interpretasi sendiri.

---

## 2. Infrastruktur yang sudah siap

| No | Item | Bukti statis | Status |
|---|---|---|---|
| 2.1 | Konfigurasi PHPUnit backend | `backend/phpunit.xml:20-37` menetapkan `APP_ENV=testing`, `DB_CONNECTION=mysql`, `DB_DATABASE=laundry_phase1_test`, cache/session array, queue sync | READY (konfigurasi) |
| 2.2 | Database guard aktif | `backend/app/Providers/BiTestDatabaseGuardProvider.php:16-31,44-92` memblokir `migrate`, `db:seed`, `db:wipe`, `phpunit`, `test`, dll. di luar `mysql/laundry_phase1_test` saat testing | READY |
| 2.3 | Guard di base test | `backend/tests/TestCase.php:9-26` memaksa koneksi `mysql` dan database `laundry_phase1_test` | READY |
| 2.4 | Helper V2 & jam uji | `backend/tests/V2TestCase.php:22-37` memakai `RefreshDatabase`, `setClock()` berbasis `Asia/Jakarta`, helpers master data & actor | READY secara teknis; **penggunaannya menunggu Q-C8/Q-O11** |
| 2.5 | Automated test backend | 148 metode `test*` pada 22 file; rincian Bagian 4 | INVENTORY READY; hasil belum diverifikasi ulang Phase 0 |
| 2.6 | Factory & seeder | `backend/database/seeders/*` (role/permission, admin, layanan, metode, waktu, setting) dan `backend/database/factories/**` (V1/V2) tersedia | READY |
| 2.7 | Rencana manual Core | `docs/testing/CORE_MANUAL_TEST_PLAN.md` — CORE-01..CORE-34, field lengkap | READY |
| 2.8 | Rencana manual BI V2 | `docs/testing/BI_V2_MANUAL_TEST_PLAN.md` — BI2-01..BI2-35, field lengkap | READY |
| 2.9 | Tracker 69 skenario | `docs/testing/MANUAL_TEST_EXECUTION_TRACKER.md` — semua `NR`, urutan Core→BI, matriks ekspor 140 sel, snapshot, log keputusan | READY |
| 2.10 | Decision sheet | `docs/testing/OWNER_TESTING_DECISION_SHEET.md` — 30 pertanyaan, 9 field each, 8 temuan statis | READY sebagai instrumen; **belum dijawab** |
| 2.11 | Build/type-check dashboard | `dashboard/package.json:6-13` memiliki `build`, `build-only`, `type-check`, `lint`, `format` | READY untuk build check; bukan automated test |
| 2.12 | Results & summary otomatis | Direktori `docs/testing/results/` dengan ledger, generator, laporan placeholder | READY pada Phase 0 |

---

## 3. Infrastruktur yang belum siap

### 3.1 Blocker keputusan & ekspektasi

| Item | Kondisi | Dampak |
|---|---|---|
| Matriks permission V1/V2 | `docs/test-accounts.md` usang vs `RolePermissionSeeder.php` + migrasi `000003`/`000006` (F-008) | CORE-01/04/19/24, BI2-07/25-28 tidak bisa diberi PASS/FAIL bermakna sebelum Q-C1/Q-O3 |
| Status V1 vs V2 | V1 permisif, V2 ketat + `siap_diambil` sebagai sub-status | CORE-08/30 butuh Q-C3 |
| Penyelesaian order | V1 auto-complete tanpa bukti; V2 wajib bukti + penerima + aktor | CORE-10 butuh Q-C4 |
| Hard delete vs void | V1 hard delete; V2 void/soft delete + audit | CORE-11/24/30 butuh Q-C12 |
| Multi-baris order | Implementasi & Q-03 mengizinkan; PRD 2.0 draft masih satu layanan per nota | CORE-06 & BI2-13 butuh Q-O12 |
| Angka resmi | 62/61 rute, 95/94 KPI | BI2-04/08 butuh Q-O13 + verifikasi runtime |
| UAT historis | Sign-off `develop @ 6802ace` tidak otomatis berlaku di `a3fabce` | Q-O1 menentukan apakah 69 skenario dijalankan ulang penuh |
| Scheduler expiry | Kode register setiap 5 menit; dokumen menyatakan tidak ada scheduler/queue | Q-C6/Q-O18 + F-005/F-006 |

### 3.2 Kesiapan lingkungan & data

| ID | Prasyarat | Kondisi aktual | Status |
|---|---|---|---|
| PRE-C04 / PRE-04 | 4 akun seeded + akun negatif | 4 role ada di rencana; `UAT-TANPAIZIN`/`UAT-TAMU` belum tersedia | NOT READY — Q-O2 |
| PRE-C07 / PRE-06 | Jam terkontrol | `setClock()` tersedia, tetapi izin penggunaan belum diberikan | NOT READY — Q-C8/Q-O11 |
| PRE-C09 / PRE-09 | Bukti serah terima, nota, refund | Belum disediakan; agent tidak boleh mengarang referensi | NOT READY — Q-O9 |
| PRE-C10 / Q-C7 | `landing.key` | Kunci ada sebagai konsep konfigurasi; nilai testing tidak diberikan dan tidak dibaca/ditampilkan | NOT READY |
| PRE-05 / Q-O2 | `VITE_API_BASE_URL` | Berkas `.env` dashboard ada, tetapi target testing belum dikonfirmasi Owner | NOT READY |
| PRE-07 / Q-O10 | Master wilayah untuk import | Struktur JSON diketahui; berkas resmi/sumber belum ditentukan | NOT READY |
| PRE-10 / Q-O15 | tmp writable & kuota 140 export | Belum diverifikasi; simulasi gagal tulis memerlukan izin ops | NOT READY |
| Automated dashboard | Test runner & file test | `dashboard/package.json` tidak memuat Vitest/Jest/Cypress/Playwright; tidak ditemukan `*.test.*`/`*.spec.*` di luar `node_modules` | NOT READY |
| Landingpage lokal | `landingpage/server/api/delivery-requests.post.ts` modified | Perubahan user `M` tidak disentuh; baseline audit = `a3fabce` | OUT OF SCOPE sampai Q-C7 |
| WAHA | Kredensial & nomor uji | Service gagal diam-diam bila kosong; tidak ada kredensial | OUT OF SCOPE — Q-C9 |

### 3.3 Temuan statis yang sudah jelas

Lihat [BUG_FINDINGS.md](BUG_FINDINGS.md). Ringkasan: F-001 route 404, F-002 selector export, F-003 pagination UI, F-004 pencarian pembayaran, F-005/F-006 scheduler & jendela expiry, F-007 filter audit, F-008 matriks role usang. Semua masih **Open** dan belum dihitung sebagai FAIL hasil eksekusi.

---

## 4. Skenario yang sudah tersedia

### 4.1 Baseline manual (69)

| Rencana | Jumlah | ID | Status awal |
|---|---:|---|---|
| `CORE_MANUAL_TEST_PLAN.md` | 34 | CORE-01..CORE-34 | `NR` → `NOT RUN` di ledger |
| `BI_V2_MANUAL_TEST_PLAN.md` | 35 | BI2-01..BI2-35 | `NR` → `NOT RUN` di ledger |
| **Total** | **69** | — | **0 PASS, 0 FAIL, 0 BLOCKED, 69 NOT RUN** |

Setiap skenario baseline memiliki: Test ID, nama, modul/jenis, role, preconditions & data demo, langkah, expected result, kriteria PASS/FAIL, dan bukti. Field hasil ditambahkan di [STATUS_LEDGER.csv](STATUS_LEDGER.csv) dan laporan hasil.

### 4.2 Inventory automated backend (148 metode, statik)

| Berkas | Jumlah | Fokus |
|---|---:|---|
| `Feature/BiOwnerRemediationTest.php` | 12 | V1/V2 delete semantics, void audit, legacy status, cohort marker |
| `Feature/RolePermissionTest.php` | 10 | Matriks V1, seeder idempotent, BI permission tidak lewat V1 |
| `Feature/BiOwnerRemediationTest.php` + `Feature/V2/RolePermissionMatrixTest.php` | 3 | 62 rute & matriks role |
| `Feature/V2/OrderIntegrityTest.php` | 15 | order, diskon sen, status, completion proof, void |
| `Feature/V2/PaymentIntegrityTest.php` | 16 | cash/transfer, expiry, retry, idempotensi, anti double count |
| `Feature/V2/KpiReportTest.php` | 20 | KPI, refund, cohort, paritas, export, UTC |
| `Feature/V2/LogisticsExpenseTest.php` | 13 | landing linkage, task expense, void, duplicate override |
| `Feature/V2/RefundTest.php` | 6 | expired funds, approval, cap, paid_at |
| `Feature/V2/ReportCoverageTest.php` | 6 | RPT-02/03/04/05/07/09/14 |
| `Feature/V2/CustomerRegionTest.php` | 10 | customer mapping review, region import/lookup |
| `Feature/V2/CompletionRemediationTest.php` | 7 | envelope, unauth, expiry boundary, retry, ambiguity |
| `Feature/V2/PermissionAndCompatibilityTest.php` | 6 | sanctum+permission tiap rute, envelope, V1 compatibility |
| `Feature/V2/DashboardApiContractTest.php` | 2 | payload dashboard & definisi KPI |
| `Feature/V2/KpiFinanceCoverageTest.php` | 4 | F-07/09/10/15/16/17/21 |
| `Feature/V2/OperationalIntegrationTest.php` | 4 | expiry command, scheduler registration, throttle, error log |
| `Feature/V2/ExportEvidenceTest.php` | 1 | PDF/XLSX/JSON evidence |
| `Feature/V2/V1RegressionTest.php` | 2 | V1 read/admin/settings surfaces |
| `Feature/BiOwnerRemediationTest.php` (dihitung di atas) + `Feature/ExampleTest.php` + `Unit/ExampleTest.php` | 2 | smoke |
| `Unit/V2/BiPeriodServiceTest.php` | 3 | Jakarta boundary, Monday week, previous range |
| `Unit/V2/DiscountAllocatorTest.php` | 4 | alokasi presisi & sisa pembulatan |
| `Unit/V2/XlsxWriterCleanupTest.php` | 2 | cleanup tmp XLSX |
| **Total** | **148** | Statik; **belum dijalankan ulang** pada Phase 0 |

> Klaim user "148/148 passed" dicatat sebagai konteks, bukan hasil yang diverifikasi agent. Tidak ada test yang dijalankan pada Phase 0.

---

## 5. Cakupan yang belum tercakup oleh 69 skenario

Usulan tambahan lengkap ada di [ADDITIONAL_TEST_DESIGN.md](../ADDITIONAL_TEST_DESIGN.md). Ringkasan:

| Kategori | ID usulan | Alasan teknis |
|---|---|---|
| Security | SEC-01..SEC-08 | Matrix unauth/role denial menyeluruh, IDOR order/task/payment/refund, mass assignment, direct export enumeration, audit immutability, landing key negatif |
| Integration | INT-01..INT-06 | Rantai kausal order→queue, task→kurir, delivery→bukti, payment→KPI, refund→F-11/F-12, expense→RPT/F-13 |
| UI/API boundary | UI-01..UI-04 | Pagination, pencarian, selector format, filter audit lanjutan (F-002/F-003/F-004/F-007) |
| Regression | REG-01..REG-02 | Gate eksplisit pasca-remediasi dan regresi automated suite |

20 desain ini **NOT RUN**, **belum disetujui**, dan **tidak dihitung** dalam total 69 baseline. Jika Owner menyetujui, ledger harus diperbarui sebelum dieksekusi agar ringkasan otomatis menghitungnya.

---

## 6. Pemetaan cakupan yang diminta Owner

### 6.1 Core

| Area yang diminta | Skenario baseline | Automated terkait | Status cakupan |
|---|---|---|---|
| Auth & session | CORE-01, CORE-31 | RolePermissionTest, CompletionRemediation | Covered; permission matrix menunggu Q-C1 |
| Role & permission 4 role | CORE-01..04, CORE-28/29 | RolePermissionMatrixTest, BiOwnerRemediation | Covered; Q-C1/Q-C8 |
| User management | CORE-04 | BiOwnerRemediation | Covered; Q-C1 |
| Customer management | CORE-05/06, BI2-29 | CustomerRegionTest | Partial di Core; UI-01 |
| Service & price | CORE-02, CORE-05/06 | DiscountAllocatorTest | Covered |
| Order creation | CORE-05/06 | OrderIntegrityTest | Covered; Q-C5/Q-O12 |
| Validation & price calc | CORE-05/06, CORE-31 | DiscountAllocatorTest | Covered |
| Antrean | CORE-07, BI2-02 | DashboardApiContractTest | Covered sebagai status list, bukan tiket persisten |
| Proses cuci | CORE-09, CORE-08 | OrderIntegrityTest | Covered via status `Diproses`; menu 404 F-001 |
| Pengeringan / pelipatan / setrika | CORE-09/Finishing | OrderIntegrityTest | Covered sebagai sub-alur Finishing sesuai Q-04/Q-05, bukan tahap terpisah |
| Penugasan pekerjaan | CORE-14/15 | LogisticsExpenseTest | Covered; INT-02 |
| Task karyawan | CORE-12/14/15/17/18 | LogisticsExpenseTest | Covered |
| Penjemputan | CORE-12/13/16 | CustomerRegionTest, LogisticsExpenseTest | Covered; Q-C7 |
| Pengantaran | CORE-14/15/16/17 | LogisticsExpenseTest | Covered |
| Serah terima | CORE-10 | OrderIntegrityTest | Covered; Q-C4 |
| Pembayaran tunai/transfer/QRIS | CORE-19..23 | PaymentIntegrityTest | Covered |
| Pembatalan | CORE-11 | OrderIntegrityTest, BiOwnerRemediation | Covered; Q-C12 |
| Refund & integritas transaksi | CORE-23, BI2-14/27 | RefundTest | Covered terutama di BI; Q-O9 |
| Riwayat status | CORE-07/08/30 | OrderIntegrityTest | Covered |
| Tracking pelanggan | CORE-32 | CustomerRegionTest | Partial; landing positif saja, SEC-08 |
| Validasi/input/error | CORE-03/05/06/31/33 | CompletionRemediationTest | Covered |
| Keamanan antar-role | CORE-01/28/29 | RolePermissionMatrixTest | Covered sebagian; SEC-01..08 |
| Konsistensi data | CORE-16/20/22/24/26/30 | KpiReportTest, BiOwnerRemediation | Covered; INT-01..06 |
| Regresi V1 | CORE-34 | V1RegressionTest, BiOwnerRemediation | Covered; REG-01/02 |

### 6.2 BI V2

| Area yang diminta | Skenario baseline | Automated terkait | Status cakupan |
|---|---|---|---|
| Dashboard & KPI | BI2-01..07 | DashboardApiContractTest, KpiReportTest | Covered |
| Seluruh definisi KPI | BI2-04 | DashboardApiContractTest | Covered; Q-O13 |
| RPT-01..RPT-14 | BI2-08..22 | ReportCoverageTest, KpiReportTest | Covered |
| Pendapatan/pengeluaran/pembayaran/refund/arus kas | BI2-01/05/10/11/12/14/25/26/27/28 | KpiFinanceCoverageTest, PaymentIntegrityTest, RefundTest | Covered; Q-O9 |
| Pelanggan & retensi | BI2-16/29 | KpiReportTest, CustomerRegionTest | Covered; Q-O11/Q-O14 |
| Layanan & performa karyawan | BI2-15/18 | ReportCoverageTest, KpiReportTest | Covered |
| Operasional | BI2-02/18 | OperationalIntegrationTest | Covered |
| Filter periode | BI2-06/09 | BiPeriodServiceTest | Covered |
| Filter outlet/wilayah | BI2-17/30 | CustomerRegionTest | Partial untuk outlet; wilayah covered |
| Pagination | BI2-25/29/30 | — | Gap UI F-003; UI-01 |
| Pencarian | BI2-25 | — | Gap F-004; UI-02 |
| Export PDF/XLSX | BI2-32/34 | ExportEvidenceTest, KpiReportTest | Covered; Q-O15 & UI-03 |
| Audit log | BI2-31 | BiOwnerRemediationTest | Covered sebagian; SEC-07/UI-04 |
| Hak akses BI | BI2-03/07/33 | RolePermissionMatrixTest, PermissionAndCompatibilityTest | Covered; Q-O3 |
| Data kosong/tidak lengkap | BI2-06/24 | KpiReportTest, CompletionRemediationTest | Covered |
| API vs dashboard | BI2-23/35 | DashboardApiContractTest | Covered |
| BI vs sumber Core | BI2-05/23/27 | KpiReportTest, PaymentIntegrityTest | Covered; INT-04..06 |

### 6.3 Security & Integration

| Permintaan Owner | Baseline | Tambahan |
|---|---|---|
| Tanpa autentikasi | BI2-07/24/33, CompletionRemediation `unauthenticated_v2_request...` | SEC-01, SEC-06 |
| Role tanpa permission / direct endpoint / parameter | CORE-28/29, BI2-07/33 | SEC-02, SEC-05 |
| IDOR/data pengguna lain | CORE-18 (task) | SEC-03, SEC-04 |
| Mass assignment | Automated sebagian (`change_amount`, `parent_attempt_id`) | SEC-05 |
| Export & audit | BI2-31/33/34 | SEC-06, SEC-07, UI-04 |
| Order→antrean→history | CORE-06/07/08 | INT-01 |
| Task→karyawan→pengantaran→bukti | CORE-10/14/15/18 | INT-02, INT-03 |
| Payment→record→BI | CORE-19/20/22, BI2-05 | INT-04 |
| Refund→BI periode | BI2-14/27 | INT-05 |
| Core→agregasi BI & efek samping V1 | CORE-30/34, BI2-23 | INT-06, REG-01/02 |

---

## 7. Akun yang diperlukan

| Akun | Tujuan | Sumber/status |
|---|---|---|
| `owner@owner.com` / Owner seeded | KPI finance, approve refund, reopen, region | Rencana PRE-C04; password tidak dicatat di laporan ini |
| `admin@admin.com` / Admin seeded | verifikasi payment, expense, report | Rencana PRE-C04 |
| `karyawan@karyawan.com` / Karyawan seeded | order, task, landing | Rencana PRE-C04 |
| `kurir@kurir.com` / Kurir seeded | delivery task & scope | Rencana PRE-C04 |
| `UAT-TANPAIZIN` | 403 dengan token sah tetapi tanpa permission | **Belum ada** — Q-O2 |
| `UAT-TAMU` | 401 guest | **Belum ada** — Q-O2 |
| Akun override GRANT/DENY sementara | CORE-29 DENY wins | **Belum ada** — Q-C8 |
| Klien landing | CORE-32/SEC-08 dengan `LANDING_API_KEY` testing | Nilai belum diberikan — Q-C7 |

Semua akun uji dibuat/dikelola hanya di DB testing dan dicatat ID-nya. Tidak ada password/token yang ditulis ke laporan.

---

## 8. Data demo yang diperlukan

| Data | Prefix/suffix | Status |
|---|---|---|
| Order, customer, task | `UAT-CORE-<TANGGAL>-<RUN>-<NOMOR>` / `UAT-BI2-<TANGGAL>-<RUN>-<NOMOR>` | Harus dibuat saat eksekusi; tidak pakai fixture historis tanpa Q-C10/Q-O14 |
| Layanan, waktu layanan, metode `tunai`/`transfer_bank`/`qris` | Seeder dasar | Tersedia sesuai PRE-C05 |
| Kategori expense, region, attempt, refund | Tidak di-seed default | Harus dibuat uji |
| Wilayah import | `UAT-PROV-A → UAT-KOTA-A1 → UAT-KEC-A11` | Butuh berkas/sumber — Q-O10 |
| Bukti serah terima/refund/nota | Referensi unik per skenario | Butuh Owner — Q-O9/PRE-C09 |
| Nominal | Kelipatan 1.000; sen unik hanya BI2-13 | Dilarang nominal historis `61.200`, `40.000`, `60.000`, `25.000`, `15.000` tanpa persetujuan |
| Jam uji | `test_clock` per skenario | Butuh Q-C8/Q-O11 |
| Snapshot agregat | Sebelum & sesudah tiap phase | Tracker Bagian 5 sudah disiapkan, belum diisi |

---

## 9. Blocker dan keputusan Owner

### 9.1 BLOCKING (17) — harus dijawab sebelum eksekusi terdampak

| ID | Pertanyaan singkat | Rekomendasi agent | Skenario terdampak |
|---|---|---|---|
| Q-C1 | Matriks permission V1 mana yang dipakai | A — DB testing aktual; F-008 dicatat | CORE-01/04/05/19/24, BI2-07 |
| Q-C3 | Dual kontrak V1 permisif vs V2 ketat | A — dual kontrak dikonfirmasi | CORE-08/30 |
| Q-C4 | Acuan penyelesaian order | A — V2 Q-23/Q-34; V1 legacy | CORE-10 |
| Q-C6 | Scheduler expiry aktif atau manual | A — manual-saja di testing | CORE-21/22 |
| Q-C7 | File landing lokal & `LANDING_API_KEY` | A — abaikan file lokal; minta kunci | CORE-12/32, SEC-08 |
| Q-C8 | Jam terkontrol + akun/override uji | A — izinkan di DB testing, dicatat | CORE-04/21/29 |
| Q-C12 | Hard delete V1 vs void V2 | A — dual semantics + risiko dicatat | CORE-11/24/30 |
| Q-O1 | UAT historis jadi baseline atau ulang | A — jalankan ulang 69 di `a3fabce` | Semua BI2 |
| Q-O2 | URL backend & akun negatif | A — berikan URL & akun uji | BI2-07/24/31/33 |
| Q-O3 | Matriks permission BI V2 | A — migrasi `000003` + `000006` | BI2-07/25-28 |
| Q-O9 | Nilai bukti & `verified_amount` refund | A — Owner tetapkan; B jika delegasi | BI2-12/14/27, INT-05 |
| Q-O10 | Berkas master wilayah | A/B — berkas resmi atau data uji disetujui | BI2-30, UI-01 |
| Q-O11 | Metode jam terkontrol BI | A — `Carbon::setTestNow()` | BI2-16/26 |
| Q-O12 | Multi-baris vs PRD draft | A — Q-03/P-01 jadi acuan uji | CORE-06, BI2-13 |
| Q-O13 | 62/61 rute & 95/94 KPI | A + verifikasi runtime | BI2-04/08 |
| Q-O15 | tmp writable & kuota 140 export | A — konfirmasi ops + simulasi terbatas | BI2-32/34 |
| Q-O18 | Konflik scheduler BI | A — manual-saja; F-005/F-006 | BI2-26, CORE-21 |

### 9.2 NON-BLOCKING (13)

Q-C2, Q-C5, Q-C9, Q-C10, Q-C11, Q-O4, Q-O5, Q-O6, Q-O7, Q-O8, Q-O14, Q-O16, Q-O17. Rekomendasi dan konsekuensinya ada pada Bagian 5.2 decision sheet.

### 9.3 Persetujuan cakupan tambahan

Owner juga perlu memutuskan apakah 20 desain tambahan pada `ADDITIONAL_TEST_DESIGN.md` boleh masuk cakupan. Rekomendasi agent: setujui SEC-01..SEC-08 dan INT-01..INT-06 sebelum Phase 1/4; UI-01..UI-04 menyusul setelah Q-O5/Q-O6/Q-O7/Q-O16; REG-01/REG-02 wajib sebelum sign-off akhir.

---

## 10. Laporan wajib Phase 0

| # | Item | Isi |
|---|---|---|
| 1 | Phase yang diselesaikan | PHASE 0 — Testing Readiness Audit |
| 2 | Test yang dijalankan | 0 automated, 0 manual; hanya inspeksi statik |
| 3 | PASS / FAIL / BLOCKED / NOT RUN | 0 / 0 / 0 / **69** baseline; 0 / 0 / 0 / 20 usulan tambahan |
| 4 | Bukti hasil | Laporan Phase 0 ini, `SUMMARY.md`, `STATUS_LEDGER.csv`, laporan hasil placeholder, `TESTING_EVIDENCE_INDEX.md`; belum ada bukti eksekusi |
| 5 | Bug ditemukan | 0 bug eksekusi; 8 temuan statis F-001..F-008 (4 Medium, 4 Low), belum FAIL |
| 6 | File dibuat/diubah | `docs/testing/ADDITIONAL_TEST_DESIGN.md`; `docs/testing/results/*` (lihat `results/README.md`). Tidak ada file kode/PRD/konfigurasi/database yang diubah |
| 7 | Database digunakan | Tidak ada koneksi/eksekusi; target konfigurasi `mysql/laundry_phase1_test` |
| 8 | Risiko | Eksekusi dengan ekspektasi permission salah, expiry tak reproducible, kontaminasi data historis, export 140 gagal karena tmp, sign-off UAT lama salah dipakai, dashboard tanpa automated test |
| 9 | Pekerjaan berikutnya | Menunggu Owner menjawab 17 blocker + menyetujui cakupan tambahan; setelah itu Phase 1 Core Automated Testing |
| 10 | Keputusan Owner dibutuhkan | 17 BLOCKING, 13 NON-BLOCKING, dan persetujuan 20 desain tambahan |

---

## 11. Pernyataan batas

- Tidak ada perubahan implementasi Core/BI hanya untuk membuat test lulus.
- Tidak ada PRD, keputusan Q-01..Q-36, migration, seeder, config, atau database yang diubah.
- Tidak ada merge, deploy, API V3, payment gateway, backfill, production DB, cleanup, atau penghapusan perubahan lokal.
- Perubahan lokal user (`landingpage/server/api/delivery-requests.post.ts`, `AUDIT_REPORT*.md`, `docs/review/`) tidak disentuh.
- Semua status hasil tetap `NOT RUN` hingga ada eksekusi dan bukti.

**Langkah berikutnya milik Owner:** isi kolom Keputusan Owner pada `docs/testing/OWNER_TESTING_DECISION_SHEET.md`, berikan prasyarat lingkungan/data, dan nyatakan persetujuan memulai Phase 1. Agent berhenti sampai ada instruksi tersebut.
