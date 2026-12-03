# Lembar Finalisasi Keputusan Owner — Pengujian Manual Core & BI V2

> **ARCHIVED / SUPERSEDED (3 Dec 2026):** Dokumen historis. Kontrak akses di
> dokumen ini sudah tidak berlaku. Sumber kebenaran RBAC saat ini:
> `docs/audit/FEATURE_MATRIX.md`. Jangan gunakan dokumen ini untuk verifikasi
> izin/role terkini.

**Status dokumen:** DRAFT — 30 pertanyaan Q-C/Q-O masih menunggu keputusan Owner. **Belum ada pengujian manual yang dijalankan.** Satu otorisasi operasional (`AUTH-P1-DB-RESET`) telah diterima dan dicatat di Bagian 7; tidak mengisi kolom keputusan ke-30 pertanyaan.

| Atribut | Nilai |
|---|---|
| Branch | `feature/bi-v2-core-integration` |
| Commit yang diaudit | `a3fabce` |
| Sumber pertanyaan | `docs/testing/CORE_MANUAL_TEST_PLAN.md` (Q-C1..Q-C12), `docs/testing/BI_V2_MANUAL_TEST_PLAN.md` (Q-O1..Q-O18), `docs/testing/MANUAL_TEST_EXECUTION_TRACKER.md` |
| Jumlah pertanyaan | 30 (12 Core + 18 BI V2) |
| Urutan eksekusi | Core terlebih dahulu, baru BI V2 |
| Batasan | Tidak mengubah kode, PRD, konfigurasi, database, keputusan terdahulu, 69 skenario, atau Git state |
| Otorisasi operasional | `AUTH-P1-DB-RESET` — reset `laundry_phase1_test` **DISETUJUI**; eksekusi Phase 1 **belum diizinkan**; konfirmasi akhir wajib (Bagian 7) |

> **Aturan baca:** Rekomendasi pada dokumen ini adalah **usulan agent**, bukan keputusan Owner. Kolom **9. Keputusan Owner** sengaja dikosongkan seluruhnya. Owner dapat menjawab dengan memilih opsi A/B/C atau memberikan jawaban lain secara tertulis. Temuan bug yang jelas dikumpulkan terpisah di Bagian 4 dan **tidak** disamarkan sebagai pertanyaan keputusan.

> **Pertanyaan saling terkait:** Q-C1 ≈ Q-O3 (matriks permission), Q-C6 ≈ Q-O18 (scheduler), Q-C8 ≈ Q-O11 (jam terkontrol), Q-C10 ≈ Q-O14 (data `UAT-` historis). Owner dapat menjawab sekali untuk pasangan tersebut; jawaban dicatat pada kedua ID.

---

## 1. Ringkasan klasifikasi

| Status | ID | Jumlah |
|---|---|---:|
| **BLOCKING** | Q-C1, Q-C3, Q-C4, Q-C6, Q-C7, Q-C8, Q-C12, Q-O1, Q-O2, Q-O3, Q-O9, Q-O10, Q-O11, Q-O12, Q-O13, Q-O15, Q-O18 | 17 |
| **NON-BLOCKING** | Q-C2, Q-C5, Q-C9, Q-C10, Q-C11, Q-O4, Q-O5, Q-O6, Q-O7, Q-O8, Q-O14, Q-O16, Q-O17 | 13 |

Arti klasifikasi:

- **BLOCKING** — skenario tidak boleh dieksekusi atau tidak bisa diberi PASS/FAIL yang bermakna sebelum dijawab. Eksekusi dapat dimulai hanya pada fase yang tidak bergantung pada jawaban tersebut.
- **NON-BLOCKING** — pengujian dapat tetap berjalan dengan mencatat kondisi aktual sebagai temuan/baseline; jawaban Owner menentukan tindak lanjut, bukan menahan eksekusi.

---

## 2. Pertanyaan Core (Q-C1..Q-C12)

### Q-C1 — Matriks permission V1 yang berlaku

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C1** |
| 2 | Masalah / ketidakpastian | `docs/test-accounts.md` menyatakan Admin **read-only** untuk order dan pembayaran serta Owner sebagai **satu-satunya** pemegang `finance.manage` dan tidak dapat membuat order. Implementasi aktual memberi Admin `finance.manage`, `users.*`, `roles.manage`, dan `settings.manage`. Penguji tidak boleh memilih salah satu sebagai ekspektasi PASS. |
| 3 | Kondisi implementasi aktual (kode) | `backend/database/seeders/RolePermissionSeeder.php:67-115` memberi Admin `users.*`, `services.*`, `finance.manage`, `settings.manage`, `roles.manage`, tetapi hanya `orders.view` + `payments.view`. `:122-141` memberi Owner `users.*`, `orders.update-status`, `orders.delete`, `finance.manage`; **tanpa** `orders.create`. `backend/database/migrations/2026_11_29_000006_sync_admin_finance_manage_permission.php:13-35` secara eksplisit menyamakan Admin dengan seeder di lingkungan termigrasi. `2026_11_29_000003_add_bi_v2_permissions.php:15-90` menambah matriks `bi.*` terpisah. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md` berstatus **Draft kebutuhan bisnis** (`:12`) dan tidak memuat matriks permission V1 yang rinci. Keputusan terkait: **Q-08** (Owner + Admin boleh verifikasi transfer/QRIS; Karyawan hanya mencatat), **Q-12.5 detail** (Owner/Admin dengan `finance.manage` menetapkan biaya benar-benar dikeluarkan), **Q-13** (kategori dikelola Owner), **Q-31/Q-34** (refund & completion). Kontrak V2 memakai `000003` sebagai sumber `bi.*`. |
| 5 | Pilihan keputusan yang tersedia | **A.** Pakai kondisi aktual DB testing pasca-migrasi (`Seeder` + `000006` + `000003`) sebagai ekspektasi uji; `docs/test-accounts.md` dicatat sebagai dokumentasi usang. **B.** Pakai `docs/test-accounts.md` sebagai ekspektasi dan anggap penyimpangan kode sebagai temuan (perlu perubahan kode di luar tahap ini). **C.** Owner menetapkan daftar permission eksplisit per role (hibrida), lalu daftar itu yang dipakai. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**, dengan catatan dokumen usang sebagai temuan terpisah. **Teknis:** DB testing adalah hasil `Seeder` + `000006`; menguji ekspektasi B akan membuat hampir seluruh skenario permission FAIL secara artifisial tanpa perubahan kode. **Bisnis:** Q-08 dan Q-12.5 sudah memberi Admin wewenang keuangan/verifikasi, sehingga ekspektasi "Admin read-only finance" bertentangan dengan keputusan Owner yang lebih baru. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-01/04/05/19/24 dan BI2-07/25–28 dijalankan dengan asersi sesuai DB aktual; CORE-24 mengharapkan Admin dapat `finance.manage`. **B** → CORE-24/BI2-28 FAIL by design; perlu perubahan seeder/migrasi dan persetujuan terpisah sebelum uji ulang. **C** → semua skenario permission wajib menunggu daftar tertulis Owner; tracker tidak boleh diisi sampai daftar diterima. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C2 — Menu sidebar **Proses Laundry** menuju 404

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C2** |
| 2 | Masalah / ketidakpastian | Sidebar Karyawan menampilkan menu **Proses Laundry** dengan target `/laundry-process`, tetapi router tidak memiliki route tersebut sehingga jatuh ke halaman 404. Perlu keputusan apakah ini diterima sebagai kondisi aktual (proses lewat detail pesanan) atau ditindaklanjuti sebagai temuan. |
| 3 | Kondisi implementasi aktual (kode) | `dashboard/src/components/layout/app-layout/sidebar/data.ts:39-40` mendefinisikan `path: '/laundry-process'`. `dashboard/src/router/index.ts:11-347` tidak memuat route itu; `:339-345` adalah catch-all `NotFound`. Proses laundry aktual tersedia lewat panel di `dashboard/src/views/Orders/Show.vue` dan perubahan status via `PATCH /api/v1/orders/{id}/status` / `POST /api/v2/orders/{id}/status`. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:211-229` (Draft) mengatur alur produksi dan perubahan status, bukan menu navigasi. Keputusan **Q-04/Q-05** mengatur status `Diproses/Finishing` dan `siap_diambil` sebagai sub-status; **Q-36** mengatur status legacy read-only. Tidak ada keputusan terdahulu yang secara eksplisit menyetujui route `/laundry-process`. |
| 5 | Pilihan keputusan yang tersedia | **A.** Terima sebagai temuan UI (F-001) dan uji proses laundry lewat detail pesanan; perbaikan route menjadi pekerjaan terpisah. **B.** Anggap menu sengaja disembunyikan/nonaktif untuk tahap ini; CORE-09 tidak perlu mengklik menu. **C.** Tunda CORE-09 sampai perbaikan route disetujui di luar tahap ini. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** tautan mati sudah terbukti dan tidak ada implementasi halaman; menguji klik menu hanya menghasilkan 404 yang tidak dapat dijadikan PASS. **Bisnis:** alur laundry tetap dapat diverifikasi melalui detail pesanan, sehingga cakupan pengujian tidak hilang. Perbaikan UI bukan bagian dari tahap ini. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-09 menuliskan 404 sebagai bukti temuan, lalu melanjutkan uji status di `Orders/Show.vue`. **B** → CORE-09 hanya menguji detail pesanan; temuan tetap dicatat sebagai info. **C** → CORE-09 DEFERRED dan route menu tidak diuji. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C3 — Perbedaan transisi status V1 dan V2

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C3** |
| 2 | Masalah / ketidakpastian | V1 mengizinkan hampir semua transisi status (kecuali status sama serta `selesai`/`dibatalkan`) dan memperlakukan `siap_diambil` sebagai status utama. V2 memaksa alur `menunggu → diproses → finishing → selesai` dan menyimpan `siap_diambil` sebagai `sub_status`. Kriteria PASS/FAIL CORE-08 bergantung pada konfirmasi bahwa perbedaan ini memang disengaja. |
| 3 | Kondisi implementasi aktual (kode) | `backend/app/Http/Controllers/Api/V1/OrderController.php:627-672`: hanya menolak status sama dan status terminal `selesai`/`dibatalkan`; target lain diterima. `backend/app/Services/V2/Order/OrderService.php:28-32` memuat peta transisi utama; `:269-309` menolak `siap_diambil` di luar `finishing` dan menyimpannya di `sub_status`; `:279` mengalihkan `selesai` ke jalur `complete()`. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:213-242` masih menuliskan alur lama `MENUNGGU → GILIRAN DICUCI → DICUCI → DIKERINGKAN → FINISHING → SELESAI` dan status **Draft**. Keputusan final **Q-04** mengganti alur menjadi `Menunggu → Diproses → Finishing → Selesai`; **Q-05** menetapkan `siap_diambil` sebagai sub-status Finishing; **P-02/P-03** disetujui sebagai dasar revisi PRD; **Q-36** menetapkan status legacy read-only tanpa backfill. |
| 5 | Pilihan keputusan yang tersedia | **A.** Konfirmasikan dual kontrak: V1 tetap permisif untuk regresi, V2 mengikuti Q-04/Q-05 secara ketat. **B.** Samakan V1 dengan alur V2 (perlu perubahan kode di luar tahap ini). **C.** Tandai V1 sebagai legacy yang tidak diuji transisinya; hanya V2 yang diuji. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** kode sudah konsisten dengan perbedaan ini dan automated test 148/148 mengasumsikannya; memaksa B mengubah V1. **Bisnis:** Q-36 secara eksplisit mempertahankan status lama tanpa auto-mapping, jadi regresi V1 memang perlu ekspektasi tersendiri. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-08 PASS jika V1 menerima lompatan dan V2 menolaknya; CORE-30 mencatat perbedaan. **B** → CORE-08/30 FAIL sampai kode V1 diubah dan diuji ulang. **C** → CORE-08 hanya mengeksekusi bagian V2; bagian V1 ditandai di luar cakupan dengan persetujuan Owner. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C4 — Acuan penyelesaian pesanan: V1 auto-complete vs V2 bukti + aktor

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C4** |
| 2 | Masalah / ketidakpastian | V1 otomatis menandai pesanan `selesai` ketika tugas `pengantaran` mencapai `selesai`. V2 mewajibkan `bukti_serah_terima` + `nama_penerima` dan membatasi aktor menurut `fulfillment_type`. CORE-10 tidak bisa memiliki satu ekspektasi tanpa keputusan. |
| 3 | Kondisi implementasi aktual (kode) | `backend/app/Http/Controllers/Api/V1/DeliveryTaskController.php:242-269` (`selesaikanPesananOtomatis`) menulis `status_pesanan='selesai'` tanpa bukti; `:510-518` memanggilnya saat task `selesai`. V2: `backend/app/Http/Requests/Api/V2/Order/CompleteOrderRequest.php:21-22` mewajibkan kedua field; `OrderService.php:367-401` mengisi `completed_at`, `completed_by`, bukti, dan penerima dari aktor terautentikasi; `:661` menolak konfirmasi `delivery` oleh non-kurir. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:229` (Draft) menyatakan SELESAI hanya setelah pelanggan menerima pakaian; `:6.2` belum mengatur aktor. Keputusan final **Q-23** (kurir untuk pengantaran, petugas outlet untuk drop-off/pickup_outlet) dan **Q-34** (bukti file/nomor referensi + nama penerima) sudah mengikat V2; **P-18** disetujui sebagai dasar revisi PRD. Tidak ada keputusan yang secara eksplisit mengubah perilaku auto-complete V1. |
| 5 | Pilihan keputusan yang tersedia | **A.** Pakai Q-23/Q-34 sebagai acuan V2; catat auto-complete V1 sebagai perilaku legacy yang diuji terpisah. **B.** Terapkan aturan bukti+penerima juga ke V1 (perubahan kode di luar tahap ini). **C.** Kecualikan penyelesaian V1 dari pengujian. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** V2 sudah mengimplementasikan keputusan final; V1 tetap dipertahankan untuk regresi sesuai Q-36. **Bisnis:** bukti serah terima melindungi usaha dari sengketa; namun memaksanya ke V1 akan mengubah alur lama tanpa persetujuan. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-10 langkah 1–4 menguji V2, langkah 5 mencatat auto-complete V1 sebagai perbedaan; BI2-25/27 memakai aktor V2. **B** → CORE-10 dan CORE-15 FAIL sampai V1 diubah. **C** → CORE-10 langkah 5 dihapus/ditandai di luar cakupan (perlu persetujuan karena menyentuh 69 skenario). |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C5 — Aturan minimum 5 kg hanya ada di V1

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C5** |
| 2 | Masalah / ketidakpastian | Validasi `Cuci Basah` dan `Kering Saja` minimal 5 kg ada di request V1, tidak ada di V2. Perlu konfirmasi apakah ini aturan legacy yang disengaja atau gap terhadap PRD 2.0. |
| 3 | Kondisi implementasi aktual (kode) | `backend/app/Http/Requests/Api/V1/Order/StoreOrderRequest.php:96-101` dan `UpdateOrderRequest.php:71-76` menolak jumlah < 5 kg untuk dua layanan tersebut. `backend/app/Http/Requests/Api/V2/Order/StoreOrderRequest.php` tidak memuat aturan berat minimum. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:146` dan `:685` hanya menyebut berat harus disampaikan secara transparan; **tidak ada** ketentuan minimum 5 kg. Dokumen masih **Draft**. Tidak ada keputusan Owner Q-01..Q-36 yang menetapkan minimum berat. |
| 5 | Pilihan keputusan yang tersedia | **A.** Terima sebagai aturan legacy V1 saja dan uji sesuai kode; tidak ada perubahan V2. **B.** Anggap gap: V2 juga harus menerapkan minimum 5 kg (perubahan kode/PRD di luar tahap ini). **C.** Hapus aturan dari V1 (perubahan kode di luar tahap ini). |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** aturan sudah teruji di V1 dan tidak ada kontrak V2 yang memuatnya; menambahnya ke V2 mengubah algoritma order. **Bisnis:** catat sebagai perbedaan paket layanan lama; bila Owner ingin kebijakan berat tunggal, itu keputusan baru dengan revisi PRD. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-05 mengharapkan `422` untuk 4 kg di V1; CORE-06 tidak menguji minimum berat; CORE-30 mencatat perbedaan. **B** → CORE-06 perlu skenario validasi baru (persetujuan perubahan 69 skenario). **C** → CORE-05 langkah 2 berubah/FAIL sampai kode diubah. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C6 — Scheduler expiry pembayaran tidak konsisten dengan dokumentasi

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C6** |
| 2 | Masalah / ketidakpastian | Kode mendaftarkan perintah `bi:payments:expire-due` tiap 5 menit, sementara dokumentasi V2 menyatakan tidak ada scheduler/queue. Tidak diketahui apakah OS cron / `php artisan schedule:run` benar-benar aktif di testing, sehingga CORE-21 tidak bisa mengharapkan expiry otomatis maupun manual-saja. |
| 3 | Kondisi implementasi aktual (kode) | `backend/bootstrap/app.php:26-31` mendaftarkan `$schedule->command('bi:payments:expire-due')->everyFiveMinutes()->withoutOverlapping()->onOneServer()`. `backend/routes/console.php:1-8` hanya berisi `inspire`. Ekspiry manual tersedia lewat `POST /api/v2/payments/expire-due` (`PaymentAttemptService.php:473-481`). Dokumen: `docs/api-docs/v2/README.md:59` dan `docs/bi/BI_V2_PRODUCTION_READINESS_2026-11-29.md:123-126` menyatakan tidak ada scheduler/queue yang dikonfigurasi. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:302-309` (Draft) mengatur status pembayaran tetapi tidak mengatur mekanisme penandaan kedaluwarsa otomatis. Keputusan **Q-09/Q-09.5** menetapkan aturan 1 jam dan larangan verifikasi normal; **P-11** disetujui sebagai dasar revisi PRD. `BI_V2_PRODUCTION_READINESS...:251` menyatakan pemasangan cron/queue adalah **keputusan baru yang belum diambil Owner**. |
| 5 | Pilihan keputusan yang tersedia | **A.** Di testing, anggap **manual-saja**: panggil `expire-due` secara eksplisit; scheduler tidak diasumsikan aktif. **B.** Konfirmasi `schedule:run`/cron aktif, sehingga expiry otomatis boleh diharapkan. **C.** Tunda CORE-21/CORE-22 sampai Owner/ops mengonfirmasi lingkungan. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A** untuk eksekusi, dengan F-005 sebagai temuan inkonsistensi dokumen. **Teknis:** registrasi `Schedule` saja tidak menjalankan perintah tanpa `schedule:run`; tidak ada bukti konfigurasi cron di repo. **Bisnis:** dokumen produksi readiness secara eksplisit melarang mengasumsikan cron; manual-saja adalah kondisi paling aman dan dapat direproduksi. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-21 langkah 5 dan CORE-22 memanggil endpoint manual dan mencatat status scheduler sebagai temuan; BI2-26 mengikuti. **B** → CORE-21 harus menunggu ≤5 menit atau memicu `schedule:run` sebelum asersi; BUTUH konfirmasi akses ops. **C** → CORE-21/22 dan BI2-26 DEFERRED. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C7 — Cakupan perubahan landingpage lokal & nilai `landing.key`

| # | File / hal | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C7** |
| 2 | Masalah / ketidakpastian | `landingpage/server/api/delivery-requests.post.ts` memiliki modifikasi lokal di luar commit `a3fabce`. Tidak diketahui apakah termasuk cakupan pengujian. Selain itu, nilai `LANDING_API_KEY` untuk testing belum diberikan dan tidak boleh ditebak. |
| 3 | Kondisi implementasi aktual (kode) | `backend/config/landing.php:8` membaca `env('LANDING_API_KEY')`. `backend/app/Http/Middleware/EnsureLandingApiKey.php:13-21` membandingkan header `X-Landing-Api-Key` dengan `hash_equals`. `backend/routes/api.php:29,32` menerapkan `landing.key` + throttle `10,1` / `30,1`. Perubahan lokal di `landingpage/...` tidak diubah oleh penyusunan dokumen ini. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | Keputusan **Q-19** menetapkan permintaan pickup landing ditautkan ke pesanan setelah pakaian diterima dan diperiksa di outlet; **Q-27/Q-35** mengatur wilayah. Tidak ada keputusan yang memberikan nilai kunci rahasia atau menyetujui file landingpage yang belum di-commit. |
| 5 | Pilihan keputusan yang tersedia | **A.** Abaikan file lokal; uji endpoint backend dengan kunci yang diberikan Owner. **B.** Sertakan file lokal dalam cakupan sebagai bagian dari integrasi landing dan berikan kunci testing. **C.** Tunda CORE-12/CORE-32 sampai file di-commit/ditolak dan kunci tersedia. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A** dengan kunci dari Owner. **Teknis:** baseline yang diaudit adalah `a3fabce`; file uncommitted bukan bagian baseline dan tidak boleh diubah penguji. **Bisnis:** alur landing penting, tetapi dapat diuji dari sisi API backend tanpa menyentuh kode lokal milik user. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-12/32 dijalankan terhadap backend + kunci sah; perubahan lokal dicatat sebagai di luar cakupan. **B** → perlu persetujuan eksplisit atas file lokal dan baseline pengujian berubah. **C** → CORE-12/32 DEFERRED. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C8 — Jam terkontrol, akun uji, dan override di DB testing

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C8** |
| 2 | Masalah / ketidakpastian | Dua prasyarat belum disetujui: (a) penggunaan `Carbon::setTestNow()` untuk menguji jendela expiry 1 jam, dan (b) pembuatan akun uji serta perubahan user-permission override di `mysql/laundry_phase1_test`. |
| 3 | Kondisi implementasi aktual (kode) | `docs/bi/BI_V2_INTERNAL_CONTRACT.md:46` menyebut `BiClock` testable via `Carbon::setTestNow()`. `PaymentAttemptService.php:657-669` menghitung jendela pertama dari `order.created_at` dan jendela retry dari `now()`. Override pengguna dikelola lewat endpoint V1 `/user-permission/{user}`; akun seeder terbatas pada 4 role di `docs/test-accounts.md:10-15`. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | Keputusan **Q-09/Q-09.5** menetapkan jendela 1 jam dan pembayaran ulang; **Q-32** menetapkan kohort M+1. `docs/prd/prd-2.0.md:14.1` (Draft) meminta batas periode & zona waktu, tetapi tidak memberi izin manipulasi jam. Tugas ini mengizankan DB testing saja; tidak ada izin untuk reset/clean/seeder di luar itu. |
| 5 | Pilihan keputusan yang tersedia | **A.** Izinkan `Carbon::setTestNow()` dan pembuatan akun/override uji di DB testing, dengan pencatatan `test_clock` dan ID entitas. **B.** Izinkan jam terkontrol tetapi akun uji tidak boleh dibuat (CORE-04/29 DEFERRED). **C.** Tidak ada manipulasi jam maupun akun baru (CORE-21/29/BI2-16/26 DEFERRED). |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**, dibatasi ketat pada DB testing. **Teknis:** tanpa jam terkontrol, skenario expiry 1 jam tidak reproducible dan tidak bisa dibuktikan. **Bisnis:** akun uji + override diperlukan untuk membuktikan DENY menang tanpa mengubah akun produksi; semua perubahan dicatat dan dikembalikan lewat API, bukan reset DB. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-04/21/29 dan BI2-16/26 dapat dieksekusi penuh. **B** → CORE-04/29 DEFERRED; pembayaran tetap diuji. **C** → CORE-21/29 dan BI2-16/26 DEFERRED; gate sign-off tidak terpenuhi tanpa persetujuan lain. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C9 — Cakupan notifikasi WhatsApp / WAHA

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C9** |
| 2 | Masalah / ketidakpastian | `WahaService` mengembalikan `false` atau hanya menulis log saat konfigurasi belum lengkap. Tidak diketahui apakah notifikasi WhatsApp masuk cakupan pengujian manual dan konfigurasi apa yang dipakai. |
| 3 | Kondisi implementasi aktual (kode) | `backend/app/Services/WahaService.php:24-28` mengembalikan `false` tanpa notifikasi ketika `base_url`/`api_key` kosong; `:51-61` return lebih awal dengan log bila `landing_url` kosong. `backend/config/services.php:39-41` membaca `WAHA_BASE_URL`, `WAHA_API_KEY`, `WAHA_SESSION`. Tidak ada pengujian notifikasi dalam 69 skenario selain catatan prasyarat. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:146,685` menyebut informasi nota/berat disampaikan ke pelanggan, tetapi tidak menetapkan kanal WA sebagai kriteria penerimaan. Tidak ada keputusan Q-01..Q-36 yang mengatur WAHA. Batasan tugas juga tidak memulai integrasi eksternal baru. |
| 5 | Pilihan keputusan yang tersedia | **A.** Kecualikan notifikasi WhatsApp dari pengujian manual tahap ini; catat sebagai di luar cakupan. **B.** Sertakan dengan konfigurasi WAHA testing yang diberikan Owner. **C.** Sertakan hanya sebagai pemeriksaan log (tanpa pengiriman nyata). |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** tidak ada kredensial WAHA dan service gagal diam-diam, sehingga hasil negatif tidak dapat dibedakan dari konfigurasi missing. **Bisnis:** integrasi eksternal berada di luar batasan tahap ini; mengujinya tanpa persetujuan berisiko mengirim pesan ke nomor nyata. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → Bagian 5 Core dicatat `[EXT]` di luar cakupan; tidak ada skenario DEFERRED tambahan. **B** → perlu konfigurasi & nomor uji; pengujian WAHA ditambahkan (persetujuan perubahan cakupan). **C** → pemeriksaan log dapat dilakukan tanpa mengubah 69 skenario. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C10 — Penggunaan data `UAT-` historis pada Core

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C10** |
| 2 | Masalah / ketidakpastian | Data uji historis (`UAT-ORDER-01..04`, `UAT-TASK-01/02`, nominal `61.200`, `40.000`, `60.000`, `25.000`, `15.000`) sudah ada di DB. Menggunakannya kembali berisiko bentrok agregat dan double counting. |
| 3 | Kondisi implementasi aktual (kode) | Rencana Core Bagian 2.1 mewajibkan prefiks `UAT-CORE-<TANGGAL>-<RUN>-<NOMOR>` dan melarang nominal historis. KPI/read model V2 memakai `amount_applied` dan mengecualikan void (`BI_V2_INTERNAL_CONTRACT.md:134`), sehingga data lama yang tidak terpisah akan ikut agregat. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:19` (Prinsip konsistensi data) dan **Q-28** (data void tetap disimpan tetapi tidak masuk KPI aktif) menuntut pemisahan yang jelas. **Q-26** melarang penggabungan data pelanggan ambigu otomatis. Tidak ada keputusan yang mengizinkan pemakaian ulang fixture historis. |
| 5 | Pilihan keputusan yang tersedia | **A.** Semua entitas uji baru memakai suffix unik; fixture historis tidak dipakai. **B.** Fixture historis boleh dipakai sebagai baseline, dengan syarat snapshot & rekonsiliasi delta. **C.** Campuran: historis untuk regresi V1, suffix unik untuk V2. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A** (identik dengan rekomendasi Q-O14). **Teknis:** suffix unik membuat delta agregat dapat direkonsiliasi; fixture historis sudah terikat pada UAT lama. **Bisnis:** mencegah klaim pendapatan/refund ganda yang merusak kepercayaan angka. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → semua skenario memakai ID unik; Bagian 5 tracker menjadi dasar verdict. **B** → perlu snapshot tambahan dan risiko FAIL pada BI2-05/14/23. **C** → perlu daftar entitas mana yang historis; CORE-30/BI2-23 berisiko inkonsisten. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C11 — Cakupan pemanggilan endpoint V2 selama pengujian Core

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C11** |
| 2 | Masalah / ketidakpastian | Endpoint V2 (`/orders`, `/payments`, `/expenses`, `/logistics`) tersedia, tetapi tidak semuanya dikonsumsi halaman Core. Perlu keputusan apakah Core menguji langsung endpoint V2 untuk alur yang sama atau cukup regresi V1 + integrasi minimal. |
| 3 | Kondisi implementasi aktual (kode) | `backend/routes/api/v2/orders.php:8-22`, `payments.php`, `expenses.php`, `logistics.php` mendaftarkan endpoint tersebut. Dashboard Core memakai layanan V1 (`dashboard/src/services/orders.ts`, `delivery.ts`), sedangkan `dashboard/src/services/bi-v2.ts:558-564` memakai `/kpi/definitions`, `/kpi`, `/kpi/{code}` dan tidak memuat panggilan `/orders` atau `/tasks`. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | Kontrak `docs/bi/BI_V2_INTERNAL_CONTRACT.md` menetapkan V2 sebagai kontrak implementasi, sedangkan **Q-36** memisahkan transaksi baru (V2) dari legacy. Tidak ada keputusan yang membatasi cakupan endpoint pada pengujian Core. |
| 5 | Pilihan keputusan yang tersedia | **A.** Core: regresi V1 + integrasi minimum; endpoint V2 mandiri diuji lewat BI2-04/06/25–28. **B.** Core memanggil semua endpoint V2 untuk alur yang sama (cakupan lebih luas). **C.** Core hanya V1; V2 seluruhnya di BI V2. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** menghindari duplikasi eksekusi yang sama di dua rencana tanpa menambah bukti baru. **Bisnis:** integrasi tetap terbukti lewat order/expense otomatis yang dikonsumsi BI V2, sementara beban uji tetap terkendali. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-06/16/20–27 tetap dijalankan sesuai rencana; BI2-04/06 menutup endpoint mandiri. **B** → perlu penambahan langkah pada 69 skenario (minta persetujuan) dan waktu eksekusi naik. **C** → CORE-06/16/20–27 dikurangi (perlu persetujuan perubahan checklist). |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-C12 — Hard delete V1 vs void/soft delete V2

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-C12** |
| 2 | Masalah / ketidakpastian | V1 menghapus order dan pengeluaran secara permanen (`forceDelete`), sementara V2 memakai void/soft delete dengan audit. Perlu penegasan bahwa keduanya adalah perilaku yang diharapkan pada masing-masing versi. |
| 3 | Kondisi implementasi aktual (kode) | `backend/app/Http/Controllers/Api/V1/OrderController.php:582-619` memanggil `forceDelete()` setelah validasi; `backend/app/Http/Controllers/Api/V1/PengeluaranController.php:89-92` juga `forceDelete()`. Model `Pesanan`/`Pengeluaran` menggunakan `SoftDeletes`, tetapi controller secara eksplisit hard delete. V2: `OrderService.php:426-466`, `ExpenseService.php:495-552`, `RefundService.php:430-477`, `LogisticsService.php:451-509` memakai void + `BiAuditService`. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:19` (Draft) menuntut konsistensi dan telusur data. Keputusan final **Q-21** dan **Q-28** mewajibkan soft delete/void + audit dan data void tidak masuk KPI aktif. **Q-36** mempertahankan transaksi lama read-only tanpa auto-mapping. Tidak ada keputusan yang menghapus hard delete V1. |
| 5 | Pilihan keputusan yang tersedia | **A.** Pertahankan dual semantics: V1 hard delete (legacy), V2 void/soft delete sesuai Q-21/Q-28. **B.** Samakan V1 dengan void (perubahan kode di luar tahap ini). **C.** Tandai hard delete V1 sebagai temuan/risiko tanpa mengubah ekspektasi uji. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A** dengan pencatatan risiko. **Teknis:** kode sudah konsisten dengan pemisahan versi; mengubah V1 berdampak pada regresi dan data lama. **Bisnis:** Q-21/Q-28 mengikat V2; hard delete V1 tetap berisiko kehilangan jejak audit, karena itu perlu tercatat sebagai risiko, bukan otomatis FAIL. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-11/24/30 mengharapkan baris V1 hilang permanen dan baris V2 tetap ada dengan `void_*`; BI2-20 menguji register void. **B** → CORE-24 FAIL sampai kode V1 diubah. **C** → CORE-24 PASS dengan catatan risiko; temuan masuk log. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

---

## 3. Pertanyaan BI V2 (Q-O1..Q-O18)

### Q-O1 — Baseline UAT historis vs eksekusi ulang di `a3fabce`

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O1** |
| 2 | Masalah / ketidakpastian | UAT historis pada `develop @ 6802ace` ditandatangani `Approved / Passed by Owner` tanggal 29 Nov 2026. Branch yang diuji sekarang adalah `a3fabce`; tanda tangan lama tidak otomatis berlaku. Perlu keputusan apakah hasil lama dipakai sebagai baseline atau seluruhnya dijalankan ulang. |
| 3 | Kondisi implementasi aktual (kode) | Tracker menyimpan semua 69 skenario dengan status `NR`; tidak ada PASS. Rencana menyatakan automated test 148/148 dan build PASS sebagai konteks, bukan pengganti eksekusi manual. Dokumen UAT historis mencatat 509 langkah, 140 ekspor, dan 75 request matriks pada commit berbeda. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/bi/BI_UAT_RESULT.md` dan `docs/bi/BI_V2_FINAL_REPORT.md` merekam hasil pada baseline lama. `docs/prd/prd-2.0.md` tetap **Draft**; keputusan P-01..P-18 disetujui sebagai dasar revisi, bukan pengganti verifikasi implementasi. Tidak ada keputusan yang memindahkan sign-off lama ke branch baru. |
| 5 | Pilihan keputusan yang tersedia | **A.** Jalankan ulang seluruh 69 skenario di `a3fabce`; UAT lama hanya referensi. **B.** Pakai UAT lama sebagai baseline untuk bagian yang tidak berubah, sebutkan cakupan regresinya secara tertulis. **C.** Tandai Branch baru sebagai tanda tangan ulang penuh tanpa perbandingan historis. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** commit berubah; tidak ada bukti bahwa diff antara `6802ace` dan `a3fabce` hanya dokumentasi. **Bisnis:** sign-off harus dapat dipertanggungjawabkan terhadap kode yang akan dipakai; klaim lulus tanpa eksekusi dilarang oleh batasan tugas. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → semua tracker tetap `NR` sampai dieksekusi; kriteria keluar Bagian 9 dipakai penuh. **B** → perlu daftar tertulis skenario yang "tidak berubah"; tanpa itu sign-off tidak valid. **C** → perbandingan historis dihapus dari ringkasan akhir (Q-O17 ikut terjawab). |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O2 — URL backend testing & akun `UAT-*` (termasuk negatif)

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O2** |
| 2 | Masalah / ketidakpastian | Nilai `VITE_API_BASE_URL`, URL backend `APP_ENV=testing`, serta ketersediaan akun negatif `UAT-TANPAIZIN` dan `UAT-TAMU` belum dikonfirmasi. Tanpa itu skenario permission/401/403 tidak dapat dijalankan. |
| 3 | Kondisi implementasi aktual (kode) | `dashboard/src/services/bi-v2.ts` memakai base URL dari environment build. Akun seeder hanya 4 role (`docs/test-accounts.md:10-15`). Middleware V2 mengembalikan `401` untuk guest dan `403` untuk permission kurang (`backend/bootstrap/app.php:78-106`). |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md` tidak mengatur konfigurasi lingkungan. Rencana BI V2 PRE-04/PRE-05 menandai ini `[EXT]`. Tidak ada keputusan Owner yang menetapkan URL atau akun negatif. |
| 5 | Pilihan keputusan yang tersedia | **A.** Owner/ops memberikan URL & membuat akun negatif di DB testing. **B.** Gunakan guest (tanpa token) untuk 401 dan akun Kurir/Karyawan untuk 403; akun negatif tidak dibuat. **C.** Tunda skenario yang bergantung akun negatif. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** ekspektasi 401/403 perlu token yang benar-benar tidak berizin; guest saja tidak menguji pembedaan. **Bisnis:** menguji dengan akun milik tim produksi berisiko; akun uji harus jelas dan dihapus/dinonaktifkan lewat API. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → PRE-04/05 terpenuhi; BI2-07/24/31/33 dapat dijalankan penuh. **B** → BI2-07/24/31/33 memakai 4 akun seeded + guest; perlu penyesuaian ekspektasi (tanpa mengubah 69 skenario, cukup catatan bukti). **C** → skenario tersebut DEFERRED. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O3 — Matriks permission acuan ekspektasi BI V2

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O3** |
| 2 | Masalah / ketidakpastian | Pasangan Q-C1: `docs/test-accounts.md` (Admin read-only) bertentangan dengan migrasi `000003` (Admin memiliki `bi.payments.create`, `bi.payments.verify`, `bi.expenses.manage`, `bi.void.manage`, dll.) dan `000006` (`finance.manage`). |
| 3 | Kondisi implementasi aktual (kode) | `backend/database/migrations/2026_11_29_000003_add_bi_v2_permissions.php:15-90`: Owner memiliki 29 permission termasuk `bi.payments.reopen`, `bi.refunds.approve`, `bi.expense-categories.manage`, `bi.regions.manage`; Admin memiliki 24 permission termasuk verify/expense manage tetapi **tanpa** `bi.payments.reopen` dan `bi.refunds.approve`; Karyawan 9 permission; Kurir 3 permission. Route V2 memakai middleware `permission:` sesuai `docs/api-docs/v2/README.md:20`. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md` **Draft** tanpa matriks `bi.*`. Keputusan **Q-08** (Owner/Admin verifikasi, Karyawan hanya mencatat), **Q-09.4** (reopen hanya Owner), **Q-07/Q-31** (approve refund Owner), **Q-13/Q-12.5** (kategori & finance) sudah mengikat dan sesuai `000003`. |
| 5 | Pilihan keputusan yang tersedia | **A.** Pakai matriks `000003` + `000006` sebagai ekspektasi resmi BI V2. **B.** Pakai `docs/test-accounts.md` untuk V1 dan anggap matriks V2 perlu tinjauan (perubahan kode di luar tahap ini). **C.** Owner menetapkan daftar permission tertulis per role. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A** (sama dengan Q-C1). **Teknis:** `000003` adalah kontrak implementasi dan seluruh route V2 memakainya. **Bisnis:** matriks ini merefleksikan keputusan Owner yang lebih baru (verifikasi Admin, reopen/approve Owner). |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-07/25–28 mengharapkan Admin verify/expense manage dan `403` untuk reopen/approve; Karyawan `403` verify. **B** → banyak skenario FAIL by design; perlu perubahan migrasi. **C** → semua skenario permission ditunda sampai daftar diterima. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O4 — Tampilan UTC vs perhitungan `Asia/Jakarta`

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O4** |
| 2 | Masalah / ketidakpastian | Subtitle dashboard menyebut seluruh angka memakai `Asia/Jakarta`, tetapi timestamp API V2 diformat UTC berakhir `Z`. Perlu keputusan apakah UI boleh tetap menampilkan UTC atau harus dikonversi untuk tampilan. |
| 3 | Kondisi implementasi aktual (kode) | `docs/bi/BI_V2_INTERNAL_CONTRACT.md:16-17,36` menetapkan perhitungan bisnis `Asia/Jakarta` via `BiClock` dan representasi API ISO 8601 UTC `Z`. `dashboard/src/views/BI/V2/Dashboard/ScopedDashboard.vue:76` menampilkan subtitle `Seluruh angka memakai basis amount_applied dan Asia/Jakarta.` Tidak ada konversi tampilan di `dashboard/src/services/bi-v2.ts`. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:14.1` (Draft) meminta batas periode & zona waktu. Keputusan **P-09** disetujui: laporan konsisten memakai `Asia/Jakarta`. Spesifikasi BI `:110,505,663` menetapkan zona waktu tunggal `Asia/Jakarta`. Kontrak internal `:17` secara eksplisit mengatur API UTC `Z`. |
| 5 | Pilihan keputusan yang tersedia | **A.** Pertahankan API UTC `Z`; terima tampilan UTC dan perbaiki subtitle agar tidak menyesatkan (perubahan UI di luar tahap ini). **B.** Konversi timestamp ke `Asia/Jakarta` di UI (perubahan kode di luar tahap ini). **C.** Anggap subtitle sebagai deskripsi periode, bukan format tampilan; tidak ada tindakan. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A** (atau C bila Owner hanya ingin klarifikasi). **Teknis:** mengubah format API akan melanggar kontrak `:17`; konversi UI adalah pekerjaan terpisah. **Bisnis:** subtitle yang menyebut `Asia/Jakarta` sementara jam tampil UTC berisiko salah baca periode; perlu pelurusan, tetapi tidak menahan pengujian angka. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-06/35 mencatat perbedaan sebagai temuan Minor; perhitungan tetap diuji dengan `Asia/Jakarta`. **B** → perlu perubahan UI sebelum BI2-06/35 PASS. **C** → temuan ditutup sebagai bukan bug; bukti tetap menyimpan contoh timestamp. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O5 — Selector format ekspor tidak berpengaruh

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O5** |
| 2 | Masalah / ketidakpastian | Halaman Ekspor menyediakan pilihan Format PDF/XLSX, tetapi tombol unduh memanggil format secara eksplisit. Nilai selector tidak memengaruhi permintaan. Ini adalah temuan UI yang jelas (F-002), bukan sekadar preferensi. |
| 3 | Kondisi implementasi aktual (kode) | `dashboard/src/views/BI/V2/Exports/Index.vue:27` mendefinisikan `format = ref('pdf')`, `:137-145` menampilkan selector, tetapi `:150-157` memanggil `download('pdf')` dan `download('xlsx')` secara hardcoded. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | Keputusan **Q-25/P-10** mewajibkan PDF **dan** XLSX tersedia untuk setiap laporan dan periode; keduanya tersedia lewat tombol eksplisit. Tidak ada keputusan yang mensyaratkan satu dropdown mengatur kedua tombol. |
| 5 | Pilihan keputusan yang tersedia | **A.** Terima tombol eksplisit sebagai mechanical untuk 140 ekspor; selector dicatat sebagai temuan F-002. **B.** Perbaiki selector terlebih dahulu di luar tahap ini. **C.** Sembunyikan selector untuk tahap ini (perubahan UI). |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** kedua format tetap dapat dipanggil dan dibuktikan sesuai matriks 14×5×2. **Bisnis:** tidak ada risiko keuangan; perbaikan kosmetik tidak boleh menahan eksekusi. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-32 memakai tombol eksplisit; BI2-35 mencatat F-002. **B** → BI2-32/34 DEFERRED sampai UI diperbaiki. **C** → perlu perubahan UI dan persetujuan cakupan. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O6 — Tidak ada kontrol pagination di Pelanggan & Wilayah

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O6** |
| 2 | Masalah / ketidakpastian | Halaman Pelanggan dan Wilayah mengirim parameter `page`, tetapi tidak memiliki kontrol pagination. Penguji tidak dapat berpindah halaman lewat UI. Ini temuan F-003. |
| 3 | Kondisi implementasi aktual (kode) | `dashboard/src/views/BI/V2/Customers/Index.vue:28` (`page = ref(1)`), `:99,104` mengirim `page` ke `customers()`/`mappingReviews()`. `dashboard/src/views/BI/V2/Regions/Index.vue:29,64` sama. Tidak ada komponen `Pagination` pada kedua file. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | Keputusan **Q-02/Q-26** mengatur master pelanggan & review pemetaan; **Q-27/Q-35** mengatur master wilayah. Tidak ada keputusan yang mensyaratkan pagination UI; backend menerima `page`. |
| 5 | Pilihan keputusan yang tersedia | **A.** Terima kondisi aktual; uji data yang tampil di halaman 1 dan catat F-003. **B.** Perbaiki UI pagination sebelum pengujian (di luar tahap ini). **C.** Uji pagination lewat API saja. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A** atau **C** sebagai tambahan. **Teknis:** parameter `page` dapat dibuktikan lewat API tanpa mengubah UI. **Bisnis:** jumlah data master pada DB testing kecil, jadi tidak ada risiko kehilangan verifikasi; temuan tetap tercatat. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-29/30 PASS berdasarkan data halaman pertama; F-003 masuk log. **B** → BI2-29/30 DEFERRED sampai UI diperbaiki. **C** → bukti API ditambahkan tanpa mengubah 69 skenario. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O7 — Pencarian pembayaran mengabaikan teks non-numerik

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O7** |
| 2 | Masalah / ketidakpastian | Kolom pencarian pembayaran hanya diterapkan bila input berupa digit; teks non-numerik diabaikan sehingga daftar tidak terfilter. Perlu konfirmasi apakah disengaja. Ini temuan F-004. |
| 3 | Kondisi implementasi aktual (kode) | `dashboard/src/views/BI/V2/Payments/Index.vue:94`: `id_pesanan: /^\d+$/.test(search.value.trim()) ? Number(search.value.trim()) : undefined`. Tidak ada fallback pencarian lain. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | Keputusan **Q-09.5** mewajibkan riwayat percobaan dapat ditelusuri; **Q-08** mengatur verifikasi. Tidak ada keputusan yang membatasi pencarian hanya pada ID numerik. Spesifikasi BI tidak menetapkan format kolom pencarian UI. |
| 5 | Pilihan keputusan yang tersedia | **A.** Terima sebagai keterbatasan tahap ini; catat F-004 dan uji filter numerik saja. **B.** Perbaiki pencarian teks di luar tahap ini. **C.** Anggap sebagai bug yang menahan BI2-25. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** filter numerik berfungsi dan mencakup ID pesanan/attempt; perbaikan memerlukan perubahan UI. **Bisnis:** keterbatasan pencarian tidak mengubah angka keuangan; cukup dicatat dalam berita acara. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-25 menguji pencarian numerik; BI2-35 mencatat F-004. **B/C** → BI2-25 DEFERRED atau FAIL sampai perbaikan. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O8 — Endpoint KPI mandiri & `/orders`, `/tasks` yang tidak dikonsumsi UI

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O8** |
| 2 | Masalah / ketidakpastian | Rencana menyebut endpoint KPI mandiri dan `/orders`, `/tasks` "tidak dipakai halaman BI V2". Pemeriksaan menunjukkan KPI **justru dipakai** oleh service, sehingga pertanyaan perlu dikoreksi: yang tidak dikonsumsi adalah `/orders` dan `/tasks`. |
| 3 | Kondisi implementasi aktual (kode) | `dashboard/src/services/bi-v2.ts:558-564` memanggil `/kpi/definitions`, `/kpi`, `/kpi/{code}`; `backend/routes/api/v2/kpi.php:8-16` mendaftarkannya. `backend/routes/api/v2/orders.php:8-22` dan `logistics.php:7-28` mendaftarkan `/orders` dan `/tasks`, tetapi tidak ada panggilan keduanya di `bi-v2.ts` maupun halaman BI V2. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | Kontrak `docs/bi/BI_V2_INTERNAL_CONTRACT.md` menetapkan KPI dan laporan sebagai permukaan BI; **Q-01/Q-30** mengatur definisi KPI. Tidak ada keputusan yang mewajibkan pengujian endpoint mandiri di luar konsumsi UI. |
| 5 | Pilihan keputusan yang tersedia | **A.** KPI mandiri diuji lewat dashboard/laporan (sudah dikonsumsi); `/orders`,`/tasks` cukup smoke test opsional. **B.** Uji semua endpoint mandiri secara terpisah. **C.** Kecualikan `/orders`,`/tasks` dari cakupan. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** KPI sudah terbukti lewat BI2-04/06; smoke test `/orders`,`/tasks` murah dan menutup risiko route mati. **Bisnis:** menghindari duplikasi bukti tanpa mengurangi jaminan bahwa endpoint tidak rusak. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-04/06 mencatat bukti KPI; smoke `/orders`,`/tasks` dicatat sebagai tambahan tanpa mengubah 69 skenario. **B** → perlu penambahan langkah (persetujuan perubahan checklist). **C** → route tidak diuji; risiko tidak terdeteksi dicatat. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O9 — Nilai bukti & `verified_amount` untuk refund `expired_funds`

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O9** |
| 2 | Masalah / ketidakpastian | Refund kelas `expired_funds` mewajibkan `evidence_type`, `evidence_reference`, `evidence_detail`, dan verifikasi Owner dengan `verified_amount > 0` sebelum `pay()`. Nilai resmi untuk data demo belum tersedia, sehingga BI2-14/27 tidak bisa dijalankan. |
| 3 | Kondisi implementasi aktual (kode) | `docs/bi/BI_V2_INTERNAL_CONTRACT.md:100` mencatat kewajiban tersebut; `pay()` mencatat `paid_at` UTC. `backend/app/Services/V2/Refund/RefundService.php` menolak approval tanpa verifikasi. Rencana BI2-14/27 menandai prasyarat `[EXT]`. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:9.1-9.3` (Draft) mengatur refund 100%; keputusan **Q-07/Q-16** (refund pembayaran diterima, bukan nilai nota), **Q-31** (`jenis_refund = expired_funds`, dikecualikan plafon, tetap butuh approval Owner), **Q-33** (`paid_at`, F-12 boleh negatif), dan detail **Q-09.5** (dana attempt kedaluwarsa default refund) mengikat. |
| 5 | Pilihan keputusan yang tersedia | **A.** Owner menetapkan nilai uji: tiga field bukti + `verified_amount` yang sama dengan dana attempt kedaluwarsa. **B.** Gunakan nilai generik uji yang diusulkan agent (mis. `bukti_transfer`, referensi unik, detail) dengan persetujuan tertulis. **C.** Tunda skenario refund `expired_funds`. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**, dengan **B** sebagai alternatif bila Owner delegasi. **Teknis:** `verified_amount` harus sama persis dengan dana yang benar-benar diterima agar F-12/F-11 rekonsiliasi. **Bisnis:** bukti adalah syarat audit; agent tidak boleh mengarang referensi nota/transfer. |
| 7 | Dampak tiap pilihan terhadap skenario | **A/B** → BI2-12/14/27 dapat dijalankan; F-04/F-12 diverifikasi. **C** → BI2-14/27 DEFERRED dan gate rekonsiliasi tidak terpenuhi. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O10 — Berkas master wilayah yang boleh diimpor

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O10** |
| 2 | Masalah / ketidakpastian | BI2-30 memerlukan import master wilayah, tetapi berkas resmi dan sumbernya belum ditentukan. Agent tidak boleh mengarang path atau data. |
| 3 | Kondisi implementasi aktual (kode) | `dashboard/src/views/BI/V2/Regions/Index.vue:271-275` menyediakan input JSON untuk import dengan struktur `[{"code","nama","level","parent_code"}]`; `:148` menyatakan rantai provinsi → kota/kabupaten → kecamatan wajib, desa opsional. Master belum tersedia di DB testing. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md:7` (Draft) belum mengatur wilayah. Keputusan **Q-18** (wilayah sampai kecamatan/kota) dan **Q-27** (master lokal dari Kemendagri/BIG, pembaruan terkontrol) serta **Q-35** (desa opsional) mengikat. Backfill dilarang dalam tahap ini. |
| 5 | Pilihan keputusan yang tersedia | **A.** Owner memberikan berkas JSON resmi + sumbernya untuk DB testing. **B.** Gunakan data wilayah minimal buatan uji yang disetujui Owner (bukan backfill produksi). **C.** Tunda BI2-30 bagian import. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**; **B** bila berkas resmi belum tersedia. **Teknis:** struktur import sudah jelas; yang kurang hanya sumber data. **Bisnis:** Q-27 melarang bergantung pada API eksternal saat runtime; data uji harus memiliki provenance yang tercatat. |
| 7 | Dampak tiap pilihan terhadap skenario | **A/B** → BI2-30 dapat menguji import, nested parent, dan duplikat. **C** → BI2-30 sebagian DEFERRED; filter/view wilayah tetap diuji. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O11 — Metode jam terkontrol untuk expiry & kohort M+1

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O11** |
| 2 | Masalah / ketidakpastian | Pasangan Q-C8. Expiry 1 jam dan kohort M+1 memerlukan jam yang dapat diatur. Tanpa metode yang disetujui, BI2-16 dan BI2-26 tidak reproducible. |
| 3 | Kondisi implementasi aktual (kode) | `BiClock` (`docs/bi/BI_V2_INTERNAL_CONTRACT.md:46`) testable via `Carbon::setTestNow()`. `PaymentAttemptService.php:657-669` memakai `order.created_at` untuk attempt pertama dan `now()` untuk retry. Kohort M+1 memakai `customer_id` + first valid order (**Q-32**). |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | Keputusan **Q-09/Q-09.5** (jendela 1 jam), **Q-32** (observation window M+1, `Belum final` bila belum lengkap), **Q-30** (cohort). `docs/prd/prd-2.0.md:14.1` Draft tidak mengatur manipulasi jam. |
| 5 | Pilihan keputusan yang tersedia | **A.** Izinkan `Carbon::setTestNow()` di testing untuk kedua skenario. **B.** Izinkan untuk expiry saja; kohort M+1 memakai data dua periode yang sudah ada. **C.** Tidak ada jam terkontrol; skenario DEFERRED. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** satu mekanisme jam membuat expiry dan kohort dapat diulang dengan bukti `test_clock`. **Bisnis:** menghindari menunggu 1 jam nyata atau satu bulan kalender selama pengujian. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-16/26 dieksekusi penuh. **B** → BI2-16 bergantung ketersediaan data dua periode; bila tidak ada → DEFERRED. **C** → keduanya DEFERRED. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O12 — Multi-baris order vs PRD 2.0 masih draft

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O12** |
| 2 | Masalah / ketidakpastian | RPT-05 dan CORE-06 mengasumsikan satu pesanan dapat memuat beberapa layanan, tetapi `docs/prd/prd-2.0.md:4.4` masih menyatakan satu layanan = satu nota dan status dokumen adalah Draft. Perlu keputusan mana yang menjadi acuan uji. |
| 3 | Kondisi implementasi aktual (kode) | `backend/app/Services/V2/Order/OrderService.php:149-165` menyimpan detail per baris, `subtotal`, `diskon`, dan alokasi diskon per layanan. `StoreOrderRequest` V2 menerima array detail. `docs/prd/prd-2.0.md:12` berstatus **Draft kebutuhan bisnis**; `:4.4` belum direvisi. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | Keputusan final **Q-03** (satu pesanan beberapa layanan; BI per baris), **Q-14/Q-15/Q-29** (alokasi diskon proporsional, presisi penuh, sisa pembulatan). **P-01**, **P-07**, **P-08** disetujui Owner sebagai dasar revisi PRD; `BI_AUDIT_DECISION_LOG.md:43,223` menegaskan PRD resmi belum diubah dan hasil revisi wajib ditinjau Owner. |
| 5 | Pilihan keputusan yang tersedia | **A.** Pakai Q-03/P-01 sebagai acuan uji V2; PRD draft dicatat perlu revisi. **B.** Tunggu PRD 2.0 direvisi/disetujui sebelum menguji multi-baris. **C.** Uji satu layanan per nota sesuai PRD lama (V2 multi-baris di luar cakupan). |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** implementasi dan automated test sudah mengikuti Q-03/Q-29; menunggu revisi PRD tidak menambah bukti teknis. **Bisnis:** keputusan Owner bersifat final dan lebih baru daripada teks draft; yang perlu ditindaklanjuti adalah penyelarasan dokumen, bukan perilaku uji. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → CORE-06 dan BI2-13 dijalankan dengan 3 baris + alokasi diskon; selisih satu sen = FAIL. **B** → CORE-06/BI2-13 DEFERRED sampai PRD disetujui. **C** → perlu persetujuan perubahan 69 skenario dan BUKTI multi-baris hilang. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O13 — Angka resmi rute (62/61) dan KPI (95/94)

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O13** |
| 2 | Masalah / ketidakpastian | Dokumen saling bertentangan: 62 vs 61 rute V2 dan 95 vs 94 KPI. Ekspektasi BI2-04/08 bergantung angka resmi; rencana sementara memakai 62/95. |
| 3 | Kondisi implementasi aktual (kode) | `docs/api-docs/v2/README.md:20`: 62 rute, selisihnya adalah `POST /expenses/{expense}/correct`. `docs/bi/BI_V2_FINAL_REPORT.md:16,41,212`: 61 rute (historis). `docs/bi/BI_KPI_METADATA_AUDIT.md:11` dan `docs/bi/BI_V2_REMEDIATION_ADDENDUM_2026-11-29.md:51`: 95 KPI; `BI_V2_FINAL_REPORT.md:35`: 94 KPI. `KpiDefinitions.php` adalah sumber definisi runtime. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/prd/prd-2.0.md` Draft tidak menetapkan jumlah endpoint/KPI. Keputusan **Q-01/Q-30**, **P-08/P-17** mengatur definisi KPI, bukan jumlah. `BI_KPI_METADATA_AUDIT.md` dan UAT-15 (`BI_UAT_RESULT.md:86`) membuktikan 95 definisi pada baseline lama. |
| 5 | Pilihan keputusan yang tersedia | **A.** Tetapkan **62 rute** dan **95 KPI** sebagai angka resmi `a3fabce`; 61/94 adalah catatan historis. **B.** Tetapkan 61/94 dan anggap `correct`/satu KPI baru di luar cakupan. **C.** Hitung ulang dari `route:list` + `KpiDefinitions.php` saat eksekusi dan pakai hasil runtime sebagai angka resmi. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**, dengan verifikasi runtime sesuai **C**. **Teknis:** 62 dapat dibuktikan dengan `route:list --path=api/v2`; 95 dapat dibuktikan dari endpoint `/kpi/definitions`. **Bisnis:** angka lama boleh tetap menjadi arsip, tetapi tidak boleh dipakai sebagai kriteria PASS pada branch baru. |
| 7 | Dampak tiap pilihan terhadap skenario | **A/C** → BI2-04/08 memakai 95/62 dan mencatat bukti runtime. **B** → BI2-04/08 kemungkinan FAIL walau perilaku benar; perlu penjelasan tertulis tentang pengecualian endpoint/KPI. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O14 — Penggunaan data `UAT-` historis pada BI V2

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O14** |
| 2 | Masalah / ketidakpastian | Pasangan Q-C10: fixture `UAT-ORDER-01..04`, `UAT-TASK-01/02`, dan nominal historis berisiko mencemari KPI `amount_applied`, refund, dan kohort. |
| 3 | Kondisi implementasi aktual (kode) | Rencana BI V2 Bagian 2.1 mewajibkan suffix `UAT-BI2-*`. `docs/bi/BI_V2_INTERNAL_CONTRACT.md:134` menetapkan basis `amount_applied`, Asia/Jakarta, exclude void/soft-deleted. Tracker Bagian 5 menyimpan snapshot agregat untuk rekonsiliasi delta. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | **Q-28** (void tidak masuk KPI aktif), **Q-26** (data ambigu tidak digabung otomatis), **Q-30/Q-32** (kohort dari first valid order). `docs/prd/prd-2.0.md:19` Draft menuntut konsistensi data. |
| 5 | Pilihan keputusan yang tersedia | **A.** Semua data BI V2 baru memakai suffix unik; fixture historis tidak dipakai. **B.** Fixture historis dipakai dengan rekonsiliasi delta penuh. **C.** Campuran sesuai fase. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A** (sama dengan Q-C10). **Teknis:** suffix unik memungkinkan isolasi agregat dan mencegah double count pada RPT-01/05/06/23. **Bisnis:** angkaOwner harus dapat dipercaya; fixture lama sudah terikat UAT sebelumnya. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-05/12/14/23 dapat direkonsiliasi dengan delta. **B/C** → risiko FAIL pada paritas summary/detail dan perlu daftar entitas historis tertulis. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O15 — Kesiapan direktori tmp & kuota untuk 140 ekspor

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O15** |
| 2 | Masalah / ketidakpastian | Gate BI2-32 memerlukan 140 permintaan ekspor (14 laporan × 5 periode × 2 format). Tidak dikonfirmasi apakah direktori tmp writable/kuota cukup, dan siapa yang boleh melakukan simulasi kegagalan tulis. OPS-05 masih terbuka. |
| 3 | Kondisi implementasi aktual (kode) | `docs/bi/BI_V2_PRODUCTION_READINESS_2026-11-29.md` dan `BI_FINAL_OPERATIONAL_GAP_CLOSURE_2026-11-29.md:125` mencatat risiko `ZipArchive`/tmp quota dan perlunya cleanup. `docs/bi/BI_V2_BACKFILL_PREPARATION_2026-11-29.md` menyebut sisa `bi-xlsx-*` di tmp. Format CSV tidak termasuk kontrak. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | Keputusan **Q-25/P-10** mewajibkan PDF + XLSX untuk semua laporan/periode. `docs/prd/prd-2.0.md:14.4` Draft mengatur ekspor. Tidak ada keputusan yang menetapkan siapa boleh mengubah izin tmp atau mensimulasikan kegagalan. |
| 5 | Pilihan keputusan yang tersedia | **A.** Ops/Owner mengonfirmasi tmp writable & kuota; simulasi gagal tulis dilakukan oleh ops dengan izin tertulis. **B.** Anggap lingkungan siap; BI2-34 dilakukan hanya dengan format invalid/permission denial. **C.** Tunda BI2-32/34 sampai konfirmasi. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** 140 file XLSX/PDF memerlukan ruang dan izin; kegagalan tulis harus dibedakan dari bug aplikasi. **Bisnis:** ekspor adalah komitmen Q-25; gate 140/140 tidak boleh dilewati tanpa bukti lingkungan. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-32/34 dapat dieksekusi penuh dengan bukti kapasitas. **B** → BI2-34 partial; simulasi gagal tulis dicatat tidak tersedia. **C** → BI2-32/34 DEFERRED dan kriteria keluar #3 tidak terpenuhi. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O16 — Filter lanjutan audit hanya tersedia di API

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O16** |
| 2 | Masalah / ketidakpastian | Backend audit mendukung filter lanjutan (`entity_type`, `action`, `actor_id`, status), tetapi UI hanya menyediakan seksi/tab terbatas. Perlu keputusan apakah pengujian boleh langsung ke API. |
| 3 | Kondisi implementasi aktual (kode) | `dashboard/src/views/BI/V2/Audit/Index.vue:14,26-28` hanya mendefinisikan `AuditSection` (all/payment-attempts/expense-status/refunds/void). Endpoint audit V2 menerima parameter lanjutan sesuai kontrak `BI_V2_INTERNAL_CONTRACT.md` dan `BiAuditService`. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | **Q-28** (audit void tetap tersedia), **Q-31/Q-33** (jejak refund dan `paid_at`), **Q-12.5** (riwayat status expense). Tidak ada keputusan yang membatasi bukti audit pada UI saja. |
| 5 | Pilihan keputusan yang tersedia | **A.** Uji filter lanjutan lewat API sebagai tambahan BI2-31. **B.** Hanya uji lima seksi yang tersedia di UI. **C.** Tunda filter lanjutan sampai UI dibuat. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**. **Teknis:** backend sudah mendukung; menambahkan panggilan API tidak mengubah 69 skenario. **Bisnis:** audit adalah kontrol keuangan; kemampuan filter oleh aktor/waktu penting untuk pembuktian. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-31 mencatat bukti API + UI. **B** → cakupan audit lebih sempit; temuan keterbatasan UI dicatat. **C** → bagian filter DEFERRED. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O17 — Perbandingan dengan angka UAT historis

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O17** |
| 2 | Masalah / ketidakpastian | UAT historis mencatat 509 langkah, 140 ekspor, dan 75 request matriks. Tidak jelas apakah hasil `a3fabce` harus dibandingkan dengan angka tersebut atau hanya dengan kondisi branch ini. |
| 3 | Kondisi implementasi aktual (kode) | Tracker menyimpan 69 skenario dan matriks 140 sel, semua `NR`. Tidak ada mekanisme otomatis yang memetakan 509 langkah lama ke 69 skenario baru. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | `docs/bi/BI_UAT_RESULT.md` adalah bukti baseline lama. `docs/prd/prd-2.0.md` Draft tidak menetapkan metrik perbandingan. Q-O1 menentukan apakah baseline lama berlaku. |
| 5 | Pilihan keputusan yang tersedia | **A.** Bandingkan hanya dengan kondisi `a3fabce` + snapshot DB testing. **B.** Sertakan tabel deviasi terhadap 509/140/75 dengan penjelasan. **C.** Pakai angka historis sebagai target minimum. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**, dengan **B** sebagai lampiran opsional bila Owner ingin traceability. **Teknis:** 69 skenario baru tidak sama dengan 509 langkah lama; perbandingan langsung berisiko salah hitung. **Bisnis:** bukti harus berasal dari eksekusi nyata pada branch yang akan dipakai. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → ringkasan akhir memakai tracker ini saja. **B** → perlu kolom deviasi tambahan (tidak mengubah 69 skenario). **C** → kriteria keluar berubah dan perlu persetujuan tertulis. |
| 8 | Status | **NON-BLOCKING** |
| 9 | Keputusan Owner |  |

### Q-O18 — Konflik scheduler kode vs dokumentasi (BI V2)

| # | Field | Isi |
|---|---|---|
| 1 | ID pertanyaan | **Q-O18** |
| 2 | Masalah / ketidakpastian | Pasangan Q-C6: `backend/bootstrap/app.php:26-31` mendaftarkan `bi:payments:expire-due` tiap 5 menit, tetapi `docs/api-docs/v2/README.md:59` dan `BI_V2_PRODUCTION_READINESS_2026-11-29.md:123-126` menyatakan tidak ada scheduler/queue. Perlu keputusan kondisi testing dan apakah OS cron aktif. |
| 3 | Kondisi implementasi aktual (kode) | Sama seperti Q-C6: registrasi `Schedule` ada; `routes/console.php` hanya `inspire`; endpoint manual `expire-due` tersedia; expiry pertama dihitung dari `order.created_at` (`PaymentAttemptService.php:657-669`), retry dari `now()`. |
| 4 | Acuan PRD 2.0 & keputusan Owner terdahulu | **Q-09/Q-09.5** mengatur 1 jam + retry; **P-11** dasar revisi PRD. `BI_V2_PRODUCTION_READINESS...:126` menyatakan menambahkan cron/queue adalah keputusan baru yang belum diambil Owner; `:251` menunggu Owner. |
| 5 | Pilihan keputusan yang tersedia | **A.** Testing manual-saja; panggil `expire-due` eksplisit. **B.** Konfirmasi `schedule:run` aktif dan uji expiry otomatis. **C.** Tunda BI2-26/Q-C6 sampai konfirmasi ops. |
| 6 | Rekomendasi agent + alasan teknis & bisnis | **A**, dengan F-005/F-006 sebagai temuan dokumentasi. **Teknis:** registrasi schedule tidak sama dengan proses cron berjalan; manual invocation dapat dibuktikan. **Bisnis:** tidak ada persetujuan untuk mengaktifkan cron produksi, jadi ekspektasi otomatis tidak boleh diandaikan. |
| 7 | Dampak tiap pilihan terhadap skenario | **A** → BI2-26/CORE-21 memanggil endpoint manual; status scheduler dicatat. **B** → perlu akses ops + bukti `schedule:run`; expiry otomatis diharapkan ≤5 menit. **C** → BI2-26/CORE-21 DEFERRED. |
| 8 | Status | **BLOCKING** |
| 9 | Keputusan Owner |  |

---

## 4. Temuan terpisah (bukan keputusan Owner)

Temuan berikut sudah jelas dari kode/dokumen dan **tidak** diminta sebagai jawaban Owner pada sheet ini. Owner hanya menentukan tindak lanjut/scope; mengisi kolom keputusan pada Bagian 2–3 tidak otomatis menyetujui perbaikan.

| ID temuan | Bukti kode/dokumen | Deskripsi | Severity awal | Dampak pengujian |
|---|---|---|---|---|
| F-001 | `dashboard/src/components/layout/app-layout/sidebar/data.ts:39-40` vs `dashboard/src/router/index.ts:339-345` | Menu **Proses Laundry** menuju `/laundry-process` yang tidak punya route → 404. | Minor/Medium (tergantung Q-C2) | CORE-09 mencatat 404; proses tetap diuji lewat detail pesanan. |
| F-002 | `dashboard/src/views/BI/V2/Exports/Index.vue:27,137-157` | Selector format tidak memengaruhi tombol unduh; format dipilih eksplisit oleh tombol. | Minor | BI2-32 memakai tombol PDF/XLSX eksplisit. |
| F-003 | `dashboard/src/views/BI/V2/Customers/Index.vue:28,99,104`; `Regions/Index.vue:29,64` | Parameter `page` dikirim tetapi tidak ada kontrol pagination di UI. | Minor | BI2-29/30 hanya melihat halaman pertama; API dapat melengkapi bukti. |
| F-004 | `dashboard/src/views/BI/V2/Payments/Index.vue:94` | Pencarian teks non-numerik diabaikan. | Minor | BI2-25 menguji filter numerik; pencarian teks dicatat sebagai keterbatasan. |
| F-005 | `backend/bootstrap/app.php:26-31` vs `docs/api-docs/v2/README.md:59` dan `docs/bi/BI_V2_PRODUCTION_READINESS_2026-11-29.md:123-126,251` | Dokumen menyatakan tidak ada scheduler/queue, tetapi kode mendaftarkan `expire-due` tiap 5 menit. | Medium | Q-C6/Q-O18 harus menetapkan ekspektasi manual vs otomatis. |
| F-006 | `PaymentAttemptService.php:657-669` vs `docs/api-docs/v2/README.md:59` dan `BI_V2_PRODUCTION_READINESS...:125` | Dokumen menyebut jendela "sejak attempt dibuat"/"per attempt"; kode memakai `order.created_at` untuk attempt pertama dan `now()` untuk retry sesuai Q-09/Q-09.5. | Medium | CORE-21/22 dan BI2-26 harus memakai `test_clock` + bukti `expires_at`, bukan interpretasi dokumen. |
| F-007 | `dashboard/src/views/BI/V2/Audit/Index.vue:14,26-28` vs filter backend `entity_type`/`action`/`actor_id`/status | UI audit hanya menawarkan lima seksi; filter lanjutan tidak tersedia di UI. | Minor | Q-O16 menentukan apakah filter diuji lewat API. |
| F-008 | `docs/test-accounts.md:31-79` vs `RolePermissionSeeder.php:67-141` dan `2026_11_29_000006...:13-35` | Matriks role V1 pada dokumen sudah usang dibanding seeder/migrasi. | Medium | Q-C1/Q-O3 menentukan ekspektasi; dokumen tidak diubah dalam tahap ini. |

---

## 5. Ringkasan untuk Owner — **BLOCKING terlebih dahulu**

### 5.1 BLOCKING (17 pertanyaan)

| ID | Rekomendasi agent | Alasan singkat |
|---|---|---|
| Q-C1 | **A** — ekspektasi = permission DB testing aktual (`Seeder` + `000006` + `000003`); `docs/test-accounts.md` dicatat usang (F-008). | DB hasil migrasi adalah baseline uji; Q-08/Q-12.5 sudah memberi Admin wewenang keuangan/verifikasi. |
| Q-C3 | **A** — dual kontrak: V1 regresi permisif, V2 ketat sesuai Q-04/Q-05. | Kode sudah konsisten; Q-36 mempertahankan status legacy read-only. |
| Q-C4 | **A** — V2 pakai Q-23/Q-34; auto-complete V1 dicatat sebagai perilaku legacy. | Keputusan final sudah mengikat V2; mengubah V1 di luar tahap ini. |
| Q-C6 | **A** — testing manual-saja via `expire-due`; scheduler tidak diasumsikan aktif. | `Schedule` tanpa `schedule:run` tidak berjalan; dokumen produksi melarang asumsi cron. |
| Q-C7 | **A** — abaikan file landingpage lokal; minta nilai `LANDING_API_KEY` dari Owner. | Baseline = `a3fabce`; kunci rahasia tidak boleh ditebak. |
| Q-C8 | **A** — izinkan `setTestNow()` + akun/override uji di DB testing, dicatat & dikembalikan lewat API. | Expiry 1 jam dan DENY override tidak dapat dibuktikan tanpa jam/akun uji. |
| Q-C12 | **A** — V1 hard delete, V2 void/soft delete sesuai Q-21/Q-28. | Pemisahan versi sudah diimplementasikan; risiko hard delete dicatat, bukan otomatis FAIL. |
| Q-O1 | **A** — jalankan ulang seluruh 69 skenario di `a3fabce`. | Sign-off pada `6802ace` tidak berlaku untuk commit baru. |
| Q-O2 | **A** — berikan URL testing & buat akun negatif `UAT-*`. | 401 vs 403 perlu dibedakan dengan token yang benar-benar tidak berizin. |
| Q-O3 | **A** — matriks `000003` + `000006` sebagai ekspektasi BI V2. | Sesuai Q-08/Q-09.4/Q-31 dan seluruh route V2. |
| Q-O9 | **A** — Owner menetapkan field bukti + `verified_amount` = dana attempt kedaluwarsa. | Q-31 mewajibkan bukti & approval; agent tidak boleh mengarang referensi. |
| Q-O10 | **A** (atau B dengan data uji disetujui) — berikan berkas master wilayah + sumber. | Q-27 mewajibkan master lokal bersumber resmi; jangan mengarang path. |
| Q-O11 | **A** — izinkan `Carbon::setTestNow()` untuk expiry & kohort M+1. | Membuat skenario reproducible tanpa menunggu 1 jam/satu bulan. |
| Q-O12 | **A** — pakai Q-03/P-01 untuk multi-baris; PRD draft ditindaklanjuti terpisah. | Keputusan Owner final lebih baru daripada teks draft PRD 2.0. |
| Q-O13 | **A** + verifikasi runtime — 62 rute dan 95 KPI sebagai angka resmi `a3fabce`. | Dapat dibuktikan dari `route:list` dan `/kpi/definitions`; 61/94 adalah arsip. |
| Q-O15 | **A** — konfirmasi tmp writable/kuota; ops yang boleh simulasi gagal tulis. | Gate 140/140 ekspor bergantung lingkungan, bukan hanya kode. |
| Q-O18 | **A** — manual-saja di testing; catat F-005/F-006. | Sama dengan Q-C6; tidak ada persetujuan mengaktifkan cron. |

### 5.2 NON-BLOCKING (13 pertanyaan)

| ID | Rekomendasi agent | Alasan singkat |
|---|---|---|
| Q-C2 | **A** — catat F-001; uji proses lewat detail pesanan. | Tautan mati jelas, tetapi alur laundry tetap teruji. |
| Q-C5 | **A** — minimum 5 kg sebagai aturan legacy V1 saja. | Tidak ada aturan berat minimum di PRD 2.0 maupun keputusan Owner. |
| Q-C9 | **A** — kecualikan WAHA dari cakupan manual tahap ini. | Service gagal diam-diam tanpa kredensial; integrasi eksternal di luar batasan. |
| Q-C10 | **A** — suffix unik untuk semua entitas uji. | Isolasi agregat & pencegahan double counting. |
| Q-C11 | **A** — Core: regresi V1 + integrasi minimum; V2 mandiri di BI2. | Menghindari duplikasi bukti tanpa mengurangi cakupan. |
| Q-O4 | **A/C** — API tetap UTC `Z`; perbaiki/klarifikasi subtitle `Asia/Jakarta`. | Kontrak `:17` mengikat API; tampilan adalah pekerjaan terpisah. |
| Q-O5 | **A** — tombol PDF/XLSX eksplisit dipakai; F-002 dicatat. | Kedua format tetap tersedia untuk 140 permintaan. |
| Q-O6 | **A/C** — uji halaman pertama, lengkapi bukti pagination lewat API; F-003 dicatat. | Backend menerima `page`; UI tidak menghalangi verifikasi data utama. |
| Q-O7 | **A** — uji filter numerik; F-004 dicatat. | Tidak mengubah angka keuangan; perbaikan UI di luar tahap ini. |
| Q-O8 | **A** — KPI mandiri sudah teruji lewat dashboard; smoke `/orders`,`/tasks` opsional. | Premis perlu dikoreksi: `/kpi` justru dikonsumsi `bi-v2.ts`. |
| Q-O14 | **A** — suffix unik `UAT-BI2-*`, sama dengan Q-C10. | Kohort & paritas KPI lebih aman dengan data terisolasi. |
| Q-O16 | **A** — uji filter lanjutan lewat API sebagai tambahan BI2-31. | Backend sudah mendukung; audit adalah kontrol keuangan. |
| Q-O17 | **A** — bandingkan hanya dengan kondisi `a3fabce`; angka historis opsional. | 69 skenario tidak sepadan dengan 509 langkah lama. |

---

## 6. Langkah berikutnya setelah Owner menjawab

1. Salin jawaban Owner ke kolom **9. Keputusan Owner** pada masing-masing pertanyaan; untuk pasangan yang saling terkait, cantumkan ID pasangannya.
2. Untuk setiap **BLOCKING** yang jawabannya mengubah ekspektasi, perbarui kolom "Keputusan Owner" pada tracker **tanpa mengubah 69 skenario**. Bila jawaban mengharuskan penambahan/penghapusan skenario, minta persetujuan terpisah.
3. Untuk temuan F-001..F-008, buat entri pada `docs/testing/MANUAL_TEST_EXECUTION_TRACKER.md` Bagian 7 dengan severity final sesuai keputusan Owner. Perbaikan kode/UI/PRD tetap memerlukan tugas terpisah.
4. Mulai eksekusi **hanya** setelah prasyarat BLOCKING terpenuhi dan snapshot data awal tersimpan. Core terlebih dahulu, baru BI V2.
5. Tetap berlaku: tidak ada migrasi/backfill/deployment di luar cakupan yang disetujui, tidak ada API V3/payment gateway, tidak ada reset/clean/force push/stash deletion/merge, dan tidak ada klaim PASS sebelum eksekusi dibuktikan. Pengecualian satu-satunya adalah reset `laundry_phase1_test` sesuai `AUTH-P1-DB-RESET` pada Bagian 7, dan itu pun baru boleh terjadi setelah konfirmasi akhir Owner untuk eksekusi.

---

## 7. Otorisasi operasional Owner — `AUTH-P1-DB-RESET`

Dicatat sesuai instruksi Owner **"OWNER DECISION — PHASE 1 DATABASE RESET AUTHORIZATION"** (29 Nov 2026). Ini **bukan** salah satu dari 30 pertanyaan Q-C/Q-O dan **bukan** izin untuk memulai pengujian.

| # | Field | Isi |
|---|---|---|
| 1 | ID otorisasi | `AUTH-P1-DB-RESET` |
| 2 | Keputusan Owner | Reset `laundry_phase1_test`: **DISETUJUI** |
| 3 | Alasan Owner | Database tersebut khusus testing |
| 4 | Cakupan yang diizinkan | **Hanya** `mysql/laundry_phase1_test`. Dilarang menyentuh `laundry`, `laundry_test`, `app_laundry_test`, `rumahce5_rumahcerdas`, atau skema lain; dilarang meng-override `DB_DATABASE`; `BiTestDatabaseGuardProvider` tetap aktif |
| 5 | Risiko yang disetujui | `RefreshDatabase` akan mereset/melaku migrate ulang dan menghapus isi `laundry_phase1_test` pada awal suite automated |
| 6 | Yang **belum** disetujui | Eksekusi PHASE 1; automated test; manual UAT; migrasi/seeder/backfill manual; deployment; merge; cleanup; perubahan kode/PRD; penambahan 20 skenario ke baseline 69 |
| 7 | Status | **DITERIMA sebagai prasyarat teknis**. Eksekusi masih **BELUM DIIZINKAN**; **konfirmasi akhir Owner wajib** sebelum perintah apa pun dijalankan |
| 8 | Dampak pada sheet ini | Tidak mengisi kolom 30 pertanyaan; 17 BLOCKING tetap belum dijawab; baseline 69 tidak berubah |
| 9 | Bukti | Pesan Owner pada sesi kerja ini; ringkasan juga tercatat di `docs/testing/results/PHASE_1_START_READINESS.md` Bagian 0 |

**Belum ada jawaban Owner untuk 30 pertanyaan Q-C1..Q-O18 yang tercatat.** Satu otorisasi operasional (`AUTH-P1-DB-RESET`) telah dicatat di Bagian 7; bukan izin eksekusi dan tidak mengubah 69 skenario.
