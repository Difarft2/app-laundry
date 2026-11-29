# BI V2 — Penutupan Gap Operasional Akhir — 29 November 2026

| Informasi | Nilai |
|---|---|
| Dokumen | `BI_FINAL_OPERATIONAL_GAP_CLOSURE_2026-11-29.md` |
| Versi | v1.0.0 |
| Branch / HEAD | `develop`, `6802ace` (tidak berubah) |
| Lingkungan terverifikasi | `APP_ENV=testing`, `DB_CONNECTION=mysql`, `DB_DATABASE=laundry_phase1_test` (diverifikasi aktif via `php artisan tinker --env=testing`) |
| Sifat | Audit + perbaikan teknis terbatas + rekomendasi. **Bukan otorisasi produksi.** |
| Hubungan dokumen | Melengkapi `BI_V2_REMEDIATION_ADDENDUM_2026-11-29.md`, `BI_V2_BACKFILL_PREPARATION_2026-11-29.md`, dan `BI_V2_PRODUCTION_READINESS_2026-11-29.md`. Tidak menimpa UAT sign-off maupun keputusan Owner Q-01–Q-36. |

> **Pernyataan tegas:** tidak ada perubahan produksi, tidak ada historical backfill, tidak ada migrasi/seed pada database selain `laundry_phase1_test`, tidak ada deployment, tidak ada commit/push/merge/rebase/reset/checkout/stash/clean, dan tidak ada perubahan PRD 2.0 atau keputusan Owner Q-01–Q-36. Dua stash existing tetap utuh.

---

## 1. Executive summary

Audit ulang terhadap dokumentasi wajib dan implementasi aktual menunjukkan bahwa seluruh 15 gap remediasi sebelumnya tetap tertutup, 62 rute `/api/v2` tetap aktif dengan `auth:sanctum` + `permission:bi.*`, dan tidak ada BI endpoint di `/api/v1`. Tujuh gap operasional yang diminta (A–G) sudah diaudit satu per satu. Dua perbaikan teknis kecil dilakukan tanpa menyentuh kebijakan bisnis:

1. `XlsxWriter` kini menghapus berkas temporer XLSX pada **semua** jalur keluar, termasuk kegagalan pembangkitan OOXML; sebelumnya hanya satu cabang kegagalan yang melakukan `unlink`.
2. Tes rute V2 sekarang memastikan jumlah rute tepat **62** dan memasangkan rute `POST /expenses/{expense}/correct` yang sebelumnya tidak ada dalam daftar ekspektasi (daftar lama berisi 61 dan hanya mengassert `> 40`).

Hasil pengujian terbaru: backend **127/127 passed, 2.164 assertions** (baseline 125/125, 2.159 assertions + 2 test baru dan 5 assertion baru), frontend `npm run type-check` **PASS** dan `npm run build` **PASS** (`vite v6.4.3`, 1389 modul, advisory ukuran chunk bukan error). Seluruh angka historis (118/118, 125/125, 82 test, dll.) dipertahankan sebagai bukti periode masing-masing.

Kesimpulan status: secara teknis BI V2 siap memasuki gerbang persetujuan produksi, tetapi **migrasi produksi, backfill, dan deployment tetap BLOCKED** oleh keputusan Owner yang belum diberikan. Satu konflik operasional baru ditemukan: `BiTestDatabaseGuardProvider` memblokir perintah `migrate`/`migrate:status` di luar `mysql/laundry_phase1_test`, sehingga prosedur migrasi produksi pada checklist lama tidak dapat dijalankan apa adanya tanpa keputusan/perubahan yang disetujui.

---

## 2. Kondisi repository dan database testing

| Item | Kondisi aktual |
|---|---|
| Branch | `develop`, HEAD `6802ace`; tidak ada perubahan HEAD. |
| Working tree | 28 modified, 1 deleted, 40 untracked (entry level `git status --porcelain=v1`), 0 staged. File baru dalam direktori yang sudah untracked tidak menambah jumlah entry. |
| File deleted pre-existing | `backend/database/migrations/2026_11_15_181616_adjust_waktu_layanan_estimation.php` — dipertahankan apa adanya, tidak dikembalikan/dihapus lagi. |
| Stash | `stash@{0}` WIP whatsapp-invoice-tracking dan `stash@{1}` workspace/composer updates — tidak disentuh. |
| Database uji | `APP_ENV=testing` + `mysql/laundry_phase1_test` diverifikasi sebelum pengujian. Guard: `backend/tests/TestCase.php` dan `backend/app/Providers/BiTestDatabaseGuardProvider.php`. |
| Operasi DB | Hanya perintah test PHPUnit yang dijalankan (menggunakan `RefreshDatabase` pada DB uji). Tidak ada rollback, migrate manual, seed manual, atau backfill yang dijalankan dalam pekerjaan ini. |
| Perubahan lokal | Seluruh pekerjaan BI V2 tetap uncommitted; tidak ada `git add`, commit, push, merge, rebase, reset, checkout, clean, atau stash baru. |

---

## 3. Hasil audit gap A–G

### A. DB-07 — Penghapusan data dan foreign key — `COMPLETE`

**Kondisi aktual (bukti kode):**

- V1 hard delete tetap ada hanya pada tiga controller: `backend/app/Http/Controllers/Api/V1/OrderController.php:617-619`, `PengeluaranController.php:89-92`, `UserController.php:124-129`.
- V2 soft delete/void: kolom `deleted_at`/`void_*` ditambahkan oleh `2026_11_29_000002...:35,68,94,112,117`; model V1 yang memakai `SoftDeletes` antara lain `Pesanan`, `Pembayaran`, `Pengeluaran`, `AntarJemput`, `User`. Alur void V2 bersifat non-destruktif dan audit: `OrderService.php:426-466`, `ExpenseService.php:495-552`, `RefundService.php:430-477`, `LogisticsService.php:451-509`, `BiAuditService.php:18-37`.
- FK `refunds.id_pesanan` memakai `restrictOnDelete()` (`2026_11_29_000001...:153`); `refunds.id_pembayaran` memakai `nullOnDelete()` (`:154`). Tidak ada kode aplikasi yang menghapus `pembayaran` secara fisik.
- Guard aplikasi V1 menolak hapus pesanan bila ada pembayaran/refund/riwayat produksi (`OrderController.php:586-615`).
- Void register sengaja membaca baris soft-deleted via `DB::table()`/`withTrashed()` (`VoidRegisterService.php:46-61`, `AuditController.php:152-230`), sedangkan KPI/laporan aktif mengecualikannya (`KpiSnapshot.php:1298-1300`, `ReportDataset.php:1042-1044`). Ini sesuai Q-21/Q-28.

**Keputusan:** RESTRICT **dipertahankan**. Tidak ada perubahan FK, aturan hapus, atau mekanisme void. Rekomendasi awal (`RESTRICT` + void/soft-delete V2) sudah sesuai implementasi dan keputusan Owner ("Opsi B" pada `BI_OWNER_REVIEW.md:424`).

**Risiko residual (bukan pelanggaran keputusan):** `PengeluaranController::destroy()` (V1) tetap menghapus baris dan meng cascade `expense_status_histories`; audit trail tanpa FK tetap menyimpan ID entity. V1 user hard delete mengosongkan atribut aktor finansial. Ini adalah konsekuensi dari Opsi B yang sudah disetujui, bukan defect V2. Tidak diubah tanpa persetujuan baru (lihat `OPS-01`).

**Recovery:** tidak ada undelete aplikasi untuk `forceDelete()`. Pemulihan finansial mengandalkan backup atau rekonstruksi dari `bi_audit_trails` + tabel event.

---

### B. Migration rollback residuals — `COMPLETE WITH OWNER DECISION REQUIRED`

| Migrasi | Masalah menurut kode | Kehilangan data? | Aman sebagai migration produksi? | Perlu migration additive? |
|---|---|---|---|---|
| `2026_11_29_000002_add_bi_v2_fields_to_core_tables.php` | `down():124` memanggil `setStatusPembayaran(V1)` sebelum kolom dihapus. Jika ada baris `kedaluwarsa` (status V2 normal, ditulis `PaymentAttemptService.php:36,599`), MySQL strict mode memunculkan error 1265 `Data truncated`; non-strict menyimpan nilai enum invalid. `down()` juga menghapus `expires_at`, `void_*`, `parent_attempt_id`, `deleted_at` (`:144-176`), mengembalikan baris soft-deleted ke tampilan. | **Ya**, bila rollback berhasil: kolom V2 hilang dan tidak kembali hanya dengan menjalankan `up()` lagi. Bila strict mode aktif, rollback gagal sebelum penghapusan kolom (migration tetap `Ran`). | **`up()` aman** (additive, ada guard `hasColumn`/`hasIndex`, `:182-267`). **`down()` tidak aman** pada DB yang sudah memakai V2. | **Tidak.** Migration baru tidak dapat memperbaiki DDL di dalam `down()` migration lama. Menambah migrasi yang mengubah `kedaluwarsa` ke status V1 juga merusak makna finansial dan membutuhkan keputusan Owner. |
| `2026_11_29_000004_allow_ambiguous_customer_phone.php` | `up():21-29` menghapus unique index `no_hp` dan menggantinya index non-unik (tidak ada baris yang dihapus). `down():40-48` menghapus index biasa lalu membuat unique index. Jika ada `no_hp` duplikat (kasus Q-26), `CREATE UNIQUE INDEX` gagal 1062; karena DDL MySQL tidak transaksional, rollback bisa setengah jadi (index biasa sudah hilang). | Tidak ada baris hilang; yang hilang adalah index bila rollback gagal di tengah. | **`up()` aman**; `down()` bersifat kondisional dan gagal keras bila duplikat ada. | **Tidak diperlukan.** |

**Prosedur recovery yang direkomendasikan:** anggap V2 migrations sebagai *forward-only* di produksi.Sebelum eksekusi produksi: backup logical + checksum + restore drill pada DB uji terpisah. Jika rollback terpaksa: (1) hitung duplikat `no_hp` dan baris `kedaluwarsa`; (2) jangan jalankan rollback bila keduanya ada; (3) jika rollback `000004` gagal di tengah, buat ulang `customers_no_hp_index`; (4) untuk `000002`, pulihkan dari backup, bukan dengan `up()` ulang; (5) status `kedaluwarsa` dapat direkonstruksi dari `payment_attempt_events` (`action='expired'`, `status_selanjutnya='kedaluwarsa'`, `000001:102-128`) + `bi_audit_trails` (`000001:194-209`). Tidak ada rollback yang dijalankan dalam pekerjaan ini.

**Catatan:** migration lama sengaja **tidak diubah**. Mengubah `down()` agar "terlihat berhasil" dilarang; mengubahnya menjadi preflight-guard yang melempar error juga baru dilakukan bila Owner memilih opsi tersebut (lihat `OPS-02`).

---

### C. Legacy permission migration — `COMPLETE WITH OWNER DECISION REQUIRED`

**Kondisi aktual:**

- `backend/database/migrations/2026_11_24_000100_add_finance_manage_permission.php:11-26` membuat `finance.manage` dan memberikannya ke role `owner` dengan `firstOrCreate()`/`givePermissionTo()` (additive).
- `down():28-38` memakai `Role::findByName()` dan `Permission::findByName()` (keduanya **melempar exception** bila tidak ada, sehingga `if ($owner && $permission)` efektif selalu benar setelah lookup sukses), lalu `DB::table('permissions')->where('name','finance.manage')->delete()` **tanpa filter guard_name dan tanpa pengecekan referensi**.
- Spatie pivot FK cascade (`2026_11_12_093309_create_permission_tables.php:104-112`) berarti penghapusan permission juga mencabut grant Admin, role kustom, dan override user langsung. `user_permission_overrides` menyimpan nama tanpa FK (`2026_11_28_140000...:25-35`) sehingga bisa menjadi baris usang. Tidak ada `forgetCachedPermissions()` di `down()`.
- `finance.manage` dipakai V1 (`routes/api.php:156-163`) dan V2 (`ExpenseService.php:317,625`). Seeder additive memberikannya ke Owner + Admin (`RolePermissionSeeder.php:54,110,140`); migrasi `000006:17-35` menyamakan Admin. Sebaliknya, `000003::down()` sudah reference-aware (`:117-212`) dan `000006::down()` hanya mencabut grant Admin (`:38-75`).

**Keputusan:** tidak ada perubahan kode. Editing migration lama yang sudah terpakai tidak akan memperbaiki deployment yang sudah berjalan, dan mengubah matriks izin memerlukan Owner. Rekomendasi: perlakukan rollback `000100` sebagai tidak didukung; jika terjadi, jalankan `migrate` ulang + `RolePermissionSeeder` (additive) + `forgetCachedPermissions()`, lalu pulihkan grant kustom dari backup/audit (lihat `OPS-03`).

---

### D. Payment expiry scheduler — `COMPLETE WITH OWNER DECISION REQUIRED`

**Kondisi aktual:**

- Tidak ada `Schedule::`, `app/Console`, `ShouldQueue`, `dispatch()`, atau cron di source (`routes/console.php:1-8` hanya `inspire`; `bootstrap/app.php:16-22` tidak memakai `withSchedule()`).
- Satu-satunya pemicu expiry massal adalah `POST /api/v2/payments/expire-due` (`routes/api/v2/payments.php:15-16`, `PaymentAttemptController.php:109-118`, `PaymentAttemptService.php:473-500`). Endpoint ini memakai `auth:sanctum` + `permission:bi.payments.create`, **tanpa `throttle:`**, dan belum dipanggil UI (`dashboard/src/services/bi-v2.ts:598` hanya berisi wrapper).
- Perlindungan pemrosesan ganda sudah ada di level data: kandidat diambil di luar transaksi (`:477-482`), lalu `DB::transaction(..., 3)` + `lockForUpdate()` pada `lockAttempt()` (`:748-751`), cek ulang status/`expires_at` (`:490-492`), dan `markExpired()` memiliki guard sendiri (`:587-630`). Ekspiry manual sebelum jendela 1 jam ditolak 409 (`CompletionRemediationTest.php:65-93`). Jadi dua sweep bersamaan tidak menghasilkan transisi ganda, meski tidak ada request-level idempotency key / named lock.

**Rekomendasi operasional (belum diaktifkan):** expiry perlu otomatis agar attempt `menunggu` tidak tertinggal dan F-08/F-18 tidak menyesatkan. Interval **5 menit** (maksimal 15 menit) via Laravel scheduler: satu entri cron `* * * * * cd /app/backend && php artisan schedule:run >> /dev/null 2>&1`, dengan `Schedule::command(...)->everyFiveMinutes()->withoutOverlapping()->onOneServer()` yang memanggil service dengan actor sistem, bukan user. Tambahkan `throttle` pada endpoint manual bila tetap dipakai operator. Logging: jumlah kandidat, jumlah transisi, durasi, dan error. Pemulihan bila scheduler mati: jalankan endpoint manual oleh pemegang izin, lalu verifikasi tidak ada `menunggu` dengan `expires_at <= now()`. **Tidak ada cron/scheduler yang dipasang** (lihat `OPS-04`).

---

### E. Export archive dan retention — `COMPLETE WITH OWNER DECISION REQUIRED`

**Kondisi aktual:**

- Ekspor PDF/XLSX dibangun sepenuhnya in-memory dan dikirim sebagai binary attachment (`ExportController.php:19-41`); header `X-Report-ID`, `X-Export-Format`, `Content-Disposition: attachment`. JSON adalah response API biasa (`ReportController.php:45-63`), bukan format ekspor (`ExportRequest.php:20-25` hanya menerima `pdf|xlsx`). Bukti `.json` di `storage/app/bi-v2-uat-evidence/` adalah artefak UAT opt-in (`UAT_WRITE_EXPORT_EVIDENCE=1`)，bukan arsip produksi.
- XLSX memakai `tempnam(sys_get_temp_dir(), 'bi-xlsx-')` (`XlsxWriter.php:32`). Sebelum perbaikan, hanya cabang `addFromString()` gagal yang melakukan `unlink`; kegagalan `open()`, pembangkitan XML, `close()`, atau `file_get_contents()` menyisakan berkas. Tidak ada konfigurasi `Storage::put`, disk arsip, atau retensi di source (`config/filesystems.php:31-63` hanya `local/public/s3`). Tidak ada logging ekspor di controller/service.
- Persyaratan lingkungan: PHP `ZipArchive` tersedia (diverifikasi `php -r` → `zip:yes`), direktori tmp harus dapat ditulis oleh user PHP-FPM/CLI, dan kuota tmp perlu dipantau. DomPDF merender in-memory; tidak ada temp file aplikasi untuk PDF.

**Perbaikan dilakukan:** `try/finally` pada `XlsxWriter::write()` sehingga berkas temporer dihapus pada sukses maupun gagal; tests menutup kedua jalur. Tidak ada penyimpanan permanen yang dibuat.

**Rekomendasi:** default = **tanpa arsip permanen** (sesuai kondisi sekarang). Bila Owner menginginkan arsip: gunakan disk lokal internal dengan izin `bi.export` + pembatasan peran, namespace `exports/{year}/{month}/`, retensi yang ditetapkan Owner, checksum, dan pencatatan audit; jangan mengunggah ke layanan eksternal tanpa keputusan terpisah. Lihat `OPS-05`.

---

### F. Monitoring dan alert — `COMPLETE WITH OWNER DECISION REQUIRED`

**Kondisi aktual:** envelope error V2 seragam di `bootstrap/app.php:34-94`; audit trail ditulis ke `bi_audit_trails` (`BiAuditService.php:18-37`); konfigurasi logging hanya `stack/single/daily/slack/papertrail` bawaan (`config/logging.php:21,55-103`) dengan `LOG_*` di `.env.example:18-21`. Tidak ada Sentry/Pulse/Telescope/APM, tidak ada `Log::` di controller/service V2, tidak ada correlation ID, tidak ada metrik/alert.

**Spesifikasi minimum yang disiapkan (belum diaktifkan):**

| Sinyal | Sumber log/data | Metrik | Severity | Tindakan |
|---|---|---|---|---|
| API 5xx V2 | `storage/logs/laravel-*.log` + akses log web server | rate 5xx per 5 menit; lonjakan > 2× baseline | Critical | Stop deploy/rollback artefak, cek stack trace, eskalasi Owner |
| 401/403 berulang | log akses + `users`/`bi_audit_trails` | count per IP/user per menit | High pada lonjakan; Medium sonst | Cek kredensial/role, kemungkinan brute force atau mismatch permission |
| Kegagalan ekspor | log aplikasi (perlu ditambahkan) + durasi respons | failed_count, p95 latency, sisa `bi-xlsx-*` di tmp | Medium | Cek ZipArchive/tmp quota; jalankan cleanup; laporkan Owner bila berulang |
| Kegagalan scheduler expiry | log scheduler + `payment_attempt_events`/`bi_audit_trails` | sweep gagal, `menunggu` dengan `expires_at <= now()` | High | Jalankan `expire-due` manual, verifikasi audit, perbaiki cron |
| Kegagalan migration | output `migrate`, log deploy | exit code ≠ 0, `migrate:status` mismatch | Critical | Hentikan deploy, restore dari backup, jangan `migrate:fresh` |
| Kegagalan backfill | change log + anomaly report | baris gagal, mismatch rekonsiliasi | High | Stop batch, evaluasi anomaly, minta keputusan Owner |
| Ketidaksesuaian rekonsiliasi | RPT-01–RPT-14 vs drill-down | ringkasan ≠ rincian, PDF ≠ XLSX | High | Tandai laporan non-final, jangan ekspor sebagai final |
| Anomali pembayaran/refund | `payment_attempt_events`, `refund_events`, `bi_audit_trails` | double attempt, refund tanpa bukti/verifikasi, F-12 negatif di luar Q-33 | High | Freeze aksi refund, tinjau Owner |
| Audit write failure | `bi_audit_trails` + log DB | insert gagal / entity tanpa audit | Critical | Hentikan mutasi terkait, perbaiki sebelum lanjut |

Tidak ada layanan monitoring eksternal yang diasumsikan tersedia. Minimal yang bisa dilakukan tanpa keputusan baru: kirim log ke channel `daily`, pastikan `APP_DEBUG=false`, dan definisikan threshold/escalation bersama operator (lihat `OPS-06`).

---

### G. Historical backfill readiness — `BLOCKED`

- Dokumen `BI_V2_BACKFILL_PREPARATION_2026-11-29.md:1,7-12` tetap `PREPARATION ONLY — NOT EXECUTED`; ketujuh gate di `:199-213` masih ☐ **BELUM**: sumber (`:205`), rentang tanggal (`:206`), mapping (`:207`), dry-run (`:208`), rekonsiliasi (`:209`), backup/recovery (`:210`), eksekusi akhir (`:211`). Placeholder tanggal `:71-75`, dry-run `:81-124`, dan anomaly report `:171-178` belum diisi.
- Tidak ada Artisan command, skrip shell/SQL, job, dispatch, atau commit bernama backfill di repository. `routes/console.php` hanya `inspire`.
- Q-36 tetap berlaku: V2 menolak status legacy/`proses_laundry` di application layer (`UpdateOrderStatusRequest.php:22-35`, `OrderService.php:28-33,319-321`, `OrderController.php:93-105`; bukti test `OrderIntegrityTest.php:641-663`, `BiOwnerRemediationTest.php:533-551`). Tidak ada auto-mapping, tidak ada constraint DB — **Accepted Risk** seperti yang disetujui Owner.
- Status: audit persiapan **COMPLETE**, eksekusi **BLOCKED**. Tidak ada backfill yang dijalankan; tidak ada data historis yang dimutasi (lihat `OPS-07`–`OPS-13`).

---

## 4. Audit tambahan kesiapan produksi

| Area | Temuan aktual | Status / tindakan |
|---|---|---|
| Env production | Checklist nama variabel ada di `BI_V2_PRODUCTION_READINESS...:43-60`; `.env.example` masih default lokal (`APP_ENV=local`, `APP_DEBUG=true`, SQLite). Secret tidak pernah dicatat. | ☐ Operator harus mengisi via secret manager. |
| APP_KEY / secret | `.env.testing` mengandung nilai uji; `.gitignore` mengecualikan file env. | Jangan salin ke produksi; rotasi oleh operator. Tidak ada secret ditulis di dokumen ini. |
| CORS & Sanctum | Tidak ada `backend/config/cors.php`; middleware HandleCors effectively inert. `config/sanctum.php:21-26` stateful default localhost; token expiration `null` (`:53`). `SESSION_SECURE_COOKIE`/domain tidak ada di `.env.example`. | Perlu keputusan domain/Owner sebelum deploy (lihat `OPS-14`). |
| Permission & role | 29 permission `bi.*`, 62 rute terverifikasi, matriks Owner/Admin/Karyawan/Kurir sesuai `000003`/`000006`. V1 guard menolak `bi.*`. Migrasi `000100` down() berisiko seperti Bagian C. | ✅ teknis; rollback policy menunggu Owner. |
| Storage / tmp XLSX | ZipArchive tersedia; tmp needs write access; cleanup sekarang dijamin `finally`. Tidak ada disk arsip. | ☐ Operator verifikasi izin + kuota tmp. |
| Queue & scheduler | Scaffold `database` queue tidak dipakai; tidak ada job BI. Expiry hanya manual. | ☐ Keputusan scheduler (`OPS-04`). |
| **DB guard vs migrasi produksi** | `BiTestDatabaseGuardProvider.php:15-26,34-54` memblokir `migrate`, `migrate:status`, `db:seed`, dll. di luar `mysql/laundry_phase1_test` tanpa opsi opt-out. | **Konflik operasional baru:** prosedur H-3 di checklist lama tidak bisa dijalankan apa adanya. Butuh keputusan/perubahan yang disetujui (lihat `OPS-15`). |
| Backup & restore | Template ada di backfill doc `:182-193`; belum ada snapshot/checksum/restore drill. | ☐ Pending; wajib sebelum migrasi produksi. |
| Migration execution plan | Inkremental `migrate`, bukan `migrate:fresh`; tapi guard di atas harus diselesaikan dulu. | ☐ Pending. |
| Backend/frontend terpisah | Tidak ada Dockerfile/workflow/deploy script; artefak build frontend terverifikasi, deployment belum. `dashboard/.env.example` hanya `VITE_API_BASE_URL`; `http-v2.ts` menambahkan `/v2`. | ☐ Pending pipeline + env produksi. |
| API compatibility | V1 tetap di `/api/v1` dengan `jumlah_bayar`; V2 memakai `amount_applied`. Global middleware V2 no-op di luar `/api/v2`. Risiko: V1 query tanpa `withTrashed()` setelah model core memakai SoftDeletes — dicakup regresi 11/11. | ✅ terverifikasi di uji; ☐ smoke produksi. |
| Logging / error reporting | Envelope V2 + `LOG_*` ada; tidak ada alert/correlation ID. | ☐ Lihat Bagian F. |
| Health check / smoke test | Hanya `/up` bawaan Laravel (`bootstrap/app.php:21`); tidak ada health endpoint DB/storage/queue. Phase H checklist `:214-230` belum dijalankan. | ☐ Perlu disepakati Operator (lihat `OPS-16`). |
| Rollback deployment | Tidak ada artefak versi sebelumnya atau prosedur tertulis selain rollback DB. | ☐ Pending. |
| Post-deployment verification | Phase H 13 butir masih `Not executed`. | ☐ Pending. |

---

## 5. Implementasi yang dilakukan

### Perubahan 1 — cleanup temporer XLSX pada semua jalur

- **Gap:** `XlsxWriter::write()` menyisakan berkas `bi-xlsx-*` bila `ZipArchive::open()`, pembangkitan XML, `close()`, atau `file_get_contents()` gagal. Risiko: kehabisan inode/kuota `/tmp` dan berkas laporan tertinggal setelah request gagal.
- **File:** `backend/app/Services/V2/Export/XlsxWriter.php`.
- **Alasan:** murni teknis, tidak mengubah format/isi XLSX, tidak menambah penyimpanan permanen, tidak menyentuh bisnis/permission. Sesuai kebutuhan operasional ekspor pada Bagian E.
- **Detail:** konstruktor menerima `?string $temporaryDirectory = null` (default `sys_get_temp_dir()`, sehingga wiring container tidak berubah); `tempnam()` diperiksa gagal; seluruh proses dibungkus `try/finally`; `ZipArchive` ditutup bila masih terbuka; `@unlink($path)` dijamin pada sukses maupun exception; `close()` gagal kini melempar error yang tetap dibersihkan.

### Perubahan 2 — verifikasi rute V2 tepat 62

- **Gap:** tes `PermissionAndCompatibilityTest` hanya mengassert `> 40` dan daftar ekspektasinya berisi 61 rute (tanpa `POST /expenses/{expense}/correct`), sementara dokumentasi dan `route:list` aktual menyebut 62.
- **File:** `backend/tests/Feature/V2/PermissionAndCompatibilityTest.php`.
- **Alasan:** menyelaraskan regression test dengan kontrak yang sudah disetujui; tidak menambah/mengubah rute atau izin.
- **Detail:** `assertSame(62, $v2Routes)` dan menambahkan entri `correct` dengan `permission:bi.expenses.manage`.

### Perubahan 3 — test untuk cleanup XLSX

- **File baru:** `backend/tests/Unit/V2/XlsxWriterCleanupTest.php`.
- **Alasan:** membuktikan perubahan 1 pada jalur sukses dan jalur gagal (objek `JsonSerializable` yang melempar exception saat pembangkitan sheet). Test memakai direktori tmp terisolasi, tidak menyentuh DB.

**Tidak dilakukan:** tidak ada perubahan migration lama, FK, seeder, permission, role, env produksi, scheduler/cron, arsip ekspor, konfigurasi monitoring, PRD, atau keputusan Owner.

---

## 6. File yang diubah

| File | Jenis | Tujuan |
|---|---|---|
| `backend/app/Services/V2/Export/XlsxWriter.php` | Modified (dalam direktori untracked) | `try/finally` cleanup + optional temp dir injection |
| `backend/tests/Unit/V2/XlsxWriterCleanupTest.php` | New | 2 test cleanup XLSX |
| `backend/tests/Feature/V2/PermissionAndCompatibilityTest.php` | Modified (dalam direktori untracked) | assert 62 rute + entri `expenses/{expense}/correct` |
| `docs/bi/BI_FINAL_OPERATIONAL_GAP_CLOSURE_2026-11-29.md` | New | Dokumen ini |
| `docs/bi/BI_V2_PRODUCTION_READINESS_2026-11-29.md` | Modified | Pembaruan status berbasis bukti (Bagian 17), tanpa mengubah UAT/keputusan Owner |

---

## 7. Hasil pengujian dan bukti

| Perintah | Hasil |
|---|---|
| `APP_ENV=testing php artisan tinker --execute=...` (sebelum operasi) | `testing|mysql|laundry_phase1_test` — target diizinkan |
| `APP_ENV=testing php artisan test --env=testing tests/Unit/V2/XlsxWriterCleanupTest.php` | **2 passed, 2 tests, 4 assertions** |
| `APP_ENV=testing php artisan test --env=testing --filter=test_every_v2_route_requires_sanctum_and_a_permission` | **1 passed, 189 assertions** |
| `APP_ENV=testing php artisan test --env=testing` (full suite) | **127 passed / 127 total, 2.164 assertions** |
| `git diff --check` | No whitespace errors |
| `php -l` pada 3 file PHP yang diubah/ditambah | No syntax errors detected |
| `npm run type-check` (di `dashboard/`) | **PASS**, exit 0 (`vue-tsc --build`) |
| `npm run build` (di `dashboard/`) | **PASS**, exit 0, `vite v6.4.3`, 1389 modul, `✓ built in 11.25s`; advisory chunk >500 kB bukan error |

**Penjelasan perubahan baseline:** 125 → 127 test dan 2.159 → 2.164 assertion semata-mata karena 2 test baru (`XlsxWriterCleanupTest`) dengan 5 assertion. Tidak ada test lama yang dihapus/dilemahkan; satu assert lama justru diperketat (`> 40` → `62`). Angka 118/118 (UAT), 125/125 (addendum), dan 82 test (final report lama) tetap menjadi bukti historis dan tidak ditimpa.

---

## 8. Risiko yang masih tersisa

1. Rollback `000002` dapat merusak/menghapus status `kedaluwarsa` dan kolom void bila dijalankan pada data V2; rollback `000004` dapat setengah jadi karena duplikat `no_hp`; rollback `000100` dapat mencabutpermission lintas role.
2. Tidak ada scheduler: attempt kedaluwarsa tetap `menunggu` sampai endpoint manual dipanggil.
3. Temporer XLSX sekarang dibersihkan per-request, tetapi tidak ada sweep periodik untuk berkas lama dari request/proses sebelumnya; kuota `/tmp` belum dipantau.
4. Tidak ada arsip ekspor permanen; bila Owner menganggap PDF sebagai arsip formal, kebijakan retensi belum ada.
5. Tidak ada monitoring/alert terkonfigurasi; kegagalan migration/backfill/expiry hanya terlihat dari log/output manual.
6. `BiTestDatabaseGuardProvider` memblokir perintah migrasi produksi apa adanya — perlu resolver yang disetujui sebelum H-3.
7. Tidak ada CORS config, health check aplikatif, runbook operasional, artefak rollback deployment, atau restore drill.
8. Q-36 Accepted Risk: status legacy masih dapat ditulis langsung di DB di luar aplikasi (disetujui Owner; bukan blocker teknis).
9. V1 hard delete residual pada pengeluaran/user seperti di Bagian A (konsekuensi Opsi B).
10. Beban produksi belum diuji dengan volume nyata (uji memakai data sintetis).

---

## 9. Pertanyaan yang membutuhkan keputusan Owner

> ID baru `OPS-*` sengaja dipakai agar tidak mengulang Q-01–Q-36. Tidak ada jawaban yang diasumsikan.

| ID | Masalah | Kondisi aktual (audit) | Pilihan | Rekomendasi teknis | Dampak | Bisa lanjut tanpa ini? |
|---|---|---|---|---|---|---|
| **OPS-01** | Apakah V1 hard delete pengeluaran/user perlu kompensasi audit? | Opsi B (V1 `forceDelete()`, V2 soft delete) sudah diputuskan dan dipatuhi; `PengeluaranController::destroy()` menghapus baris + history, actor user hilang saat user dihapus. | (a) Pertahankan Opsi B apa adanya; (b) tambahkan kontrol kompensasi (mis. arsip audit sebelum force delete) sebagai **keputusan baru**; (c) ubah V1 ke soft delete (membatalkan Opsi B). | (a) — risiko didokumentasikan. | (b) menambah tabel/field dan perubahan V1; (c) bertentangan dengan keputusan Owner yang sudah final. | **Ya**, seluruh pekerjaan teknis lain. |
| **OPS-02** | Kebijakan rollback migrasi V2. | `000002::down()` gagal/merusak bila ada `kedaluwarsa`; `000004::down()` gagal bila ada duplikat `no_hp`. Migration lama tidak diubah. | (a) Nyatakan *forward-only* + recovery backup; (b) izinkan guard preflight di `down()` migration lama (fail-safe, bukan membuat rollback sukses); (c) izinkan migrasi additive normalisasi status (mengubah makna finansial). | (a). | (b) mengubah file migration lama tetapi aman; (c) memerlukan keputusan bisnis tambahan dan berisiko pada F-04/F-18. | **Ya** untuk audit/test; **tidak** untuk eksekusi produksi. |
| **OPS-03** | Perlakuan rollback `finance.manage`. | `2026_11_24_000100::down()` menghapus permission lintas role via cascade. | (a) Jangan pernah rollback migration ini; (b) izinkan perbaikan `down()` agar hanya mencabut grant owner + `forgetCachedPermissions()`; (c) izinkan migrasi baru restore grant. | (a); bila (b) dipilih, lakukan sebelum produksi dan uji di DB uji. | (b) mengubah migration lama; (c) menambah migrasi dan berpotensi mengubah akses. | **Ya**. |
| **OPS-04** | Scheduler expiry otomatis? | Tidak ada scheduler; endpoint manual tersedia; row-lock sudah mencegah double processing. | (a) Aktifkan scheduler 5 menit dengan actor sistem; (b) 15 menit; (c) tetap manual. | (a), `withoutOverlapping()->onOneServer()`, log jumlah transisi, tambah throttle endpoint manual. | (a)/(b) butuh cron host + persetujuan; (c) attempt bisa tertinggal dan KPI F-08/F-18 menyesatkan. | **Ya**; jangan pasang cron produksi sebelum jawaban. |
| **OPS-05** | Arsip ekspor permanen? | Ekspor di-stream, JSON/XLSX/PDF tidak disimpan; UAT evidence bukan arsip. | (a) Tanpa arsip; (b) arsip lokal internal; (c) arsip eksternal. | (a). Bila (b): disk lokal, `bi.export` + role restriction, retensi yang Owner tentukan, checksum, audit. | (b) butuh storage quota + kebijakan akses; (c) butuh keputusan vendor/privasi terpisah. | **Ya** untuk perbaikan cleanup; **tidak** untuk implementasi arsip. |
| **OPS-06** | Monitoring/alert minimum dan escalation. | Tidak ada layanan monitoring; metrik sudah diusulkan di Bagian F. | (a) Log-only + threshold yang ditetapkan Operator; (b) integrasi layanan eksternal; (c) tidak ada alert. | (a) dengan severity table di Bagian F dan kontak escalation Owner. | (b) butuh vendor/akun/secret; (c) kegagalan produksi terdeteksi lambat. | **Ya** untuk dokumentasi; **tidak** untuk konfigurasi alert. |
| **OPS-07** | Gate backfill 1 — sumber data. | Kandidat hanya tabel V2 ternormalisasi; `proses_laundry`/legacy read-only (Q-36). | (a) Setujui batas sumber tersebut; (b) perluas sumber (bertentangan Q-36, harus dibahas terpisah). | (a). | (b) mengubah keputusan Q-36; dilarang tanpa persetujuan eksplisit. | **Ya** untuk semua pekerjaan non-backfill. |
| **OPS-08** | Gate backfill 2 — rentang tanggal. | Placeholder `{{BACKFILL_FROM}}`, `{{BACKFILL_TO}}`, `{{COHORT_MONTHS}}`, `{{EXCLUDED_PERIODS}}`, timezone belum diisi. | Isi nilai konkret `YYYY-MM-DD`, bulan kohort M+1 lengkap, zona `Asia/Jakarta`. | Tidak menjalankan dry-run/eksekusi sebelum nilai konkret ditandatangani. | Menentukan baris yang disentuh dan basis rekonsiliasi. | **Ya**. |
| **OPS-09** | Gate backfill 3 — kontrak mapping. | Kontrak Bagian 3 backfill doc sudah disusun: kolom/ID existing, tanpa legacy mapping, tanpa formula/KPI baru. | (a) Setujui kontrak apa adanya; (b) minta perubahan (harus dicek terhadap Q-01–Q-36). | (a). | (b) dapat mengubah definisi KPI/laporan; butuh review Owner. | **Ya**. |
| **OPS-10** | Gate backfill 4 — hasil dry-run. | Tidak ada dry-run; `write_operations=0` baru berupa template. | (a) Setujui format laporan dry-run, lalu jalankan di DB uji/DB yang diotorisasi; (b) lewati dry-run. | (a); eksekusi akhir hanya setelah `owner_decision != PENDING`. | (b) risiko perubahan finansial tanpa proyeksi. | **Ya**. |
| **OPS-11** | Gate backfill 5 — rekonsiliasi. | Baseline 95 KPI + RPT-01–RPT-14 belum disimpan; kriteria Bagian 6.4 sudah dirumuskan. | (a) Setujui baseline dan kriteria; (b) ubah kriteria. | (a); ringkasan = drill-down, PDF = XLSX, void tetap di audit. | Menentukan apakah backfill boleh dinyatakan selesai. | **Ya**. |
| **OPS-12** | Gate backfill 6 — backup/recovery. | Snapshot, checksum, restore drill, changelog, titik rollback, retensi masih `Pending`. | (a) Setujui `{{BACKFILL_ID}}`, path backup, DB restore drill, retensi; (b) jalankan tanpa drill. | (a); dilarang `migrate:fresh` produksi sebagai rollback. | (b) risiko tidak dapat memulihkan data saat batch gagal. | **Ya**. |
| **OPS-13** | Gate backfill 7 — eksekusi akhir. | Perintah final, target DB, batch size, actor, jendela eksekusi belum ada. | (a) Berikan otorisasi terpisah dan nilai konkret; (b) tetap tunda. | (a) hanya bila OPS-07–OPS-12 lengkap; tanpa itu (b). | (a) mengizinkan mutasi historis; (b) data lama tetap NOT READY. | **Ya**. |
| **OPS-14** | Domain produksi, CORS, Sanctum, cookie. | Tidak ada `config/cors.php`; Sanctum stateful default localhost; token expiration `null`; `.env.example` tanpa `SESSION_SECURE_COOKIE`. | (a) Same-origin via reverse proxy; (b) CORS eksplisit dengan daftar origin; (c) biarkan default. | (a) paling sedikit perubahan; bila (b), daftar origin dan aturan cookie ditetapkan Operator. | Salah konfigurasi menyebabkan 401 pada dashboard produksi. | **Ya** untuk backend/test; **tidak** untuk deploy dashboard. |
| **OPS-15** | Guard DB uji vs migrasi produksi. | `BiTestDatabaseGuardProvider` tanpa opt-out memblokir `migrate`/`migrate:status` di luar `laundry_phase1_test`. | (a) Ubah guard agar aktif hanya saat `APP_ENV=testing` + beri mekanisme eksplisit untuk produksi; (b) jalankan migrasi dengan mode yang disetujui Operator; (c) tunda migrasi. | (a) dengan review/uji ulang guard, atau (c) bila belum ada backup terverifikasi. | (a) menyentuh kode produksi dan harus diuji; (c) blocker H-3. | **Ya** untuk test/docs; **tidak** untuk produksi. |
| **OPS-16** | Health check & smoke test produksi. | Hanya `/up` Laravel; Phase H 13 butir belum dijalankan. | (a) Smoke test manual dari checklist; (b) tambah endpoint health internal (DB/storage); (c) keduanya. | (a) minimum; (b) bila Operator memerlukan probe otomatis. | (b) menambah route/public surface; butuh keputusan akses. | **Ya**; Phase H tetap tidak dijalankan sebelum deploy diizinkan. |

---

## 10. Daftar pekerjaan yang sudah selesai

1. Audit dokumen wajib: PRD 2.0 (read-only), decision log Q-01–Q-36, requirements v2.0.0, owner decisions Q-31–Q-36, final report, UAT result, remediation addendum, backfill preparation, production readiness, API V2 README.
2. Audit implementasi aktual untuk A–G dan 16 area kesiapan produksi tambahan.
3. Verifikasi env uji (`testing|mysql|laundry_phase1_test`) sebelum pengujian.
4. Perbaikan cleanup temp XLSX + 2 test (sukses/gagal).
5. Penyelarasan assert rute V2 ke 62 + entri `correct`.
6. Full backend suite 127/127, type-check PASS, build PASS, `php -l`/`git diff --check` PASS.
7. Dokumen penutupan gap ini + pembaruan status production readiness.
8. Preservasi PRD, keputusan Owner, UAT sign-off, stash, dan working tree lokal.

---

## 11. Daftar pekerjaan yang masih terblokir

| Pekerjaan | Blocker | Status |
|---|---|---|
| Migrasi produksi | OPS-02, OPS-15, backup/checksum + restore drill, izin terpisah | `BLOCKED` |
| Backfill historis | OPS-07–OPS-13 (tujuh gate) | `BLOCKED` |
| Deployment backend/frontend | Izin produksi terpisah + OPS-14, OPS-15 | `BLOCKED` |
| Scheduler expiry produksi | OPS-04 | `BLOCKED` |
| Arsip/retensi ekspor | OPS-05 | `BLOCKED` |
| Monitoring/alert aktif | OPS-06 | `BLOCKED` |
| Perubahan V1 hard delete kompensasi | OPS-01 | `BLOCKED` |
| Rollback migration 000002/000004/000100 | OPS-02/OPS-03 | `BLOCKED` |
| Phase H verifikasi pasca-deploy | Deployment belum diizinkan | `NOT STARTED` |
| Uji beban volume produksi | Data produksi tidak boleh disentuh | `NOT STARTED` |

---

## 12. Rekomendasi urutan menuju produksi

1. **Owner menjawab OPS-01–OPS-16** yang relevan; catat sebagai keputusan baru terpisah, jangan mengubah Q-01–Q-36.
2. Selesaikan OPS-15 (guard) bila OPS-02 mengizinkan migrasi produksi; uji ulang guard di DB uji.
3. Backup produksi + checksum + restore drill di DB uji terpisah (belum ada produksi yang disentuh pada tahap ini selain backup yang diotorisasi).
4. Migrasi inkremental `migrate` (bukan `migrate:fresh`) setelah izin; verifikasi `migrate:status` dan hitungan objek.
5. Verifikasi seeders bersifat additive; jangan menimpa data Owner.
6. Backfill **hanya** bila tujuh gate OPS-07–OPS-13 lengkap; batch + change log + rekonsiliasi + anomaly report.
7. Deploy backend lalu frontend build terverifikasi; konfigurasi env/CORS/Sanctum sesuai OPS-14; aktifkan scheduler hanya bila OPS-04 disetujui.
8. Jalankan Phase H (13 butir) dan smoke test; aktifkan minimal monitoring sesuai OPS-06.
9. Handover operasional: runbook expire-due, refund approval, koreksi expense, import region, backup/restore, kontak escalation, dan pernyataan Q-36 Accepted Risk.

**Gate tetap berlaku:** satu saja izin migrasi/backfill/deployment belum ada ⇒ proses berhenti.

---

## 13. Pernyataan akhir

- **Perubahan produksi:** TIDAK ADA.
- **Historical backfill:** TIDAK DIJALANKAN; data historis tidak dimutasi.
- **Deployment:** TIDAK ADA.
- **Migrasi/seed di luar `laundry_phase1_test`:** TIDAK ADA.
- **PRD 2.0 dan keputusan Q-01–Q-36:** TIDAK DIUBAH.
- **UAT sign-off 29 November 2026:** TIDAK DIUBAH.
- **Git commit/push/merge/rebase/reset/checkout/stash/clean:** TIDAK ADA; dua stash existing tetap utuh; seluruh perubahan BI tetap uncommitted.
- **Status akhir:** BI V2 **siap secara teknis dan operasional untuk memasuki gerbang persetujuan produksi**; bukan berarti produksi sudah diubah atau sistem sudah dinyatakan beroperasi.
