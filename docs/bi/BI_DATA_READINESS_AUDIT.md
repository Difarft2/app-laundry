# Laporan Audit Kesiapan Data BI — Pemuda Laundry

| Informasi | Detail |
|---|---|
| Judul | BI Data Readiness Audit |
| Produk | Pemuda Laundry |
| Acuan bisnis | PRD v2.0.0 (`docs/prd/prd-2.0.md`) |
| Acuan BI | BI Requirements Specification v2.0.0 (`docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`) — resmi sebagai pendamping PRD (Q-01) |
| Log keputusan | `docs/bi/BI_AUDIT_DECISION_LOG.md` |
| Tanggal audit awal | 29 November 2026 |
| Tanggal pembaruan | 29 November 2026 |
| Revisi | 4 — Detail lanjutan Q-09.5/Q-12.5 dan persetujuan P-01 s.d. P-18 disinkronkan; baseline Tahap 0 dan strategi uji aman dicatat |
| Sifat pekerjaan | Read-only. Tidak ada kode, migration, database, API, konfigurasi, atau backfill yang diubah. |
| Branch audit | `develop` |
| Commit | `6802acee463344999ea7e1b8f91272016f9f85b8` |

---

## 0. Catatan Revisi

Dokumen ini adalah pembaruan audit setelah Owner memberikan keputusan Q-01 s.d. Q-30.

Perubahan pada revisi ini:

1. Keputusan Q-01 s.d. Q-30 dicatat resmi di `docs/bi/BI_AUDIT_DECISION_LOG.md`.
2. BI Requirements Specification v2.0.0 disusun dan diselaraskan dengan Q-01 s.d. Q-30.
3. Q-09 dan Q-12 tidak lagi terbuka; keduanya sudah final. Temuan teknis yang membuat implementasinya belum siap tetap dipertahankan.
4. Q-26 s.d. Q-30 sudah final dan tidak lagi diperlakukan sebagai pertanyaan terbuka.
5. Q-09.5 ditambahkan: pembayaran ulang pada pesanan yang sama, jendela 1 jam baru, riwayat percobaan, dan pencegahan penghitungan ganda.
6. Q-12.5 menggunakan keputusan terbaru; aturan lama "semua pengeluaran otomatis ikut dibatalkan" dinyatakan **digantikan** dan tidak berlaku.
7. Temuan teknis pada audit awal tetap dipertahankan karena implementasi belum berubah; tidak ada blocker yang diubah menjadi READY tanpa bukti implementasi dan pengujian.
8. Rekomendasi dan kesimpulan diperbarui agar memisahkan keputusan bisnis final dari kondisi teknis yang belum tersedia.
9. Owner menetapkan detail lanjutan Q-09.5 dan Q-12.5; catatan teknis atas field/relasi yang belum tersedia ditambahkan tanpa mengubah keputusan bisnis.
10. Owner menyetujui P-01 s.d. P-18 sebagai dasar revisi PRD. PRD resmi tidak diubah; hasil revisi wajib ditinjau Owner.
11. Baseline Git dan database Tahap 0, kondisi data sumber BI, serta strategi pengujian aman dicatat pada Bagian 2 dan `BI_IMPLEMENTATION_READINESS.md`.

**Penting:** pembaruan ini tidak mengubah kode, database, migration, API, konfigurasi, atau data. Seluruh temuan implementasi pada audit awal masih berlaku sampai ada pekerjaan implementasi terpisah. Keputusan bisnis dan persetujuan PRD yang sudah final tidak boleh dianggap sebagai bukti bahwa blocker teknis sudah selesai.

---

## 1. Executive Summary

Secara umum, fondasi data transaksi Pemuda Laundry **sudah cukup kaya untuk BI operasional dasar**, tetapi **belum siap untuk BI keuangan dan pelanggan sesuai keputusan bisnis yang diberikan**.

Kekuatan yang ditemukan:

- Tabel transaksi utama sudah terpisah: `pesanan`, `detail_pesanan`, `pembayaran`, `pengeluaran`, `antar_jemput`.
- `detail_pesanan` menyimpan snapshot `nama_layanan`, `harga_satuan`, `jumlah`, `satuan`, dan `subtotal`, sehingga perubahan harga layanan tidak merusak histori.
- Riwayat status tersedia di `riwayat_status_pesanan`, `riwayat_antar_jemput`, dan `riwayat_proses_laundry`, lengkap dengan `tanggal_perubahan` dan `id_user`.
- Aktivitas penjemputan dan pengantaran dipisahkan per baris `antar_jemput` dengan `jenis_antar_jemput`, `id_kurir`, `jadwal`, dan `tanggal_selesai`.
- Field integritas pembayaran (`amount_received`, `amount_applied`, `change_amount`) sudah ada di skema.

Blocker utama:

1. **Tidak ada `customer_id` dan tidak ada tabel pelanggan.** Identitas pelanggan masih snapshot `nama_pelanggan` + `no_hp` per pesanan.
2. **`amount_applied` tidak diisi saat pembayaran dibuat bersama pesanan** (`OrderController::store`), sehingga bernilai default `0`. Jika BI memakai `amount_applied` sesuai keputusan, pendapatan dari pembayaran saat pembuatan pesanan hilang dari laporan.
3. **Tidak ada model/tabel refund.** Pembatalan tidak menghasilkan transaksi pengembalian dana.
4. **Tidak ada pengeluaran otomatis.** Biaya logistik antar-jemput tidak tercatat otomatis dan tidak terhubung ke tugas antar-jemput.
5. **KPI dashboard tidak konsisten**: pendapatan memakai `jumlah_bayar`, sebagian endpoint memakai `amount_applied`, periode pendapatan dan pengeluaran berbeda, dan `unpaid` dihitung dari total global.
6. **Status `finishing` belum ada di enum database lokal** karena migration `2026_11_28_000001_simplify_order_statuses.php` belum dijalankan. Database lokal juga kosong (0 pesanan, 0 layanan, 0 user).
7. **Belum ada laporan periodik, drill-down, ekspor PDF/Excel**, meskipun `barryvdh/laravel-dompdf` sudah terpasang dan belum dipakai.
8. **Keputusan bisnis sudah final, tetapi fondasi teknisnya belum tersedia:** Q-09/Q-09.5 (kedaluwarsa 1 jam, pembukaan kembali oleh Owner, dan pembayaran ulang dengan riwayat percobaan) serta Q-12/Q-12.5 (pengeluaran otomatis/manual dan status pengeluaran independen) sudah diputuskan, namun field, status, dan mesinnya belum ada.
9. **Keputusan Q-26 s.d. Q-30 sudah final**, tetapi implementasinya belum ada: pemetaan pelanggan historis, master wilayah lokal, pelaporan void, alokasi diskon presisi penuh, dan retensi kohort.
10. **Q-12.5 final:** biaya yang sudah benar-benar dikeluarkan dan tidak dapat dikembalikan tetap tercatat dan masuk laporan meskipun transaksi sumber dibatalkan. Aturan lama yang membatalkan semua pengeluaran otomatis tidak berlaku. Detail operasional sudah ditetapkan Owner: Owner/Admin dengan `finance.manage` menetapkan biaya benar-benar dikeluarkan, nota/kuitansi/bukti transfer wajib dicatat, dan biaya tidak dapat dikembalikan tetap menjadi pengeluaran berstatus `berlaku` dengan penanda khusus serta referensi transaksi batal.

Kesimpulan singkat: **PARTIAL**. Dokumentasi BI, Q-01 s.d. Q-30, Q-09.5, Q-12.5 versi terbaru, detail lanjutannya, dan persetujuan P-01 s.d. P-18 sudah tercatat. Implementasi belum siap karena fondasi data (customer_id, amount_applied, riwayat percobaan pembayaran, refund, biaya aktual transaksi sumber, status pengeluaran independen, pengeluaran otomatis, status, soft delete/void, wilayah) belum tersedia. BI operasional dasar dapat dimulai setelah perbaikan field pembayaran dan validasi status; BI keuangan, pelanggan, refund, pengeluaran otomatis, kohort, dan ekspor belum siap.

---

## 2. Repository & Git Status

### 2.1 Status aktual

```
Branch aktif : develop
Commit HEAD  : 6802ace Merge pull request #26 from Difarft2/feature/owner-dashboard-and-ui-improvements
Remote       : develop...origin/develop (sinkron)
```

Working tree saat audit dimulai:

| Status | Path | Keterangan |
|---|---|---|
| `D` (unstaged) | `backend/database/migrations/2026_11_15_181616_adjust_waktu_layanan_estimation.php` | Terhapus di working tree; blob masih ada di index/commit |
| `M` (unstaged) | `landingpage/server/api/delivery-requests.post.ts` | Perubahan lokal `useRuntimeConfig()` |
| `??` | `AUDIT_REPORT.md` | Laporan lokal sebelumnya |
| `??` | `AUDIT_REPORT_ADDITIONAL.md` | Laporan lokal sebelumnya |
| `??` | `docs/review/TEAMMATE_CHANGES_REVIEW.md` | Laporan review lokal sebelumnya |

Stash yang sudah ada sebelum pekerjaan dan tidak disentuh:

- `stash@{0}: WIP on feat/whatsapp-invoice-tracking: b8bcb6c feat: add WhatsApp invoice and order tracking`
- `stash@{1}: On feature/backend-orders: local: workspace and composer updates`

### 2.2 Konfirmasi tidak ada perubahan oleh agent

- Tidak ada `git checkout`, `commit`, `push`, `stash`, `reset`, `clean`, `restore`, `add`, atau perubahan index.
- Tidak ada file aplikasi yang diedit.
- Tidak ada migration dibuat atau dijalankan.
- Database hanya dibaca dengan `SELECT`/`SHOW` (read-only).
- Pada audit awal, satu-satunya file yang dibuat agent adalah `docs/bi/BI_DATA_READINESS_AUDIT.md` (laporan ini).
- Pada pembaruan dokumentasi, file yang dibuat/diperbarui hanya `docs/bi/BI_AUDIT_DECISION_LOG.md`, `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`, `docs/bi/BI_DATA_READINESS_AUDIT.md`, `docs/bi/BI_IMPLEMENTATION_READINESS.md`, `docs/bi/PRD_ALIGNMENT_PROPOSAL_v2.0.0.md`, dan `docs/bi/BI_IMPLEMENTATION_ROADMAP.md`. PRD resmi tidak diubah.
- Tidak ada backfill yang dijalankan.

### 2.3 Catatan lingkungan

- `backend/.env`: `APP_ENV=local`, `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=laundry`, `DB_USERNAME=laundry_user` (kata sandi tidak dicatat di dokumen ini).
- Database lokal `laundry` dapat diakses read-only dan berisi **0 baris** pada `users`, `pesanan`, `detail_pesanan`, `pembayaran`, `pengeluaran`, `antar_jemput`, `layanan`, `metode_pembayaran`, `proses_laundry`, dan `riwayat_status_pesanan`. Tabel `roles` dan `permissions` masing-masing 1 baris; tabel `migrations` 28 baris.
- Hanya ada role `owner` dan 1 permission. Seeder belum dijalankan.
- Migration yang tercatat: 28. Migration `2026_11_28_000001_simplify_order_statuses` **tidak tercatat**.
- Enum `pesanan.status_pesanan` di database masih: `menunggu, dicuci, dikeringkan, dilipat, disetrika, diproses, siap_diambil, selesai, dibatalkan` — **tanpa `finishing`**.
- Akibatnya, status `finishing` yang dikirim aplikasi akan ditolak MySQL (`Data truncated`/invalid enum) sampai migration dijalankan.
- Database lain yang terlihat: `laundry_test` (26 tabel) dan `app_laundry_test` (29 tabel). Keduanya **belum divalidasi** sebagai lingkungan uji aman dan tidak disentuh.
- PHP 8.5.12 memiliki `pdo_mysql`, `mysqli`, `dom`, dan `mbstring`, tetapi **tidak memiliki** `sqlite`/`pdo_sqlite`; `backend/phpunit.xml` memakai SQLite `:memory:` sehingga test backend belum dapat dijalankan apa adanya.

---

## 3. Audit PRD v2.0.0

### 3.1 Aturan bisnis yang relevan

> Tabel ini mencatat kondisi saat audit awal. Keputusan Owner dan status penyelarasan PRD ada pada Bagian 3.2.

| ID PRD | Aturan | Implementasi aktual | Status |
|---|---|---|---|
| 4.4 | Satu layanan = satu nota/pesanan. Beberapa layanan = pesanan terpisah. | `detail_pesanan` mengizinkan banyak baris per pesanan; form order mengirim array `detail_pesanan`; validasi `min:1` tanpa batas atas. | **Bermasalah / konflik** |
| 6.1 | Alur: MENUNGGU → GILIRAN DICUCI → DICUCI → DIKERINGKAN → FINISHING → SELESAI | Enum dan UI kini: `menunggu → diproses → finishing → siap_diambil → selesai`. | **Konflik** |
| 6.2 | SELESAI hanya setelah pelanggan menerima pakaian | Pengantaran menyelesaikan pesanan otomatis; drop-off dapat diubah manual ke `selesai` tanpa validasi serah terima. | **Perlu perhatian** |
| 6.3 | Pembatalan hanya saat MENUNGGU | `updateStatus` mengizinkan `dibatalkan` dari status apa pun selama belum final. | **Bermasalah** |
| 7.1 | Antar-jemput gratis; biaya operasional dicatat sebagai pengeluaran usaha | Tidak ada biaya pada `antar_jemput`; tidak ada pengeluaran otomatis. | **Bermasalah** |
| 7.2 | Karyawan dapat menugaskan kurir | `delivery.assign` diberikan ke karyawan. | **Aman** |
| 7.3 | Kurir pengantaran tidak harus sama dengan penjemputan; SELESAI setelah diterima | Setiap aktivitas adalah baris `antar_jemput` terpisah dengan `id_kurir` sendiri. | **Aman** |
| 8.3 | Sisa tagihan = total − pembayaran berhasil dialokasikan | Per-order benar di `PaymentController`, tetapi resource/KPI memakai field berbeda (`jumlah_bayar` vs `amount_applied`). | **Perlu perhatian** |
| 8.4 | Tunai: uang diterima, dialokasikan, kembalian | `PaymentController` menghitung benar; `OrderController::store` tidak mengisi ketiga field. | **Bermasalah** |
| 8.5 | Transfer/QRIS tanpa kembalian; kelebihan bukan saldo | `PaymentController` menolak kelebihan; `OrderController::store` belum memvalidasi. | **Perlu perhatian** |
| 8.6 | Hanya pembayaran berhasil dihitung; DP tidak dihitung dua kali | Sebagian KPI memakai `jumlah_bayar`; belum ada verifikasi status. | **Perlu perhatian** |
| 9.1–9.3 | Refund 100% saat batal di MENUNGGU; hanya Owner; transaksi refund terpisah | Tidak ada tabel/model/endpoint refund. | **Bermasalah** |
| 10 | Diskon dapat ditelusuri; laporan diskon (jumlah pesanan, total, rincian, sebelum/sesudah) | `pesanan.diskon` menyimpan nominal; jenis diskon (Rp/%) tidak disimpan; belum ada laporan. | **Perlu perhatian** |
| 11.1–11.2 | Seluruh pengeluaran dapat dicatat, berkategori, bertanggal, dan ditelusuri | CRUD manual ada; kategori berupa teks bebas; tidak ada relasi ke transaksi sumber. | **Perlu perhatian** |
| 12.1–12.2 | Dashboard Owner: pesanan, pembayaran, piutang, pengeluaran, layanan, operasional | Sebagian tersedia; definisi dan periode belum konsisten. | **Perlu perhatian** |
| 13.1–13.6 | Pemisahan nilai pesanan, uang aktual, piutang, refund, pengeluaran, selisih; laporan diskon khusus | Belum ada endpoint laporan; label "Laba Bersih" dipakai. | **Bermasalah** |
| 14.1–14.4 | Periode harian/mingguan/bulanan/tahunan/rentang; perbandingan; drill-down; ekspor PDF & Excel | Hanya chart 7d/30d/month; tanpa perbandingan, drill-down penuh, dan ekspor. | **Bermasalah** |
| 19 | Konsistensi data: transaksi dapat ditelusuri, ringkasan = rincian | Sebagian KPI memakai rumus berbeda dari rincian. | **Bermasalah** |

### 3.2 Perbedaan PRD dan Keputusan Owner

Perbedaan berikut sudah diputuskan Owner. PRD belum diubah; usulan penyelarasan dicatat di `docs/bi/BI_AUDIT_DECISION_LOG.md` dan `docs/bi/BI_IMPLEMENTATION_READINESS.md`.

| Topik | Aturan PRD v2.0.0 | Implementasi aktual | Keputusan Owner | Status penyelarasan |
|---|---|---|---|---|
| Jumlah layanan per pesanan | PRD 4.4: satu layanan = satu nota; beberapa layanan = pesanan terpisah | `detail_pesanan` mengizinkan banyak baris per pesanan | **Q-03:** satu pesanan dapat berisi beberapa layanan; BI menganalisis per baris layanan | PRD perlu diubah; implementasi sudah multi-layanan |
| Alur status produksi | PRD 6.1: MENUNGGU → GILIRAN DICUCI → DICUCI → DIKERINGKAN → FINISHING → SELESAI | `menunggu → diproses → finishing → siap_diambil → selesai` | **Q-04:** Menunggu → Diproses → Finishing → Selesai | PRD perlu diubah; enum/migration perlu diselaraskan |
| `siap_diambil` | Tidak tercantum di PRD 6.1 | Ada sebagai status tersendiri | **Q-05:** sub-status Finishing | PRD perlu menambahkan sub-status; UI perlu agregasi |
| Batas pembatalan | PRD 6.3: hanya saat MENUNGGU | `updateStatus` mengizinkan hampir kapan saja sebelum final | **Q-06:** hanya saat Menunggu | PRD sudah sesuai; implementasi perlu validasi |
| Refund | PRD 9: refund 100%, hanya Owner, transaksi terpisah | Tidak ada tabel/model/endpoint refund | **Q-07/Q-16:** refund atas pembayaran yang diterima, persetujuan Owner, pencatatan terpisah | PRD perlu penegasan makna 100%; implementasi belum ada |
| Istilah selisih | PRD 13.5: "Selisih Pendapatan dan Pengeluaran", bukan laba bersih | UI menyebut "Laba Bersih Bulan Ini" | **Q-17:** ganti istilah | PRD sudah sesuai; UI perlu diubah |
| Identitas pelanggan | PRD v1.0 mewajibkan master pelanggan; PRD v2.0 tidak eksplisit | Tidak ada `customer_id`/tabel pelanggan | **Q-02/Q-26:** `customer_id` + master pelanggan; pencocokan historis otomatis dengan review Owner/Admin | PRD perlu penegasan; implementasi belum ada |
| Diskon | PRD 10: diskon dapat ditelusuri, mekanisme mengikuti sistem | Hanya nominal level pesanan; jenis tidak tersimpan | **Q-14/Q-15/Q-29:** proporsional ke layanan; persentase dan nominal; presisi penuh dengan sisa terdistribusi | PRD perlu penjelasan; skema dan algoritma perlu ditambah |
| Pengeluaran otomatis | PRD 7.1/11: seluruh biaya usaha dicatat | Hanya CRUD manual; tidak ada relasi sumber; tidak ada biaya aktual pada transaksi | **Q-12/Q-12.5 terbaru:** komponen wajib, otomatis/manual, nominal aktual, anti-duplikasi; status pengeluaran terpisah dari transaksi sumber; pengeluaran dibatalkan hanya jika biaya belum dikeluarkan; biaya yang sudah dikeluarkan dan tidak dapat dikembalikan tetap tercatat dan masuk laporan | PRD perlu penjelasan; aturan lama superseded; implementasi belum ada |
| Kedaluwarsa dan pembayaran ulang | PRD 8.3/8.6 belum mengatur verifikasi, pending, kedaluwarsa, pembukaan kembali, atau pembayaran ulang | Status `menunggu` tidak pernah berubah; tidak ada `expires_at` atau identitas percobaan | **Q-08/Q-09/Q-09.5:** verifikasi Owner/Admin; batas 1 jam sejak pesanan dibuat; kedaluwarsa tidak diverifikasi normal; pembukaan kembali hanya Owner; pembayaran ulang pada pesanan yang sama dengan jendela baru, riwayat percobaan, dan anti-double counting | PRD perlu penambahan; implementasi belum ada |
| Wilayah logistik | PRD tidak menetapkan level wilayah | Alamat teks bebas | **Q-18/Q-27:** sampai kecamatan dan kota/kabupaten; master lokal Kemendagri/BIG dengan pembaruan terkontrol | PRD perlu penjelasan; skema perlu master wilayah |
| Retensi data | PRD 19: transaksi dapat ditelusuri | Hard delete/cascade | **Q-21/Q-28:** soft delete/void + audit; data void ditampilkan terpisah, tidak masuk KPI | PRD perlu penegasan; skema perlu soft delete/void |
| Retensi pelanggan | PRD 12.2 tidak mendefinisikan retensi | Dashboard memakai `no_hp` | **Q-30:** Cohort Analysis berdasarkan `customer_id` dan pesanan pertama valid | PRD perlu penambahan; implementasi belum ada |

### 3.3 Kesesuaian dengan BI Requirements Specification v2.0.0

Dokumen BI resmi kini tersedia. Ringkasan kesesuaian:

| Domain | Kebutuhan BI | Kondisi aktual | Status |
|---|---|---|---|
| Pelanggan | Identitas `customer_id`, pelanggan baru/berulang | Tidak ada `customer_id` | **Belum sesuai** |
| Keuangan | `amount_applied` sebagai dasar penerimaan | Tidak konsisten; `OrderController::store` tidak mengisi field | **Belum sesuai** |
| Refund | Transaksi refund terpisah | Tidak ada | **Belum sesuai** |
| Pengeluaran | Otomatis, kategori master, relasi sumber | Manual, kategori teks bebas, tanpa relasi | **Belum sesuai** |
| Operasional | Alur status Q-04, `siap_diambil` sub-status, ketepatan waktu Q-22 | Alur dan enum belum selaras; `proses_laundry` statis | **Sebagian** |
| Layanan | Analisis per baris, diskon proporsional | Data per baris tersedia; diskon belum dialokasikan | **Sebagian** |
| Logistik | Pickup/antar terpisah, wilayah, tautan landing, histori kurir | Terpisah; wilayah dan tautan belum ada; `id_kurir` null on delete | **Sebagian** |
| Dashboard/KPI | Definisi tunggal, periode konsisten, drill-down | KPI tidak konsisten; drill-down terbatas | **Belum sesuai** |
| Ekspor | PDF dan Excel | Belum ada | **Belum sesuai** |
| Audit/retensi | Soft delete/void, jejak audit | Hard delete, tanpa void | **Belum sesuai** |

---

## 4. Hasil Audit per Domain

### A. Customer Intelligence

**File/komponen yang diperiksa**

- `backend/app/Models/Pesanan.php`
- `backend/database/migrations/2026_11_15_174624_create_pesanan_table.php`
- `backend/app/Http/Controllers/Api/V1/OrderController.php` (`store`, `update`)
- `backend/app/Http/Controllers/Api/V1/DashboardController.php` (`customerRetention`)
- `backend/app/Http/Resources/Api/V1/OrderResource.php`
- `backend/app/Http/Controllers/Api/V1/LandingDeliveryController.php`

**Model dan relasi**

- `Pesanan` memiliki `id_user` (petugas pembuat), bukan pelanggan.
- Tidak ada model `Pelanggan`/`Customer`.
- Tidak ada kolom `customer_id`, `id_pelanggan`, atau tabel master pelanggan.
- Relasi pelanggan hanya berupa snapshot: `nama_pelanggan`, `no_hp`, `alamat` pada `pesanan`.
- `antar_jemput` dari landing menyimpan `nama_penerima`, `no_hp_penerima`, `alamat_tujuan` tanpa ID pelanggan.

**Kolom relevan**

| Kolom | Tipe | Catatan |
|---|---|---|
| `pesanan.nama_pelanggan` | varchar(150) | Teks bebas, dapat berubah antar pesanan |
| `pesanan.no_hp` | varchar(20) | Teks bebas, tidak dinormalisasi |
| `pesanan.alamat` | text/null | Teks bebas |
| `pesanan.id_user` | FK users/null | Petugas, bukan pelanggan |

**Alur aktual**

1. Petugas mengetik nama, nomor HP, dan alamat setiap kali membuat pesanan.
2. Tidak ada pencarian/pemilihan pelanggan master.
3. `customerRetention()` mengelompokkan pelanggan berdasarkan `no_hp`:
   - `total_customers` = jumlah `no_hp` unik,
   - `returning` = `no_hp` dengan lebih dari satu pesanan.
4. Dashboard menampilkan angka tersebut sebagai "Retensi Pelanggan".

**Kesesuaian PRD v2.0.0**

- PRD v2.0.0 tidak mengatur model pelanggan secara eksplisit, tetapi PRD v1.0 bagian 2.2 mewajibkan tabel pelanggan, pencarian, tambah/detail/edit/hapus.
- Keputusan bisnis yang diberikan untuk audit ini: **BI menggunakan `customer_id`**. Implementasi tidak memenuhi keputusan tersebut.

**Kesesuaian BI Requirements**

- Pada audit awal dokumen BI belum tersedia. Kini dokumen resmi tersedia di `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`; temuan teknis pada bagian ini tetap berlaku dan kesesuaian rinci dirujuk ke spesifikasi tersebut.
- Secara data, kebutuhan "pelanggan baru vs berulang" hanya bisa dihitung dengan `no_hp`, yang bertentangan dengan keputusan `customer_id`.

**Kesenjangan data**

- Tidak ada identitas pelanggan yang stabil.
- Satu pelanggan dengan beberapa nomor HP akan dihitung sebagai beberapa pelanggan.
- Dua pelanggan berbeda dengan nomor HP sama (mis. suami/istri) akan dianggap satu.
- Tidak ada histori perubahan nomor HP/alamat.
- Tidak ada data wilayah terstruktur (kecamatan/kota).
- Tidak ada mekanisme deduplikasi.

**Risiko terhadap akurasi BI**

- Tinggi. Metrik pelanggan baru, pelanggan berulang, retensi, lifetime value, dan segmentasi tidak dapat dipertanggungjawabkan.
- Angka retensi yang tampil saat ini berpotensi menyesatkan karena berbasis `no_hp`.

**Status: NOT READY.**

---

### B. Financial Intelligence

**File/komponen yang diperiksa**

- `backend/app/Models/Pembayaran.php`
- `backend/database/migrations/2026_11_15_174626_create_pembayaran_table.php`
- `backend/database/migrations/2026_11_27_121256_2026_11_27_000001_add_payment_integrity_fields_to_pembayaran_table.php`
- `backend/app/Http/Controllers/Api/V1/PaymentController.php`
- `backend/app/Http/Requests/Api/V1/Payment/StorePaymentRequest.php`
- `backend/app/Http/Requests/Api/V1/Order/StoreOrderRequest.php`
- `backend/app/Http/Resources/Api/V1/PaymentResource.php`
- `backend/app/Http/Resources/Api/V1/OrderResource.php`
- `backend/app/Http/Controllers/Api/V1/OrderController.php` (`store`, `update`, `updateStatus`)
- `backend/routes/api.php`

**Model dan relasi**

- `Pembayaran` belongsTo `Pesanan` (`id_pesanan`), `MetodePembayaran`, `User`.
- `Pesanan` hasMany `Pembayaran`.
- Tidak ada model `Refund`.
- Tidak ada relasi pembayaran ke `antar_jemput` atau `pengeluaran`.

**Kolom relevan**

| Kolom | Ada | Catatan |
|---|---|---|
| `jumlah_bayar` | Ya | Nominal yang dicatat |
| `amount_received` | Ya | Uang diterima; default 0 |
| `amount_applied` | Ya | Dialokasikan ke tagihan; default 0 |
| `change_amount` | Ya | Kembalian; default 0 |
| `status_pembayaran` | Ya | `berhasil`, `menunggu`, `dibatalkan` |
| `jenis_pembayaran` | Ya | `dp`, `angsuran`, `pelunasan` |
| `tanggal_pembayaran` | Ya | Sumber tanggal penerimaan |
| `idempotency_key`, `payload_hash` | Ya | Perlindungan duplikasi |
| `refund_*` | **Tidak ada** | Tidak ada tabel/kolom refund |

**Alur aktual**

1. **Pembayaran saat pesanan dibuat** (`OrderController::store`, baris 356–376):
   - Membuat `Pembayaran` hanya dengan `jumlah_bayar`, `jenis_pembayaran`, `status_pembayaran`, `tanggal_pembayaran`.
   - **Tidak mengisi `amount_received`, `amount_applied`, `change_amount`** sehingga ketiganya bernilai `0` (default migration).
   - `jumlah_bayar` diisi nominal mentah dari request, bukan hasil alokasi.
   - Tidak ada perhitungan kembalian.
   - Status `berhasil` dapat dikirim langsung oleh karyawan melalui `StoreOrderRequest` (`status_pembayaran` in `pending|berhasil`).
2. **Pembayaran lanjutan** (`PaymentController::store`):
   - Menghitung `outstanding` dari `total_harga − sum(amount_applied)` pembayaran `berhasil`.
   - Tunai: `amount_applied = min(received, outstanding)`, `change = received − applied`.
   - Transfer/QRIS: menolak `received > outstanding`, `amount_applied = received`.
   - Selalu menyimpan `status_pembayaran = 'berhasil'`.
   - Tidak ada endpoint verifikasi/penolakan pembayaran.
3. **Tidak ada alur refund.** Pembatalan hanya mengubah `status_pesanan`.
4. **Sumber tanggal penerimaan:** `tanggal_pembayaran` diisi `now()`; request `tanggal_pembayaran` diabaikan pada `PaymentController::store` (selalu `now()`).

**Kesesuaian PRD v2.0.0**

- 8.3: rumus sisa tagihan benar secara konsep, tetapi tidak konsisten diterapkan di semua resource.
- 8.4: kembalian tunai hanya benar pada `PaymentController`, tidak pada pembuatan pesanan.
- 8.6: pembayaran menunggu tidak boleh dihitung; secara filter status sudah dilakukan, tetapi tidak ada mekanisme mengubah `menunggu` menjadi `berhasil`.
- 9.1–9.3: refund tidak ada.
- 13.2: laporan uang aktual belum ada.

**Kesesuaian BI Requirements**

- Keputusan BI: pendapatan = pembayaran berhasil; nilai = `amount_applied`; kembalian bukan pendapatan; pending tidak mengurangi piutang; refund terpisah.
- Implementasi **tidak konsisten**:
  - `DashboardController` memakai `sum('jumlah_bayar')` (baris 213, 332–334, 511–513).
  - `OrderResource` memakai `sum('jumlah_bayar')` (baris 31–40).
  - `PaymentResource` dan `PaymentController` memakai `sum('amount_applied')`.
  - `unpaidTracking()` memakai `jumlah_bayar` (baris 470–474).
  - `paymentMethods()` memakai `amount_applied` (baris 362).

**Kesenjangan data**

- `amount_applied` tidak terisi untuk pembayaran yang dibuat bersama pesanan.
- `amount_received`/`change_amount` tidak terisi untuk pembayaran tersebut.
- Tidak ada status verifikasi pembayaran non-tunai.
- Tidak ada alasan penolakan pembayaran.
- Tidak ada refund.
- Tidak ada tautan pembayaran ke bukti transfer/QRIS.
- Tidak ada kolom tanggal verifikasi dan user verifikator.

**Risiko terhadap akurasi BI**

- **Kritis.** Jika BI memakai `amount_applied`, seluruh pembayaran saat pembuatan pesanan hilang dari pendapatan.
- Jika BI memakai `jumlah_bayar`, pendapatan tunai dapat melebihi tagihan karena kembalian tidak dipisahkan.
- Piutang dapat berbeda antara dashboard, detail pesanan, dan detail pembayaran.
- Refund tidak dapat dilaporkan sama sekali.

**Status: NOT READY.**

---

### C. Automatic Expense Intelligence

**File/komponen yang diperiksa**

- `backend/app/Models/Pengeluaran.php`
- `backend/database/migrations/2026_11_24_000000_create_pengeluaran_table.php`
- `backend/app/Http/Controllers/Api/V1/PengeluaranController.php`
- `backend/routes/api.php` (`/expenses`)
- `backend/app/Http/Controllers/Api/V1/DashboardController.php` (`expenseBreakdown`, `netIncome`)
- `docs/api-docs/09-expenses-api.md`

**Model dan relasi**

- `Pengeluaran` hanya belongsTo `User` (`id_user`).
- Tidak ada relasi ke `Pesanan`, `Pembayaran`, atau `AntarJemput`.
- Tidak ada `source_type`/`source_id`.

**Kolom relevan**

| Kolom | Tipe | Catatan |
|---|---|---|
| `kode_pengeluaran` | varchar(50) unik | Dibuat otomatis |
| `kategori` | varchar(100) | Teks bebas, bukan master |
| `deskripsi` | varchar(255)/null | Teks bebas |
| `jumlah` | decimal(15,2) | Minimal 0 (boleh nol) |
| `tanggal` | date | Tanggal transaksi |
| `id_user` | FK users/null | Pencatat |

**Alur aktual**

1. Pengeluaran hanya dibuat melalui `POST /expenses` oleh pemegang `finance.manage` (owner).
2. Tidak ada pemanggilan `Pengeluaran::create` dari controller pesanan, pembayaran, atau antar-jemput.
3. Tidak ada pencatatan biaya kurir/BBM/transportasi saat tugas antar-jemput selesai.
4. Tidak ada pengeluaran saat pembatalan/refund.
5. Kategori tidak divalidasi terhadap daftar master.

**Kesesuaian PRD v2.0.0**

- 7.1 mewajibkan biaya antar-jemput dicatat sebagai pengeluaran usaha.
- 11.1–11.2 mewajibkan seluruh pengeluaran dapat dicatat, berkategori, bertanggal, dan ditelusuri.
- Implementasi memenuhi pencatatan manual, tetapi **tidak memenuhi pengeluaran otomatis dan ketertelusuran ke transaksi sumber**.

**Kesesuaian BI Requirements**

- Keputusan BI: pengeluaran berasal dari pencatatan otomatis sistem bila nominal aktual tersedia, dan manual bila tidak; status pengeluaran terpisah dari status transaksi sumber (Q-12, Q-12.5).
- Implementasi: **belum ada pencatatan otomatis sama sekali**, belum ada status pengeluaran, dan belum ada penanda biaya tidak dapat dikembalikan.

**Kesenjangan data**

- Tidak ada biaya per tugas antar-jemput.
- Tidak ada biaya per pesanan.
- Tidak ada hubungan pengeluaran ke transaksi sumber.
- Tidak ada kategori master/standar.
- Tidak ada bukti/nota.
- Tidak ada mekanisme mencegah pencatatan ganda.
- Transaksi yang dibatalkan tidak otomatis membatalkan/menyesuaikan pengeluaran terkait (karena tidak ada relasi).
- Tidak ada status pengeluaran yang terpisah dari status transaksi sumber, sehingga Q-12.5 belum dapat diterapkan.
- Tidak ada penanda apakah biaya benar-benar dikeluarkan dan tidak dapat dikembalikan.

**Risiko terhadap akurasi BI**

- Tinggi. Total pengeluaran dan selisih pendapatan–pengeluaran tidak mencerminkan biaya operasional sebenarnya, terutama biaya antar-jemput.
- Analisis pengeluaran per kategori tidak stabil karena kategori bebas teks ("Listrik", "listrik", "Listrik Outlet" akan terpisah).

**Status: NOT READY untuk pengeluaran otomatis; PARTIAL untuk pencatatan manual.**

---

### D. Operational Intelligence

**File/komponen yang diperiksa**

- `backend/app/Models/Pesanan.php`
- `backend/app/Models/DetailPesanan.php`
- `backend/app/Models/ProsesLaundry.php`
- `backend/app/Models/RiwayatStatusPesanan.php`
- `backend/app/Models/RiwayatProsesLaundry.php`
- `backend/database/migrations/2026_11_15_174624_create_pesanan_table.php`
- `backend/database/migrations/2026_11_15_174627_create_proses_laundry_table.php`
- `backend/database/migrations/2026_11_15_174629_create_riwayat_status_pesanan_table.php`
- `backend/app/Http/Controllers/Api/V1/OrderController.php` (`updateStatus`)
- `backend/app/Http/Controllers/Api/V1/DeliveryTaskController.php` (`completeOrder`, `updateStatus`)
- `backend/database/migrations/2026_11_28_000001_simplify_order_statuses.php`

**Model dan relasi**

- `Pesanan` hasMany `DetailPesanan`, `Pembayaran`, `RiwayatStatusPesanan`, `AntarJemput`.
- `DetailPesanan` hasOne `ProsesLaundry`.
- `ProsesLaundry` hasMany `RiwayatProsesLaundry`.
- `RiwayatStatusPesanan` belongsTo `Pesanan`, `User`.

**Kolom waktu dan status**

| Tabel | Kolom | Keterangan |
|---|---|---|
| `pesanan` | `tanggal_masuk` | Waktu pesanan masuk |
| `pesanan` | `estimasi_selesai` | Dihitung dari durasi layanan |
| `pesanan` | `tanggal_selesai` | Diisi saat status `selesai` |
| `pesanan` | `status_pesanan` | Enum status |
| `riwayat_status_pesanan` | `status_sebelumnya`, `status_selanjutnya`, `tanggal_perubahan`, `id_user` | Jejak status |
| `proses_laundry` | `mulai_proses`, `selesai_proses`, `status_proses` | Per detail |
| `riwayat_proses_laundry` | `tanggal_perubahan`, `id_user` | Jejak proses |

**Alur aktual**

1. Pesanan dibuat dengan status `menunggu`, `tanggal_masuk` dari input, `estimasi_selesai` dihitung backend.
2. `OrderController::updateStatus` menerima status apa pun dari `ORDER_STATUSES`, tanpa peta transisi.
   - Hanya memblokir perubahan dari `selesai`/`dibatalkan`.
   - Tidak memblokir lompatan status.
   - Tidak memblokir pembatalan setelah produksi berjalan.
   - Mengisi `tanggal_selesai` hanya jika status baru `selesai`.
3. `DeliveryTaskController::completeOrder` mengubah pesanan menjadi `selesai` saat tugas `pengantaran` selesai.
4. `proses_laundry` selalu dibuat dengan `status_proses = 'menunggu'`. **Tidak ada controller/endpoint yang memperbarui `status_proses`, `mulai_proses`, atau `selesai_proses`.**
5. Dashboard menghitung antrean dari `proses_laundry.status_proses`:
   - `queueWashing` = `menunggu`
   - `washingInProgress` = `pencucian`
   - `finishing` = `pengeringan` + `finishing`
   Karena tidak pernah diperbarui, seluruh detail akan selalu dihitung sebagai "menunggu".

**Kesesuaian PRD v2.0.0**

- 6.1: alur status berbeda (lihat 3.1).
- 6.2: `selesai` untuk drop-off dapat diubah manual tanpa bukti serah terima.
- 6.3: batas pembatalan tidak ditegakkan.
- 19: riwayat tersedia, tetapi status proses tidak sinkron dengan status pesanan.

**Kesesuaian BI Requirements**

- Pada audit awal dokumen BI belum tersedia. Kini dokumen resmi tersedia di `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`; temuan teknis pada bagian ini tetap berlaku dan kesesuaian rinci dirujuk ke spesifikasi tersebut.
- Secara data, durasi pesanan dapat dihitung dari `tanggal_masuk` ke `tanggal_selesai`.
- Durasi pengerjaan aktual (mulai proses) **tidak dapat dihitung** karena `mulai_proses` tidak pernah diisi.
- Ketepatan waktu dapat dihitung dari `estimasi_selesai` vs `tanggal_selesai`, tetapi belum ada definisi resmi.

**Kesenjangan data**

- Status `finishing` belum ada di enum database lokal.
- `proses_laundry` tidak pernah berpindah status.
- Tidak ada timestamp mulai produksi per pesanan.
- Tidak ada alasan pembatalan terstruktur.
- Tidak ada status "diterima pelanggan" terpisah dari `selesai`.
- Tidak ada soft delete; penghapusan pesanan menghapus detail, pembayaran, dan antar-jemput via cascade.
- `riwayat_status_pesanan` tidak menyimpan durasi tinggal di setiap status secara eksplisit, tetapi dapat dihitung dari urutan timestamp.

**Risiko terhadap akurasi BI**

- Tinggi. KPI antrean, WIP, dan produktivitas proses akan salah karena `proses_laundry` statis.
- Analisis bottleneck tahapan tidak dapat dilakukan tanpa timestamp per tahap.
- Pembatalan yang tidak dibatasi membuat angka pesanan selesai/batal tidak mencerminkan aturan bisnis.

**Status: PARTIAL, dengan KPI antrean NOT READY.**

---

### E. Service Intelligence

**File/komponen yang diperiksa**

- `backend/app/Models/Layanan.php`
- `backend/app/Models/DetailPesanan.php`
- `backend/app/Models/WaktuLayanan.php`
- `backend/database/migrations/2026_11_15_174623_create_layanan_table.php`
- `backend/database/migrations/2026_11_15_174625_create_detail_pesanan_table.php`
- `backend/database/seeders/LayananSeeder.php`
- `backend/database/seeders/WaktuLayananSeeder.php`
- `backend/app/Http/Controllers/Api/V1/DashboardController.php` (`topServices`)
- `backend/app/Http/Controllers/Api/V1/OrderController.php` (`store`, `update`)

**Model dan relasi**

- `Layanan` belongsTo `WaktuLayanan`; hasMany `DetailPesanan`.
- `DetailPesanan` belongsTo `Pesanan`, `Layanan`; hasOne `ProsesLaundry`.
- `DetailPesanan` menyimpan snapshot `nama_layanan`, `harga_satuan`, `jumlah`, `satuan`, `subtotal`.

**Kolom relevan**

| Kolom | Catatan |
|---|---|
| `layanan.nama_layanan`, `jenis_layanan`, `jenis_finishing`, `harga`, `is_active` | Master layanan |
| `waktu_layanan.nama_waktu`, `estimasi_min_jam`, `estimasi_max_jam` | Estimasi |
| `detail_pesanan.id_layanan` | Relasi ke master |
| `detail_pesanan.nama_layanan`, `harga_satuan` | Snapshot histori |
| `detail_pesanan.jumlah`, `satuan`, `subtotal` | Kuantitas/berat dan nilai baris |
| `pesanan.subtotal`, `diskon`, `total_harga` | Diskon level pesanan |

**Alur aktual**

1. Pesanan dapat berisi satu atau banyak `detail_pesanan`.
2. `subtotal` pesanan = jumlah `harga × jumlah` seluruh detail.
3. Diskon diterapkan pada level pesanan (`pesanan.diskon`), bukan per detail.
4. `topServices()` menghitung:
   - `COUNT(*)` per `nama_layanan` → jumlah baris detail, bukan jumlah pesanan.
   - `SUM(subtotal)` → nilai **gross sebelum diskon**.
   - Hanya mengecualikan pesanan `dibatalkan`.
5. UI menampilkan `service.total` dengan label "order", padahal itu jumlah baris layanan.

**Kesesuaian PRD v2.0.0**

- 4.4: konflik multi-layanan per pesanan.
- 10: diskon level pesanan; laporan diskon per pesanan belum ada.
- 12.2E: layanan populer, jumlah penggunaan, nilai transaksi per layanan, tren — sebagian bisa dihitung, sebagian belum.

**Kesesuaian BI Requirements**

- Pada audit awal dokumen BI belum tersedia. Kini dokumen resmi tersedia di `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`; temuan teknis pada bagian ini tetap berlaku dan kesesuaian rinci dirujuk ke spesifikasi tersebut.
- Data memungkinkan pemisahan:
  - jumlah pesanan (`COUNT(DISTINCT id_pesanan)`),
  - jumlah baris layanan (`COUNT(*)`),
  - total kuantitas/berat (`SUM(jumlah)` per satuan),
  - nilai penjualan per layanan (`SUM(subtotal)`).
- Namun **nilai bersih per layanan setelah diskon** tidak dapat dihitung tanpa aturan alokasi diskon.

**Kesenjangan data**

- Jenis diskon (Rp/% ) tidak disimpan.
- Tidak ada diskon per layanan.
- Tidak ada aturan alokasi diskon ke layanan.
- `topServices` memakai gross, bukan net.
- Tidak ada snapshot `jenis_layanan`/`jenis_finishing` pada detail (hanya `nama_layanan` dan `satuan`).

**Risiko terhadap akurasi BI**

- Sedang–tinggi. "Layanan terlaris" bisa berarti jumlah pesanan, jumlah baris, atau nilai; saat ini campuran.
- Nilai penjualan per layanan bisa overstated karena diskon tidak dialokasikan.
- Perubahan nama layanan master tidak memengaruhi snapshot (baik), tetapi pengelompokan berdasarkan `nama_layanan` dapat memecah layanan yang sama jika nama berubah.

**Status: PARTIAL.**

---

### F. Logistics Intelligence

**File/komponen yang diperiksa**

- `backend/app/Models/AntarJemput.php`
- `backend/app/Models/RiwayatAntarJemput.php`
- `backend/database/migrations/2026_11_15_174630_create_antar_jemput_table.php`
- `backend/database/migrations/2026_11_24_000200_add_landing_delivery_request_to_antar_jemput_table.php`
- `backend/database/migrations/2026_11_24_000300_add_pickup_journey_statuses.php`
- `backend/app/Http/Controllers/Api/V1/DeliveryTaskController.php`
- `backend/app/Http/Controllers/Api/V1/LandingDeliveryController.php`
- `backend/app/Http/Resources/Api/V1/DeliveryTaskResource.php`
- `backend/app/Http/Controllers/Api/V1/DashboardController.php` (`operationalMetrics`, `courierMetrics`)

**Model dan relasi**

- `AntarJemput` belongsTo `Pesanan` (nullable), `User` sebagai `kurir`; hasMany `RiwayatAntarJemput`.
- `RiwayatAntarJemput` belongsTo `AntarJemput`, `User`.
- Satu pesanan dapat memiliki banyak `antar_jemput` (penjemputan dan pengantaran terpisah).

**Kolom relevan**

| Kolom | Catatan |
|---|---|
| `id_pesanan` | Nullable untuk permintaan landing |
| `sumber` | `internal`/`landing` |
| `id_kurir` | Nullable; `nullOnDelete` |
| `jenis_antar_jemput` | `penjemputan`/`pengantaran` |
| `status_antar_jemput` | Termasuk `menunggu_verifikasi`, `menuju_lokasi`, `menuju_laundry`, `pakaian_sampai_laundry` |
| `alamat_tujuan` | Teks bebas |
| `nama_penerima`, `no_hp_penerima` | Snapshot |
| `jadwal`, `tanggal_selesai` | Waktu |
| `catatan` | Teks |

**Alur aktual**

1. Permintaan landing membuat `antar_jemput` dengan `id_pesanan = null`, `sumber = landing`, status `menunggu_verifikasi`.
2. Karyawan memverifikasi → status `menunggu`; menolak → `gagal`.
3. Penugasan kurir mengubah status menjadi `ditugaskan`.
4. Kurir menerima tugas, menjalankan status perjalanan, lalu `selesai`.
5. Untuk `pengantaran`, status `selesai` otomatis menyelesaikan pesanan.
6. Penjemputan dan pengantaran dapat memakai kurir berbeda karena `id_kurir` per baris.

**Kesesuaian PRD v2.0.0**

- 7.2–7.4: pemisahan aktivitas, penugasan, dan kurir berbeda sudah didukung.
- 7.1: biaya logistik tidak tercatat.
- 4.1B: permintaan penjemputan bukan pesanan; implementasi benar (`id_pesanan` null), tetapi tidak ada tautan saat pesanan akhirnya dibuat.

**Kesesuaian BI Requirements**

- Pada audit awal dokumen BI belum tersedia. Kini dokumen resmi tersedia di `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`; temuan teknis pada bagian ini tetap berlaku dan kesesuaian rinci dirujuk ke spesifikasi tersebut.
- Aktivitas, status, timestamp, dan identitas kurir tersedia.
- Biaya logistik dan wilayah terstruktur tidak tersedia.

**Kesenjangan data**

- Tidak ada biaya/ongkos per tugas.
- Tidak ada jarak, wilayah, atau zona.
- Tidak ada tautan `antar_jemput` penjemputan landing ke `pesanan` yang dihasilkan.
- `id_kurir` menjadi `null` jika user dihapus → identitas historis hilang.
- Tidak ada snapshot nama kurir pada tugas.
- Tidak ada alasan gagal yang terstruktur (hanya `keterangan`).
- Tidak ada `deleted_at`; penghapusan pesanan menghapus tugas antar-jemput.

**Risiko terhadap akurasi BI**

- Sedang. Volume dan waktu aktivitas dapat dihitung.
- Analisis biaya per pengantaran/penjemputan tidak dapat dilakukan.
- Analisis wilayah tidak dapat dilakukan tanpa normalisasi alamat.
- Identitas kurir historis dapat hilang.

**Status: PARTIAL.**

---

### G. Existing Dashboard & KPI

**File/komponen yang diperiksa**

- `backend/app/Http/Controllers/Api/V1/DashboardController.php`
- `backend/app/Http/Resources/Api/V1/OrderResource.php`
- `backend/app/Http/Resources/Api/V1/PaymentResource.php`
- `dashboard/src/services/dashboard.ts`
- `dashboard/src/components/main/dashboard/laundry/mapping.ts`
- `dashboard/src/components/main/dashboard/laundry/OwnerInsights.vue`
- `dashboard/src/views/Dashboard/Laundry.vue`
- `dashboard/src/views/Reports/Index.vue`
- `docs/api-docs/08-dashboard-api.md`

**KPI yang sudah dihitung dan rumus aktual**

| KPI | Endpoint/metode | Rumus aktual | Catatan |
|---|---|---|---|
| `totalOrders` | `operationalMetrics` | `COUNT(pesanan)` | Semua status, termasuk batal |
| `completedOrders` | `operationalMetrics` | `COUNT(status = selesai)` | OK |
| `newOrdersToday` | `operationalMetrics` | `COUNT(tanggal_masuk = hari ini)` | OK |
| `doneToday` | `operationalMetrics` | `COUNT(tanggal_selesai = hari ini)` | OK |
| `revenue` | `operationalMetrics` | `SUM(pembayaran.jumlah_bayar)` status berhasil, **tanpa filter periode** | Semua waktu |
| `expenses` | `operationalMetrics` | `SUM(pengeluaran.jumlah)` bulan berjalan | Periode berbeda dari revenue |
| `unpaid` | `operationalMetrics` | `max(0, SUM(total_harga non-batal) − SUM(jumlah_bayar berhasil global))` | Tidak per pesanan; pembayaran pesanan batal tetap mengurangi |
| `queueWashing` | `operationalMetrics` | `COUNT(proses_laundry.status_proses = menunggu)` | Selalu bertambah, tidak pernah berkurang |
| `washingInProgress` | `operationalMetrics` | `COUNT(status_proses = pencucian)` | Selalu 0 |
| `finishing` | `operationalMetrics` | `COUNT(status_proses IN (pengeringan, finishing))` | Selalu 0 |
| `revenue chart` | `revenueChart` | `SUM(jumlah_bayar)` per tanggal pembayaran | Memakai `jumlah_bayar` |
| `payment_methods` | `paymentMethods` | `SUM(amount_applied)` per metode | Memakai `amount_applied` |
| `top_services` | `topServices` | `COUNT(*)`, `SUM(detail.subtotal)` gross | Bukan jumlah pesanan/net |
| `retention` | `customerRetention` | Group by `no_hp` | Bukan `customer_id` |
| `unpaidTracking` | `unpaidTracking` | Per pesanan: `total_harga − SUM(jumlah_bayar berhasil)` | Memakai `jumlah_bayar` |
| `net_income` | `netIncome` | `SUM(jumlah_bayar) − SUM(pengeluaran)` bulan ini | Disebut "Laba Bersih" di UI |

**Temuan konsistensi**

1. **Sumber nilai pembayaran tidak seragam**: `jumlah_bayar` vs `amount_applied`.
2. **Periode tidak seragam**: `revenue` all-time, `expenses` bulan ini, `net_income` bulan ini, chart 7/30 hari.
3. **`unpaid` agregat tidak sama dengan `unpaidTracking`**:
   - Agregat mengurangi total tagihan dengan seluruh pembayaran global, termasuk pembayaran pesanan yang dibatalkan.
   - `unpaidTracking` menghitung per pesanan dan mengecualikan pesanan batal.
4. **KPI antrean memakai `proses_laundry` yang tidak pernah diperbarui.**
5. **`net_income` dilabeli "Laba Bersih"**, bertentangan dengan PRD 13.5 dan kriteria 17.24.
6. **Retensi memakai `no_hp`**, bertentangan dengan keputusan `customer_id`.
7. **`EmployeeActivity` dan riwayat kurir menampilkan aktivitas individu.** Q-24 sudah menetapkan bahwa aktivitas individu hanya boleh menjadi jejak audit, bukan ranking kinerja. Implementasi saat ini belum membuat ranking, tetapi tampilan harus dipastikan tidak berubah menjadi penilaian atau perbandingan produktivitas individu.
8. **`Reports/Index.vue` bukan laporan periodik**: halaman ini merender ulang widget dashboard, tanpa filter periode khusus, tanpa tabel rincian, tanpa ekspor.
9. **Tidak ada KPI diskon, refund, ketepatan waktu, volume berat, atau piutang per umur.**

**Kesesuaian PRD v2.0.0**

- 12.2: sebagian indikator tersedia, tetapi beberapa belum ada dan beberapa salah rumus.
- 13: pemisahan laporan belum diterapkan.
- 14: periode, perbandingan, drill-down, dan ekspor belum tersedia.

**Kesesuaian BI Requirements**

- Pada audit awal dokumen BI belum tersedia. Kini dokumen resmi tersedia di `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`; temuan teknis pada bagian ini tetap berlaku dan kesesuaian rinci dirujuk ke spesifikasi tersebut.

**Status: PARTIAL, dengan konsistensi KPI NOT READY.**

---

### H. Export Readiness

**File/komponen yang diperiksa**

- `backend/composer.json`
- `backend/vendor/barryvdh/laravel-dompdf`
- `dashboard/package.json`
- `dashboard/src/views/Reports/Index.vue`
- `dashboard/src/components/main/dashboard/laundry/*`
- `backend/routes/api.php`
- `backend/app/Http/Controllers/Api/V1/OrderController.php` (`receipt`)

**Temuan**

| Kebutuhan | Status | Bukti |
|---|---|---|
| Ekspor PDF laporan | **NOT READY** | `barryvdh/laravel-dompdf ^3.1` terpasang, tetapi tidak ada controller/view/template laporan yang memakainya. |
| Ekspor Excel | **NOT READY** | Tidak ada `maatwebsite/excel`, `phpoffice/phpspreadsheet`, atau library JS Excel. |
| Filter periode laporan | **PARTIAL** | Hanya `period=7d/30d/month` untuk chart revenue; tidak ada harian/mingguan/tahunan/rentang khusus. |
| Laporan periodik | **NOT READY** | Tidak ada endpoint `/reports`. `reports.view` hanya membuka halaman widget dashboard. |
| Drill-down | **PARTIAL** | `unpaid.list` dibatasi 10; daftar pesanan/pembayaran punya filter, tetapi belum terhubung dari angka laporan. |
| Definisi KPI sama dengan dashboard | **PARTIAL** | Belum ada laporan; definisi KPI dashboard sendiri belum konsisten. |
| Cetak struk | **READY** | `OrderController::receipt` menghasilkan PNG, bukan laporan PDF. |

**Kesesuaian PRD v2.0.0**

- 14.4 mewajibkan PDF dan Excel untuk periode harian, mingguan, bulanan, tahunan, dan rentang khusus. Belum terpenuhi.

**Status: NOT READY.**

---

## 5. Data Readiness Matrix

| Domain | Kapabilitas | Status | Bukti / Catatan |
|---|---|---|---|
| Customer | Master pelanggan & `customer_id` | **NOT READY** | Tidak ada model/tabel/kolom |
| Customer | Pelanggan baru vs berulang | **NEEDS VALIDATION** | Hanya bisa via `no_hp`, bertentangan dengan keputusan `customer_id` |
| Customer | Histori perubahan kontak | **NOT READY** | Snapshot per pesanan |
| Customer | Wilayah terstruktur | **NOT READY** | Hanya `alamat` teks bebas |
| Financial | Pembayaran berhasil | **PARTIAL** | `status_pembayaran` ada; verifikasi non-tunai tidak ada |
| Financial | `amount_applied` sebagai dasar pendapatan | **NOT READY** | Tidak diisi pada pembuatan pesanan |
| Financial | `amount_received` & kembalian | **PARTIAL** | Hanya pada `PaymentController`, tidak pada order creation |
| Financial | Piutang per pesanan | **PARTIAL** | Ada di `unpaidTracking`, tetapi field sumber tidak konsisten |
| Financial | Refund | **NOT READY** | Tidak ada tabel/model/endpoint |
| Financial | Verifikasi transfer/QRIS | **NOT READY** | Tidak ada endpoint di `develop` |
| Financial | Riwayat dan identitas percobaan pembayaran | **NOT READY** | Tidak ada `id_percobaan`, tautan antarpercobaan, atau `expires_at` per percobaan (Q-09.5) |
| Financial | Pencegahan double counting pembayaran ulang | **NOT READY** | Tidak ada idempotency atau validasi total `amount_applied` per pesanan |
| Expense | Pencatatan manual | **READY** | CRUD `/expenses` |
| Expense | Pengeluaran otomatis | **NOT READY** | Tidak ada pemanggilan dari transaksi |
| Expense | Status pengeluaran independen | **NOT READY** | Tidak ada `status_pengeluaran`; status tidak terpisah dari transaksi sumber (Q-12.5) |
| Expense | Biaya aktual transaksi batal tetap tercatat | **NOT READY** | Tidak ada penanda biaya benar-benar dikeluarkan/tidak dapat dikembalikan |
| Expense | Relasi ke transaksi sumber | **NOT READY** | Tidak ada `source_type`/`source_id` |
| Expense | Kategori standar | **PARTIAL** | Teks bebas |
| Operational | Pesanan & detail | **READY** | Tabel dan relasi lengkap |
| Operational | Riwayat status + timestamp | **READY** | `riwayat_status_pesanan` |
| Operational | Durasi pengerjaan aktual | **PARTIAL** | `proses_laundry.mulai_proses` tidak pernah diisi |
| Operational | Ketepatan waktu | **PARTIAL** | Bisa dihitung, definisi belum ditetapkan |
| Operational | KPI antrean | **NOT READY** | `proses_laundry` statis |
| Operational | Status `finishing` di DB | **NOT READY** | Migration belum diterapkan |
| Service | Snapshot layanan & harga | **READY** | `detail_pesanan` |
| Service | Jumlah pesanan vs baris layanan | **PARTIAL** | Bisa dibedakan, KPI saat ini mencampur |
| Service | Nilai bersih per layanan | **PARTIAL** | Diskon level pesanan, tanpa alokasi |
| Service | Jenis diskon tersimpan | **NOT READY** | Hanya nominal |
| Logistics | Aktivitas jemput/antar terpisah | **READY** | `antar_jemput.jenis_antar_jemput` |
| Logistics | Timestamp & status | **READY** | `jadwal`, `tanggal_selesai`, riwayat |
| Logistics | Kurir berbeda per aktivitas | **READY** | `id_kurir` per baris |
| Logistics | Identitas kurir historis | **PARTIAL** | `nullOnDelete`, tanpa snapshot nama |
| Logistics | Biaya logistik | **NOT READY** | Tidak ada kolom biaya |
| Logistics | Tautan pickup landing → pesanan | **NOT READY** | `id_pesanan` null dan tidak ditautkan |
| Dashboard | KPI pesanan dasar | **READY** | `operationalMetrics` |
| Dashboard | KPI keuangan konsisten | **NOT READY** | Field & periode tidak seragam |
| Dashboard | KPI layanan | **PARTIAL** | Gross, bukan net |
| Dashboard | KPI pelanggan | **NOT READY** | Berbasis `no_hp` |
| Dashboard | Filter periode lengkap | **NOT READY** | Hanya 3 periode chart |
| Dashboard | Drill-down penuh | **PARTIAL** | Terbatas 10 baris |
| Export | PDF | **NOT READY** | Library ada, implementasi tidak |
| Export | Excel | **NOT READY** | Library tidak ada |
| Export | Laporan periodik | **NOT READY** | Tidak ada endpoint laporan |
| Environment | Migration & seed siap pakai | **NOT READY** | DB kosong, migration simplify belum jalan |
| Testing | Test BI/pembayaran di `develop` | **PARTIAL** | `PaymentIntegrityTest` hanya di branch lokal |

---

## 6. Temuan dan Risiko

| ID | Tingkat | Temuan | Bukti | Dampak BI |
|---|---|---|---|---|
| F-01 | **Kritis** | `amount_applied` tidak diisi saat pembayaran dibuat bersama pesanan | `OrderController.php` baris 365–375 | Pendapatan dari pembayaran awal hilang jika BI memakai `amount_applied` |
| F-02 | **Kritis** | Tidak ada `customer_id`/master pelanggan | `Pesanan.php`, migration `create_pesanan_table` | Metrik pelanggan baru/berulang/retensi tidak valid |
| F-03 | **Kritis** | Tidak ada refund | Tidak ada model/tabel/route | Refund tidak dapat dilaporkan; PRD 9 tidak terpenuhi |
| F-04 | **Kritis** | Tidak ada pengeluaran otomatis & biaya logistik | `PengeluaranController`, `antar_jemput` | Selisih pendapatan–pengeluaran overstated |
| F-05 | **Kritis** | KPI memakai field & periode berbeda | `DashboardController` baris 213, 332, 362, 471, 511 | Angka dashboard tidak konsisten dengan rincian |
| F-06 | **Kritis** | `proses_laundry` tidak pernah diperbarui | Hanya `create` dengan `menunggu` di `OrderController` | KPI antrean/WIP/finishing salah |
| F-07 | **Tinggi** | DB lokal belum menjalankan migration status baru | `migrations` table, enum `pesanan` | Status `finishing` gagal disimpan |
| F-08 | **Tinggi** | Tidak ada endpoint verifikasi pembayaran non-tunai | `routes/api.php`, `PaymentController` | Pembayaran `menunggu` tidak pernah menjadi `berhasil` |
| F-09 | **Tinggi** | Karyawan dapat membuat pembayaran `berhasil` untuk transfer/QRIS | `RolePermissionSeeder` baris 160; `StoreOrderRequest` baris 51 | Tidak ada pemisahan kewenangan verifikasi |
| F-10 | **Tinggi** | Pembatalan dapat dilakukan hampir kapan saja | `OrderController::updateStatus` | Angka batal tidak sesuai PRD; refund tidak tercatat |
| F-11 | **Tinggi** | Multi-layanan per pesanan | `StoreOrderRequest` `detail_pesanan` array | Konflik definisi "jumlah pesanan" vs "jumlah layanan" |
| F-12 | **Tinggi** | Label "Laba Bersih" | `OwnerInsights.vue` baris 37 | Bertentangan dengan PRD 13.5 |
| F-13 | **Tinggi** | Tidak ada laporan periodik/ekspor | `Reports/Index.vue`, `routes/api.php` | PRD 14 tidak terpenuhi |
| F-14 | **Sedang** | `topServices` memakai gross & `COUNT(*)` | `DashboardController` baris 430–442 | "Layanan terlaris" ambigu |
| F-15 | **Sedang** | Jenis diskon tidak disimpan | `pesanan.diskon` | Laporan diskon tidak bisa membedakan Rp/% |
| F-16 | **Sedang** | Retensi pelanggan berbasis `no_hp` | `customerRetention` baris 445–466 | Duplikasi/merge pelanggan salah |
| F-17 | **Sedang** | Permintaan landing tidak ditautkan ke pesanan | `LandingDeliveryController`; `id_pesanan` null | Konversi pickup → order tidak dapat diukur |
| F-18 | **Sedang** | `id_kurir` null saat user dihapus | `antar_jemput` migration | Histori kurir hilang |
| F-19 | **Sedang** | Tidak ada soft delete | Migration pesanan/pembayaran | Histori dapat hilang permanen |
| F-20 | **Sedang** | Database lokal kosong & seeder belum jalan | Hasil `SELECT COUNT(*)` | Tidak ada data untuk validasi BI |
| F-21 | **Rendah** | `pengeluaran.jumlah` boleh 0 | `PengeluaranController` `min:0` | Pengeluaran nol dapat mengotori data |
| F-22 | **Rendah** | `tanggal_pembayaran` request diabaikan | `PaymentController::store` selalu `now()` | Tidak bisa mencatat pembayaran backdate |
| F-23 | **Tinggi** | Tidak ada identitas/riwayat percobaan pembayaran ulang | Tidak ada field percobaan, tautan, atau batas per percobaan | Q-09.5 belum dapat diterapkan; riwayat pembayaran tidak dapat ditelusuri per percobaan |
| F-24 | **Tinggi** | Tidak ada status pengeluaran independen dan penanda biaya benar-benar dikeluarkan | `Pengeluaran` hanya kolom manual tanpa status/source | Q-12.5 belum dapat diterapkan; biaya aktual transaksi batal berisiko understate |

---

## 7. Status Keputusan dan Dampak Teknis

### 7.1 Ringkasan Keputusan Final Q-01 s.d. Q-30

Seluruh keputusan berikut sudah final. Detail lengkap dan catatan dampak tersedia di `docs/bi/BI_AUDIT_DECISION_LOG.md`.

| ID | Topik | Keputusan Owner | Status |
|---|---|---|---|
| Q-01 | Dokumen BI | BI Requirements Specification v2.0.0 adalah dokumen resmi pendamping PRD v2.0.0. | **Final** |
| Q-02 | Identitas pelanggan | Gunakan `customer_id` dengan master pelanggan. | **Final** |
| Q-03 | Layanan per pesanan | Satu pesanan dapat memiliki beberapa layanan; BI menganalisis per baris layanan. | **Final** |
| Q-04 | Alur status | Menunggu → Diproses → Finishing → Selesai. | **Final** |
| Q-05 | `siap_diambil` | Sub-status Finishing. | **Final** |
| Q-06 | Batas pembatalan | Hanya saat Menunggu. | **Final** |
| Q-07 | Refund | 100% atas pembayaran berhasil yang diterima untuk pembatalan yang memenuhi aturan, persetujuan Owner, pencatatan terpisah. | **Final** |
| Q-08 | Verifikasi transfer/QRIS | Owner dan Admin boleh memverifikasi; Karyawan hanya mencatat pembayaran. | **Final** |
| Q-09 | Kedaluwarsa pembayaran | Transfer/QRIS pending maksimal 1 jam sejak pesanan dibuat; kedaluwarsa tidak diverifikasi normal; pembukaan kembali hanya dengan persetujuan Owner sebagai pengecualian. | **Final** |
| Q-09.5 | Pembayaran ulang setelah kedaluwarsa | Pembayaran ulang pada pesanan yang sama; jendela baru 1 jam; pesanan tidak dibuat ulang; riwayat percobaan dipertahankan; tiap percobaan dapat dibedakan; kedaluwarsa tidak diverifikasi normal; pembukaan kembali tetap butuh Owner; tidak ada double counting. | **Final** |
| Q-10 | Sumber nilai pembayaran | `amount_applied` menjadi dasar BI; backfill historis harus tervalidasi. | **Final** |
| Q-11 | Kembalian tunai | `amount_received`, `amount_applied`, `change_amount` dicatat terpisah. | **Final** |
| Q-12 | Pengeluaran | Komponen wajib; otomatis jika nominal tersedia dari transaksi sistem, manual jika tidak; nominal aktual; duplikasi ditolak; dicatat saat kurir menyelesaikan tugas. | **Final** |
| Q-12.5 | Pembatalan transaksi sumber | Aturan terbaru: status pengeluaran terpisah; biaya belum dikeluarkan dapat dibatalkan; biaya sudah dikeluarkan dan tidak dapat dikembalikan tetap tercatat dan masuk laporan; riwayat audit tetap ada. Aturan lama superseded. | **Final — revisi** |
| Q-13 | Kategori pengeluaran | Master kategori yang dikelola Owner. | **Final** |
| Q-14 | Alokasi diskon | Diskon pesanan dialokasikan proporsional ke detail layanan. | **Final** |
| Q-15 | Jenis diskon | Mendukung persentase dan nominal Rupiah; jenis dan nilai harus tertelusur. | **Final** |
| Q-16 | Pembayaran pesanan batal | Diproses melalui refund dan tidak dihitung sebagai pendapatan. | **Final** |
| Q-17 | Periode dan istilah | Harian, mingguan, bulanan, tahunan; ganti "Laba Bersih" menjadi "Selisih Pendapatan dan Pengeluaran". | **Final** |
| Q-18 | Wilayah logistik | Sampai kecamatan dan kota/kabupaten. | **Final** |
| Q-19 | Tautan pickup landing | Ditautkan ke pesanan setelah pakaian diterima dan diperiksa di outlet. | **Final** |
| Q-20 | Histori kurir | Soft delete user. | **Final** |
| Q-21 | Retensi data | Soft delete/void dengan jejak audit, bukan hard delete biasa. | **Final** |
| Q-22 | Ketepatan waktu | `estimasi_selesai` dibandingkan dengan `tanggal_selesai`. | **Final** |
| Q-23 | Konfirmasi selesai | Oleh kurir atau petugas outlet sesuai jenis pengantaran. | **Final** |
| Q-24 | Aktivitas individu | Jejak audit, bukan ranking kinerja. | **Final** |
| Q-25 | Ekspor | PDF dan Excel sama-sama dibutuhkan. | **Final** |
| Q-26 | Pemetaan pelanggan historis | Pencocokan otomatis berdasarkan nomor telepon, tetapi hasilnya ditinjau/diperbaiki Owner/Admin sebelum valid; data ambigu tidak digabung otomatis. | **Final** |
| Q-27 | Master wilayah | Master lokal di database, sumber resmi Kemendagri/BIG, pembaruan terkontrol. | **Final** |
| Q-28 | Perlakuan data void | Data void disimpan dan ditampilkan terpisah untuk audit, tetapi tidak masuk KPI transaksi aktif maupun pendapatan. | **Final** |
| Q-29 | Alokasi diskon | Presisi penuh dengan distribusi sisa pembulatan agar total alokasi sama persis dengan diskon pesanan. | **Final** |
| Q-30 | Retensi pelanggan | Cohort Analysis berdasarkan `customer_id` dan pesanan pertama yang valid. | **Final** |

### 7.2 Q-09 — Final, tetapi Fondasi Teknis Belum Ada

**Keputusan final:** batas pending 1 jam sejak pesanan dibuat untuk transfer/QRIS; pembayaran kedaluwarsa tidak boleh diverifikasi normal meskipun bukti dikirim sebelum batas; pelanggan membayar ulang; pembukaan kembali hanya dengan persetujuan Owner sebagai pengecualian.

**Kondisi teknis saat ini:**

- Status pembayaran yang tersedia: `berhasil`, `menunggu`, `dibatalkan`.
- Belum ada endpoint verifikasi/penolakan pada `develop`.
- Belum ada `expires_at`, `expired_at`, `verified_at`, `verified_by`, atau alur pembukaan kembali.
- Pembayaran `menunggu` tidak pernah berubah status dan tidak pernah menjadi pendapatan.
- Tidak ada pembatalan otomatis pesanan karena pembayaran kedaluwarsa; keputusan tersebut juga tidak diminta Q-09.

**Dampak:** mesin kedaluwarsa, KPI pembayaran pending/kedaluwarsa, dan laporan pembukaan kembali belum dapat diimplementasikan. Ini adalah blocker teknis, bukan pertanyaan bisnis.

### 7.2.1 Q-09.5 — Final, tetapi Riwayat Percobaan Belum Ada

**Keputusan final:** pembayaran ulang boleh dilakukan pada pesanan yang sama dengan jendela baru 1 jam; pesanan tidak dibuat ulang; riwayat percobaan sebelumnya tetap dipertahankan; setiap percobaan dapat dibedakan dan ditelusuri; pembayaran kedaluwarsa tidak diverifikasi normal; pembukaan kembali tetap memerlukan Owner; penghitungan ganda dicegah.

**Kondisi teknis saat ini:**

- `pembayaran` tidak memiliki identitas percobaan, tautan antarpercobaan, penanda percobaan terakhir, atau kunci idempotency.
- `expires_at` belum ada, baik untuk percobaan awal maupun pembayaran ulang.
- Tidak ada tampilan riwayat percobaan; tidak ada validasi agar total `amount_applied` per pesanan tidak melebihi `total_harga`.
- Tidak ada perlakuan khusus untuk dana dari percobaan kedaluwarsa yang benar-benar diterima.

**Detail final:** jendela 1 jam untuk pembayaran ulang dimulai sejak percobaan pembayaran baru dibuat. Dana dari percobaan kedaluwarsa yang benar-benar diterima secara default ditangani melalui refund; pembukaan kembali hanya dengan persetujuan Owner.

**Dampak:** KPI percobaan pembayaran, riwayat pembayaran ulang, dan pencegahan double counting belum dapat diimplementasikan karena struktur percobaan, `expires_at` per percobaan, status kedaluwarsa, dan relasi refund belum tersedia. Ini adalah blocker teknis, bukan keputusan bisnis yang terbuka.

### 7.3 Q-12 dan Q-12.5 — Final, tetapi Fondasi Teknis Belum Ada

**Keputusan final Q-12:** komponen wajib meliputi biaya operasional penjemputan/pengantaran, transportasi kurir, bahan laundry, listrik dan air, serta biaya operasional lain; otomatis jika nominal tersedia dari transaksi sistem, manual jika tidak; nominal aktual; duplikasi ditolak; pengeluaran otomatis dicatat saat kurir menyelesaikan tugas.

**Keputusan final Q-12.5 (menggantikan aturan lama):** status pengeluaran terpisah dari status transaksi sumber; jika transaksi batal sebelum biaya benar-benar dikeluarkan, pengeluaran dapat dibatalkan; jika biaya sudah dikeluarkan dan tidak dapat dikembalikan, pengeluaran tetap tercatat dan tetap masuk laporan; riwayat pembatalan dan perubahan status tetap tersedia untuk audit. Aturan lama "semua pengeluaran otomatis ikut dibatalkan" tidak berlaku.

**Kondisi teknis saat ini:**

- Hanya ada CRUD pengeluaran manual.
- Tidak ada relasi ke transaksi sumber, tidak ada `is_automatic`, tidak ada kunci anti-duplikasi.
- Tidak ada kolom biaya aktual pada `antar_jemput` atau transaksi sumber lain.
- Tidak ada pemicu otomatis saat kurir menyelesaikan penjemputan/pengantaran.
- Tidak ada mekanisme void pengeluaran dengan audit.
- Tidak ada `status_pengeluaran` yang independen dari status transaksi sumber.
- Tidak ada penanda apakah biaya benar-benar dikeluarkan dan tidak dapat dikembalikan.

**Dampak:** laporan pengeluaran lengkap, biaya logistik per tugas, dan Selisih Pendapatan dan Pengeluaran belum dapat dianggap final. Ini adalah blocker teknis, bukan pertanyaan bisnis.

**Detail operasional Q-12.5 final:** Owner/Admin dengan `finance.manage` menetapkan bahwa biaya benar-benar dikeluarkan; Karyawan/Kurir hanya melaporkan. Nota, kuitansi, atau bukti transfer wajib dicatat sebelum status biaya ditetapkan. Biaya tidak dapat dikembalikan tetap menjadi pengeluaran `berlaku` dengan nominal aktual, penanda khusus, referensi transaksi sumber, dan riwayat perubahan.

**Catatan teknis untuk ditinjau Owner:** tabel `pengeluaran` saat ini belum memiliki status independen, bukti, penanda tidak dapat dikembalikan, `source_type`/`source_id`, atau kunci anti-duplikasi. Pemilihan nama field dan mekanisme bukti bukan keputusan bisnis baru.

### 7.4 Q-26 s.d. Q-30 — Final, tetapi Implementasi Belum Ada

| ID | Keputusan final | Kondisi teknis | Dampak |
|---|---|---|---|
| Q-26 | Pencocokan pelanggan historis otomatis berdasarkan nomor telepon; hasil ditinjau/diperbaiki Owner/Admin; data ambigu tidak digabung otomatis. | Tidak ada master pelanggan, `customer_id`, atau antarmuka review. | KPI pelanggan historis dan backfill belum dapat dijalankan. |
| Q-27 | Master wilayah lokal di database, sumber resmi Kemendagri/BIG, pembaruan terkontrol. | Tidak ada tabel master wilayah; alamat teks bebas. | Analisis wilayah dan validasi alamat belum dapat dilakukan. |
| Q-28 | Data void disimpan dan ditampilkan terpisah untuk audit; tidak masuk KPI aktif maupun pendapatan. | Tidak ada soft delete/void atau laporan audit void. | Filter KPI dan laporan audit void belum dapat diterapkan. |
| Q-29 | Alokasi diskon presisi penuh dengan distribusi sisa agar total sama persis. | Diskon hanya level pesanan; belum ada algoritma alokasi. | Nilai neto per layanan dan rekonsiliasi diskon belum final. |
| Q-30 | Retensi kohort berdasarkan `customer_id` dan pesanan pertama valid. | Retensi dashboard memakai `no_hp`. | KPI retensi belum dapat dipertanggungjawabkan. |

### 7.5 Dampak pada Pekerjaan

**Tidak lagi terblokir oleh keputusan bisnis:** seluruh Q-01 s.d. Q-30, Q-09.5, dan Q-12.5 versi terbaru sudah final. Aturan lama Q-12.5 tidak berlaku.

**Terblokir oleh fondasi teknis:**

- Mesin kedaluwarsa pembayaran, pembukaan kembali Owner, dan riwayat percobaan pembayaran ulang dengan pencegahan double counting (Q-09, Q-09.5).
- Mesin pengeluaran otomatis/manual, biaya aktual transaksi sumber, anti-duplikasi, status pengeluaran independen, dan penanda biaya tidak dapat dikembalikan (Q-12, Q-12.5).
- Backfill `customer_id` historis dan antarmuka review (Q-26).
- Master wilayah dan analisis wilayah (Q-27).
- Filter data void dan laporan audit void (Q-28).
- Alokasi diskon per baris yang presisi (Q-29).
- KPI retensi kohort (Q-30).

**Dapat dimulai tanpa menunggu keputusan baru:**

- Perbaikan integritas pembayaran (`amount_applied`, `amount_received`, `change_amount`).
- Verifikasi transfer/QRIS oleh Owner/Admin dan desain identitas percobaan pembayaran dengan jendela ulang 1 jam sejak percobaan baru dibuat.
- Master pelanggan untuk data baru.
- Refund dan master kategori pengeluaran, termasuk desain status pengeluaran independen sesuai detail final Q-12.5.
- Migration status dan penegakan alur.
- Soft delete/void.
- Kerangka laporan dan ekspor.
- Penyusunan algoritma alokasi diskon dan pengujiannya.

**Detail lanjutan:** Q-09.5 dan Q-12.5 sudah ditetapkan Owner dan mengikat. Yang tersisa adalah catatan teknis atas field/relasi yang belum tersedia; catatan tersebut tidak menambah keputusan bisnis.

---

## 8. Rekomendasi

Rekomendasi disusun berdasarkan keputusan Owner Q-01 s.d. Q-30 dan temuan teknis audit. **Belum ada implementasi yang dilakukan.**

### 8.1 Fondasi Keuangan

1. **Gunakan `amount_applied` sebagai satu-satunya dasar penerimaan BI** (Q-10). Ganti seluruh KPI, resource, dan laporan yang masih memakai `jumlah_bayar`.
2. **Isi `amount_received`, `amount_applied`, dan `change_amount` secara konsisten** pada semua jalur pembayaran, termasuk pembuatan pesanan (Q-11).
3. **Tambahkan verifikasi transfer/QRIS oleh Owner/Admin** dengan pencatatan waktu dan verifikator (Q-08).
4. **Terapkan kedaluwarsa 1 jam sejak pesanan dibuat** untuk transfer/QRIS, status kedaluwarsa, dan alur pembukaan kembali khusus Owner dengan audit (Q-09).
4a. **Bangun percobaan pembayaran ulang pada pesanan yang sama** dengan jendela baru 1 jam, identitas/tautan percobaan, idempotency, dan riwayat yang dapat ditampilkan; cegah double counting (Q-09.5). Tunggu Owner untuk titik awal jendela ulang dan perlakuan dana kedaluwarsa yang diterima.
5. **Bangun tabel dan alur refund** dengan persetujuan Owner dan pencatatan terpisah (Q-07, Q-16).
6. **Hitung piutang per pesanan**, kecualikan pesanan batal, dan jangan kurangi piutang dengan pembayaran pending atau kedaluwarsa (Q-10, Q-16).
7. **Ganti label "Laba Bersih"** menjadi "Selisih Pendapatan dan Pengeluaran" (Q-17).

### 8.2 Fondasi Pelanggan

1. **Buat master pelanggan dan `customer_id`** (Q-02).
2. **Hentikan penggunaan `no_hp` sebagai identitas BI** setelah `customer_id` tersedia.
3. **Bangun pencocokan historis otomatis berdasarkan nomor telepon** dengan antarmuka review dan koreksi Owner/Admin; data ambigu tidak digabung otomatis (Q-26).
4. **Tambahkan master wilayah lokal** sampai kecamatan dan kota/kabupaten, bersumber Kemendagri/BIG, dengan pembaruan terkontrol (Q-18, Q-27).
5. **Terapkan retensi kohort** berdasarkan `customer_id` dan pesanan pertama valid (Q-30).

### 8.3 Fondasi Pengeluaran

1. **Catat komponen biaya wajib** sesuai Q-12 dan sediakan nominal aktual pada transaksi sumber.
2. **Buat master kategori pengeluaran** yang dikelola Owner (Q-13).
3. **Tambahkan relasi pengeluaran ke transaksi sumber** (`source_type`, `source_id`, `is_automatic`) dan kunci anti-duplikasi.
4. **Bangun pemicu otomatis** saat kurir menyelesaikan penjemputan/pengantaran, serta formulir manual untuk biaya tanpa nominal sistem (Q-12).
5. **Terapkan Q-12.5 versi terbaru:** status pengeluaran independen dari transaksi sumber; pengeluaran dibatalkan hanya jika biaya belum benar-benar dikeluarkan; biaya yang sudah dikeluarkan dan tidak dapat dikembalikan tetap `berlaku`, memuat nominal aktual, dan masuk laporan; riwayat status tetap diaudit. Jangan pakai aturan lama.
6. **Jangan menganggap seluruh biaya operasional dapat dihitung otomatis** jika nominal aktual tidak tersedia.
7. **Ajukan kepada Owner** penentu biaya benar-benar dikeluarkan, bukti yang diperlukan, dan representasi biaya tidak dapat dikembalikan sebelum mekanisme pembatalan pengeluaran dianggap final.

### 8.4 Fondasi Operasional

1. **Selaraskan alur status** dengan Q-04 dan jadikan `siap_diambil` sub-status Finishing (Q-05).
2. **Tegakkan pembatalan hanya saat Menunggu** (Q-06).
3. **Jalankan migration status** dan pastikan enum database sesuai kode.
4. **Gunakan status pesanan untuk KPI antrean**, bukan `proses_laundry` yang belum diperbarui.
5. **Tetapkan konfirmasi selesai** oleh kurir atau petugas outlet sesuai jenis pemenuhan (Q-23).
6. **Hitung ketepatan waktu** dari `estimasi_selesai` dan `tanggal_selesai` (Q-22).
7. **Tambahkan timestamp tahap** jika analisis bottleneck ingin dilakukan.

### 8.5 Fondasi Layanan dan Diskon

1. **Simpan jenis diskon dan nilai asli** (Q-15).
2. **Alokasikan diskon proporsional ke baris layanan** (Q-14).
3. **Terapkan presisi penuh dan distribusi sisa pembulatan** agar total alokasi sama persis dengan diskon pesanan (Q-29).
4. **Batasi diskon maksimal subtotal pesanan** dan pastikan nilai neto baris tidak negatif.
5. **Pisahkan KPI jumlah pesanan, jumlah baris, kuantitas, dan nilai layanan** (Q-03).

### 8.6 Fondasi Logistik dan Audit

1. **Tautkan pickup landing ke pesanan** setelah pakaian diperiksa (Q-19).
2. **Tambahkan master wilayah lokal dan relasi wilayah** (Q-18, Q-27).
3. **Terapkan soft delete user** untuk histori kurir (Q-20).
4. **Terapkan soft delete/void** pada pesanan dan pembayaran dengan jejak audit (Q-21).
5. **Tampilkan data void terpisah untuk audit** dan pastikan tidak masuk KPI aktif maupun pendapatan (Q-28).
6. **Pertahankan aktivitas individu sebagai jejak audit**, tanpa ranking (Q-24).

### 8.7 Laporan dan Ekspor

1. **Bangun endpoint laporan** dengan filter periode harian/mingguan/bulanan/tahunan/rentang khusus (Q-17).
2. **Gunakan definisi KPI tunggal** dari `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`.
3. **Sediakan PDF** menggunakan `barryvdh/laravel-dompdf` yang sudah terpasang.
4. **Tambahkan library Excel** (mis. `maatwebsite/excel` atau `phpoffice/phpspreadsheet`).
5. **Pastikan ringkasan dan rincian berasal dari query yang sama**.
6. **Sediakan drill-down** dari setiap angka ke transaksi sumber, termasuk audit void, pembayaran kedaluwarsa, dan kohort.
7. **Sediakan PDF dan Excel untuk semua laporan** (Q-25).
8. **Sediakan laporan audit data void terpisah**, laporan percobaan pembayaran (termasuk pembayaran ulang), dan laporan status pengeluaran termasuk biaya aktual dari transaksi batal (Q-28, Q-09, Q-09.5, Q-12.5).

### 8.8 Backfill dan Lingkungan

1. **Jangan jalankan backfill pada tugas dokumentasi ini.**
2. **Periksa data historis** sebelum menentukan nilai `amount_applied`.
3. **Jangan mengasumsikan `jumlah_bayar = amount_applied`**.
4. **Gunakan prosedur dry-run, rekonsiliasi, persetujuan Owner, eksekusi transaksional, dan validasi pasca-backfill** (lihat `BI_IMPLEMENTATION_READINESS.md`).
5. **Jalankan seeder** pada database pengembangan.
6. **Terapkan migration `2026_11_28_000001_simplify_order_statuses`** setelah diselaraskan dengan Q-04.
7. **Tambahkan test** untuk pembuatan pesanan + pembayaran, verifikasi, kedaluwarsa, pembukaan kembali, pembayaran ulang dan anti-double counting, refund, piutang, pengeluaran otomatis, status pengeluaran independen, biaya aktual transaksi batal, void, alokasi diskon, dan KPI.

---

## 9. Kesimpulan

**Kesiapan dokumentasi BI: SELESAI untuk Q-01 s.d. Q-30, Q-09.5, dan Q-12.5 versi terbaru.**
**Kesiapan implementasi BI: PARTIAL — seluruh keputusan bisnis final, tetapi fondasi data belum siap untuk BI keuangan, pelanggan, pengeluaran otomatis, dan kohort.**

| Area | Kesiapan | Catatan |
|---|---|---|
| Dokumen BI | **READY** | BI Requirements Specification v2.0.0 (revisi 2.0.0-r4), log keputusan 1.3.0, proposal PRD revisi 1.1.0, dan roadmap tersedia |
| Keputusan bisnis | **READY (31 final + revisi Q-12.5 + detail lanjutan)** | Tidak ada keputusan bisnis terbuka; P-01 s.d. P-18 disetujui sebagai dasar revisi PRD; PRD resmi belum diubah |
| Data pesanan & layanan | **PARTIAL** | Struktur dan multi-layanan siap; diskon neto belum |
| Riwayat status & timestamp | **READY** | Jejak tersedia; `proses_laundry` tidak diperbarui |
| Pembayaran | **NOT READY** | Field integritas ada, tetapi tidak konsisten dan tidak lengkap; expiry, verifikasi, dan riwayat percobaan belum ada |
| Refund | **NOT READY** | Tabel/model/endpoint belum ada |
| Pelanggan | **NOT READY** | Tanpa `customer_id`; pemetaan historis belum ada |
| Pengeluaran otomatis | **NOT READY** | Komponen sudah diputuskan; biaya aktual, relasi sumber, status independen, dan mesin belum ada |
| Logistik | **PARTIAL** | Aktivitas tersedia; biaya, wilayah, tautan pickup belum |
| Dashboard/KPI | **PARTIAL** | Angka belum konsisten; beberapa KPI belum siap |
| Ekspor PDF/Excel | **NOT READY** | PDF library ada, implementasi belum; Excel library belum ada |
| Lingkungan & migration | **NOT READY** | DB kosong, migration status belum jalan |
| Backfill | **NOT READY** | Prosedur sudah direkomendasikan, belum dijalankan |

**Area yang harus diselesaikan terlebih dahulu:**

1. `amount_applied` dan integritas pembayaran.
2. Verifikasi transfer/QRIS, kedaluwarsa 1 jam, pembukaan kembali Owner, dan riwayat percobaan pembayaran ulang dengan anti-double counting.
3. `customer_id`, master pelanggan, dan alur review pemetaan historis.
4. Refund, termasuk perlakuan dana percobaan kedaluwarsa yang diterima setelah Owner menetapkan.
5. Biaya aktual transaksi sumber, mesin pengeluaran otomatis/manual, dan status pengeluaran independen sesuai Q-12.5.
6. Alur status, `siap_diambil`, dan pembatalan.
7. Soft delete/void, audit trail, dan laporan audit void.
8. Master wilayah lokal dan relasi wilayah.
9. Alokasi diskon presisi penuh dan retensi kohort.
10. Konsistensi KPI, periode, dan drill-down.
11. Migration status, seeder, dan data uji.
12. Laporan serta ekspor PDF/Excel.
13. Backfill tervalidasi untuk data historis.

Pekerjaan dokumentasi berhenti di sini. Tidak ada implementasi, migration, API, backfill, atau perbaikan kode yang dilakukan. Seluruh keputusan bisnis utama sudah final; pekerjaan implementasi menunggu persetujuan Owner untuk tahap berikutnya dan penegasan detail lanjutan Q-09.5/Q-12.5. Tidak ada status blocker yang diubah menjadi READY tanpa implementasi dan bukti pengujian.

---

## Lampiran — File Utama yang Diperiksa

**Backend**

- `backend/app/Models/Pesanan.php`
- `backend/app/Models/DetailPesanan.php`
- `backend/app/Models/Pembayaran.php`
- `backend/app/Models/Pengeluaran.php`
- `backend/app/Models/AntarJemput.php`
- `backend/app/Models/RiwayatStatusPesanan.php`
- `backend/app/Models/RiwayatAntarJemput.php`
- `backend/app/Models/RiwayatProsesLaundry.php`
- `backend/app/Models/ProsesLaundry.php`
- `backend/app/Models/Layanan.php`
- `backend/app/Http/Controllers/Api/V1/OrderController.php`
- `backend/app/Http/Controllers/Api/V1/PaymentController.php`
- `backend/app/Http/Controllers/Api/V1/DashboardController.php`
- `backend/app/Http/Controllers/Api/V1/DeliveryTaskController.php`
- `backend/app/Http/Controllers/Api/V1/PengeluaranController.php`
- `backend/app/Http/Controllers/Api/V1/LandingDeliveryController.php`
- `backend/app/Http/Controllers/Api/V1/LandingTrackController.php`
- `backend/app/Http/Resources/Api/V1/OrderResource.php`
- `backend/app/Http/Resources/Api/V1/PaymentResource.php`
- `backend/app/Http/Resources/Api/V1/DeliveryTaskResource.php`
- `backend/app/Http/Requests/Api/V1/Order/StoreOrderRequest.php`
- `backend/app/Http/Requests/Api/V1/Payment/StorePaymentRequest.php`
- `backend/routes/api.php`
- `backend/database/seeders/RolePermissionSeeder.php`
- `backend/database/seeders/LayananSeeder.php`
- `backend/database/seeders/WaktuLayananSeeder.php`
- `backend/database/seeders/MetodePembayaranSeeder.php`
- Seluruh migration pada `backend/database/migrations/`

**Frontend**

- `dashboard/src/services/dashboard.ts`
- `dashboard/src/stores/dashboard.ts`
- `dashboard/src/components/main/dashboard/laundry/mapping.ts`
- `dashboard/src/components/main/dashboard/laundry/OwnerInsights.vue`
- `dashboard/src/views/Dashboard/Laundry.vue`
- `dashboard/src/views/Reports/Index.vue`
- `dashboard/src/components/main/orders/OrderFormDialog.vue`
- `dashboard/src/components/main/orders/schema.ts`

**Dokumentasi**

- `docs/prd/prd-2.0.md`
- `docs/prd/prd-1.0.md`
- `docs/api-docs/05-orders-api.md`
- `docs/api-docs/07-payments.md`
- `docs/api-docs/08-dashboard-api.md`
- `docs/api-docs/09-expenses-api.md`
- `docs/WORKFLOW.md`
- `docs/bi/BI_AUDIT_DECISION_LOG.md`
- `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`
- `docs/bi/BI_IMPLEMENTATION_READINESS.md`
- `docs/bi/PRD_ALIGNMENT_PROPOSAL_v2.0.0.md`
- `docs/bi/BI_IMPLEMENTATION_ROADMAP.md`
