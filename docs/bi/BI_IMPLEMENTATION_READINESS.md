# Kesiapan Implementasi BI — Pemuda Laundry

| Informasi | Detail |
|---|---|
| Judul | BI Implementation Readiness |
| Produk | Pemuda Laundry |
| Versi | 1.3.0 |
| Tanggal | 29 November 2026 |
| Status | Analisis kesiapan Tahap 0 selesai. Q-01 s.d. Q-30, Q-09.5, Q-12.5, Q-31 s.d. Q-36 final; P-01 s.d. P-18 disetujui sebagai dasar revisi PRD. Implementasi teknis V2 tersedia pada lingkungan uji terisolasi; Tahap 8 belum dilakukan. |
| Acuan bisnis | PRD v2.0.0 (`docs/prd/prd-2.0.md`) |
| Acuan BI | BI Requirements Specification v2.0.0 (`docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`) |
| Log keputusan | `docs/bi/BI_AUDIT_DECISION_LOG.md` |
| Audit data | `docs/bi/BI_DATA_READINESS_AUDIT.md` |
| Branch | `develop` |
| Commit | `6802acee463344999ea7e1b8f91272016f9f85b8` |
| Sifat pekerjaan | Dokumentasi, analisis, dan catatan status implementasi V2. PRD resmi tidak diubah; tidak ada backfill historis atau deployment produksi. |

> **Catatan pembaruan:** dokumen ini tetap menjadi analisis kesiapan Tahap 0, sehingga tabel di Bagian 2.2 menggambarkan kondisi **sebelum** implementasi teknis. Status akhir implementasi V2, hasil test, dan pekerjaan yang belum selesai tercatat di `docs/bi/BI_V2_FINAL_REPORT.md`; kontrak teknis ada di `docs/bi/BI_V2_INTERNAL_CONTRACT.md` dan daftar endpoint di `docs/api-docs/v2/README.md`. PRD resmi tidak diubah.

---

# 1. Tujuan

Dokumen ini menjawab pertanyaan: **apa yang masih menghalangi implementasi BI, apa urutan pekerjaan yang disarankan, dan bagaimana memastikan implementasi tidak menghasilkan angka yang salah?**

Dokumen ini tidak menggantikan PRD, BI Requirements Specification, atau log keputusan. Dokumen ini adalah peta jalan kesiapan.

---

# 2. Ringkasan Kesiapan

## 2.1 Status Dokumentasi

| Dokumen | Status | Catatan |
|---|---|---|
| `docs/prd/prd-2.0.md` | **Perlu penyelarasan** | Masih memuat aturan lama pada 4.4, 6.1, dan 10; belum diubah pada tugas ini |
| `docs/bi/BI_AUDIT_DECISION_LOG.md` | **Selesai** | Revisi 1.3.0: Q-01 s.d. Q-30, Q-09.5, Q-12.5 versi terbaru dan detail lanjutannya final; P-01 s.d. P-18 disetujui; aturan lama superseded |
| `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md` | **Selesai** | Revisi 2.0.0-r4: detail Q-09.5/Q-12.5 dan persetujuan P-01 s.d. P-18 tersinkron |
| `docs/bi/BI_DATA_READINESS_AUDIT.md` | **Diperbarui** | Revisi 4: keputusan final dan baseline Tahap 0 dipisahkan dari blocker teknis; tidak ada blocker diubah menjadi READY |
| `docs/bi/BI_IMPLEMENTATION_READINESS.md` | **Selesai** | Dokumen ini; urutan lengkap 0–8 ada di roadmap |
| `docs/bi/PRD_ALIGNMENT_PROPOSAL_v2.0.0.md` | **Disetujui sebagai dasar** | Revisi 1.1.0: P-01 s.d. P-18 disetujui Owner untuk dasar revisi PRD; PRD resmi tidak diubah; implementasi teknis belum disetujui |
| `docs/bi/BI_IMPLEMENTATION_ROADMAP.md` | **Diperbarui** | Revisi 1.1.0: Tahap 0 selesai; Tahap 1–8 memiliki kriteria persetujuan sebelum masuk tahap berikutnya |

## 2.2 Status Implementasi

**Kesiapan implementasi: PARTIAL — seluruh keputusan bisnis final, tetapi fondasi data belum siap untuk BI keuangan, pelanggan, pengeluaran otomatis, dan kohort.**

| Domain | Status | Alasan utama |
|---|---|---|
| Dokumen dan keputusan | **READY** | 31 keputusan final + revisi Q-12.5 + detail lanjutan; P-01 s.d. P-18 disetujui sebagai dasar revisi PRD; tidak ada keputusan bisnis terbuka |
| Data pesanan | **PARTIAL** | Struktur ada; `customer_id`, diskon, void belum |
| Data layanan | **PARTIAL** | Snapshot per baris ada; alokasi diskon belum |
| Pembayaran | **NOT READY** | `amount_applied` tidak lengkap; verifikasi, expiry, identitas/riwayat percobaan, dan anti-double counting belum ada |
| Refund | **NOT READY** | Belum ada tabel/alur |
| Pelanggan | **NOT READY** | Belum ada master/`customer_id`; review historis belum ada |
| Pengeluaran | **NOT READY** | Belum otomatis; kategori belum master; biaya aktual, sumber, dan status independen belum ada |
| Operasional | **PARTIAL** | Riwayat ada; alur status dan `proses_laundry` belum selaras |
| Logistik | **PARTIAL** | Aktivitas ada; wilayah, biaya, tautan pickup belum |
| Dashboard/KPI | **PARTIAL** | Definisi dan periode belum konsisten; beberapa KPI belum siap |
| Laporan | **NOT READY** | Belum ada endpoint laporan periodik |
| Ekspor PDF/Excel | **NOT READY** | PDF library ada; implementasi dan Excel library belum |
| Audit/retensi | **NOT READY** | Belum ada soft delete/void dan laporan audit void |
| Backfill | **NOT READY** | Prosedur ada; eksekusi belum |
| Lingkungan uji | **NOT READY** | DB kosong; migration status belum jalan; SQLite test tidak tersedia |

---

# 3. Blocker

## 3.1 Blocker Kritis

| ID | Blocker | Bukti | Dampak | Tindakan yang Diperlukan |
|---|---|---|---|---|
| B-01 | `amount_applied` tidak diisi saat pembayaran dibuat bersama pesanan | `OrderController::store` hanya mengisi `jumlah_bayar`; field integritas default 0 | Pendapatan hilang jika BI memakai `amount_applied` | Perbaiki semua jalur pembayaran; backfill tervalidasi |
| B-02 | Tidak ada master pelanggan/`customer_id` | `pesanan` hanya menyimpan `nama_pelanggan`, `no_hp` | KPI pelanggan baru/berulang/retensi tidak valid | Buat master pelanggan dan pemetaan historis (Q-26) |
| B-03 | Tidak ada refund | Tidak ada tabel/model/endpoint | Refund tidak dapat dilaporkan; Q-07/Q-16 tidak terpenuhi | Buat entitas refund dan alur persetujuan Owner |
| B-04 | Tidak ada pengeluaran otomatis dan biaya aktual transaksi sumber | `PengeluaranController` hanya CRUD manual; `antar_jemput` tidak memiliki kolom biaya | Selisih Pendapatan dan Pengeluaran overstated | Tambahkan biaya aktual pada transaksi sumber, lalu bangun mesin pengeluaran otomatis/manual (Q-12) |
| B-05 | KPI memakai field dan periode berbeda | `DashboardController` memakai `jumlah_bayar` dan `amount_applied`; revenue all-time vs expense bulanan | Angka dashboard tidak konsisten | Gunakan satu definisi dari spesifikasi BI |
| B-06 | `proses_laundry` tidak pernah diperbarui | Hanya dibuat `menunggu`; tidak ada endpoint update | KPI antrean/finishing salah | Gunakan status pesanan untuk KPI; perbaiki alur proses |
| B-07 | Belum ada soft delete/void dan pelaporan void | Hard delete/cascade | Histori BI dapat hilang; data void tidak dapat diaudit | Terapkan soft delete/void, audit trail, dan laporan audit void (Q-21, Q-28) |
| B-08 | Belum ada laporan periodik dan ekspor | `Reports/Index.vue` hanya widget; tidak ada endpoint laporan | PRD 14 belum terpenuhi | Bangun laporan, drill-down, PDF, Excel |

## 3.2 Blocker Tinggi

| ID | Blocker | Bukti | Dampak |
|---|---|---|---|
| B-09 | Verifikasi transfer/QRIS belum ada | Tidak ada endpoint verifikasi di `develop` | Pembayaran pending tidak pernah menjadi berhasil |
| B-10 | Karyawan dapat mencatat transfer/QRIS sebagai berhasil | `StoreOrderRequest` menerima `status_pembayaran` | Kewenangan Q-08 belum ditegakkan |
| B-11 | Pembatalan tidak dibatasi Menunggu | `OrderController::updateStatus` menerima status apa pun | Angka batal tidak sesuai Q-06 |
| B-12 | Status `finishing` belum ada di enum DB lokal | Migration `2026_11_28_000001` belum dijalankan | Penyimpanan status gagal |
| B-13 | Alur status belum selaras dengan Q-04 | Enum/UI masih memakai status lama | KPI dan validasi tidak konsisten |
| B-14 | Diskon tidak menyimpan jenis dan nilai asli | Hanya `pesanan.diskon` | Laporan diskon tidak dapat membedakan persen/nominal |
| B-15 | Alokasi diskon belum ada | Diskon hanya level pesanan | Nilai neto per layanan tidak akurat |
| B-16 | Wilayah logistik belum terstruktur | Alamat teks bebas | Analisis wilayah tidak mungkin |
| B-17 | Pickup landing tidak ditautkan ke pesanan | `antar_jemput.id_pesanan` null dan tidak diisi | Konversi pickup tidak dapat diukur |
| B-18 | Histori kurir hilang saat user dihapus | `id_kurir` `nullOnDelete` | Jejak audit logistik hilang |
| B-19 | Belum ada `expires_at`, status kedaluwarsa, identitas/riwayat percobaan, dan alur pembukaan kembali | Tidak ada kolom/alur/`id_percobaan`/idempotency | Implementasi Q-09 dan Q-09.5 belum dapat dimulai; riwayat pembayaran tidak dapat ditelusuri |
| B-20 | Belum ada master kategori pengeluaran | `kategori` teks bebas | Laporan kategori tidak stabil |
| B-29 | Tidak ada kolom biaya aktual pada transaksi sumber | `antar_jemput` tidak memiliki biaya/tarif | Pengeluaran otomatis tidak dapat dihitung tanpa nominal |
| B-30 | Tidak ada pemicu pengeluaran otomatis, kunci anti-duplikasi, dan status pengeluaran independen | Tidak ada pemanggilan dari penyelesaian tugas; `Pengeluaran` tidak punya status/source | Biaya logistik tidak tercatat; Q-12.5 belum dapat diterapkan; risiko duplikasi dan understate biaya |
| B-31 | Tidak ada alur review pemetaan pelanggan historis | Tidak ada master pelanggan/antarmuka review | Data ambigu berisiko digabung atau tidak valid |
| B-32 | Tidak ada filter/laporan data void | Belum ada soft delete/void | Data void tidak dapat dipisahkan dari KPI aktif |
| B-33 | Tidak ada algoritma sisa pembulatan diskon | Diskon hanya level pesanan | Total alokasi bisa berbeda Rp1 dari diskon pesanan |
| B-34 | Tidak ada query retensi kohort | Retensi memakai `no_hp` | KPI retensi tidak dapat dipertanggungjawabkan |

## 3.3 Blocker Sedang

| ID | Blocker | Dampak |
|---|---|---|
| B-21 | `topServices` memakai gross dan `COUNT(*)` | "Layanan terlaris" ambigu |
| B-22 | `unpaid` agregat tidak sama dengan `unpaidTracking` | Piutang tidak konsisten |
| B-23 | Database lokal kosong dan seeder belum jalan | Tidak ada data untuk validasi |
| B-24 | Test backend memakai SQLite yang tidak tersedia | Otomatisasi pengujian terhambat |
| B-25 | `tanggal_pembayaran` selalu `now()` | Pembayaran backdate tidak dapat dicatat |
| B-26 | `pengeluaran.jumlah` boleh 0 | Data pengeluaran dapat kotor |
| B-27 | Belum ada timestamp konfirmasi selesai dan pelaku | Audit Q-23 belum lengkap |
| B-28 | Belum ada index khusus untuk laporan | Performa laporan berisiko saat data tumbuh |
| B-35 | Field/relasi Q-12.5 belum tersedia (catatan teknis) | Status pengeluaran independen, bukti, penanda tidak dapat dikembalikan, `source_type`/`source_id`, dan kunci anti-duplikasi belum ada; detail bisnisnya sudah final |
| B-36 | Field/relasi Q-09.5 belum tersedia (catatan teknis) | Identitas percobaan, `expires_at` per percobaan, status kedaluwarsa, dan relasi refund belum ada; detail bisnisnya sudah final |

---

# 4. Ketergantungan

## 4.1 Status Keputusan

| Keputusan | Menghambat | Status |
|---|---|---|
| Q-09 | Kedaluwarsa pembayaran, KPI pending, pembukaan kembali | **Final** — implementasi belum ada |
| Q-09.5 | Pembayaran ulang, jendela baru 1 jam, riwayat percobaan, anti-double counting | **Final** — detail lanjutan ditetapkan Owner; field/relasi percobaan belum diimplementasikan |
| Q-12 | Pengeluaran otomatis/manual, biaya logistik, selisih final | **Final** — implementasi belum ada |
| Q-26 | Pemetaan `customer_id` historis, KPI pelanggan historis | **Final** — implementasi belum ada |
| Q-27 | Master wilayah, analisis wilayah | **Final** — implementasi belum ada |
| Q-28 | Filter data void dan laporan audit | **Final** — implementasi belum ada |
| Q-29 | Alokasi diskon per baris, nilai neto layanan | **Final** — implementasi belum ada |
| Q-30 | KPI retensi kohort | **Final** — implementasi belum ada |
| Q-12.5 | Status pengeluaran independen; biaya belum dikeluarkan dapat dibatalkan; biaya sudah dikeluarkan dan tidak dapat dikembalikan tetap tercatat | **Final — revisi, aturan lama superseded** — detail operasional ditetapkan Owner; field/relasi belum diimplementasikan |

Tidak ada keputusan bisnis utama atau detail lanjutan yang masih terbuka. Owner telah menetapkan detail Q-09.5 dan Q-12.5 serta menyetujui P-01 s.d. P-18 sebagai dasar revisi PRD. Blocker implementasi bersifat teknis dan data; catatan teknis atas field/relasi tidak mengubah keputusan bisnis.

## 4.2 Ketergantungan Teknis

1. Master pelanggan harus ada sebelum KPI pelanggan.
2. Integritas pembayaran dan identitas percobaan pembayaran harus benar sebelum laporan keuangan; satu percobaan hanya dihitung sekali (Q-09.5).
3. Refund, termasuk perlakuan dana percobaan kedaluwarsa sesuai keputusan final Owner, harus ada sebelum laporan uang aktual final.
4. Master kategori, biaya aktual transaksi sumber, relasi sumber, dan status pengeluaran independen harus ada sebelum laporan pengeluaran final (Q-12.5). Otorisasi `finance.manage` dan bukti biaya mengikuti detail final Owner.
5. Status dan soft delete harus selaras sebelum KPI operasional dan audit.
6. Master wilayah harus ada sebelum analisis wilayah.
7. Alur review pemetaan historis harus ada sebelum KPI pelanggan historis final.
8. Laporan harus ada sebelum ekspor.
9. Backfill harus selesai dan tervalidasi sebelum angka historis dianggap final.

## 4.3 Ketergantungan Data

1. Data historis pembayaran, termasuk percobaan kedaluwarsa dan pembayaran ulang, harus diperiksa sebelum backfill; jangan membuat identitas percobaan yang tidak ada buktinya.
2. Data pelanggan lama harus dipetakan dan ditinjau sebelum dianggap valid.
3. Data wilayah harus tersedia sebelum analisis wilayah.
4. Data biaya aktual dan bukti apakah biaya benar-benar dikeluarkan harus tersedia sebelum pengeluaran otomatis dan penerapan Q-12.5.
5. Data uji harus mencakup pembayaran ulang dan status pengeluaran independen sebelum UAT.
6. Data void harus dapat dipisahkan dari data aktif sebelum KPI final.
7. Data kohort memerlukan pesanan pertama valid dan `customer_id` yang tervalidasi.

---

# 5. Rencana Tahapan Implementasi

Urutan berikut mengikuti dependensi teknis, bukan daftar fitur. Detail lengkap setiap tahap — tujuan, ruang lingkup, dependensi, file/modul yang kemungkinan terdampak, *Definition of Done*, skenario pengujian, risiko, dan kompleksitas — tercantum di `docs/bi/BI_IMPLEMENTATION_ROADMAP.md`.

| Tahap | Fokus utama | Prasyarat | Keluaran yang mengunci tahap berikutnya |
|---|---|---|---|
| 0 — Persiapan dan baseline | **SELESAI** — audit repo/DB, verifikasi dokumen, identifikasi perubahan pre-existing, strategi uji aman, risiko historis | Tidak ada; menunggu persetujuan Owner untuk Tahap 1 | Baseline terverifikasi, P-01 s.d. P-18 dan detail lanjutan Q-09.5/Q-12.5 tercatat; konfigurasi uji aman menjadi prasyarat Tahap 1 |
| 1 — Integritas transaksi dan pembayaran | `amount_applied`, pemisahan `amount_received`/`amount_applied`/`change_amount`, verifikasi transfer/QRIS, kedaluwarsa 1 jam, pembayaran ulang, riwayat percobaan, anti-double counting, rekonsiliasi piutang | Tahap 0 selesai + persetujuan Owner; jendela ulang dan refund dana kedaluwarsa sudah final | Pembayaran dan piutang dapat direkonsiliasi per percobaan |
| 2 — Pelanggan dan data master | Master pelanggan, `customer_id` pada pesanan, pemetaan historis + review, master kategori pengeluaran, master wilayah lokal | Tahap 0; tidak boleh memakai `no_hp` sebagai identitas utama | Identitas pelanggan dan master pendukung tervalidasi |
| 3 — Status pesanan, refund, dan audit trail | Penyelarasan status Q-04, sub-status `siap_diambil`, validasi batal Menunggu, refund, soft delete/void, audit trail, histori kurir | Tahap 1 untuk refund; Tahap 2 untuk atribut pelanggan/wilayah | Status, refund, dan jejak audit konsisten untuk BI |
| 4 — Pengeluaran dan diskon | Pengeluaran otomatis dari nominal aktual, form manual, referensi sumber, anti-duplikasi, status pengeluaran independen, biaya transaksi batal, alokasi diskon proporsional + sisa pembulatan | Tahap 2 (kategori/master), Tahap 3 (status sumber dan audit); detail Q-12.5 sudah final | Total pengeluaran dan diskon dapat direkonsiliasi ke sumber |
| 5 — Integritas operasional dan logistik | `proses_laundry`, histori status, kecamatan/kota-kabupaten, tautan pickup, konfirmasi selesai, KPI operasional/logistik | Tahap 2, 3, dan 4 | Data operasional dan logistik siap dipakai KPI |
| 6 — Data mart dan KPI BI | Sumber data tunggal, query KPI, rekonsiliasi keuangan, layanan, pelanggan, kohort, logistik, tren | Tahap 1 s.d. 5 valid; tidak boleh menutup data buruk dengan dashboard | Lapisan KPI tunggal dengan drill-down yang konsisten |
| 7 — Dashboard, laporan, dan ekspor | Dashboard Owner, filter periode, drill-down, laporan harian/mingguan/bulanan/tahunan, PDF, Excel, laporan audit void | Tahap 6 | Angka dashboard = laporan = ekspor |
| 8 — Validasi dan deployment | Uji integrasi, akurasi KPI, rekonsiliasi sumber, validasi historis, performa, UAT Owner, persiapan deployment | Tahap 0 s.d. 7; backfill tervalidasi dan disetujui Owner | Owner menerima hasil; tidak ada blocker kritis |

Tahap 0 selesai dan tidak boleh dilewati. BI tidak boleh dibangun di atas data yang belum tervalidasi, dan dashboard tidak boleh dijadikan pengganti perbaikan integritas sumber data. Detail Q-09.5 dan Q-12.5 sudah final dan mengikat; yang belum tersedia adalah field/relasi teknisnya. Setiap tahap berikutnya tetap memerlukan persetujuan Owner sebelum dimulai.

---

# 6. Prosedur Backfill yang Direkomendasikan

Backfill adalah tugas terpisah. **Tidak dijalankan dalam tugas dokumentasi ini.**

## 6.1 Prinsip

1. Periksa sebelum mengisi.
2. Jangan mengasumsikan `jumlah_bayar = amount_applied`.
3. Jangan mengubah nominal tanpa bukti.
4. Jangan menggabungkan pelanggan tanpa bukti.
5. Setiap perubahan harus dapat di-rollback dan diaudit.
6. Owner harus menyetujui hasil dry-run.

## 6.2 Backfill `amount_applied`

### Langkah 1 — Inventarisasi

- Hitung jumlah pembayaran per status.
- Hitung total `jumlah_bayar`, `amount_applied`, `amount_received`, `change_amount`.
- Identifikasi pembayaran berhasil dengan `amount_applied = 0`.
- Identifikasi pesanan dengan total pembayaran melebihi `total_harga`.
- Identifikasi pembayaran pada pesanan batal.
- Identifikasi percobaan kedaluwarsa, pembayaran ulang, dan percobaan berhasil lebih dari satu pada pesanan yang sama.

### Langkah 2 — Pengumpulan Bukti

- Struk atau bukti pembayaran.
- Mutasi bank/QRIS.
- Catatan pesanan.
- Riwayat pembayaran dan percobaan pembayaran.
- Konfirmasi Owner untuk data yang ambigu, termasuk dana percobaan kedaluwarsa yang benar-benar diterima.

### Langkah 3 — Pemetaan

Untuk setiap pembayaran, urutkan berdasarkan waktu:

1. Hitung sisa tagihan saat pembayaran.
2. Untuk tunai:
   - `amount_applied = min(amount_received, sisa tagihan)`;
   - `change_amount = amount_received - amount_applied`.
3. Untuk transfer/QRIS:
   - `amount_applied = amount_received` jika tidak melebihi sisa tagihan;
   - jika melebihi, tandai sebagai anomali dan jangan diisi otomatis.
4. Jika bukti tidak cukup, biarkan `amount_applied = 0` dan tandai `needs_review`.
5. Untuk pembayaran ulang, alokasikan hanya percobaan berhasil dan tidak melebihi sisa tagihan setelah percobaan sebelumnya yang diakui; percobaan kedaluwarsa tidak dialokasikan. Jangan merekonstruksi identitas percobaan tanpa bukti.

### Langkah 4 — Dry-run

- Hitung hasil tanpa menulis.
- Bandingkan total sebelum/sesudah.
- Hasilkan daftar data yang berhasil, ambigu, dan gagal.

### Langkah 5 — Rekonsiliasi

- Total `amount_applied` per pesanan ≤ `total_harga`.
- Total `amount_applied` = total penerimaan yang diakui.
- `amount_received = amount_applied + change_amount` untuk tunai.
- `change_amount = 0` untuk non-tunai.
- Pembayaran pada pesanan batal memiliki rencana refund.
- Total `amount_applied` seluruh percobaan berhasil per pesanan ≤ `total_harga`; tidak ada percobaan yang dihitung dua kali (Q-09.5).

### Langkah 6 — Persetujuan

- Owner menyetujui hasil dry-run.
- Owner menyetujui perlakuan data ambigu.
- Keputusan dicatat.

### Langkah 7 — Eksekusi

- Jalankan dalam transaksi.
- Simpan log perubahan: ID, nilai lama, nilai baru, alasan, pelaku, waktu.
- Jangan mengubah `jumlah_bayar` kecuali ada bukti dan persetujuan.

### Langkah 8 — Validasi Pasca-backfill

- Ulangi rekonsiliasi.
- Bandingkan KPI sebelum/sesudah.
- Pastikan tidak ada piutang negatif.
- Pastikan tidak ada pembayaran ganda dan tidak ada percobaan kedaluwarsa yang berubah menjadi penerimaan tanpa persetujuan Owner (Q-09.5).
- Laporkan hasil.

## 6.3 Backfill `customer_id` (Q-26)

1. Normalisasi nomor telepon (format Indonesia, buang spasi/tanda baca).
2. Kelompokkan kandidat pelanggan berdasarkan nomor telepon yang dinormalisasi.
3. Cocokkan dengan nama dan alamat sebagai sinyal pendukung, bukan penentu tunggal.
4. Tandai kandidat ambigu: nomor telepon sama dengan nama berbeda, atau nama sama dengan nomor berbeda.
5. **Jangan menggabungkan data ambigu secara otomatis.** Kandidat ambigu masuk antrean review.
6. Owner/Admin meninjau dan memperbaiki hasil pemetaan sebelum dianggap valid.
7. Simpan status review, `customer_id` terpilih, alasan, pelaku, dan waktu.
8. Jangan menghapus data lama.
9. Simpan riwayat pemetaan agar dapat diaudit dan di-rollback.
10. Mulai gunakan `customer_id` untuk pesanan baru.
11. KPI pelanggan historis (baru, berulang, retensi kohort) baru dihitung setelah pemetaan disetujui.
12. Data yang belum dipetakan tetap dapat dianalisis sebagai data historis tanpa `customer_id`, dengan status belum tervalidasi.

## 6.4 Backfill Wilayah (Q-27)

1. Muat master wilayah lokal dari sumber resmi Kemendagri/BIG ke database, dengan versi dan tanggal sumber tercatat.
2. Tetapkan mekanisme pembaruan terkontrol; jangan mengubah master di luar alur tersebut.
3. Validasi alamat lama terhadap master.
4. Petakan kecamatan dan kota/kabupaten.
5. Tandai alamat yang tidak dapat dipetakan; **jangan menebak wilayah tanpa bukti**.
6. Simpan relasi wilayah pada tugas antar-jemput dan/atau data pelanggan sesuai desain.
7. Laporkan cakupan pemetaan (terpetakan vs tidak terpetakan) sebelum analisis wilayah dianggap final.

## 6.5 Backfill Pengeluaran Otomatis (Q-12)

1. Identifikasi transaksi sumber yang memiliki **nominal aktual**: penjemputan/pengantaran selesai dengan biaya aktual, dan sumber lain yang disetujui.
2. Tentukan komponen biaya per sumber.
3. Buat kunci unik `source_type` + `source_id` + komponen; duplikasi harus ditolak.
4. Hitung nominal hanya dari data aktual; jangan memakai tarif asumsi atau estimasi.
5. Dry-run dan bandingkan dengan catatan pengeluaran manual yang sudah ada untuk mencegah double counting.
6. Periksa transaksi sumber yang dibatalkan sesuai **Q-12.5 versi terbaru**:
   - jika biaya belum benar-benar dikeluarkan, pengeluaran terkait dapat dibatalkan dengan perubahan status dan audit;
   - jika biaya sudah benar-benar dikeluarkan dan tidak dapat dikembalikan, pengeluaran tetap `berlaku` dengan nominal aktual, penanda sumber batal, dan jejak status; jangan menghapus atau menolaknya hanya karena transaksi sumber batal.
7. Validasi total pengeluaran dan dampaknya pada Selisih Pendapatan dan Pengeluaran. Biaya aktual transaksi batal tetap termasuk total pengeluaran.
8. Backfill hanya dijalankan setelah Owner menyetujui hasil dry-run.

### 6.5.1 Perlakuan Q-12.5 Saat Backfill

Prinsip dan detail operasional Q-12.5 sudah final dan mengikat: Owner/Admin dengan `finance.manage` menetapkan biaya benar-benar dikeluarkan, nota/kuitansi/bukti transfer wajib dicatat, dan biaya tidak dapat dikembalikan tetap menjadi pengeluaran `berlaku` dengan penanda khusus serta referensi transaksi batal. Backfill tidak boleh:

- menghapus pengeluaran yang sudah benar-benar dikeluarkan;
- mengubahnya menjadi nol tanpa jejak;
- membatalkan pengeluaran hanya karena transaksi sumber batal;
- mencatatnya sebagai biaya tidak dapat dikembalikan tanpa bukti dan penetapan `finance.manage`.

Data dengan bukti biaya tidak jelas harus dikarantina dan dilaporkan sebagai pengecualian untuk ditinjau Owner. Status pengeluaran tetap dicatat terpisah dari status transaksi sumber.

## 6.6 Backfill Percobaan Pembayaran (Q-09.5)

1. Inventarisasi pembayaran transfer/QRIS yang kedaluwarsa, dibayar ulang, atau memiliki lebih dari satu percobaan pada pesanan yang sama.
2. Gunakan bukti transaksi untuk membedakan percobaan; jangan membuat `id_percobaan`, `parent_attempt_id`, atau `attempt_no` secara sewenang-wenang tanpa bukti.
3. Tandai percobaan kedaluwarsa sebagai bukan pendapatan dan bukan pelunasan; riwayatnya tetap disimpan.
4. Hitung ulang `amount_applied` hanya dari percobaan berhasil yang dapat dibuktikan, dengan total per pesanan tidak melebihi `total_harga`.
5. Jangan menyalin percobaan kedaluwarsa menjadi percobaan berhasil tanpa alur pembukaan kembali Owner (Q-09.4).
6. Tandai data yang tidak dapat dibedakan sebagai `needs_review` dan laporkan ke Owner.
7. Terapkan jendela pembayaran ulang 1 jam sejak percobaan baru dibuat dan default refund untuk dana percobaan kedaluwarsa yang diterima; pembukaan kembali hanya dengan persetujuan Owner.

---

# 7. Strategi Pengujian dan Validasi

## 7.0 Prinsip Lingkungan Uji Aman

1. **Jangan pernah menjalankan pengujian, migration, atau backfill pada database produksi.**
2. Gunakan database disposable/salinan terisolasi. Kandidat yang terlihat: `laundry_test` dan `app_laundry_test`; keduanya wajib divalidasi kepemilikan, skema, dan isinya sebelum dipakai.
3. Simpan skema dan snapshot yang dapat dikembalikan sebelum eksekusi apa pun.
4. PHP 8.5.12 di lingkungan ini memiliki `pdo_mysql`/`mysqli`, tetapi tidak memiliki `sqlite`/`pdo_sqlite`. Konfigurasi `backend/phpunit.xml` saat ini memakai SQLite `:memory:`, sehingga test backend tidak dapat dijalankan apa adanya.
5. Pilihan aman: pasang/aktifkan driver SQLite pada lingkungan uji **atau** arahkan test ke MySQL terisolasi melalui konfigurasi uji terpisah. Jangan mengubah `phpunit.xml` atau koneksi aplikasi pada tugas dokumentasi ini.
6. Dependensi yang perlu disiapkan pada tahap teknis: driver DB aktif, seeder master, data uji anonim, library Excel, dan penggunaan `barryvdh/laravel-dompdf` untuk laporan PDF. Dompdf sudah ada di `backend/composer.json` tetapi belum dipakai untuk laporan.
7. Backfill dan perubahan skema hanya boleh dijalankan setelah ada persetujuan terpisah dan dry-run yang tervalidasi.
8. Jika prasyarat lingkungan tidak terpenuhi, tahap dinyatakan **belum selesai** dan tidak dilanjutkan.

## 7.1 Jenis Pengujian

| Jenis | Fokus |
|---|---|
| Unit | Rumus KPI, alokasi diskon, piutang, refund, alokasi pembayaran dan status pengeluaran |
| Feature | Alur pesanan, pembayaran, verifikasi, refund, pembatalan, percobaan pembayaran |
| Integration | API, laporan, drill-down, ekspor PDF/Excel, dan kontrol akses server-side |
| Reconciliation | Ringkasan vs rincian, total vs transaksi |
| Regression | KPI lama vs baru |
| Security | Hak akses role dan ekspor |
| Performance | Laporan periode besar |
| UAT | Penerimaan Owner |

## 7.2 Kasus Uji Wajib

1. Pesanan dengan satu dan beberapa layanan.
2. Pembayaran tunai dengan kembalian.
3. Pembayaran transfer/QRIS pending lalu diverifikasi dalam 1 jam.
4. Pembayaran transfer/QRIS ditolak.
5. Pembayaran transfer/QRIS melewati 1 jam menjadi kedaluwarsa.
6. Verifikasi normal atas pembayaran kedaluwarsa ditolak, meskipun pelanggan mengaku sudah mengirim bukti sebelum batas.
7. Pembukaan kembali pembayaran kedaluwarsa oleh Owner berhasil dan tercatat audit.
8. Pembukaan kembali oleh Admin/Karyawan ditolak.
9. Pembayaran kedaluwarsa tidak mengubah status pesanan secara otomatis.
10. Pembayaran tunai tidak terkena aturan pending 1 jam.
11. Pembayaran ulang pada pesanan yang sama setelah percobaan kedaluwarsa: percobaan baru terbentuk, riwayat lama tetap ada, pesanan tidak dibuat ulang, dan jendela 1 jam baru dimulai sejak percobaan baru dibuat.
12. Dua percobaan berhasil pada pesanan yang sama tidak dihitung dua kali dan total `amount_applied` tidak melebihi `total_harga`.
13. Percobaan kedaluwarsa tidak diverifikasi normal dan tidak mengurangi piutang; pembukaan kembali hanya oleh Owner dengan audit.
14. Pembayaran pada pesanan batal lalu refund; dana percobaan kedaluwarsa yang diterima secara default direfund, dan pembukaan kembali hanya dengan persetujuan Owner.
15. Pembatalan saat Menunggu berhasil.
16. Pembatalan setelah Diproses ditolak.
17. Diskon persentase dan nominal.
18. Diskon melebihi subtotal ditolak atau dibatasi.
19. Alokasi diskon ke beberapa baris dengan total sama persis dengan diskon pesanan (uji sisa pembulatan).
20. Piutang dengan DP dan pelunasan.
21. Pesanan selesai tepat waktu dan terlambat.
22. Pesanan tanpa estimasi selesai.
23. Pickup landing ditautkan ke pesanan setelah pemeriksaan outlet.
24. Pengeluaran otomatis tercatat saat kurir menyelesaikan penjemputan/pengantaran.
25. Pengeluaran otomatis duplikat dari sumber yang sama ditolak.
26. Pengeluaran manual untuk biaya tanpa nominal sistem.
27. Pembatalan tugas sebelum biaya benar-benar dikeluarkan membatalkan pengeluaran dengan perubahan status dan audit.
28. Pembatalan tugas setelah biaya benar-benar dikeluarkan dan tidak dapat dikembalikan tidak membatalkan pengeluaran; nominal aktual tetap masuk laporan (Q-12.5).
29. Status pengeluaran tidak berubah otomatis hanya karena status transaksi sumber berubah; riwayat kedua status tampil terpisah dan tertaut.
30. Soft delete/void tidak masuk KPI aktif maupun pendapatan.
31. Laporan audit void menampilkan data void secara terpisah.
32. Pemetaan pelanggan historis otomatis dengan review; data ambigu tidak digabung.
33. Retensi kohort dihitung dari `customer_id` dan pesanan pertama valid.
34. Analisis wilayah memakai master wilayah; alamat tak terpetakan ditandai.
35. Ekspor PDF dan Excel dengan angka sama.
36. Drill-down sama dengan ringkasan.
37. Hak akses Karyawan/Kurir.
38. Perbandingan periode harian, mingguan, bulanan, tahunan.

## 7.3 Prosedur Validasi Data

1. **Validasi integritas pembayaran:** setiap percobaan berhasil memiliki `amount_applied > 0`; tunai memenuhi `amount_received = amount_applied + change_amount`; non-tunai `change_amount = 0`; setiap percobaan memiliki identitas dan tautan riwayat (Q-09.5).
2. **Validasi piutang:** piutang per pesanan ≥ 0; pesanan batal berpiutang 0; percobaan pending/kedaluwarsa tidak mengurangi piutang; total `amount_applied` percobaan berhasil tidak melebihi `total_harga`.
3. **Validasi refund:** total refund ≤ total pembayaran berhasil yang diterima; refund tidak masuk pendapatan.
4. **Validasi diskon:** `SUM(alokasi baris) = diskon pesanan` untuk setiap pesanan; nilai neto baris ≥ 0 dan ≤ subtotal.
5. **Validasi pengeluaran:** tidak ada duplikasi `source_type` + `source_id` + komponen; nominal aktual > 0; pengeluaran dibatalkan hanya jika biaya belum benar-benar dikeluarkan; biaya aktual transaksi batal yang tidak dapat dikembalikan tetap `berlaku` dan masuk total; status pengeluaran terpisah dari status sumber (Q-12.5).
6. **Validasi void:** data void tidak muncul pada KPI aktif, laporan keuangan, atau ekspor non-audit; muncul pada laporan audit.
7. **Validasi pelanggan:** setiap pesanan baru memiliki `customer_id`; pemetaan historis yang dipakai KPI berstatus disetujui.
8. **Validasi wilayah:** relasi wilayah menunjuk master yang valid; jumlah alamat tak terpetakan dilaporkan.
9. **Rekonsiliasi silang:** dashboard = laporan = drill-down = ekspor untuk periode dan filter yang sama.
10. **Uji determinisme:** algoritma alokasi diskon dan kohort menghasilkan angka sama pada eksekusi berulang.

## 7.4 Data Uji

- Seeder harus dijalankan.
- Data uji harus mencakup semua status, metode pembayaran, skenario pending/kedaluwarsa/pembukaan kembali/pembayaran ulang dan anti-double counting, diskon persen/nominal, refund, pengeluaran otomatis/manual, status pengeluaran independen, biaya aktual transaksi batal, void, pemetaan pelanggan, wilayah, dan kohort.
- Data uji tidak boleh menggunakan data produksi tanpa anonimisasi.

## 7.5 Kendala Pengujian Saat Ini

- `phpunit.xml` memakai SQLite `:memory:`, tetapi driver `sqlite`/`pdo_sqlite` tidak tersedia pada PHP 8.5.12.
- Menjalankan test dengan MySQL berisiko mengubah database bila tidak diarahkan ke salinan terisolasi.
- Database lokal `laundry` kosong pada tabel bisnis, sehingga tidak ada data historis untuk validasi KPI/backfill.
- `laundry_test` dan `app_laundry_test` terlihat, tetapi belum divalidasi sebagai lingkungan uji aman.
- Tidak ada test untuk order/payment/expense/dashboard/report/export; yang ada hanya peran/izin dan contoh bawaan.
- Dashboard dan landing page tidak memiliki runner test; `dashboard` hanya memiliki `type-check` dan `lint` (`lint` bersifat `--fix`, sehingga tidak dijalankan pada tugas read-only).
- Diperlukan konfigurasi test terpisah dan persetujuan sebelum perbaikan driver/dependensi dijalankan.

---

# 8. Risiko Implementasi

| ID | Risiko | Tingkat | Dampak | Mitigasi |
|---|---|---|---|---|
| R-01 | Pendapatan hilang karena `amount_applied` 0 | Kritis | Laporan keuangan salah | Perbaiki jalur pembayaran dan backfill tervalidasi |
| R-02 | Pelanggan salah gabung | Tinggi | KPI pelanggan salah | Pencocokan otomatis + review Owner/Admin; data ambigu tidak digabung |
| R-03 | Pengeluaran ganda | Tinggi | Selisih salah | Kunci unik sumber + komponen; tolak duplikasi otomatis |
| R-04 | Refund dihitung sebagai pendapatan | Tinggi | Pendapatan overstated | Pisahkan tabel dan KPI |
| R-05 | Piutang negatif | Tinggi | Laporan tidak wajar | Batasi 0 dan validasi alokasi |
| R-06 | Status tidak sinkron | Tinggi | KPI antrean salah | Gunakan status pesanan dan validasi transisi |
| R-07 | Data void masuk KPI | Tinggi | Angka tidak akurat | Filter global, laporan audit terpisah |
| R-08 | Ekspor berbeda dari dashboard | Tinggi | Keputusan Owner salah | Satu query, uji rekonsiliasi |
| R-09 | Kebocoran data ke role tidak berhak | Tinggi | Risiko privasi | Kontrol akses server-side |
| R-10 | Performa laporan lambat | Sedang | Pengalaman pengguna buruk | Index dan agregasi |
| R-11 | Backfill mengubah nominal tanpa bukti | Kritis | Kerusakan data | Dry-run, persetujuan, audit |
| R-12 | Migrasi status gagal di produksi | Tinggi | Aplikasi error | Uji migrasi dan rollback |
| R-13 | Pembayaran kedaluwarsa diverifikasi tanpa pembukaan kembali | Tinggi | Melanggar Q-09; pendapatan tidak sah | Validasi server + audit pembukaan kembali |
| R-14 | Pembukaan kembali disalahgunakan | Tinggi | Pendapatan tidak sah | Hanya Owner, alasan wajib, laporan audit |
| R-15 | Sisa pembulatan diskon hilang/berlebih | Sedang | Nilai neto layanan salah | Algoritma deterministik + uji rekonsiliasi |
| R-16 | Biaya aktual transaksi batal hilang dari laporan (Q-12.5) | Tinggi | Biaya understate; selisih overstated | Terapkan Q-12.5: status pengeluaran terpisah, biaya sudah dikeluarkan tetap `berlaku`; karantina data tanpa bukti; otorisasi `finance.manage` |
| R-17 | Master wilayah kedaluwarsa atau tidak konsisten | Sedang | Analisis wilayah salah | Versi/sumber tercatat; pembaruan terkontrol |
| R-18 | Kohort dihitung dari pelanggan belum tervalidasi | Tinggi | Retensi menyesatkan | Hanya hitung setelah pemetaan disetujui |
| R-19 | Double counting pembayaran ulang (Q-09.5) | Tinggi | Pendapatan dan pelunasan overstated | Identitas percobaan, idempotency, batas total `amount_applied` per pesanan, uji kasus ulang |
| R-20 | Status pengeluaran mengikuti status transaksi sumber (Q-12.5) | Tinggi | Biaya aktual transaksi batal hilang; audit tidak dapat direkonsiliasi | Status pengeluaran independen, penanda biaya, riwayat status terpisah, uji kasus batal sebelum/sesudah biaya |
| R-21 | Catatan teknis Q-09.5/Q-12.5 dianggap sebagai keputusan bisnis baru | Sedang | Ruang lingkup berubah tanpa persetujuan | Detail bisnis sudah final; field/relasi hanya dicatat untuk ditinjau Owner |

---

# 9. Checklist Sebelum Implementasi

## 9.1 Keputusan

- [x] Q-01 s.d. Q-30, Q-09.5, dan Q-12.5 versi terbaru tercatat final; aturan lama superseded.
- [x] Definisi KPI dan istilah dibekukan pada spesifikasi BI revisi 2.0.0-r4.
- [x] P-01 s.d. P-18 disetujui Owner sebagai dasar revisi PRD; PRD resmi belum diubah dan hasil revisi wajib ditinjau Owner.
- [x] Detail Q-09.5 (titik awal jendela ulang; dana percobaan kedaluwarsa) ditetapkan Owner.
- [x] Detail Q-12.5 (penentu biaya; bukti; representasi biaya tidak dapat dikembalikan) ditetapkan Owner.
- [ ] Persetujuan Owner untuk memulai Tahap 1 diperoleh.

## 9.2 Data

- [ ] Master pelanggan tersedia.
- [ ] `customer_id` tersedia pada pesanan baru.
- [ ] Field diskon lengkap (jenis, nilai asli, nominal final).
- [ ] Field verifikasi, kedaluwarsa, pembukaan kembali, dan identitas/riwayat percobaan pembayaran tersedia.
- [ ] Kunci idempotency dan validasi batas total `amount_applied` per pesanan tersedia.
- [ ] Tabel refund tersedia, termasuk perlakuan dana percobaan kedaluwarsa sesuai keputusan final Owner.
- [ ] Master kategori pengeluaran tersedia.
- [ ] Relasi sumber, kunci anti-duplikasi, dan status pengeluaran independen tersedia.
- [ ] Kolom biaya aktual dan penanda biaya benar-benar dikeluarkan/tidak dapat dikembalikan pada transaksi sumber tersedia.
- [ ] Soft delete/void dan field audit tersedia.
- [ ] Master wilayah lokal dan relasi wilayah tersedia.
- [ ] Tautan pickup landing tersedia.
- [ ] Antarmuka review pemetaan pelanggan historis tersedia.
- [ ] Index laporan tersedia.

## 9.3 Proses

- [ ] Pembayaran mengisi tiga field integritas.
- [ ] Verifikasi transfer/QRIS berjalan.
- [ ] Kedaluwarsa 1 jam sejak pesanan dibuat berjalan.
- [ ] Pembukaan kembali pembayaran hanya oleh Owner dengan audit.
- [ ] Pembayaran ulang membentuk percobaan baru dengan riwayat tersimpan dan tanpa penghitungan ganda (Q-09.5).
- [ ] Refund berjalan dengan persetujuan Owner.
- [ ] Pembatalan dibatasi Menunggu.
- [ ] Alur status Q-04 dan `siap_diambil` berjalan.
- [ ] Konfirmasi selesai Q-23 berjalan.
- [ ] Pengeluaran otomatis/manual berjalan tanpa duplikasi.
- [ ] Q-12.5 berjalan: pembatalan hanya jika biaya belum benar-benar dikeluarkan; biaya aktual transaksi batal tetap `berlaku` dan masuk laporan; status terpisah dari transaksi sumber dengan audit.
- [ ] Alokasi diskon presisi penuh berjalan.
- [ ] Review pemetaan pelanggan historis berjalan.

## 9.4 Laporan

- [ ] KPI tunggal tersedia.
- [ ] Periode lengkap tersedia.
- [ ] Perbandingan tersedia.
- [ ] Drill-down tersedia.
- [ ] Filter void diterapkan konsisten.
- [ ] Laporan audit void tersedia.
- [ ] Laporan percobaan pembayaran (pending, kedaluwarsa, pembayaran ulang, pembukaan kembali) tersedia.
- [ ] Laporan status pengeluaran dan biaya aktual transaksi batal tersedia.
- [ ] Rekonsiliasi lulus.
- [ ] PDF tersedia.
- [ ] Excel tersedia.
- [ ] Hak akses laporan benar.

## 9.5 Backfill

- [ ] Data historis diinventarisasi.
- [ ] Bukti dikumpulkan.
- [ ] Dry-run selesai, termasuk percobaan pembayaran dan status pengeluaran historis.
- [ ] Rekonsiliasi selesai tanpa merekonstruksi identitas percobaan atau biaya tanpa bukti.
- [ ] Owner menyetujui.
- [ ] Eksekusi dan validasi selesai.

## 9.6 UAT

- [ ] Kasus uji wajib lulus.
- [ ] Owner menerima hasil.
- [ ] Dokumentasi pengguna tersedia.

---

# 10. Status Repository dan Lingkungan

## 10.1 Status Awal

```
Branch : develop
Commit : 6802acee463344999ea7e1b8f91272016f9f85b8
Remote : develop...origin/develop
```

Working tree sebelum pekerjaan dokumentasi:

| Status | Path |
|---|---|
| `D` | `backend/database/migrations/2026_11_15_181616_adjust_waktu_layanan_estimation.php` |
| `M` | `landingpage/server/api/delivery-requests.post.ts` |
| `??` | `AUDIT_REPORT.md` |
| `??` | `AUDIT_REPORT_ADDITIONAL.md` |
| `??` | `docs/review/TEAMMATE_CHANGES_REVIEW.md` |
| `??` | `docs/bi/` (seluruh dokumen BI belum terlacak) |

## 10.2 Status Setelah Pekerjaan Dokumentasi

Tidak ada perubahan pada kode, database, migration, API, atau konfigurasi. Setelah Tahap 0, working tree tetap memiliki perubahan pre-existing, ditambah pembaruan dokumentasi di `docs/bi/`:

| Status | Path | Keterangan |
|---|---|---|
| `D` | `backend/database/migrations/2026_11_15_181616_adjust_waktu_layanan_estimation.php` | Sudah ada sebelum tugas; tidak diubah |
| `M` | `landingpage/server/api/delivery-requests.post.ts` | Sudah ada sebelum tugas; tidak diubah |
| `??` | `AUDIT_REPORT.md` | Sudah ada sebelum tugas; tidak diubah |
| `??` | `AUDIT_REPORT_ADDITIONAL.md` | Sudah ada sebelum tugas; tidak diubah |
| `??` | `docs/review/TEAMMATE_CHANGES_REVIEW.md` | Sudah ada sebelum tugas; tidak diubah |
| `??` | `docs/bi/` | Enam dokumen BI diperbarui pada tugas ini; tidak ada commit/push |

## 10.3 Lingkungan

- Database lokal `laundry` kosong pada tabel transaksi (`users`, `pesanan`, `detail_pesanan`, `pembayaran`, `pengeluaran`, `antar_jemput`, `layanan`, `metode_pembayaran`, `proses_laundry`, `riwayat_status_pesanan` = 0).
- `roles=1`, `permissions=1`, `migrations=28`; seeder lengkap belum dijalankan.
- Migration `2026_11_28_000001_simplify_order_statuses` belum tercatat.
- Enum `pesanan.status_pesanan` belum memiliki `finishing`.
- `laundry_test` (26 tabel) dan `app_laundry_test` (29 tabel) terlihat, tetapi belum divalidasi sebagai lingkungan uji aman.
- PHP 8.5.12 memiliki `pdo_mysql`/`mysqli`, tetapi tidak memiliki `sqlite`/`pdo_sqlite`; test backend memakai SQLite `:memory:`.
- `barryvdh/laravel-dompdf` tersedia; library Excel belum.

## 10.4 Konfirmasi

Tidak ada kode, migration, database, API, konfigurasi, atau backfill yang diubah pada tugas dokumentasi dan Tahap 0 ini. Tidak ada commit, push, checkout, reset, stash, atau restore. Perubahan hanya pada enam dokumen `docs/bi/`; PRD resmi tidak diubah.

---

# 11. Kesimpulan

**Tahap 0 selesai. Dokumentasi BI siap: Q-01 s.d. Q-30, Q-09.5, Q-12.5 versi terbaru dan detail lanjutannya final; P-01 s.d. P-18 disetujui sebagai dasar revisi PRD; aturan lama Q-12.5 tidak berlaku. Implementasi belum siap dimulai karena fondasi data dan teknis belum tersedia.**

Urutan yang disarankan mengikuti `BI_IMPLEMENTATION_ROADMAP.md`:

0. Persiapan dan baseline.
1. Integritas transaksi dan pembayaran, termasuk riwayat percobaan dan anti-double counting (Q-09.5).
2. Pelanggan dan data master.
3. Status pesanan, refund, dan audit trail.
4. Pengeluaran dan diskon, termasuk status pengeluaran independen dan biaya aktual transaksi batal (Q-12.5).
5. Integritas data operasional dan logistik.
6. Data mart dan KPI BI.
7. Dashboard, laporan, dan ekspor.
8. Validasi dan deployment.

**Jangan memulai implementasi laporan keuangan sebelum `amount_applied`, refund, piutang, dan identitas percobaan pembayaran tervalidasi. Jangan memulai BI pelanggan sebelum `customer_id` dan pemetaan historis disetujui. Jangan memulai pengeluaran otomatis sebelum biaya aktual transaksi sumber, kunci anti-duplikasi, dan status pengeluaran independen tersedia. Jangan membatalkan pengeluaran hanya karena transaksi sumber batal; biaya yang sudah benar-benar dikeluarkan dan tidak dapat dikembalikan tetap tercatat dan masuk laporan.**

Pekerjaan berhenti di sini setelah Tahap 0. Tidak ada kode, database, migration, API, konfigurasi, atau backfill yang diubah. Menunggu persetujuan Owner untuk memulai Tahap 1. PRD resmi tetap belum diubah; hasil revisi PRD harus ditinjau Owner sebelum ditetapkan.
