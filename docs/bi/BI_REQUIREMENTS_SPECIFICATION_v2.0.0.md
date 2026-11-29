# SPESIFIKASI KEBUTUHAN BUSINESS INTELLIGENCE (BI)

## PEMUDA LAUNDRY
### BI Requirements Specification

| Informasi | Detail |
|---|---|
| Nama Produk | Pemuda Laundry |
| Dokumen | BI Requirements Specification |
| Versi | 2.0.0 |
| Revisi dokumentasi | 2.0.0-r4 — 29 November 2026 |
| Tanggal | 29 November 2026 |
| Status | Resmi — dokumen pendamping PRD v2.0.0; Q-01 s.d. Q-30, Q-09.5, Q-12.5 versi terbaru dan detail lanjutannya final; P-01 s.d. P-18 disetujui sebagai dasar revisi PRD; PRD resmi belum diubah |
| Pemilik keputusan bisnis | Owner Pemuda Laundry |
| Acuan proses bisnis | PRD v2.0.0 (`docs/prd/prd-2.0.md`) |
| Log keputusan | `docs/bi/BI_AUDIT_DECISION_LOG.md` |
| Audit data | `docs/bi/BI_DATA_READINESS_AUDIT.md` |
| Kesiapan implementasi | `docs/bi/BI_IMPLEMENTATION_READINESS.md` |
| Proposal penyelarasan PRD | `docs/bi/PRD_ALIGNMENT_PROPOSAL_v2.0.0.md` |
| Roadmap implementasi | `docs/bi/BI_IMPLEMENTATION_ROADMAP.md` |
| Sifat dokumen | Spesifikasi kebutuhan. Tidak memuat implementasi, migration, API, atau perubahan data. |

---

# 1. Tujuan dan Kedudukan Dokumen

## 1.1 Tujuan

Dokumen ini menetapkan kebutuhan Business Intelligence Pemuda Laundry secara resmi, meliputi:

- definisi indikator bisnis (KPI);
- sumber data dan tingkat agregasi;
- aturan perhitungan keuangan, piutang, refund, dan pengeluaran;
- aturan periode, perbandingan, dan drill-down;
- kebutuhan dashboard dan laporan;
- kebutuhan ekspor PDF dan Excel;
- hak akses dan kualitas data.

## 1.2 Kedudukan

1. **PRD v2.0.0** adalah acuan utama proses dan aturan bisnis aplikasi.
2. **BI Requirements Specification v2.0.0** adalah acuan resmi kebutuhan BI, sebagaimana diputuskan pada Q-01.
3. **Log Keputusan Audit BI** mencatat keputusan Owner Q-01 s.d. Q-30, Q-09.5, dan Q-12.5 versi terbaru beserta dampaknya.
4. Jika dokumen ini berbeda dengan PRD, perbedaan tersebut dicatat sebagai usulan penyelarasan PRD pada `docs/bi/PRD_ALIGNMENT_PROPOSAL_v2.0.0.md` dan tidak mengubah PRD secara otomatis.
5. Keputusan bisnis tetap berada di tangan Owner. Dokumen ini tidak boleh dipakai untuk mengambil keputusan yang belum ditetapkan Owner.
6. Owner menyetujui P-01 s.d. P-18 sebagai dasar penyelarasan PRD. Persetujuan tersebut bukan persetujuan implementasi teknis, tidak mengubah PRD resmi pada tugas ini, dan hasil revisi PRD wajib ditinjau Owner sebelum menjadi versi resmi.

## 1.3 Batas Dokumen

Dokumen ini **tidak** menetapkan:

- teknologi, framework, atau struktur kode implementasi;
- desain database final atau migration;
- kontrak API final;
- jadwal proyek;
- prediksi atau kecerdasan buatan;
- penilaian kinerja individu.

## 1.4 Riwayat Revisi Dokumen

| Versi | Revisi | Tanggal | Perubahan |
|---|---|---|---|
| 2.0.0 | r1 | 29 November 2026 | Penyusunan awal berdasarkan Q-01 s.d. Q-25. |
| 2.0.0 | r2 | 29 November 2026 | Sinkronisasi Q-09 (kedaluwarsa 1 jam dan pembukaan kembali oleh Owner), Q-12 (pengeluaran otomatis/manual dan Q-12.5), Q-26 (pemetaan pelanggan historis), Q-27 (master wilayah), Q-28 (pelaporan void), Q-29 (presisi alokasi diskon), dan Q-30 (retensi kohort). |
| 2.0.0 | r3 | 29 November 2026 | Sinkronisasi Q-09.5 (pembayaran ulang pada pesanan yang sama, jendela baru 1 jam, riwayat dan identitas percobaan, pencegahan double counting) dan Q-12.5 versi terbaru (status pengeluaran independen, biaya aktual yang sudah dikeluarkan tetap tercatat, aturan lama superseded). Katalog KPI, validasi, rekonsiliasi, ketertelusuran, dan kriteria penerimaan diselaraskan. |
| 2.0.0 | r4 | 29 November 2026 | Detail lanjutan Q-09.5 dan Q-12.5 ditetapkan Owner; status persetujuan P-01 s.d. P-18 dicatat sebagai dasar revisi PRD. Catatan teknis atas field/relasi yang belum tersedia ditambahkan tanpa mengubah keputusan bisnis. |

Nomor versi resmi tetap **2.0.0**; revisi dokumentasi dicatat terpisah agar tidak menimbulkan versi bisnis baru.

---

# 2. Ruang Lingkup

## 2.1 Termasuk

1. Customer intelligence.
2. Financial intelligence: nilai pesanan, pembayaran, piutang, refund, pengeluaran, dan selisih.
3. Expense intelligence, termasuk rencana pengeluaran otomatis.
4. Operational intelligence: status, waktu, antrean, ketepatan waktu.
5. Service intelligence: pesanan, baris layanan, kuantitas, nilai, dan diskon.
6. Logistics intelligence: penjemputan, pengantaran, wilayah, dan aktivitas kurir sebagai jejak audit.
7. Dashboard Owner dan dashboard operasional.
8. Laporan periodik, perbandingan, drill-down.
9. Ekspor PDF dan Excel.
10. Kualitas data dan kesiapan backfill.

## 2.2 Tidak Termasuk

1. Pemeringkatan atau skor kinerja individu karyawan/kurir.
2. Perhitungan laba bersih akuntansi penuh.
3. Prediksi pendapatan atau analisis berbasis AI.
4. Modul komplain pelanggan.
5. Perubahan biaya antar-jemput kepada pelanggan.
6. Implementasi teknis pada tugas dokumentasi ini.

---

# 3. Prinsip BI

1. **Satu definisi, satu angka.** Setiap KPI memiliki satu definisi resmi dan satu sumber data.
2. **Pisahkan nilai pesanan dari uang diterima.** Nilai tagihan bukan penerimaan kas.
3. **Pisahkan uang diterima dari kembalian.** `change_amount` bukan pendapatan.
4. **Pisahkan refund dari pembayaran dan pengeluaran.** Refund adalah arus keluar tersendiri.
5. **Pembayaran berhasil saja yang dihitung.** Status `menunggu`, `dibatalkan`, dan `kedaluwarsa` tidak mengurangi piutang dan tidak menambah pendapatan.
6. **Gunakan `amount_applied` sebagai dasar BI.** `jumlah_bayar` bukan dasar resmi penerimaan.
7. **Periode harus konsisten.** Pendapatan, refund, pengeluaran, dan piutang mengikuti periode laporan yang sama.
8. **Ringkasan harus sama dengan rincian.** Setiap angka dapat di-drill-down ke transaksi sumber.
9. **Data void/soft delete tidak dihitung sebagai transaksi aktif.** Jejak audit tetap disimpan.
10. **Tidak ada ranking individu.** Aktivitas per pengguna hanya untuk jejak audit.
11. **Zona waktu tunggal.** Semua tanggal dan periode menggunakan `Asia/Jakarta`.
12. **Dapat diaudit.** Setiap perubahan status, pembayaran, refund, dan pengeluaran memiliki waktu dan pelaku.
13. **Kedaluwarsa bukan pendapatan.** Pembayaran transfer/QRIS yang melewati 1 jam sejak pesanan dibuat tidak menambah pendapatan dan tidak mengurangi piutang; pembukaan kembali hanya pengecualian dengan persetujuan Owner (Q-09).
14. **Alokasi diskon harus utuh.** Total alokasi diskon seluruh baris layanan sama persis dengan diskon pesanan; tidak boleh ada Rupiah yang hilang atau bertambah (Q-29).
15. **Satu percobaan pembayaran dihitung sekali.** Pembayaran ulang membentuk percobaan baru pada pesanan yang sama; percobaan kedaluwarsa tidak dihitung sebagai pendapatan atau pelunasan, dan riwayat percobaan tetap dipertahankan (Q-09.5).
16. **Status pengeluaran independen dari status transaksi sumber.** Pengeluaran dibatalkan hanya jika biaya belum benar-benar dikeluarkan; biaya aktual yang sudah dikeluarkan dan tidak dapat dikembalikan tetap tercatat dan tetap masuk laporan (Q-12.5).

---

# 4. Definisi dan Istilah

| Istilah | Definisi |
|---|---|
| **Pesanan** | Satu transaksi laundry dengan satu `id_pesanan`, satu pelanggan, dan satu atau lebih baris layanan. |
| **Baris layanan** | Satu baris `detail_pesanan` yang mewakili satu layanan, kuantitas, harga satuan, dan subtotal. |
| **Nilai pesanan bruto** | Jumlah `subtotal` seluruh baris layanan sebelum diskon. |
| **Diskon** | Potongan pada tingkat pesanan, berupa persentase atau nominal Rupiah. |
| **Nilai pesanan neto** | `total_harga` = nilai bruto − diskon. |
| **Pembayaran berhasil** | Pembayaran dengan `status_pembayaran = berhasil` dan tidak di-void. |
| **Pembayaran menunggu** | Pembayaran transfer/QRIS yang belum diverifikasi dan belum melewati batas 1 jam sejak pesanan dibuat. |
| **Pembayaran kedaluwarsa** | Pembayaran transfer/QRIS yang melewati batas 1 jam sejak pesanan dibuat tanpa verifikasi; tidak menambah pendapatan dan tidak mengurangi piutang. |
| **Pembukaan kembali pembayaran** | Tindakan khusus Owner untuk mengaktifkan kembali pembayaran kedaluwarsa agar dapat diverifikasi; merupakan pengecualian dengan jejak audit, bukan verifikasi biasa. |
| **Percobaan pembayaran** | Satu record pembayaran yang dapat dibedakan secara unik dalam satu pesanan, memiliki status dan batas waktunya sendiri, serta dapat ditelusuri (Q-09.5). |
| **Pembayaran ulang** | Percobaan pembayaran baru yang dibuat pada pesanan yang sama setelah percobaan sebelumnya kedaluwarsa, tanpa membuat pesanan baru (Q-09.5). |
| **Jendela pembayaran** | Masa berlaku 1 jam untuk satu percobaan transfer/QRIS sebelum dinyatakan kedaluwarsa. Titik awal jendela pembayaran ulang tercatat sebagai pertanyaan untuk Owner pada Bagian 15.1. |
| **Status pengeluaran** | Status tersendiri pada pengeluaran (`berlaku`, `dibatalkan`, atau nilai setara) yang tidak mengikuti status transaksi sumber secara otomatis (Q-12.5). |
| **Biaya aktual tidak dapat dikembalikan** | Biaya yang sudah benar-benar dikeluarkan dan tidak dapat ditagih kembali; tetap tercatat dan tetap masuk laporan pengeluaran meskipun transaksi sumber dibatalkan (Q-12.5). |
| **`amount_received`** | Uang yang benar-benar diterima dari pelanggan. |
| **`amount_applied`** | Bagian dari uang diterima yang dialokasikan untuk membayar tagihan. |
| **`change_amount`** | Kembalian tunai; bukan pendapatan dan bukan saldo pelanggan. |
| **Piutang** | Sisa tagihan pesanan yang belum dialokasikan oleh pembayaran berhasil. |
| **Refund** | Pengembalian dana kepada pelanggan atas pembatalan yang memenuhi aturan; dicatat terpisah dan nilainya tidak melebihi pembayaran berhasil yang diterima. |
| **Pengeluaran** | Biaya usaha yang dicatat dengan nominal aktual, tanggal, dan kategori. |
| **Pengeluaran otomatis** | Pengeluaran yang dibentuk sistem dari transaksi sumber yang memiliki nominal aktual, dengan relasi sumber dan pencegahan duplikasi. |
| **Pengeluaran manual** | Pengeluaran yang dicatat Owner/Admin melalui formulir karena tidak memiliki nominal dari transaksi sistem. |
| **Penerimaan bruto** | Total `amount_applied` dari pembayaran berhasil pada periode. |
| **Pendapatan aktual** | Penerimaan bruto − refund pada periode yang sama. |
| **Selisih Pendapatan dan Pengeluaran** | Pendapatan aktual − total pengeluaran. Bukan laba bersih akuntansi. |
| **Pelanggan baru** | Pelanggan dengan pesanan pertama seumur hidup pada periode laporan. |
| **Pelanggan aktif** | Pelanggan dengan minimal satu pesanan tidak batal dan tidak void pada periode laporan. |
| **Pelanggan berulang** | Pelanggan aktif yang sudah memiliki minimal satu pesanan sebelum periode laporan. |
| **Pesanan pertama valid** | Pesanan pertama seorang pelanggan berdasarkan `customer_id` yang tidak batal dan tidak void; menjadi dasar kohort retensi. |
| **Kohort retensi** | Kelompok pelanggan berdasarkan periode pesanan pertama valid, diikuti aktivitasnya pada periode berikutnya. |
| **Retensi kohort** | Persentase pelanggan dalam kohort yang kembali memiliki pesanan valid pada periode observasi; dihitung dari `customer_id`, bukan `no_hp`. |
| **Tepat waktu** | `tanggal_selesai <= estimasi_selesai` pada pesanan selesai yang memiliki kedua tanggal. |
| **Void** | Pembatalan transaksi secara terkontrol dengan jejak audit; data tetap tersimpan, ditampilkan terpisah untuk audit, tetapi tidak dihitung dalam KPI transaksi aktif maupun pendapatan (Q-28). |
| **Soft delete** | Penghapusan logis dengan penanda waktu dan pelaku; data tidak hilang permanen. |

---

# 5. Aktor dan Hak Akses

## 5.1 Matriks Hak Akses BI

| Kapabilitas | Owner | Admin | Karyawan | Kurir |
|---|---|---|---|---|
| Dashboard operasional | Ya | Ya | Ya | Terbatas pada tugas |
| Dashboard keuangan | Ya | Ya | Tidak | Tidak |
| Laporan keuangan | Ya | Ya | Tidak | Tidak |
| Laporan pelanggan | Ya | Ya | Tidak | Tidak |
| Laporan layanan | Ya | Ya | Terbatas operasional | Tidak |
| Laporan logistik | Ya | Ya | Terbatas operasional | Terbatas tugas sendiri |
| Ekspor PDF/Excel | Ya | Ya | Tidak | Tidak |
| Verifikasi transfer/QRIS | Ya | Ya | Tidak | Tidak |
| Membuka kembali pembayaran kedaluwarsa | Ya | Tidak | Tidak | Tidak |
| Mencatat pembayaran | Ya | Ya | Ya | Tidak |
| Mencatat pembayaran ulang pada pesanan yang sama | Ya | Ya | Ya | Tidak |
| Melihat riwayat percobaan pembayaran | Ya | Ya | Terbatas pada pesanan yang ditangani | Tidak |
| Menyetujui refund | Ya | Tidak | Tidak | Tidak |
| Meninjau/memperbaiki pemetaan pelanggan historis | Ya | Ya | Tidak | Tidak |
| Master kategori pengeluaran | Ya | Tidak | Tidak | Tidak |
| Mencatat pengeluaran | Ya | Ya | Tidak | Tidak |
| Melihat aktivitas individu sebagai jejak audit | Ya | Ya | Tidak | Tidak |

## 5.2 Aturan Akses

1. Hak akses wajib ditegakkan di server, bukan hanya di tampilan.
2. Karyawan hanya mencatat pembayaran; Karyawan tidak boleh menetapkan pembayaran transfer/QRIS menjadi berhasil (Q-08).
3. Refund hanya dapat disetujui dan diproses Owner (Q-07, PRD 9.3).
4. Master kategori pengeluaran hanya dikelola Owner (Q-13).
5. Data aktivitas individu tidak boleh diubah menjadi ranking, skor, atau perbandingan produktivitas (Q-24, PRD 12.1).
6. Ekspor mengikuti hak akses laporan; data yang diekspor tidak boleh melebihi data yang boleh dilihat pengguna.
7. Pembukaan kembali pembayaran kedaluwarsa hanya dapat dilakukan Owner dan wajib menyimpan alasan, waktu, dan pelaku (Q-09).
8. Peninjauan dan koreksi pemetaan pelanggan historis dapat dilakukan Owner/Admin, tetapi data ambigu tidak boleh digabungkan otomatis (Q-26).
9. Pembaruan master wilayah dilakukan melalui mekanisme terkontrol yang ditetapkan Owner; sumber resmi Kemendagri/BIG dan versi data harus tercatat (Q-27).
10. Pencatatan pembayaran ulang mengikuti kewenangan pencatatan pembayaran biasa; verifikasi tetap berada di tangan Owner/Admin dan pembukaan kembali tetap khusus Owner (Q-08, Q-09, Q-09.5).
11. Matriks ini adalah target kebutuhan. Implementasi saat ini belum sepenuhnya sesuai; misalnya seeder belum memberikan `payments.create` kepada Owner dan belum ada izin ekspor khusus. Kesenjangan ini harus diselesaikan pada tahap implementasi.

---

# 6. Arsitektur Data dan Sumber Kebenaran

## 6.1 Prinsip Sumber Data

1. BI membaca data transaksi, bukan menghitung ulang dari tampilan.
2. Setiap KPI mencantumkan tabel dan field sumber.
3. Data master (pelanggan, kategori, wilayah) dipisahkan dari data transaksi.
4. Snapshot historis pada `detail_pesanan` dipertahankan agar perubahan master layanan tidak mengubah histori.
5. Data yang di-void/soft delete tetap tersimpan untuk audit, tetapi dikeluarkan dari KPI aktif.

## 6.2 Peta Sumber Data

| Domain | Sumber utama | Grain | Field kunci | Catatan kesiapan |
|---|---|---|---|---|
| Pelanggan | Tabel master pelanggan (**belum ada**) | 1 baris per pelanggan | `customer_id`, nama, kontak, alamat, wilayah | Harus dibuat sesuai Q-02. Pemetaan historis otomatis berdasarkan nomor telepon, wajib ditinjau/diperbaiki Owner/Admin sebelum valid; data ambigu tidak digabung otomatis (Q-26). |
| Pesanan | `pesanan` | 1 baris per pesanan | `id_pesanan`, `customer_id` (**belum ada**), `tanggal_masuk`, `estimasi_selesai`, `tanggal_selesai`, `status_pesanan`, `subtotal`, `diskon`, `total_harga` | Perlu `customer_id`, jenis/nilai diskon, soft delete/void. |
| Baris layanan | `detail_pesanan` | 1 baris per layanan per pesanan | `id_pesanan`, `id_layanan`, `nama_layanan`, `harga_satuan`, `jumlah`, `satuan`, `subtotal` | Siap untuk analisis per baris; alokasi diskon dihitung dari pesanan. |
| Pembayaran | `pembayaran` | 1 baris per percobaan pembayaran pada satu pesanan | `id_pesanan`, `id_percobaan`, `parent_attempt_id`, `attempt_no`, `status_pembayaran`, `amount_received`, `amount_applied`, `change_amount`, `tanggal_pembayaran`, `id_metode_pembayaran`, `expires_at` per percobaan | `amount_applied` belum terisi pada pembuatan pesanan. Perlu identitas percobaan, tautan antarpercobaan, `expires_at`, waktu/verifikator, status kedaluwarsa, idempotency, dan jejak pembukaan kembali (Q-09, Q-09.5). |
| Refund | Tabel refund (**belum ada**) | 1 baris per refund | `id_pesanan`, nominal, metode, tanggal, pelaku, persetujuan | Harus dibuat sesuai Q-07/Q-16; nominal tidak melebihi pembayaran berhasil yang diterima. |
| Pengeluaran | `pengeluaran` | 1 baris per pengeluaran | `kategori_id`, `jumlah`, `tanggal`, `id_user`, `source_type`, `source_id`, `is_automatic`, `status_pengeluaran`, penanda biaya benar-benar dikeluarkan/tidak dapat dikembalikan | Perlu master kategori, relasi sumber, kunci anti-duplikasi, status pengeluaran yang independen dari transaksi sumber, dan audit perubahan status (Q-12, Q-12.5). |
| Kategori pengeluaran | Tabel master kategori (**belum ada**) | 1 baris per kategori | `kategori_id`, nama, status aktif | Harus dibuat sesuai Q-13. |
| Status pesanan | `riwayat_status_pesanan` | 1 baris per transisi | `id_pesanan`, status sebelum/sesudah, `tanggal_perubahan`, `id_user` | Siap untuk audit dan durasi tahap. |
| Antar-jemput | `antar_jemput` | 1 baris per tugas | `id_pesanan`, `jenis_antar_jemput`, `status_antar_jemput`, `id_kurir`, `jadwal`, `tanggal_selesai`, wilayah, biaya aktual | Perlu tautan pickup landing, wilayah terstruktur, dan nominal biaya aktual untuk pengeluaran otomatis (Q-12). |
| Riwayat antar-jemput | `riwayat_antar_jemput` | 1 baris per perubahan | `id_antar_jemput`, status, waktu, pelaku | Siap untuk audit aktivitas. |
| Pengguna | `users` | 1 baris per pengguna | `id`, nama, role, status | Perlu soft delete untuk histori kurir (Q-20). |
| Layanan | `layanan` | 1 baris per layanan | `id_layanan`, nama, jenis, harga, aktif | Siap sebagai master; histori memakai snapshot. |
| Master wilayah | Tabel master wilayah (**belum ada**) | 1 baris per wilayah | kode wilayah, nama, level, induk, sumber, versi | Master lokal bersumber Kemendagri/BIG dengan pembaruan terkontrol (Q-27). |

## 6.3 Field yang Harus Ditambahkan untuk BI

Daftar ini adalah kebutuhan data, bukan instruksi implementasi:

1. `pesanan.customer_id` dan tabel master pelanggan.
2. `pesanan.tipe_diskon` (`persen`/`nominal`), `pesanan.nilai_diskon` (nilai asli), dan komponen alokasi diskon per baris bila diperlukan untuk audit.
3. `pesanan.deleted_at`, `pesanan.void_at`, `pesanan.void_by`, `pesanan.void_reason`.
4. `pembayaran.verified_at`, `pembayaran.verified_by`, `pembayaran.rejected_at`, `pembayaran.rejected_by`, `pembayaran.rejection_reason`, `pembayaran.expires_at`, `pembayaran.expired_at`.
5. `pembayaran.reopened_at`, `pembayaran.reopened_by`, `pembayaran.reopen_reason` untuk pembukaan kembali oleh Owner (Q-09).
6. Identitas dan riwayat percobaan pembayaran: `pembayaran.id_percobaan`, `pembayaran.parent_attempt_id`, `pembayaran.attempt_no`, `pembayaran.is_latest_attempt`, `pembayaran.expires_at` per percobaan, serta kunci idempotency agar satu percobaan tidak dihitung dua kali (Q-09.5).
7. `pembayaran.deleted_at`, `pembayaran.void_at`, `pembayaran.void_by`, `pembayaran.void_reason`.
8. Tabel refund dengan relasi ke pesanan dan percobaan pembayaran.
9. `pengeluaran.kategori_id`, `pengeluaran.source_type`, `pengeluaran.source_id`, `pengeluaran.is_automatic`, `pengeluaran.status_pengeluaran`, `pengeluaran.biaya_benar_dikeluarkan`, `pengeluaran.tidak_dapat_dikembalikan`, `pengeluaran.bukti_biaya`, `pengeluaran.status_changed_at`, `pengeluaran.status_changed_by`, `pengeluaran.status_reason` (Q-12, Q-12.5).
10. Tabel master kategori pengeluaran.
11. `antar_jemput.kecamatan`, `antar_jemput.kota_kabupaten` atau relasi ke master wilayah; `antar_jemput.biaya_aktual` atau field biaya per komponen yang dapat menjadi sumber pengeluaran otomatis.
12. Tabel master wilayah lokal dengan kode, level, induk, sumber resmi, dan versi data (Q-27).
13. `users.deleted_at` untuk soft delete.
14. Kolom timestamp konfirmasi selesai dan pelaku konfirmasi.
15. Tabel/antarmuka peninjauan pemetaan pelanggan historis: kandidat, `customer_id` terpilih, status review, alasan, pelaku, dan waktu (Q-26).
16. Kunci unik/indeks anti-duplikasi untuk `pengeluaran` otomatis: `source_type` + `source_id` + komponen.
17. Field/jejak untuk data void agar dapat ditampilkan terpisah tanpa masuk KPI aktif (Q-28).
18. Hubungan tertaut antara transaksi sumber dan pengeluaran sehingga riwayat pembatalan kedua-duanya dapat ditampilkan berdampingan tanpa menggabungkan statusnya (Q-12.5).

## 6.4 Model Refund yang Dibutuhkan

Refund belum ada di implementasi. Untuk mendukung Q-07 dan Q-16, model refund sekurang-kurangnya memuat:

| Field | Keterangan |
|---|---|
| `id_refund` | Identitas refund |
| `id_pesanan` | Pesanan yang dibatalkan |
| `id_pembayaran` | Pembayaran asal yang dikembalikan, jika dapat ditautkan |
| `nominal` | Nominal refund |
| `metode` | Tunai atau transfer |
| `status` | Status refund |
| `alasan` | Alasan pembatalan/refund |
| `requested_by` | Pihak yang mengajukan |
| `approved_by` | Owner yang menyetujui |
| `approved_at` | Waktu persetujuan |
| `paid_at` | Waktu refund benar-benar dibayarkan |
| `reference_number` | Bukti/referensi pengembalian |
| `void_at`, `void_by`, `void_reason` | Jejak audit jika refund dibatalkan |
| `created_at`, `updated_at` | Jejak waktu |

Status refund yang dibutuhkan:

1. `diajukan` — refund belum disetujui.
2. `disetujui` — Owner menyetujui, belum dibayarkan.
3. `ditolak` — refund tidak disetujui.
4. `dibayarkan` — refund sudah dikeluarkan; dihitung pada laporan refund.
5. `void` — refund dibatalkan dengan jejak audit.

Ketentuan BI:

- Hanya refund berstatus `dibayarkan` yang dihitung pada KPI refund dan pengurang penerimaan neto.
- Refund `diajukan`/`disetujui` boleh ditampilkan sebagai komitmen, tetapi bukan pengeluaran kas.
- Tanggal refund adalah `paid_at`.
- Refund 100% berarti seluruh pembayaran berhasil yang telah diterima untuk pesanan tersebut, bukan 100% nilai pesanan jika pelanggan belum membayar penuh (Q-07, Q-16).

---

# 7. Aturan Bisnis BI

## 7.1 Pesanan dan Status

1. Alur utama: **Menunggu → Diproses → Finishing → Selesai** (Q-04).
2. `siap_diambil` adalah sub-status Finishing (Q-05).
3. Pembatalan hanya boleh terjadi saat **Menunggu** (Q-06).
4. Pesanan berstatus `dibatalkan` tidak memiliki piutang dan tidak dihitung sebagai pesanan aktif.
5. `selesai` hanya diberikan setelah pakaian diterima pelanggan atau dikonfirmasi petugas outlet sesuai jenis pemenuhan (Q-23, PRD 6.2).
6. Status pesanan dan status tugas antar-jemput adalah dua dimensi terpisah (PRD 7.4).
7. KPI antrean dan distribusi status menggunakan `pesanan.status_pesanan`. `proses_laundry.status_proses` belum dapat dipakai sampai ada alur pembaruan yang valid.
8. Riwayat perubahan status menjadi sumber audit dan perhitungan waktu tahap.
9. Pembayaran kedaluwarsa tidak otomatis membatalkan pesanan. Pembatalan tetap hanya dapat dilakukan saat Menunggu (Q-06); pembatalan otomatis memerlukan keputusan Owner baru.

## 7.2 Pelanggan

1. Setiap pesanan wajib memiliki `customer_id` (Q-02).
2. Identitas pelanggan tidak boleh ditentukan dari nama atau nomor telepon untuk KPI.
3. Satu pelanggan dapat memiliki beberapa nomor telepon atau alamat; nomor utama disimpan di master, riwayat kontak dapat disimpan terpisah.
4. Pelanggan baru dihitung dari pesanan pertama seumur hidup berdasarkan `customer_id`.
5. Pelanggan aktif dihitung dari pesanan tidak batal dan tidak void pada periode.
6. Pelanggan berulang adalah pelanggan aktif yang sudah memiliki pesanan sebelum periode.
7. Pemetaan pelanggan historis dilakukan otomatis berdasarkan nomor telepon, tetapi hasilnya harus ditinjau dan dapat diperbaiki Owner/Admin sebelum dianggap valid (Q-26).
8. Data ambigu tidak boleh digabungkan otomatis; kandidat yang tidak yakin harus ditandai untuk review manual.
9. `customer_id` tetap identitas resmi BI. Nomor telepon hanya alat bantu pencocokan, bukan pengganti `customer_id`.
10. KPI pelanggan historis tidak boleh dianggap final sebelum pemetaan disetujui.

## 7.3 Pembayaran

1. Dasar penerimaan BI adalah pembayaran **berhasil** (PRD 8.6, Q-10).
2. Nilai penerimaan menggunakan `amount_applied`, bukan `jumlah_bayar` (Q-10).
3. `amount_received` mencatat uang yang benar-benar diterima; `amount_applied` mencatat yang dialokasikan; `change_amount` mencatat kembalian (Q-11).
4. Untuk tunai: `amount_received = amount_applied + change_amount`.
5. Untuk transfer/QRIS: `change_amount = 0`; kelebihan pembayaran tidak menjadi saldo pelanggan (PRD 8.5).
6. Pembayaran `menunggu` tidak menambah pendapatan dan tidak mengurangi piutang (PRD 8.6).
7. Pembayaran `dibatalkan` tidak dihitung.
8. Verifikasi transfer/QRIS dilakukan Owner atau Admin; Karyawan hanya mencatat (Q-08).
9. Setiap verifikasi wajib menyimpan waktu dan verifikator.
10. Transfer bank dan QRIS memiliki batas pending **1 jam sejak pesanan dibuat** untuk percobaan awal (Q-09). Batas dihitung dari waktu pesanan dibuat, bukan waktu record pembayaran dibuat.
11. Pembayaran yang melewati batas tersebut berstatus **kedaluwarsa** dan tidak boleh diverifikasi secara normal, meskipun pelanggan menyatakan bukti sudah dikirim sebelum batas waktu (Q-09).
12. Pelanggan boleh melakukan **pembayaran ulang pada pesanan yang sama**; pesanan tidak perlu dibuat ulang hanya karena percobaan sebelumnya kedaluwarsa (Q-09.5).
13. Setiap pembayaran ulang adalah **percobaan baru** yang memiliki identitas unik, tautan ke percobaan sebelumnya, status sendiri, dan batas waktu baru **1 jam** (Q-09.5). Titik awal jendela baru tercatat sebagai pertanyaan untuk Owner pada Bagian 15.1 dan belum diterapkan sebagai asumsi.
14. Riwayat seluruh percobaan tetap dipertahankan, termasuk percobaan kedaluwarsa, dibatalkan, dan berhasil, serta dapat ditampilkan per pesanan (Q-09.5).
15. Pembayaran kedaluwarsa hanya dapat dibuka kembali untuk verifikasi dengan **persetujuan Owner**; pembukaan kembali adalah pengecualian, bukan verifikasi biasa, dan wajib menyimpan alasan, pelaku, serta waktu (Q-09, Q-09.5).
16. Tanggal penerimaan transfer/QRIS adalah tanggal percobaan berhasil diverifikasi. Untuk tunai, tanggal penerimaan adalah tanggal pembayaran dicatat. Jika data verifikasi belum tersedia pada data historis, gunakan `tanggal_pembayaran` dan tandai sebagai data yang perlu validasi.
17. **Pencegahan penghitungan ganda (Q-09.5):** hanya percobaan berhasil dan tidak di-void yang menjadi penerimaan atau pelunasan; satu percobaan hanya dihitung sekali (idempotency); jumlah `amount_applied` seluruh percobaan berhasil pada satu pesanan tidak boleh melebihi `total_harga`; percobaan kedaluwarsa tidak boleh disalin menjadi percobaan berhasil tanpa pembukaan kembali Owner.
18. Pembayaran pada pesanan batal diproses melalui refund dan tidak menjadi pendapatan (Q-16). Perlakuan dana dari percobaan kedaluwarsa yang benar-benar diterima tercatat sebagai pertanyaan untuk Owner pada Bagian 15.1.
19. Pembayaran kedaluwarsa tidak menambah pendapatan dan tidak mengurangi piutang; pembayaran ulang yang berhasil mengurangi piutang hanya sebesar `amount_applied` percobaan tersebut.
20. Pembayaran yang sudah `berhasil` sebelum kedaluwarsa tidak berubah menjadi kedaluwarsa karena waktu berjalan.
21. Pembayaran tunai tidak memiliki masa pending 1 jam; tunai dicatat berhasil saat diterima sesuai Q-11.

### 7.3.1 Siklus Pembayaran Ulang (Q-09.5)

| Langkah | Aturan BI |
|---|---|
| Percobaan awal transfer/QRIS | Jendela 1 jam sejak pesanan dibuat (Q-09) |
| Percobaan awal kedaluwarsa | Tidak diverifikasi normal; tidak menambah pendapatan; tidak mengurangi piutang; tetap tersimpan dalam riwayat |
| Pembayaran ulang | Percobaan baru pada pesanan yang sama; identitas unik; tautan ke percobaan sebelumnya; jendela baru 1 jam sejak percobaan baru dibuat (Q-09.5) |
| Verifikasi ulang | Owner/Admin; Karyawan hanya mencatat; percobaan kedaluwarsa tidak masuk alur verifikasi normal |
| Pengecualian | Pembukaan kembali percobaan kedaluwarsa hanya Owner, dengan alasan, waktu, dan pelaku |
| Pelaporan | Penerimaan hanya dari percobaan berhasil; riwayat percobaan tersedia pada drill-down dan laporan; tidak ada double counting |

## 7.4 Piutang

Rumus piutang per pesanan:

```
Piutang Pesanan = max(0, total_harga - Σ amount_applied pembayaran berhasil)
```

Ketentuan:

1. Hanya berlaku untuk pesanan yang tidak `dibatalkan` dan tidak di-void.
2. Pembayaran `menunggu` tidak mengurangi piutang.
3. Pembayaran `kedaluwarsa` tidak mengurangi piutang.
4. Pembayaran pada pesanan batal tidak dihitung sebagai pelunasan; pesanan batal memiliki piutang 0.
5. Total piutang adalah jumlah piutang seluruh pesanan yang memenuhi ketentuan.
6. Jumlah pesanan belum lunas = jumlah pesanan dengan piutang > 0.
7. Piutang tidak boleh negatif.
8. Piutang harus dapat di-drill-down per pesanan dan per percobaan pembayaran.
9. Pembayaran ulang yang berhasil mengurangi piutang hanya sekali, sebesar `amount_applied` percobaan tersebut; percobaan kedaluwarsa tidak mengurangi piutang meskipun riwayatnya tetap tersimpan (Q-09.5).

## 7.5 Refund

1. Refund 100% diberikan untuk pembatalan yang memenuhi aturan, yaitu saat Menunggu (Q-07, PRD 9.1). Refund 100% berarti seluruh pembayaran berhasil yang telah diterima untuk pesanan tersebut, bukan 100% dari nilai pesanan jika pelanggan belum membayar penuh.
2. Refund hanya disetujui dan diproses Owner (PRD 9.3).
3. Refund dicatat sebagai transaksi tersendiri, bukan pembayaran negatif dan bukan pengeluaran operasional.
4. Refund mencakup: pesanan terkait, nominal, metode pengembalian, tanggal, pelaku, dan persetujuan.
5. Refund tidak dihitung sebagai pendapatan.
6. Refund mengurangi penerimaan neto pada periode tanggal refund. Pada laporan, pembayaran asal tetap terlihat sebagai penerimaan bruto dan refund sebagai pengurang; pendapatan aktual tidak memuat pembayaran yang telah di-refund.
7. Refund tidak boleh melebihi total `amount_applied` yang berhasil untuk pesanan tersebut.
8. Refund pada pesanan batal harus dapat ditelusuri dari pesanan ke pembayaran asal dan ke refund.
9. Refund tidak boleh dicatat sebagai pengeluaran operasional atau mengurangi nilai pesanan secara langsung.
10. Hanya refund berstatus `dibayarkan` yang dihitung pada KPI refund; refund `diajukan`/`disetujui` ditampilkan sebagai komitmen, bukan kas keluar.

## 7.6 Pengeluaran

1. Pengeluaran wajib mencatat komponen berikut (Q-12):
   - biaya operasional penjemputan dan pengantaran;
   - biaya transportasi kurir;
   - bahan laundry;
   - listrik dan air;
   - biaya operasional lainnya.
2. Pencatatan menggunakan kombinasi otomatis dan manual (Q-12):
   - **otomatis** jika nominal aktual tersedia dari transaksi sistem;
   - **manual** melalui formulir Owner/Admin jika tidak ada nominal dari transaksi sistem.
3. Setiap pengeluaran memiliki kategori dari master yang dikelola Owner (Q-13).
4. Setiap pengeluaran memiliki nominal **aktual**, bukan estimasi, dan tanggal transaksi (PRD 11.2, Q-12).
5. Pengeluaran otomatis harus memiliki relasi ke transaksi sumber (`source_type`, `source_id`) dan penanda `is_automatic`.
6. Satu transaksi sumber tidak boleh menghasilkan pengeluaran ganda untuk komponen yang sama; duplikasi harus **ditolak otomatis** (Q-12).
7. Pengeluaran otomatis dicatat ketika kurir menyelesaikan penjemputan/pengantaran (Q-12).
8. Pengeluaran manual hanya digunakan untuk biaya yang tidak memiliki nominal dari transaksi sistem; tidak boleh memakai tarif asumsi sebagai pengganti (Q-12).
9. Pengeluaran tidak boleh langsung mengurangi nilai pesanan; pengeluaran dibandingkan pada periode laporan.
10. Biaya antar-jemput tetap dicatat meskipun pelanggan tidak dikenakan biaya (PRD 7.1, 11.2).
11. Komponen biaya yang tidak memiliki nominal aktual dari transaksi sistem tetap dapat dicatat manual; tidak boleh dihitung otomatis dengan estimasi.
12. Status pengeluaran adalah dimensi tersendiri dan tidak mengikuti status transaksi sumber secara otomatis (Q-12.5).
13. Jika transaksi sumber dibatalkan **sebelum biaya benar-benar dikeluarkan**, pengeluaran terkait dapat dibatalkan dengan perubahan status yang tercatat (Q-12.5).
14. Jika biaya **sudah benar-benar dikeluarkan dan tidak dapat dikembalikan**, pengeluaran tetap `berlaku`, tetap memuat nominal aktual, dan tetap masuk laporan pengeluaran walaupun transaksi sumber dibatalkan (Q-12.5).
15. Riwayat transaksi sumber dan riwayat status pengeluaran tetap tersedia untuk audit dan saling tertaut, tanpa menggabungkan kedua status menjadi satu field (Q-12.5).

### 7.6.1 Q-12.5 — Status Pengeluaran saat Transaksi Sumber Dibatalkan

**Aturan berlaku (keputusan terbaru Owner):**

| Kondisi | Status pengeluaran | Perlakuan BI |
|---|---|---|
| Transaksi sumber dibatalkan, biaya belum benar-benar dikeluarkan | Pengeluaran dapat dibatalkan | Tidak masuk total pengeluaran aktif; riwayat pembatalan tetap diaudit |
| Transaksi sumber dibatalkan, biaya sudah benar-benar dikeluarkan dan tidak dapat dikembalikan | Pengeluaran tetap `berlaku` | Nominal aktual tetap masuk laporan pengeluaran dan Selisih Pendapatan dan Pengeluaran |
| Transaksi sumber tidak dibatalkan | Mengikuti status pengeluaran normal | Dihitung sesuai status pengeluaran |

Ketentuan dokumentasi:

1. Status transaksi sumber dan status pengeluaran wajib disimpan terpisah.
2. Aturan lama "semua pengeluaran otomatis ikut dibatalkan ketika transaksi sumber dibatalkan" **telah digantikan** dan tidak boleh dipakai.
3. Setiap perubahan status pengeluaran menyimpan waktu, pelaku, alasan, dan referensi ke transaksi sumber.
4. Laporan pengeluaran dapat menampilkan secara terpisah biaya aktual yang berasal dari transaksi batal, tanpa mengurangi total pengeluaran.
5. Rekonsiliasi pengeluaran memakai nominal aktual pengeluaran `berlaku`, termasuk biaya tidak dapat dikembalikan dari transaksi batal.

### 7.6.2 Detail Operasional Q-12.5 yang Masih Memerlukan Owner

Owner telah menetapkan prinsip Q-12.5. Hal berikut belum diatur dan tidak boleh diisi dengan asumsi:

1. **Penentu biaya benar-benar dikeluarkan.** Rekomendasi: Owner/Admin pemegang `finance.manage` yang menegaskan; Karyawan/Kurir hanya melaporkan. Alternatif: pelapor menandai lalu divalidasi Owner/Admin. Dampak jika tidak diputuskan: penandaan biaya tidak memiliki otoritas yang jelas dan sulit diaudit.
2. **Bukti yang diperlukan.** Rekomendasi: nota/kwitansi/bukti transfer wajib dicatat sebelum status diubah. Alternatif: keterangan tertulis tanpa lampiran. Dampak jika tidak diputuskan: biaya tidak dapat dikembalikan sulit dibuktikan saat rekonsiliasi.
3. **Representasi biaya tidak dapat dikembalikan.** Rekomendasi: status pengeluaran tetap `berlaku` dengan penanda `tidak_dapat_dikembalikan = ya` dan referensi transaksi batal. Alternatif: kategori khusus "biaya transaksi batal". Dampak jika tidak diputuskan: biaya dapat understate atau terhitung ganda.

Pertanyaan ini diajukan kepada Owner pada Bagian 15.1 dan tidak diterapkan sebelum disetujui.

## 7.7 Diskon

1. Diskon berada pada tingkat pesanan (Q-14).
2. Jenis diskon mendukung persentase dan nominal Rupiah (Q-15).
3. Jenis dan nilai asli diskon harus tersimpan agar dapat ditelusuri.
4. Diskon nominal final tidak boleh melebihi subtotal pesanan.
5. Diskon dialokasikan ke setiap baris layanan secara proporsional terhadap subtotal baris:

```
Alokasi Diskon Baris = Diskon Pesanan × (Subtotal Baris ÷ Subtotal Pesanan)
Nilai Neto Baris = Subtotal Baris - Alokasi Diskon Baris
```

6. Jika subtotal pesanan nol, diskon harus nol dan alokasi nol.
7. Alokasi dihitung dengan **presisi penuh**; sisa pembulatan didistribusikan secara deterministik sehingga jumlah alokasi seluruh baris **sama persis** dengan diskon pesanan (Q-29).
8. Distribusi sisa tidak boleh membuat nilai neto baris negatif atau melebihi subtotal baris.
9. Nilai layanan pada laporan harus dinyatakan sebagai bruto dan neto setelah diskon.
10. Perhitungan alokasi harus dapat diaudit dan menghasilkan angka yang sama setiap kali dijalankan.

## 7.8 Layanan

1. Satu pesanan dapat memiliki banyak baris layanan (Q-03).
2. BI wajib membedakan:
   - jumlah pesanan;
   - jumlah baris layanan;
   - total kuantitas per satuan;
   - nilai bruto per layanan;
   - nilai neto per layanan setelah diskon.
3. Kuantitas dengan satuan berbeda (kg, pcs) tidak boleh dijumlahkan tanpa pemisahan satuan.
4. Nama layanan dan harga satuan menggunakan snapshot `detail_pesanan` agar histori tidak berubah saat master diperbarui.
5. "Layanan terpopuler" harus selalu disertai dasar metrik: jumlah pesanan, jumlah baris, kuantitas, atau nilai.

## 7.9 Logistik

1. Penjemputan dan pengantaran adalah aktivitas terpisah (PRD 7.2–7.4).
2. Satu pesanan dapat memiliki penjemputan, pengantaran, atau keduanya.
3. Setiap tugas memiliki jenis, status, kurir, jadwal, waktu selesai, dan riwayat.
4. Permintaan pickup dari landing page bukan pesanan sampai pakaian diterima dan diperiksa di outlet (PRD 4.1B).
5. Permintaan pickup landing wajib ditautkan ke pesanan setelah pesanan dibuat (Q-19).
6. Wilayah logistik dicatat sampai kecamatan dan kota/kabupaten (Q-18) menggunakan master wilayah lokal yang bersumber resmi dari Kemendagri/BIG dengan pembaruan terkontrol (Q-27).
7. Identitas kurir dipertahankan melalui soft delete user (Q-20).
8. Aktivitas kurir hanya untuk jejak audit, bukan ranking (Q-24).
9. Biaya logistik dicatat sebagai pengeluaran otomatis ketika kurir menyelesaikan penjemputan/pengantaran, jika nominal aktual tersedia pada transaksi sumber (Q-12).
10. Jika nominal biaya tidak tersedia dari transaksi sistem, biaya dicatat manual oleh Owner/Admin dengan nominal aktual (Q-12).
11. Pembatalan tugas tidak serta-merta membatalkan pengeluaran; perlakuan mengikuti Q-12.5 berdasarkan apakah biaya benar-benar dikeluarkan dan tidak dapat dikembalikan.

## 7.10 Retensi dan Audit

1. Pesanan dan pembayaran menggunakan soft delete/void, bukan hard delete (Q-21).
2. Setiap void menyimpan waktu, pelaku, dan alasan.
3. Data void tidak dihitung dalam KPI transaksi aktif maupun pendapatan.
4. Data void tetap tersedia dan ditampilkan terpisah untuk audit dan rekonsiliasi (Q-28).
5. Laporan audit void harus menampilkan nilai asal, alasan, waktu, dan pelaku.
6. Perubahan status, pembayaran, refund, dan pengeluaran harus memiliki jejak audit.
7. Filter void harus diterapkan konsisten pada ringkasan, rincian, dashboard, dan ekspor.
8. Riwayat percobaan pembayaran, termasuk percobaan kedaluwarsa dan pembukaan kembali, menjadi bagian dari jejak audit (Q-09.5).
9. Riwayat perubahan status pengeluaran dan status transaksi sumber tetap tersedia secara terpisah dan tertaut (Q-12.5).

---

# 8. Katalog KPI

## 8.1 Konvensi

- **Grain**: tingkat baris yang dihitung.
- **Periode**: mengikuti periode laporan yang dipilih.
- **Status kesiapan**: `Siap`, `Sebagian`, `Belum siap`.
- Semua KPI mengecualikan data yang di-void/soft delete, kecuali KPI audit.
- Semua KPI menggunakan zona waktu `Asia/Jakarta`.
- Pembagi nol menghasilkan `null`/“tidak dapat dihitung”, bukan `0`.
- Rasio dan persentase harus menampilkan pembilang dan penyebut agar dapat diperiksa.

## 8.2 KPI Pesanan dan Operasional

| ID | KPI | Definisi/Rumus | Sumber | Grain/Filter | Status |
|---|---|---|---|---|---|
| O-01 | Jumlah pesanan masuk | `COUNT(id_pesanan)` berdasarkan `tanggal_masuk` | `pesanan` | Pesanan; tidak void; termasuk pesanan yang kemudian batal | Siap |
| O-02 | Jumlah pesanan selesai | `COUNT(id_pesanan)` dengan `status_pesanan = selesai` berdasarkan `tanggal_selesai` | `pesanan` | Pesanan; tidak void | Siap |
| O-03 | Jumlah pesanan batal | `COUNT` transisi ke `dibatalkan` berdasarkan `tanggal_perubahan` | `riwayat_status_pesanan` | Transisi status | Siap |
| O-04 | Pesanan aktif | `COUNT` pesanan dengan status Menunggu, Diproses, atau Finishing | `pesanan` | Pesanan; tidak batal, tidak void | Siap |
| O-05 | Distribusi status | `COUNT` per status; `siap_diambil` diagregasi ke Finishing pada tampilan utama | `pesanan` | Pesanan | Sebagian — perlu pemetaan sub-status |
| O-06 | Rata-rata nilai pesanan | `SUM(total_harga) ÷ COUNT(id_pesanan)` | `pesanan` | Pesanan; tidak batal, tidak void | Siap |
| O-07 | Lead time pesanan | `tanggal_selesai - tanggal_masuk` | `pesanan` | Pesanan selesai | Sebagian — perlu validasi tanggal |
| O-08 | Ketepatan waktu | `tanggal_selesai <= estimasi_selesai` | `pesanan` | Pesanan selesai dengan kedua tanggal | Sebagian — definisi final, data perlu validasi |
| O-09 | Tingkat tepat waktu | `COUNT(tepat waktu) ÷ COUNT(pesanan yang dapat dinilai)` | `pesanan` | Pesanan selesai dengan kedua tanggal | Sebagian |
| O-10 | Pesanan tidak dapat dinilai | `COUNT` pesanan selesai tanpa `estimasi_selesai` atau `tanggal_selesai` | `pesanan` | Pesanan selesai | Siap |
| O-11 | Antrean per status | `COUNT` pesanan aktif per status | `pesanan` | Pesanan | Siap — gunakan status pesanan, bukan `proses_laundry` |
| O-12 | WIP | `COUNT` pesanan berstatus Diproses atau Finishing | `pesanan` | Pesanan | Siap |
| O-13 | Pesanan siap diserahkan | `COUNT` pesanan berstatus Finishing dengan sub-status `siap_diambil` | `pesanan` | Pesanan | Sebagian — sub-status perlu ditegakkan |

## 8.3 KPI Keuangan

| ID | KPI | Definisi/Rumus | Sumber | Grain/Filter | Status |
|---|---|---|---|---|---|
| F-01 | Nilai pesanan bruto | `SUM(subtotal)` | `pesanan` | Pesanan; tidak batal, tidak void | Siap |
| F-02 | Total diskon | `SUM(diskon)` | `pesanan` | Pesanan; tidak batal, tidak void | Sebagian — jenis diskon belum tersimpan |
| F-03 | Nilai pesanan neto | `SUM(total_harga)` | `pesanan` | Pesanan; tidak batal, tidak void | Siap |
| F-04 | Penerimaan bruto | `SUM(amount_applied)` pembayaran berhasil | `pembayaran` | Pembayaran; tidak void | Sebagian — `amount_applied` belum lengkap |
| F-05 | Uang diterima | `SUM(amount_received)` pembayaran berhasil | `pembayaran` | Semua metode; tidak void | Sebagian |
| F-06 | Kembalian tunai | `SUM(change_amount)` | `pembayaran` | Pembayaran tunai; tidak void | Sebagian |
| F-07 | Pembayaran per metode | `SUM(amount_applied)` per `id_metode_pembayaran` | `pembayaran` | Pembayaran berhasil; tidak void | Sebagian |
| F-08 | Pembayaran pending | `COUNT` dan `SUM(jumlah_bayar)` percobaan status `menunggu` yang masih dalam jendela 1 jam | `pembayaran` + `pesanan` | Percobaan pending per pesanan; belum kedaluwarsa | Sebagian — perlu `expires_at` per percobaan |
| F-09 | Total piutang | `SUM(piutang per pesanan)` | `pesanan` + `pembayaran` | Pesanan tidak batal, tidak void | Sebagian — sumber field belum konsisten |
| F-10 | Jumlah pesanan belum lunas | `COUNT` pesanan dengan piutang > 0 | `pesanan` + `pembayaran` | Pesanan tidak batal, tidak void | Sebagian |
| F-11 | Refund | `SUM(nominal_refund)` berdasarkan tanggal refund | Tabel refund | Refund tidak void | Belum siap — tabel belum ada |
| F-12 | Pendapatan aktual | `F-04 - F-11` | `pembayaran` + refund | Periode yang sama | Belum siap |
| F-13 | Total pengeluaran | `SUM(jumlah)` berdasarkan tanggal pengeluaran, mencakup otomatis dan manual | `pengeluaran` | Pengeluaran tidak void | Sebagian — otomatis belum ada |
| F-14 | Selisih Pendapatan dan Pengeluaran | `F-12 - F-13` | `pembayaran` + refund + `pengeluaran` | Periode yang sama | Belum siap |
| F-15 | Collection rate | `F-04 ÷ F-03` | `pembayaran` + `pesanan` | Periode yang sama | Sebagian |
| F-16 | Rata-rata pembayaran per pesanan | `F-04 ÷ COUNT(DISTINCT id_pesanan)` | `pembayaran` | Pembayaran berhasil | Sebagian |
| F-17 | Rasio refund | `F-11 ÷ F-04` | Refund + pembayaran | Periode yang sama | Belum siap |
| F-18 | Percobaan kedaluwarsa | `COUNT` dan `SUM(jumlah_bayar)` percobaan transfer/QRIS yang melewati 1 jam tanpa verifikasi | `pembayaran` | Percobaan kedaluwarsa; bukan pendapatan, bukan pelunasan | Belum siap — status/expiry per percobaan belum ada |
| F-19 | Pembukaan kembali pembayaran | `COUNT` percobaan kedaluwarsa yang dibuka kembali Owner | `pembayaran` + audit | Audit | Belum siap — alur belum ada |
| F-20 | Percobaan pembayaran ulang | `COUNT` percobaan baru pada pesanan yang sama setelah percobaan sebelumnya kedaluwarsa; `COUNT(DISTINCT id_pesanan)` sebagai pesanan dengan pembayaran ulang | `pembayaran` | Percobaan; tautan ke percobaan sebelumnya | Belum siap — identitas percobaan belum ada (Q-09.5) |
| F-21 | Biaya aktual dari transaksi batal | `SUM(jumlah)` pengeluaran `berlaku` yang transaksi sumbernya dibatalkan dan biayanya tidak dapat dikembalikan | `pengeluaran` + transaksi sumber | Pengeluaran berlaku; tidak void | Belum siap — status dan penanda belum ada (Q-12.5) |

Catatan:

- **F-04** mencatat seluruh pembayaran berhasil pada periode, termasuk pembayaran yang kemudian di-refund. **F-11** dan **F-12** menunjukkan pengurangannya. Pembayaran pada pesanan batal tidak boleh dibaca sebagai pendapatan final tanpa memperhitungkan refund (Q-16).
- **F-05** adalah uang yang benar-benar diterima dan dipakai untuk rekonsiliasi kas; bukan angka pendapatan.
- **F-06** bukan pendapatan dan tidak boleh mengurangi piutang.
- **F-08** memakai `jumlah_bayar` hanya untuk menampilkan nominal percobaan yang masih pending, bukan sebagai penerimaan. Percobaan yang sudah kedaluwarsa tidak termasuk F-08 dan tidak mengurangi piutang (Q-09, Q-09.5).
- **F-13** mencakup pengeluaran otomatis dan manual berdasarkan status pengeluaran, bukan status transaksi sumber. Pengeluaran dibatalkan hanya jika biaya belum benar-benar dikeluarkan; biaya aktual yang sudah dikeluarkan dan tidak dapat dikembalikan tetap dihitung meskipun transaksi sumber batal (Q-12.5). F-21 adalah rincian dari F-13 dan tidak menjadi pengurang F-13.
- **F-20 dan F-18** saling melengkapi: F-18 menghitung percobaan yang gagal karena kedaluwarsa, F-20 menghitung percobaan ulang yang dibuat pada pesanan yang sama. Keduanya tidak menambah pendapatan.

## 8.4 KPI Pelanggan

| ID | KPI | Definisi/Rumus | Sumber | Grain/Filter | Status |
|---|---|---|---|---|---|
| C-01 | Pelanggan aktif | `COUNT(DISTINCT customer_id)` dengan minimal satu pesanan tidak batal dan tidak void | `pesanan` | Periode | Belum siap — `customer_id` belum ada |
| C-02 | Pelanggan baru | `COUNT` pelanggan dengan pesanan pertama valid pada periode | `pesanan` + master pelanggan | Periode | Belum siap |
| C-03 | Pelanggan berulang | `C-01 - C-02` atau pelanggan aktif yang memiliki pesanan valid sebelum periode | `pesanan` + master pelanggan | Periode | Belum siap |
| C-04 | Repeat rate | `C-03 ÷ C-01` | `pesanan` + master pelanggan | Periode | Belum siap |
| C-05 | Retensi kohort | Persentase pelanggan dalam kohort yang kembali memiliki pesanan valid pada periode observasi | `pesanan` + master pelanggan | Kohort berdasarkan pesanan pertama valid (Q-30) | Belum siap — perlu `customer_id` dan pemetaan tervalidasi |
| C-06 | Frekuensi pesanan | `COUNT(pesanan) ÷ COUNT(DISTINCT customer_id)` | `pesanan` | Periode | Belum siap |
| C-07 | Nilai pesanan pelanggan seumur hidup | `SUM(total_harga)` per pelanggan (nilai pesanan neto, bukan kas) | `pesanan` | Kumulatif; tidak batal, tidak void | Belum siap |
| C-08 | Pelanggan tanpa `customer_id` | `COUNT` pesanan tanpa `customer_id` | `pesanan` | Data quality | Belum siap |
| C-09 | Ukuran kohort | `COUNT(DISTINCT customer_id)` per kohort pesanan pertama valid | `pesanan` + master pelanggan | Kohort | Belum siap |

## 8.5 KPI Layanan

| ID | KPI | Definisi/Rumus | Sumber | Grain/Filter | Status |
|---|---|---|---|---|---|
| S-01 | Jumlah baris layanan | `COUNT(id_detail)` | `detail_pesanan` | Baris layanan | Siap |
| S-02 | Jumlah pesanan per layanan | `COUNT(DISTINCT id_pesanan)` per layanan | `detail_pesanan` | Baris layanan | Siap |
| S-03 | Total kuantitas | `SUM(jumlah)` per `satuan` dan layanan | `detail_pesanan` | Baris layanan; pisahkan satuan | Siap |
| S-04 | Nilai bruto layanan | `SUM(subtotal)` per layanan | `detail_pesanan` | Baris layanan | Siap |
| S-05 | Diskon dialokasikan | `diskon pesanan × (subtotal baris ÷ subtotal pesanan)` dengan presisi penuh dan distribusi sisa pembulatan | `pesanan` + `detail_pesanan` | Baris layanan | Sebagian — perlu jenis diskon dan algoritma Q-29 |
| S-06 | Nilai neto layanan | `S-04 - S-05` | `detail_pesanan` + `pesanan` | Baris layanan | Sebagian |
| S-07 | Layanan populer | Ranking berdasarkan metrik yang dipilih (pesanan/baris/kuantitas/nilai) | `detail_pesanan` | Baris layanan | Sebagian — metrik harus eksplisit |
| S-08 | Tren layanan | Nilai/kuantitas per periode per layanan | `detail_pesanan` | Baris layanan | Siap untuk bruto |
| S-09 | Selisih alokasi diskon | `SUM(alokasi diskon baris) - diskon pesanan` per pesanan | `pesanan` + `detail_pesanan` | Baris layanan | Belum siap — harus 0 setelah Q-29 |

## 8.6 KPI Logistik

| ID | KPI | Definisi/Rumus | Sumber | Grain/Filter | Status |
|---|---|---|---|---|---|
| L-01 | Permintaan pickup | `COUNT` tugas `penjemputan` dengan `sumber = landing` | `antar_jemput` | Tugas | Siap |
| L-02 | Pickup terverifikasi | `COUNT` tugas landing yang statusnya bukan `menunggu_verifikasi` dan bukan `gagal` | `antar_jemput` | Tugas | Siap |
| L-03 | Pickup ditolak | `COUNT` status `gagal` sebelum penugasan | `antar_jemput` | Tugas | Siap |
| L-04 | Tugas pickup selesai | `COUNT` tugas `penjemputan` status `selesai` | `antar_jemput` | Tugas | Siap |
| L-05 | Tugas pengantaran selesai | `COUNT` tugas `pengantaran` status `selesai` | `antar_jemput` | Tugas | Siap |
| L-06 | Rata-rata durasi pickup | `tanggal_selesai - jadwal` untuk pickup selesai | `antar_jemput` | Tugas | Sebagian — validasi jadwal |
| L-07 | Rata-rata durasi pengantaran | `tanggal_selesai - jadwal` untuk pengantaran selesai | `antar_jemput` | Tugas | Sebagian |
| L-08 | Konversi pickup ke pesanan | `COUNT(pickup dengan id_pesanan) ÷ COUNT(pickup terverifikasi)` | `antar_jemput` | Tugas | Belum siap — tautan belum ada |
| L-09 | Distribusi wilayah | `COUNT` tugas per kecamatan/kota | `antar_jemput` + master wilayah | Tugas | Belum siap — master wilayah belum ada (Q-27) |
| L-10 | Biaya logistik | `SUM` biaya aktual per tugas dari pengeluaran otomatis | `antar_jemput` + `pengeluaran` | Tugas; tidak void | Belum siap — kolom biaya dan mesin pengeluaran belum ada (Q-12) |
| L-11 | Aktivitas kurir | `COUNT` tugas per kurir sebagai jejak audit | `antar_jemput` | Kurir | Siap, bukan ranking |
| L-12 | Tugas gagal | `COUNT` status `gagal` per jenis | `antar_jemput` | Tugas | Siap |

## 8.7 KPI Diskon dan Refund

| ID | KPI | Definisi/Rumus | Sumber | Grain/Filter | Status |
|---|---|---|---|---|---|
| D-01 | Jumlah pesanan diskon | `COUNT` pesanan dengan `diskon > 0` | `pesanan` | Pesanan | Siap |
| D-02 | Total diskon | `SUM(diskon)` | `pesanan` | Pesanan | Sebagian |
| D-03 | Diskon persentase | `COUNT`/`SUM` pesanan dengan `tipe_diskon = persen` | `pesanan` | Pesanan | Belum siap — field belum ada |
| D-04 | Diskon nominal | `COUNT`/`SUM` pesanan dengan `tipe_diskon = nominal` | `pesanan` | Pesanan | Belum siap |
| D-05 | Rata-rata diskon | `D-02 ÷ D-01` | `pesanan` | Pesanan | Siap |
| D-06 | Rasio diskon | `D-02 ÷ F-01` | `pesanan` | Pesanan | Siap |
| D-07 | Ketepatan alokasi diskon | `COUNT` pesanan dengan `SUM(alokasi baris) <> diskon pesanan` | `pesanan` + `detail_pesanan` | Pesanan | Belum siap — harus 0 setelah Q-29 |
| R-01 | Jumlah refund | `COUNT` refund | Tabel refund | Refund | Belum siap |
| R-02 | Total refund | `SUM(nominal_refund)` | Tabel refund | Refund | Belum siap |
| R-03 | Refund per metode | `SUM` per metode pengembalian | Tabel refund | Refund | Belum siap |

## 8.8 KPI Kualitas Data

| ID | KPI | Definisi/Rumus | Tujuan |
|---|---|---|---|
| QD-01 | Pembayaran berhasil tanpa `amount_applied` | `COUNT` pembayaran berhasil dengan `amount_applied = 0` | Mendeteksi data yang belum siap untuk BI |
| QD-02 | Pembayaran dengan `amount_applied` berbeda dari `jumlah_bayar` | `COUNT` pembayaran berhasil dengan `amount_applied <> jumlah_bayar` | Menandai data yang perlu diperiksa; selisih belum tentu error karena kembalian |
| QD-03 | Pesanan tanpa `customer_id` | `COUNT` pesanan dengan `customer_id` null | Mengukur kesiapan BI pelanggan |
| QD-04 | Pengeluaran tanpa kategori master | `COUNT` pengeluaran tanpa `kategori_id` | Mengukur kesiapan laporan kategori |
| QD-05 | Pengeluaran tanpa sumber | `COUNT` pengeluaran otomatis tanpa `source_type`/`source_id` | Mendeteksi pengeluaran yang tidak dapat diaudit |
| QD-06 | Tugas antar-jemput tanpa pesanan | `COUNT` tugas internal dengan `id_pesanan` null | Mendeteksi tautan yang hilang |
| QD-07 | Pesanan selesai tanpa tanggal selesai | `COUNT` status selesai dengan `tanggal_selesai` null | Mengukur kualitas KPI waktu |
| QD-08 | Pembayaran pada pesanan batal tanpa refund | `COUNT` pesanan batal yang memiliki pembayaran berhasil tanpa refund | Mendeteksi pelanggaran Q-16 |
| QD-09 | Duplikasi pengeluaran sumber | `COUNT` grup `source_type` + `source_id` + komponen dengan lebih dari satu pengeluaran | Mendeteksi duplikasi |
| QD-10 | Refund melebihi pembayaran | `COUNT` pesanan dengan total refund > total `amount_applied` | Mendeteksi anomali refund |
| QD-11 | Rekonsiliasi tunai | `COUNT` pembayaran tunai dengan `amount_received - amount_applied - change_amount <> 0` | Mendeteksi kesalahan pemisahan uang diterima, alokasi, dan kembalian |
| QD-12 | Pembayaran kedaluwarsa diverifikasi tanpa pembukaan kembali | `COUNT` pembayaran `kedaluwarsa` yang menjadi `berhasil` tanpa jejak pembukaan kembali Owner | Mendeteksi pelanggaran Q-09 |
| QD-13 | Data void masuk KPI | `COUNT` baris void yang masih muncul pada KPI aktif | Mendeteksi pelanggaran filter Q-28 |
| QD-14 | Pemetaan pelanggan belum ditinjau | `COUNT` kandidat pemetaan historis yang belum disetujui/ditolak | Mengukur kesiapan KPI pelanggan historis |
| QD-15 | Wilayah tidak terpetakan | `COUNT` tugas/alamat tanpa relasi wilayah | Mengukur kesiapan analisis wilayah Q-27 |
| QD-16 | Pengeluaran otomatis tanpa nominal aktual | `COUNT` pengeluaran otomatis dengan `jumlah = 0` atau tanpa bukti nominal | Mendeteksi pelanggaran Q-12 |
| QD-17 | Double counting percobaan pembayaran | `COUNT` pesanan dengan jumlah `amount_applied` percobaan berhasil melebihi `total_harga`, atau percobaan yang dihitung lebih dari sekali | Mendeteksi pelanggaran Q-09.5 |
| QD-18 | Percobaan tanpa identitas/tautan | `COUNT` percobaan pembayaran ulang tanpa `id_percobaan`, `parent_attempt_id`, atau batas waktu sendiri | Mengukur kesiapan riwayat percobaan Q-09.5 |
| QD-19 | Status pengeluaran mengikuti sumber | `COUNT` pengeluaran yang statusnya diubah otomatis menjadi batal hanya karena transaksi sumber batal, tanpa penanda biaya benar-benar dikeluarkan | Mendeteksi pelanggaran Q-12.5 |
| QD-20 | Biaya aktual transaksi batal hilang | `COUNT` transaksi batal dengan bukti biaya dikeluarkan tetapi pengeluaran tidak `berlaku` | Mendeteksi understate biaya (Q-12.5) |

---

# 9. Periode, Perbandingan, dan Drill-down

## 9.1 Periode Laporan

Semua laporan dan KPI mendukung:

1. Harian.
2. Mingguan.
3. Bulanan.
4. Tahunan.
5. Rentang tanggal khusus.

Ketentuan:

- Zona waktu `Asia/Jakarta`.
- Minggu dimulai Senin dan berakhir Minggu.
- Bulan mengikuti bulan kalender.
- Tahun mengikuti tahun kalender.
- Batas periode inklusif pada tanggal awal dan akhir.
- Laporan berbasis tanggal pesanan, tanggal pembayaran, tanggal refund, dan tanggal pengeluaran harus dinyatakan eksplisit pada judul dan metadata.
- Kohort retensi memakai periode pesanan pertama valid dan periode observasi yang dinyatakan eksplisit (Q-30).
- Periode pembayaran pending/kedaluwarsa memakai waktu pesanan dibuat sebagai titik awal batas 1 jam untuk percobaan awal (Q-09). Jendela pembayaran ulang selama 1 jam dimulai sejak percobaan pembayaran baru dibuat (Q-09.5); dana percobaan kedaluwarsa yang benar-benar diterima secara default ditangani melalui refund (Q-07).

## 9.2 Perbandingan Periode

Perbandingan yang didukung (PRD 14.2):

- Hari ini dengan hari sebelumnya.
- Minggu ini dengan minggu sebelumnya.
- Bulan ini dengan bulan sebelumnya.
- Tahun ini dengan tahun sebelumnya.
- Rentang khusus dengan rentang sebelumnya yang setara.

Perbandingan berlaku untuk pesanan, pembayaran, refund, pengeluaran, diskon, layanan, pelanggan, dan logistik.
Perbandingan retensi kohort mengikuti periode kohort dan periode observasi yang sama; kohort yang belum memiliki jendela observasi lengkap tidak boleh dibandingkan sebagai angka final.

## 9.3 Drill-down

Setiap angka agregat yang memiliki transaksi sumber harus dapat dibuka menjadi daftar transaksi dengan filter yang sama.

| Angka | Drill-down |
|---|---|
| Total pesanan | Daftar pesanan |
| Pesanan selesai | Daftar pesanan selesai |
| Pesanan batal | Daftar pesanan batal dan riwayat pembatalan |
| Penerimaan bruto | Daftar pembayaran berhasil |
| Pembayaran pending/kedaluwarsa | Daftar percobaan dengan sisa waktu/status per percobaan |
| Riwayat percobaan pembayaran | Daftar seluruh percobaan pada pesanan, termasuk pembayaran ulang, dengan tautan antarpercobaan (Q-09.5) |
| Pembukaan kembali pembayaran | Jejak audit pembukaan kembali |
| Pengeluaran dari transaksi batal | Daftar pengeluaran berlaku dengan penanda biaya tidak dapat dikembalikan (Q-12.5) |
| Perubahan status pengeluaran | Riwayat status pengeluaran berdampingan dengan riwayat status transaksi sumber |
| Piutang | Daftar pesanan dengan sisa tagihan |
| Refund | Daftar refund |
| Pengeluaran | Daftar pengeluaran otomatis dan manual |
| Diskon | Daftar pesanan dengan diskon dan alokasi per baris |
| Nilai layanan | Daftar baris layanan |
| Pelanggan/kohort | Daftar pelanggan dan pesanan pertama valid |
| Aktivitas logistik | Daftar tugas antar-jemput |
| Data void | Daftar audit data void terpisah |
| Selisih | Komponen pendapatan, refund, dan pengeluaran |

Ketentuan:

1. Ringkasan dan rincian harus berasal dari query dan definisi yang sama.
2. Drill-down wajib menghormati hak akses.
3. Drill-down harus dapat diekspor.
4. Jumlah baris pada ringkasan harus sama dengan jumlah baris pada rincian setelah filter yang sama.

---

# 10. Kebutuhan Dashboard

## 10.1 Dashboard Owner

Dashboard Owner menampilkan:

1. Ringkasan pesanan: masuk, selesai, batal, aktif, distribusi status.
2. Ringkasan keuangan: nilai pesanan, penerimaan bruto, refund, pendapatan aktual, piutang, pengeluaran, selisih.
3. Ringkasan pelanggan: aktif, baru, berulang, retensi kohort.
4. Ringkasan layanan: jumlah pesanan, baris, kuantitas, nilai bruto/neto.
5. Ringkasan logistik: pickup, pengantaran, tugas selesai, wilayah, biaya logistik.
6. Ringkasan diskon dan refund.
7. Ringkasan pembayaran pending, kedaluwarsa, dan percobaan pembayaran ulang.
8. Ringkasan biaya aktual dari transaksi batal (Q-12.5).
9. Tren periode dan perbandingan.
10. Drill-down ke rincian.
11. Tautan ke laporan audit data void terpisah.

Ketentuan:

- Pemilih periode tersedia di dashboard.
- Label "Laba Bersih" tidak digunakan; gunakan "Selisih Pendapatan dan Pengeluaran" (Q-17).
- Angka keuangan memakai `amount_applied` dan refund terpisah.
- Percobaan kedaluwarsa tidak dihitung sebagai pendapatan atau piutang; ditampilkan sebagai informasi terpisah (Q-09, Q-09.5).
- Pembayaran ulang ditampilkan sebagai percobaan baru pada pesanan yang sama; tidak membuat pesanan baru dan tidak menghapus riwayat lama (Q-09.5).
- Pengeluaran dari transaksi batal tetap tampil pada ringkasan pengeluaran bila biaya sudah benar-benar dikeluarkan dan tidak dapat dikembalikan (Q-12.5).
- Data void tidak masuk KPI aktif dan hanya tersedia melalui tampilan audit terpisah (Q-28).
- Tidak ada ranking individu.
- Setiap kartu KPI menampilkan periode dan definisi singkat.

## 10.2 Dashboard Operasional

Menampilkan:

1. Antrean per status: Menunggu, Diproses, Finishing, siap_diambil.
2. Pesanan aktif dan WIP.
3. Pesanan selesai hari ini.
4. Tugas pickup dan pengantaran aktif.
5. Keterlambatan berdasarkan `estimasi_selesai`.
6. Percobaan pending yang mendekati/melewati batas 1 jam, percobaan kedaluwarsa, dan percobaan pembayaran ulang.
7. Aktivitas terbaru sebagai jejak audit.

Ketentuan:

- Antrean menggunakan status pesanan, bukan `proses_laundry` yang statis.
- `siap_diambil` ditampilkan sebagai sub-status Finishing.
- Pembayaran kedaluwarsa ditampilkan terpisah dan tidak boleh terlihat seperti pendapatan.
- Data individu tidak diubah menjadi skor atau ranking.

## 10.3 Dashboard Karyawan dan Kurir

- Karyawan: antrean, pesanan, pembayaran yang dicatat, tugas yang relevan.
- Kurir: tugas sendiri, status, jadwal, dan riwayat tugas.
- Tidak ada akses ke laporan keuangan atau ekspor.

---

# 11. Kebutuhan Laporan

| ID | Laporan | Isi Utama | Filter | Drill-down |
|---|---|---|---|---|
| RPT-01 | Laporan Uang Aktual | Penerimaan bruto, tunai, transfer, QRIS, DP, pelunasan, refund, penerimaan neto | Periode, metode | Pembayaran, refund |
| RPT-02 | Laporan Nilai Pesanan | Nilai bruto, diskon, nilai neto, pembayaran diterima, DP, sisa tagihan, lunas/belum | Periode, status | Pesanan |
| RPT-03 | Laporan Piutang | Total piutang, jumlah pesanan belum lunas, sisa tagihan per pesanan | Periode, status | Pesanan dan pembayaran |
| RPT-04 | Laporan Pengeluaran | Total, per kategori, per tanggal, otomatis/manual, rincian, sumber transaksi, status pengeluaran, biaya aktual dari transaksi batal | Periode, kategori, jenis, status pengeluaran | Pengeluaran dan transaksi sumber |
| RPT-05 | Laporan Diskon | Jumlah pesanan diskon, total diskon, jenis, rincian, sebelum/sesudah, alokasi per baris | Periode, jenis | Pesanan dan baris layanan |
| RPT-06 | Laporan Refund | Jumlah, nominal, metode, tanggal, pesanan terkait | Periode, metode | Refund |
| RPT-07 | Laporan Layanan | Jumlah pesanan, baris, kuantitas, nilai bruto/neto, tren | Periode, layanan, satuan | Baris layanan |
| RPT-08 | Laporan Pelanggan | Aktif, baru, berulang, frekuensi, nilai pelanggan, retensi kohort | Periode, kohort | Pelanggan dan pesanan |
| RPT-09 | Laporan Logistik | Pickup, pengantaran, status, durasi, wilayah, konversi, biaya | Periode, jenis, wilayah | Tugas |
| RPT-10 | Laporan Operasional | Pesanan masuk/selesai/batal, antrean, WIP, ketepatan waktu | Periode, status | Pesanan |
| RPT-11 | Laporan Selisih | Pendapatan aktual, refund, pengeluaran, selisih, komponen | Periode | Komponen |
| RPT-12 | Laporan Audit Data Void | Daftar pesanan/pembayaran/pengeluaran void, nilai asal, alasan, waktu, pelaku | Periode, jenis data | Data void |
| RPT-13 | Laporan Percobaan Pembayaran | Daftar percobaan pending, sisa waktu, kedaluwarsa, pembayaran ulang, dan pembukaan kembali | Periode, status, metode, pesanan | Percobaan, riwayat percobaan, dan audit |
| RPT-14 | Laporan Status Pengeluaran | Daftar pengeluaran berlaku/dibatalkan, penanda biaya benar-benar dikeluarkan dan tidak dapat dikembalikan, serta status transaksi sumber | Periode, status pengeluaran, sumber | Pengeluaran dan transaksi sumber |

Ketentuan umum:

1. Setiap laporan memiliki judul, periode, filter, waktu cetak, dan pembuat.
2. Setiap laporan dapat diekspor PDF dan Excel.
3. Setiap laporan menggunakan definisi KPI pada Bagian 8.
4. Laporan tidak boleh mencampur basis tanggal tanpa penjelasan.
5. Laporan keuangan tidak boleh menggunakan `jumlah_bayar` sebagai pengganti `amount_applied`.

---

# 12. Kebutuhan Ekspor PDF dan Excel

## 12.1 Format PDF

PDF digunakan untuk dokumentasi, arsip, dan laporan formal.

Wajib memuat:

1. Nama laporan.
2. Periode dan filter.
3. Ringkasan KPI.
4. Komponen penyusun utama.
5. Waktu cetak dan pengguna yang mencetak.
6. Catatan definisi bila diperlukan.

## 12.2 Format Excel

Excel digunakan untuk pengolahan dan pemeriksaan mandiri.

Wajib memuat:

1. Lembar ringkasan.
2. Lembar rincian transaksi.
3. Kolom yang konsisten dengan definisi KPI.
4. Periode dan filter pada lembar ringkasan.
5. Data yang sama dengan PDF dan dashboard.

## 12.3 Ketentuan Umum Ekspor

1. PDF dan Excel sama-sama wajib (Q-25).
2. Keduanya tersedia untuk harian, mingguan, bulanan, tahunan, dan rentang khusus.
3. Keduanya menggunakan query dan definisi KPI yang sama.
4. Nama file mencantumkan jenis laporan, periode, dan waktu pembuatan.
5. Ekspor mengikuti hak akses.
6. Ekspor tidak boleh memuat data yang tidak boleh dilihat pengguna.
7. Library PDF yang tersedia saat ini adalah `barryvdh/laravel-dompdf`; library Excel belum tersedia dan menjadi gap implementasi.

---

# 13. Kualitas Data dan Validasi

## 13.1 Aturan Validasi Transaksi

1. Pembayaran berhasil wajib memiliki `amount_applied > 0`.
2. `amount_applied` tidak boleh melebihi sisa tagihan pada saat pembayaran, kecuali mekanisme overpayment yang disetujui.
3. Untuk tunai: `amount_received = amount_applied + change_amount`.
4. Untuk transfer/QRIS: `change_amount = 0`.
5. Total `amount_applied` per pesanan tidak boleh melebihi `total_harga`.
6. Refund tidak boleh melebihi total `amount_applied` pesanan.
7. Pesanan batal tidak boleh memiliki piutang.
8. Pembayaran pada pesanan batal wajib memiliki refund.
9. Pengeluaran otomatis wajib memiliki sumber transaksi dan nominal aktual.
10. Satu sumber transaksi tidak boleh menghasilkan pengeluaran ganda untuk komponen yang sama.
11. Pesanan baru wajib memiliki `customer_id`.
12. Tugas antar-jemput internal wajib memiliki `id_pesanan`.
13. Status pesanan harus mengikuti alur yang sah.
14. Data void tidak boleh masuk KPI aktif.
15. Transfer/QRIS percobaan awal yang melewati 1 jam sejak pesanan dibuat wajib berstatus kedaluwarsa dan tidak boleh diverifikasi normal.
16. Percobaan kedaluwarsa hanya boleh menjadi berhasil melalui pembukaan kembali yang disetujui Owner dengan jejak audit.
17. Pembayaran yang sudah berhasil tidak boleh diubah menjadi kedaluwarsa.
17a. Setiap pembayaran ulang wajib memiliki identitas percobaan unik, tautan ke percobaan sebelumnya, dan batas waktu sendiri (Q-09.5).
17b. Total `amount_applied` seluruh percobaan berhasil pada satu pesanan tidak boleh melebihi `total_harga`, dan satu percobaan tidak boleh dihitung lebih dari sekali (Q-09.5).
18. Total alokasi diskon seluruh baris harus sama persis dengan diskon pesanan; selisih harus 0.
19. Nilai neto baris tidak boleh negatif dan tidak boleh melebihi subtotal baris.
20. Pemetaan pelanggan historis yang ambigu tidak boleh disetujui otomatis.
21. Wilayah pada transaksi harus mengacu ke master wilayah lokal yang valid.
22. Pengeluaran yang transaksi sumbernya batal hanya dibatalkan jika biaya belum benar-benar dikeluarkan; jika biaya sudah dikeluarkan dan tidak dapat dikembalikan, pengeluaran tetap `berlaku` dengan nominal aktual, status terpisah, dan jejak perubahan status (Q-12.5).
23. Status pengeluaran tidak boleh diubah otomatis mengikuti status transaksi sumber tanpa memeriksa kondisi biaya (Q-12.5).

## 13.2 Rekonsiliasi

Rekonsiliasi wajib dilakukan sebelum laporan keuangan dianggap final:

1. Total `amount_applied` per pesanan = total pembayaran berhasil yang dialokasikan.
2. Total piutang = total nilai pesanan neto pesanan aktif (tidak batal/void) − total `amount_applied` pembayaran berhasil pada pesanan aktif. Refund tidak menambah piutang karena refund hanya berlaku pada pesanan batal yang piutangnya 0.
3. Total penerimaan bruto = jumlah rincian pembayaran berhasil.
4. Total refund = jumlah rincian refund.
5. Total pengeluaran = jumlah rincian pengeluaran otomatis + manual berstatus `berlaku`, termasuk biaya aktual dari transaksi batal yang tidak dapat dikembalikan; pengeluaran dibatalkan dikeluarkan dari total tetapi tetap tersedia pada audit.
6. Selisih = pendapatan aktual − pengeluaran.
7. Ringkasan dashboard = ringkasan laporan = jumlah rincian.
8. Total alokasi diskon per pesanan = diskon pesanan; selisih = 0.
9. Total pembayaran pending = jumlah rincian percobaan berstatus menunggu yang belum kedaluwarsa; percobaan kedaluwarsa dan pembayaran ulang ditampilkan terpisah dan tidak saling menggandakan penerimaan.
10. Total data void pada laporan audit = jumlah rincian void; data void tidak muncul pada KPI aktif.
11. Total biaya aktual dari transaksi batal pada RPT-14 = rincian pengeluaran `berlaku` dengan penanda tidak dapat dikembalikan; angka ini merupakan bagian dari total pengeluaran, bukan pengurang.

## 13.3 Penanganan Data Tidak Lengkap

1. Data yang tidak lengkap tidak boleh diisi dengan asumsi.
2. Baris yang tidak dapat divalidasi ditandai dan dilaporkan sebagai data quality issue.
3. KPI yang bergantung pada data tidak lengkap ditandai `Sebagian` atau `Belum siap`.
4. Laporan tidak boleh menampilkan angka final jika rekonsiliasi gagal.

---

# 14. Kebijakan Backfill dan Migrasi Data

Backfill adalah pekerjaan terpisah dan **tidak dijalankan** dalam tugas dokumentasi ini.

## 14.1 Prinsip

1. Periksa data historis terlebih dahulu.
2. Jangan mengisi `amount_applied` secara membabi buta.
3. Jangan mengasumsikan `jumlah_bayar = amount_applied`.
4. Jangan mengubah nominal transaksi tanpa bukti.
5. Setiap perubahan harus memiliki jejak audit.
6. Backfill harus melalui dry-run, rekonsiliasi, persetujuan, dan validasi pasca-backfill.

## 14.2 Prosedur yang Direkomendasikan

1. **Inventarisasi**: hitung jumlah pembayaran, total `jumlah_bayar`, `amount_applied`, `amount_received`, dan `change_amount`; identifikasi anomali.
2. **Pengumpulan bukti**: cocokkan dengan pesanan, struk, mutasi bank, atau catatan pembayaran.
3. **Pemetaan**: tentukan nilai `amount_applied` per pembayaran berdasarkan bukti dan sisa tagihan saat pembayaran.
4. **Dry-run**: hitung hasil backfill tanpa menulis ke database.
5. **Rekonsiliasi**: pastikan total alokasi per pesanan tidak melebihi `total_harga` dan total penerimaan sesuai bukti.
6. **Persetujuan Owner**: Owner menyetujui hasil dry-run dan daftar data yang tidak dapat dipetakan.
7. **Eksekusi**: jalankan dalam transaksi dengan log perubahan.
8. **Validasi pasca-backfill**: ulangi rekonsiliasi dan bandingkan KPI sebelum/sesudah.
9. **Pelaporan**: catat jumlah data berhasil, gagal, dan yang masih memerlukan validasi.

## 14.3 Data yang Tidak Boleh Diasumsikan

1. `amount_applied` historis.
2. `amount_received` historis.
3. `change_amount` historis.
4. `customer_id` historis.
5. Wilayah historis.
6. Sumber pengeluaran otomatis historis.
7. Status kedaluwarsa pembayaran historis.
8. Alokasi diskon historis.
9. Status review pemetaan pelanggan historis.
10. Status kedaluwarsa dan titik awal jendela percobaan pembayaran ulang historis (Q-09.5).
11. Status pengeluaran historis dan penanda biaya benar-benar dikeluarkan pada transaksi batal (Q-12.5).

## 14.4 Pemetaan Pelanggan Historis

Pemetaan `customer_id` historis mengikuti Q-26:

1. Pencocokan kandidat dilakukan otomatis berdasarkan nomor telepon yang dinormalisasi.
2. Hasil pencocokan tidak langsung dianggap valid; Owner/Admin harus dapat meninjau dan memperbaiki.
3. Data ambigu tidak boleh digabungkan otomatis.
4. Setiap keputusan pemetaan menyimpan pelaku, waktu, dan alasan.
5. KPI pelanggan historis baru dihitung setelah pemetaan disetujui.
6. `no_hp` bukan identitas resmi BI; `customer_id` tetap identitas utama.
7. Data lama yang belum dipetakan tetap dapat dianalisis sebagai data historis tanpa `customer_id`, dengan status belum tervalidasi.

## 14.5 Master Wilayah

1. Master wilayah disimpan lokal di database (Q-27).
2. Sumber resmi: Kemendagri/BIG.
3. Pembaruan dilakukan melalui mekanisme terkontrol dan tercatat versinya.
4. Alamat/tugas yang tidak dapat dipetakan ditandai, bukan ditebak.
5. Analisis wilayah hanya final untuk data yang sudah terhubung ke master.

## 14.6 Pengeluaran Otomatis Historis

1. Pengeluaran otomatis historis tidak boleh dibuat tanpa nominal aktual dari sumber.
2. Sumber transaksi dan komponen harus dapat diidentifikasi.
3. Duplikasi harus dicegah dengan kunci sumber + komponen.
4. Transaksi batal mengikuti Q-12.5: pengeluaran dibatalkan hanya jika biaya belum benar-benar dikeluarkan; jika biaya sudah dikeluarkan dan tidak dapat dikembalikan, pengeluaran tetap `berlaku` dengan nominal aktual dan penanda sumber batal. Aturan lama yang membatalkan semua pengeluaran otomatis tidak dipakai.
5. Backfill pengeluaran otomatis memerlukan dry-run dan persetujuan Owner. Detail operasional Q-12.5 sudah ditetapkan Owner: penentu biaya benar-benar dikeluarkan adalah Owner/Admin dengan `finance.manage`, bukti nota/kuitansi/bukti transfer wajib dicatat, dan biaya tidak dapat dikembalikan tetap menjadi pengeluaran `berlaku` dengan penanda khusus serta referensi transaksi batal.

---

# 15. Ketergantungan dan Status Keputusan

## 15.1 Status Keputusan

Tidak ada keputusan bisnis utama atau detail lanjutan yang masih terbuka. Seluruh Q-01 s.d. Q-30, Q-09.5, Q-12.5 versi terbaru, dan detail lanjutannya sudah final. Owner juga menyetujui P-01 s.d. P-18 sebagai dasar revisi PRD. Yang tersisa adalah **ketergantungan teknis dan data**, bukan pertanyaan bisnis:

| ID | Topik | Status | Dampak / catatan teknis untuk ditinjau Owner |
|---|---|---|---|
| P-01 s.d. P-18 | Penyelarasan PRD | **DISETUJUI OWNER sebagai dasar revisi PRD** | PRD resmi belum diubah; hasil revisi wajib ditinjau Owner. Persetujuan bukan implementasi teknis. |
| Q-01–Q-30 | Keputusan bisnis | **Final** | Menjadi acuan dokumentasi dan implementasi, kecuali Q-12.5 yang digantikan oleh versi terbaru. |
| Q-09 | Kedaluwarsa pembayaran 1 jam; pembukaan kembali hanya Owner | **Final** | Implementasi memerlukan `expires_at`, status kedaluwarsa, dan alur pembukaan kembali. |
| Q-09.5 | Pembayaran ulang pada pesanan yang sama; jendela baru 1 jam; riwayat percobaan; anti-double counting | **Final** | Implementasi memerlukan identitas percobaan, tautan antarpercobaan, `expires_at` per percobaan, idempotency, dan tampilan riwayat. |
| Q-09.5-01 | Titik awal jendela 1 jam pada pembayaran ulang | **Final** | Jendela dimulai sejak percobaan pembayaran baru dibuat. Perlu waktu pembuatan percobaan yang dapat dibuktikan. |
| Q-09.5-02 | Dana percobaan kedaluwarsa yang benar-benar diterima | **Final** | Default melalui refund; bukan penerimaan percobaan ulang. Perlu relasi refund ke percobaan sumber dan pencegahan double counting. |
| Q-12 | Pengeluaran otomatis/manual, nominal aktual, anti-duplikasi, dicatat saat tugas selesai | **Final** | Implementasi memerlukan biaya aktual pada transaksi sumber, relasi sumber, dan mesin pengeluaran. |
| Q-12.5 | Status pengeluaran terpisah; biaya belum dikeluarkan dapat dibatalkan; biaya sudah dikeluarkan dan tidak dapat dikembalikan tetap tercatat dan masuk laporan | **Final — menggantikan aturan lama** | Implementasi memerlukan status pengeluaran independen, penanda biaya, dan jejak perubahan status; aturan lama tidak dipakai (7.6.1). |
| Q-12.5-01 | Penentu biaya benar-benar dikeluarkan | **Final** | Owner/Admin dengan `finance.manage`; Karyawan/Kurir hanya melaporkan. Izin perlu diverifikasi dan ditegakkan server-side. |
| Q-12.5-02 | Bukti biaya yang diperlukan | **Final** | Nota, kuitansi, atau bukti transfer wajib dicatat sebelum status ditetapkan; mekanisme lampiran menjadi keputusan teknis. |
| Q-12.5-03 | Representasi biaya tidak dapat dikembalikan | **Final** | Pengeluaran tetap `berlaku` dengan nominal aktual, penanda khusus, referensi transaksi sumber, dan riwayat; bukan pengeluaran pembalik otomatis. |
| Q-26 | Pemetaan pelanggan historis otomatis dengan review Owner/Admin | **Final** | Implementasi memerlukan antarmuka review dan status validasi. |
| Q-27 | Master wilayah lokal dari Kemendagri/BIG | **Final** | Implementasi memerlukan tabel master dan mekanisme pembaruan terkontrol. |
| Q-28 | Data void disimpan, ditampilkan terpisah, tidak masuk KPI | **Final** | Implementasi memerlukan filter global dan laporan audit void. |
| Q-29 | Alokasi diskon presisi penuh dan sisa terdistribusi | **Final** | Implementasi memerlukan algoritma deterministik dan uji rekonsiliasi. |
| Q-30 | Retensi kohort berdasarkan `customer_id` dan pesanan pertama valid | **Final** | Implementasi memerlukan `customer_id` dan pemetaan historis tervalidasi. |

## 15.2 Ketergantungan Implementasi

1. Master pelanggan dan `customer_id`.
2. Perbaikan integritas pembayaran, verifikasi transfer/QRIS, kedaluwarsa 1 jam, dan riwayat percobaan pembayaran ulang dengan pencegahan double counting (Q-09.5).
3. Tabel dan alur refund, termasuk perlakuan dana percobaan kedaluwarsa sesuai keputusan Owner (default refund; pembukaan kembali hanya dengan persetujuan Owner).
4. Master kategori, biaya aktual transaksi sumber, mesin pengeluaran otomatis/manual, dan status pengeluaran yang independen dari transaksi sumber (Q-12.5).
5. Migration status dan penegakan alur status.
6. Soft delete/void dan audit trail.
7. Tabel/kolom wilayah dan master wilayah lokal.
8. Antarmuka review pemetaan pelanggan historis.
9. Algoritma alokasi diskon Q-29.
10. Endpoint laporan, dashboard, kohort, dan ekspor.
11. Backfill yang tervalidasi.

---

# 16. Matriks Ketertelusuran Keputusan Owner

| Keputusan | Bagian Spesifikasi |
|---|---|
| Q-01 Dokumen BI resmi | 1.2, 17 |
| Q-02 `customer_id` | 6.2, 7.2, 8.4, 14.4 |
| Q-03 Multi-layanan per pesanan | 7.8, 8.5 |
| Q-04 Alur status | 7.1, 8.2, 10.2 |
| Q-05 `siap_diambil` sub-status | 7.1, 8.2, 10.2 |
| Q-06 Batal hanya Menunggu | 7.1, 7.5, 8.2 |
| Q-07 Refund 100% + Owner | 7.5, 8.3, 11 |
| Q-08 Verifikasi Owner/Admin | 5.1, 7.3 |
| Q-09 Kedaluwarsa 1 jam + pembukaan kembali Owner | 3, 4, 7.3, 8.3, 8.8, 11, 13, 15.1 |
| Q-09.5 Pembayaran ulang, jendela baru, riwayat percobaan, anti-double counting | 3, 4, 5.1, 5.2, 6.2, 6.3, 7.3, 7.3.1, 7.4, 7.10, 8.3 (F-08, F-18–F-20), 8.8 (QD-17, QD-18), 9.1, 9.3, 10, 11, 13, 15.1, 17 |
| Q-10 `amount_applied` | 3, 7.3, 7.4, 8.3, 13 |
| Q-11 Kembalian terpisah | 7.3, 13.1 |
| Q-12 Pengeluaran otomatis/manual | 7.6, 7.6.1, 8.3, 8.6, 11, 13, 15.1 |
| Q-12.5 Status pengeluaran independen dan biaya aktual transaksi batal | 3, 4, 6.2, 6.3, 7.6, 7.6.1, 7.6.2, 7.9, 7.10, 8.3 (F-13, F-21), 8.8 (QD-19, QD-20), 9.3, 10, 11, 13, 14.6, 15.1, 17 |
| Q-13 Master kategori | 5.1, 6.2, 7.6 |
| Q-14 Alokasi diskon proporsional | 7.7, 8.5 |
| Q-15 Jenis diskon | 6.3, 7.7, 8.7 |
| Q-16 Pembayaran pesanan batal | 7.3, 7.4, 7.5, 8.3 |
| Q-17 Periode + istilah | 9.1, 10.1 |
| Q-18 Wilayah kecamatan/kota | 7.9, 8.6 |
| Q-19 Tautan pickup landing | 7.9, 8.6 |
| Q-20 Soft delete user | 6.2, 7.9 |
| Q-21 Soft delete/void | 3, 6.2, 7.10, 13 |
| Q-22 Ketepatan waktu | 4, 8.2 |
| Q-23 Konfirmasi selesai | 7.1 |
| Q-24 Aktivitas individu | 5.1, 7.9, 10.2 |
| Q-25 PDF dan Excel | 12 |
| Q-26 Pemetaan pelanggan historis | 5.1, 5.2, 6.3, 7.2, 8.4, 13.1, 14.4 |
| Q-27 Master wilayah lokal | 5.2, 6.2, 6.3, 7.9, 8.6, 13.1, 14.5 |
| Q-28 Pelaporan data void | 4, 7.10, 8.1, 10.1, 11, 13, 15.1 |
| Q-29 Presisi alokasi diskon | 3, 7.7, 8.5, 8.7, 13.1, 13.2 |
| Q-30 Retensi kohort | 4, 8.4, 9.1, 9.2, 11, 14.4, 15.1 |

---

# 17. Kriteria Penerimaan BI

BI dinyatakan memenuhi spesifikasi ini apabila:

1. Semua KPI pada Bagian 8 memiliki definisi, sumber, grain, dan periode yang jelas.
2. Semua laporan keuangan menggunakan `amount_applied`, bukan `jumlah_bayar`.
3. `amount_received`, `amount_applied`, dan `change_amount` terisi konsisten pada semua jalur pembayaran.
4. Piutang dihitung per pesanan, tidak negatif, dan mengecualikan pesanan batal.
5. Refund tercatat terpisah, disetujui Owner, dan tidak dihitung sebagai pendapatan.
6. Pengeluaran memiliki kategori master dan relasi sumber jika otomatis; nominalnya aktual dan duplikasi ditolak.
7. Diskon memiliki jenis, nilai asli, dan alokasi proporsional presisi penuh dengan total alokasi sama persis dengan diskon pesanan.
8. Pelanggan diidentifikasi dengan `customer_id`; pemetaan historis ditinjau Owner/Admin dan data ambigu tidak digabung otomatis.
9. Wilayah logistik tersedia sampai kecamatan dan kota/kabupaten melalui master wilayah lokal yang bersumber resmi dan diperbarui secara terkontrol.
10. Status pesanan mengikuti alur Menunggu → Diproses → Finishing → Selesai, dengan `siap_diambil` sebagai sub-status.
11. Pembatalan hanya dapat dilakukan saat Menunggu.
12. Ketepatan waktu dihitung dari `estimasi_selesai` dan `tanggal_selesai`.
13. Semua laporan mendukung harian, mingguan, bulanan, tahunan, dan rentang khusus.
14. Perbandingan antarperiode tersedia.
15. Setiap angka dapat di-drill-down ke transaksi sumber.
16. Ringkasan dashboard, laporan, dan rincian konsisten.
17. Ekspor PDF dan Excel tersedia untuk semua laporan dan periode.
18. Tidak ada ranking atau skor kinerja individu.
19. Istilah "Selisih Pendapatan dan Pengeluaran" digunakan, bukan "Laba Bersih".
20. Data void/soft delete tidak dihitung sebagai transaksi aktif maupun pendapatan, tetapi tersedia pada laporan audit terpisah.
21. Backfill `amount_applied` dan `customer_id` dilakukan melalui prosedur tervalidasi, bukan asumsi.
22. Hak akses BI ditegakkan di server.
23. Transfer/QRIS yang melewati 1 jam sejak pesanan dibuat berstatus kedaluwarsa, tidak diverifikasi normal, dan hanya dapat dibuka kembali oleh Owner dengan audit.
24. Pengeluaran otomatis tercatat saat kurir menyelesaikan penjemputan/pengantaran, memiliki sumber dan nominal aktual, serta memiliki status pengeluaran yang terpisah dari status transaksi sumber.
24a. Pembayaran ulang tercatat sebagai percobaan baru pada pesanan yang sama dengan jendela 1 jam, identitas dan riwayat yang dapat ditelusuri, serta tanpa penghitungan ganda (Q-09.5).
24b. Pengeluaran dibatalkan hanya jika biaya belum benar-benar dikeluarkan; biaya yang sudah dikeluarkan dan tidak dapat dikembalikan tetap `berlaku`, memuat nominal aktual, dan masuk laporan pengeluaran (Q-12.5).
25. Retensi pelanggan menggunakan Cohort Analysis berdasarkan `customer_id` dan pesanan pertama valid.
26. Q-12.5 versi terbaru menjadi satu-satunya aturan pembatalan pengeluaran; aturan lama tidak lagi digunakan dalam dokumentasi, pengujian, atau laporan.
27. Riwayat percobaan pembayaran dan riwayat status pengeluaran dapat ditelusuri dari ringkasan KPI hingga transaksi sumber.
28. Detail lanjutan Q-09.5 dan Q-12.5 sudah final dan mengikat; representasi field/relasi yang belum tersedia dicatat sebagai catatan teknis untuk ditinjau Owner, bukan keputusan bisnis baru.

---

# 18. Penutup

Spesifikasi ini menjadi acuan resmi kebutuhan BI Pemuda Laundry versi 2.0.0 (revisi dokumentasi 2.0.0-r4). Dokumen ini disusun berdasarkan PRD v2.0.0 dan keputusan Owner Q-01 s.d. Q-30, Q-09.5, Q-12.5 versi terbaru, serta detail lanjutannya. Owner juga menyetujui P-01 s.d. P-18 sebagai dasar revisi PRD; PRD resmi belum diubah dan hasil revisi wajib ditinjau Owner.

Seluruh keputusan bisnis utama dan detail lanjutannya sudah final. Implementasi tetap bergantung pada fondasi data dan teknis yang belum tersedia; keterbatasan tersebut dicatat di `BI_DATA_READINESS_AUDIT.md` dan `BI_IMPLEMENTATION_READINESS.md`. Catatan teknis atas field/relasi yang belum tersedia tidak menambah keputusan bisnis. Aturan lama Q-12.5 tentang pembatalan semua pengeluaran otomatis dinyatakan digantikan.

**Prinsip utama: nilai pesanan bukan uang diterima, pembayaran bukan laba, refund bukan pendapatan, dan setiap angka BI harus dapat ditelusuri ke transaksi sumbernya.**
