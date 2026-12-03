# DOKUMEN KEPUTUSAN DAN SPESIFIKASI KEBUTUHAN
## BUSINESS INTELLIGENCE (BI) PEMUDA LAUNDRY

**Versi:** 1.0  
**Tanggal:** 2 Desember 2026  
**Status:** Disetujui sebagai dasar kebutuhan implementasi  
**Pemilik Keputusan:** Owner Pemuda Laundry

> **Keterangan dokumen:** Dokumen ini merupakan keputusan dan kebutuhan BI terbaru yang telah disetujui Owner. Dokumen ini menjadi acuan terbaru untuk analisis dan implementasi BI, tanpa menimpa dokumen BI existing.

---

## 1. Tujuan Dokumen

Dokumen ini menjadi acuan pengembangan, integrasi, dan pengujian sistem Business Intelligence (BI) Pemuda Laundry.

BI dirancang untuk membantu Owner:
- Memantau kondisi keuangan usaha.
- Mengetahui pendapatan, pengeluaran, dan laba secara konsisten.
- Mengendalikan anggaran operasional.
- Menetapkan serta mengevaluasi target keuangan.
- Memantau arus kas dan kewajiban.
- Mengidentifikasi anomali serta risiko keuangan.
- Mengevaluasi performa layanan laundry.
- Mengambil keputusan berdasarkan data operasional dan keuangan yang dapat dipertanggungjawabkan.

Dokumen ini menggabungkan keputusan rapat A1–A8 dengan prinsip keuangan dan kebijakan BI yang telah disetujui sebelumnya.

## 2. Arah dan Prinsip Sistem

### 2.1 Arah Pengembangan

Owner menyetujui pendekatan **Integrated Business Intelligence dengan prioritas pada Financial Control dan Profit**.

BI bukan sekadar halaman visualisasi statistik, melainkan sistem pengelolaan dan analisis informasi bisnis yang terintegrasi dengan Operational Core Pemuda Laundry.

### 2.2 Prinsip Utama

1. Satu sumber data operasional.
2. Satu sumber pencatatan keuangan yang konsisten.
3. Perhitungan BI menggunakan aturan bisnis yang terpusat.
4. Tidak boleh terjadi pencatatan ganda atas transaksi yang sama.
5. Setiap perubahan data finansial harus dapat ditelusuri.
6. Hak melihat data dan hak melakukan tindakan finansial harus dipisahkan.
7. Ketidaksesuaian data harus ditampilkan, bukan disembunyikan atau diperbaiki otomatis tanpa pemeriksaan.
8. Data historis tidak boleh direkayasa untuk menghasilkan laporan yang terlihat seimbang.

## 3. Arsitektur BI

Pengembangan menggunakan pendekatan Modular Monolith di dalam aplikasi Laravel dan MariaDB yang sudah berjalan.

### 3.1 Komponen Arsitektur

**A. Operational Core**

Mengelola:
- Pesanan.
- Layanan laundry.
- Pelanggan.
- Pembayaran.
- Refund.
- Pengiriman dan penjemputan.
- Status penyelesaian pesanan.

**B. Finance Integration**

Bertanggung jawab atas:
- Integrasi transaksi operasional dengan keuangan.
- Validasi transaksi.
- Pencegahan pencatatan ganda melalui idempotensi.
- Referensi sumber transaksi.
- Pencatatan audit.
- Penanganan kegagalan integrasi.

**C. Financial Data Layer**

Mengelola:
- Kas masuk.
- Kas keluar.
- Akun kas.
- Saldo awal.
- Pendapatan.
- Pengeluaran.
- Piutang.
- Uang muka pelanggan.
- Kewajiban refund.
- Transfer antar akun.
- Penyesuaian transaksi.

**D. BI Calculation & Analytics Engine**

Mengelola:
- Perhitungan keuangan.
- Rekonsiliasi.
- KPI.
- Perbandingan periode.
- Analisis tren.
- Validasi kualitas data.
- Deteksi anomali.

**E. BI Application**

Menyediakan antarmuka Owner dan Admin sesuai kebijakan akses.

### 3.2 Teknologi

- Backend: Laravel.
- Database: MariaDB.
- Dashboard: Vue.js dan Vite.
- Landing page: Nuxt.
- Autentikasi: Laravel Sanctum.
- Hak akses: Spatie Permission.
- Audit: mekanisme pencatatan perubahan dan aktivitas finansial.

Tidak diperlukan microservices, data warehouse, atau infrastruktur tambahan pada tahap ini.

## 4. Struktur Menu BI

BI memiliki enam menu utama:

1. Dashboard Keuangan.
2. Pendapatan.
3. Pengeluaran.
4. Laba Rugi.
5. Arus Kas.
6. Laporan.

Keenam menu harus terintegrasi dan tersedia pada saat BI resmi digunakan.

Tahapan pengembangan boleh dilakukan bertahap, tetapi tidak boleh diartikan sebagai persetujuan untuk merilis BI dengan sebagian menu utama yang belum siap.

## 5. Ketentuan Perhitungan Keuangan

### 5.1 Pendapatan Jasa

Pendapatan jasa laundry diakui ketika pesanan berstatus selesai.

Nilai pendapatan menggunakan nilai final setelah diskon, bukan subtotal kotor sebelum diskon.

### 5.2 Refund

Refund mengurangi Pendapatan Bersih hanya ketika pembayaran refund benar-benar dilakukan.

- Refund disetujui tetapi belum dibayar: dicatat sebagai kewajiban refund.
- Refund telah dibayar: dicatat sebagai pengeluaran kas dan pengurang Pendapatan Bersih.
- Tanggal pengakuan pengurang pendapatan menggunakan `paid_at`.

Rumus:

**Pendapatan Bersih = Pendapatan Jasa - Refund Dibayar**

### 5.3 Pengeluaran

Pengeluaran diakui sebagai beban ketika biaya valid terjadi, meskipun belum dibayar.

Arus kas keluar hanya dicatat ketika pembayaran benar-benar dilakukan.

Pembayaran sebagian hanya mengurangi kas sebesar jumlah yang telah dibayarkan dan tidak boleh menciptakan beban baru.

### 5.4 Laba Bersih

**Laba Bersih = Pendapatan Bersih - Beban Usaha**

Margin laba bersih:

**Margin = Laba Bersih / Pendapatan Bersih × 100%**

Jika Pendapatan Bersih bernilai nol, margin ditampilkan sebagai N/A.

### 5.5 Uang Muka Pelanggan

DP untuk pesanan yang belum selesai merupakan kewajiban Uang Muka Pelanggan, bukan pendapatan jasa.

Ketika pesanan selesai:
- Uang muka diperhitungkan terhadap pendapatan dan piutang.
- Penerimaan kas DP tetap dicatat pada saat uang diterima.

Jika pesanan dibatalkan, penyelesaian uang muka atau refund mengikuti transaksi aktual.

### 5.6 Piutang

Piutang merupakan sisa pembayaran yang belum dilunasi setelah pesanan selesai.

Pengelompokan umur piutang:
- 0–7 hari.
- 8–30 hari.
- Lebih dari 30 hari.

Perhitungan umur dimulai dari tanggal pesanan selesai.

### 5.7 Arus Kas

Saldo kas:

**Saldo Akhir = Saldo Awal + Kas Masuk - Kas Keluar + Transfer Masuk - Transfer Keluar**

Transfer antar akun tidak dihitung sebagai pendapatan atau pengeluaran usaha.

Modal Owner dan pinjaman merupakan kas masuk, tetapi bukan pendapatan dalam laporan laba rugi.

### 5.8 Biaya Antar-Jemput

Layanan penjemputan dan pengantaran kepada pelanggan saat ini tidak dikenakan biaya.

Biaya aktual kurir yang tercatat pada `antar_jemput.biaya_aktual` diperlakukan sebagai beban operasional, bukan pendapatan pelanggan.

### 5.9 Koreksi Transaksi

Koreksi pesanan selesai dilakukan menggunakan mekanisme penyesuaian nilai selisih (delta adjustment).

Koreksi tidak dilakukan dengan membuat ulang transaksi pesanan.

Koreksi periode sebelumnya dicatat pada periode koreksi dengan tetap mempertahankan referensi periode sumber.

### 5.10 Saldo Awal dan Data Historis

Saldo awal:
- Dimasukkan manual oleh Owner.
- Berdasarkan saldo aktual yang telah diverifikasi.
- Ditentukan per akun kas.
- Memiliki tanggal efektif dan jejak audit.

Tanggal pembayaran historis yang tidak memiliki bukti memadai tidak boleh diasumsikan.

Data tersebut harus ditandai belum terverifikasi dan tidak boleh digunakan sebagai tanggal arus kas aktual.

## 6. Spesifikasi Fitur Tambahan A1–A8

### A1. Budgeting / Anggaran Operasional

**Keputusan Owner: Opsi A — Disetujui.**

Fitur wajib:
- Anggaran bulanan per kategori pengeluaran.
- Perhitungan realisasi otomatis berdasarkan transaksi BI.
- Tampilan anggaran, realisasi, persentase penggunaan, dan sisa anggaran.
- Peringatan ketika anggaran mendekati atau melewati batas.
- Riwayat perubahan anggaran.
- Audit atas perubahan anggaran.

Anggaran merupakan alat pengendalian dan peringatan, bukan pembatas transaksi.

Transaksi tetap dapat dilakukan meskipun anggaran telah terlampaui.

### A2. Target Pendapatan dan Profit

**Keputusan Owner: Opsi A — Disetujui.**

Fitur wajib:
- Target bulanan Pendapatan Jasa.
- Target bulanan Pendapatan Bersih.
- Target bulanan Laba Bersih.
- Pengaturan target oleh Owner.
- Perhitungan realisasi otomatis.
- Persentase pencapaian.
- Perbandingan target dengan realisasi.
- Tren pencapaian bulanan.
- Peringatan apabila pencapaian tertinggal dari progres yang diharapkan.
- Audit perubahan target.

Target hanya digunakan untuk perencanaan dan evaluasi. Target tidak boleh mengubah harga, transaksi, atau anggaran secara otomatis.

### A3. Financial Alerts

**Keputusan Owner: Opsi A — Disetujui.**

Sistem harus dapat menghasilkan peringatan untuk:
- Saldo kas rendah.
- Anggaran mendekati batas.
- Anggaran terlampaui.
- Piutang jatuh tempo atau menua.
- Refund yang disetujui tetapi belum dibayar.
- Pengeluaran tidak biasa.
- Target keuangan tertinggal.
- Selisih rekonsiliasi.
- Transaksi bermasalah atau belum lengkap.

Fitur notifikasi:
- Pusat notifikasi Owner.
- Kategori dan tingkat prioritas.
- Riwayat notifikasi.
- Status sudah dibaca dan belum dibaca.
- Referensi menuju sumber masalah.
- Ambang batas yang dapat dikonfigurasi.
- Pemicu otomatis.
- Mekanisme eskalasi.

Peringatan tidak boleh melakukan keputusan finansial secara otomatis. Pemeriksaan dan tindakan tetap dilakukan oleh pihak yang berwenang.

### A4. Rekonsiliasi Berkala

**Keputusan Owner: Opsi A — Disetujui.**

Jadwal rekonsiliasi:
- Kas tunai: harian.
- Rekening bank: mingguan.
- E-wallet: mingguan.
- Rekonsiliasi keseluruhan: bulanan.

Owner dapat melakukan rekonsiliasi kapan saja.

Fitur wajib:
- Input saldo aktual.
- Perbandingan saldo aktual dengan saldo sistem.
- Deteksi selisih.
- Pencatatan selisih.
- Riwayat rekonsiliasi.
- Catatan alasan.
- Lampiran bukti.
- Status penyelesaian.
- Penyelesaian melalui prosedur koreksi yang diaudit.

Selisih tidak boleh otomatis mengubah saldo sistem.

### A5. Persetujuan Pengeluaran

**Keputusan Owner: Opsi A — Disetujui.**

Persetujuan didasarkan pada:
- Ambang nominal yang dapat dikonfigurasi.
- Kategori pengeluaran sensitif.
- Kewenangan pengguna.

Admin yang memiliki permission dapat mencatat pengeluaran rutin atau bernilai kecil.

Pengeluaran besar atau kategori sensitif harus diajukan dan disetujui Owner.

Fitur wajib:
- Pengajuan pengeluaran.
- Detail transaksi.
- Bukti pendukung.
- Persetujuan atau penolakan.
- Permintaan revisi.
- Riwayat persetujuan.
- Status pengajuan.
- Konfigurasi ambang batas.
- Notifikasi.

Persetujuan pengeluaran dan pembayaran merupakan dua proses berbeda.

Persetujuan tidak otomatis mengurangi kas. Kas hanya berkurang ketika pembayaran aktual dilakukan.

### A6. Laporan Performa Layanan

**Keputusan Owner: Opsi A — Disetujui.**

Analisis mencakup:
- Jumlah pesanan per layanan.
- Pendapatan per layanan.
- Tren permintaan.
- Perbandingan layanan.
- Rata-rata nilai pesanan.
- Volume kilogram.
- Layanan populer.
- Perbandingan antarperiode.
- Pembatalan pesanan.

Layanan yang dianalisis:
- Cuci Setrika.
- Cuci Kering.
- Cuci Basah.
- Setrika.
- Express 4 Jam.
- Express 1 Hari.
- Reguler.

Analisis profit per layanan hanya boleh dilakukan jika biaya langsung dan metode alokasi biaya bersama telah memiliki dasar perhitungan yang valid.

Tahap awal berfokus pada volume, pendapatan, dan tren.

### A7. Notifikasi dan Ringkasan Berkala

**Keputusan Owner: Opsi A — Disetujui.**

Sistem menyediakan ringkasan:
- Harian.
- Mingguan.
- Bulanan.
- Periode khusus.

Fitur wajib:
- Penjadwalan otomatis.
- Riwayat ringkasan.
- Notifikasi ketika ringkasan tersedia.
- Informasi periode laporan.
- Waktu pembuatan laporan.
- Penanda data belum lengkap atau belum direkonsiliasi.

Kanal awal:
- Dashboard BI.

Pengembangan berikutnya dapat menambahkan:
- Email.
- Telegram.
- WhatsApp.

Kanal tambahan tidak menjadi syarat peluncuran awal.

### A8. Hak Akses Admin terhadap Laporan Keuangan

**Keputusan Owner: Opsi B — Disetujui.**

Semua Admin boleh melihat seluruh laporan keuangan.

Namun, hak melihat laporan tidak memberikan hak otomatis untuk:
- Mengubah transaksi.
- Membuat kas masuk.
- Membuat kas keluar.
- Mengubah kategori.
- Mengelola akun kas.
- Mengubah saldo awal.
- Melakukan koreksi.
- Menyetujui pengeluaran.
- Menyetujui penyesuaian.
- Mengekspor laporan.

Setiap tindakan tetap memerlukan permission tersendiri.

Semua tindakan finansial harus mengikuti audit dan aturan kewenangan yang berlaku.

## 7. Kebijakan Hak Akses dan Audit

### 7.1 Prinsip Hak Akses

- Owner memiliki kewenangan penuh.
- Semua Admin dapat melihat seluruh laporan keuangan.
- Admin tidak memperoleh hak tindakan finansial secara otomatis.
- Hak tindakan diberikan secara granular oleh Owner.
- Karyawan dan kurir tidak memperoleh akses keuangan.

### 7.2 Permission

Permission yang menjadi acuan:

- `bi.finance.dashboard.view`
- `bi.finance.reports.view`
- `bi.finance.transactions.view`
- `bi.finance.cash_in.create`
- `bi.finance.cash_out.create`
- `bi.finance.categories.manage`
- `bi.finance.cash_accounts.manage`
- `bi.finance.opening_balance.create`
- `bi.finance.opening_balance.correct`
- `bi.finance.transfer.create`
- `bi.finance.expense_payment.manage`
- `bi.finance.adjustment.submit`
- `bi.finance.adjustment.approve`
- `bi.export`
- `bi.audit.view`
- `bi.finance.legacy.view`

Ketentuan khusus:
- Owner memiliki akses penuh.
- Admin dapat diberikan permission tindakan secara individual.
- Pembuatan dan koreksi saldo awal hanya untuk Owner.
- Persetujuan penyesuaian hanya untuk Owner.
- Admin tidak boleh menyetujui pengajuannya sendiri.
- Akses fitur BI legacy yang belum memiliki pengganti hanya untuk Owner.
- Ekspor laporan menggunakan permission tersendiri.

### 7.3 Audit

Setiap aktivitas finansial penting harus menyimpan:
- Pengguna yang melakukan tindakan.
- Waktu tindakan.
- Jenis tindakan.
- Data sebelum perubahan.
- Data setelah perubahan.
- Alasan perubahan.
- Status persetujuan.
- Hasil tindakan.
- Referensi transaksi sumber.

Penyesuaian langsung oleh Owner dapat berlaku setelah konfirmasi dan pencatatan audit lengkap.

Pengajuan penyesuaian oleh Admin wajib menunggu keputusan Owner.

## 8. Pengelolaan Akun Kas

Akun kas awal:
1. Tunai.
2. Rekening Bank.
3. E-wallet.

Owner dapat menambahkan akun kas lain jika diperlukan.

Setiap akun memiliki saldo dan riwayat transaksi masing-masing.

Transfer antar akun harus memiliki:
- Akun asal.
- Akun tujuan.
- Nominal.
- Waktu transaksi.
- Referensi transaksi.
- Audit.

Transfer tidak boleh menyebabkan saldo total kas berubah.

## 9. Integrasi dengan BI Legacy

Transisi dilakukan secara bertahap.

Ketentuan:
1. BI legacy tetap tersedia selama BI baru belum tervalidasi.
2. Tidak boleh terjadi double-write antara sistem lama dan baru.
3. Navigasi Owner dialihkan setelah fitur pengganti tervalidasi.
4. Pengalihan dilakukan per fitur.
5. Fitur legacy yang belum memiliki pengganti tetap dibatasi untuk Owner.
6. Cutover mengikuti tanggal efektif yang ditetapkan Owner.

## 10. Hal yang Masih Menunggu Keputusan

### OP-01 — Tanggal Cutover BI

Status: **Pending**

Tanggal efektif peralihan ke pencatatan BI baru belum ditentukan.

Tanggal cutover harus ditetapkan Owner sebelum peralihan operasional.

### OP-02 — Saldo Awal Aktual

Status: **Pending**

Nilai dan tanggal efektif saldo awal setiap akun kas masih menunggu verifikasi data aktual.

Saldo awal tidak boleh diisi dengan nilai perkiraan atau otomatis dibuat nol hanya untuk memenuhi kebutuhan sistem.

Kedua keputusan ini tidak menghalangi pengembangan fitur yang tidak bergantung pada nilai saldo awal atau tanggal cutover.

## 11. Kriteria Penerimaan Implementasi

Implementasi BI dinyatakan siap digunakan setelah memenuhi ketentuan berikut.

### 11.1 Integritas Keuangan
- Tidak ada pencatatan transaksi ganda.
- Perhitungan pendapatan mengikuti status penyelesaian pesanan.
- Refund mengikuti pembayaran aktual.
- DP tidak dihitung sebagai pendapatan sebelum pesanan selesai.
- Pengeluaran dan pembayaran tidak menyebabkan beban tercatat dua kali.
- Modal dan pinjaman tidak masuk ke pendapatan jasa.
- Transfer tidak memengaruhi total kas.
- Koreksi memiliki audit dan referensi sumber.

### 11.2 Kelengkapan Fitur
- Keenam menu Owner tersedia.
- Budgeting berfungsi.
- Target keuangan berfungsi.
- Financial alerts berfungsi.
- Rekonsiliasi berfungsi.
- Persetujuan pengeluaran berfungsi.
- Analisis performa layanan berfungsi.
- Ringkasan berkala berfungsi.
- Hak akses Admin sesuai keputusan A8.

### 11.3 Keamanan dan Audit
- Permission diperiksa pada backend, bukan hanya disembunyikan di frontend.
- Admin dapat melihat laporan keuangan.
- Admin tanpa permission tindakan tidak dapat melakukan tindakan tersebut.
- Tindakan sensitif tercatat dalam audit.
- Admin tidak dapat menyetujui pengajuannya sendiri.
- Fitur legacy mengikuti kebijakan akses.

### 11.4 Pengujian
Pengujian wajib mencakup:
- Unit test perhitungan keuangan.
- Feature test transaksi.
- Integrasi Operational Core dan BI.
- Pengujian idempotensi.
- Pengujian permission.
- Pengujian audit.
- Rekonsiliasi.
- Pengujian alur koreksi.
- Regression test terhadap fitur lama.
- Pengujian seluruh enam menu Owner.
- Uji manual alur bisnis dari awal hingga akhir.

### 11.5 Kesiapan Go-Live
- OP-01 telah diputuskan.
- OP-02 telah diisi berdasarkan data aktual.
- Migrasi database tervalidasi.
- Integrasi transaksi tervalidasi.
- Tidak ada masalah kritis pada pengujian.
- Data historis dan saldo awal telah ditangani sesuai kebijakan.
- Navigasi BI baru siap menggantikan fitur legacy yang telah tervalidasi.

## 12. Status Persetujuan

| Komponen | Status |
|---|---|
| Arah arsitektur BI | Disetujui |
| Prinsip keuangan | Disetujui |
| Enam menu utama | Disetujui |
| A1–A8 | Disetujui |
| Kebijakan akses Admin | Disetujui |
| Kebijakan audit | Disetujui |
| OP-01 Cutover | Pending |
| OP-02 Saldo awal | Pending |

## 13. Penutup

Dokumen ini menjadi dasar kebutuhan pengembangan BI Pemuda Laundry.

Tim implementasi wajib mengikuti keputusan Owner dan ketentuan keuangan yang tercantum di dalamnya.

Jika ditemukan kebutuhan yang mengubah perilaku finansial, hak akses, atau aturan bisnis yang telah disetujui, perubahan harus diajukan untuk mendapatkan keputusan Owner dan didokumentasikan sebelum diterapkan.

**Persetujuan dokumen ini tidak berarti OP-01 dan OP-02 telah diputuskan.**

---

**Disusun untuk:** Owner Pemuda Laundry  
**Dokumen:** Keputusan dan Spesifikasi Kebutuhan BI  
**Versi:** 1.0 — 2 Desember 2026  
**Status:** Acuan implementasi berdasarkan keputusan rapat Owner
