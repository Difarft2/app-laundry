# Audit Metadata KPI BI V2

Dokumen ini adalah audit dari **seluruh** katalog KPI di
`backend/app/Services/V2/Kpi/KpiDefinitions.php` setelah remediasi UAT
29 November 2026. `KpiDefinitions` tetap menjadi satu-sumber-kebenaran untuk
`code`, `label`, `unit`, `formula`, `source`, `grain`, `filters`, `timezone`, dan
`readiness`. Tabel di bawah mereproduksi metadata tersebut untuk keperluan UAT.

## Ringkasan remediasi

- Total KPI: **95** (O-01..O-13, F-01..F-22, C-01..C-09, S-01..S-09,
  L-01..L-12, D-01..D-07, R-01..R-03, QD-01..QD-20).
- Kesiapan dipromosikan ke `Siap`: **C-05, C-09, F-04, F-05, F-11, F-12, F-14,
  F-22**.
- F-22 ditambahkan sebagai `Kewajiban refund`: komitmen refund yang diajukan
  pada atau sebelum akhir periode dan belum dibayar pada akhir periode.
- F-04/F-05/F-11/F-12/F-14/F-22 mengirim `extra.breakdown` agar audit bisa
  memisahkan pendapatan recognized, kas diterima, refund dibayarkan semua,
  refund pesanan dibatalkan, dan kewajiban refund.
- QD-13 sekarang memakai `VoidRegisterService` yang sama dengan RPT-12;
  baris void tetap dihitung meskipun sudah soft-delete.
- `readiness` ikut diekspos pada payload KPI, definisi KPI, tipe frontend,
  normalisasi frontend, dan `BiMetricCard`.

## Audit per grup

### Pesanan & operasional

| Kode | Nama | Unit | Kesiapan | Sumber | Rumus / catatan audit |
|---|---|---|---|---|---|
| O-01 | Jumlah pesanan masuk | count | Siap | pesanan | COUNT(id_pesanan) berdasarkan tanggal_masuk; termasuk yang kemudian batal, tidak termasuk void/soft delete |
| O-02 | Jumlah pesanan selesai | count | Siap | pesanan | COUNT(id_pesanan) dengan status_pesanan = selesai berdasarkan tanggal_selesai |
| O-03 | Jumlah pesanan batal | count | Siap | riwayat_status_pesanan + pesanan | COUNT transisi status_selanjutnya = dibatalkan berdasarkan tanggal_perubahan |
| O-04 | Pesanan aktif | count | Siap | pesanan | COUNT pesanan dengan status menunggu/diproses/finishing (siap_diambil diagregasi ke finishing) |
| O-05 | Distribusi status | count | Sebagian | pesanan | COUNT pesanan per status; siap_diambil diagregasi ke finishing pada grup utama |
| O-06 | Rata-rata nilai pesanan | rupiah | Siap | pesanan | SUM(total_harga) / COUNT(id_pesanan) pesanan tidak batal dan tidak void |
| O-07 | Lead time pesanan | jam | Sebagian | pesanan | AVG(tanggal_selesai - tanggal_masuk) pada pesanan selesai yang memiliki kedua tanggal |
| O-08 | Ketepatan waktu | count | Sebagian | pesanan | COUNT pesanan selesai dengan tanggal_selesai <= estimasi_selesai |
| O-09 | Tingkat tepat waktu | percent | Sebagian | pesanan | COUNT(tepat waktu) / COUNT(pesanan selesai dengan estimasi dan tanggal selesai) |
| O-10 | Pesanan tidak dapat dinilai | count | Siap | pesanan | COUNT pesanan selesai tanpa estimasi_selesai atau tanggal_selesai |
| O-11 | Antrean per status | count | Siap | pesanan | COUNT pesanan aktif per status menunggu/diproses/finishing |
| O-12 | WIP | count | Siap | pesanan | COUNT pesanan dengan status diproses atau finishing (termasuk siap_diambil) |
| O-13 | Pesanan siap diserahkan | count | Sebagian | pesanan | COUNT pesanan finishing dengan sub_status = siap_diambil atau status = siap_diambil |

### Keuangan

| Kode | Nama | Unit | Kesiapan | Sumber | Rumus / catatan audit |
|---|---|---|---|---|---|
| F-01 | Nilai pesanan bruto | rupiah | Siap | pesanan + detail_pesanan | SUM(subtotal) detail pesanan pada pesanan tidak batal dan tidak void |
| F-02 | Total diskon | rupiah | Sebagian | pesanan | SUM(diskon) pesanan tidak batal dan tidak void |
| F-03 | Nilai pesanan neto | rupiah | Siap | pesanan | SUM(total_harga) pesanan tidak batal dan tidak void |
| F-04 | Penerimaan bruto | rupiah | Siap | pembayaran + pesanan | SUM(amount_applied) pembayaran berhasil tidak void pada pesanan yang tidak dibatalkan; tanggal = COALESCE(verified_at, tanggal_pembayaran) |
| F-05 | Uang diterima | rupiah | Siap | pembayaran + pesanan | SUM(amount_received) semua pembayaran berhasil tidak void, termasuk pesanan dibatalkan; kas masuk, bukan pendapatan |
| F-06 | Kembalian tunai | rupiah | Sebagian | pembayaran | SUM(change_amount) pembayaran tunai berhasil tidak void; bukan pendapatan |
| F-07 | Pembayaran per metode | rupiah | Sebagian | pembayaran + metode_pembayaran | SUM(amount_applied) per kode/id metode pada pembayaran berhasil tidak void |
| F-08 | Pembayaran pending | rupiah | Sebagian | pembayaran + pesanan | COUNT dan SUM(jumlah_bayar) percobaan menunggu yang belum melewati jendela 1 jam; jumlah_bayar hanya untuk tampilan |
| F-09 | Total piutang | rupiah | Sebagian | pesanan + pembayaran | SUM(max(0, total_harga - SUM(amount_applied) pembayaran berhasil sampai akhir periode)) |
| F-10 | Jumlah pesanan belum lunas | count | Sebagian | pesanan + pembayaran | COUNT pesanan aktif dengan piutang > 0 |
| F-11 | Refund | rupiah | Siap | refunds | SUM(nominal) semua refund status dibayarkan tidak void berdasarkan paid_at, termasuk expired_funds dan refund pesanan dibatalkan; kas keluar, bukan penurun F-04 |
| F-12 | Pendapatan aktual | rupiah | Siap | pembayaran + refunds + pesanan | F-04 - refund dibayarkan pada paid_at untuk pesanan tidak dibatalkan; refund pesanan dibatalkan tidak mengurangi F-04 dua kali; boleh negatif |
| F-13 | Total pengeluaran | rupiah | Sebagian | pengeluaran | SUM(jumlah) pengeluaran status_pengeluaran = berlaku, tidak void, otomatis dan manual; termasuk biaya tidak dapat dikembalikan dari transaksi batal |
| F-14 | Selisih Pendapatan dan Pengeluaran | rupiah | Siap | pembayaran + refunds + pengeluaran + pesanan | F-12 - F-13; F-12 memakai refund recognized pada paid_at, bukan refund pesanan dibatalkan; bukan laba bersih akuntansi |
| F-15 | Collection rate | percent | Sebagian | pembayaran + pesanan | F-04 / F-03 |
| F-16 | Rata-rata pembayaran per pesanan | rupiah | Sebagian | pembayaran | F-04 / COUNT(DISTINCT id_pesanan) pembayaran berhasil |
| F-17 | Rasio refund | percent | Sebagian | refunds + pembayaran | F-11 / F-04 |
| F-18 | Percobaan kedaluwarsa | rupiah | Sebagian | pembayaran | COUNT dan SUM(jumlah_bayar) percobaan transfer/QRIS yang melewati 1 jam tanpa verifikasi; bukan pendapatan |
| F-19 | Pembukaan kembali pembayaran | count | Sebagian | pembayaran + payment_attempt_events | COUNT percobaan kedaluwarsa yang reopened_at/is_latest oleh Owner |
| F-20 | Percobaan pembayaran ulang | count | Sebagian | pembayaran | COUNT percobaan dengan parent_attempt_id tidak null; COUNT(DISTINCT id_pesanan) sebagai pesanan dengan pembayaran ulang |
| F-21 | Biaya aktual dari transaksi batal | rupiah | Sebagian | pengeluaran + transaksi sumber | SUM(jumlah) pengeluaran berlaku dengan sumber transaksi dibatalkan dan tidak_dapat_dikembalikan = true; bagian dari F-13 |
| F-22 | Kewajiban refund | rupiah | Siap | refunds | SUM(nominal) refund tidak void berstatus diajukan/disetujui yang diajukan pada atau sebelum akhir periode dan belum dibayarkan pada akhir periode; bukan kas keluar periode berjalan |

### Pelanggan & kohort

| Kode | Nama | Unit | Kesiapan | Sumber | Rumus / catatan audit |
|---|---|---|---|---|---|
| C-01 | Pelanggan aktif | count | Belum siap | pesanan + customers | COUNT(DISTINCT customer_id) dengan minimal satu pesanan tidak batal dan tidak void pada periode |
| C-02 | Pelanggan baru | count | Belum siap | pesanan + customers | COUNT customer_id dengan pesanan pertama valid seumur hidup pada periode |
| C-03 | Pelanggan berulang | count | Belum siap | pesanan + customers | C-01 - C-02; pelanggan aktif yang memiliki pesanan valid sebelum periode |
| C-04 | Repeat rate | percent | Belum siap | pesanan + customers | C-03 / C-01 |
| C-05 | Retensi kohort | percent | Siap | pesanan + customers | COUNT(pelanggan kohort dengan pesanan valid pada M+1) / COUNT(pelanggan kohort bulan M); kohort bulanan berdasarkan pesanan pertama valid |
| C-06 | Frekuensi pesanan | ratio | Belum siap | pesanan | COUNT(pesanan valid) / COUNT(DISTINCT customer_id) pada periode |
| C-07 | Nilai pesanan pelanggan seumur hidup | rupiah | Belum siap | pesanan + customers | SUM(total_harga) kumulatif per customer_id sampai akhir periode; nilai pesanan neto, bukan kas |
| C-08 | Pelanggan tanpa customer_id | count | Belum siap | pesanan | COUNT pesanan dengan customer_id null pada periode |
| C-09 | Ukuran kohort | count | Siap | pesanan + customers | COUNT(DISTINCT customer_id) per kohort pesanan pertama valid pada periode |

### Layanan

| Kode | Nama | Unit | Kesiapan | Sumber | Rumus / catatan audit |
|---|---|---|---|---|---|
| S-01 | Jumlah baris layanan | count | Siap | detail_pesanan + pesanan | COUNT(id_detail_pesanan) pada pesanan tidak void dalam periode |
| S-02 | Jumlah pesanan per layanan | count | Siap | detail_pesanan + pesanan | COUNT(DISTINCT id_pesanan) per layanan |
| S-03 | Total kuantitas | quantity | Siap | detail_pesanan + pesanan | SUM(jumlah) per satuan dan layanan; satuan berbeda tidak digabung |
| S-04 | Nilai bruto layanan | rupiah | Siap | detail_pesanan + pesanan | SUM(subtotal) per layanan memakai snapshot detail_pesanan |
| S-05 | Diskon dialokasikan | rupiah | Sebagian | pesanan + detail_pesanan + discount_allocations | SUM(alokasi_diskon) dengan alokasi proporsional presisi penuh dan sisa pembulatan deterministik (Q-29) |
| S-06 | Nilai neto layanan | rupiah | Sebagian | pesanan + detail_pesanan | S-04 - S-05 per layanan |
| S-07 | Layanan populer | count | Sebagian | detail_pesanan + pesanan | Peringkat layanan berdasarkan metrik eksplisit: pesanan/baris/kuantitas/nilai (default kuantitas) |
| S-08 | Tren layanan | rupiah | Siap | detail_pesanan + pesanan | SUM(subtotal) dan SUM(jumlah) layanan per periode |
| S-09 | Selisih alokasi diskon | rupiah | Belum siap | pesanan + detail_pesanan + discount_allocations | SUM(SUM(alokasi baris) - diskon pesanan) per pesanan; harus 0 |

### Logistik

| Kode | Nama | Unit | Kesiapan | Sumber | Rumus / catatan audit |
|---|---|---|---|---|---|
| L-01 | Permintaan pickup | count | Siap | antar_jemput | COUNT tugas penjemputan dengan sumber = landing |
| L-02 | Pickup terverifikasi | count | Siap | antar_jemput | COUNT tugas landing dengan status bukan menunggu_verifikasi dan bukan gagal |
| L-03 | Pickup ditolak | count | Siap | antar_jemput | COUNT tugas landing status gagal sebelum penugasan (id_kurir null) |
| L-04 | Tugas pickup selesai | count | Siap | antar_jemput | COUNT tugas penjemputan status selesai berdasarkan tanggal_selesai |
| L-05 | Tugas pengantaran selesai | count | Siap | antar_jemput | COUNT tugas pengantaran status selesai berdasarkan tanggal_selesai |
| L-06 | Rata-rata durasi pickup | jam | Sebagian | antar_jemput | AVG(tanggal_selesai - jadwal) pada penjemputan selesai |
| L-07 | Rata-rata durasi pengantaran | jam | Sebagian | antar_jemput | AVG(tanggal_selesai - jadwal) pada pengantaran selesai |
| L-08 | Konversi pickup ke pesanan | percent | Sebagian | antar_jemput | COUNT(pickup terverifikasi dengan id_pesanan) / COUNT(pickup terverifikasi) |
| L-09 | Distribusi wilayah | count | Sebagian | antar_jemput + regions | COUNT tugas per kecamatan/kota_kabupaten dari master wilayah |
| L-10 | Biaya logistik | rupiah | Sebagian | antar_jemput + pengeluaran | SUM(jumlah) pengeluaran otomatis berlaku bersumber dari tugas; fallback biaya_aktual tugas tanpa pengeluaran |
| L-11 | Aktivitas kurir | count | Siap | antar_jemput + users | COUNT tugas per id_kurir sebagai jejak audit, bukan ranking |
| L-12 | Tugas gagal | count | Siap | antar_jemput | COUNT status_antar_jemput = gagal per jenis |

### Diskon

| Kode | Nama | Unit | Kesiapan | Sumber | Rumus / catatan audit |
|---|---|---|---|---|---|
| D-01 | Jumlah pesanan diskon | count | Siap | pesanan | COUNT pesanan dengan diskon > 0 |
| D-02 | Total diskon | rupiah | Sebagian | pesanan | SUM(diskon) pesanan tidak batal dan tidak void |
| D-03 | Diskon persentase | count | Sebagian | pesanan | COUNT dan SUM(nilai_diskon) pesanan dengan tipe_diskon = persen |
| D-04 | Diskon nominal | count | Sebagian | pesanan | COUNT dan SUM(diskon) pesanan dengan tipe_diskon = nominal |
| D-05 | Rata-rata diskon | rupiah | Siap | pesanan | D-02 / D-01 |
| D-06 | Rasio diskon | percent | Siap | pesanan | D-02 / F-01 |
| D-07 | Ketepatan alokasi diskon | count | Sebagian | pesanan + detail_pesanan + discount_allocations | COUNT pesanan dengan SUM(alokasi baris) <> diskon pesanan; harus 0 |

### Refund

| Kode | Nama | Unit | Kesiapan | Sumber | Rumus / catatan audit |
|---|---|---|---|---|---|
| R-01 | Jumlah refund | count | Sebagian | refunds | COUNT refund tidak void (komitmen ditampilkan terpisah; kas memakai dibayarkan) |
| R-02 | Total refund | rupiah | Sebagian | refunds | SUM(nominal) refund status dibayarkan tidak void berdasarkan paid_at |
| R-03 | Refund per metode | rupiah | Sebagian | refunds | SUM(nominal) refund dibayarkan per metode pengembalian |

### Kualitas data

| Kode | Nama | Unit | Kesiapan | Sumber | Rumus / catatan audit |
|---|---|---|---|---|---|
| QD-01 | Pembayaran berhasil tanpa amount_applied | count | Siap | pembayaran | COUNT pembayaran berhasil dengan amount_applied = 0 atau null |
| QD-02 | amount_applied berbeda dari jumlah_bayar | count | Siap | pembayaran | COUNT pembayaran berhasil dengan amount_applied <> jumlah_bayar (bisa wajar karena kembalian) |
| QD-03 | Pesanan tanpa customer_id | count | Siap | pesanan | COUNT pesanan dengan customer_id null |
| QD-04 | Pengeluaran tanpa kategori master | count | Siap | pengeluaran + expense_categories | COUNT pengeluaran berlaku tanpa kategori_id |
| QD-05 | Pengeluaran tanpa sumber | count | Siap | pengeluaran | COUNT pengeluaran otomatis tanpa source_type/source_id |
| QD-06 | Tugas antar-jemput tanpa pesanan | count | Siap | antar_jemput | COUNT tugas internal dengan id_pesanan null |
| QD-07 | Pesanan selesai tanpa tanggal selesai | count | Siap | pesanan | COUNT pesanan status selesai dengan tanggal_selesai null |
| QD-08 | Pembayaran pesanan batal tanpa refund | count | Sebagian | pesanan + pembayaran + refunds | COUNT pesanan batal yang memiliki pembayaran berhasil tetapi tidak ada refund tidak void |
| QD-09 | Duplikasi pengeluaran sumber | count | Siap | pengeluaran | COUNT grup source_type + source_id + komponen dengan lebih dari satu pengeluaran berlaku |
| QD-10 | Refund melebihi pembayaran | count | Sebagian | refunds + pembayaran | COUNT pesanan dengan total refund dibayarkan > total amount_applied berhasil |
| QD-11 | Rekonsiliasi tunai | count | Siap | pembayaran | COUNT pembayaran tunai berhasil dengan amount_received - amount_applied - change_amount <> 0 |
| QD-12 | Kedaluwarsa diverifikasi tanpa pembukaan kembali | count | Sebagian | pembayaran + payment_attempt_events | COUNT percobaan dengan jejak verifikasi kedaluwarsa tanpa reopened_at/event reopened |
| QD-13 | Data void masuk KPI | count | Siap | pesanan + pembayaran + refunds + pengeluaran + antar_jemput | COUNT baris pada register void (VoidRegisterService) dalam jendela snapshot dan filter jenis_data aktif; dipakai untuk rekonsiliasi RPT-12 |
| QD-14 | Pemetaan pelanggan belum ditinjau | count | Siap | customer_mapping_reviews | COUNT customer_mapping_reviews dengan status perlu_ditinjau |
| QD-15 | Wilayah tidak terpetakan | count | Sebagian | antar_jemput + pesanan + regions | COUNT tugas/alamat tanpa provinsi_code, kota_kabupaten_code, atau kecamatan_code |
| QD-16 | Pengeluaran otomatis tanpa nominal aktual | count | Siap | pengeluaran | COUNT pengeluaran otomatis berlaku dengan jumlah = 0 atau tanpa bukti_biaya |
| QD-17 | Double counting percobaan pembayaran | count | Sebagian | pembayaran + pesanan | COUNT pesanan dengan SUM(amount_applied) percobaan berhasil > total_harga |
| QD-18 | Percobaan tanpa identitas/tautan | count | Sebagian | pembayaran | COUNT percobaan ulang tanpa id_percobaan, parent_attempt_id, atau expires_at |
| QD-19 | Status pengeluaran mengikuti sumber | count | Sebagian | pengeluaran + expense_status_histories | COUNT pengeluaran/status history dibatalkan hanya karena sumber batal tanpa biaya_benar_dikeluarkan |
| QD-20 | Biaya aktual transaksi batal hilang | count | Sebagian | pengeluaran + transaksi sumber | COUNT pengeluaran dengan sumber transaksi batal, biaya dikeluarkan, tetapi status_pengeluaran bukan berlaku |

## Catatan konsistensi

- `readiness` di payload metric berasal langsung dari definisi; `status` adalah
  status operasional periode berjalan dan boleh berbeda (`ok`, `Sebagian`,
  `Belum final`, `Belum dapat dihitung`).
- Semua KPI memakai zona waktu bisnis `Asia/Jakarta`; payload API laporan
  menerjemahkan metadata timestamp ke ISO UTC melalui `FormatsUtcTimestamp`.
- RPT-13 hanya mengganti ringkasan bila keluarga satuan KPI sama dengan satuan
  ringkasan. `F-08`/`F-18` tetap tampil sebagai referensi display-only dan
  tidak menggantikan entri count.
