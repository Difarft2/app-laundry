# Rencana Pengujian Manual — Core (V1 + alur integrasi V2)

**Status dokumen:** DRAFT — **belum dijalankan**. Tidak ada skenario di bawah yang boleh ditandai PASS sebelum dieksekusi dan dibuktikan.

| Atribut | Nilai |
|---|---|
| Branch | `feature/bi-v2-core-integration` |
| Commit yang diaudit | `a3fabce` |
| Urutan eksekusi | **Core ini terlebih dahulu**, baru `BI_V2_MANUAL_TEST_PLAN.md` |
| Sumber utama | `backend/routes/api.php`, `backend/routes/api/v2/*.php`, `backend/app/Http/Controllers/Api/V1/**`, `backend/app/Services/V2/**`, `backend/app/Models/**`, `backend/database/migrations/2026_11_29_*`, `backend/database/seeders/RolePermissionSeeder.php`, `backend/database/seeders/AdminUserSeeder.php`, `dashboard/src/router/index.ts`, `dashboard/src/views/{Orders,Courier,Payments,Dashboard}/**`, `docs/prd/prd-1.0.md`, `docs/api-docs/v2/README.md`, `docs/test-accounts.md`, `docs/bi/BI_V2_INTERNAL_CONTRACT.md`, `docs/bi/BI_AUDIT_DECISION_LOG.md`, `docs/bi/BI_V2_OWNER_DECISIONS.md` |
| Lingkungan | **Hanya** `APP_ENV=testing` + `mysql/laundry_phase1_test` yang sudah diotorisasi |

> **Catatan integritas branch:** pohon kerja memiliki perubahan lokal yang **bukan** bagian dari `a3fabce`: `landingpage/server/api/delivery-requests.post.ts` (perubahan `useRuntimeConfig(event)` → `useRuntimeConfig()`) serta `AUDIT_REPORT.md`, `AUDIT_REPORT_ADDITIONAL.md`, `docs/review/`. Perubahan tersebut **tidak diubah** oleh penyusunan dokumen ini dan **tidak** dianggap sebagai baseline implementasi yang diuji. Lihat pertanyaan Q-C7.

> **Catatan otoritas:** dokumen ini tidak mengubah PRD, keputusan Owner, kode aplikasi, atau status deployment. Automated test `148/148` dan build/type-check PASS yang disebut dalam konteks **bukan** pengganti eksekusi manual di sini.

---

## 1. Konvensi

Setiap skenario memuat: ID, fitur/tujuan, role, prasyarat & data demo, langkah berurutan, hasil aktual yang diharapkan, kriteria PASS/FAIL, dan bukti.

**Jenis:** `Normal` · `Validasi` · `Permission` · `Kegagalan` · `Pembatalan` · `Khusus`.

| Tag | Arti |
|---|---|
| `[EXT]` | Butuh konfigurasi/akses eksternal yang belum terkonfirmasi; jangan dijalankan sebelum Owner menjawab. |
| `[BLOKIR]` | Butuh persiapan tambahan (jam terkontrol, berkas bukti, akun/data uji). |
| `[OWNER]` | Ekspektasinya masih bertentangan dengan dokumen/kode; minta keputusan, jangan pilih interpretasi sendiri. |

**PASS/FAIL global:**

- **PASS**: semua langkah sesuai hasil yang diharapkan, tanpa temuan Blocker/Major, bukti lengkap.
- **FAIL**: penyimpangan perilaku, angka uang salah, aktor salah, permission bypass, atau Kontrak V2 dilanggar.
- **DEFERRED**: prasyarat `[EXT]`/`[BLOKIR]` belum ada; **tidak** dihitung PASS.
- **Blocker**: alur inti rusak, duplikasi pembayaran/pengeluaran, uang/refund salah, atau privilege escalation → hentikan skenario.
- **Major**: status/riwayat/audit tidak sesuai kontrak atau data bocor lintas role.
- **Minor**: kosmetik/label; dicatat, bukan otomatis FAIL.

**Envelope:** V1 mengikuti pola respons yang sudah ada; V2 wajib `{success,message,data}` / `{success,message,errors}` dengan `401/403/404/422`, header `X-Request-Id`, dan timestamp ISO 8601 UTC berakhir `Z` (V2 saja). Tidak boleh ada HTML error pada endpoint API.

---

## 2. Prasyarat eksekusi Core

| ID | Prasyarat | Verifikasi | Status |
|---|---|---|---|
| PRE-C01 | HEAD `a3fabce`, branch benar, tidak ada perubahan implementasi oleh penguji | `git status --short --branch`, `git rev-parse --short HEAD` | `[ ]` |
| PRE-C02 | Backend testing aktif, `APP_ENV=testing`, DB `mysql/laundry_phase1_test`; guard menolak DB lain | Jika ragu, **jangan jalankan perintah** | `[ ]` |
| PRE-C03 | Migrasi `2026_11_28_*` dan `2026_11_29_000001..000008` sudah `Ran` di DB testing | `migrate:status --env=testing` (DB testing saja) | `[ ]` |
| PRE-C04 | Akun seeded tersedia: `owner@owner.com`, `admin@admin.com`, `karyawan@karyawan.com`, `kurir@kurir.com` (password testing lokal lihat `docs/test-accounts.md`, tidak dicatat di sini) | `GET /api/v1/auth/me`; logout/login setelah perubahan permission | `[ ]` |
| PRE-C05 | Master dasar ada: layanan (termasuk `Cuci Basah`, `Kering Saja`), waktu layanan, metode `tunai`/`transfer_bank`/`qris` | `GET /api/v1/services`, `/service-times`, `/payment-methods` | `[ ]` |
| PRE-C06 | Kategori pengeluaran V2, wilayah, customer, attempt, refund, task **tidak** di-seed default; harus dibuat uji jika diperlukan | Cek DB testing / endpoint V2 | `[ ]` |
| PRE-C07 | Jam uji bisa dikontrol; catat `test_clock` per skenario | Konfirmasi Owner (Q-C6/Q-C8) | `[ ]` `[BLOKIR]` |
| PRE-C08 | Snapshot awal: jumlah order, pembayaran, pengeluaran, task, refund, customer, audit trail | Simpan di tracker sebelum skenario apa pun | `[ ]` |
| PRE-C09 | Berkas bukti serah terima / nota pengeluaran / bukti refund tersedia di testing | Konfirmasi Owner | `[ ]` `[EXT]` |
| PRE-C10 | Kunci bersama landing page (`landing.key`) diketahui untuk skenario publik | Konfirmasi Owner; **jangan** menebak nilai | `[ ]` `[EXT]` |
| PRE-C11 | Konfigurasi WhatsApp/WAHA (jika akan diuji) diketahui; `WahaService` diam-diam return false saat konfigurasi belum lengkap | Konfirmasi Owner apakah notifikasi masuk cakupan | `[ ]` `[EXT]` |

### 2.1 Anti-pencemaran data demo

1. Awali semua entitas baru dengan `UAT-CORE-<TANGGAL>-<RUN>-<NOMOR>`. **Jangan** pakai ulang `UAT-ORDER-01..04`, `UAT-TASK-01/02`, atau nominal historis `61.200`, `40.000`, `60.000`, `25.000`, `15.000`.
2. Gunakan nomor telepon `0813xxxxxxx` yang sengaja tidak aktif; jangan nomor pelanggan nyata.
3. Satu `customer_id` unik per skenario; jangan memakai nomor telepon sebagai kunci pengganti.
4. Jangan hard delete/reset/clean/reseed untuk membersihkan data uji. Void/batalkan lewat API dan simpan sebagai bukti.
5. Sebelum/sesudah tiap skenario, catat agregat terkait dan verifikasi **delta** hanya berasal dari entitas skenario.
6. Pembayaran gagal, attempt expired, refund void, expense void, task gagal, dan order batal harus tetap ada di audit, tetapi **tidak** boleh menambah pendapatan/pengeluaran aktif.
7. Jika angka agregat tidak kembali ke ekspektasi setelah dikurangi data uji → **FAIL: potensi double counting/pencemaran**, hentikan dan laporkan.

---

## 3. Indeks skenario

| ID | Fitur | Jenis | Role utama | Catatan |
|---|---|---|---|---|
| CORE-01 | Login, `/auth/me`, dashboard per role | Normal/Permission | 4 role | — |
| CORE-02 | Master layanan & waktu layanan | Normal/Permission/Validasi | Admin/Karyawan/Owner | — |
| CORE-03 | Metode pembayaran & pengaturan aplikasi | Normal/Permission/Validasi | Admin | — |
| CORE-04 | Pengguna & persetujuan akun | Normal/Permission | Admin/Owner | `[OWNER]` matriks |
| CORE-05 | Pemesanan V1 & aturan 5 kg | Normal/Validasi | Karyawan | `[OWNER]` |
| CORE-06 | Pemesanan V2 multi-baris & diskon | Normal/Khusus | Karyawan/Admin/Owner | `[OWNER]` PRD |
| CORE-07 | Detail/struk/lookup & antrean | Normal | Karyawan/Admin | — |
| CORE-08 | Transisi status V1 vs V2 | Validasi/Khusus | Karyawan/Owner | `[OWNER]` |
| CORE-09 | Proses laundry & scan QR | Normal/Permission | Karyawan | `[OWNER]` menu 404 |
| CORE-10 | Penyelesaian pesanan & aktor | Khusus/Validasi | Kurir/Karyawan | `[OWNER]` |
| CORE-11 | Pembatalan/void pesanan | Pembatalan/Permission | Owner/Karyawan | — |
| CORE-12 | Tugas antar-jemput internal & landing | Normal/Validasi | Admin/Karyawan | `[EXT]` landing key |
| CORE-13 | Verifikasi/tolak landing | Normal/Permission | Karyawan/Admin/Owner | — |
| CORE-14 | Penugasan kurir | Normal/Validasi/Permission | Owner/Admin/Karyawan | — |
| CORE-15 | Kurir terima & update status task | Normal/Validasi | Kurir | — |
| CORE-16 | Link order & expense otomatis | Khusus | Karyawan/Kurir/Admin | — |
| CORE-17 | Void task & independensi biaya | Pembatalan/Khusus | Owner/Admin | — |
| CORE-18 | Transisi task invalid & akses task orang lain | Kegagalan/Permission | Kurir/Karyawan | — |
| CORE-19 | Pembayaran V1 & riwayat | Normal/Permission | Karyawan/Admin/Owner | — |
| CORE-20 | Tunai V2: nominal & idempotensi | Normal/Validasi | Karyawan | — |
| CORE-21 | Non-tunai V2: pending/verify/reject/expire/reopen | Permission/Kegagalan | Karyawan/Admin/Owner | `[OWNER]` scheduler |
| CORE-22 | Retry attempt & anti double count | Khusus | Karyawan/Admin | — |
| CORE-23 | Pembayaran pada order batal | Pembatalan/Validasi | Karyawan/Owner | — |
| CORE-24 | Pengeluaran V1 & hard delete | Normal/Permission | Owner/Admin | `[OWNER]` matriks |
| CORE-25 | Pengeluaran V2 manual & duplikat | Normal/Validasi | Admin/Owner | — |
| CORE-26 | Expense otomatis & anti-duplikasi | Khusus | Kurir/Admin | — |
| CORE-27 | Koreksi/void expense & flag one-way | Pembatalan/Permission | Owner/Admin | — |
| CORE-28 | Role permission V1 & penolakan `bi.*` | Permission/Validasi | Admin/Owner | — |
| CORE-29 | User permission override GRANT/DENY | Khusus/Permission | Admin | `[BLOKIR]` |
| CORE-30 | Boundary V1/V2 & status legacy | Khusus | Owner/Admin | — |
| CORE-31 | Error envelope & timestamp V2 | Kegagalan | Owner/guest | — |
| CORE-32 | Landing request & tracking publik | Normal/Kegagalan | Klien landing | `[EXT]` |
| CORE-33 | State UI Core (loading/error/empty) | Kegagalan | Karyawan/Admin | — |
| CORE-34 | Regresi dashboard V1 per role | Normal | 4 role | — |

---

## 4. Skenario detail

### A. Akun, master data, dan dashboard V1

#### CORE-01 — Login, profil, dan dashboard per role
- **Fitur / tujuan:** Autentikasi berfungsi dan dashboard V1 menampilkan data sesuai role.
- **Jenis / role:** Normal + Permission — Owner, Admin, Karyawan, Kurir.
- **Prasyarat & data demo:** PRE-C01..PRE-C05; data transaksi uji minimal satu order, satu pembayaran, satu task.
- **Langkah:**
  1. `POST /api/v1/auth/login` untuk tiap akun; simpan token.
  2. `GET /api/v1/auth/me`; cocokkan role & permission.
  3. `GET /api/v1/dashboard` dengan token tiap role.
  4. Buka halaman dashboard di browser dan bandingkan widget dengan respons API.
- **Hasil aktual yang diharapkan:** Login sukses; `me` mengembalikan role/permission yang benar; dashboard 200 untuk keempat role; widget mengikuti role (Owner: pendapatan/pengeluaran/aktivitas; Admin: mode monitoring; Karyawan: aksi operasional & antrean; Kurir: hanya tugas antar-jemput).
- **Kriteria PASS/FAIL:** PASS jika keempat role sesuai. FAIL jika widget lintas role tampil atau `403` pada role yang seharusnya punya `dashboard.view`.
- **Bukti:** Response login/me/dashboard per role, screenshot dashboard per role.

#### CORE-02 — Master layanan & waktu layanan
- **Fitur / tujuan:** CRUD layanan dan waktu layanan serta estimasi sesuai permission.
- **Jenis / role:** Normal + Permission + Validasi — Admin, Karyawan, Owner, Kurir.
- **Prasyarat & data demo:** PRE-C05; nama layanan unik `UAT-CORE-02-LAYANAN`.
- **Langkah:**
  1. Admin/Karyawan buat layanan uji via `POST /api/v1/services`.
  2. Tambahkan waktu layanan `POST /api/v1/service-times`; periksa `estimasi_min_jam`/`estimasi_max_jam`.
  3. Update & lihat detail; coba duplikat nama dan estimasi negatif.
  4. Owner & Kurir coba `POST /api/v1/services` → `403`.
  5. Nonaktifkan layanan uji; pastikan tidak bisa dipakai pesanan baru.
- **Hasil aktual yang diharapkan:** Role dengan `services.*`/`service-times.*` dapat mengelola; duplikat/invalid ditolak; Owner/Kurir ditolak; layanan nonaktif tidak muncul di pilihan order.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika role tanpa izin bisa menulis atau layanan nonaktif masih bisa dipesan.
- **Bukti:** Response CRUD, error validasi, screenshot form, ID layanan/waktu.

#### CORE-03 — Metode pembayaran & pengaturan aplikasi
- **Fitur / tujuan:** Master metode pembayaran dan branding aplikasi dapat dikelola hanya oleh role berizin.
- **Jenis / role:** Normal + Permission + Validasi — Admin, Owner, Karyawan.
- **Prasyarat & data demo:** PRE-C05; kode metode uji `UAT-CORE-03`; nilai `nama_app`, `versi`, `nomor_laundry`.
- **Langkah:**
  1. Admin buat/update/nonaktifkan metode uji via `/api/v1/payment-methods`; coba kode `transfer` (kode lama yang tidak sesuai kontrak `tunai`/`transfer_bank`/`qris`).
  2. Karyawan/Owner coba membuat metode → `403`.
  3. Admin ubah pengaturan via `PUT /api/v1/settings` dan unggah logo.
  4. Owner/Karyawan coba `PUT /api/v1/settings` → `403`; semua role tetap bisa `GET /api/v1/settings`.
- **Hasil aktual yang diharapkan:** Hanya `payment-methods.*` dan `settings.manage` yang dapat menulis; kode metode sesuai daftar yang disetujui; branding terbaca publik.
- **Kriteria PASS/FAIL:** PASS jika batasan tegak. FAIL jika kode `transfer` diterima sebagai metode sah atau role tanpa izin bisa mengubah.
- **Bukti:** Response API, error `403/422`, screenshot pengaturan.

#### CORE-04 — Manajemen pengguna & persetujuan
- **Fitur / tujuan:** Pengguna dapat dibuat/diperbarui/disetujui sesuai permission.
- **Jenis / role:** Normal + Permission — Admin, Owner, Karyawan. **`[OWNER]`** matriks V1 bentrok dengan `docs/test-accounts.md`.
- **Prasyarat & data demo:** PRE-C04; akun uji `UAT-CORE-04@laundry.test` dengan role `karyawan`. **`[BLOKIR]`** persetujuan Owner untuk membuat akun uji di DB testing.
- **Langkah:**
  1. Admin/Owner `POST /api/v1/users` untuk akun uji.
  2. Lihat detail, update data, ubah status, reset password.
  3. Coba `PATCH /api/v1/users/{id}/approve` sesuai status yang disyaratkan.
  4. Karyawan coba membuat pengguna → `403`.
  5. Hapus akun uji jika diizinkan; atau tandai nonaktif (jangan hard delete data transaksi).
- **Hasil aktual yang diharapkan:** Permission `users.*` mengatur akses; akun uji tidak bisa login sebelum disetujui bila alur itu berlaku; role tanpa izin ditolak.
- **Kriteria PASS/FAIL:** PASS jika sesuai matriks yang **ditetapkan Owner** (Q-C1). FAIL jika ada akses di luar matriks tersebut.
- **Bukti:** Response API, ID user uji, screenshot daftar pengguna, keputusan Owner Q-C1.

### B. Pemesanan, antrean, proses laundry, penyelesaian, pembatalan

#### CORE-05 — Pemesanan V1 & aturan minimum 5 kg
- **Fitur / tujuan:** Karyawan dapat membuat pesanan V1 dengan validasi berlaku, termasuk aturan minimal 5 kg untuk layanan tertentu.
- **Jenis / role:** Normal + Validasi — Karyawan; negatif Owner/Admin/Kurir. **`[OWNER]`** aturan 5 kg hanya ada di V1.
- **Prasyarat & data demo:** PRE-C05; layanan `Cuci Basah` dan `Kering Saja`; pelanggan uji `UAT-CORE-05`.
- **Langkah:**
  1. Karyawan `POST /api/v1/orders` dengan satu layanan reguler, quantity valid, nama & telepon lengkap.
  2. Coba `Cuci Basah` dengan quantity 4 kg → harus ditolak; ulangi dengan 5 kg → sukses.
  3. Coba tanpa nama/telepon, tanpa detail, quantity 0.
  4. Owner/Admin/Kurir coba membuat order → `403`.
  5. Periksa `estimasi_selesai` dihitung dari durasi terlama & `tanggal_masuk`.
- **Hasil aktual yang diharapkan:** Hanya Karyawan dengan `orders.create` yang bisa membuat; validasi 5 kg berlaku untuk dua layanan tersebut; estimasi konsisten dengan preview.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika aturan 5 kg tidak berlaku di V1 atau role lain bisa membuat order.
- **Bukti:** Response sukses/`422`/`403`, request body, ID order, `estimasi_selesai`.

#### CORE-06 — Pemesanan V2 multi-baris, diskon, wilayah, fulfillment
- **Fitur / tujuan:** Alur pemesanan V2 mendukung beberapa baris layanan, alokasi diskon presisi, wilayah, dan `fulfillment_type`.
- **Jenis / role:** Normal + Khusus — Karyawan, Admin (role pembuat menunggu Q-C1/Q-O3); **`[OWNER]`** konflik PRD 2.0 vs Q-03/P-01.
- **Prasyarat & data demo:** Tiga layanan aktif dengan sen; diskon persen 10% dan diskon nominal; wilayah aktif `UAT-PROV-A → UAT-KOTA-A1 → UAT-KEC-A11`; `fulfillment_type` salah satu `delivery|dropoff|pickup_outlet`.
- **Langkah:**
  1. `POST /api/v2/orders` dengan 3 baris layanan, subtotal sen, diskon 10%.
  2. Periksa `discount_allocations`: jumlah alokasi = diskon order, deterministik largest-remainder.
  3. Coba diskon persen > 100 dan diskon nominal > subtotal → `422`.
  4. Coba layanan nonaktif, quantity 0, `fulfillment_type` invalid, rantai wilayah tidak cocok → `422`.
  5. Coba mengirim `pembayaran.parent_attempt_id` saat create → harus dilarang.
  6. Cek status awal `menunggu`.
- **Hasil aktual yang diharapkan:** Order multi-baris dibuat; alokasi presisi tanpa pembulatan ganda; validasi menolak semua input invalid; status awal `menunggu`.
- **Kriteria PASS/FAIL:** PASS jika poin 1–6 benar. FAIL jika alokasi selisih satu sen, parent attempt bisa disuntik, atau status awal bukan `menunggu`.
- **Bukti:** Response order, `discount_allocations`, request body, error `422`, ID order.

#### CORE-07 — Detail pesanan, struk, lookup, dan antrean
- **Fitur / tujuan:** Informasi pesanan dan antrean dapat dilihat tanpa mengubah data.
- **Jenis / role:** Normal — Karyawan, Admin, Owner; negatif Kurir.
- **Prasyarat & data demo:** Order dari CORE-05/CORE-06 pada beberapa status.
- **Langkah:**
  1. `GET /api/v1/orders`, `/lookup`, `/{id}`, `/{id}/receipt`.
  2. `GET /api/v2/orders`, `/{id}` untuk order yang sama.
  3. Buka dashboard Karyawan; periksa widget antrean/LaundryQueue.
  4. Kurir coba mengakses daftar order V1/V2 → `403`.
- **Hasil aktual yang diharapkan:** Data terbaca untuk role berizin; struk menampilkan total & pembayaran yang benar; antrean V1 adalah daftar status terbaru (bukan nomor tiket persisten); Kurir ditolak.
- **Kriteria PASS/FAIL:** PASS jika empat poin sesuai. FAIL jika antrean dianggap punya nomor tetap yang tidak ada di implementasi atau Kurir bisa melihat order.
- **Bukti:** Screenshot daftar/detail/struk, response API, catatan urutan antrean.

#### CORE-08 — Transisi status V1 versus V2
- **Fitur / tujuan:** Membandingkan perilaku status: V1 permisif, V2 memaksa alur `menunggu → diproses → finishing → selesai`.
- **Jenis / role:** Validasi + Khusus — Karyawan, Owner; **`[OWNER]`** konfirmasi mana yang dipakai sebagai acuan regresi.
- **Prasyarat & data demo:** Dua order uji identik (satu untuk V1, satu untuk V2).
- **Langkah:**
  1. V1: `PATCH /api/v1/orders/{id}/status` dari `menunggu` langsung ke `finishing` dan ke `siap_diambil`; catat hasil.
  2. V1: coba mengubah status `selesai`/`dibatalkan` → harus ditolak.
  3. V2: `POST /api/v2/orders/{id}/status` dari `menunggu` ke `diproses`, `finishing`, `siap_diambil`, `selesai` sesuai aturan.
  4. V2: coba lompat `menunggu → selesai` dan status legacy `proses_laundry` → `422`.
- **Hasil aktual yang diharapkan:** V1 mengizinkan target mana pun kecuali sama/terminal; V1 memperlakukan `siap_diambil` sebagai status utama; V2 menolak lompatan, `siap_diambil` menjadi `sub_status` dari `finishing`, dan status legacy ditolak.
- **Kriteria PASS/FAIL:** PASS jika perbedaan tercatat dan sesuai kode/kontrak. FAIL jika V2 menerima status legacy atau alur V1 berubah.
- **Bukti:** Response tiap transisi, status sebelum/sesudah, `sub_status`, keputusan Owner Q-C3.

#### CORE-09 — Proses laundry (scan QR / status proses)
- **Fitur / tujuan:** Proses laundry dapat dijalankan oleh Karyawan melalui perubahan status pesanan.
- **Jenis / role:** Normal + Permission — Karyawan; negatif Owner/Admin/Kurir. **`[OWNER]`** menu sidebar `Proses Laundry` mengarah ke `/laundry-process`, yang tidak memiliki route dan jatuh ke halaman 404.
- **Prasyarat & data demo:** Order V2 pada status `diproses`; kode QR/kode pesanan uji.
- **Langkah:**
  1. Buka detail pesanan; periksa panel **Proses laundry** pada `dashboard/src/views/Orders/Show.vue`.
  2. Lakukan scan/ubah status ke `finishing`, lalu `siap_diambil`.
  3. Coba aksi yang sama dengan Owner/Admin/Kurir → `403` atau tombol tidak tampil.
  4. Klik menu sidebar **Proses Laundry**; catat apakah menuju 404.
  5. Periksa riwayat aktivitas proses di dashboard Karyawan.
- **Hasil aktual yang diharapkan:** Karyawan dapat mengubah status; aktor tercatat; panel proses menampilkan status terkini; perilaku menu 404 dicatat apa adanya dan ditanyakan ke Owner (Q-C2).
- **Kriteria PASS/FAIL:** PASS jika aksi status benar dan temuan 404 dicatat + dikonfirmasi. FAIL jika role tanpa izin bisa mengubah status atau temuan 404 dianggap PASS tanpa keputusan.
- **Bukti:** Screenshot panel & menu, response `403/422`, ID order, catatan Q-C2.

#### CORE-10 — Penyelesaian pesanan & aktor
- **Fitur / tujuan:** Penyelesaian memerlukan bukti serah terima & nama penerima, dengan aktor sesuai `fulfillment_type`.
- **Jenis / role:** Khusus + Validasi — Kurir (`delivery`), Karyawan/Admin/Owner (`dropoff`/`pickup_outlet`). **`[OWNER]`** konflik dengan auto-complete V1 via task `pengantaran selesai`.
- **Prasyarat & data demo:** Order V2 status `finishing`; bukti `UAT-CORE-10-BUKTI`; nama penerima uji. **`[EXT]`** berkas bukti.
- **Langkah:**
  1. `POST /api/v2/orders/{id}/complete` tanpa `bukti_serah_terima`/`nama_penerima` → `422`.
  2. Untuk order `delivery`, selesaikan sebagai Kurir → sukses; sebagai Karyawan → `403`.
  3. Untuk order `dropoff`, selesaikan sebagai Karyawan → sukses; sebagai Kurir → `403`.
  4. Coba completion saat status masih `diproses` → `422`.
  5. Bandingkan dengan V1: selesaikan task `pengantaran` → apakah order otomatis `selesai`.
  6. Periksa `completed_by`, `completed_at`, `tanggal_selesai`.
- **Hasil aktual yang diharapkan:** V2 memaksa bukti & penerima, status harus `finishing`, aktor berasal dari user terautentikasi (bukan body); V1 auto-complete dicatat sebagai perilaku terpisah sesuai keputusan Owner.
- **Kriteria PASS/FAIL:** PASS jika kelima poin V2 benar dan perbedaan V1 tercatat. FAIL jika aktor bisa disuntik dari body atau completion tanpa bukti diterima V2.
- **Bukti:** Response `422/403`, order sebelum/sesudah, `completed_by`, bukti serah terima, keputusan Q-C4.

#### CORE-11 — Pembatalan/void pesanan
- **Fitur / tujuan:** Pembatalan hanya pada status `menunggu` (V2) dan tercatat sebagai void, bukan hard delete.
- **Jenis / role:** Pembatalan + Permission — Owner/Karyawan; negatif Kurir.
- **Prasyarat & data demo:** Order V2 `menunggu`; order V2 `diproses`; order V1 `menunggu`.
- **Langkah:**
  1. V2: `POST /api/v2/orders/{id}/status` dengan `status=dibatalkan` pada order `menunggu` → sukses.
  2. V2: ulangi pada order `diproses` → `422`.
  3. V2: `POST /api/v2/orders/{id}/void` dengan alasan → `void_at/by/reason` terisi, baris tetap ada.
  4. Void dua kali → ditolak.
  5. V1: ubah status ke `dibatalkan`; periksa apakah pembayaran tetap tersimpan.
  6. Kurir coba membatalkan → `403`.
- **Hasil aktual yang diharapkan:** Pembatalan hanya dari `menunggu`; void bersifat soft-delete dengan audit; baris keuangan tetap ada; V1 pembatalan tidak menghapus pembayaran.
- **Kriteria PASS/FAIL:** PASS jika keenam poin sesuai. FAIL jika void menghapus data keuangan atau status `diproses` bisa dibatalkan di V2.
- **Bukti:** Response API, `void_at/by/reason`, query DB sebelum/sesudah, audit trail.

### C. Penugasan dan antar-jemput

#### CORE-12 — Tugas antar-jemput internal & permintaan landing
- **Fitur / tujuan:** Tugas internal dan permintaan dari landing page dapat dibuat dengan validasi yang benar.
- **Jenis / role:** Normal + Validasi — Admin/Karyawan; klien landing. **`[EXT]`** `landing.key`.
- **Prasyarat & data demo:** Order internal uji; referensi landing `UAT-CORE-12-LANDING`; alamat lengkap; kunci bersama landing. `[BLOKIR]` konfirmasi apakah perubahan lokal pada `landingpage/server/api/delivery-requests.post.ts` termasuk cakupan (Q-C7).
- **Langkah:**
  1. `POST /api/v2/logistics/tasks` dengan `sumber=internal`, `id_pesanan` valid.
  2. `POST /api/v2/logistics/tasks` dengan `sumber=landing`, `landing_reference` tanpa verifikasi.
  3. Coba internal tanpa `id_pesanan`, landing tanpa `landing_reference`, alamat kosong → `422`.
  4. `POST /api/v1/landing/delivery-requests` dengan header kunci benar; ulangi dengan kunci salah → `401/403`.
- **Hasil aktual yang diharapkan:** Task internal mulai `menunggu`/`ditugaskan`; task landing mulai `menunggu_verifikasi`; validasi menolak input incomplete; endpoint landing publik hanya menerima kunci sah & throttle berlaku.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika task landing langsung bisa ditugaskan tanpa verifikasi atau kunci salah diterima.
- **Bukti:** Response API, header request, ID task, status awal, catatan Q-C7.

#### CORE-13 — Verifikasi / tolak permintaan landing
- **Fitur / tujuan:** Permintaan landing hanya dapat diverifikasi/ditolak oleh role berizin sebelum ditugaskan.
- **Jenis / role:** Normal + Permission — Karyawan, Admin, Owner; negatif Kurir.
- **Prasyarat & data demo:** Task landing `menunggu_verifikasi` dari CORE-12.
- **Langkah:**
  1. Karyawan/Admin/Owner `PATCH /api/v1/delivery-tasks/{id}/verify` → status `menunggu`.
  2. Task lain: `PATCH .../reject` → status `gagal`.
  3. Kurir mencoba verify → `403`.
  4. Coba verify dua kali → ditolak.
- **Hasil aktual yang diharapkan:** Verifikasi memindahkan ke `menunggu`; penolakan ke `gagal`; hanya pemegang `delivery.verify` yang bisa; audit tercatat.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika Kurir bisa verifikasi atau status ganda terjadi.
- **Bukti:** Response API, status sebelum/sesudah, ID task, audit.

#### CORE-14 — Penugasan kurir
- **Fitur / tujuan:** Penugasan hanya untuk task yang eligible dan kurir berrole `kurir`.
- **Jenis / role:** Normal + Validasi + Permission — Owner/Admin/Karyawan; negatif Kurir.
- **Prasyarat & data demo:** Task `menunggu` (internal), task landing terverifikasi, task landing belum terverifikasi, akun kurir `UAT-KURIR-01`.
- **Langkah:**
  1. `PATCH /api/v1/delivery-tasks/{id}/assign` dengan `id_kurir` valid → `ditugaskan`.
  2. Coba assign task landing belum terverifikasi → `422/409`.
  3. Coba assign user bukan role `kurir` → `422`.
  4. Coba assign task yang sudah `selesai`/`gagal` → ditolak.
  5. Kurir coba assign → `403`.
- **Hasil aktual yang diharapkan:** Hanya task `menunggu|ditugaskan` dengan kurir valid dan landing terverifikasi yang bisa ditugaskan.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika kurir bukan role kurir diterima atau landing belum verifikasi bisa ditugaskan.
- **Bukti:** Response API, daftar kurir, status task, ID user.

#### CORE-15 — Kurir menerima tugas & memperbarui status
- **Fitur / tujuan:** Kurir dapat menjalankan transisi antar-jemput yang valid sesuai jenis task.
- **Jenis / role:** Normal + Validasi — Kurir; negatif Karyawan untuk task orang lain.
- **Prasyarat & data demo:** Task `ditugaskan` untuk `UAT-KURIR-01`; task lain untuk kurir berbeda.
- **Langkah:**
  1. `PATCH /api/v1/delivery-tasks/{id}/accept` → status `menuju_lokasi`.
  2. Untuk `penjemputan`: `menuju_lokasi → barang_diambil → menuju_laundry → pakaian_sampai_laundry → selesai`.
  3. Untuk `pengantaran`: `menuju_lokasi → barang_diantar → selesai`.
  4. Coba lompat `menuju_lokasi → selesai` → `422/409`.
  5. Karyawan/Kurir lain update task ini → `403`.
- **Hasil aktual yang diharapkan:** Transisi mengikuti peta `LogisticsService::TRANSITIONS`; hanya kurir penugas yang boleh update; `biaya_aktual` dapat dicatat saat selesai.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika transisi invalid diterima atau kurir lain bisa mengubah.
- **Bukti:** Response tiap transisi, status task, ID kurir, `biaya_aktual`.

#### CORE-16 — Link order ke task landing & biaya otomatis
- **Fitur / tujuan:** Task landing dapat dihubungkan ke order aktif dan memicu expense otomatis sekali saat selesai.
- **Jenis / role:** Khusus — Karyawan/Admin, Kurir.
- **Prasyarat & data demo:** Task landing terverifikasi; order aktif non-void; `biaya_aktual` 17.500 (nominal unik).
- **Langkah:**
  1. `POST /api/v2/logistics/tasks/{task}/link-order` dengan order valid; coba order void → `422`.
  2. Selesaikan task dengan `biaya_aktual`.
  3. Cek `GET /api/v2/expenses` → tepat satu expense otomatis dengan kunci `antar_jemput:<id>:biaya_aktual`.
  4. Ulangi status `selesai` → tidak ada expense kedua.
  5. Periksa kategori fallback & catatan audit bila kategori master belum tersedia.
- **Hasil aktual yang diharapkan:** Link hanya ke order aktif & terverifikasi; expense otomatis unik; tidak ada duplikasi; fallback kategori tercatat.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika dua expense dengan kunci sama muncul (Blocker).
- **Bukti:** Response link/status, daftar expense, duplicate key, audit fallback.

#### CORE-17 — Void task antar-jemput & independensi biaya
- **Fitur / tujuan:** Void task mengubah task menjadi `gagal`, tetapi tidak otomatis membatalkan expense (Q-12.5).
- **Jenis / role:** Pembatalan + Khusus — Owner/Admin; negatif Kurir.
- **Prasyarat & data demo:** Task selesai dengan expense otomatis dari CORE-16; satu task dengan biaya belum benar-benar dikeluarkan.
- **Langkah:**
  1. Owner/Admin `POST /api/v2/logistics/tasks/{id}/void` dengan alasan → status `gagal`.
  2. Periksa expense terkait tetap `berlaku` bila biaya sudah dikeluarkan & tidak dapat dikembalikan.
  3. Untuk biaya belum dikeluarkan, batalkan expense lewat `/expenses/{id}/status` dengan alasan.
  4. Kurir coba void → `403`.
  5. Cek audit: aktor, alasan, waktu, before/after.
- **Hasil aktual yang diharapkan:** Task `gagal`; status expense tidak berubah otomatis; pembatalan expense hanya bila biaya belum dikeluarkan; audit lengkap.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai Q-12.5. FAIL jika expense otomatis ikut batal atau flag dihapus tanpa koreksi.
- **Bukti:** Response void/status, expense sebelum/sesudah, audit, bukti biaya.

#### CORE-18 — Transisi task invalid & akses lintas kurir
- **Fitur / tujuan:** Kegagalan dan pembatasan akses pada tugas antar-jemput ditangani benar.
- **Jenis / role:** Kegagalan + Permission — Kurir, Karyawan, guest.
- **Prasyarat & data demo:** Task `ditugaskan`; token invalid; akun tanpa `delivery.view`.
- **Langkah:**
  1. Kirim status tidak dikenal → `422`.
  2. Update task tanpa token → `401`; token tanpa izin → `403`; ID tidak ada → `404`.
  3. Coba accept task yang sudah diterima → ditolak.
  4. Periksa respons bukan HTML, envelope JSON sesuai versi API yang dipakai.
- **Hasil aktual yang diharapkan:** Error status tepat, tidak ada perubahan data, JSON error.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika HTML error atau status berubah meski request ditolak.
- **Bukti:** Response error, status task sebelum/sesudah, Network log.

### D. Pembayaran

#### CORE-19 — Pembayaran V1 & riwayat
- **Fitur / tujuan:** Karyawan mencatat pembayaran V1; riwayat dapat dilihat sesuai role.
- **Jenis / role:** Normal + Permission — Karyawan, Admin, Owner; negatif Kurir.
- **Prasyarat & data demo:** Order V1 lunas sebagian; metode `tunai`, `transfer_bank`.
- **Langkah:**
  1. Karyawan `POST /api/v1/payments` dengan `jumlah_bayar` DP.
  2. Tambah pelunasan; periksa riwayat `GET /api/v1/payments`.
  3. Admin/Owner lihat riwayat; keduanya coba mencatat pembayaran → `403` sesuai matriks yang disetujui.
  4. Kurir coba melihat riwayat → `403`.
  5. Bandingkan `jumlah_bayar` V1 dengan `amount_applied` V2 untuk order yang sama.
- **Hasil aktual yang diharapkan:** Hanya pemegang `payments.create` yang mencatat; `jumlah_bayar` tetap dipakai V1; selisih semantics V1/V2 tercatat.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika Admin/Owner bisa mencatat pembayaran V1 tanpa persetujuan Owner (Q-C1).
- **Bukti:** Response API, daftar pembayaran, perbandingan `jumlah_bayar` vs `amount_applied`.

#### CORE-20 — Pembayaran tunai V2: nominal & idempotensi
- **Fitur / tujuan:** Tunai V2 langsung `berhasil` dengan pemisahan `amount_received`, `amount_applied`, `change_amount` dan idempotensi UUID.
- **Jenis / role:** Normal + Validasi — Karyawan; negatif Kurir.
- **Prasyarat & data demo:** Order V2 dengan tagihan 27.500; `idempotency_key` UUID unik uji.
- **Langkah:**
  1. `POST /api/v2/payments` tunai dengan `amount_received=30.000`, sengaja mengirim `change_amount` → `422` (dilarang dari body).
  2. Ulangi tanpa `change_amount` → `berhasil`, `amount_applied=27.500`, `change_amount=2.500` dihitung server.
  3. Ulangi request dengan UUID & payload sama → attempt yang sama dikembalikan (tidak duplikat).
  4. Ulangi UUID sama dengan payload beda → `409`.
  5. Kirim UUID bukan UUID → `422`; `parent_attempt_id` pada create → `422`.
- **Hasil aktual yang diharapkan:** Kalkulasi kembalian benar; idempotensi bekerja; kembalian bukan pendapatan; tidak ada dua attempt untuk payload identik.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika kembalian masuk `amount_applied` atau duplikat attempt muncul (Blocker).
- **Bukti:** Response attempt, UUID, angka nominal, query DB jumlah attempt.

#### CORE-21 — Pembayaran non-tunai V2: pending, verifikasi, expire, reopen
- **Fitur / tujuan:** Transfer/QRIS menunggu maksimal 1 jam, verifikasi hanya oleh role berizin, expired tidak bisa diverifikasi biasa.
- **Jenis / role:** Permission + Kegagalan — Karyawan, Admin, Owner; guest. **`[OWNER]`** konflik scheduler (lihat Q-C6).
- **Prasyarat & data demo:** Order V2; metode `transfer_bank`, `qris`; jam terkontrol. `[BLOKIR]` PRE-C07.
- **Langkah:**
  1. Karyawan membuat attempt transfer → status `menunggu`, `expires_at` = +1 jam dari attempt.
  2. Coba expire sebelum 1 jam → `409` dengan pesan penolakan.
  3. Karyawan coba verify → `403`; Admin/Owner verify → `berhasil`, `verified_at/by` terisi.
  4. Attempt lain dibiarkan lewat 1 jam; coba verify → `409` dan status `kedaluwarsa`.
  5. Panggil `POST /api/v2/payments/expire-due`; catat apakah scheduler juga berjalan tanpa panggilan manual.
  6. Admin coba `reopen` → `403`; Owner `reopen` dengan alasan → sukses, jendela baru 1 jam, `reopen_count` naik, audit ada.
- **Hasil aktual yang diharapkan:** Aturan 1 jam, verifikasi Owner/Admin, ekspirasi, dan reopen Owner-only sesuai Q-09/Q-09.5; status scheduler dicatat apa adanya.
- **Kriteria PASS/FAIL:** PASS jika keenam poin sesuai. FAIL jika expired bisa diverifikasi biasa, Karyawan verifikasi, atau Admin reopen.
- **Bukti:** Response tiap aksi, `expires_at`, `verified_at/by`, `reopen_count`, audit, `test_clock`.

#### CORE-22 — Retry attempt & anti double count
- **Fitur / tujuan:** Pembayaran ulang pada order yang sama tidak menghapus riwayat dan tidak menambah pendapatan ganda.
- **Jenis / role:** Khusus — Karyawan, Admin.
- **Prasyarat & data demo:** Order dengan attempt expired; UUID baru; `parent_attempt_id` internal.
- **Langkah:**
  1. `POST /api/v2/payments/{id}/retry` dengan payload sah, tanpa `id_pesanan`.
  2. Periksa attempt baru bertaut ke order yang sama, jendela 1 jam dihitung dari attempt baru.
  3. Verify attempt baru; hitung `amount_applied` terhadap sisa tagihan.
  4. Cek attempt lama tetap `kedaluwarsa` dan tidak ikut F-04/piutang.
  5. Coba retry untuk order `dibatalkan` → `422/409`.
- **Hasil aktual yang diharapkan:** Riwayat lengkap, tidak ada double counting, sisa tagihan berkurang tepat satu kali.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika attempt lama dihapus/ditulis ulang atau total pembayaran melebihi tagihan (Blocker).
- **Bukti:** Daftar attempt, timestamp, response verify, angka sisa tagihan.

#### CORE-23 — Pembayaran pada order batal
- **Fitur / tujuan:** Order batal/void tidak dapat menerima pembayaran baru.
- **Jenis / role:** Pembatalan + Validasi — Karyawan, Owner.
- **Prasyarat & data demo:** Order V2 yang sudah dibatalkan pada CORE-11; order dengan pembayaran tunai sudah diterima lalu dibatalkan.
- **Langkah:**
  1. Coba buat attempt baru pada order batal → `422`.
  2. Coba retry attempt pada order batal → `422/409`.
  3. Untuk order batal yang sudah dibayar, ajukan refund sesuai alur BI2-27; cek tidak ada pengurangan ganda F-04.
  4. Periksa status attempt lama tetap tercatat.
- **Hasil aktual yang diharapkan:** Tidak ada pembayaran baru; refund mengikuti Q-16; F-04 turun saat pembatalan, F-05 mencatat uang diterima, F-22/F-11/F-12 sesuai `paid_at`.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika attempt baru dibuat atau F-04 dipotong dua kali.
- **Bukti:** Response `422`, daftar attempt, refund, angka KPI terkait.

### E. Pengeluaran

#### CORE-24 — Pengeluaran V1 & hard delete
- **Fitur / tujuan:** Pengeluaran V1 dapat dicatat/diubah/dihapus permanen sesuai permission lama.
- **Jenis / role:** Normal + Permission — Owner, Admin, Karyawan, Kurir. **`[OWNER]`** seeder memberi `finance.manage` ke Owner **dan** Admin, sementara `docs/test-accounts.md` menyatakan hanya Owner.
- **Prasyarat & data demo:** Kategori/nama pengeluaran uji `UAT-CORE-24`; nominal unik 13.750.
- **Langkah:**
  1. `POST /api/v1/expenses` sebagai Owner; ulangi sebagai Admin; catat hasil.
  2. Karyawan/Kurir coba membuat → `403`.
  3. `PUT /api/v1/expenses/{id}`; `DELETE /api/v1/expenses/{id}`; verifikasi baris hilang permanen (hard delete).
  4. Bandingkan dengan V2 void: apakah data tetap ada di audit.
- **Hasil aktual yang diharapkan:** Perilaku mengikuti matriks yang ditetapkan Owner (Q-C1); V1 hard delete tetap terjadi; V2 soft-delete/void berbeda.
- **Kriteria PASS/FAIL:** PASS jika sesuai keputusan Owner. FAIL jika ada role di luar matriks bisa menulis atau hard delete berubah menjadi soft delete di V1.
- **Bukti:** Response API, query DB sebelum/sesudah, keputusan Q-C1.

#### CORE-25 — Pengeluaran V2 manual & duplikat
- **Fitur / tujuan:** Expense manual V2 memerlukan kategori aktif, nominal aktual, bukti untuk flag tertentu, dan menolak duplikat.
- **Jenis / role:** Normal + Validasi — Admin, Owner; negatif Karyawan/Kurir.
- **Prasyarat & data demo:** Kategori aktif `UAT-BIAYA-...`; dua expense dengan sumber identik; nominal unik 17.250 & 19.750.
- **Langkah:**
  1. Admin `POST /api/v2/expenses` dengan kategori aktif & bukti → `berlaku`.
  2. Coba kategori nonaktif/tidak ada, jumlah ≤ 0, tanggal invalid → `422`.
  3. Ajukan expense dengan sumber sama persis → duplikat ditolak (`409`) kecuali Owner dengan `override_duplicate` + alasan.
  4. Karyawan/Kurir coba membuat → `403`.
  5. Coba `biaya_benar_dikeluarkan=true` tanpa bukti dan `tidak_dapat_dikembalikan=true` tanpa flag pertama → `422`.
- **Hasil aktual yang diharapkan:** Nominal aktual, kategori aktif, duplikat terkendali, flag butuh bukti, role dibatasi.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika duplikat lolos tanpa override atau flag bisa diset tanpa bukti.
- **Bukti:** Response API, kategori, bukti, duplicate key, daftar expense.

#### CORE-26 — Expense otomatis & anti-duplikasi
- **Fitur / tujuan:** Expense dari task hanya dibuat sekali dan tidak bertambah saat task diulang.
- **Jenis / role:** Khusus — Kurir, Admin.
- **Prasyarat & data demo:** Task dengan `biaya_aktual` unik 23.250; kategori fallback belum tersedia (jika diuji).
- **Langkah:**
  1. Selesaikan task; hitung jumlah expense sebelum/sesudah.
  2. Periksa kunci `antar_jemput:<id>:biaya_aktual` hanya satu baris.
  3. Ulangi update status `selesai` → tidak ada baris baru.
  4. Jika kategori master tidak ada, periksa fallback `Biaya Operasional Penjemputan/Pengantaran` + catatan audit.
- **Hasil aktual yang diharapkan:** Tepat satu expense; fallback & audit tercatat; tidak ada duplikasi.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika ada dua baris dengan kunci sama (Blocker).
- **Bukti:** Response status, daftar expense, duplicate key, audit.

#### CORE-27 — Koreksi & void expense; flag one-way
- **Fitur / tujuan:** Flag biaya hanya bisa dibersihkan oleh Owner melalui koreksi berbukti; void membatasi kondisi tertentu.
- **Jenis / role:** Pembatalan + Permission — Owner, Admin; negatif Karyawan/Kurir.
- **Prasyarat & data demo:** Expense dengan `biaya_benar_dikeluarkan=true`; expense dengan `tidak_dapat_dikembalikan=true`; bukti koreksi unik. `[EXT]` berkas bukti.
- **Langkah:**
  1. Admin coba `POST /api/v2/expenses/{id}/correct` → `403`; Owner dengan alasan + bukti → sukses.
  2. Coba mengubah status ke `dibatalkan` saat flag biaya benar-benar dikeluarkan → ditolak.
  3. Coba void expense dengan kedua flag true → ditolak.
  4. Void expense tanpa flag tersebut dengan alasan → sukses; cek tetap di `audit/void`.
  5. Periksa `expense_status_histories`: before/after, actor, waktu, alasan.
- **Hasil aktual yang diharapkan:** Flag one-way & koreksi Owner-only; pembatalan/void sesuai Q-12.5; riwayat lengkap.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika flag bisa dihapus tanpa koreksi atau Admin bisa koreksi.
- **Bukti:** Response API, history, bukti, ID expense, audit void.

### F. Hak akses, boundary, dan kegagalan

#### CORE-28 — Role permission V1 & penolakan `bi.*`
- **Fitur / tujuan:** Endpoint V1 tidak boleh mengelola permission `bi.*`, dan perubahan role memengaruhi akses setelah login ulang.
- **Jenis / role:** Permission + Validasi — Admin, Owner, Karyawan.
- **Prasyarat & data demo:** `GET /api/v1/role-permission`, `/user-permission/{user}`; daftar permission V1 & V2.
- **Langkah:**
  1. Admin `GET /api/v1/role-permission`; pastikan daftar **tidak** memuat `bi.*`.
  2. `PUT /api/v1/role-permission/{role}` dengan menyertakan `bi.dashboard.view` → ditolak.
  3. `PUT /api/v1/user-permission/{user}` dengan `bi.finance.view` → ditolak.
  4. Ubah satu permission V1 non-`bi` pada role uji; logout/login; verifikasi akses berubah.
  5. Kembalikan perubahan permission ke nilai awal melalui endpoint yang sama (jangan reset DB).
- **Hasil aktual yang diharapkan:** `bi.*` tidak bisa dikelola lewat V1; daftar tidak bocor; perubahan V1 berlaku setelah cache di-reset/login ulang.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika `bi.*` bisa ditambahkan/diubah dari V1 (Blocker).
- **Bukti:** Response `422/403`, daftar permission sebelum/sesudah, bukti login ulang.

#### CORE-29 — User permission override GRANT/DENY
- **Fitur / tujuan:** Override pengguna dapat memberi/menolak permission secara eksplisit, dengan DENY menang.
- **Jenis / role:** Khusus + Permission — Admin; akun uji `UAT-CORE-04`. **`[BLOKIR]`** persetujuan pembuatan akun uji & hak mengubah override.
- **Prasyarat & data demo:** Akun uji dengan role `karyawan`; permission `orders.view` sudah diberikan role.
- **Langkah:**
  1. `PUT /api/v1/user-permission/{user}` dengan DENY `orders.view`; login ulang; coba `GET /api/v1/orders` → `403`.
  2. Ganti menjadi GRANT permission yang tidak dimiliki role, mis. `finance.view`; login ulang; coba `GET /api/v1/expenses` → sukses.
  3. Berikan GRANT + DENY untuk permission sama → DENY yang menang.
  4. Kembalikan override ke keadaan awal; verifikasi akses pulih.
- **Hasil aktual yang diharapkan:** DENY menang atas GRANT dan role; GRANT dapat menambah izin; tidak ada kebocoran setelah dikembalikan.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika DENY tidak menang atau override tidak bisa dikembalikan.
- **Bukti:** Response override, `/auth/me`, response endpoint sebelum/sesudah, ID user.

#### CORE-30 — Boundary V1/V2 & status legacy
- **Fitur / tujuan:** V1 dan V2 berdampingan tanpa mengubah semantics masing-masing.
- **Jenis / role:** Khusus — Owner, Admin, Karyawan.
- **Prasyarat & data demo:** Satu order V1 & satu V2 dengan pembayaran serupa; status legacy `proses_laundry` di DB testing jika ada.
- **Langkah:**
  1. Bandingkan payload V1 (`jumlah_bayar`) dan V2 (`amount_applied`) untuk transaksi yang sama.
  2. Pastikan V1 tetap hard delete order/expense bila diizinkan; V2 memakai void.
  3. Coba tulis status legacy lewat V2 → `422`; baca data legacy → tidak di-backfill/di-auto-map.
  4. Pastikan token yang sama bisa memakai kedua prefix API sesuai permission masing-masing.
- **Hasil aktual yang diharapkan:** Tidak ada konversi otomatis; `proses_laundry` read-only; tidak ada perubahan pada V1 karena integrasi V2.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika V1 berubah perilaku atau V2 menerima status legacy (Q-36 accepted risk tetap dicatat).
- **Bukti:** Response V1/V2, query DB, catatan perbedaan, keputusan Q-C5.

#### CORE-31 — Error envelope & timestamp V2
- **Fitur / tujuan:** Endpoint V2 mengembalikan error JSON terstruktur dan timestamp UTC berakhir `Z`.
- **Jenis / role:** Kegagalan — Owner, guest.
- **Prasyarat & data demo:** Token valid & invalid; ID tidak ada; field invalid.
- **Langkah:**
  1. Tanpa token → `401`; token invalid → `401`.
  2. Permission kurang → `403`; ID tidak ditemukan → `404`; field invalid → `422`.
  3. Periksa `success`, `message`, `errors`, header `X-Request-Id`; pastikan bukan HTML.
  4. Periksa field waktu pada response V2 berakhir `Z`.
- **Hasil aktual yang diharapkan:** Sesuai kontrak `bootstrap/app.php` dan `NormalizeV2Timestamps`.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika HTML/format lain muncul atau timestamp tidak dinormalisasi.
- **Bukti:** Response lengkap + header, contoh timestamp.

#### CORE-32 — Landing request & tracking publik
- **Fitur / tujuan:** Endpoint publik landing menerima kunci bersama, throttle, dan melacak pesanan.
- **Jenis / role:** Normal + Kegagalan — klien landing (tanpa login). **`[EXT]`** nilai `landing.key`.
- **Prasyarat & data demo:** Kode pesanan uji; kunci sah & salah.
- **Langkah:**
  1. `POST /api/v1/landing/delivery-requests` dengan kunci benar & payload lengkap.
  2. Ulangi dengan kunci salah → ditolak; ulangi >10 kali/menit → throttle `429`.
  3. `GET /api/v1/landing/track/{kode_pesanan}` dengan kunci benar; kode tidak ada → `404`.
  4. Cek task landing dibuat dengan status `menunggu_verifikasi` (lanjutan CORE-12/13).
- **Hasil aktual yang diharapkan:** Akses publik hanya lewat kunci & throttle; tracking tidak membocorkan data lain; task dibuat benar.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika kunci salah diterima, throttle tidak aktif, atau tracking membocorkan order lain.
- **Bukti:** Response, header, kode pesanan, hitungan throttle, catatan Q-C7.

#### CORE-33 — State UI Core (loading/error/empty)
- **Fitur / tujuan:** Halaman Core menampilkan state yang jelas saat data kosong/error.
- **Jenis / role:** Kegagalan — Karyawan, Admin.
- **Prasyarat & data demo:** Filter dengan hasil kosong; backend bisa diblokir sementara.
- **Langkah:**
  1. Buka halaman Pesanan/Pembayaran/Antar-Jemput dengan filter tanpa hasil.
  2. Blokir request backend; periksa pesan error & tombol coba lagi.
  3. Pulihkan backend; muat ulang; periksa data kembali.
  4. Pastikan tidak ada data dari akun/role lain yang tampil.
- **Hasil aktual yang diharapkan:** Empty/error state jelas, recoverable, tanpa kebocoran data.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika halaman kosong tanpa pesan atau data lintas role muncul.
- **Bukti:** Screenshot tiap state, Network log.

#### CORE-34 — Regresi dashboard V1 per role
- **Fitur / tujuan:** Memastikan integrasi V2 tidak merusak dashboard V1.
- **Jenis / role:** Normal — 4 role.
- **Prasyarat & data demo:** Data uji dari seluruh skenario sebelumnya masih ada (tanpa reset).
- **Langkah:**
  1. Login tiap role; buka dashboard; muat ulang.
  2. Cocokkan angka pendapatan/pengeluaran V1 dengan `jumlah_bayar` & tabel pengeluaran lama.
  3. Cek widget antrean, aktivitas karyawan, riwayat kurir, dan permintaan landing.
  4. Pastikan tidak ada KPI/label V2 (“Selisih Pendapatan dan Pengeluaran”) yang muncul di dashboard V1.
- **Hasil aktual yang diharapkan:** Dashboard V1 tetap memakai semantics lama; tidak ada kontaminasi label/V2.
- **Kriteria PASS/FAIL:** PASS jika keempat poin sesuai. FAIL jika angka/label V2 masuk ke dashboard V1.
- **Bukti:** Screenshot per role, angka V1 vs DB, catatan perbedaan.

---

## 5. Fitur yang memerlukan konfigurasi eksternal / persiapan tambahan

| Fitur | Tag | Yang dibutuhkan | Dampak |
|---|---|---|---|
| Semua skenario | `[EXT]` | Backend testing, DB `mysql/laundry_phase1_test`, kredensial akun uji | Jika tidak ada → DEFERRED |
| Landing request/track | `[EXT]` | Nilai `landing.key` yang sah; konfirmasi status file landingpage yang dimodifikasi lokal | CORE-12/32 DEFERRED sebagian |
| Notifikasi WhatsApp | `[EXT]` | Konfigurasi WAHA; `WahaService` diam-diam skip bila belum lengkap | Tidak diuji sebelum Owner memutuskan cakupan |
| Berkas bukti (serah terima, nota, refund) | `[EXT]` | Path & berkas uji yang disetujui | CORE-10/25/27 DEFERRED sebagian |
| Jam terkontrol | `[BLOKIR]` | `test_clock` untuk expiry 1 jam & kohort | CORE-21 DEFERRED tanpa ini |
| Akun uji & override | `[BLOKIR]` | Izin membuat/mengubah akun & override di DB testing | CORE-04/29 DEFERRED |
| Scheduler expiry | `[OWNER]` | Kode mendaftarkan `bi:payments:expire-due` tiap 5 menit (`bootstrap/app.php:26-30`), tetapi dokumen menyatakan tidak ada scheduler/queue | CORE-21 tidak boleh mengasumsikan salah satu |
| Menu `Proses Laundry` | `[OWNER]` | Sidebar `/laundry-process` tidak punya route → 404 | CORE-09 dicatat, bukan diasumsikan benar |
| Backfill / migrasi produksi / deployment | **DILARANG** | Izin Owner eksplisit terpisah; tidak ada dalam tugas ini | Jangan dijalankan |
| Payment gateway / API V3 | **DILARANG** | Belum dimulai | Tidak termasuk rencana ini |

---

## 6. Pertanyaan spesifik untuk Owner

| # | Pertanyaan | Mengapa perlu keputusan | Terkait |
|---|---|---|---|
| Q-C1 | Matriks mana yang berlaku untuk V1: `docs/test-accounts.md` (Admin read-only untuk order/pembayaran, hanya Owner `finance.manage`, Owner tidak buat order) atau `RolePermissionSeeder.php` + migrasi `000006` (Admin memiliki `finance.manage`, `users.*`, `roles.manage`; Owner juga `finance.manage`)? | Keduanya saling bertentangan; penguji tidak boleh memilih sendiri | CORE-01, 04, 05, 19, 24 |
| Q-C2 | Menu sidebar **Proses Laundry** mengarah ke `/laundry-process`, tetapi route tidak ada dan jatuh ke 404. Apakah ini disengaja (proses dilakukan lewat detail pesanan) atau harus menjadi temuan? | Jangan mengubah implementasi; tetapi perlu ekspektasi uji | CORE-09 |
| Q-C3 | Untuk regresi, apakah V1 boleh tetap memakai transisi status bebas dan `siap_diambil` sebagai status utama, sementara V2 memakai alur ketat + `sub_status`? | Perilaku memang berbeda di kode | CORE-08 |
| Q-C4 | Penyelesaian V1 otomatis saat task `pengantaran` mencapai `selesai`, sedangkan V2 mewajibkan bukti + nama penerima dan aktor sesuai `fulfillment_type`. Mana yang dipakai sebagai acuan untuk alur Core? | Q-34 mengatur V2; V1 perlu keputusan eksplisit | CORE-10 |
| Q-C5 | Aturan minimum 5 kg hanya ada di `StoreOrderRequest` V1 dan tidak ada di V2. Apakah ini disengaja atau gap yang harus dicatat? | Jangan menganggap sebagai bug tanpa keputusan | CORE-05, CORE-06 |
| Q-C6 | `backend/bootstrap/app.php:26-30` mendaftarkan `bi:payments:expire-due` tiap 5 menit, tetapi `docs/api-docs/v2/README.md:59` dan `BI_V2_PRODUCTION_READINESS...:125-126` menyatakan tidak ada scheduler/queue. Apakah OS cron/`schedule:run` aktif di testing? | Menentukan ekspektasi expiry otomatis | CORE-21, CORE-22 |
| Q-C7 | Apakah perubahan lokal pada `landingpage/server/api/delivery-requests.post.ts` (di luar commit `a3fabce`) termasuk cakupan pengujian ini, atau harus diabaikan? Berapa nilai `landing.key` untuk testing? | Perubahan belum di-commit; kunci rahasia tidak boleh ditebak | CORE-12, CORE-32 |
| Q-C8 | Apakah jam testing boleh diatur (`Carbon::setTestNow()`) untuk expiry 1 jam, dan apakah akun uji/override boleh dibuat di `mysql/laundry_phase1_test`? | Prasyarat CORE-21/CORE-29 | CORE-04, 21, 29 |
| Q-C9 | Apakah notifikasi WhatsApp/WAHA masuk cakupan pengujian manual? Jika ya, konfigurasi apa yang dipakai? | `WahaService` gagal diam-diam tanpa konfigurasi | Bagian 5 |
| Q-C10 | Apakah data `UAT-` historis masih boleh dipakai, atau semua skenario harus memakai suffix unik seperti di Bagian 2.1? | Risiko bentrok agregat | Semua |
| Q-C11 | Apakah pengujian Core perlu memanggil endpoint V2 (`/orders`, `/payments`, `/expenses`, `/logistics`) untuk alur yang sama, atau cukup regresi V1 + integrasi minimal? | Endpoint V2 tidak semua dipakai UI | CORE-06, 16, 20–27 |
| Q-C12 | Apakah hard delete V1 pada order/expense harus tetap dipertahankan sebagai expected behavior, meskipun V2 memakai void/soft delete? | Pemisahan semantics perlu ditegaskan | CORE-11, 24, 30 |

> Pertanyaan untuk BI V2 ada di `docs/testing/BI_V2_MANUAL_TEST_PLAN.md` Bagian 6 (Q-O1..Q-O18). Beberapa pertanyaan saling terkait (mis. Q-C1/Q-O3, Q-C6/Q-O18).

---

## 7. Catatan penutup

- Dokumen ini **hanya rencana**. Belum ada eksekusi, PASS, atau sign-off.
- Setelah skenario Core selesai dan temuan dicatat, lanjutkan ke `BI_V2_MANUAL_TEST_PLAN.md`.
- Jangan menjalankan migrasi/seeder di luar DB testing yang diotorisasi; jangan reset/clean/force push/hapus stash; jangan merge; jangan mulai API V3/payment gateway; jangan mengubah kode, PRD, atau keputusan Owner.

---

## 8. Lampiran — Pemetaan Dataset Development Demo (DRAFT)

Lampiran ini hanya menunjukkan data awal yang bisa dipakai Owner. Ia **tidak** mengubah status DRAFT/DEFERRED mana pun dan **tidak** mencatat hasil eksekusi.

Dataset berada pada `APP_ENV=local`, MySQL `127.0.0.1:3306`, database `laundry`, branch `develop`, identitas `pemuda-laundry-demo-v1`. Rencana historis di atas masih menyebut `APP_ENV=testing`, `mysql/laundry_phase1_test`, dan commit `a3fabce`; perbedaan ini sengaja tidak ditimpa. Detail lengkap ada di `DEVELOPMENT_DEMO_DATA_GUIDE.md`.

| ID | Rekam/data awal yang tersedia | Catatan pemakaian |
|---|---|---|
| CORE-01 | 5 akun: owner/admin/karyawan/kurir/kurir2 | `/auth/me` dan dashboard V1/V2 sudah di-smoke; kurir ditolak `403` pada dashboard owner |
| CORE-02 | 17 `layanan`, 3 `waktu_layanan` | Master dibuat seeder bawaan; `estimasi_hari` tetap terisi |
| CORE-03 | 3 metode (`tunai`, `transfer_bank`, `qris`), `app_settings` 1 baris | `app_settings` tidak diubah seeder demo |
| CORE-04 | `users=5`, `roles=4`, `model_has_roles=5` | Tidak ada akun persetujuan/new-user; `user_permission_overrides=0`; Q-C1 masih berlaku |
| CORE-05 | Order kiloan dengan `satuan=kg`, mis. `DEMO-ORD-202611-046` | `detail_pesanan.jumlah` 5–12 kg; validasi request 5 kg perlu diuji lewat form/API, bukan hanya data statis |
| CORE-06 | `DEMO-ORD-202611-052` (`customer_id=NULL`), 12 order berdiskon | Satu layanan per nota sesuai keputusan Owner; Q-C5/Q-O12 belum tertutup |
| CORE-07 | `DEMO-ORD-202611-046`, `049`, `050` | Detail, lookup, struk, dan antrean memakai status aktual |
| CORE-08 | Status: 2 menunggu, 2 diproses, 2 finishing, 43 selesai, 5 batal | `DEMO-ORD-202611-049` memakai `sub_status=siap_diambil` dengan status utama `finishing` |
| CORE-09 | 47 `proses_laundry`, 227 riwayat proses | Menu `/laundry-process` tetap tercatat 404/Q-C2 |
| CORE-10 | `DEMO-ORD-202611-050` selesai via delivery; `049` finishing | Aktor completion mengikuti `fulfillment_type`; Q-C4 tetap perlu keputusan |
| CORE-11 | `DEMO-ORD-202606-006`, `202607-018`, `202609-030`, `202610-042`, `202611-051` | `202610-042` juga memiliki `void_at` |
| CORE-12 | Task 11 `DEMO-LAND-045`, task 12 `DEMO-LAND-046`; task 13–16 internal | Landing key `[EXT]` belum dikonfirmasi |
| CORE-13 | Task 11 `menunggu_verifikasi`, task 12 `menunggu` | Belum ada task landing yang sudah diverifikasi/ditolak; verifikasi akan mengubah data demo |
| CORE-14 | Task 13 kurir id 4, task 14 kurir2 id 5, task 15 kurir id 4, task 16 kurir2 id 5 | Dua akun kurir tersedia untuk uji scope |
| CORE-15 | Task 13 `menuju_lokasi`, 14 `ditugaskan`, 15 `selesai` (void), 16 `gagal` | Status mengikuti enum aktual antar-jemput |
| CORE-16 | Task 15 → `DEMO-EXP-A015` Rp17.000; task 16 → `DEMO-EXP-A016` Rp13.000 `dibatalkan` | Hubungan lewat `source_type=antar_jemput`, `source_id` |
| CORE-17 | Task 15 `void_at` terisi, expense A015 tetap `berlaku` | Contoh independensi status task dan biaya |
| CORE-18 | `kurir@kurir.com` vs `kurir2@kurir.com` | Uji akses task orang lain; jangan lupa jeda login karena `throttle:5,1` |
| CORE-19 | `DEMO-ORD-202607-018` dengan `DEMO-PAY-017-A/B` (DP + pelunasan) | Riwayat pembayaran V1/V2 tersedia |
| CORE-20 | `DEMO-PAY-049-A` diterima Rp48.200, applied Rp43.200, kembalian Rp5.000; `DEMO-PAY-052-A` DP Rp5.400 | Idempotensi perlu diuji lewat request baru |
| CORE-21 | `DEMO-PAY-045-A` QRIS `menunggu`; `DEMO-PAY-046-A` transfer `kedaluwarsa` | Tidak ada record `reopened`; jam/scheduler Q-C6/Q-C8 belum diputuskan |
| CORE-22 | `DEMO-PAY-047-A` `dibatalkan` → `DEMO-PAY-047-B` `berhasil`, `parent_attempt_id=47` | Anti double count: hanya attempt B yang `amount_applied` |
| CORE-23 | `DEMO-ORD-202611-051` batal dengan `DEMO-PAY-050-A` Rp75.000 `berhasil` | Masuk F-05, tidak masuk F-04 |
| CORE-24 | 11 expense manual (`DEMO-EXP-M001`…`M011`) | Q-C12 hard delete V1 masih perlu keputusan |
| CORE-25 | `DEMO-EXP-M004` `dibatalkan`; `DEMO-EXP-M008` `void_at` terisi | `duplicate_key` tersedia untuk uji duplikat |
| CORE-26 | 12 expense otomatis dengan `duplicate_key=antar_jemput:{id}:biaya_aktual` | A015 berlaku, A016 dibatalkan |
| CORE-27 | A015/A016/M004/M008 dan 25 `expense_status_histories` | Flag one-way perlu diverifikasi lewat aksi, bukan hanya data |
| CORE-28 | 4 role, 65 permission, 131 grant | `kurir` → dashboard owner menghasilkan `403`; Q-C1 tetap ada |
| CORE-29 | `user_permission_overrides=0` | Tidak ada fixture override; skenario tetap DEFERRED sesuai rencana |
| CORE-30 | `DEMO-ORD-202611-049` (`finishing` + `siap_diambil`), order V1 selesai | Q-C3/Q-C12 belum dijawab |
| CORE-31 | `403` pada dashboard owner oleh kurir; `429` pernah teramati saat login cepat | Envelope V2 dan timestamp perlu dicek langsung |
| CORE-32 | Task 11/12 dengan `DEMO-LAND-045/046`, sumber `landing` | Tracking publik tidak disiapkan; `[EXT]` landing key belum ada |
| CORE-33 | Dataset sengaja penuh; tidak dibuat akun/filter kosong | State empty bisa dipicu dengan filter tanpa hasil, tanpa menambah data |
| CORE-34 | Dashboard V1 owner/admin/karyawan/kurir di-smoke `200` | Regresi UI tetap dilakukan Owner |

