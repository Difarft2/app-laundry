# Log Keputusan Audit BI — Pemuda Laundry

| Informasi | Detail |
|---|---|
| Judul | BI Audit Decision Log |
| Produk | Pemuda Laundry |
| Versi | 1.3.0 |
| Tanggal | 29 November 2026 |
| Status | Resmi — Q-01 s.d. Q-30, Q-09.5, dan Q-12.5 versi terbaru final; detail lanjutan ditetapkan Owner; P-01 s.d. P-18 disetujui sebagai dasar revisi PRD; PRD resmi belum diubah |
| Pemilik keputusan | Owner Pemuda Laundry |
| Acuan bisnis | PRD v2.0.0 (`docs/prd/prd-2.0.md`) |
| Acuan BI | BI Requirements Specification v2.0.0 (`docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`) |
| Dokumen audit | `docs/bi/BI_DATA_READINESS_AUDIT.md` |
| Sifat pekerjaan | Dokumentasi dan analisis. Tidak ada kode, migration, database, API, konfigurasi, atau backfill yang diubah. |

---

## 1. Tujuan dan Kedudukan Dokumen

Dokumen ini mencatat keputusan Owner atas pertanyaan audit BI Q-01 sampai Q-30, keputusan tambahan Q-09.5, keputusan terbaru Q-12.5, detail lanjutan yang telah ditetapkan Owner, serta persetujuan P-01 s.d. P-18 sebagai dasar penyelarasan PRD. Aturan Q-12.5 pada dokumen ini adalah keputusan terbaru yang menggantikan aturan lama.

Kedudukan dokumen:

1. **PRD v2.0.0** tetap menjadi acuan utama proses dan aturan bisnis aplikasi.
2. **BI Requirements Specification v2.0.0** adalah dokumen resmi pendamping PRD untuk kebutuhan Business Intelligence.
3. **Log Keputusan Audit BI** ini menjadi catatan resmi keputusan Owner yang melandasi kedua dokumen tersebut.
4. Jika terjadi perbedaan, keputusan Owner yang tercatat di dokumen ini digunakan untuk menyelaraskan dokumentasi. Perubahan aturan bisnis tetap harus tercermin di PRD melalui persetujuan Owner.

---

## 2. Ringkasan Status

| Status | Jumlah | Keterangan |
|---|---:|---|
| Final | 31 | Q-01 s.d. Q-30 dan Q-09.5 (pembayaran ulang setelah kedaluwarsa) |
| Final — revisi | 1 | Q-12.5 menggunakan keputusan terbaru; aturan lama dinyatakan **digantikan** dan tidak berlaku |
| Pertanyaan bisnis terbuka | 0 | Tidak ada keputusan bisnis utama atau detail lanjutan yang masih menunggu Owner |
| Detail Q-09.5 final | 2 | Titik awal jendela 1 jam pembayaran ulang dan perlakuan default dana percobaan kedaluwarsa yang diterima |
| Detail Q-12.5 final | 3 | Penentu biaya benar-benar dikeluarkan, bukti wajib, dan representasi biaya tidak dapat dikembalikan |
| Persetujuan penyelarasan PRD | 18 | P-01 s.d. P-18 disetujui sebagai dasar revisi PRD; PRD resmi belum diubah |
| Implementasi teknis | 0 | Persetujuan PRD tidak otomatis menyetujui implementasi; pekerjaan tetap mengikuti roadmap bertahap |

Seluruh keputusan bisnis Q-01 s.d. Q-30, Q-09.5, Q-12.5 versi terbaru, dan detail lanjutannya sudah final dan ditetapkan Owner. Owner juga menyetujui P-01 s.d. P-18 sebagai dasar penyelarasan PRD. Persetujuan tersebut **tidak** berarti implementasi teknis otomatis disetujui, dan **tidak** mengubah PRD resmi pada tugas ini. Hasil revisi PRD wajib ditinjau Owner sebelum ditetapkan sebagai versi resmi. Keterbatasan teknis masih tercatat sebagai blocker implementasi, bukan perubahan keputusan bisnis. Catatan teknis untuk representasi field/relasi dimuat pada Bagian 4.2 dan 4.3 tanpa menambah keputusan bisnis baru.
---

## 3. Keputusan Owner Q-01 s.d. Q-25 dan Q-09.5

| ID | Topik | Keputusan Owner | Status | Dampak Dokumentasi dan Implementasi |
|---|---|---|---|---|
| Q-01 | Dokumen BI | BI Requirements Specification v2.0.0 adalah dokumen resmi pendamping PRD v2.0.0. | **Final** | Spesifikasi BI disusun sebagai `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`. Audit tidak lagi menganggap dokumen BI tidak tersedia. PRD tetap menjadi acuan proses bisnis. |
| Q-02 | Identitas pelanggan | Identitas pelanggan menggunakan `customer_id` dengan master pelanggan. | **Final** | Perlu tabel master pelanggan, kolom `customer_id` pada pesanan, dan pemetaan data historis. KPI pelanggan tidak boleh lagi berbasis `no_hp`. Pemetaan data lama mengikuti Q-26: otomatis berdasarkan nomor telepon, tetapi wajib ditinjau/diperbaiki Owner/Admin dan data ambigu tidak digabung otomatis. |
| Q-03 | Layanan per pesanan | Satu pesanan dapat mempunyai beberapa layanan dalam detail pesanan. BI menganalisis per baris layanan. | **Final** | Definisi "jumlah pesanan" dan "jumlah layanan" harus dipisahkan. PRD 4.4 perlu diselaraskan. Nilai per layanan dihitung dari `detail_pesanan`, bukan dari level pesanan saja. |
| Q-04 | Alur status | Alur utama: Menunggu → Diproses → Finishing → Selesai. | **Final** | PRD 6.1 perlu diselaraskan. Enum status, validasi transisi, dan KPI antrean harus mengikuti alur ini. Status lama `dicuci`, `dikeringkan`, `dilipat`, `disetrika` tidak lagi menjadi status utama. |
| Q-05 | Status `siap_diambil` | `siap_diambil` merupakan sub-status Finishing. | **Final** | Pada tampilan utama, `siap_diambil` diagregasi ke Finishing. Rincian sub-status tetap dapat ditampilkan. PRD perlu mencantumkan sub-status ini. |
| Q-06 | Batas pembatalan | Pesanan hanya boleh dibatalkan saat Menunggu. | **Final** | Validasi pembatalan harus menolak status selain Menunggu. Angka pembatalan dihitung dari transisi ke `dibatalkan` pada `riwayat_status_pesanan`. |
| Q-07 | Refund | Refund 100% untuk pembatalan yang memenuhi aturan, dengan persetujuan Owner dan pencatatan terpisah. | **Final** | Perlu entitas refund terpisah, alur persetujuan Owner, dan laporan refund. Refund 100% berarti seluruh pembayaran berhasil yang telah diterima untuk pesanan tersebut, bukan 100% nilai pesanan jika belum dibayar penuh (Q-16). Refund tidak boleh dicatat sebagai pembayaran negatif biasa atau pengeluaran operasional. |
| Q-08 | Verifikasi transfer/QRIS | Owner dan Admin boleh memverifikasi transfer/QRIS. Karyawan hanya mencatat pembayaran. | **Final** | Perlu pemisahan hak akses: pencatatan pembayaran, verifikasi, dan penolakan. Perlu jejak verifikator dan waktu verifikasi. Karyawan tidak boleh menetapkan pembayaran non-tunai menjadi berhasil. |
| Q-09 | Siklus pembayaran pending | Transfer bank dan QRIS memiliki batas pending **1 jam sejak pesanan dibuat**. Pembayaran yang kedaluwarsa tidak boleh diverifikasi secara normal, meskipun pelanggan menyatakan bukti sudah dikirim sebelum batas waktu; pelanggan harus membayar ulang. Pembayaran kedaluwarsa hanya dapat dibuka kembali untuk verifikasi dengan **persetujuan Owner** sebagai pengecualian, bukan verifikasi biasa. | **Final** | Perlu `expires_at` untuk transfer/QRIS, status/penanda kedaluwarsa, alur verifikasi normal, alur pembukaan kembali khusus Owner, alasan pembukaan kembali, serta jejak pelaku dan waktu. Pembayaran kedaluwarsa tidak menambah pendapatan dan tidak mengurangi piutang. Keputusan ini tidak menetapkan pembatalan otomatis pesanan; pembatalan tetap mengikuti Q-06. |
| Q-09.5 | Pembayaran ulang setelah kedaluwarsa | Pelanggan boleh membayar ulang **pada pesanan yang sama**; pembayaran ulang mendapatkan **batas waktu baru 1 jam yang dimulai sejak percobaan pembayaran baru dibuat**; pesanan tidak perlu dibuat ulang; riwayat pembayaran sebelumnya tetap dipertahankan; setiap percobaan pembayaran harus dapat dibedakan dan ditelusuri; pembayaran kedaluwarsa tidak boleh diverifikasi secara normal; pembukaan kembali pembayaran kedaluwarsa tetap memerlukan persetujuan Owner sesuai Q-09.4. Dana dari percobaan kedaluwarsa yang benar-benar diterima secara default ditangani melalui refund. Penghitungan ganda atas pembayaran sebelumnya dan pembayaran ulang harus dicegah. | **Final** | Perlu identitas percobaan pembayaran, tautan ke percobaan sebelumnya, batas kedaluwarsa per percobaan, idempotency, dan riwayat yang dapat ditampilkan. Pesanan tidak diubah hanya karena percobaan kedaluwarsa. Hanya percobaan berhasil yang dihitung; percobaan kedaluwarsa tidak dihitung sebagai pendapatan atau pelunasan. Detail lanjutan sudah ditetapkan Owner pada Bagian 4.2. |
| Q-10 | Sumber nilai pembayaran | `amount_applied` menjadi dasar BI. Data historis perlu diperiksa dan backfill harus tervalidasi. | **Final** | Seluruh KPI pendapatan, piutang, dan penerimaan memakai `amount_applied`, bukan `jumlah_bayar`. Backfill tidak boleh mengasumsikan `jumlah_bayar = amount_applied`. Prosedur backfill dibahas di dokumen kesiapan implementasi. |
| Q-11 | Kembalian tunai | Kelebihan pembayaran tunai dicatat sebagai `amount_received`, `amount_applied`, dan `change_amount` secara terpisah. | **Final** | Jalur pembuatan pesanan dan pembayaran lanjutan wajib mengisi ketiga field. `change_amount` bukan pendapatan. Perlu validasi `amount_received = amount_applied + change_amount` untuk tunai. |
| Q-12 | Pengeluaran otomatis dan manual | Komponen wajib: biaya operasional penjemputan/pengantaran, transportasi kurir, bahan laundry, listrik dan air, serta biaya operasional lain. Pencatatan otomatis jika nominal tersedia dari transaksi sistem; manual melalui formulir Owner/Admin jika tidak. Semua pengeluaran memakai nominal aktual, bukan estimasi. Duplikasi dari sumber transaksi yang sama ditolak otomatis. Pengeluaran otomatis dicatat saat kurir menyelesaikan penjemputan/pengantaran. Perlakuan pembatalan transaksi sumber mengikuti **Q-12.5 versi terbaru** (Bagian 4.3), bukan aturan lama "semua pengeluaran otomatis ikut dibatalkan". | **Final** | Perlu kolom nominal biaya aktual pada transaksi sumber (khususnya `antar_jemput`), `source_type`/`source_id`, `is_automatic`, kunci anti-duplikasi, status pengeluaran yang **terpisah dari status transaksi sumber**, alasan pembatalan, serta jejak audit. Komponen tanpa nominal sistem tetap manual. |
| Q-13 | Kategori pengeluaran | Kategori pengeluaran menggunakan master kategori yang dikelola Owner. | **Final** | Perlu tabel master kategori, relasi `kategori_id` pada pengeluaran, dan hak kelola hanya untuk Owner. Kategori teks bebas tidak lagi menjadi sumber pengelompokan BI. |
| Q-14 | Alokasi diskon | Diskon tingkat pesanan dialokasikan secara proporsional ke detail layanan. | **Final** | Nilai bersih per layanan = subtotal baris − alokasi diskon proporsional. Presisi penuh dan distribusi sisa pembulatan mengikuti Q-29 agar total alokasi sama persis dengan diskon pesanan. |
| Q-15 | Jenis diskon | Jenis diskon mendukung persentase dan nominal Rupiah. Jenis dan nilai diskon harus dapat ditelusuri. | **Final** | Perlu penyimpanan jenis diskon, nilai asli, dan nominal diskon final. Laporan diskon harus dapat membedakan persentase dan Rupiah. |
| Q-16 | Pembayaran pada pesanan batal | Pembayaran pada pesanan batal diproses melalui mekanisme refund dan tidak dihitung sebagai pendapatan. | **Final** | Pesanan batal tidak memiliki piutang. Pembayaran yang sudah masuk harus dikembalikan melalui refund dan dikeluarkan dari pendapatan. Laporan refund harus menampilkan keterkaitan ke pesanan. |
| Q-17 | Periode dan istilah | Periode laporan harian, mingguan, bulanan, tahunan. Istilah "Laba Bersih" diganti menjadi "Selisih Pendapatan dan Pengeluaran". | **Final** | Semua laporan dan dashboard wajib mendukung periode tersebut. Label "Laba Bersih" harus dihapus dari UI dan dokumentasi. Perbandingan antarperiode mengikuti PRD 14.2. |
| Q-18 | Wilayah logistik | Wilayah logistik sampai kecamatan dan kota/kabupaten. | **Final** | Perlu kolom/relasi wilayah terstruktur pada alamat atau tugas antar-jemput. Sumber master wilayah dan pengelolaannya mengikuti Q-27: master lokal di database dari Kemendagri/BIG dengan pembaruan terkontrol. |
| Q-19 | Tautan pickup landing | Permintaan pickup landing ditautkan ke pesanan setelah pakaian diterima dan diperiksa di outlet. | **Final** | `antar_jemput.id_pesanan` harus diisi saat pesanan dibuat dari pickup landing. Konversi pickup menjadi pesanan harus dapat diukur. |
| Q-20 | Histori kurir | Histori kurir dipertahankan menggunakan soft delete user. | **Final** | Tabel `users` perlu soft delete. Relasi `id_kurir` tidak boleh menjadi null hanya karena akun dinonaktifkan/dihapus. Riwayat tugas tetap dapat menampilkan identitas kurir. |
| Q-21 | Retensi data | Pesanan dan pembayaran menggunakan soft delete/void dengan jejak audit, bukan hard delete biasa. | **Final** | Perlu mekanisme soft delete/void, alasan, waktu, dan pelaku. Data yang di-void tidak dihitung dalam KPI. Perlakuan pelaporan mengikuti Q-28: tetap disimpan dan ditampilkan terpisah untuk audit, tetapi tidak masuk KPI transaksi aktif maupun pendapatan. |
| Q-22 | Ketepatan waktu | Ketepatan waktu dihitung dengan membandingkan `estimasi_selesai` dan `tanggal_selesai`. | **Final** | Pesanan dinilai tepat waktu jika `tanggal_selesai <= estimasi_selesai`. Pesanan tanpa salah satu tanggal tidak dapat dinilai dan dilaporkan terpisah. |
| Q-23 | Konfirmasi selesai | Konfirmasi selesai dilakukan oleh kurir atau petugas outlet sesuai jenis pengantaran. | **Final** | Perlu aturan penyelesaian per jenis pemenuhan: kurir untuk pengantaran, petugas outlet untuk drop-off/pengambilan di outlet. Waktu dan pelaku konfirmasi harus tercatat. |
| Q-24 | Aktivitas individu | Aktivitas individu disimpan sebagai jejak audit, bukan ranking kinerja. | **Final** | Data aktivitas per pengguna boleh ditampilkan sebagai jejak audit. Dilarang membuat peringkat, skor, atau perbandingan produktivitas individu. |
| Q-25 | Ekspor laporan | Ekspor PDF dan Excel sama-sama menjadi kebutuhan. | **Final** | Kedua format wajib tersedia untuk setiap laporan dan periode. PDF untuk arsip/ringkasan, Excel untuk rincian dan pengolahan lanjutan. |

---

## 4. Rincian Keputusan Q-09, Q-09.5, dan Q-12/Q-12.5

### 4.1 Q-09 — Kedaluwarsa Pembayaran Transfer/QRIS

**Keputusan Owner (final):**

1. Transfer bank dan QRIS memiliki batas pending **1 jam sejak pesanan dibuat**.
2. Pembayaran yang melewati batas tersebut dinyatakan **kedaluwarsa**.
3. Pembayaran kedaluwarsa **tidak boleh diverifikasi secara normal**, meskipun pelanggan menyatakan bukti pembayaran sudah dikirim sebelum batas waktu.
4. Pelanggan harus melakukan **pembayaran ulang**.
5. Pembayaran kedaluwarsa dapat **dibuka kembali untuk diverifikasi hanya dengan persetujuan Owner**.
6. Pembukaan kembali adalah **pengecualian**, bukan jalur verifikasi biasa, dan wajib memiliki jejak audit: alasan, pelaku, dan waktu.

**Dampak dokumentasi:**

- Spesifikasi BI harus membedakan status pembayaran `menunggu`, `berhasil`, `dibatalkan`, dan `kedaluwarsa`, serta menandai pembayaran yang dibuka kembali.
- KPI pembayaran pending hanya menghitung pembayaran `menunggu` yang belum melewati 1 jam.
- Pembayaran kedaluwarsa tidak menambah pendapatan dan tidak mengurangi piutang.
- Pembukaan kembali tidak boleh dihitung sebagai verifikasi normal; laporan audit harus dapat menampilkan siapa yang membuka kembali dan mengapa.

**Dampak implementasi:**

- Perlu `expires_at` yang dihitung dari **waktu pesanan dibuat**, bukan waktu record pembayaran dibuat.
- Perlu mekanisme penandaan kedaluwarsa dan tampilan pembayaran kedaluwarsa.
- Perlu alur khusus Owner untuk membuka kembali pembayaran kedaluwarsa, terpisah dari alur verifikasi Owner/Admin biasa.
- Perlu kolom/jejak `reopened_at`, `reopened_by`, dan `reopen_reason` atau entitas audit setara.

**Batasan yang tidak boleh diasumsikan:**

- Q-09 **tidak** menetapkan pembatalan otomatis pesanan ketika pembayaran kedaluwarsa. Pembatalan pesanan tetap mengikuti Q-06 (hanya saat Menunggu). Jika Owner menghendaki pembatalan otomatis, itu keputusan baru.
- Q-09 hanya mengatur transfer bank dan QRIS. Pembayaran tunai tidak memiliki masa pending 1 jam dan dicatat berhasil saat diterima sesuai Q-11.
- Pembayaran yang sudah `berhasil` sebelum kedaluwarsa tidak berubah menjadi kedaluwarsa hanya karena waktu berjalan.

### 4.2 Q-09.5 — Pembayaran Ulang pada Pesanan yang Sama

**Keputusan Owner (final):**

1. Pelanggan boleh melakukan **pembayaran ulang pada pesanan yang sama**; pesanan tidak perlu dibuat ulang hanya karena pembayaran sebelumnya kedaluwarsa.
2. Pembayaran ulang mendapatkan **batas waktu baru 1 jam yang dimulai sejak percobaan pembayaran baru dibuat**.
3. Riwayat pembayaran sebelumnya **tetap dipertahankan**.
4. Setiap percobaan pembayaran harus dapat **dibedakan dan ditelusuri** secara tersendiri.
5. Pembayaran yang sudah kedaluwarsa **tidak boleh diverifikasi secara normal**.
6. Pembukaan kembali pembayaran kedaluwarsa tetap memerlukan **persetujuan Owner** sesuai Q-09.4 dan merupakan pengecualian dengan jejak audit.
7. Harus dicegah penghitungan ganda atas pembayaran sebelumnya dan pembayaran ulang; hanya percobaan yang berhasil dan tidak di-void yang dihitung sebagai penerimaan atau pelunasan.
8. Dana dari percobaan kedaluwarsa yang benar-benar diterima **secara default ditangani melalui refund** sesuai Q-07. Pembukaan kembali pembayaran hanya dapat dilakukan dengan persetujuan Owner dan tidak mengubah perlakuan default tersebut.

**Hubungan dengan Q-09:** Q-09.5 tidak membatalkan Q-09. Aturan 1 jam sejak pesanan dibuat dan larangan verifikasi normal setelah kedaluwarsa tetap berlaku untuk percobaan awal. Q-09.5 menambahkan siklus pembayaran ulang dengan jendela baru dan kewajiban mempertahankan riwayat percobaan.

**Dampak dokumentasi:**

- Spesifikasi BI memakai grain **per percobaan pembayaran**, selain grain per pesanan.
- KPI pembayaran harus dapat memisahkan percobaan kedaluwarsa, percobaan aktif, dan percobaan berhasil.
- Penerimaan dan pelunasan hanya berasal dari percobaan berhasil; percobaan kedaluwarsa tidak menambah pendapatan dan tidak mengurangi piutang.
- Riwayat percobaan wajib tersedia pada drill-down dan laporan pembayaran.

**Dampak implementasi:**

- Perlu identitas unik percobaan, tautan ke percobaan sebelumnya pada pesanan yang sama, penanda percobaan terakhir, batas kedaluwarsa per percobaan, dan kunci idempotency.
- Perlu validasi agar satu percobaan tidak dihitung dua kali dan total `amount_applied` per pesanan tidak melebihi `total_harga`.
- Perlu tampilan riwayat percobaan yang menunjukkan status tiap percobaan dan alur pembukaan kembali Owner.

**Detail lanjutan — keputusan Owner final:**

1. **Titik awal jendela 1 jam pada pembayaran ulang:** jendela baru dihitung **sejak percobaan pembayaran ulang dibuat**. Percobaan sebelumnya yang kedaluwarsa tidak menjadi titik awal jendela baru.
2. **Perlakuan dana percobaan kedaluwarsa yang benar-benar diterima:** secara default ditangani melalui **refund** sesuai Q-07 dan tidak dihitung sebagai penerimaan percobaan ulang. Pembukaan kembali pembayaran tetap merupakan pengecualian yang hanya dapat dilakukan dengan persetujuan Owner sesuai Q-09.4.

**Catatan teknis untuk ditinjau Owner (bukan keputusan bisnis baru):** struktur saat ini belum memiliki `id_percobaan`, `parent_attempt_id`, `expires_at` per percobaan, status `kedaluwarsa`, atau relasi refund ke percobaan sumber. Refund atas dana percobaan kedaluwarsa perlu menautkan percobaan asal agar tidak tercampur dengan pembayaran ulang. Jika Owner menyetujui pembukaan kembali, jejak alasan, pelaku, dan waktu wajib tersedia. Catatan ini tidak menambah atau mengubah keputusan di atas.

### 4.3 Q-12 dan Q-12.5 — Pengeluaran Otomatis, Manual, dan Pembatalan Transaksi Sumber

**Keputusan Owner (final, Q-12):**

1. Komponen biaya yang wajib dicatat:
   - biaya operasional penjemputan dan pengantaran;
   - biaya transportasi kurir;
   - bahan laundry;
   - listrik dan air;
   - biaya operasional lainnya.
2. Pencatatan menggunakan kombinasi:
   - **otomatis** untuk pengeluaran yang nominalnya tersedia dari transaksi sistem;
   - **manual** melalui formulir Owner/Admin untuk pengeluaran yang tidak memiliki nominal dari transaksi sistem.
3. Semua pengeluaran wajib memakai **nominal aktual**, bukan estimasi.
4. **Duplikasi pengeluaran dari transaksi sumber yang sama harus ditolak otomatis.**
5. Pengeluaran otomatis dicatat **ketika kurir menyelesaikan penjemputan/pengantaran**.
6. Perlakuan saat transaksi sumber dibatalkan mengikuti **Q-12.5 versi terbaru** di bawah. Aturan lama yang menyatakan semua pengeluaran otomatis ikut dibatalkan tanpa kecuali **telah digantikan dan tidak berlaku**.

**Keputusan Owner Q-12.5 (final — menggantikan aturan sebelumnya):**

1. Jika transaksi sumber dibatalkan **sebelum biaya benar-benar dikeluarkan**, pengeluaran terkait **dapat dibatalkan**.
2. Jika biaya **sudah benar-benar dikeluarkan dan tidak dapat dikembalikan**, pengeluaran **tetap tercatat**.
3. Status transaksi sumber dan status pengeluaran **harus dipisahkan**; pembatalan transaksi sumber tidak otomatis mengubah status pengeluaran.
4. Riwayat pembatalan dan perubahan status harus tetap tersedia untuk audit.
5. Biaya aktual tetap masuk laporan pengeluaran meskipun transaksi sumber dibatalkan.

**Aturan yang digantikan (tidak berlaku lagi):**

> "Jika transaksi penjemputan/pengantaran dibatalkan, pengeluaran otomatis ikut dibatalkan dengan riwayat audit tetap tersedia."

Aturan tersebut berlaku sebelum revisi ini dan **dinyatakan superseded** oleh Q-12.5 versi terbaru. Dokumen, spesifikasi, roadmap, dan pengujian tidak boleh lagi memakai aturan lama sebagai dasar.

**Dampak dokumentasi:**

- Laporan pengeluaran memisahkan pengeluaran otomatis dan manual, menampilkan sumber transaksi, status pengeluaran, dan penanda biaya aktual dari transaksi batal.
- Total pengeluaran dan Selisih Pendapatan dan Pengeluaran mencakup biaya aktual yang tidak dapat dikembalikan meskipun transaksi sumber batal.
- Status pengeluaran adalah dimensi tersendiri, bukan turunan otomatis dari status transaksi sumber.
- Riwayat status dan pembatalan harus menampilkan transisi status transaksi sumber dan status pengeluaran secara terpisah tetapi saling tertaut.

**Dampak implementasi:**

- Perlu kolom nominal biaya aktual pada transaksi sumber, terutama `antar_jemput`, karena saat ini tidak ada kolom biaya.
- Perlu `source_type`, `source_id`, `is_automatic`, dan kunci unik sumber + komponen untuk menolak duplikasi.
- Perlu status pengeluaran yang independen (`berlaku`/`dibatalkan` atau setara), penanda apakah biaya benar-benar dikeluarkan dan tidak dapat dikembalikan, serta waktu, pelaku, dan alasan perubahan status.
- Perlu pemicu otomatis pada penyelesaian tugas penjemputan/pengantaran dan aturan pembatalan yang memeriksa apakah biaya sudah dikeluarkan, bukan sekadar status sumber.
- Pengeluaran manual tetap memerlukan kategori master (Q-13), nominal aktual, tanggal, dan pelaku.

**Detail lanjutan — keputusan Owner final:**

1. **Penentu biaya benar-benar dikeluarkan:** Owner/Admin dengan izin `finance.manage` berwenang menetapkan bahwa biaya benar-benar dikeluarkan. Karyawan/Kurir hanya dapat melaporkan biaya untuk ditinjau; mereka tidak menetapkan status akhir biaya.
2. **Bukti wajib:** nota, kuitansi, atau bukti transfer wajib dicatat sebelum status biaya ditetapkan. Status tidak boleh diubah hanya berdasarkan keterangan lisan tanpa bukti yang tercatat.
3. **Representasi biaya tidak dapat dikembalikan:** biaya tetap menjadi pengeluaran berstatus `berlaku` dengan nominal aktual, penanda khusus `tidak_dapat_dikembalikan = ya`, dan referensi ke transaksi sumber yang dibatalkan. Pengeluaran pembalik otomatis tidak digunakan. Riwayat perubahan dan pembatalan tetap tersedia untuk audit.

**Catatan teknis untuk ditinjau Owner (bukan keputusan bisnis baru):** izin `finance.manage` sudah didefinisikan pada seeder/migrasi lama, tetapi perlu diverifikasi pada lingkungan uji. Tabel `pengeluaran` saat ini belum memiliki status independen, penanda biaya tidak dapat dikembalikan, bukti, `source_type`/`source_id`, atau kunci anti-duplikasi. Pemilihan nama field/kolom dan mekanisme lampiran bukti adalah keputusan teknis lanjutan, bukan perubahan aturan bisnis di atas.

---

## 5. Keputusan Owner Q-26 s.d. Q-30

| ID | Topik | Keputusan Owner | Status | Dampak Dokumentasi dan Implementasi |
|---|---|---|---|---|
| Q-26 | Pemetaan pelanggan historis | Pencocokan pelanggan historis berdasarkan nomor telepon dilakukan **secara otomatis**, tetapi hasilnya harus **dapat ditinjau dan diperbaiki Owner/Admin sebelum dianggap valid**. Data ambigu **tidak boleh digabungkan otomatis**. | **Final** | Perlu proses kandidat pencocokan, status review (`perlu_ditinjau`, `disetujui`, `ditolak`), antarmuka koreksi, dan audit. KPI pelanggan historis baru dihitung setelah pemetaan disetujui. Nomor telepon bukan identitas final; `customer_id` tetap identitas resmi. |
| Q-27 | Master wilayah | Master wilayah **lokal di database**, bersumber resmi dari **Kemendagri/BIG**, dengan **pembaruan terkontrol**. | **Final** | Perlu tabel master wilayah (provinsi/kota/kabupaten/kecamatan/desa bila diperlukan), relasi wilayah pada alamat/tugas, versi/sumber data, dan alur pembaruan oleh pihak berwenang. Tidak boleh bergantung pada API eksternal saat runtime tanpa master lokal. |
| Q-28 | Perlakuan data void | Data void **tetap disimpan dan ditampilkan terpisah untuk audit**, tetapi **tidak masuk KPI transaksi aktif maupun pendapatan**. | **Final** | Semua KPI aktif dan laporan keuangan mengecualikan data void. Laporan/daftar audit void ditampilkan terpisah, termasuk alasan, waktu, pelaku, dan nilai asal. Ringkasan dan rincian harus konsisten dalam menerapkan filter void. |
| Q-29 | Alokasi diskon | Alokasi diskon proporsional memakai **presisi penuh**, dengan **distribusi sisa pembulatan** agar total alokasi seluruh baris **sama persis** dengan diskon pesanan. | **Final** | Perhitungan tidak boleh kehilangan atau menambah Rupiah. Sisa pembulatan didistribusikan secara deterministik (mis. sisa terbesar) dan dapat diaudit. Nilai neto per baris tidak boleh negatif; diskon dibatasi maksimal subtotal pesanan. |
| Q-30 | Retensi pelanggan | Retensi pelanggan menggunakan **Cohort Analysis** berdasarkan `customer_id` dan **pesanan pertama yang valid**. | **Final** | Perlu definisi kohort (mis. bulan pesanan pertama valid), jendela observasi, dan status aktif per periode. Pesanan batal/void tidak dihitung sebagai pesanan pertama yang valid. KPI retensi hanya tersedia setelah `customer_id` dan pemetaan historis tervalidasi. |

---

## 6. Aturan Interpretasi

1. Keputusan Q-01 s.d. Q-30 berlaku tanpa perubahan maksud, kecuali Q-12.5 yang secara eksplisit digantikan oleh keputusan terbaru pada Bagian 4.3.
2. Q-09, Q-09.5, dan Q-12/Q-12.5 sudah final; detail implementasinya mengikuti keputusan tersebut dan tidak boleh diisi dengan asumsi yang bertentangan.
3. Aturan lama "semua pengeluaran otomatis ikut dibatalkan ketika transaksi sumber dibatalkan" **tidak berlaku**. Yang berlaku adalah Q-12.5 versi terbaru: pembatalan hanya jika biaya belum benar-benar dikeluarkan; biaya yang sudah dikeluarkan dan tidak dapat dikembalikan tetap tercatat; status pengeluaran terpisah dari status transaksi sumber.
4. Detail lanjutan Q-09.5 dan Q-12.5 sudah ditetapkan Owner dan mengikat. Catatan teknis pada Bagian 4.2 dan 4.3 hanya mengidentifikasi representasi field/relasi yang belum tersedia; tidak menambah keputusan bisnis.
5. Keterbatasan teknis (field belum ada, migration belum jalan, laporan belum dibangun) tidak mengubah status keputusan bisnis. Keputusan tetap final; implementasinya yang belum siap.
6. Dokumen ini tidak mengubah PRD. Owner telah menyetujui P-01 s.d. P-18 sebagai dasar revisi PRD; usulan lengkap ada di `docs/bi/PRD_ALIGNMENT_PROPOSAL_v2.0.0.md`. PRD resmi baru boleh ditetapkan setelah hasil revisi ditinjau dan disetujui Owner.
7. Persetujuan P-01 s.d. P-18 tidak otomatis menyetujui implementasi teknis. Pekerjaan tetap mengikuti `docs/bi/BI_IMPLEMENTATION_ROADMAP.md` dan memerlukan persetujuan per tahap.
8. Tidak ada backfill, migration, atau perubahan data yang dijalankan dalam tugas dokumentasi ini.

---

## 7. Perubahan PRD yang Perlu Diselaraskan

Ringkasan konflik dan usulan perubahan. Owner telah menyetujui seluruh P-01 s.d. P-18 sebagai dasar revisi PRD; persetujuan ini bukan persetujuan implementasi teknis dan tidak mengubah PRD resmi pada tugas ini. Hasil revisi tetap wajib ditinjau Owner sebelum ditetapkan sebagai versi resmi.

| ID | Bagian PRD | Kondisi PRD saat ini | Keputusan Owner | Usulan Perubahan | Dampak | Status Persetujuan |
|---|---|---|---|---|---|---|
| P-01 | 4.4 Ketentuan Nota | Satu layanan = satu nota; beberapa layanan = pesanan terpisah. | Q-03: satu pesanan dapat berisi beberapa layanan; BI per baris layanan. | Ubah 4.4 agar satu pesanan dapat memuat beberapa baris layanan, dan definisi "jumlah pesanan" berbeda dari "jumlah layanan". | Mengubah definisi laporan dan KPI layanan. | DISETUJUI OWNER (dasar revisi PRD) |
| P-02 | 6.1 Alur Status | MENUNGGU → GILIRAN DICUCI → DICUCI → DIKERINGKAN → FINISHING → SELESAI. | Q-04: Menunggu → Diproses → Finishing → Selesai. | Ganti alur utama dan jelaskan pemetaan status lama. | Mengubah enum, validasi transisi, dan KPI antrean. | DISETUJUI OWNER (dasar revisi PRD) |
| P-03 | 6.1 Alur Status | `siap_diambil` tidak tercantum. | Q-05: `siap_diambil` adalah sub-status Finishing. | Tambahkan `siap_diambil` sebagai sub-status Finishing. | Dashboard dapat menampilkan agregat Finishing dan rincian sub-status. | DISETUJUI OWNER (dasar revisi PRD) |
| P-04 | 6.3 Pembatalan | Batal hanya saat MENUNGGU. | Q-06: hanya saat Menunggu. | Tidak ada perubahan aturan; perlu penegasan validasi sistem. | Implementasi harus menolak pembatalan di luar Menunggu. | DISETUJUI OWNER (dasar revisi PRD) |
| P-05 | 9.1–9.3 Refund | Refund 100%, hanya Owner, transaksi terpisah. | Q-07: sama, dengan pencatatan terpisah; Q-16: pembayaran pesanan batal diproses melalui refund. | Tegaskan bahwa refund 100% berarti seluruh pembayaran berhasil yang telah diterima untuk pesanan tersebut, bukan 100% nilai pesanan jika pelanggan belum membayar penuh. | Menghindari refund melebihi uang yang benar-benar diterima dan menjaga pemisahan refund dari pendapatan. | DISETUJUI OWNER (dasar revisi PRD) |
| P-06 | 13.5 Laporan Selisih | Istilah "Selisih Pendapatan dan Pengeluaran", bukan laba bersih. | Q-17: ganti "Laba Bersih". | Tidak ada perubahan aturan; perlu penegasan label UI. | UI dan ekspor wajib memakai istilah baru. | DISETUJUI OWNER (dasar revisi PRD) |
| P-07 | 10 Kebijakan Diskon | Mekanisme mengikuti aturan yang sudah diterapkan. | Q-14, Q-15, Q-29: diskon proporsional ke layanan; jenis persentase dan nominal; presisi penuh dengan distribusi sisa pembulatan. | Tambahkan jenis diskon, nilai asli, aturan alokasi proporsional, batas maksimal subtotal, dan metode distribusi sisa pembulatan. | Perlu kolom tambahan, algoritma alokasi yang deterministik, dan laporan diskon per jenis. | DISETUJUI OWNER (dasar revisi PRD) |
| P-08 | 12.2 Indikator Bisnis | Belum membedakan jumlah pesanan dan jumlah layanan. | Q-03: BI per baris layanan. | Tambahkan definisi jumlah pesanan, jumlah baris layanan, kuantitas, dan nilai per layanan. | KPI layanan menjadi lebih jelas. | DISETUJUI OWNER (dasar revisi PRD) |
| P-09 | 14.1 Periode Laporan | Harian, mingguan, bulanan, tahunan, rentang khusus. | Q-17: sama. | Tidak ada perubahan; perjelas batas periode dan zona waktu. | Laporan harus konsisten menggunakan Asia/Jakarta. | DISETUJUI OWNER (dasar revisi PRD) |
| P-10 | 14.4 Ekspor | PDF dan Excel. | Q-25: keduanya wajib. | Tidak ada perubahan; perjelas cakupan setiap format. | Kedua format harus tersedia untuk semua laporan. | DISETUJUI OWNER (dasar revisi PRD) |
| P-11 | 8.3 dan 8.6 Pembayaran | Belum mengatur verifikasi transfer/QRIS, pembayaran pending, kedaluwarsa, pembukaan kembali, atau pembayaran ulang. | Q-08, Q-09, Q-09.5: verifikasi Owner/Admin; batas pending 1 jam sejak pesanan dibuat; kedaluwarsa tidak diverifikasi normal; pembukaan kembali hanya dengan persetujuan Owner; pelanggan boleh membayar ulang pada pesanan yang sama dengan jendela baru 1 jam dan riwayat percobaan tetap tersimpan. | Tambahkan status/penanda `menunggu`, `berhasil`, `dibatalkan`, `kedaluwarsa`, aturan 1 jam per percobaan, larangan verifikasi normal setelah kedaluwarsa, alur pembukaan kembali khusus Owner, serta siklus pembayaran ulang pada pesanan yang sama dengan identitas dan riwayat percobaan. | Perlu field waktu kedaluwarsa per percobaan, tautan percobaan, idempotency, verifikator, alasan, dan alur khusus; pesanan tidak otomatis batal tanpa keputusan baru; tidak ada penghitungan ganda. | DISETUJUI OWNER (dasar revisi PRD) |
| P-12 | 9.1 Kebijakan Refund | "Pelanggan mendapatkan pengembalian dana 100%" dapat ditafsirkan 100% nilai pesanan. | Q-07, Q-16: refund atas pembayaran yang telah diterima; pesanan batal tidak memiliki piutang. | Perjelas bahwa refund 100% adalah 100% dari pembayaran berhasil yang diterima, bukan 100% nilai pesanan jika belum dibayar penuh. | Mencegah refund melebihi kas yang diterima dan menjaga konsistensi piutang. | DISETUJUI OWNER (dasar revisi PRD) |
| P-13 | 11.1–11.2 Pencatatan Pengeluaran | Seluruh pengeluaran dapat dicatat; belum mengatur otomatis vs manual, duplikasi, atau pembatalan. | Q-12 dan Q-12.5 terbaru: komponen wajib; otomatis jika nominal tersedia dari transaksi sistem, manual jika tidak; nominal aktual; duplikasi ditolak; jika transaksi batal sebelum biaya dikeluarkan, pengeluaran dapat dibatalkan; jika biaya sudah dikeluarkan dan tidak dapat dikembalikan, pengeluaran tetap tercatat; status pengeluaran terpisah dari status sumber; biaya aktual tetap masuk laporan. | Tambahkan komponen wajib, mekanisme otomatis/manual, nominal aktual, anti-duplikasi, status pengeluaran yang independen, serta aturan pembatalan berdasarkan apakah biaya benar-benar dikeluarkan. Hapus aturan lama yang membatalkan semua pengeluaran otomatis tanpa kecuali. | Perlu kolom biaya pada transaksi sumber, relasi sumber, kunci unik, status pengeluaran, penanda biaya tidak dapat dikembalikan, dan jejak perubahan status. | DISETUJUI OWNER (dasar revisi PRD) |
| P-14 | 4.1 dan 19 Identitas Pelanggan | PRD v2.0.0 tidak eksplisit mewajibkan master pelanggan; data pelanggan masih snapshot. | Q-02, Q-26: `customer_id` dan master pelanggan; pencocokan historis otomatis berdasarkan nomor telepon, tetapi hasilnya harus ditinjau/diperbaiki Owner/Admin; data ambigu tidak digabung otomatis. | Tambahkan kewajiban master pelanggan, `customer_id`, dan prosedur peninjauan pemetaan historis. | Perlu tabel master, kolom `customer_id`, antarmuka review, dan status validasi. | DISETUJUI OWNER (dasar revisi PRD) |
| P-15 | 7 dan 19 Wilayah Logistik | Wilayah belum diatur; alamat teks bebas. | Q-18, Q-27: wilayah sampai kecamatan dan kota/kabupaten; master lokal bersumber resmi Kemendagri/BIG dengan pembaruan terkontrol. | Tambahkan level wilayah, master lokal, sumber resmi, dan alur pembaruan. | Perlu tabel master wilayah, relasi wilayah, versi/sumber, dan validasi alamat. | DISETUJUI OWNER (dasar revisi PRD) |
| P-16 | 19 Prinsip Konsistensi Data | Transaksi dapat ditelusuri, tetapi belum ada definisi void dan perlakuan pelaporannya. | Q-21, Q-28: soft delete/void dengan audit; data void disimpan dan ditampilkan terpisah untuk audit, tetapi tidak masuk KPI aktif maupun pendapatan. | Tambahkan definisi void, jejak audit, dan aturan pelaporan terpisah. | Perlu field void, filter global KPI, dan laporan audit void. | DISETUJUI OWNER (dasar revisi PRD) |
| P-17 | 12.2 Indikator Bisnis | Retensi pelanggan belum didefinisikan. | Q-30: Cohort Analysis berdasarkan `customer_id` dan pesanan pertama yang valid. | Tambahkan definisi kohort, pesanan pertama valid, jendela observasi, dan status aktif. | Perlu `customer_id`, pemetaan historis tervalidasi, dan query kohort. | DISETUJUI OWNER (dasar revisi PRD) |
| P-18 | 6.2 Ketentuan Produksi | SELESAI hanya setelah pelanggan menerima pakaian; belum mengatur siapa yang mengonfirmasi. | Q-23: konfirmasi selesai oleh kurir atau petugas outlet sesuai jenis pengantaran. | Tambahkan aturan konfirmasi per jenis pemenuhan, waktu konfirmasi, dan pelaku. | Perlu timestamp dan pelaku konfirmasi; drop-off tidak boleh diselesaikan tanpa bukti serah terima. | DISETUJUI OWNER (dasar revisi PRD) |

---

## 8. Riwayat Revisi

| Versi | Tanggal | Perubahan |
|---|---|---|
| 1.0.0 | 29 November 2026 | Pencatatan keputusan Q-01 s.d. Q-25, pemisahan Q-09/Q-12, dan pertanyaan baru Q-26 s.d. Q-30. |
| 1.1.0 | 29 November 2026 | Q-09, Q-12, dan Q-26 s.d. Q-30 ditetapkan final; rincian Q-09/Q-12, risiko Q-12.5, dampak implementasi, dan usulan penyelarasan PRD P-11 s.d. P-18 ditambahkan. |
| 1.2.0 | 29 November 2026 | Q-09.5 ditambahkan (pembayaran ulang, jendela baru 1 jam, riwayat percobaan, pencegahan double counting). Q-12.5 diganti dengan keputusan terbaru; aturan lama ditandai superseded. Pertanyaan lanjutan Q-09.5 dan Q-12.5 dicatat sebagai rekomendasi untuk Owner. Ringkasan status, interpretasi, P-11, dan P-13 diselaraskan. |
| 1.3.0 | 29 November 2026 | Owner menetapkan detail lanjutan Q-09.5 (titik awal jendela ulang dan refund default dana kedaluwarsa) serta Q-12.5 (otoritas `finance.manage`, bukti wajib, penanda biaya tidak dapat dikembalikan). Owner menyetujui P-01 s.d. P-18 sebagai dasar revisi PRD; PRD resmi belum diubah. Catatan teknis untuk representasi field/relasi ditambahkan. |
