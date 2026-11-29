# Lembar Keputusan Owner Operasional BI V2 — 29 November 2026

| Informasi | Nilai |
|---|---|
| Dokumen | `BI_OWNER_OPERATIONAL_DECISION_SHEET_2026-11-29.md` |
| Versi | v1.1.0 |
| Sumber | `docs/bi/BI_FINAL_OPERATIONAL_GAP_CLOSURE_2026-11-29.md` Bagian 3.A–G, 4, 8, 9; dokumen audit pendukung yang dirujuk di dalamnya |
| Branch / HEAD | `develop`, `6802ace` (tidak berubah) |
| Pembaruan | 29 November 2026: OPS-08, OPS-12, OPS-14 dicatat sebagai keputusan Owner (bukan otorisasi implementasi) |
| Status | **SEBAGIAN KEPUTUSAN OWNER DICATAT — GERBANG OPERASIONAL TETAP TERKUNCI; TIDAK ADA IMPLEMENTASI** |

> **Ketentuan penggunaan lembar ini**
>
> 1. ID `OPS-01`–`OPS-16` adalah pertanyaan **baru**. Q-01–Q-36 yang sudah disetujui **tidak ditanyakan ulang** dan tidak diubah.
> 2. Kecuali OPS-08, OPS-12, dan OPS-14 yang keputusan Ownernya dicatat pada pembaruan v1.1.0, seluruh butir lain masih berupa **bahan pembahasan**; rekomendasi teknis tetap **usulan**, bukan persetujuan Owner. Pencatatan keputusan OPS-08/12/14 **bukan** otorisasi migrasi, backfill, deployment, scheduler, monitoring, atau perubahan konfigurasi. Setiap pilihan yang bertentangan dengan Q-01–Q-36 harus dicatat sebagai keputusan baru dan tidak boleh dianggap otomatis mengubah keputusan lama.
> 3. Lembar ini **hanya dokumen**. Tidak ada kode, migration, database, PRD, konfigurasi produksi, atau deployment yang diubah; tidak ada perintah git mutasi yang dijalankan.
> 4. Keadaan awal tetap terjaga: 28 modified, 1 deleted, 40 untracked, 0 staged; dua stash existing (`stash@{0}`, `stash@{1}`) utuh.

---

## Ringkasan keputusan yang harus diselesaikan sebelum setiap gerbang

| Gerbang | Keputusan yang **wajib** selesai | Dapat ditunda / catatan |
|---|---|---|
| **Production migration** | `OPS-02` (kebijakan rollback V2), `OPS-03` (rollback `finance.manage`), `OPS-15` (guard DB uji vs migrasi produksi). `OPS-12`: kebijakan backup sudah diputuskan Owner, tetapi path/mekanisme aktual wajib diinventarisasi dan diverifikasi. Selain itu wajib backup terenkripsi + checksum SHA-256 + manifest + restore drill terverifikasi serta izin migrasi produksi terpisah. | `OPS-01`, `OPS-04`, `OPS-05`, `OPS-06`, `OPS-16` dapat ditunda. `OPS-14` sudah diputuskan same-origin, tetapi domain kanonik belum ditetapkan; baru wajib saat dashboard di-deploy. |
| **Historical backfill** | `OPS-07`–`OPS-13` (ketujuh gate), plus keputusan migrasi `OPS-02`/`OPS-03`/`OPS-15` dan backup/recovery `OPS-12`. `OPS-08` sudah diputuskan Owner untuk sumber/kohort/timezone, tetapi tanggal aktivasi resmi dan cut-off **belum boleh diisi perkiraan**; `OPS-10` dry-run dan `OPS-13` eksekusi tetap ditunda. | `OPS-01`, `OPS-04`, `OPS-05`, `OPS-06`, `OPS-16` tidak menghalangi persiapan backfill, tetapi tetap diperlukan sebelum operasi produksi dinyatakan stabil. |
| **Backend deployment** | `OPS-14` sudah diputuskan same-origin via reverse proxy dengan prefix `/api`, tetapi inventarisasi domain/DNS/hosting/reverse proxy dan domain kanonik belum selesai; `OPS-15` lewat kesiapan migrasi; izin deployment produksi terpisah. | `OPS-01`, `OPS-04`, `OPS-05`, `OPS-06`, `OPS-16` dapat ditunda sampai setelah deploy, selama env produksi sudah disiapkan operator. |
| **Frontend deployment** | `OPS-14` wajib (satu origin, prefix `/api`, konfirmasi domain kanonik, cookie/Sanctum stateful, `VITE_API_BASE_URL`). `OPS-16` wajib untuk smoke test pasca-deploy. | `OPS-01`, `OPS-04`, `OPS-05` dapat ditunda. `OPS-06` dapat menyusul sebelum penerimaan operasional. |
| **Aktivasi scheduler payment expiry** | `OPS-04` wajib (interval, actor, overlapping, throttle endpoint manual). `OPS-06` wajib untuk alert kegagalan scheduler. | `OPS-05` tidak relevan. `OPS-16` dapat menyusul bila probe tidak dipakai. |
| **Aktivasi monitoring/alert** | `OPS-06` wajib (channel, threshold, escalation). `OPS-04` wajib bila kegagalan expiry ikut di-alert. | `OPS-01`, `OPS-05` opsional. `OPS-16` menentukan apakah health probe dibutuhkan. |

**Status pencatatan OPS per 29 November 2026:**
- **Keputusan Owner dicatat:** OPS-08 (cakupan sumber, kohort, timezone; tanggal aktivasi/cut-off masih terbuka), OPS-12 (kebijakan backup/recovery; path dan mekanisme aktual masih terbuka), OPS-14 (arsitektur same-origin; domain kanonik masih terbuka). Semuanya mengikat sebagai arah kebijakan, **bukan** izin eksekusi.
- **Masih bahan pembahasan / menunggu konfirmasi final Owner:** OPS-01–OPS-07, OPS-09–OPS-11, OPS-13, OPS-15, OPS-16.

**Aturan gate tetap:** satu saja keputusan/izin pada baris atas belum lengkap ⇒ proses berhenti. UAT sign-off 29 November 2026 **tidak** otomatis memberikan izin migrasi, backfill, deployment, scheduler, atau monitoring.

---

# A. Kebijakan integritas data dan rollback (OPS-01–OPS-03)

## OPS-01 — Kompensasi audit untuk V1 hard delete pengeluaran/user

**Kondisi aktual (dari audit):**
- Owner sebelumnya telah memilih **Opsi B**: V1 tetap `forceDelete()`, V2 tetap soft delete/void (`BI_OWNER_REVIEW.md:424`). Keputusan ini sudah dipatuhi.
- Bukti kode: `backend/app/Http/Controllers/Api/V1/PengeluaranController.php:89-92` menghapus baris pengeluaran secara fisik; tabel `expense_status_histories` ikut terhapus via cascade (`2026_11_29_000001...:190`). `UserController.php:124-129` menghapus user; relasi finansial V1 menjadi null dan nama aktor pada void register tidak lagi dapat di-resolve (`VoidRegisterService.php:79,85`).
- `bi_audit_trails` tidak memiliki FK ke entity (`000001:194-209`), sehingga baris audit tetap ada sebagai ID yatim, tetapi tidak ada undelete aplikasi untuk `forceDelete()`.
- Ini adalah konsekuensi dari Opsi B yang disetujui, **bukan** defect V2 dan bukan pelanggaran Q-21/Q-28.

**Pilihan yang tersedia:**
- **(a)** Pertahankan Opsi B apa adanya dan terima risiko residual.
- **(b)** Tambahkan kontrol kompensasi sebagai **keputusan baru** (mis. arsip ringkasan audit sebelum `forceDelete()`).
- **(c)** Ubah V1 ke soft delete (membatalkan Opsi B).

**Rekomendasi teknis:** **(a)**. Risiko didokumentasikan dalam dokumen penutupan dan disampaikan ke operator pada handover.

**Konsekuensi tiap pilihan:**
- **(a)** Tidak ada perubahan kode; histori finansial V1 yang dihapus hanya dapat dipulihkan dari backup. Risiko diterima secara sadar.
- **(b)** Perlu tabel/field arsip baru, perubahan controller V1, migrasi tambahan, dan pengujian regresi V1. Tidak boleh dianggap sebagai penyempurnaan otomatis Opsi B tanpa keputusan eksplisit.
- **(c)** Bertentangan dengan keputusan Owner yang sudah final; mengubah semantik V1 dan berisiko pada endpoint hapus lama serta UAT-22.

**Dependensi:** Tidak ada dependensi teknis dengan migrasi V2; berdiri sendiri. Bila (b)/(c) dipilih, perlu review dampak V1 sebelum implementasi.

**Wajib sebelum apa?** Dapat **ditunda**; tidak wajib sebelum migrasi, backfill, deployment, scheduler, atau monitoring. Dapat ditutup di handover operasional sebagai risiko yang diterima.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ (c) ☐ Lainnya: ______________________
- Jika (b), bentuk kompensasi yang disetujui: ____________________________________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

## OPS-02 — Kebijakan rollback migrasi V2 (`000002`, `000004`)

**Kondisi aktual (dari audit):**
- `backend/database/migrations/2026_11_29_000002_add_bi_v2_fields_to_core_tables.php:121` `down()` memanggil `setStatusPembayaran(V1)` di `:124` sebelum menghapus kolom. Jika ada baris `status_pembayaran='kedaluwarsa'` (status V2 normal, ditulis `PaymentAttemptService.php:36,599`), MySQL strict mode menghasilkan error 1265 `Data truncated`; non-strict menyimpan nilai enum invalid. `:144-176` juga menghapus `expires_at`, `void_*`, `parent_attempt_id`, `deleted_at`, sehingga data tidak kembali hanya dengan menjalankan `up()` ulang.
- `2026_11_29_000004_allow_ambiguous_customer_phone.php:32-48` `down()` menghapus index biasa lalu membuat unique index `no_hp`. Jika ada duplikat `no_hp` (kasus Q-26), `CREATE UNIQUE INDEX` gagal 1062 dan DDL MySQL yang tidak transaksional meninggalkan rollback setengah jadi.
- `up()` kedua migration bersifat additive dan aman (`:182-267` pada `000002`; `:13-30` pada `000004`). Migration lama saat ini **tidak diubah**.

**Pilihan yang tersedia:**
- **(a)** Nyatakan seluruh migration V2 sebagai *forward-only*; pemulihan hanya dari backup logical + restore drill.
- **(b)** Izinkan guard preflight pada `down()` migration lama: hitung `kedaluwarsa`/duplikat `no_hp`, lempar error sebelum ALTER. Ini **fail-safe**, bukan membuat rollback terlihat berhasil.
- **(c)** Izinkan migration additive yang menormalkan `kedaluwarsa` ke status V1 sebelum rollback. Ini mengubah makna finansial.

**Rekomendasi teknis:** **(a)**. Jika Owner menginginkan (b), lakukan sebelum produksi dan uji di `laundry_phase1_test`; jangan sekadar membuat `down()` "lolos".

**Konsekuensi tiap pilihan:**
- **(a)** Tidak ada perubahan kode; prosedur recovery bergantung sepenuhnya pada backup + checksum + restore drill yang wajib dibuat sebelum migrasi produksi.
- **(b)** Mengubah file migration lama (walaupun hanya guard), perlu review dan uji ulang; mencegah korupsi silent tetapi tidak memulihkan data yang sudah terhapus.
- **(c)** Membutuhkan keputusan bisnis tambahan; berisiko pada F-04, F-18, dan interpretasi `paid_at`/expired funds. Tidak dianjurkan tanpa keputusan Owner yang eksplisit dan terpisah.

**Dependensi:** Terkait langsung dengan `OPS-15` (guard DB) dan rencana backup/recovery pada `BI_V2_BACKFILL_PREPARATION_2026-11-29.md:182-193`. Juga memengaruhi `OPS-03` (kebijakan rollback permission).

**Wajib sebelum apa?** **Wajib sebelum production migration.** Untuk audit/test dapat ditunda. Backfill, backend deployment, dan frontend deployment mengikuti gate migrasi ini.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ (c) ☐ Lainnya: ______________________
- Jika (b), daftar migration yang diizinkan diubah: ______________________________
- Jika (c), status V1 pengganti `kedaluwarsa` dan alasan bisnis: __________________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

## OPS-03 — Perlakuan rollback `finance.manage`

**Kondisi aktual (dari audit):**
- `backend/database/migrations/2026_11_24_000100_add_finance_manage_permission.php:11-26` membuat `finance.manage` dan memberikannya ke `owner` secara additive.
- `down():28-38` memakai `Role::findByName()`/`Permission::findByName()` yang melempar exception bila tidak ada; lalu `DB::table('permissions')->where('name','finance.manage')->delete()` tanpa filter `guard_name` dan tanpa pengecekan referensi.
- Spatie pivot FK cascade (`2026_11_12_093309_create_permission_tables.php:104-112`) berpenghapusan permission juga mencabut grant Admin, role kustom, dan override langsung user. `user_permission_overrides` menyimpan nama tanpa FK (`2026_11_28_140000...:25-35`), sehingga dapat menjadi baris usang. Tidak ada `forgetCachedPermissions()` di `down()`.
- `finance.manage` dipakai V1 (`routes/api.php:156-163`) dan V2 (`ExpenseService.php:317,625`). Seeder additive memberikannya ke Owner+Admin (`RolePermissionSeeder.php:54,110,140`); `000006:17-35` menyamakan Admin. Sebaliknya `000003::down()` sudah reference-aware (`:117-212`) dan `000006::down()` hanya mencabut grant Admin (`:38-75`).

**Pilihan yang tersedia:**
- **(a)** Jangan pernah rollback migration `000100`; perlakukan sebagai forward-only.
- **(b)** Izinkan perbaikan `down()` agar hanya mencabut grant Owner lalu memanggil `forgetCachedPermissions()`, tanpa menghapus permission.
- **(c)** Izinkan migration baru untuk memulihkan grant setelah rollback terjadi.

**Rekomendasi teknis:** **(a)**. Jika Owner memilih (b), lakukan sebelum produksi dan uji di DB uji dengan matriks Owner/Admin/Karyawan/Kurir.

**Konsekuensi tiap pilihan:**
- **(a)** Tidak ada perubahan kode; bila rollback tidak sengaja terjadi, pemulihan dilakukan dengan `migrate` ulang + `RolePermissionSeeder` + clear cache, lalu grant kustom dipulihkan dari backup/audit.
- **(b)** Mengubah migration lama; mengurangi risiko cascade, tetapi tetap perlu uji regresi permission V1/V2.
- **(c)** Menambah migrasi dan berpotensi mengubah akses role bila daftar grant tidak diverifikasi; tidak boleh dipakai untuk "menutup" kegagalan rollback tanpa audit.

**Dependensi:** Berkaitan dengan `OPS-02` (kebijakan rollback) dan `OPS-15` (eksekusi migrasi produksi). Matriks permission sudah terverifikasi 75/75 pada UAT-19; perubahan apa pun harus mengulang uji tersebut.

**Wajib sebelum apa?** **Wajib sebelum production migration/otorisasi rollback.** Dapat ditunda untuk pekerjaan audit/test.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ (c) ☐ Lainnya: ______________________
- Jika (b)/(c), siapa yang boleh memulihkan grant kustom dan dari sumber apa: ________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

# B. Operasional sistem BI (OPS-04–OPS-06)

## OPS-04 — Aktivasi dan interval scheduler payment expiry

**Kondisi aktual (dari audit):**
- Tidak ada `Schedule::`, `app/Console`, `ShouldQueue`, `dispatch()`, atau cron di source. `backend/routes/console.php:1-8` hanya berisi `inspire`; `bootstrap/app.php:16-22` tidak memakai `withSchedule()`.
- Satu-satunya pemicu expiry massal: `POST /api/v2/payments/expire-due` (`routes/api/v2/payments.php:15-16` → `PaymentAttemptController.php:109-118` → `PaymentAttemptService.php:473-500`). Endpoint memakai `auth:sanctum` + `permission:bi.payments.create`, **tanpa `throttle:`**; wrapper frontend ada di `dashboard/src/services/bi-v2.ts:598` tetapi tidak dipanggil UI.
- Perlindungan ganda sudah ada: kandidat diambil di luar transaksi (`:477-482`), transaksi `DB::transaction(..., 3)` + `lockForUpdate()` (`:748-751`), cek ulang status/`expires_at` (`:490-492`), dan `markExpired()` memiliki guard sendiri (`:587-630`). Dua sweep konkuren tidak menghasilkan transisi ganda, tetapi tidak ada request-level idempotency key/named lock dan aktor audit adalah user, bukan sistem.
- Tanpa scheduler, attempt `menunggu` dengan `expires_at` terlewat tidak berubah otomatis sampai endpoint manual dipanggil.

**Pilihan yang tersedia:**
- **(a)** Aktifkan scheduler Laravel tiap **5 menit** dengan actor sistem.
- **(b)** Aktifkan tiap **15 menit**.
- **(c)** Tetap manual melalui `expire-due` oleh pemegang izin.

**Rekomendasi teknis:** **(a)**. Gunakan `Schedule::command(...)->everyFiveMinutes()->withoutOverlapping()->onOneServer()`, catat log jumlah kandidat/transisi/durasi, tambahkan `throttle` pada endpoint manual, dan tentukan actor sistem yang tercatat di audit. Interval 5 menit membatasi stale attempt dan menjaga F-08/F-18 tetap bermakna.

**Konsekuensi tiap pilihan:**
- **(a)** Butuh entri cron host dan persetujuan; beban database ringan (index `status_pembayaran,expires_at` sudah ada di `000002:72`), tetapi harus dipantau kegagalannya.
- **(b)** Lebih ringan, namun attempt dapat tertinggal hingga 15 menit; masih dapat diterima secara operasional bila Owner menetapkan demikian.
- **(c)** Tidak ada perubahan kode, tetapi riwayat ketepatan expiry bergantung pada disiplin operator; KPI F-08/F-18 dapat menyesatkan.

**Dependensi:** `OPS-06` untuk alert kegagalan scheduler. Tidak bergantung pada backfill. Tidak boleh diaktifkan sebelum ada izin produksi terpisah.

**Wajib sebelum apa?** **Wajib sebelum aktivasi scheduler.** Dapat ditunda untuk migrasi, backfill, backend deployment, dan frontend deployment; namun sebaiknya diputuskan sebelum operasi produksi dinyatakan stabil.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) 5 menit ☐ (b) 15 menit ☐ (c) manual ☐ Lainnya: __________
- Jika otomatis: actor sistem yang digunakan: ____________________________________
- Jika manual: siapa pemegang izin & jadwal eksekusi: ____________________________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

## OPS-05 — Arsip ekspor permanen dan retensi

**Kondisi aktual (dari audit):**
- `ExportController.php:19-41` membangun binary sepenuhnya in-memory dan mengirimkannya sebagai `Content-Disposition: attachment` dengan header `X-Report-ID`/`X-Export-Format`.
- `ExportRequest.php:20-25` hanya menerima `pdf|xlsx`; JSON adalah response API biasa (`ReportController.php:45-63`). Berkas `.json/.pdf/.xlsx` di `backend/storage/app/bi-v2-uat-evidence/` adalah artefak UAT opt-in (`UAT_WRITE_EXPORT_EVIDENCE=1`), bukan arsip produksi.
- XLSX memakai `tempnam(sys_get_temp_dir(), 'bi-xlsx-')`. Perbaikan terakhir menjamin `@unlink($path)` pada semua jalur (`try/finally`), tetapi tidak ada sweep periodik untuk berkas lama dari proses sebelumnya.
- Tidak ada `Storage::put`, disk arsip, atau kebijakan retensi di source (`config/filesystems.php:31-63` hanya `local/public/s3`). Tidak ada logging ekspor di controller/service. Persyaratan host: PHP `ZipArchive` (terverifikasi tersedia di uji), izin tulis `/tmp`, kuota `/tmp`.

**Pilihan yang tersedia:**
- **(a)** Tanpa arsip permanen (status quo: file hanya transient).
- **(b)** Arsip lokal internal dengan kebijakan akses dan retensi.
- **(c)** Arsip ke layanan eksternal.

**Rekomendasi teknis:** **(a)**. Bila Owner memilih (b): gunakan disk lokal internal, namespace `exports/{year}/{month}/`, batasi `bi.export` + role, checksum, `bi_audit_trails`, dan retensi yang Owner tetapkan. (c) memerlukan keputusan vendor/privasi terpisah dan tidak boleh tersirat dari (b).

**Konsekuensi tiap pilihan:**
- **(a)** Tidak ada biaya storage; Owner harus menyimpan salinan sendiri bila memerlukan bukti formal. Sesuai PRD Q-25 yang mewajibkan format, bukan penyimpanan.
- **(b)** Perlu kapasitas storage, izin direktori, kebijakan siapa yang boleh mengunduh/menghapus, dan jadwal cleanup sesuai retensi.
- **(c)** Menambah ketergantungan vendor, pengelolaan kredensial/secret, dan risiko privasi data keuangan; dilarang tanpa persetujuan terpisah.

**Dependensi:** Tidak bergantung pada migrasi/backfill. Jika (b)/(c) dipilih, perlu tambahan keputusan retensi dan akses sebelum implementasi.

**Wajib sebelum apa?** Dapat **ditunda** untuk deployment dan backfill. **Wajib** hanya sebelum implementasi arsip/retensi. Pembersihan temp sudah selesai tanpa keputusan ini.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ (c) ☐ Lainnya: ______________________
- Jika (b): lokasi disk, retensi (hari/bulan/tahun), dan role yang boleh akses: __________
- Jika (c): vendor dan kajian privasi/secret: ___________________________________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

## OPS-06 — Monitoring, alert, dan escalation

**Kondisi aktual (dari audit):**
- Envelope error V2 seragam di `bootstrap/app.php:34-94`; audit trail ditulis ke `bi_audit_trails` (`BiAuditService.php:18-37`).
- Konfigurasi logging hanya `stack/single/daily/slack/papertrail` bawaan (`config/logging.php:21,55-103`) dengan `LOG_*` di `.env.example:18-21`. Tidak ada Sentry/Pulse/Telescope/APM, tidak ada `Log::` pada controller/service V2, tidak ada correlation ID, dan tidak ada alert/threshold.
- Spesifikasi minimum sudah disusun pada `BI_FINAL_OPERATIONAL_GAP_CLOSURE_2026-11-29.md` Bagian 4.F: 5xx V2, 401/403 berulang, kegagalan ekspor, kegagalan scheduler expiry, kegagalan migration, kegagalan backfill, ketidaksesuaian rekonsiliasi, anomali pembayaran/refund, dan kegagalan audit write — masing-masing dengan sumber log, metrik, severity, dan tindakan.
- Tidak ada layanan monitoring eksternal yang diasumsikan tersedia.

**Pilihan yang tersedia:**
- **(a)** Log-only dengan threshold/escalation yang ditetapkan Operator.
- **(b)** Integrasi layanan monitoring eksternal.
- **(c)** Tanpa alert (hanya log mentah).

**Rekomendasi teknis:** **(a)** dengan tabel severity pada Bagian 4.F, `APP_DEBUG=false`, rotasi `daily`, dan kontak escalation Owner. Bila (b) dipilih, sebutkan channel dan siapa pemilik akun/secret; jangan menuliskan secret di repository.

**Konsekuensi tiap pilihan:**
- **(a)** Tidak ada dependency vendor; deteksi bergantung pada reviewer log dan threshold yang disepakati. Cocok untuk tahap awal produksi.
- **(b)** Notifikasi lebih cepat, tetapi memerlukan akun, kredensial, jaringan keluar, dan kebijakan data.
- **(c)** Kegagalan produksi (5xx, expiry, migration, backfill) terdeteksi lambat atau tidak sama sekali.

**Dependensi:** `OPS-04` bila alert kegagalan expiry diinginkan; `OPS-16` bila health probe menjadi sumber metrik. Tidak bergantung pada backfill.

**Wajib sebelum apa?** **Wajib sebelum aktivasi monitoring/alert.** Dapat ditunda untuk migrasi, backfill, dan deployment (log bawaan tetap ada), tetapi sebaiknya diputuskan sebelum penerimaan operasional produksi.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ (c) ☐ Lainnya: ______________________
- Jika (a): threshold 5xx / export / expiry dan kontak escalation: __________________
- Jika (b): layanan, channel, pemilik akun (tanpa menuliskan secret): ______________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

# C. Historical backfill (OPS-07–OPS-13)

> Catatan umum: ketujuh butir ini adalah **gate kumulatif** pada `BI_V2_BACKFILL_PREPARATION_2026-11-29.md:199-213`. Satu butir kosong ⇒ tidak ada dry-run dan tidak ada eksekusi. Tidak ada backfill yang dijalankan sampai lembar ini dijawab lengkap.

## OPS-07 — Gate 1: sumber data backfill

**Kondisi aktual (dari audit):**
- Dokumen persiapan `:20-26` menetapkan calon satu-satunya sumber: tabel transaksional V2 ternormalisasi yang sudah ada (`pesanan`, `detail_pesanan`, `pembayaran` dengan kolom V2, `refunds`, `pengeluaran`, `antar_jemput`, `customers`, `regions`, `discount_allocations`, `payment_attempt_events`, `expense_status_histories`, `bi_audit_trails`, `payment_reconciliations`, `customer_mapping_reviews`, `expense_categories`, `region_imports`, `refund_events`).
- `proses_laundry` dan status legacy bersifat **READ-ONLY**; dilarang ditulis/dipetakan otomatis (Q-36, `:21-22`). Tidak ada mapping status lama → baru. Runtime tidak bergantung pada API Kemendagri-BIG; master lokal (Q-27).
- Tidak ada Artisan command, skrip SQL/shell, atau job backfill di repository.

**Pilihan yang tersedia:**
- **(a)** Setujui batas sumber seperti pada dokumen persiapan.
- **(b)** Perluas sumber ke data legacy/`proses_laundry` — ini bertentangan dengan Q-36 dan harus dibahas sebagai keputusan baru.

**Rekomendasi teknis:** **(a)**.

**Konsekuensi tiap pilihan:**
- **(a)** Backfill hanya mengisi kolom V2 yang kosong/null dari bukti pendukung; Q-36 tetap utuh.
- **(b)** Membuka auto-mapping status lama, mengubah riwayat `riwayat_status_pesanan`, dan membatalkan Accepted Risk Q-36; memerlukan persetujuan eksplisit terpisah dan revisi kontrak.

**Dependensi:** OPS-08–OPS-13. Merupakan prasyarat OPS-09 (mapping) dan OPS-10 (dry-run).

**Wajib sebelum apa?** **Wajib sebelum historical backfill.** Dapat ditunda untuk semua pekerjaan non-backfill, termasuk migrasi/deploy.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ Lainnya: ______________________
- Jika (b), sebutkan sumber tambahan dan justifikasi terhadap Q-36: __________________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

## OPS-08 — Gate 2: rentang tanggal backfill

**Kondisi aktual (dari audit):**
- `BI_V2_BACKFILL_PREPARATION_2026-11-29.md:65-77` masih berisi placeholder `{{BACKFILL_FROM}}`, `{{BACKFILL_TO}}`, `{{COHORT_MONTHS}}`, `{{EXCLUDED_PERIODS}}`, `{{TIMEZONE_DECLARATION}}`. Zona bisnis tetap `Asia/Jakarta`, batas inklusif, timestamp API `Z`.
- Aturan `:77`: dilarang menjalankan dry-run "window bebas" atau eksekusi dengan `from`/`to` kosong; proses berhenti bila placeholder belum diisi.

**Pilihan yang tersedia:**
- Isi nilai konkret: `YYYY-MM-DD` untuk from/to, daftar bulan `YYYY-MM` untuk kohort dengan M+1 lengkap agar status `final`, daftar tanggal/RPT yang dikecualikan, dan deklarasi timezone.
- Atau tetap tunda (tidak ada backfill).

**Rekomendasi teknis:** Isi kelima placeholder secara tertulis sebelum dry-run apa pun. Jangan memakai rentang default atau tahun berjalan tanpa persetujuan.

**Konsekuensi tiap pilihan:**
- Nilai konkret menentukan baris yang dipindai, baseline rekonsiliasi, dan status `Belum final` pada kohort (Q-32).
- Penundaan menjaga data lama `NOT READY` tanpa risiko mutasi.

**Dependensi:** OPS-09, OPS-10, OPS-11. Tanpa rentang, dry-run dan rekonsiliasi tidak valid.

**Wajib sebelum apa?** **Wajib sebelum historical backfill** (khususnya dry-run). Dapat ditunda untuk pekerjaan lain. Keputusan Owner sudah dicatat, tetapi gate ini belum lengkap sampai tanggal aktivasi resmi dan cut-off diberikan secara konkret.

**Keputusan Owner (dicatat 29 November 2026):**
1. Sumber hanya tabel transaksi V2 yang sudah dinormalisasi.
2. Awal rentang adalah tanggal aktivasi resmi BI V2 di produksi.
3. Akhir rentang adalah tanggal cut-off yang ditentukan sebelum pelaksanaan.
4. `COHORT_MONTHS = 12`.
5. `EXCLUDED_PERIODS` mencakup periode sebelum aktivasi resmi V2 dan periode dengan sumber data yang tidak memenuhi persyaratan kelengkapan.
6. `TIMEZONE = Asia/Jakarta`.
7. Backfill dan dry-run tetap ditunda. Tanggal aktivasi dan cut-off **belum boleh diisi dengan perkiraan**.
8. `proses_laundry` dan status legacy tetap **read-only** sesuai Q-36.

**Masih terbuka (menunggu nilai konkret Owner, bukan perkiraan):**
- `BACKFILL_FROM` (tanggal aktivasi resmi V2): __________________
- `BACKFILL_TO` (tanggal cut-off): __________________
- Daftar konkret periode yang dikecualikan karena kelengkapan data: __________________
- Tanggal / tanda tangan konfirmasi nilai konkret: __________________

---

## OPS-09 — Gate 3: kontrak mapping backfill

**Kondisi aktual (dari audit):**
- Kontrak `:52-61` sudah disusun: hanya kolom/ID existing; tanpa legacy mapping; tanpa perubahan formula (`KpiDefinitions.php`); tanpa KPI baru (95 tetap); `parent_attempt_id` hanya dari endpoint retry (Q-09.5/#5/#19); `customer_id` tidak digabung otomatis (Q-26); setiap perubahan wajib `bi_audit_trails` (ID, lama, baru, alasan, pelaku, waktu, bukti); dry-run console-based tanpa penulisan.
- Tidak ada pemetaan status lama, tidak ada reconstruct `riwayat_status_pesanan` dari `proses_laundry`.

**Pilihan yang tersedia:**
- **(a)** Setujui kontrak apa adanya.
- **(b)** Minta perubahan kontrak — wajib dicek terhadap Q-01–Q-36 dan spesifikasi v2.0.0 sebelum diterima.

**Rekomendasi teknis:** **(a)**.

**Konsekuensi tiap pilihan:**
- **(a)** Backfill tidak mengubah definisi KPI/laporan; risiko terbatas pada kualitas data lama.
- **(b)** Dapat mengubah rumus, unit, atau status KPI bila tidak hati-hati; memerlukan review Owner tambahan dan kemungkinan revisi `BI_KPI_METADATA_AUDIT.md`.

**Dependensi:** OPS-07 (sumber), OPS-08 (rentang), OPS-10 (dry-run), OPS-11 (rekonsiliasi).

**Wajib sebelum apa?** **Wajib sebelum historical backfill.** Dapat ditunda untuk pekerjaan non-backfill.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ Lainnya: ______________________
- Jika (b), butir kontrak yang diubah dan alasan: _______________________________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

## OPS-10 — Gate 4: hasil dry-run

**Kondisi aktual (dari audit):**
- Template dry-run `:81-124` belum dijalankan. Field `dry_run_id`, `window`, `rows_scanned`, `rows_proposed_change`, `rows_flagged_anomaly`, `sum_amount_applied_before/_projected`, `kpi_ids_compared`, `reports_compared`, `write_operations=0`, `owner_decision=PENDING` masih placeholder.
- Urutan kering: inventory → detect → propose → reconcile_before → reconcile_projected → emit laporan + anomaly → STOP menunggu Owner. Tidak ada eksekusi nyata.

**Pilihan yang tersedia:**
- **(a)** Setujui format laporan dry-run, lalu jalankan dry-run pada DB uji atau DB yang diotorisasi dengan `MODE=DRY_RUN`, `write_operations=0`.
- **(b)** Lewati dry-run.

**Rekomendasi teknis:** **(a)**. Eksekusi akhir hanya boleh dilakukan bila `owner_decision != PENDING` dan angka dry-run sudah dilampirkan pada lembar ini.

**Konsekuensi tiap pilihan:**
- **(a)** Memberikan proyeksi perubahan dan daftar anomali tanpa mutasi data; menambah waktu persiapan.
- **(b)** Risiko perubahan finansial tanpa proyeksi; melanggar aturan `:77` dan `:213`. Tidak disarankan.

**Dependensi:** OPS-07, OPS-08, OPS-09; sebelum OPS-11 dan OPS-13.

**Wajib sebelum apa?** **Wajib sebelum historical backfill.** Dapat ditunda untuk pekerjaan non-backfill.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ Lainnya: ______________________
- `DRY_RUN_ID` yang disetujui / target DB dry-run: _______________________________
- Jika (a), tanggal eksekusi dry-run dan siapa yang menjalankan: __________________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

## OPS-11 — Gate 5: rekonsiliasi sebelum/sesudah

**Kondisi aktual (dari audit):**
- Baseline `:156` belum disimpan: total per tabel, `SUM(amount_applied)` per `id_pesanan`, F-04/F-05/F-11/F-12/F-13/F-14, ringkasan RPT-01–RPT-14, QD-01–QD-20, register void.
- Kriteria sesudah `:158-167` sudah dirumuskan: tunai `amount_received = amount_applied + change_amount`; non-tunai `change_amount=0`; hanya attempt berhasil & non-void; refund pada `paid_at` dengan bukti `expired_funds`; expense hanya `berlaku`; void dikecualikan KPI tetapi tetap di audit; ringkasan = drill-down; PDF = XLSX; label RPT-11 dan unit RPT-13 tetap sesuai kontrak.
- Aturan `:168`: bila rekonsiliasi gagal, laporan tidak boleh ditandai final dan eksekusi dihentikan.

**Pilihan yang tersedia:**
- **(a)** Setujui baseline dan kriteria tersebut.
- **(b)** Ubah kriteria (harus dirinci dan dicek terhadap Q-01–Q-36).

**Rekomendasi teknis:** **(a)**. Simpan baseline sebelum dry-run eksekusi dan ulangi setelah setiap batch.

**Konsekuensi tiap pilihan:**
- **(a)** Menyediakan patokan objektif untuk menyatakan backfill berhasil atau gagal.
- **(b)** Dapat menyesuaikan kebutuhan Owner, tetapi berisiko melemahkan deteksi double count/refund/void bila tidak melalui review.

**Dependensi:** OPS-08, OPS-09, OPS-10; sebelum OPS-13.

**Wajib sebelum apa?** **Wajib sebelum historical backfill.** Dapat ditunda untuk pekerjaan non-backfill.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ Lainnya: ______________________
- Jika (b), kriteria tambahan/perubahan: ________________________________________
- Siapa yang menandatangani hasil rekonsiliasi akhir: ____________________________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

## OPS-12 — Gate 6: backup dan recovery

**Kondisi aktual (dari audit):**
- Semua langkah `:182-193` masih `Pending`: pre-flight verifikasi koneksi/DB, snapshot logical + checksum, restore drill ke DB uji terpisah, change log per baris, recovery point per batch, rollback tanpa `migrate:fresh`, verifikasi pasca-recovery, retensi.
- Placeholder `{{BACKUP_PATH}}`, `{{BACKFILL_ID}}`, `{{RESTORE_TEST_DB}}`, `{{CHANGELOG_PATH}}`, `{{BACKUP_TIMESTAMP}}`, `{{BATCH_BOUNDARY}}`, `{{RETENTION_POLICY}}` belum diisi.
- Terkait dengan `OPS-02`: recovery migration juga bergantung pada backup yang sama.

**Pilihan yang tersedia:**
- **(a)** Setujui `BACKFILL_ID`, path backup/checksum, DB restore drill, change log, titik rollback, dan retensi.
- **(b)** Jalankan backfill tanpa restore drill.

**Rekomendasi teknis:** **(a)**. Dilarang menjalankan `migrate:fresh`/`db:wipe` pada produksi sebagai "rollback". Retensi backup dan changelog mengikuti kebijakan yang Owner tetapkan.

**Konsekuensi tiap pilihan:**
- **(a)** Memungkinkan pemulihan per batch dan verifikasi KPI kembali ke baseline; membutuhkan ruang storage dan waktu drill.
- **(b)** Risiko tidak dapat memulihkan data saat batch gagal atau saat migration/rollback bermasalah; melanggar gate `:213`.

**Dependensi:** OPS-02 (recovery migration), OPS-07–OPS-11, OPS-13. Juga prasyarat production migration pada checklist `BI_V2_PRODUCTION_READINESS...` Bagian 5.

**Wajib sebelum apa?** **Wajib sebelum historical backfill dan production migration.** Dapat ditunda untuk deploy bila migrasi tidak dijalankan. Kebijakan sudah diputuskan Owner, tetapi gate ini belum terpenuhi sampai path/mekanisme aktual diinventarisasi dan diverifikasi serta restore drill dibuktikan.

**Keputusan Owner (dicatat 29 November 2026):**
1. Backup terenkripsi dan disimpan terpisah dari server aplikasi, repository, serta webroot.
2. Setiap backup wajib memiliki checksum SHA-256 dan manifest.
3. Restore drill wajib dilakukan pada lingkungan terisolasi.
4. Changelog bersifat append-only dan mencatat operator, waktu, tujuan perubahan, versi migration, checksum, hasil, dan referensi persetujuan.
5. Retensi backup: 30 backup harian dan 12 backup bulanan.
6. Bukti restore drill dan changelog disimpan minimal 1 tahun.
7. Path dan mekanisme penyimpanan aktual harus diinventarisasi dan diverifikasi. Jangan mengarang path atau mengakses database produksi.

**Masih terbuka (inventarisasi dan verifikasi, bukan perkiraan):**
- `BACKUP_PATH` aktual dan lokasi penyimpanan terpisah: __________________
- `RESTORE_TEST_DB` terisolasi (bukan produksi): __________________
- `CHANGELOG_PATH` append-only: __________________
- Bukti restore drill dan referensi persetujuan: __________________
- Tanggal / tanda tangan verifikasi inventarisasi: __________________

---

## OPS-13 — Gate 7: otorisasi eksekusi akhir backfill

**Kondisi aktual (dari audit):**
- `:199-213` menyatakan proses berhenti sampai ketujuh butir disetujui secara eksplisit dan terpisah. Belum ada perintah final, target DB, batch size, actor, atau jendela eksekusi.
- Tidak ada command/job/skrip backfill di repository; tidak ada data historis yang dimutasi.

**Pilihan yang tersedia:**
- **(a)** Berikan otorisasi terpisah dengan nilai konkret: perintah eksekusi, target DB, batch size, actor, jendela waktu, dan hubungannya dengan izin migrasi produksi.
- **(b)** Tetap tunda.

**Rekomendasi teknis:** **(a)** **hanya** bila OPS-07–OPS-12 lengkap; tanpa itu pilih (b). Eksekusi dalam transaksi per batch, idempotency keys sesuai `:136-145`, fail-fast, log per baris, rekonsiliasi per batch.

**Konsekuensi tiap pilihan:**
- **(a)** Mengizinkan mutasi historis; data lama berstatus `NOT READY` → dapat berubah menjadi siap setelah rekonsiliasi berhasil. Tidak otomatis mengizinkan commit/deploy/perubahan PRD.
- **(b)** Data lama tetap `NOT READY`; KPI historis tidak tersedia sampai gate lengkap.

**Dependensi:** OPS-07–OPS-12; OPS-02/OPS-03/OPS-15 lewat migrasi produksi; OPS-12 lewat backup/recovery.

**Wajib sebelum apa?** **Wajib sebelum eksekusi backfill.** Tidak wajib untuk pekerjaan teknis lain.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ Lainnya: ______________________
- Jika (a): perintah/target DB/batch size/actor/jendela: __________________________
- Jika (a): konfirmasi OPS-07–OPS-12 lengkap: ☐ Ya ☐ Tidak
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

# D. Konfigurasi dan kesiapan produksi (OPS-14–OPS-16)

## OPS-14 — Domain produksi, CORS, Sanctum, dan cookie

**Kondisi aktual (dari audit):**
- Tidak ada `backend/config/cors.php`; middleware `HandleCors` bawaan membaca `config('cors')` yang kosong, sehingga efektif inert.
- `config/sanctum.php:21-26` stateful default localhost/app URL; token expiration `null` (`:53`). `SESSION_SECURE_COOKIE`, `SESSION_DOMAIN`, dan `SANCTUM_STATEFUL_DOMAINS` tidak ada di `.env.example`.
- Frontend `dashboard/.env.example` hanya berisi `VITE_API_BASE_URL`; `http-v2.ts:13-23` menambahkan `/v2`, Bearer token, timeout 20 s, dan redirect pada 401.
- Backend artifact dan frontend artifact direncanakan terpisah; tidak ada pipeline deploy di repository.

**Pilihan yang tersedia:**
- **(a)** Same-origin via reverse proxy (dashboard dan API di satu domain).
- **(b)** CORS eksplisit dengan daftar origin yang ditetapkan Operator.
- **(c)** Biarkan default (localhost) — hanya layak untuk lokal, bukan produksi.

**Rekomendasi teknis:** **(a)** karena paling sedikit perubahan dan mengurangi permukaan CORS. Bila (b) dipilih, tetapkan origin, `SUPPORTS_CREDENTIALS`, `SESSION_SECURE_COOKIE`, domain cookie, dan `SANCTUM_STATEFUL_DOMAINS`; jangan menaruh secret di docs.

**Konsekuensi tiap pilihan:**
- **(a)** Perlu konfigurasi reverse proxy; token/cookie lebih sederhana.
- **(b)** Memberikan fleksibilitas multi-origin, tetapi salah konfigurasi menghasilkan 401 pada dashboard produksi dan perlu uji ulang matriks permission.
- **(c)** Dashboard produksi kemungkinan besar gagal autentikasi; tidak direkomendasikan.

**Dependensi:** OPS-15 (backend siap), OPS-16 (smoke test), izin deployment frontend terpisah.

**Wajib sebelum apa?** **Wajib sebelum frontend deployment.** Backend deployment dapat mendahului bila (a) disepakati; dapat ditunda untuk migrasi/backfill. Opsi sudah diputuskan Owner, tetapi gate ini belum lengkap sampai domain kanonik dan hasil inventarisasi dikonfirmasi.

**Keputusan Owner (dicatat 29 November 2026):**
1. Pilih same-origin melalui reverse proxy.
2. Dashboard dan API menggunakan satu origin; API melalui prefix `/api`.
3. CORS lintas domain tidak dibuka tanpa kebutuhan yang dibuktikan dan persetujuan terpisah.
4. Domain kanonik belum ditetapkan. Lakukan inventarisasi domain, DNS, hosting, reverse proxy, dan konfigurasi frontend/backend yang tersedia.
5. Jangan mengubah DNS, CORS, Sanctum, environment, atau konfigurasi deployment.

**Masih terbuka (inventarisasi dan konfirmasi, bukan perkiraan):**
- Domain kanonik API/dashboard: __________________
- Hasil inventarisasi DNS / hosting / reverse proxy: __________________
- Konfigurasi frontend/backend yang tersedia (`VITE_API_BASE_URL`, stateful Sanctum): __________________
- Tanggal / tanda tangan konfirmasi domain: __________________

---

## OPS-15 — Guard DB uji versus migrasi produksi

**Kondisi aktual (dari audit):**
- `backend/app/Providers/BiTestDatabaseGuardProvider.php:15-26` melindungi `db:seed`, `db:wipe`, `migrate`, `migrate:fresh/refresh/reset/rollback`, `migrate:status`, `phpunit`, `test`. Logika `:34-54` melempar `RuntimeException` bila koneksi bukan `mysql/laundry_phase1_test`; provider didaftarkan tanpa syarat di `bootstrap/providers.php:4,8`. Tidak ada opsi opt-out.
- Konsekuensinya, prosedur H-3 (`migrate` inkremental) dan verifikasi `migrate:status` pada checklist lama **tidak dapat dijalankan apa adanya** di produksi.
- Guard ini berhasil melindungi pengujian; menghilangkannya tanpa pengganti membuka risiko migrasi ke DB salah.

**Pilihan yang tersedia:**
- **(a)** Ubah guard agar aktif hanya saat `APP_ENV=testing` dan berikan mekanisme eksplisit lain untuk produksi (mis. konfirmasi target DB oleh operator).
- **(b)** Jalankan migrasi dengan mode yang disetujui Operator tanpa mengubah guard (perlu penjelasan mekanisme yang sah).
- **(c)** Tunda migrasi produksi.

**Rekomendasi teknis:** **(a)** dengan review dan uji ulang: guard tetap keras di `testing`, produksi hanya bisa lewat konfirmasi eksplisit dan pencatatan target DB. Bila backup belum terverifikasi, pilih **(c)**.

**Konsekuensi tiap pilihan:**
- **(a)** Menyentuh kode yang dijalankan di produksi; harus diuji di DB uji dan diverifikasi tidak membuka jalur ke DB selain yang disetujui.
- **(b)** Tanpa mekanisme eksplisit, perintah akan tetap ditolak; bila diakali, risiko migrasi ke DB salah meningkat.
- **(c)** Menjaga keamanan, tetapi H-3 dan seluruh rangkaian deployment/blokir.

**Dependensi:** OPS-02, OPS-03, OPS-12; izin migrasi produksi terpisah.

**Wajib sebelum apa?** **Wajib sebelum production migration.** Dapat ditunda untuk test/dokumentasi; backend/frontend deployment mengikuti gate migrasi.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ (c) ☐ Lainnya: ______________________
- Jika (a)/(b): mekanisme konfirmasi target DB produksi: _________________________
- Siapa operator yang berhak menjalankan migrasi: _______________________________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

## OPS-16 — Health check dan smoke test pasca-deploy

**Kondisi aktual (dari audit):**
- Satu-satunya endpoint kesehatan bawaan adalah `/up` dari Laravel (`bootstrap/app.php:21`); tidak ada probe DB/storage/queue/KPI.
- `BI_V2_PRODUCTION_READINESS_2026-11-29.md` Bagian 15 memuat 13 butir Phase H (env, rute, auth/permission, envelope, timestamp, payment, refund, KPI/laporan, ekspor, backfill, log, Q-36, rollback drill), semuanya `Not executed`.
- Tidak ada pipeline deploy atau artefak rollback versi sebelumnya di repository.

**Pilihan yang tersedia:**
- **(a)** Smoke test manual mengikuti 13 butir Phase H.
- **(b)** Tambah endpoint health internal (DB/storage) untuk probe otomatis.
- **(c)** Keduanya.

**Rekomendasi teknis:** **(a)** sebagai minimum; tambahkan (b) hanya bila Operator memerlukan probe otomatis dan akses endpoint dibatasi. Hasil smoke test wajib dicatat sebagai bukti sebelum penerimaan operasional.

**Konsekuensi tiap pilihan:**
- **(a)** Tidak ada perubahan kode; verifikasi bergantung pada operator dan daftar Phase H.
- **(b)** Menambah route/public surface; perlu keputusan siapa yang boleh mengakses dan data apa yang boleh ditampilkan (jangan menampilkan secret/status internal sensitif).
- **(c)** Paling lengkap, tetapi memerlukan desain akses dan uji tambahan.

**Dependensi:** OPS-14 (domain/akses), OPS-06 (sumber metrik alert), izin deployment. Tidak bergantung pada backfill.

**Wajib sebelum apa?** **Wajib sebelum Phase H / penerimaan pasca-deploy.** Dapat ditunda untuk migrasi, backfill, dan eksekusi deploy; tidak boleh dilewati sebelum sistem dinyatakan operationally verified.

**Ruang jawaban Owner:**
- Opsi dipilih: ☐ (a) ☐ (b) ☐ (c) ☐ Lainnya: ______________________
- Jika (b)/(c): siapa yang boleh mengakses health endpoint: _______________________
- Operator yang menandatangani Phase H: _________________________________________
- Catatan Owner: _______________________________________________________________
- Tanggal / tanda tangan: ______________________________________________________

---

## Pernyataan penutup lembar

- Lembar ini adalah persiapan dan pencatatan keputusan. OPS-08, OPS-12, dan OPS-14 telah dicatat sebagai keputusan Owner pada 29 November 2026; butir lain tetap bahan pembahasan. Tidak ada jawaban yang diasumsikan; tidak ada rekomendasi yang dianggap sebagai persetujuan; keputusan yang dicatat **bukan** otorisasi implementasi.
- Tidak ada kode, migration, database, PRD, Q-01–Q-36, konfigurasi produksi, atau deployment yang diubah.
- Tidak ada perintah git mutasi; working tree dan dua stash existing tetap terjaga.
- Proses **berhenti** di sini. Implementasi hanya dilakukan setelah konfirmasi final Owner dan otorisasi terpisah untuk gerbang yang bersangkutan (migration, backfill, deployment, scheduler, monitoring).
