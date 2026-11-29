# Roadmap Implementasi BI — Pemuda Laundry

| Informasi | Detail |
|---|---|
| Judul | BI Implementation Roadmap |
| Produk | Pemuda Laundry |
| Versi dokumen | 1.1.0 |
| Tanggal | 29 November 2026 |
| Status | **Tahap 0 selesai. Implementasi teknis Tahap 1–7 tersedia pada API V2 di lingkungan uji terisolasi; verifikasi akhir selesai dan ditunggu review Owner. Tahap 8 (backfill/deploy produksi) belum dilakukan.** |
| Baseline | PRD v2.0.0 (`docs/prd/prd-2.0.md`) — tidak diubah |
| Acuan keputusan | `docs/bi/BI_AUDIT_DECISION_LOG.md` revisi 1.3.0 |
| Acuan spesifikasi | `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md` revisi 2.0.0-r4 |
| Acuan proposal PRD | `docs/bi/PRD_ALIGNMENT_PROPOSAL_v2.0.0.md` revisi 1.1.0 — P-01 s.d. P-18 **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah |
| Acuan teknis | `docs/bi/BI_DATA_READINESS_AUDIT.md`, `docs/bi/BI_IMPLEMENTATION_READINESS.md` |
| Sifat dokumen | Perencanaan + catatan status implementasi V2. PRD resmi tidak diubah; tidak ada backfill historis, deployment produksi, commit, atau push. |

> **Catatan status:** roadmap ini tetap menjadi acuan urutan dependensi. Implementasi yang tersedia berada pada permukaan `/api/v2` dan dashboard V2 di `mysql/laundry_phase1_test`; modul V1 tidak dijadikan tempat perbaikan BI. Persetujuan Owner untuk backfill dan deployment produksi masih menjadi prasyarat Tahap 8. Hasil verifikasi akhir, jumlah test, dan rincian endpoint tercatat di `docs/bi/BI_V2_FINAL_REPORT.md`.

---

## 0. Prinsip Penyusunan Roadmap

1. Roadmap mengikuti **dependensi data**, bukan daftar fitur.
2. Integritas sumber data harus selesai sebelum data mart, dashboard, dan ekspor.
3. Dashboard bukan pengganti data yang belum valid.
4. Transaksi, pembayaran, refund, pengeluaran, dan piutang adalah domain terpisah dan tidak boleh digabung menjadi satu angka.
5. Dasar penerimaan BI adalah `amount_applied`, bukan `jumlah_bayar`.
6. Data void/soft-delete tidak masuk KPI aktif, tetapi tetap tersedia pada laporan audit.
7. Setiap total laporan harus dapat direkonsiliasi ke rincian dan transaksi sumber.
8. Setiap perubahan data historis memerlukan bukti, dry-run, dan persetujuan Owner.
9. Detail lanjutan Q-09.5 dan Q-12.5 sudah final dan mengikat; catatan teknis atas field/relasi tidak mengubah keputusan bisnis.

**Estimasi waktu:** belum dapat diestimasi tanpa informasi tambahan tentang ukuran tim, kondisi database produksi, cakupan migrasi, dan lingkungan uji. P-01 s.d. P-18 telah disetujui sebagai dasar revisi PRD, tetapi persetujuan implementasi teknis masih per tahap. Dokumen ini hanya mencantumkan **kompleksitas** (`rendah`/`sedang`/`tinggi`), bukan durasi.

---

## 1. Ringkasan Urutan Dependensi

```
Tahap 0 — Persiapan & baseline
   │
   ├── Tahap 1 — Integritas transaksi & pembayaran (Q-09/Q-09.5, amount_applied)
   │       │
   │       └── Tahap 3 — Status, refund & audit trail
   │
   ├── Tahap 2 — Pelanggan & data master (customer_id, kategori, wilayah)
   │       │
   │       └── Tahap 3/4/5
   │
   ├── Tahap 4 — Pengeluaran & diskon (Q-12/Q-12.5, alokasi presisi)
   │
   ├── Tahap 5 — Integritas operasional & logistik
   │
   └── Tahap 6 — Data mart & KPI BI
           │
           └── Tahap 7 — Dashboard, laporan & ekspor
                   │
                   └── Tahap 8 — Validasi & deployment
```

Ketergantungan penting:

- `customer_id` (Tahap 2) → KPI pelanggan dan Cohort (Tahap 6).
- Baris layanan (Tahap 1/2) → alokasi diskon dan KPI layanan (Tahap 4/6).
- Identitas percobaan pembayaran (Tahap 1) → penerimaan, piutang, refund, dan KPI (Tahap 3/6).
- Status sumber + audit (Tahap 3) → status pengeluaran independen (Tahap 4).
- Master wilayah (Tahap 2) → analisis logistik (Tahap 5/6).
- KPI tervalidasi (Tahap 6) → dashboard/laporan/ekspor (Tahap 7).
- Backfill tervalidasi → deployment (Tahap 8).

### 1.1 Kriteria Persetujuan Sebelum Masuk Tahap Berikutnya

Persetujuan P-01 s.d. P-18 adalah dasar revisi PRD, **bukan** persetujuan implementasi. Setiap tahap berikutnya harus memiliki bukti selesai dan persetujuan Owner sebelum tahap berikutnya dimulai.

| Dari tahap | Kriteria persetujuan sebelum masuk tahap berikutnya | Bukti minimal | Persetujuan berikutnya |
|---|---|---|---|
| 0 | Baseline dan strategi uji aman tercatat; tidak ada perubahan pre-existing yang tertimpa; detail keputusan final | Dokumen Tahap 0, Git baseline, DB baseline, daftar blocker | Owner menyetujui mulai **Tahap 1** |
| 1 | Semua jalur `amount_applied` benar; verifikasi, expired, attempt, refund linkage, dan anti-double counting lulus uji; rekonsiliasi piutang lulus | Test feature/unit, hasil rekonsiliasi, daftar defect nol kritis | Owner menyetujui mulai **Tahap 2** |
| 2 | `customer_id`, master kategori/wilayah, dan review pelanggan historis valid; data ambigu tidak digabung | Hasil review, seeder berversi, test master data | Owner menyetujui mulai **Tahap 3** |
| 3 | Status, refund, void, audit trail, dan histori kurir konsisten; tidak ada hard delete yang merusak histori | Test transisi/refund/void, laporan audit | Owner menyetujui mulai **Tahap 4** |
| 4 | Pengeluaran otomatis/manual, bukti `finance.manage`, status independen, anti-duplikasi, dan alokasi diskon tervalidasi | Test Q-12.5, rekonsiliasi diskon, dry-run backfill | Owner menyetujui mulai **Tahap 5** |
| 5 | `proses_laundry`, pickup, wilayah, dan konfirmasi selesai konsisten dengan status pesanan | Test end-to-end operasional/logistik | Owner menyetujui mulai **Tahap 6** |
| 6 | Satu lapisan KPI memakai `amount_applied`; ringkasan = rincian = sumber; filter void dan kohort benar | Test rekonsiliasi KPI per periode | Owner menyetujui mulai **Tahap 7** |
| 7 | Dashboard = laporan = drill-down = PDF = Excel; label benar; akses server-side benar | Hasil uji ekspor, permission, UAT terbatas | Owner menyetujui mulai **Tahap 8** |
| 8 | UAT diterima, backfill tervalidasi, rollback tersedia, tidak ada blocker kritis | Sign-off Owner, log backfill, checklist deployment | Owner menyetujui **deployment produksi** |

Jika kriteria tidak terpenuhi, tahap dinyatakan **belum selesai** dan tahap berikutnya tidak dimulai.

---

# 2. Tahapan Implementasi

## Tahap 0 — Persiapan dan Baseline — **SELESAI**

- **Tujuan:** memastikan kondisi repository, database, dan dokumentasi menjadi acuan yang tidak berubah sebelum pekerjaan teknis dimulai.
- **Ruang lingkup:**
  - Audit ulang `git status`, HEAD, branch, dan perubahan yang sudah ada.
  - Verifikasi PRD v2.0.0, spesifikasi BI revisi 2.0.0-r4, log keputusan 1.3.0, proposal PRD revisi 1.1.0, dan roadmap ini.
  - Identifikasi perubahan aplikasi yang sudah ada, termasuk file yang termodifikasi/untracked.
  - Periksa kondisi database lokal: tabel kosong, status migrasi, enum status pesanan.
  - Tetapkan strategi pengujian aman dan daftar risiko data historis.
  - Catat persetujuan P-01 s.d. P-18 sebagai dasar revisi PRD dan detail final Q-09.5/Q-12.5.
- **Dependensi:** tidak ada; tahap selesai. Persetujuan Owner masih diperlukan sebelum Tahap 1.
- **File/modul yang kemungkinan terdampak (audit saja, belum diubah):**
  - `docs/prd/prd-2.0.md`, `docs/bi/*.md`
  - `git status`, metadata branch/HEAD
  - skema database lokal dan tabel migrasi
  - `phpunit.xml` (dibaca untuk menilai strategi uji)
- **Definition of Done (terpenuhi):**
  - [x] Baseline git dan database tercatat.
  - [x] Perubahan pre-existing diidentifikasi dan tidak disentuh.
  - [x] Matriks kesenjangan dokumen vs implementasi tersedia.
  - [x] Strategi uji aman disusun; validasi lingkungan uji menjadi prasyarat Tahap 1.
  - [x] Daftar risiko historis dibuat.
  - [x] P-01 s.d. P-18 dan detail Q-09.5/Q-12.5 tercatat final.
- **Skenario pengujian:**
  - Pemeriksaan read-only: `git status`, `HEAD`, dan struktur skema.
  - Dry-run migrasi hanya pada salinan database disposable, bukan development/production.
  - Verifikasi bahwa tidak ada perubahan tracked/untracked yang tertimpa.
- **Risiko:**
  - Baseline berubah sebelum pekerjaan dimulai.
  - Perubahan pre-existing terhapus atau tertimpa.
  - SQLite test driver tidak tersedia; migrasi status belum terpasang.
- **Hasil Tahap 0:** `develop` pada HEAD `6802acee463344999ea7e1b8f91272016f9f85b8`; perubahan pre-existing tetap ada; DB `laundry` dapat dibaca tetapi kosong pada tabel bisnis; business decisions final; implementasi belum dimulai.
- **Kompleksitas:** **sedang**.

---

## Tahap 1 — Integritas Transaksi dan Pembayaran

- **Tujuan:** menjadikan pembayaran dan piutang dapat dipercaya sebagai sumber BI, termasuk pembayaran ulang yang dapat ditelusuri.
- **Ruang lingkup:**
  - Perbaikan `amount_applied` pada semua jalur pembuatan pembayaran.
  - Pemisahan `amount_received`, `amount_applied`, dan `change_amount`.
  - Verifikasi transfer/QRIS oleh Owner/Admin; Karyawan hanya mencatat.
  - Kedaluwarsa 1 jam sejak pesanan dibuat untuk percobaan awal (Q-09).
  - Pembayaran ulang pada pesanan yang sama dengan jendela baru 1 jam (Q-09.5).
  - Identitas dan riwayat percobaan pembayaran, tautan antarpercobaan, idempotency.
  - Pencegahan double counting; total `amount_applied` per pesanan ≤ `total_harga`.
  - Rekonsiliasi pembayaran dan piutang.
- **Dependensi:**
  - Tahap 0.
  - P-11 telah disetujui sebagai dasar revisi PRD; persetujuan Owner untuk memulai Tahap 1 wajib diperoleh.
  - Detail Q-09.5 final: jendela 1 jam sejak percobaan baru dibuat; dana percobaan kedaluwarsa yang diterima default refund; pembukaan kembali hanya dengan persetujuan Owner.
- **File/modul yang kemungkinan terdampak:**
  - `backend/app/Http/Controllers/Api/V1/OrderController.php`
  - `backend/app/Http/Controllers/Api/V1/PaymentController.php`
  - `backend/app/Http/Requests/.../StoreOrderRequest.php` atau request pembayaran terkait
  - `backend/app/Models/Pesanan.php`, `backend/app/Models/Pembayaran.php`
  - migrasi pembayaran, `backend/routes/api.php`
  - `docs/api-docs/` terkait pembayaran
  - test feature/unit pembayaran
- **Definition of Done:**
  - Tunai dan non-tunai mengisi tiga field integritas dengan benar.
  - Transfer/QRIS hanya berhasil setelah verifikasi Owner/Admin.
  - Percobaan kedaluwarsa tidak diverifikasi normal dan tidak mengurangi piutang.
  - Pembayaran ulang membuat percobaan baru, bukan pesanan baru, dan riwayat lama tetap ada.
  - Satu percobaan tidak dihitung dua kali.
  - Rekonsiliasi penerimaan dan piutang lulus.
- **Skenario pengujian:**
  - DP + pelunasan; tunai dengan kembalian; transfer diverifikasi tepat waktu.
  - Transfer melewati 1 jam, verifikasi normal ditolak.
  - Pembukaan kembali oleh Owner berhasil, oleh Admin/Karyawan ditolak.
  - Pembayaran ulang setelah kedaluwarsa; jendela baru sesuai keputusan Owner.
  - Dua percobaan berhasil pada satu pesanan; total tidak melebihi tagihan.
  - Dana percobaan kedaluwarsa yang diterima mengikuti keputusan Owner.
  - Pembayaran kedaluwarsa tidak membatalkan pesanan otomatis.
- **Risiko:**
  - Cabang `feature/payment-integrity` memiliki perbaikan, tetapi juga membatalkan penyederhanaan status; tidak boleh dimerge tanpa evaluasi.
  - Backfill `amount_applied` tanpa bukti dapat mengubah nominal.
  - Identitas percobaan historis tidak dapat direkonstruksi.
  - Database lokal kosong dan SQLite tidak tersedia.
- **Kompleksitas:** **tinggi**.

---

## Tahap 2 — Pelanggan dan Data Master

- **Tujuan:** menyediakan identitas pelanggan dan master pendukung yang stabil untuk BI.
- **Ruang lingkup:**
  - Master pelanggan dan `customer_id` pada pesanan.
  - Pemetaan pelanggan historis berdasarkan nomor telepon sebagai kandidat + review Owner/Admin.
  - Tandai data ambigu; jangan gabungkan otomatis.
  - Master kategori pengeluaran.
  - Master wilayah lokal: kecamatan, kota/kabupaten, kode, induk, sumber resmi, versi data.
- **Dependensi:**
  - Tahap 0.
  - Persetujuan P-14 dan P-15.
  - Keputusan Q-26/Q-27 sudah final.
- **File/modul yang kemungkinan terdampak:**
  - model dan migrasi `Customer`, `KategoriPengeluaran`, `Wilayah`
  - `backend/app/Models/Pesanan.php`
  - endpoint CRUD pelanggan/kategori/wilayah
  - antarmuka review pemetaan pada dashboard
  - seeder master wilayah/kategori
  - test review pemetaan
- **Definition of Done:**
  - Pesanan baru memiliki `customer_id`.
  - Kandidat historis memiliki status review, pelaku, alasan, dan waktu.
  - Data ambigu tidak digabung otomatis.
  - Master kategori dan wilayah memiliki sumber/versi yang jelas.
- **Skenario pengujian:**
  - Nomor telepon sama + nama berbeda → kandidat ambigu, tidak digabung.
  - Nama sama + nomor berbeda → kandidat ambigu, tidak digabung.
  - Pemetaan disetujui → KPI mulai memakai `customer_id`.
  - Master wilayah diperbarui → versi lama masih dapat diidentifikasi.
- **Risiko:**
  - Pelanggan berbeda digabung atau pelanggan sama terhitung dua kali.
  - Master wilayah kedaluwarsa.
  - Review historis dilewati demi kecepatan.
- **Kompleksitas:** **tinggi**.

---

## Tahap 3 — Status Pesanan, Refund, dan Audit Trail

- **Tujuan:** memastikan status, refund, void, dan jejak audit konsisten sebelum dipakai laporan.
- **Ruang lingkup:**
  - Penyelarasan status Menunggu → Diproses → Finishing → Selesai (Q-04).
  - Sub-status `siap_diambil` (Q-05).
  - Validasi pembatalan hanya saat Menunggu (Q-06).
  - Refund dengan batas nominal pembayaran berhasil yang diterima (Q-07, Q-16).
  - Soft delete/void dengan alasan, pelaku, waktu, dan laporan audit terpisah (Q-21, Q-28).
  - Histori kurir tetap tersedia saat user dihapus (Q-20).
  - Konfirmasi selesai oleh kurir/petugas outlet (Q-23).
- **Dependensi:**
  - Tahap 1 untuk refund dan percobaan pembayaran.
  - Tahap 2 untuk atribut pelanggan/wilayah.
  - Persetujuan P-02, P-03, P-04, P-05, P-12, P-16, P-18.
- **File/modul yang kemungkinan terdampak:**
  - `backend/app/Http/Controllers/Api/V1/OrderController.php`
  - `backend/app/Http/Controllers/Api/V1/DeliveryTaskController.php`
  - model/migrasi refund, audit trail, user soft delete
  - `backend/routes/api.php`
  - migrasi status `2026_11_28_000001_simplify_order_statuses`
  - filter void pada query dashboard
- **Definition of Done:**
  - Transisi status ditolak jika tidak valid.
  - Refund ≤ pembayaran berhasil diterima dan tidak masuk pendapatan.
  - Pesanan batal memiliki piutang 0.
  - Void tersimpan dan tidak masuk KPI aktif, tetapi muncul di laporan audit.
  - Waktu dan pelaku konfirmasi selesai tersedia.
  - Riwayat kurir tidak hilang saat user dihapus.
- **Skenario pengujian:**
  - Batal saat Menunggu berhasil; batal setelah Diproses ditolak.
  - Refund DP, refund lunas, refund tanpa pembayaran.
  - Void pesanan/pembayaran/pengeluaran → tidak di KPI aktif, tampil di audit.
  - Sub-status `siap_diambil` tetap teragregasi dalam Finishing.
  - Konfirmasi selesai oleh kurir dan petugas outlet.
  - Kurir dihapus → histori tugas tetap terbaca.
- **Risiko:**
  - Migration status belum diterapkan dan enum lokal belum memiliki `finishing`.
  - Hard delete menghilangkan jejak.
  - Refund melebihi uang yang diterima.
- **Kompleksitas:** **tinggi**.

---

## Tahap 4 — Pengeluaran dan Diskon

- **Tujuan:** menghasilkan total pengeluaran dan diskon yang dapat direkonsiliasi ke transaksi sumber.
- **Ruang lingkup:**
  - Pengeluaran otomatis dari transaksi yang memiliki nominal aktual.
  - Form pengeluaran manual untuk biaya tanpa nominal sistem.
  - Referensi `source_type`/`source_id`, `is_automatic`, dan anti-duplikasi.
  - Status pengeluaran independen dari status transaksi sumber (Q-12.5).
  - Biaya belum benar-benar dikeluarkan → pengeluaran dapat dibatalkan.
  - Biaya sudah benar-benar dikeluarkan dan tidak dapat dikembalikan → pengeluaran tetap `berlaku`, nominal aktual masuk laporan.
  - Riwayat status transaksi sumber dan status pengeluaran tetap tersedia dan tertaut.
  - Alokasi diskon proporsional per baris layanan + distribusi sisa pembulatan (Q-14, Q-15, Q-29).
- **Dependensi:**
  - Tahap 2 (master kategori).
  - Tahap 3 (status sumber dan audit).
  - Tahap 1/2 untuk baris layanan dan nominal transaksi.
  - P-13 dan P-07 telah disetujui sebagai dasar revisi PRD; persetujuan Owner untuk memulai Tahap 4 wajib diperoleh.
  - Detail Q-12.5 final: `finance.manage` menetapkan biaya benar-benar dikeluarkan, bukti wajib, dan biaya tidak dapat dikembalikan tetap `berlaku`.
- **File/modul yang kemungkinan terdampak:**
  - `backend/app/Http/Controllers/Api/V1/PengeluaranController.php`
  - `backend/app/Models/Pengeluaran.php`, model `AntarJemput`, `OrderItem`
  - migrasi biaya aktual, status pengeluaran, dan kunci unik sumber
  - kalkulator diskon pada order
  - `backend/routes/api.php`
  - test pengeluaran dan alokasi diskon
- **Definition of Done:**
  - Pengeluaran otomatis dibuat saat kurir menyelesaikan tugas bila nominal aktual tersedia.
  - Duplikasi sumber + komponen ditolak.
  - Status pengeluaran tidak berubah otomatis hanya karena status sumber berubah.
  - Biaya aktual transaksi batal tetap dihitung bila sudah dikeluarkan dan tidak dapat dikembalikan.
  - `SUM(alokasi diskon baris) = diskon pesanan` tanpa selisih.
- **Skenario pengujian:**
  - Tugas batal sebelum biaya dikeluarkan → pengeluaran dibatalkan + audit.
  - Tugas batal setelah biaya dikeluarkan → pengeluaran tetap `berlaku` + masuk laporan.
  - Bukti biaya tidak jelas → dikarantina, tidak ditebak.
  - Dua pengeluaran dari sumber yang sama → yang kedua ditolak.
  - Diskon persen/nominal pada banyak baris dengan sisa pembulatan.
- **Risiko:**
  - Aturan lama “semua pengeluaran otomatis ikut dibatalkan” masih dipakai.
  - Biaya aktual understate atau pengeluaran dobel dengan manual.
  - Algoritma sisa pembulatan berbeda Rp1.
- **Kompleksitas:** **tinggi**.

---

## Tahap 5 — Integritas Data Operasional dan Logistik

- **Tujuan:** menyelaraskan data produksi dan logistik agar KPI operasional tidak dihitung dari status yang belum diperbarui.
- **Ruang lingkup:**
  - Pembaruan `proses_laundry` dan histori status.
  - Wilayah kecamatan/kota-kabupaten pada tugas antar-jemput.
  - Integrasi permintaan pickup dengan pesanan setelah pemeriksaan outlet.
  - Konfirmasi penyelesaian sesuai Q-23.
  - KPI operasional dan logistik.
- **Dependensi:**
  - Tahap 2 (wilayah), Tahap 3 (status/konfirmasi), Tahap 4 (biaya logistik).
  - Persetujuan P-15, P-18, P-03.
- **File/modul yang kemungkinan terdampak:**
  - `backend/app/Http/Controllers/Api/V1/DeliveryTaskController.php`
  - model `AntarJemput`, `Pesanan`, status history
  - `landingpage/server/api/delivery-requests.post.ts` — **perubahan pre-existing harus dibaca/dilindungi, tidak ditimpa**
  - `dashboard/src/views/Reports/Index.vue` untuk KPI operasional
  - test alur pickup dan status
- **Definition of Done:**
  - Permintaan pickup tidak otomatis menjadi pesanan.
  - Pesanan dibuat setelah pakaian tiba dan diperiksa.
  - `proses_laundry` memiliki histori perubahan.
  - Wilayah tugas tersimpan sebagai relasi master, bukan teks bebas saja.
  - Konfirmasi selesai memiliki pelaku dan waktu.
- **Skenario pengujian:**
  - Pickup dibuat tanpa pesanan; belum masuk KPI pesanan.
  - Pickup ditautkan setelah pemeriksaan outlet.
  - Penjemputan dan pengantaran memakai kurir berbeda.
  - Alamat tak terpetakan ditandai, bukan ditebak.
  - Status produksi dan status tugas logistik tampil terpisah.
- **Risiko:**
  - File `landingpage/server/api/delivery-requests.post.ts` sudah dimodifikasi sebelum tugas ini.
  - Status produksi tertinggal dari status logistik.
  - Histori kurir hilang.
- **Kompleksitas:** **tinggi**.

---

## Tahap 6 — Data Mart dan KPI BI

- **Tujuan:** menyediakan satu lapisan perhitungan untuk seluruh KPI sebelum ditampilkan.
- **Ruang lingkup:**
  - Definisi sumber data per KPI.
  - Query KPI sesuai katalog spesifikasi (termasuk F-08, F-13, F-18–F-21, QD-17–QD-20).
  - Rekonsiliasi keuangan: penerimaan `amount_applied`, refund, pengeluaran, piutang.
  - Analisis layanan, pelanggan, Cohort, logistik, dan tren operasional.
  - Filter void global dan jendela percobaan pembayaran.
- **Dependensi:**
  - Tahap 1 s.d. 5 dinyatakan valid.
  - Persetujuan P-06, P-08, P-09, P-17.
  - Tidak boleh menutup data buruk dengan query/aggregasi.
- **File/modul yang kemungkinan terdampak:**
  - `backend/app/Http/Controllers/Api/V1/DashboardController.php`
  - lapisan query/repository KPI baru
  - definisi KPI pada `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`
  - query export yang kelak dipakai bersama Tahap 7
  - test rekonsiliasi KPI
- **Definition of Done:**
  - Satu definisi sumber untuk setiap KPI.
  - Ringkasan = rincian = transaksi sumber.
  - `amount_applied` menjadi dasar penerimaan; `jumlah_bayar` tidak dipakai pada KPI keuangan.
  - Data void tidak masuk KPI aktif.
  - Percobaan kedaluwarsa tidak menambah pendapatan; biaya transaksi batal yang tidak dapat dikembalikan tetap masuk pengeluaran.
  - Kohort hanya memakai `customer_id` tervalidasi.
- **Skenario pengujian:**
  - Rekonsiliasi harian/mingguan/bulanan/tahunan.
  - Drill-down sama dengan ringkasan.
  - Perbandingan periode dengan zona waktu `Asia/Jakarta`.
  - Uji double count percobaan pembayaran.
  - Uji biaya aktual transaksi batal dan status pengeluaran.
  - Uji filter void pada semua KPI.
- **Risiko:**
  - Dashboard dibangun sebelum sumber valid.
  - KPI keuangan tetap memakai `jumlah_bayar`.
  - Periode dan metadata berbeda antarhalaman.
- **Kompleksitas:** **tinggi**.

---

## Tahap 7 — Dashboard, Laporan, dan Ekspor

- **Tujuan:** menampilkan KPI yang sudah tervalidasi dan memenuhi kebutuhan laporan/ekspor Owner.
- **Ruang lingkup:**
  - Dashboard Owner: pesanan, keuangan, pelanggan, layanan, logistik, diskon, refund, percobaan pembayaran, status pengeluaran, kohort.
  - Filter periode dan perbandingan.
  - Drill-down ke rincian dan transaksi sumber.
  - Laporan harian, mingguan, bulanan, tahunan, dan rentang khusus.
  - Ekspor PDF dan Excel.
  - Laporan audit void, laporan percobaan pembayaran, dan laporan status pengeluaran.
- **Dependensi:**
  - Tahap 6.
  - Persetujuan P-06, P-09, P-10, P-16.
- **File/modul yang kemungkinan terdampak:**
  - `dashboard/src/views/Reports/Index.vue`
  - `dashboard/src/components/main/dashboard/laundry/OwnerInsights.vue`
  - `backend/app/Http/Controllers/Api/V1/DashboardController.php`
  - endpoint laporan dan ekspor
  - layanan PDF/Excel dan permission seeder
  - test UI/API ekspor dan hak akses
- **Definition of Done:**
  - Label “Selisih Pendapatan dan Pengeluaran” dipakai konsisten, bukan “Laba Bersih”.
  - Angka dashboard = laporan = drill-down = PDF = Excel.
  - Semua laporan dapat diekspor pada semua periode.
  - Karyawan/Kurir tidak melihat laporan keuangan.
  - Tidak ada ranking atau skor individu.
- **Skenario pengujian:**
  - Ekspor PDF dan Excel untuk periode yang sama.
  - Drill-down dari kartu KPI ke percobaan pembayaran dan pengeluaran.
  - Tautan laporan audit void.
  - Role Owner/Admin/Karyawan/Kurir.
  - Perbandingan harian, mingguan, bulanan, tahunan.
- **Risiko:**
  - Library Excel belum tersedia; PDF sudah ada tetapi belum terpakai untuk laporan lengkap.
  - Ekspor memakai query berbeda dari dashboard.
  - Kebocoran data ke role tidak berhak.
- **Kompleksitas:** **tinggi**.

---

## Tahap 8 — Validasi dan Deployment

- **Tujuan:** memastikan sistem siap dipakai Owner tanpa merusak data development/production.
- **Ruang lingkup:**
  - Pengujian integrasi end-to-end.
  - Pengujian akurasi KPI dan rekonsiliasi ke transaksi sumber.
  - Validasi data historis hasil backfill.
  - Pengujian performa laporan.
  - UAT Owner.
  - Persiapan deployment dan rollback.
- **Dependensi:**
  - Tahap 0 s.d. 7.
  - P-01 s.d. P-18 dan detail lanjutan Q-09.5/Q-12.5 telah final/disetujui; persetujuan Owner untuk memulai Tahap 8 dan deployment wajib diperoleh.
  - Backfill tervalidasi dan disetujui.
- **File/modul yang kemungkinan terdampak:**
  - seluruh test suite backend/frontend
  - skrip backfill pada tugas terpisah
  - checklist deployment dan rollback
  - dokumentasi pengguna
  - konfigurasi lingkungan uji (pada tugas terpisah, bukan sekarang)
- **Definition of Done:**
  - UAT diterima Owner.
  - Tidak ada blocker kritis.
  - Semua rekonsiliasi lulus.
  - Backfill memiliki log, bukti, dan persetujuan.
  - Rollback dapat dijalankan.
  - Tidak ada perubahan produksi sebelum persetujuan deployment.
- **Skenario pengujian:**
  - End-to-end: pesanan → pembayaran ulang → verifikasi → status → pengeluaran → KPI → laporan.
  - Rekonsiliasi penuh per periode.
  - Uji performa laporan rentang besar.
  - Uji rollback migrasi/backfill pada salinan data.
  - UAT sign-off Owner.
- **Risiko:**
  - Database development/production berubah tanpa backup.
  - Backfill dijalankan tanpa bukti.
  - Test MySQL menyentuh database yang dipakai.
  - Persetujuan implementasi/deployment Owner belum diperoleh sehingga UAT tidak dimulai.
- **Kompleksitas:** **tinggi**.

---

## 3. Ringkasan Kompleksitas

| Tahap | Kompleksitas | Alasan singkat |
|---|---|---|
| 0 | sedang | Audit lintas dokumen, git, dan database; tanpa perubahan aplikasi |
| 1 | tinggi | Menyentuh inti transaksi, pembayaran, percobaan, dan rekonsiliasi |
| 2 | tinggi | Master baru + pemetaan historis yang harus ditinjau |
| 3 | tinggi | Status, refund, void, audit, dan perubahan kewenangan |
| 4 | tinggi | Mesin pengeluaran, status independen, Q-12.5, dan algoritma diskon |
| 5 | tinggi | Integrasi pickup, status produksi, dan wilayah |
| 6 | tinggi | Satu lapisan KPI untuk semua domain dengan rekonsiliasi |
| 7 | tinggi | Dashboard, laporan, ekspor, drill-down, dan kontrol akses |
| 8 | tinggi | Validasi menyeluruh, backfill, UAT, dan deployment |

---

## 4. Audit Kelayakan Roadmap

| Kriteria | Status | Bukti pada roadmap |
|---|---|---|
| BI tidak diimplementasikan sebelum integritas sumber siap | **Lulus** | Tahap 6 bergantung pada Tahap 1–5; Tahap 7 bergantung pada Tahap 6 |
| Dashboard bukan solusi data belum valid | **Lulus** | Tahap 0 dan 6 menolak penggunaan dashboard sebagai penutup data buruk |
| Transaksi, pembayaran, refund, pengeluaran, piutang dipisahkan | **Lulus** | Tahap 1, 3, dan 4 memisahkan domain; Tahap 6 merekonsiliasikan secara terpisah |
| `amount_applied` sebagai dasar BI | **Lulus** | Tahap 1 dan DoD Tahap 6 |
| Data void tidak masuk KPI aktif | **Lulus** | Tahap 3 dan filter global Tahap 6/7 |
| Audit trail dipertahankan | **Lulus** | Tahap 3, 4, dan laporan audit Tahap 7 |
| Semua total dapat direkonsiliasi | **Lulus** | DoD Tahap 6 dan uji Tahap 7/8 |
| Strategi pengujian aman | **Lulus** | Bagian 5 di bawah dan `BI_IMPLEMENTATION_READINESS.md` Bagian 7 |
| Prosedur backfill tervalidasi sebelum eksekusi | **Lulus** | Bagian 6 di bawah |
| Tidak ada estimasi waktu tanpa dasar | **Lulus** | Hanya kompleksitas; estimasi waktu dinyatakan belum dapat diestimasi |
| Kriteria persetujuan antar tahap | **Lulus** | Bagian 1.1 mencantumkan bukti minimal dan persetujuan sebelum tahap berikutnya |

---

## 5. Strategi Pengujian Aman

1. **Tidak menjalankan pengujian pada database produksi.**
2. Gunakan database disposable/salinan untuk migrasi, backfill kering (*dry-run*), dan pengujian integrasi.
3. Sebelum eksekusi apa pun, simpan skema dan snapshot data yang dapat dikembalikan.
4. Konfigurasi test saat ini memakai SQLite `:memory:`, tetapi driver SQLite tidak tersedia; jalankan test MySQL hanya pada database uji terisolasi.
5. Jangan mengubah `phpunit.xml`, koneksi database, atau konfigurasi aplikasi pada tugas dokumentasi ini.
6. Uji migrasi status hanya setelah langkah baseline Tahap 0 selesai dan migrasi dicatat pada lingkungan uji.
7. Backfill selalu melalui urutan: inventarisasi → bukti → pemetaan → dry-run → rekonsiliasi → persetujuan Owner → eksekusi transaksional → validasi pasca-eksekusi.
8. Jangan memakai data produksi tanpa anonimisasi pada pengujian UI/API.
9. Uji hak akses secara server-side, bukan hanya menyembunyikan tombol di UI.
10. Uji unit, feature, integrasi, KPI, integritas pembayaran/pengeluaran, ekspor PDF/Excel, dan UAT Owner mengikuti daftar kasus pada `BI_IMPLEMENTATION_READINESS.md` Bagian 7.
11. Jika salah satu prasyarat tidak terpenuhi, tahap dinyatakan **belum selesai** dan tidak dilanjutkan.

---

## 6. Strategi Backfill Tervalidasi

### 6.1 Prinsip

- Periksa sebelum mengisi.
- Jangan mengasumsikan `jumlah_bayar = amount_applied`.
- Jangan mengubah nominal tanpa bukti.
- Jangan menggabungkan pelanggan tanpa tinjauan.
- Jangan merekonstruksi percobaan pembayaran tanpa bukti.
- Jangan membatalkan pengeluaran hanya karena transaksi sumber batal.
- Setiap perubahan dapat di-rollback dan diaudit.
- Owner menyetujui hasil dry-run sebelum eksekusi.

### 6.2 Urutan Backfill

| Domain | Langkah khusus | Penentu selesai |
|---|---|---|
| Pembayaran | inventarisasi status, `amount_applied`, kembalian, percobaan kedaluwarsa/ulang | tidak ada penerimaan tanpa bukti; tidak ada double count |
| Pelanggan | normalisasi telepon, kandidat, review ambigu | status review tersimpan; ambigu tidak digabung |
| Wilayah | muat master resmi berversi, petakan alamat | cakupan terpetakan/tidak terpetakan dilaporkan |
| Pengeluaran | nominal aktual, sumber, status independen, bukti biaya transaksi batal | duplikasi ditolak; biaya aktual batal tetap tercatat bila tidak dapat dikembalikan |
| Diskon | alokasi ulang per baris dengan sisa pembulatan | total alokasi = diskon pesanan |

### 6.3 Perlakuan Khusus Q-09.5 dan Q-12.5

- **Q-09.5:** percobaan kedaluwarsa tidak diubah menjadi penerimaan; jangan membuat `id_percobaan`/`parent_attempt_id` tanpa bukti; jendela ulang 1 jam dimulai sejak percobaan baru dibuat dan dana kedaluwarsa yang diterima default refund; pembukaan kembali hanya dengan persetujuan Owner.
- **Q-12.5:** status pengeluaran tidak mengikuti status sumber secara otomatis; biaya yang sudah benar-benar dikeluarkan dan tidak dapat dikembalikan tetap `berlaku` dan masuk laporan; data tanpa bukti dikarantina, tidak ditebak.

---

## 7. Status Persetujuan Owner dan Catatan Teknis

| Topik | Dampak pada roadmap | Status |
|---|---|---|
| P-01 s.d. P-18 | Mengunci dasar penyelarasan PRD sebelum implementasi tahap terkait | **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah |
| Q-09.5-01 titik awal jendela 1 jam pembayaran ulang | Mengunci validasi status pending/kedaluwarsa pada Tahap 1 dan pengujian Tahap 6/8 | **Final** — jendela dimulai sejak percobaan baru dibuat |
| Q-09.5-02 perlakuan dana percobaan kedaluwarsa | Mengunci alur refund/pembukaan kembali dan pelaporan kas | **Final** — default refund; pembukaan kembali hanya dengan persetujuan Owner |
| Q-12.5-01 penentu biaya benar-benar dikeluarkan | Mengunci otorisasi status pengeluaran pada Tahap 4 | **Final** — Owner/Admin dengan `finance.manage`; Karyawan/Kurir hanya melaporkan |
| Q-12.5-02 bukti biaya | Mengunci validasi backfill pengeluaran | **Final** — nota, kuitansi, atau bukti transfer wajib dicatat |
| Q-12.5-03 representasi biaya tidak dapat dikembalikan | Mengunci field/status dan laporan Tahap 4/6/7 | **Final** — pengeluaran tetap `berlaku` dengan penanda khusus dan referensi sumber batal |

Catatan teknis atas field/relasi yang belum tersedia tercatat di `BI_AUDIT_DECISION_LOG.md`, `PRD_ALIGNMENT_PROPOSAL_v2.0.0.md`, dan `BI_IMPLEMENTATION_READINESS.md` untuk ditinjau Owner. Catatan tersebut tidak menambah keputusan bisnis. Persetujuan implementasi teknis masih diperoleh per tahap sesuai Bagian 1.1.

---

## 8. Penutup

Tahap 0 selesai. Roadmap ini tidak otomatis menyetujui implementasi; setiap tahap memerlukan persetujuan Owner sesuai Bagian 1.1. Implementasi teknis Tahap 1–7 telah dibuat pada permukaan `/api/v2` dan dashboard V2 serta diverifikasi pada `mysql/laundry_phase1_test`; rinciannya ada di `docs/bi/BI_V2_FINAL_REPORT.md`. Pekerjaan berhenti untuk menunggu review Owner: tidak ada backfill historis, deployment produksi, commit, atau push. Setelah Owner menyetujui, Tahap 8 dapat dimulai dengan UAT, dry-run backfill, dan persiapan deployment.
