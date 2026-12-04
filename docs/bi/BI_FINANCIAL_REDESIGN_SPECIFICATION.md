| OOD-11 | **Pendapatan Pengantaran:** Biaya antar-jemput yang dibebankan kepada pelanggan dicatat terpisah sebagai Pendapatan Pengantaran. Tetap masuk total pendapatan usaha. Jangan digabung dengan Pendapatan Laundry. Biaya kurir yang dibayar dicatat terpisah sebagai pengeluaran. | 1 Des 2026 | Pemisahan komponen pendapatan. | Final (bersyarat aktif saat ada tagihan pengantaran; lihat OQ-01) |
| OQ-01 | **Antar-jemput gratis:** Antar-jemput tetap gratis bagi pelanggan. Tidak ada biaya penjemputan/pengantaran ditambahkan ke tagihan. `antar_jemput.biaya_aktual` adalah biaya operasional, bukan pendapatan pelanggan. Biaya aktual kurir masuk Beban Usaha (OOD-02). Pendapatan Pengantaran bernilai nol selama tidak ada biaya yang benar-benar ditagihkan. OOD-11 tetap berlaku bersyarat jika di masa depan ada pendapatan pengantaran sah. Jangan menambahkan field biaya pelanggan untuk kondisi bisnis saat ini. Periode historis tidak boleh direkonstruksi dengan menganggap biaya aktual kurir sebagai pendapatan. | 1 Des 2026 | Menyelesaikan konflik PRD/implementasi vs OOD-11. | Final |
| OQ-02 | **Transfer antar-akun:** Ditampilkan sebagai mutasi tersendiri dalam Arus Kas. Tampilkan akun asal, akun tujuan, nominal, tanggal, riwayat. Saldo akun asal berkurang dan akun tujuan bertambah. Transfer tidak dihitung sebagai Kas Masuk atau Kas Keluar. Transfer tidak memengaruhi Pendapatan, Beban, maupun total kas bisnis. | 1 Des 2026 | Kejelasan Arus Kas. | Final |
| OQ-03 | **Koreksi pesanan selesai:** Koreksi menggunakan penyesuaian selisih. Dicatat pada periode koreksi, bukan periode asal. Nilai periode asal tetap. Tidak membatalkan transaksi lama dan membuat pesanan pengganti. Audit trail wajib menyimpan nilai lama, nilai baru, selisih, alasan, waktu, aktor. Dampak terhadap piutang dan pembayaran dicatat melalui transaksi koreksi tersendiri. Formula FD dan TS mencakup koreksi positif maupun negatif. | 1 Des 2026 | Integritas periode dan audit. | Final |
| OQ-04 | **Kategori penerimaan:** Form Kas Masuk harus membedakan Pembayaran pelanggan, Uang muka pelanggan, Modal Owner, Pinjaman, Penerimaan lainnya. Semua hanya masuk Kas Masuk setelah benar-benar diterima. Modal dan pinjaman tidak termasuk pendapatan Laba Rugi. | 1 Des 2026 | Klasifikasi kas masuk. | Final |

### 21.2 Rekomendasi agent (non-final)

| ID | Rekomendasi | Alasan | Status |
|---|---|---|---|
| R-01 | Sumber waktu `selesai`: `riwayat_status_pesanan.tanggal_perubahan` authoritative, fallback `completed_at` lalu `tanggal_selesai`. | Auditability; V2 OrderService menulis ketiganya. | Rekomendasi, verifikasi data historis |
| R-02 | Nilai jasa final kanonik: `pesanan.total_harga` komponen laundry dengan validasi detail/alokasi diskon. | V2 OrderService menetapkan `total_harga=subtotal-diskon`. | Rekomendasi, verifikasi edge case |
| R-03 | Tabel `cash_accounts`, `cash_opening_balances`, ledger mutasi kas, dan `cash_transfers`. | Mendukung OOD-03/04/OQ-02. | Rekomendasi desain |
| R-04 | Tambah `paid_at`, `payment_status`, `paid_amount`/riwayat pembayaran parsial pada pengeluaran. | OOD-06; skema belum ada. | Rekomendasi desain |
| R-05 | Representasikan uang muka sebagai kewajiban/ledger terkait pesanan/pembayaran. | OOD-09. | Rekomendasi desain |
| R-06 | Tabel `order_adjustments`/audit koreksi: entity, periode asal, periode koreksi, before/after/delta, alasan, aktor, dampak piutang/pembayaran. | OQ-03. | Rekomendasi desain |

### 21.3 Pertanyaan terbuka yang masih membutuhkan keputusan Owner

| ID | Pertanyaan | Konteks | Dampak jika tidak diputuskan |
|---|---|---|---|
| - | **Tidak ada pertanyaan bisnis terbuka yang tersisa pada revisi ini.** | OQ-01–OQ-04 sudah diputuskan Owner. Gap yang tersisa adalah desain teknis/implementasi, bukan keputusan bisnis. | - |

# BI Financial Redesign Specification

| Informasi | Detail |
|---|---|
| Judul | BI Financial Redesign Specification |
| Produk | Pemuda Laundry |
| Versi | 1.4.0-draft |
| Tanggal | 1 Desember 2026 (audit koreksi formula v1.4.0-draft; finalisasi OOD-01–OOD-11, OQ-01–OQ-04) |
| Status | Draft finalisasi untuk Owner Review — **BELUM DISETUJUI IMPLEMENTASI / PERSETUJUAN FINAL TETAP OLEH OWNER** |
| Dasar keputusan | OD-01 s.d. OD-09, OOD-01 s.d. OOD-11, dan OQ-01 s.d. OQ-04 disetujui Owner (1 Des 2026) |
| Acuan audit | `docs/bi/BI_AUDIT_DECISION_LOG.md`, `docs/bi/BI_KPI_METADATA_AUDIT.md`, `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`, `docs/bi/BI_OWNER_REVIEW.md` |
| Mode | Analisis dan dokumentasi saja. Tidak ada perubahan kode, database, API, permission, atau deployment. |

---

## 1. Executive Summary

Dokumen ini mendefinisikan spesifikasi redesign BI keuangan Pemuda Laundry menjadi enam menu Owner: **Dashboard Keuangan, Pendapatan, Pengeluaran, Laba Rugi, Arus Kas, dan Laporan**. Spesifikasi ini mengikat keputusan Owner OD-01 sampai OD-08 dan keputusan baru **OD-09 (accrual basis pengakuan pendapatan jasa)**.

### Keputusan Owner baru (OD-09)

**Pendapatan Jasa diakui ketika jasa laundry selesai (accrual basis), bukan ketika pembayaran diterima (cash basis).** Dalam sistem Pemuda Laundry, status pesanan `selesai` diberikan setelah pelanggan menerima pesanan. **Waktu transisi pesanan menjadi `selesai`** adalah dasar tanggal pengakuan pendapatan.

### Masalah utama yang diselesaikan

1. **Semantik keuangan ambigu.** Implementasi lama mencampur pendapatan jasa, uang masuk kas, dan penerimaan bruto. Definisi KPI/report lama yang memakai `amount_applied` sebagai basis pendapatan jasa **bertentangan dengan OD-09** dan harus direvisi.
2. **FL-01 (inkonsistensi actual money).** `ReportDataset::actualMoneyRows()` menghitung pembayaran berhasil tanpa mengecualikan pesanan dibatalkan dan mencampur semantik kas/pendapatan. Perbaikan FL-01 harus selaras dengan OD-09: pendapatan jasa tidak lagi berasal dari baris pembayaran.
3. **Navigasi terlalu teknis.** BI V2 saat ini menampilkan banyak submenu yang tidak sesuai kebutuhan Owner UMKM.
4. **Arus kas belum menjadi laporan first-class.** Data kas masuk/keluar ada sebagian, tetapi belum ada model Saldo Awal/Saldo Akhir dan klasifikasi kas yang eksplisit.
5. **Risiko duplikasi pengeluaran.** Sistem sudah memiliki `is_automatic`, `source_type`, `source_id`, `source_component`, dan QD-09, tetapi perlu aturan integrasi yang tegas di UI dan service.

### Arah solusi

- Menetapkan **kamus rumus keuangan** berbasis accrual untuk pendapatan dan cash basis untuk arus kas.
- Menjadikan **Pendapatan Jasa, Refund Diakui, Pendapatan Bersih, Uang Masuk, Pengeluaran, Laba/Rugi, Piutang, dan Arus Kas** sebagai konsep terpisah.
- Menyederhanakan navigasi Owner menjadi 6 menu, sambil mempertahankan fungsi internal/audit di belakang permission atau area admin teknis.
- Menyelesaikan FL-01 dan drift definisi KPI lama secara desain sebelum implementasi, dengan skenario uji yang membuktikan angka benar.

### Keputusan desain kunci (turunan OD, bukan perubahan OD)

- **Waktu pengakuan pendapatan** menggunakan waktu transisi status menjadi `selesai`. Implementasi harus menggunakan sumber waktu yang paling dapat diaudit (`riwayat_status_pesanan.tanggal_perubahan` untuk transisi ke `selesai`, dengan fallback/validasi ke `completed_at`/`tanggal_selesai` sesuai ketersediaan data). Ini dicatat sebagai gap verifikasi data.
- **Refund Diakui** hanya mengurangi pendapatan jika berkaitan dengan pendapatan jasa yang sebelumnya telah diakui.
- **Arus Kas** tetap cash basis: pembayaran berhasil adalah kas masuk saat diterima/terkonfirmasi aktual; refund dibayar adalah kas keluar saat benar-benar dibayarkan.
- **Laba Rugi** adalah laporan operasional sederhana (bukan akuntansi akrual penuh). Beban usaha memakai pengeluaran berstatus `berlaku` yang diakui pada periode; asumsi ini perlu validasi Owner.


## 2. Final Business Requirements

### 2.1 Keputusan Owner yang mengikat

| ID | Keputusan | Tanggal | Implikasi desain |
|---|---|---|---|
| OD-01 | Pendapatan Jasa, Refund, Pendapatan Bersih, dan Uang Masuk harus dibedakan. | Final (OD awal) | Semua layar, API, ekspor, dan KPI memakai empat label/field terpisah; tidak ada label ambigu "pendapatan" tanpa kualifikasi. |
| OD-02 | Arus Kas harus mencatat uang masuk, uang keluar, saldo awal, dan saldo akhir. | Final (OD awal) | Menu Arus Kas baru/tersederhana; perlu sumber saldo awal dan klasifikasi kas. |
| OD-03 | Pesanan dibatalkan tidak dihitung sebagai pendapatan jasa. Pembayaran dan refund tetap dicatat sesuai pergerakan uang. | Final (OD awal) | Pesanan batal tidak menghasilkan pendapatan jasa; cash flow tetap mencatat pembayaran/refund aktual. |
| OD-04 | Piutang menjadi KPI utama Dashboard Keuangan. | Final (OD awal) | Kartu Piutang menempati posisi utama, bukan metrik sekunder. |
| OD-05 | Modul non-keuangan tidak ditampilkan dalam navigasi Owner. Fungsi internal yang masih berguna tetap dipertahankan dengan akses terbatas. | Final (OD awal) | Sidebar Owner disederhanakan; route/permission internal tetap ada atau dipindah ke area admin teknis. |
| OD-06 | Laba Rugi menampilkan margin keuntungan sederhana. | Final (OD awal) | Laba Rugi = Pendapatan Bersih - Beban Usaha; Margin = Laba/Rugi / Pendapatan Bersih. |
| OD-07 | Default periode bulanan dan perbandingan dengan bulan sebelumnya. | Final (OD awal) | Semua 6 menu default `period=monthly`, `compare=previous_period`. |
| OD-08 | Pengeluaran otomatis dan manual harus terintegrasi tanpa pencatatan ganda. | Final (OD awal) | Satu sumber kebenaran pengeluaran; dedup key source_type+source_id+component; UI menampilkan asal pengeluaran. |
| OD-09 | **Pendapatan Jasa diakui ketika jasa laundry selesai (accrual basis), bukan ketika pembayaran diterima (cash basis).** Status pesanan `selesai` diberikan setelah pelanggan menerima pesanan; waktu transisi pesanan menjadi `selesai` adalah dasar tanggal pengakuan pendapatan. | **1 Desember 2026** | Semua formula pendapatan, piutang, laba rugi, KPI/report lama, API contract, dan tes wajib direvisi. `amount_applied` tidak lagi menjadi dasar pengakuan pendapatan jasa; ia tetap relevan untuk kas/piutang/alokasi pembayaran. |

### 2.2 Tujuan bisnis

- Memberi Owner gambaran keuangan yang benar, sederhana, dan dapat dipercaya.
- Memisahkan kinerja jasa (pendapatan) dari pergerakan kas (uang masuk/keluar).
- Menyoroti risiko operasional keuangan: piutang, refund dibayar, pengeluaran tinggi, dan saldo kas.
- Mengurangi kebingungan akibat banyaknya KPI/laporan teknis.

### 2.3 Non-goals (tahap ini)

- Tidak mengubah aturan bisnis yang sudah final di audit (Q-01..Q-30, Q-09.5, Q-12.5) kecuali diperlukan untuk menyelaraskan presentasi; perubahan aturan bisnis memerlukan persetujuan Owner.
- Tidak membangun akuntansi akrual penuh, neraca, depresiasi, atau pajak.
- Tidak menghapus data historis, tabel, atau audit trail.
- Tidak mengimplementasikan kode.

### 2.4 Asumsi dan status keputusan

| A/OQD | Topik | Status |
|---|---|---|
| OD-09 | Pendapatan Jasa accrual saat transisi `selesai` | Final |
| A-07 | Sumber waktu `selesai`: riwayat authoritative, fallback `completed_at/tanggal_selesai` (perlu verifikasi data historis) | Rekomendasi agent, verifikasi data wajib |
| A-08 | Nilai jasa final kanonik kandidat `pesanan.total_harga` | Rekomendasi agent, perlu konfirmasi Owner |
| OOD-01 | Refund diakui saat `paid_at`; kewajiban refund sebelum dibayar | Final |
| OOD-02 | Beban Usaha = semua pengeluaran bisnis valid (kecuali pribadi Owner), tanpa duplikasi | Final |
| OOD-03 | Saldo awal per akun kas, tanggal efektif, carry-forward | Final |
| OOD-04 | Kelompok kas: Tunai, Rekening Bank, E-wallet; transfer antar-akun bukan income/expense | Final |
| OOD-05 | Kas Masuk semua penerimaan aktual termasuk DP/modal/pinjaman; modal/pinjaman bukan pendapatan Laba Rugi | Final |
| OOD-06 | Kas Keluar berdasarkan tanggal pembayaran aktual (`paid_at`), belum dibayar tidak mengurangi kas | Final |
| OOD-07 | Aging piutang sejak `selesai`, 0-7/8-30/>30, lunas keluar | Final |
| OOD-08 | Modul internal tetap ada di balik permission, tidak di nav Owner | Final |
| OOD-09 | Uang Muka = kewajiban sampai selesai, diperhitungkan saat selesai/batal | Final |
| OOD-10 | Koreksi adjustment periode koreksi, riwayat audit wajib | Final |
| OOD-11 | Pendapatan Pengantaran terpisah dari Pendapatan Laundry | Final |
| OQ-01 | Antar-jemput gratis; FD-01B=0; `biaya_aktual` beban operasional | Final |
| OQ-02 | Transfer antar-akun mutasi tersendiri, netral total kas | Final |
| OQ-03 | Koreksi penyesuaian selisih periode koreksi, audit trail wajib | Final |
| OQ-04 | Kategori Kas Masuk wajib 5 jenis; modal/pinjaman bukan pendapatan | Final |

## 3. Target Navigation Structure

### 3.1 Menu Owner (target)

| # | Menu | Tujuan | Route target | Permission utama | Catatan |
|---|---|---|---|---|---|
| 1 | Dashboard Keuangan | Ringkasan kesehatan keuangan Owner. | `/bi/v2/dashboard` (direname/difokuskan) | `bi.finance.view` | Menggantikan fokus "Dashboard Owner" lama. |
| 2 | Pendapatan | Memahami pendapatan jasa, refund, pendapatan bersih, dan uang masuk. | `/bi/v2/revenue` | `bi.finance.view` | Baru/hasil penyederhanaan dari payments/refunds/reports. |
| 3 | Pengeluaran | Mencatat dan memantau beban usaha otomatis/manual. | `/bi/v2/expenses` | `bi.expenses.view` + `bi.finance.view` untuk ringkasan | Evolusi halaman pengeluaran existing. |
| 4 | Laba Rugi | Melihat profitabilitas sederhana. | `/bi/v2/profit-loss` | `bi.finance.view` | Baru; menggantikan RPT-11 "Selisih" sebagai tampilan Owner. |
| 5 | Arus Kas | Melihat pergerakan kas dan saldo. | `/bi/v2/cash-flow` | `bi.finance.view` | Baru; butuh saldo awal. |
| 6 | Laporan | Pusat ekspor dan laporan keuangan ringkas. | `/bi/v2/reports` | `bi.reports.view` / `bi.export` | Menyederhanakan 14 laporan menjadi paket laporan Owner. |

### 3.2 Navigasi yang disembunyikan dari Owner

| Item lama | Status navigasi Owner | Status fungsi | Akses terbatas | Rujukan |
|---|---|---|---|---|
| Dashboard Operasional BI | Sembunyikan | Pertahankan | Karyawan/Admin dengan `bi.reports.operational.view` | `/bi/v2/dashboard/operational` |
| Dashboard Kurir BI | Sembunyikan | Pertahankan | Kurir/Admin dengan `bi.logistics.view` | `/bi/v2/dashboard/courier` |
| Laporan Operasional BI | Sembunyikan dari menu Owner utama | Pertahankan | `bi.reports.operational.view` | `/bi/v2/reports/operational` |
| Payment Attempts | Sembunyikan | Pertahankan | Admin/Owner teknis, `bi.payments.view` | `/bi/v2/payments/attempts` |
| Payment History detail | Sembunyikan sebagai menu | Pertahankan drilldown | `bi.payments.view` | `/bi/v2/payments/:id/history` |
| Refunds sebagai menu terpisah | Gabung ke Pendapatan/Arus Kas | Pertahankan CRUD/refund flow | `bi.refunds.view` | `/bi/v2/refunds` |
| Customers BI | Sembunyikan | Pertahankan | `bi.customers.view` | `/bi/v2/customers` |
| Regions BI | Sembunyikan | Pertahankan | `bi.regions.view` | `/bi/v2/regions` |
| Audit BI | Sembunyikan | Pertahankan | `bi.audit.view` | `/bi/v2/audit` |
| Exports sebagai menu terpisah | Gabung ke Laporan | Pertahankan endpoint | `bi.export` | `/bi/v2/exports` |

### 3.3 Prinsip navigasi

- Owner hanya melihat 6 menu. Tidak ada submenu teknis di sidebar Owner.
- Istilah menggunakan bahasa bisnis: "Pendapatan Jasa", "Uang Masuk", "Piutang", "Beban Usaha".
- Label "Laba Bersih" tidak digunakan. Gunakan "Laba/Rugi" atau "Selisih Pendapatan dan Pengeluaran" hanya untuk konteks audit lama; target Owner memakai "Laba/Rugi".
- Semua menu memakai filter periode yang sama: Harian, Mingguan, Bulanan, Tahunan, Kustom. Default Bulanan.
- Semua menu menampilkan tanggal/periode terapkan dan zona waktu Asia/Jakarta.

### 3.4 Perubahan frontend navigasi

File terdampak (implementasi nanti):
- `dashboard/src/components/layout/app-layout/sidebar/data.ts` - definisi menu Owner baru.
- `dashboard/src/router/index.ts` - route baru dan redirect route lama.
- `dashboard/src/views/BI/V2/*` - penambahan/penyederhanaan view.
- Permission guard tetap memakai mekanisme existing (`permission`, `hiddenForRoles`).


## 4. Dashboard Keuangan Specification

### 4.1 Tujuan bisnis
Memberikan Owner ringkasan satu layar tentang kondisi keuangan bulan berjalan, perubahan dibanding bulan sebelumnya, dan item yang perlu perhatian.

### 4.2 Pengguna dan hak akses
| Peran | Akses | Catatan |
|---|---|---|
| Owner | Lihat penuh | Target utama. |
| Admin | Lihat penuh | Sesuai kebutuhan operasional keuangan. |
| Karyawan | Tidak ada | Kecuali diberi permission khusus; default tidak. |
| Kurir | Tidak ada | Tidak relevan. |

Permission: `bi.finance.view`. Ekspor dari dashboard mengikuti `bi.export`.

### 4.3 Filter periode
- Default: `monthly` (bulan berjalan, Asia/Jakarta).
- Opsi: `daily`, `weekly`, `monthly`, `yearly`, `custom`.
- Perbandingan default: bulan sebelumnya (`compare=previous_period`).
- Toggle perbandingan dapat dimatikan, tetapi default aktif.

### 4.4 KPI inti (wajib)

| Urutan | KPI | Definisi | Sumber utama | Status tampilan |
|---:|---|---|---|---|
| 1 | Pendapatan Bersih | Pendapatan Jasa - Refund Diakui. | F-12 (disesuaikan definisi final) | Wajib, kartu utama |
| 2 | Uang Masuk | Kas yang benar-benar diterima pada periode. | F-05 atau definisi kas masuk final | Wajib |
| 3 | Pengeluaran | Total beban/pengeluaran berlaku pada periode. | F-13 | Wajib |
| 4 | Laba/Rugi | Pendapatan Bersih - Beban Usaha. | F-14/final formula | Wajib |
| 5 | Piutang | Sisa tagihan belum lunas pada akhir periode. | F-09 | Wajib, KPI utama (OD-04) |
| 6 | Refund Dibayar | Refund berstatus dibayarkan dengan `paid_at` dalam periode. | F-11/R-02 | Wajib |

Aturan tampilan KPI:
- Setiap kartu menampilkan nilai, label, periode, delta vs bulan sebelumnya (Rp dan % bila valid), dan tooltip definisi singkat.
- Piutang diberi penekanan visual (posisi atas/kiri, badge "Perlu perhatian" jika > ambang). Ambang default: tampilkan badge jika ada piutang > 0; ambang Rupiah dapat dikonfigurasi nanti.
- Jangan menampilkan terlalu banyak kartu; maksimal 6 kartu utama + 1 blok perhatian.

### 4.5 Komponen halaman

| Komponen | Isi | Prioritas |
|---|---|---|
| Header periode | Filter periode, perbandingan, tanggal terapkan, zona waktu. | Wajib |
| KPI cards | 6 KPI inti. | Wajib |
| Grafik tren | Line/bar chart Pendapatan Bersih vs Pengeluaran per hari/minggu/bulan dalam periode terpilih. | Wajib |
| Ringkasan Laba/Rugi | Tabel ringkas: Pendapatan Jasa, Refund Diakui, Pendapatan Bersih, Beban Usaha, Laba/Rugi, Margin. | Wajib |
| Perlu perhatian | Daftar singkat: piutang jatuh tempo/tertinggi, refund dibayar besar, pengeluaran melonjak, anomali QD relevan. | Wajib |
| Drilldown link | Klik kartu membuka menu detail terkait. | Wajib |

### 4.6 Grafik dan tabel
- **Grafik 1 (wajib):** Pendapatan Bersih vs Pengeluaran. Sumbu X = bucket waktu periode; Y = Rupiah.
- **Grafik 2 (opsional, default non-aktif jika membuat ramai):** Uang Masuk vs Kas Keluar. Aktifkan hanya di Arus Kas atau sebagai toggle.
- **Tabel ringkasan:** maksimum 6 baris, tanpa detail transaksi.
- Hindari pie chart ganda, heatmap, atau kartu KPI > 6.

### 4.7 Sumber data dan API

| Kebutuhan | Sumber data existing | API existing | API target |
|---|---|---|---|
| KPI ringkasan | `KpiService`, `KpiSnapshot`, `ReportDataset` | `GET /api/v2/kpi`, `GET /api/v2/dashboard/owner` | `GET /api/v2/dashboard/finance-summary` (baru, tipis) atau reuse `/dashboard/owner` dengan kontrak baru |
| Tren | `pembayaran`, `refunds`, `pengeluaran`, `pesanan` | Belum ada endpoint tren khusus yang sederhana | `GET /api/v2/dashboard/finance-trend` |
| Perhatian | `F-09/F-10`, `QD-*`, `refunds`, `pengeluaran` | sebagian via KPI/report | `GET /api/v2/dashboard/finance-alerts` |

### 4.8 Aturan perhitungan
- Menggunakan Kamus Rumus Keuangan (Bagian 10).
- Semua angka Rupiah dibulatkan `BiNumberService::money()`/kebijakan pembulatan existing; tampilkan 0 jika tidak ada data.
- Perbandingan persen null jika nilai periode sebelumnya 0 atau tidak dapat dihitung.
- Piutang adalah posisi akhir periode, bukan total transaksi periode; perbandingan periode harus membandingkan posisi akhir periode sebelumnya yang setara.

### 4.9 Validasi dan kondisi khusus
- Jika data piutang tidak lengkap karena `customer_id`/pemetaan, tampilkan status "Sebagian" dengan tooltip.
- Jika saldo awal kas belum dikonfigurasi, kartu Arus Kas tidak ditampilkan di dashboard; tampilkan CTA di menu Arus Kas.
- Jika ada pembayaran/refund void, jangan masukkan ke KPI aktif; tampilkan indikator audit hanya di drilldown/audit.
- Angka negatif Laba/Rugi ditampilkan merah dengan label "Rugi".


## 5. Pendapatan Specification

### 5.1 Tujuan bisnis
Menjelaskan pendapatan jasa yang diakui saat jasa selesai, refund yang relevan, pendapatan bersih, dan uang masuk kas secara terpisah agar Owner tidak salah membaca performa usaha.

### 5.2 Pengguna dan hak akses
| Peran | Akses |
|---|---|
| Owner | Lihat penuh, ekspor |
| Admin | Lihat penuh, ekspor sesuai permission |
| Karyawan | Tidak default; fungsi internal pembayaran tetap di modul operasional |

Permission: `bi.finance.view` (target). Aksi pembayaran/refund tetap memakai permission existing (`bi.payments.*`, `bi.refunds.*`).

### 5.3 KPI yang diperlukan
| KPI | Label UI | Definisi | Status |
|---|---|---|---|
| Pendapatan Jasa | Pendapatan Jasa | Nilai jasa yang diakui dari pesanan berstatus `selesai`, non-batal, non-void, pada periode waktu transisi ke `selesai`. | Wajib |
| Refund Diakui | Refund Diakui | Refund dibayarkan yang berkaitan dengan pendapatan jasa yang sebelumnya telah diakui. | Wajib |
| Pendapatan Bersih | Pendapatan Bersih | Pendapatan Jasa - Refund Diakui. | Wajib |
| Uang Masuk | Uang Masuk | Kas/uang yang benar-benar diterima. | Wajib |
| Piutang | Piutang | Kewajiban pembayaran pelanggan atas jasa yang telah selesai. | Wajib sebagai konteks/OD-04 |

### 5.4 Komponen halaman
1. **Filter periode** - default bulanan, compare bulan sebelumnya.
2. **Kartu ringkasan** - 4 kartu utama: Pendapatan Jasa, Refund Diakui, Pendapatan Bersih, Uang Masuk.
3. **Grafik tren** - Pendapatan Jasa vs Refund Diakui vs Pendapatan Bersih.
4. **Tabel rincian pendapatan** - per pesanan selesai: tanggal selesai, kode pesanan, pelanggan, nilai jasa final, pembayaran diterima sampai periode, sisa piutang, status pembayaran, status pesanan.
5. **Tabel refund** - refund dibayarkan dan komitmen refund (terpisah).
6. **Drilldown** - ke detail pesanan/pembayaran/refund/riwayat status.

### 5.5 Grafik/tabel relevan
- Bar/line: Pendapatan Jasa, Refund Diakui, Pendapatan Bersih per bucket waktu penyelesaian.
- Tabel ringkas metode uang masuk (Tunai/Transfer/QRIS) sebagai rincian Uang Masuk, bukan pendapatan.
- Indikator piutang terkait pesanan selesai.

### 5.6 Sumber data
| Konsep | Tabel/model | Field kunci | Catatan |
|---|---|---|---|
| Waktu pengakuan | `riwayat_status_pesanan`/`RiwayatStatusPesanan` | `status_selanjutnya='selesai'`, `tanggal_perubahan`, `id_pesanan` | **Sumber utama yang diusulkan (A-07)**. Perlu verifikasi kelengkapan data historis. |
| Waktu selesai (kandidat/fallback) | `pesanan`/`Pesanan` | `status_pesanan`, `tanggal_selesai`, `completed_at` | `completed_at` dan `tanggal_selesai` terisi saat complete; perlu audit konsistensi dengan riwayat. |
| Nilai jasa final | `pesanan`, `detail_pesanan` | `total_harga`, `subtotal`, `diskon`, `tipe_diskon`, `nilai_diskon`, `alokasi_diskon`, `netto` | **A-08 gap:** agent tidak mengasumsikan field final; implementasi wajib mengunci definisi nominal final. |
| Pembayaran | `pembayaran`/`Pembayaran` | `status_pembayaran`, `amount_applied`, `amount_received`, `verified_at`, `tanggal_pembayaran`, `void_at`, `deleted_at`, `id_pesanan` | `amount_received` untuk kas; `amount_applied` untuk alokasi/piutang. |
| Refund | `refunds`/`Refund` | `status`, `nominal`, `paid_at`, `jenis_refund`, `id_pesanan`, `void_at` | Harus dapat dihubungkan ke pesanan dan periode pengakuan pendapatan. |

### 5.7 API yang digunakan
Existing (perlu revisi semantik):
- `GET /api/v2/kpi` — F-04/F-12 saat ini cash/applied-based; harus direvisi ke accrual.
- `GET /api/v2/reports/RPT-01`, `RPT-02`, `RPT-06`.
- `GET /api/v2/payments`, `GET /api/v2/refunds`.

Target:
- `GET /api/v2/finance/revenue-summary?period=&from=&to=&compare=`
- `GET /api/v2/finance/revenue-trend?...`
- `GET /api/v2/finance/revenue-details?...` (pagination)

### 5.8 Aturan perhitungan

| Konsep | Rumus | Basis waktu | Pengecualian |
|---|---|---|---|
| Pendapatan Jasa | `SUM(nilai_jasa_final_pesanan_selesai)` | Waktu transisi pesanan menjadi `selesai` dalam periode (A-07) | Pesanan belum selesai, batal, void, soft-deleted tidak diakui. Pembayaran diterima sebelum selesai bukan pendapatan. |
| Refund Diakui | `SUM(nominal refund dibayarkan yang terkait pendapatan diakui)` | `paid_at` dalam periode, **dan/atau** dikaitkan ke pendapatan yang pernah diakui sesuai kebijakan final | Refund pesanan batal yang tidak pernah mengakui pendapatan tidak mengurangi Pendapatan Bersih. |
| Pendapatan Bersih | `Pendapatan Jasa - Refund Diakui` | Periode pendapatan/refund sesuai definisi final | Boleh negatif. |
| Uang Masuk | `SUM(amount_received)` pembayaran `berhasil`, non-void, non-deleted | `COALESCE(verified_at, tanggal_pembayaran)` | Bukan pendapatan. Termasuk pembayaran pesanan batal (OD-03). |

**Aturan OD-03 + OD-09 + OOD-09 + OOD-11:**
- Pesanan dibatalkan tidak menghasilkan pendapatan jasa.
- Pembayaran aktual atas pesanan batal tetap tercatat sebagai Uang Masuk.
- Refund pesanan batal yang benar-benar dibayarkan tetap tercatat sebagai kas keluar, tetapi tidak mengurangi pendapatan jasa yang tidak pernah diakui (OOD-01).
- Pesanan selesai yang belum lunas tetap diakui sebesar nilai jasa penuh; selisihnya menjadi piutang.
- DP untuk pesanan belum selesai: dicatat sebagai **Kewajiban Uang Muka Pelanggan**, bukan Pendapatan Jasa; penerimaan tetap Kas Masuk. Saat pesanan selesai, DP diperhitungkan terhadap pendapatan dan piutang. Saat batal, penyelesaian mengikuti transaksi aktual, termasuk refund bila dibayarkan.
- **Pendapatan Pengantaran** (biaya antar-jemput dibebankan ke pelanggan) dicatat terpisah dari Pendapatan Laundry, tetapi masuk Total Pendapatan Usaha (OOD-11). Biaya kurir adalah pengeluaran, bukan pengurang Pendapatan Pengantaran.

### 5.9 Validasi dan kondisi khusus
- Jangan tampilkan `jumlah_bayar` sebagai pendapatan.
- `amount_applied` tetap dipakai untuk alokasi pembayaran/piutang, bukan pengakuan pendapatan.
- Pembayaran di muka untuk pesanan belum selesai: Uang Masuk bertambah, Pendapatan Jasa belum bertambah, Piutang jasa belum timbul.
- Pesanan selesai, dibayar bulan berikutnya: Pendapatan Jasa di periode selesai, Uang Masuk di periode pembayaran.
- Refund belum dibayar (`diajukan/disetujui`) tampil sebagai "Kewajiban Refund", bukan pengurang Pendapatan Bersih dan bukan Kas Keluar.
- Perlu kebijakan eksplisit untuk koreksi periode sebelumnya (adjustment/restatement) — Outstanding Owner Decision.

## 6. Pengeluaran Specification

### 6.1 Tujuan bisnis
Memberi Owner visibilitas penuh atas beban usaha, dengan pencatatan otomatis dan manual yang terintegrasi, tanpa duplikasi, dan tetap dapat diaudit.

### 6.2 Pengguna dan hak akses
| Peran | Akses |
|---|---|
| Owner | Lihat, buat manual, ubah status, koreksi, void, kelola kategori |
| Admin | Lihat, buat manual, ubah status/koreksi/void sesuai permission; kelola kategori bila diberi permission |
| Karyawan | Tidak default |

Permission existing: `bi.expenses.view`, `bi.expenses.create`, `bi.expenses.manage`, `bi.expense-categories.manage`. Pertahankan.

### 6.3 KPI yang diperlukan
| KPI | Definisi |
|---|---|
| Total Pengeluaran | SUM jumlah pengeluaran `berlaku`, non-void, dalam periode. (F-13) |
| Pengeluaran Otomatis | Total pengeluaran `is_automatic=true`, `berlaku`. |
| Pengeluaran Manual | Total pengeluaran `is_automatic=false`, `berlaku`. |
| Biaya Aktual Transaksi Batal | Pengeluaran `berlaku`, `tidak_dapat_dikembalikan=true`, sumber transaksi batal. (F-21) |
| Pengeluaran Dibatalkan | Audit saja; tidak masuk total. |

### 6.4 Komponen halaman
1. Filter periode (default bulanan, compare bulan sebelumnya).
2. Kartu ringkasan: Total Pengeluaran, Otomatis, Manual, Biaya Aktual Transaksi Batal.
3. Grafik tren pengeluaran per hari/minggu.
4. Grafik/tabel komposisi kategori (bar horizontal sederhana; hindari pie ramai).
5. Tabel pengeluaran: tanggal, kode, kategori, deskripsi, jumlah, jenis (otomatis/manual), status, sumber, pencatat, bukti, aksi.
6. Form pengeluaran manual (Owner/Admin).
7. Panel riwayat koreksi/status (drawer/modal).
8. Manajemen kategori (sub-section/modal, bukan menu terpisah).

### 6.5 Grafik/tabel relevan
- Tren Total Pengeluaran per bucket waktu.
- Top kategori pengeluaran (maks 5-7 kategori, sisanya "Lainnya").
- Tabel audit status: berlaku/dibatalkan, alasan, aktor, waktu.

### 6.6 Sumber data
| Tabel/model | Field kunci |
|---|---|
| `pengeluaran`/`Pengeluaran` | `id_pengeluaran`, `kode_pengeluaran`, `kategori_id`, `kategori`, `deskripsi`, `jumlah`, `tanggal`, `is_automatic`, `source_type`, `source_id`, `source_component`, `status_pengeluaran`, `biaya_benar_dikeluarkan`, `tidak_dapat_dikembalikan`, `bukti_biaya`, `status_reason`, `void_at`, `deleted_at`, `user_id` |
| `expense_categories`/`ExpenseCategory` | `id_kategori`, `kode_kategori`, `nama_kategori`, `aktif` |
| `expense_status_histories`/`ExpenseStatusHistory` | before/after, reason, actor, occurred_at, biaya flags |
| `bi_audit_trails` | audit create/correct/void/status |
| Sumber transaksi: `antar_jemput`, `pesanan` | status sumber untuk F-21/QD-20 |

### 6.7 API yang digunakan
Existing:
- `GET/POST /api/v2/expenses`
- `GET /api/v2/expenses/{expense}/history`
- `POST /api/v2/expenses/{expense}/status|correct|void`
- `GET/POST /api/v2/expense-categories`
- `GET /api/v2/reports/RPT-04`, `RPT-14`

Target:
- `GET /api/v2/finance/expense-summary?...`
- `GET /api/v2/finance/expense-trend?...`
- Reuse endpoint expenses existing dengan filter periode/compare yang konsisten.

### 6.8 Aturan perhitungan
- **Total Pengeluaran** = SUM(`jumlah`) dimana `status_pengeluaran='berlaku'`, `void_at IS NULL`, `deleted_at IS NULL`, `tanggal` dalam periode.
- **Otomatis** = `is_automatic=true`.
- **Manual** = `is_automatic=false`.
- **Tidak ada duplikasi**: kunci dedup `duplicate_key` / kombinasi `source_type + source_id + source_component` untuk pengeluaran otomatis dari sumber yang sama. Sistem menolak duplikasi; UI menampilkan pesan jelas.
- **Status independen**: pembatalan transaksi sumber tidak otomatis membatalkan pengeluaran. Jika biaya benar-benar dikeluarkan dan tidak dapat dikembalikan, status tetap `berlaku` (Q-12.5).
- **Biaya aktual transaksi batal (F-21)**: bagian dari Total Pengeluaran, bukan pengurang terpisah.

### 6.9 Validasi dan kondisi khusus
- Nominal wajib aktual, bukan estimasi.
- Pengeluaran manual wajib kategori master, nominal, tanggal, deskripsi/alasan yang cukup, dan aktor.
- Perubahan status/koreksi wajib alasan dan tercatat di history + audit trail.
- Void berbeda dari dibatalkan: void adalah koreksi data/tidak sah; dibatalkan adalah status bisnis. Keduanya tidak masuk total aktif, tetapi void masuk audit void.
- Tampilkan warning jika QD-09/ QD-16/ QD-19/ QD-20 terdeteksi.


## 7. Laba Rugi Specification

### 7.1 Tujuan bisnis
Memberi Owner gambaran sederhana apakah usaha menghasilkan laba atau rugi pada periode terpilih berdasarkan pendapatan jasa yang diakui secara accrual.

### 7.2 Pengguna dan hak akses
Owner dan Admin dengan `bi.finance.view`. Karyawan tidak default.

### 7.3 KPI yang diperlukan
| KPI | Definisi |
|---|---|
| Pendapatan Jasa | Nilai jasa pesanan selesai yang diakui pada periode transisi ke `selesai` (FD-01). |
| Refund Diakui | Refund dibayarkan yang berkaitan dengan pendapatan jasa yang telah diakui (FD-04). |
| Pendapatan Bersih | Pendapatan Jasa - Refund Diakui. |
| Beban Usaha | Pengeluaran bisnis valid yang sudah terjadi/diakui pada periode beban; pembayaran kas mengikuti `paid_at` di Arus Kas (FD-06/FD-12). |
| Laba/Rugi | Pendapatan Bersih - Beban Usaha. |
| Margin Laba | `Laba/Rugi / Pendapatan Bersih * 100%`; null jika Pendapatan Bersih <= 0. |

### 7.4 Komponen halaman
1. Filter periode (default bulanan, compare bulan sebelumnya).
2. Kartu ringkasan: Pendapatan Bersih, Beban Usaha, Laba/Rugi, Margin Laba.
3. Tabel Laba Rugi sederhana (format wajib):
   - Pendapatan Jasa
   - (-) Refund Diakui
   - (=) Pendapatan Bersih
   - (-) Beban Usaha
   - (=) Laba/Rugi
4. Grafik tren: Pendapatan Bersih, Beban Usaha, Laba/Rugi per bucket.
5. Breakdown beban usaha per kategori (tabel sederhana).
6. Catatan definisi: "Pendapatan Jasa diakui saat jasa selesai (accrual). Arus kas dilaporkan terpisah. Laporan ini operasional sederhana, bukan laporan laba rugi akuntansi penuh."

### 7.5 Grafik/tabel relevan
- Waterfall sederhana atau tabel berurutan (lebih disukai untuk UMKM).
- Bar chart bulanan Pendapatan Bersih vs Beban Usaha.
- Line Laba/Rugi.

### 7.6 Sumber data
- Pendapatan Jasa: `pesanan` selesai non-batal non-void; waktu transisi `selesai` (A-07); nilai final (A-08).
- Refund Diakui: `refunds` dibayarkan non-void yang terkait pendapatan jasa yang telah diakui (A-01/OD-09).
- Beban Usaha: `pengeluaran` berlaku, non-void.

### 7.7 API yang digunakan
Existing: `GET /api/v2/kpi` (F-04,F-11,F-12,F-13,F-14,F-21,F-22) — **definisi F-04/F-12 harus direvisi untuk OD-09**. `GET /api/v2/reports/RPT-11`.

Target: `GET /api/v2/finance/profit-loss?period=&from=&to=&compare=`.

### 7.8 Aturan perhitungan

```text
Pendapatan Laundry             = SUM(nilai jasa laundry FINAL setelah diskon dialokasikan) pada periode transisi selesai
(+) Pendapatan Pengantaran     = SUM(biaya antar-jemput dibebankan ke pelanggan) (OOD-11; saat ini 0/OQ-01)
(=) Total Pendapatan Usaha     = Pendapatan Laundry + Pendapatan Pengantaran
(-) Refund Diakui              = SUM(refund dibayarkan terkait pendapatan yang telah diakui, paid_at) (OOD-01)
(=) Pendapatan Bersih          = Total Pendapatan Usaha - Refund Diakui
(-) Beban Usaha                = SUM(pengeluaran bisnis valid diakui pada periode beban) (OOD-02/OOD-06)
(=) Laba/Rugi                  = Pendapatan Bersih - Beban Usaha
Margin Laba (%)                = (Laba/Rugi / Pendapatan Bersih) * 100, jika Pendapatan Bersih > 0; else null
```

**Pemisahan beban vs kas (FD-06/OOD-06):** Beban usaha masuk Laba Rugi pada periode terjadinya beban bisnis valid, walaupun belum dibayar. Arus Kas hanya berkurang saat pembayaran aktual (`paid_at`) terjadi; pembayaran sebagian mengurangi kas sebesar nominal yang dibayar. Satu kejadian tidak boleh dihitung dua kali sebagai beban baru saat pembayaran dilakukan.

**Aturan anti-double-count refund:** Refund pesanan batal tidak mengurangi Pendapatan Jasa karena pesanan batal tidak pernah menghasilkan pendapatan jasa yang diakui. Refund tersebut tetap muncul di Arus Kas sebagai kas keluar.

**Modal/pinjaman:** masuk Kas Masuk (OOD-05) dengan kategori, bukan Pendapatan Usaha dan bukan komponen Laba Rugi.

### 7.9 Validasi dan kondisi khusus
- Jika Pendapatan Bersih <= 0, margin ditampilkan `N/A` dengan tooltip.
- Laba/Rugi negatif ditampilkan sebagai "Rugi".
- Pengeluaran dibatalkan/void tidak masuk Beban Usaha.
- Kewajiban refund (F-22) ditampilkan sebagai catatan terpisah, bukan pengurang Laba/Rugi periode berjalan.
- Pesanan selesai pada akhir bulan dan dibayar bulan berikutnya: pendapatan di bulan selesai, kas di bulan pembayaran — Laba Rugi dan Arus Kas dapat berbeda.
- Perlu uji rekonsiliasi: Laba/Rugi = Pendapatan Bersih - Beban Usaha.

## 8. Arus Kas Specification

### 8.1 Tujuan bisnis
Menunjukkan uang yang benar-benar masuk dan keluar per akun kas, serta saldo awal/akhir periode. Arus Kas **cash basis**, terpisah dari Pendapatan Jasa accrual.

### 8.2 Pengguna dan hak akses
Owner dan Admin dengan `bi.finance.view`. Input saldo awal: `bi.finance.manage` (atau permission baru disetujui). Semua mutasi saldo awal/carry-forward wajib audit trail.

### 8.3 Akun kas (OOD-04)
Tiga kelompok akun kas: **Tunai**, **Rekening Bank**, **E-wallet**. Masing-masing memiliki saldo awal, kas masuk, kas keluar, saldo akhir sendiri. Konsolidasi dapat ditampilkan sebagai total semua akun.

### 8.4 KPI yang diperlukan
| KPI | Definisi |
|---|---|
| Saldo Awal | Saldo per akun kas pada tanggal efektif awal periode (OOD-03). |
| Kas Masuk | Total penerimaan uang aktual (OOD-05). |
| Kas Keluar | Total pengeluaran uang aktual berdasarkan tanggal pembayaran (OOD-06). |
| Transfer Masuk | Mutasi internal masuk ke akun tujuan; bukan FD-11. |
| Transfer Keluar | Mutasi internal keluar dari akun asal; bukan FD-12. |
| Saldo Akhir | `Saldo Awal + Kas Masuk Eksternal - Kas Keluar Eksternal + Transfer Masuk - Transfer Keluar` (per akun). |
| Kas Masuk Operasional | Pembayaran pelanggan/DP/pesanan batal dibayar. |
| Kas Masuk Non-Operasional | Modal Owner, pinjaman, penerimaan lain. |
| Refund Dibayar | Subset kas keluar. |

### 8.5 Komponen halaman
1. Filter periode (default bulanan, compare bulan sebelumnya).
2. Selector/summary akun kas: Tunai, Rekening Bank, E-wallet, Konsolidasi.
3. Kartu: Saldo Awal, Kas Masuk Eksternal, Kas Keluar Eksternal, Transfer Masuk, Transfer Keluar, Saldo Akhir.
4. Tabel Arus Kas per akun: `Saldo Awal + Kas Masuk Eksternal - Kas Keluar Eksternal + Transfer Masuk - Transfer Keluar = Saldo Akhir`.
5. Breakdown Kas Masuk Eksternal: Pembayaran pelanggan, Uang muka pelanggan, Modal Owner, Pinjaman, Penerimaan lainnya (kategori wajib OQ-04).
6. Breakdown Kas Keluar Eksternal: beban usaha dibayar (`paid_at`), refund dibayar, lain-lain pembayaran aktual.
7. Mutasi transfer antar akun - tampil terpisah, bukan income/expense; menampilkan akun asal, akun tujuan, nominal, tanggal, riwayat/audit.
8. Tabel mutasi kronologis.
9. Panel saldo awal per akun (tanggal efektif, nilai, sumber, aktor).

### 8.6 Sumber data
| Sumber | Tabel/model | Field kunci | Catatan |
|---|---|---|---|
| Pembayaran berhasil | `pembayaran` | `amount_received`, `status_pembayaran='berhasil'`, `verified_at/tanggal_pembayaran`, metode, void | Kas masuk operasional. |
| Refund dibayarkan | `refunds` | `nominal`, `status='dibayarkan'`, `paid_at`, metode | Kas keluar. |
| Pengeluaran dibayar | `pengeluaran` | `jumlah`, status pembayaran, `paid_at` **(gap skema)**, akun kas | OOD-06: belum dibayar tidak mengurangi kas. |
| Penerimaan lain | **baru (diusulkan)** | kategori (modal/pinjaman/lain), nominal, tanggal diterima, akun kas, sumber | OOD-05. |
| Transfer antar akun | **baru (diusulkan)** | akun asal, akun tujuan, nominal, tanggal, referensi | OOD-04. |
| Saldo awal | **baru (diusulkan)** | akun kas, tanggal efektif, nominal, aktor, sumber | OOD-03. |

### 8.7 Aturan perhitungan

```text
Saldo Akhir Akun =
  Saldo Awal
  + Kas Masuk Eksternal
  - Kas Keluar Eksternal
  + Transfer Masuk
  - Transfer Keluar

Saldo Akhir periode N -> Saldo Awal periode N+1 (carry-forward), jika disetujui/dijalankan oleh aturan sistem.
```

**Kas Masuk Eksternal (FD-11, OOD-05/OQ-04):** penerimaan aktual dari luar total kas bisnis/eksternal ke akun kas: Pembayaran pelanggan, Uang muka pelanggan, Modal Owner, Pinjaman, Penerimaan lainnya. Wajib kategori/sumber. Pending/gagal/belum diterima tidak masuk. **Transfer antar-akun bukan Kas Masuk Eksternal.**

**Kas Keluar Eksternal (FD-12, OOD-06/OQ-02):** pembayaran aktual dari akun kas ke pihak eksternal: refund dibayar (`paid_at`), pengeluaran benar-benar dibayar (`paid_at`). Belum dibayar tidak mengurangi kas. Pembayaran sebagian hanya mengurangi kas sebesar nominal yang benar-benar dibayarkan. **Transfer antar-akun bukan Kas Keluar Eksternal.**

**Transfer antar-akun (FD-15, OOD-04/OQ-02):** mutasi tersendiri. Akun asal mendapat Transfer Keluar; akun tujuan mendapat Transfer Masuk dalam nominal sama. Transfer tidak masuk FD-11/FD-12, tidak memengaruhi Pendapatan, Beban, maupun total kas bisnis. Transfer tetap mengubah saldo akun asal dan tujuan.

**Contoh numerik transfer (wajib):**
- Saldo awal: Bank = Rp1.000.000, Tunai = Rp100.000. Total = Rp1.100.000.
- Transfer internal: Bank -> Tunai Rp300.000.
- Bank = 1.000.000 + 0 - 0 + 0 - 300.000 = **Rp700.000**.
- Tunai = 100.000 + 0 - 0 + 300.000 - 0 = **Rp400.000**.
- Total kas bisnis = 700.000 + 400.000 = **Rp1.100.000** (tidak berubah).

### 8.8 Validasi dan kondisi khusus
- Tidak boleh mengasumsikan saldo awal. Jika belum ada saldo awal terverifikasi, tampilkan warning dan jangan klaim saldo akhir aktual.
- Modal/pinjaman tampil di Kas Masuk Eksternal dengan kategori Non-Operasional; tidak masuk Laba Rugi.
- Pengeluaran bisnis valid yang sudah terjadi tetapi belum dibayar: tetap masuk Laba Rugi sesuai periode terjadinya beban; tampil sebagai "Beban tercatat, belum dibayar"; **tidak mengurangi saldo kas**.
- Pengeluaran dibayar sebagian: hanya nominal yang benar-benar dibayarkan mengurangi kas pada `paid_at`; sisa belum dibayar tetap tidak mengurangi kas.
- Transfer antar-akun wajib dua sisi (Transfer Keluar akun asal, Transfer Masuk akun tujuan), nominal sama, referensi sama, dan tidak boleh masuk FD-11/FD-12.
- Carry-forward saldo akhir ke saldo awal periode berikutnya harus dapat diaudit.


## 9. Laporan Specification

### 9.1 Tujuan bisnis
Menyediakan pusat laporan keuangan yang sederhana untuk Owner, dengan ekspor PDF/Excel dan drilldown yang konsisten.

### 9.2 Pengguna dan hak akses
| Peran | Akses |
|---|---|
| Owner | Lihat dan ekspor semua laporan Owner. |
| Admin | Lihat/ekspor sesuai permission. |
| Karyawan | Tidak untuk laporan keuangan Owner; dapat akses laporan operasional internal jika diberi permission. |

### 9.3 Target laporan Owner (6 menu / paket laporan)

| Laporan Owner | Isi | Sumber laporan lama | Format |
|---|---|---|---|
| Ringkasan Keuangan | KPI utama dashboard + tren + perhatian. | RPT-11, KPI finance, dashboard owner | PDF, Excel |
| Laporan Pendapatan | Pendapatan Jasa, Refund Diakui, Pendapatan Bersih, Uang Masuk, rincian. | RPT-01, RPT-02, RPT-06 | PDF, Excel |
| Laporan Pengeluaran | Total/kategori/otomatis/manual/status/audit. | RPT-04, RPT-14 | PDF, Excel |
| Laporan Laba Rugi | Format sederhana + margin. | RPT-11 | PDF, Excel |
| Laporan Arus Kas | Saldo awal, kas masuk, kas keluar, saldo akhir. | RPT-01, RPT-04, RPT-06 + saldo awal | PDF, Excel |
| Laporan Piutang | Piutang akhir periode, aging sederhana, daftar pesanan belum lunas. | RPT-03 | PDF, Excel |

### 9.4 Komponen halaman
- Filter periode default bulanan.
- Daftar kartu laporan (6 kartu).
- Tombol Preview dan Ekspor PDF/Excel.
- Riwayat ekspor/audit unduhan (opsional, gunakan BiAuditTrail).
- Drilldown dari ringkasan ke detail.

### 9.5 Sumber data dan API
Existing: `GET /api/v2/reports`, `GET /api/v2/reports/{report}`, `GET /api/v2/reports/{report}/drilldown`, `GET /api/v2/reports/{report}/export`.

Target: pertahankan endpoint report untuk kompatibilitas internal, tambah endpoint/report ID baru untuk laporan Owner atau map laporan Owner ke report definition baru. Jangan hapus RPT-01..RPT-14 tanpa migrasi.

### 9.6 Aturan perhitungan
- Ringkasan = hasil agregasi dari detail yang sama.
- Tidak boleh ada merge KPI yang mengganti angka detail tanpa label "Referensi KPI".
- Ekspor PDF/Excel harus memakai dataset yang sama dengan layar.
- Semua laporan menampilkan periode, zona waktu, waktu cetak, aktor, dan definisi singkat.

### 9.7 Validasi dan kondisi khusus
- Laporan dengan saldo awal belum diisi: tampilkan blok peringatan dan jangan klaim saldo akhir aktual.
- Data void ditampilkan hanya di audit/jejak, bukan di laporan keuangan aktif.
- Ekspor besar harus paginasi/streaming; tidak mengubah angka.


## 10. Financial Formula Dictionary

Semua formula memakai zona waktu `Asia/Jakarta`. Periode inklusif mengikuti `BiPeriodService`. Uang dibulatkan sesuai kebijakan pembulatan sistem (kandidat `BiNumberService::money()`). OOD-01–OOD-11 diterapkan pada bagian ini.

| ID | Nama | Rumus | Sumber data | Basis waktu | Termasuk | Tidak termasuk | Catatan |
|---|---|---|---|---|---|---|---|
| FD-01A | Pendapatan Laundry | `SUM(nilai_jasa_laundry_final_setelah_diskon_dialokasikan)` pesanan selesai | `pesanan`, `detail_pesanan`, `diskon/alokasi diskon` (jika ada), `riwayat_status_pesanan` | Waktu transisi `selesai` (A-07) | Jasa laundry selesai, non-batal, non-void/deleted; nilai final setelah diskon level pesanan/detail yang dialokasikan | Subtotal kotor sebelum diskon; uang muka sebelum selesai; pendapatan pengantaran; pesanan batal/void; diskon dihitung dua kali | OD-09/OOD-11/OQ-03. Nilai kanonik = nilai final laundry setelah alokasi diskon. Jika diskon hanya di level pesanan, alokasikan proporsional ke komponen laundry; jika ada diskon detail, gunakan nilai detail final. Koreksi +/- dicatat sebagai adjustment periode koreksi. |
| FD-01B | Pendapatan Pengantaran | `SUM(biaya_pengantaran_ditagihkan_ke_pelanggan)` = **0 selama kebijakan antar-jemput gratis berlaku** | Sumber data customer fee **tidak aktif**; `antar_jemput.biaya_aktual` adalah biaya operasional, bukan pendapatan | N/A sampai ada biaya sah ditagihkan | Biaya antar-jemput yang benar-benar ditagihkan ke pelanggan (kondisi masa depan) | `antar_jemput.biaya_aktual`; antar-jemput gratis; rekonstruksi historis dari biaya kurir | OQ-01 final: gratis. OOD-11 bersyarat. Jangan tambah field biaya pelanggan aktif. |
| FD-01 | Total Pendapatan Usaha | `FD-01A + FD-01B` | turunan | Sesuai komponen | Pendapatan Laundry + Pendapatan Pengantaran sah | Modal Owner, pinjaman, uang muka belum diakui; biaya aktual kurir | Saat ini FD-01B=0 (OQ-01), sehingga FD-01=FD-01A kecuali ada pendapatan pengantaran sah di masa depan. |
| FD-02 | Uang Masuk | `SUM(penerimaan_uang_aktual)` | `pembayaran`, ledger penerimaan lain, modal/pinjaman | Tanggal uang benar-benar diterima/terkonfirmasi | Pembayaran pelanggan, Uang muka pelanggan, Modal Owner, Pinjaman, Penerimaan lainnya (kategori wajib, OQ-04); termasuk DP pesanan belum selesai/pesanan batal yang dibayar | Pending/gagal/belum diterima; transfer antar-akun | OOD-05/OQ-04. Modal/pinjaman bukan pendapatan Laba Rugi. |
| FD-03 | Refund Dibayar | `SUM(r.nominal)` refund dibayarkan | `refunds` | `r.paid_at` | `status='dibayarkan'`, non-void | Diajukan/disetujui/ditolak/void/belum dibayar | OOD-01. Kas keluar saat dibayar. |
| FD-04 | Refund Diakui | `SUM(r.nominal)` refund dibayarkan yang terkait pendapatan yang telah diakui | `refunds`+`pesanan` | `paid_at` | Refund dibayar atas pendapatan yang pernah diakui | Refund belum dibayar; refund pesanan batal yang tidak pernah menghasilkan pendapatan diakui | OOD-01. Mengurangi Pendapatan Bersih. |
| FD-05 | Pendapatan Bersih | `FD-01 - FD-04` | turunan | Sesuai komponen | Total Pendapatan Usaha dikurangi Refund Diakui | Modal/pinjaman; refund belum dibayar | OOD-01. |
| FD-06 | Beban Usaha | `SUM(pengeluaran_bisnis_valid_diakui_pada_periode_beban)` | `pengeluaran`, kategori, sumber, `tanggal`/tanggal beban, `paid_at` (untuk FD-12 saja) | **Periode terjadinya beban** (Laba Rugi) | Semua pengeluaran bisnis valid: operasional, perlengkapan, listrik, air, gaji, pemeliharaan, transportasi, biaya kurir/antar-jemput aktual, biaya bisnis lain; termasuk beban valid yang sudah terjadi tapi belum dibayar | Pengeluaran pribadi Owner; duplikasi otomatis/manual; void/deleted; pembayaran tidak menciptakan beban baru | OOD-02/OOD-06. **Pemisahan wajib:** pengakuan beban (Laba Rugi) != pembayaran kas (`paid_at`, Arus Kas/FD-12). Belum dibayar: tetap FD-06, bukan FD-12. Bayar sebagian: FD-12 hanya nominal dibayar; FD-06 tidak didobel. Gap: `pengeluaran` belum punya `paid_at`/status bayar parsial; `tanggal` mungkin belum merepresentasikan tanggal terjadinya beban secara tegas. |
| FD-07 | Laba/Rugi | `FD-05 - FD-06` | turunan | Periode sama | - | Modal/pinjaman bukan pendapatan | Margin sederhana OD-06. |
| FD-08 | Margin Laba | `(FD-07 / FD-05) * 100` | turunan | Periode sama | - | - | Null/N/A jika FD-05 <= 0. |
| FD-09 | Piutang | `SUM(sisa_tagihan_jasa_selesai)` | `pesanan`, `pembayaran`, `customer_advances`/alokasi DP | Posisi akhir periode; aging sejak `selesai` | Jasa selesai yang diakui dan belum lunas; pembayaran sebagian mengurangi sisa | Pesanan belum selesai (belum piutang jasa); lunas; void/batal | OOD-07, OOD-09. DP diperhitungkan saat selesai. |
| FD-10 | Kewajiban Refund | `SUM(r.nominal)` refund disetujui belum dibayar | `refunds` | Posisi akhir periode | `disetujui`, non-void, `paid_at IS NULL` | Dibayar, ditolak, void | OOD-01. |
| FD-11 | Kas Masuk Eksternal | `SUM(kas_masuk_eksternal per akun kas)` | ledger kas/pembayaran/penerimaan lain | Tanggal aktual diterima | Semua penerimaan aktual dari luar: Pembayaran pelanggan, Uang muka pelanggan, Modal Owner, Pinjaman, Penerimaan lainnya (OQ-04); per akun kas (Tunai/Rekening Bank/E-wallet) | Pending/gagal/belum diterima; **transfer antar-akun (FD-15)** | OOD-04/05, OQ-02/04. Transfer bukan Kas Masuk Eksternal. |
| FD-12 | Kas Keluar Eksternal | `SUM(kas_keluar_eksternal per akun kas)` | refund dibayar, pengeluaran dibayar | Tanggal pembayaran aktual (`paid_at`) | Refund dibayar; pengeluaran yang benar-benar dibayar (pembayaran sebagian hanya sebesar nominal dibayar) | Belum dibayar; **transfer antar-akun (FD-15)**; pengeluaran pribadi Owner | OOD-06/OQ-02. Butuh `paid_at/status pembayaran parsial` pengeluaran. Pengakuan beban tetap di FD-06. |
| FD-13 | Saldo Akhir Kas per Akun | `Saldo Awal + Kas Masuk Eksternal - Kas Keluar Eksternal + Transfer Masuk - Transfer Keluar` | saldo awal per akun, mutasi kas eksternal, mutasi transfer | Akhir periode / tanggal efektif | Per akun kas; carry-forward; transfer masuk/keluar mengubah saldo akun tetapi netral total kas bisnis | Saldo tanpa sumber data; transfer tidak dihitung sebagai FD-11/FD-12 | OOD-03/04/OQ-02. Contoh: Bank 1.000.000, Tunai 100.000, transfer Bank->Tunai 300.000 => Bank 700.000, Tunai 400.000, total 1.100.000. |
| FD-14 | Biaya Aktual Transaksi Batal | `SUM(e.jumlah)` biaya bisnis valid tidak dapat dikembalikan | `pengeluaran` + sumber | Tanggal beban; kas keluar saat `paid_at` | `berlaku`, `tidak_dapat_dikembalikan=true`, sumber batal | - | OOD-02. Bagian FD-06; kas keluar mengikuti FD-12. |
| FD-15 | Transfer Antar Akun (Internal) | `Transfer Masuk akun tujuan = Transfer Keluar akun asal = nominal transfer` | ledger transfer/`cash_transfers` (gap) | Tanggal transfer | Mutasi internal antar akun kas; asal, tujuan, nominal, tanggal, riwayat | FD-11, FD-12, FD-01, FD-06, total kas bisnis | OQ-02. Netral terhadap Pendapatan/Beban/total kas. Mengubah saldo akun per FD-13. |
| FD-16 | Kewajiban Uang Muka Pelanggan | `SUM(DP diterima - DP dialokasikan ke pesanan selesai - DP dikembalikan/diselesaikan sesuai aturan)` | `pembayaran`/advance ledger (gap) | Posisi akhir periode | DP diterima sebelum selesai; pesanan belum selesai/batal sesuai transaksi aktual | DP yang sudah dialokasikan ke pesanan selesai dan diperhitungkan di FD-01/FD-09 | OOD-09. Kewajiban, bukan pendapatan. |
| FD-17 | Adjustment Koreksi Pesanan | `Nilai Baru - Nilai Lama` pada periode koreksi | `order_adjustments`/audit (gap) | Periode koreksi | Koreksi positif/negatif; dampak pendapatan/piutang/kewajiban/pembayaran terkait via transaksi koreksi tersendiri | Perubahan nilai periode asal; batal+buat ulang pesanan pengganti | OQ-03/OOD-10. Audit trail wajib: nilai lama, baru, selisih, alasan, waktu, aktor. |

### 10.1 Aturan konsistensi formula

1. **Accrual vs cash:** FD-01 accrual saat selesai; FD-11/FD-12 kas aktual saat diterima/dibayar; FD-06 beban diakui saat beban terjadi.
2. **Laundry vs Pengantaran:** FD-01A dan FD-01B terpisah; FD-01 total = A+B. FD-01A menggunakan nilai jasa laundry final setelah diskon dialokasikan, bukan subtotal kotor.
3. **Refund:** FD-03 kas keluar saat `paid_at`; FD-04 mengurangi Pendapatan Bersih hanya jika terkait pendapatan diakui; FD-10 kewajiban belum dibayar.
4. **Uang muka:** Kas Masuk saat diterima; kewajiban FD-16 sampai selesai; saat selesai diperhitungkan ke FD-01/FD-09; batal mengikuti transaksi aktual.
5. **Modal/pinjaman:** masuk FD-02/FD-11 dengan kategori, bukan FD-01/FD-05/FD-07.
6. **Transfer antar-akun:** bukan FD-11/FD-12/FD-01/FD-06; dicatat FD-15; mengubah saldo akun asal/tujuan per FD-13; total kas bisnis netral.
7. **Beban vs pembayaran:** beban bisnis valid yang sudah terjadi masuk FD-06 pada periode beban walau belum dibayar; belum dibayar tidak masuk FD-12; pembayaran sebagian masuk FD-12 hanya sebesar nominal dibayar; pembayaran tidak menciptakan beban baru (tidak dobel).
8. **Void/soft delete/koreksi:** void/deleted dikeluarkan dari aktif; koreksi periode asal tidak diubah (OOD-10/OQ-03), adjustment periode koreksi dengan audit trail.
9. **Piutang:** timbul saat selesai; aging sejak selesai; lunas keluar aging; koreksi memengaruhi piutang via transaksi koreksi tersendiri.
10. **Tidak ada double counting:** pembayaran, DP, refund, transfer, diskon, pengeluaran otomatis/manual, pembayaran beban tidak boleh dihitung ganda.
11. **OQ-01 Antar-jemput gratis:** FD-01B = 0 selama tidak ada biaya pengantaran yang benar-benar ditagihkan. `antar_jemput.biaya_aktual` adalah beban operasional (FD-06), bukan pendapatan. Jangan rekonstruksi historis dari biaya aktual kurir.
12. **OQ-02 Transfer antar-akun:** mutasi tersendiri; mengurangi akun asal dan menambah akun tujuan; tidak masuk FD-11/FD-12/FD-01/FD-06; total kas bisnis netral.
13. **OQ-03 Koreksi pesanan selesai:** adjustment selisih pada periode koreksi; periode asal tetap; tidak batal+buat ulang; audit trail wajib (nilai lama/baru/selisih/alasan/waktu/aktor); dampak piutang/pembayaran melalui transaksi koreksi tersendiri; FD/TS harus mencakup koreksi positif dan negatif.
14. **OQ-04 Kategori penerimaan:** Kas Masuk wajib diklasifikasikan sebagai Pembayaran pelanggan, Uang muka pelanggan, Modal Owner, Pinjaman, atau Penerimaan lainnya.

### 10.2 Detail validasi per formula

| ID | Sumber field | Status termasuk | Dikecualikan | Basis waktu | Void/koreksi | Duplikasi | Relasi | Contoh |
|---|---|---|---|---|---|---|---|---|
| FD-01A | `pesanan.total_harga`/nilai final laundry setelah diskon dialokasikan; detail/alokasi diskon | selesai, non-batal, non-void | subtotal kotor sebelum diskon; belum selesai; batal; void; DP belum diakui; diskon dobel/terlewat | transisi `selesai` | OOD-10/OQ-03 adjustment periode koreksi | 1x per pesanan; diskon tidak dobel | FD-01,FD-05,FD-09,FD-17 | Subtotal 120k, diskon 20k => FD-01A 100k (bukan 120k). |
| FD-01B | tidak ada sumber customer fee aktif; `antar_jemput.biaya_aktual` = expense | biaya antar-jemput yang benar-benar ditagihkan (masa depan) | biaya kurir internal; antar-jemput gratis | N/A saat ini | OOD-10 jika masa depan ada tagihan | jangan rekonstruksi dari biaya kurir | FD-01,FD-05 | Kebijakan saat ini: FD-01B 0. |
| FD-01 | FD-01A+FD-01B | - | modal/pinjaman | - | - | - | FD-05 | 100k+10k=110k. |
| FD-02 | pembayaran.amount_received, kategori penerimaan lain | diterima aktual, termasuk DP/modal/pinjaman/batal dibayar | pending/gagal/belum diterima, transfer | tanggal diterima | void dikeluarkan | idempotency | FD-11 | DP 50k: FD-02 50k. |
| FD-03 | refunds.nominal,status,paid_at | dibayarkan, non-void | belum dibayar | paid_at | void dikeluarkan | 1x refund | FD-04,FD-12 | Refund dibayar 20k. |
| FD-04 | refunds+pendapatan diakui | dibayar & terkait pendapatan diakui | batal tidak pernah diakui; belum dibayar | paid_at | OOD-10 | jangan pakai FD-03 mentah | FD-05 | Batal refund: FD-04 0. |
| FD-05 | FD-01-FD-04 | - | modal/pinjaman | - | - | - | FD-07 | 110k-10k=100k. |
| FD-06 | pengeluaran.jumlah, tanggal_beban/`tanggal`, kategori, status, `paid_at` (FD-12 saja) | pengeluaran bisnis valid sudah terjadi | pribadi owner, duplikat, void; pembayaran bukan beban baru | periode terjadinya beban | OOD-10, audit | duplicate_key; bayar tidak dobel | FD-07,FD-12 | Beban 1.000k terjadi Jan, belum dibayar: FD-06 Jan 1.000k, FD-12 Jan 0. |
| FD-07 | FD-05-FD-06 | - | - | - | - | - | FD-08 | 100k-40k=60k. |
| FD-08 | FD-07/FD-05 | - | - | - | - | - | Dashboard | 60%. |
| FD-09 | pesanan selesai, applied, DP alokasi | selesai belum lunas | belum selesai, lunas, void | posisi akhir; aging sejak selesai | OOD-10 | DP tidak dobel | FD-01,FD-11 | Selesai 100k, DP 30k: piutang 70k. |
| FD-10 | refunds disetujui belum dibayar | disetujui, paid_at null | dibayar/ditolak/void | posisi akhir | - | 1x | FD-03 | Disetujui 50k: FD-10 50k. |
| FD-11 | mutasi kas masuk eksternal per akun | diterima aktual | pending/gagal, **transfer internal** | tanggal diterima | void | idempotency | FD-13 | Modal 1jt: FD-11 1jt kategori Modal Owner. |
| FD-12 | mutasi kas keluar eksternal per akun, `paid_at` | dibayar aktual | belum dibayar, **transfer internal** | `paid_at` aktual | void | 1x; pembayaran parsial hanya nominal dibayar | FD-13,FD-06 | Beban 1.000k bayar 400k: FD-12 400k, sisa 600k belum kas keluar. |
| FD-13 | saldo awal akun, FD-11,FD-12,FD-15 | per akun kas | saldo tanpa sumber | tanggal efektif/akhir periode | audit saldo awal | transfer tidak dobel; tidak masuk FD-11/FD-12 | Arus Kas | Bank 1.000k, Tunai 100k, transfer 300k Bank->Tunai: Bank 700k, Tunai 400k, total 1.100k. |
| FD-14 | pengeluaran batal tidak dapat dikembalikan | berlaku, tidak dapat dikembalikan | - | beban periode; bayar saat `paid_at` | OOD-10 | bagian FD-06 | FD-06,FD-12 | 30k beban; kas keluar saat dibayar. |
| FD-15 | `cash_transfers`/ledger transfer | transfer valid dua sisi | FD-11/FD-12/FD-01/FD-06 | tanggal transfer | void/audit | referensi unik; tidak dobel | FD-13 | Bank->Tunai 300k: Bank -300k, Tunai +300k. |
| FD-16 | pembayaran DP/advance ledger | DP diterima sebelum selesai | DP sudah dialokasikan ke selesai | diterima; alokasi saat selesai | audit | 1x | FD-02,FD-09,FD-01 | DP 30k, selesai 100k: kewajiban 30k lalu alokasi, piutang 70k. |
| FD-17 | order adjustment/audit | koreksi +/- periode koreksi | ubah periode asal; batal+buat ulang | periode koreksi | wajib audit trail | 1x per adjustment | FD-01A,FD-09 | Jan 100k, Feb koreksi +20k: Jan tetap 100k, Feb +20k. |


### 10.3 Contoh Numerik Audit

#### A. Transfer antar-akun (FD-13/FD-15/OQ-02)
- Saldo awal: Bank Rp1.000.000, Tunai Rp100.000. Total Rp1.100.000.
- Mutasi: transfer internal Bank -> Tunai Rp300.000.
- **Bank:** `1.000.000 + 0 - 0 + 0 - 300.000 = Rp700.000`.
- **Tunai:** `100.000 + 0 - 0 + 300.000 - 0 = Rp400.000`.
- **Total kas bisnis:** `700.000 + 400.000 = Rp1.100.000` (tidak berubah).
- **Klasifikasi:** bukan FD-11, bukan FD-12, bukan Pendapatan, bukan Beban.

#### B. Diskon dialokasikan pada Pendapatan Laundry (FD-01A)
- Kasus 1 (diskon level pesanan, komponen laundry saja): Subtotal laundry Rp120.000, diskon Rp20.000, selesai. **FD-01A = Rp100.000** (bukan Rp120.000). Diskon tidak dihitung lagi sebagai pengurang terpisah selain sudah tercermin di nilai final.
- Kasus 2 (diskon level detail): Layanan A Rp80.000 diskon Rp10.000 = Rp70.000; Layanan B Rp40.000 tanpa diskon = Rp40.000. **FD-01A = Rp110.000**.
- Kasus 3 (diskon pesanan harus dialokasikan, ada komponen pengantaran masa depan): Total subtotal Rp120.000 (Laundry Rp100.000, Pengantaran Rp20.000), diskon pesanan Rp12.000 dialokasikan proporsional: Laundry Rp10.000, Pengantaran Rp2.000. Jika pengantaran sah ditagihkan: FD-01A = Rp90.000, FD-01B = Rp18.000, FD-01 = Rp108.000. **Kebijakan saat ini OQ-01:** FD-01B=0 karena pengantaran gratis; diskon tidak boleh menciptakan pendapatan pengantaran fiktif. Alokasi harus mengikuti kebijakan data final yang disetujui; jika komponen pengantaran tidak ada, seluruh diskon berlaku ke laundry.
- **Kontrol:** diskon tidak boleh dihitung dua kali (sekali di detail dan sekali di total) dan tidak boleh terlewat.

#### C. Beban belum dibayar / pembayaran sebagian (FD-06/FD-12/OOD-06)
- Beban gaji/listrik bisnis valid Rp1.000.000 terjadi pada Januari, belum dibayar sampai akhir Januari.
- **Januari Laba Rugi:** FD-06 +Rp1.000.000. **Januari Arus Kas:** FD-12 Rp0 (belum ada `paid_at`), saldo kas tidak berkurang. Status: "Beban tercatat, belum dibayar".
- **Februari dibayar sebagian Rp400.000 (`paid_at` Feb):** FD-12 Februari +Rp400.000; FD-06 Februari **tidak** bertambah Rp400.000 lagi (tidak duplikasi). Sisa Rp600.000 belum mengurangi kas sampai dibayar.
- **Februari pelunasan Rp600.000:** FD-12 Februari tambahan +Rp600.000; total kas keluar beban ini Rp1.000.000, total beban tetap Rp1.000.000 di periode terjadinya beban (kecuali ada kebijakan koreksi beban yang diaudit).

## 11. KPI Final Catalog

Disposisi berlaku untuk **navigasi/produk Owner**. KPI yang di-REMOVE dari Owner tetap dipertahankan di definisi, data, dan akses internal sesuai kebutuhan audit/operasional.

> **OD-09 impact:** Definisi KPI finance lama yang menganggap `amount_applied` sebagai pendapatan jasa (terutama F-04, F-12, dan turunan F-14/F-15/F-17) **harus direvisi** sebelum implementasi. Jangan mempertahankan definisi lama yang bertentangan dengan keputusan Owner.

| Disposisi | Jumlah |
|---|---:|
| KEEP | 6 |
| SIMPLIFY | 8 |
| MERGE | 2 |
| REMOVE | 62 |
| REVIEW | 17 |
| **Total** | **95** |

| Kode | KPI | Grup | Unit | Disposisi | Target Owner/Internal | Catatan |
|---|---|---|---|---|---|---|
| O-01 | Jumlah pesanan masuk | orders | count | REMOVE | Internal/Operasional | Tetap untuk laporan operasional; bukan KPI Owner keuangan. |
| O-02 | Jumlah pesanan selesai | orders | count | REMOVE | Internal/Operasional | Operasional. Basis waktu selesai menjadi penting untuk FD-01. |
| O-03 | Jumlah pesanan batal | orders | count | REVIEW | Internal/Operasional | Berguna sebagai konteks refund/piutang; tidak di dashboard keuangan utama. |
| O-04 | Pesanan aktif | orders | count | REMOVE | Internal/Operasional | Operasional. |
| O-05 | Distribusi status | orders | count | REMOVE | Internal/Operasional | Operasional. |
| O-06 | Rata-rata nilai pesanan | orders | rupiah | REVIEW | Laporan/Pendapatan | Bisa jadi metrik pendukung, bukan KPI utama. |
| O-07 | Lead time pesanan | orders | jam | REMOVE | Internal/Operasional | Operasional. |
| O-08 | Ketepatan waktu | orders | count | REMOVE | Internal/Operasional | Operasional. |
| O-09 | Tingkat tepat waktu | orders | percent | REMOVE | Internal/Operasional | Operasional. |
| O-10 | Pesanan tidak dapat dinilai | orders | count | REMOVE | Internal/Kualitas Data | Operasional/data quality. |
| O-11 | Antrean per status | orders | count | REMOVE | Internal/Operasional | Operasional. |
| O-12 | WIP | orders | count | REMOVE | Internal/Operasional | Operasional. |
| O-13 | Pesanan siap diserahkan | orders | count | REMOVE | Internal/Operasional | Operasional. |
| F-01 | Nilai pesanan bruto | finance | rupiah | SIMPLIFY | Pendapatan | Tampilkan sebagai konteks; bedakan dari pendapatan diakui accrual. |
| F-02 | Total diskon | finance | rupiah | REVIEW | Pendapatan | Konteks diskon; bukan KPI utama 6 kartu. |
| F-03 | Nilai pesanan neto | finance | rupiah | SIMPLIFY | Pendapatan | Konteks nilai pesanan neto. |
| F-04 | Penerimaan bruto | finance | rupiah | MERGE | Pendapatan | **OD-09:** definisi lama berbasis `amount_applied` tidak lagi menjadi Pendapatan Jasa. Harus direvisi menjadi FD-01 accrual atau dipensiunkan dari UI Owner; definisi lama hanya boleh dipertahankan internal dengan label kas/applied yang jelas. |
| F-05 | Uang diterima | finance | rupiah | KEEP | Dashboard Keuangan, Pendapatan, Arus Kas | Ditampilkan sebagai 'Uang Masuk' (FD-02). |
| F-06 | Kembalian tunai | finance | rupiah | REMOVE | Internal/Audit | Detail kasir; bukan KPI Owner utama. |
| F-07 | Pembayaran per metode | finance | rupiah | SIMPLIFY | Pendapatan, Arus Kas | Breakdown metode, bukan kartu utama. |
| F-08 | Pembayaran pending | finance | rupiah | REMOVE | Internal/Operasional | Operasional pembayaran. |
| F-09 | Total piutang | finance | rupiah | KEEP | Dashboard Keuangan, Arus Kas/Laporan | KPI utama OD-04. **OD-09:** piutang timbul saat jasa selesai. |
| F-10 | Jumlah pesanan belum lunas | finance | count | SIMPLIFY | Dashboard Keuangan, Laporan | Pendukung piutang; basis pesanan selesai. |
| F-11 | Refund | finance | rupiah | KEEP | Dashboard Keuangan, Pendapatan, Arus Kas | Ditampilkan sebagai 'Refund Dibayar' (FD-03). |
| F-12 | Pendapatan aktual | finance | rupiah | KEEP | Dashboard Keuangan, Pendapatan, Laba Rugi | **OD-09:** label Owner 'Pendapatan Bersih', tetapi formula harus direvisi ke FD-05 accrual. Definisi F-12 lama (F-04 cash - refund non-batal) tidak boleh dipertahankan apa adanya. |
| F-13 | Total pengeluaran | finance | rupiah | KEEP | Dashboard Keuangan, Pengeluaran, Laba Rugi, Arus Kas | Beban Usaha/Pengeluaran (FD-06). |
| F-14 | Selisih Pendapatan dan Pengeluaran | finance | rupiah | KEEP | Dashboard Keuangan, Laba Rugi | Ditampilkan sebagai 'Laba/Rugi' sederhana (FD-07). |
| F-15 | Collection rate | finance | percent | REVIEW | Pendapatan | Perlu redefinisi: pembilang/penyebut accrual vs cash harus jelas. |
| F-16 | Rata-rata pembayaran per pesanan | finance | rupiah | REMOVE | Internal/Analitik | Terlalu detail untuk Owner. |
| F-17 | Rasio refund | finance | percent | REVIEW | Pendapatan | Perlu redefinisi dengan FD-03/FD-04/FD-01. |
| F-18 | Percobaan kedaluwarsa | finance | rupiah | REMOVE | Internal/Pembayaran | Operasional pembayaran. |
| F-19 | Pembukaan kembali pembayaran | finance | count | REMOVE | Internal/Audit | Audit pembayaran. |
| F-20 | Percobaan pembayaran ulang | finance | count | REMOVE | Internal/Pembayaran | Operasional pembayaran. |
| F-21 | Biaya aktual dari transaksi batal | finance | rupiah | SIMPLIFY | Pengeluaran, Laba Rugi | Pendukung pengeluaran; tampil sebagai catatan/breakdown. |
| F-22 | Kewajiban refund | finance | rupiah | SIMPLIFY | Pendapatan, Arus Kas | Ditampilkan terpisah sebagai komitmen, bukan kas keluar. |
| C-01 | Pelanggan aktif | customers | count | REMOVE | Internal/Pelanggan | Non-keuangan Owner. |
| C-02 | Pelanggan baru | customers | count | REMOVE | Internal/Pelanggan | Non-keuangan. |
| C-03 | Pelanggan berulang | customers | count | REMOVE | Internal/Pelanggan | Non-keuangan. |
| C-04 | Repeat rate | customers | percent | REMOVE | Internal/Pelanggan | Non-keuangan. |
| C-05 | Retensi kohort | customers | percent | REMOVE | Internal/Pelanggan | Non-keuangan. |
| C-06 | Frekuensi pesanan | customers | ratio | REMOVE | Internal/Pelanggan | Non-keuangan. |
| C-07 | Nilai pesanan pelanggan seumur hidup | customers | rupiah | REMOVE | Internal/Pelanggan | Non-keuangan. |
| C-08 | Pelanggan tanpa customer_id | customers | count | REMOVE | Internal/Kualitas Data | Data quality internal. |
| C-09 | Ukuran kohort | customers | count | REMOVE | Internal/Pelanggan | Non-keuangan. |
| S-01 | Jumlah baris layanan | services | count | REMOVE | Internal/Layanan | Non-keuangan. |
| S-02 | Jumlah pesanan per layanan | services | count | REMOVE | Internal/Layanan | Non-keuangan. |
| S-03 | Total kuantitas | services | quantity | REMOVE | Internal/Layanan | Non-keuangan. |
| S-04 | Nilai bruto layanan | services | rupiah | REVIEW | Laporan/Pendapatan | Bisa pendukung analitik layanan, bukan Owner utama. |
| S-05 | Diskon dialokasikan | services | rupiah | REMOVE | Internal/Layanan | Teknis alokasi diskon. |
| S-06 | Nilai neto layanan | services | rupiah | REVIEW | Laporan/Pendapatan | Pendukung analitik layanan. |
| S-07 | Layanan populer | services | count | REMOVE | Internal/Layanan | Non-keuangan. |
| S-08 | Tren layanan | services | rupiah | REMOVE | Internal/Layanan | Non-keuangan. |
| S-09 | Selisih alokasi diskon | services | rupiah | REMOVE | Internal/Kualitas Data | Data quality. |
| L-01 | Permintaan pickup | logistics | count | REMOVE | Internal/Logistik | Non-keuangan. |
| L-02 | Pickup terverifikasi | logistics | count | REMOVE | Internal/Logistik | Non-keuangan. |
| L-03 | Pickup ditolak | logistics | count | REMOVE | Internal/Logistik | Non-keuangan. |
| L-04 | Tugas pickup selesai | logistics | count | REMOVE | Internal/Logistik | Non-keuangan. |
| L-05 | Tugas pengantaran selesai | logistics | count | REMOVE | Internal/Logistik | Non-keuangan. |
| L-06 | Rata-rata durasi pickup | logistics | jam | REMOVE | Internal/Logistik | Non-keuangan. |
| L-07 | Rata-rata durasi pengantaran | logistics | jam | REMOVE | Internal/Logistik | Non-keuangan. |
| L-08 | Konversi pickup ke pesanan | logistics | percent | REMOVE | Internal/Logistik | Non-keuangan. |
| L-09 | Distribusi wilayah | logistics | count | REMOVE | Internal/Logistik | Non-keuangan. |
| L-10 | Biaya logistik | logistics | rupiah | REVIEW | Pengeluaran | Relevan ke beban, tetapi sudah tercakup di pengeluaran; tampil sebagai kategori/sumber. |
| L-11 | Aktivitas kurir | logistics | count | REMOVE | Internal/Audit | Audit, bukan KPI Owner. |
| L-12 | Tugas gagal | logistics | count | REMOVE | Internal/Logistik | Non-keuangan. |
| D-01 | Jumlah pesanan diskon | discounts | count | REMOVE | Internal/Diskon | Detail diskon, bukan menu Owner. |
| D-02 | Total diskon | discounts | rupiah | REVIEW | Pendapatan | Pendukung; bisa di detail pendapatan. |
| D-03 | Diskon persentase | discounts | count | REMOVE | Internal/Diskon | Detail. |
| D-04 | Diskon nominal | discounts | count | REMOVE | Internal/Diskon | Detail. |
| D-05 | Rata-rata diskon | discounts | rupiah | REMOVE | Internal/Diskon | Detail. |
| D-06 | Rasio diskon | discounts | percent | REVIEW | Pendapatan | Pendukung; perlu cek penyebut accrual. |
| D-07 | Ketepatan alokasi diskon | discounts | count | REMOVE | Internal/Kualitas Data | Data quality. |
| R-01 | Jumlah refund | refunds | count | SIMPLIFY | Pendapatan | Pendukung refund. |
| R-02 | Total refund | refunds | rupiah | MERGE | Dashboard Keuangan, Pendapatan, Arus Kas | Gabung dengan F-11 'Refund Dibayar' di UI Owner. |
| R-03 | Refund per metode | refunds | rupiah | SIMPLIFY | Arus Kas/Pendapatan | Breakdown metode refund. |
| QD-01 | Pembayaran berhasil tanpa amount_applied | data_quality | count | REMOVE | Internal/Kualitas Data | Tetap untuk audit internal. |
| QD-02 | amount_applied berbeda dari jumlah_bayar | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal. |
| QD-03 | Pesanan tanpa customer_id | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal. |
| QD-04 | Pengeluaran tanpa kategori master | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal. |
| QD-05 | Pengeluaran tanpa sumber | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal. |
| QD-06 | Tugas antar-jemput tanpa pesanan | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal. |
| QD-07 | Pesanan selesai tanpa tanggal selesai | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal; juga relevan untuk gap OD-09. |
| QD-08 | Pembayaran pesanan batal tanpa refund | data_quality | count | REVIEW | Dashboard Keuangan/Perhatian | Sinyal risiko keuangan; tampil sebagai alert. |
| QD-09 | Duplikasi pengeluaran sumber | data_quality | count | REVIEW | Pengeluaran/Perhatian | Sinyal integritas pengeluaran. |
| QD-10 | Refund melebihi pembayaran | data_quality | count | REVIEW | Pendapatan/Perhatian | Sinyal anomali keuangan. |
| QD-11 | Rekonsiliasi tunai | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal. |
| QD-12 | Kedaluwarsa diverifikasi tanpa pembukaan kembali | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal. |
| QD-13 | Data void masuk KPI | data_quality | count | REMOVE | Internal/Audit | Audit internal. |
| QD-14 | Pemetaan pelanggan belum ditinjau | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal. |
| QD-15 | Wilayah tidak terpetakan | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal. |
| QD-16 | Pengeluaran otomatis tanpa nominal aktual | data_quality | count | REVIEW | Pengeluaran/Perhatian | Sinyal integritas pengeluaran. |
| QD-17 | Double counting percobaan pembayaran | data_quality | count | REVIEW | Pendapatan/Perhatian | Sinyal anomali keuangan. |
| QD-18 | Percobaan tanpa identitas/tautan | data_quality | count | REMOVE | Internal/Kualitas Data | Audit internal. |
| QD-19 | Status pengeluaran mengikuti sumber | data_quality | count | REVIEW | Pengeluaran/Perhatian | Sinyal integritas Q-12.5. |
| QD-20 | Biaya aktual transaksi batal hilang | data_quality | count | REVIEW | Pengeluaran/Perhatian | Sinyal integritas Q-12.5. |

## 12. Report Final Catalog

14 laporan existing dipetakan ke target Owner. Laporan yang di-REMOVE dari Owner **tidak dihapus** dari sistem; aksesnya dibatasi internal.

| Disposisi | Jumlah |
|---|---:|
| KEEP | 1 |
| SIMPLIFY | 2 |
| MERGE | 4 |
| REMOVE | 7 |
| **Total** | **14** |

| ID | Nama | Jenis | Disposisi | Target Owner/Internal | Catatan |
|---|---|---|---|---|---|
| RPT-01 | Laporan Uang Aktual | financial | SIMPLIFY | Pendapatan, Arus Kas | Pecah semantik: Pendapatan Jasa (accrual) vs Uang Masuk (cash) vs Refund Dibayar. Perbaiki FL-01 dan OD-09. |
| RPT-02 | Laporan Nilai Pesanan | financial | MERGE | Pendapatan | Gabung ke rincian Pendapatan/Piutang; sederhanakan kolom untuk Owner. |
| RPT-03 | Laporan Piutang | financial | KEEP | Dashboard Keuangan (drilldown), Laporan | KPI utama piutang. **OD-09:** piutang timbul dari jasa selesai, bukan sekadar selisih total_harga vs applied tanpa konteks selesai. |
| RPT-04 | Laporan Pengeluaran | financial | MERGE | Pengeluaran | Gabung dengan RPT-14 menjadi tampilan Pengeluaran terpadu. |
| RPT-05 | Laporan Diskon | financial | REMOVE | Internal/Analitik | Bukan menu Owner; tetap tersedia internal jika dibutuhkan. |
| RPT-06 | Laporan Refund | financial | MERGE | Pendapatan, Arus Kas | Gabung ke Pendapatan/Arus Kas; refund dibayar vs kewajiban refund vs refund diakui terpisah. |
| RPT-07 | Laporan Layanan | operational | REMOVE | Internal/Operasional | Non-keuangan Owner. |
| RPT-08 | Laporan Pelanggan | customer | REMOVE | Internal/Pelanggan | Non-keuangan Owner; butuh kesiapan data pelanggan. |
| RPT-09 | Laporan Logistik | operational | REMOVE | Internal/Logistik | Non-keuangan Owner. |
| RPT-10 | Laporan Operasional | operational | REMOVE | Internal/Operasional | Non-keuangan Owner. |
| RPT-11 | Laporan Selisih | financial | SIMPLIFY | Laba Rugi | Ubah menjadi Laba Rugi sederhana accrual; jangan pakai definisi F-12 cash lama. |
| RPT-12 | Laporan Audit Data Void | audit | REMOVE | Internal/Audit | Tetap ada untuk audit; bukan menu Owner. |
| RPT-13 | Laporan Percobaan Pembayaran | financial | REMOVE | Internal/Pembayaran | Terlalu teknis untuk Owner. |
| RPT-14 | Laporan Status Pengeluaran | financial | MERGE | Pengeluaran | Gabung ke Pengeluaran; tampilkan status sebagai kolom/filter. |

### 12.1 Paket Laporan Owner target

| Paket | Komposisi | Sumber lama | Output |
|---|---|---|---|
| Ringkasan Keuangan | KPI utama + tren + perhatian | Dashboard owner, RPT-11, KPI finance | PDF/Excel |
| Laporan Pendapatan | Pendapatan Jasa (accrual), Refund Diakui, Pendapatan Bersih, Uang Masuk, detail | RPT-01,RPT-02,RPT-06 | PDF/Excel |
| Laporan Pengeluaran | Total, kategori, otomatis/manual, status, audit | RPT-04,RPT-14 | PDF/Excel |
| Laporan Laba Rugi | Format sederhana accrual + margin | RPT-11 | PDF/Excel |
| Laporan Arus Kas | Saldo awal, kas masuk, kas keluar, saldo akhir | RPT-01,RPT-04,RPT-06 + saldo awal | PDF/Excel |
| Laporan Piutang | Piutang jasa selesai, aging, pesanan belum lunas | RPT-03 | PDF/Excel |

## 13. Data Source Mapping

### 13.1 Tabel dan model

| Domain | Tabel | Model | Field kunci | Dipakai oleh |
|---|---|---|---|---|
| Pesanan | `pesanan` | `App\Models\Pesanan` | status_pesanan, subtotal, diskon, total_harga, tipe_diskon, nilai_diskon, tanggal_masuk, tanggal_selesai, completed_at, completed_by, void_at, deleted_at, customer_id | FD-01, FD-09, piutang, laporan |
| Riwayat status pesanan | `riwayat_status_pesanan` | `App\Models\RiwayatStatusPesanan` | id_pesanan, status_sebelumnya, status_selanjutnya, tanggal_perubahan, id_user | **FD-01 waktu pengakuan (A-07)**, audit transisi |
| Detail pesanan | `detail_pesanan` | `App\Models\DetailPesanan` | subtotal, alokasi_diskon, netto, id_pesanan | verifikasi nilai final (A-08) |
| Pembayaran | `pembayaran` | `App\Models\Pembayaran` | status_pembayaran, amount_applied, amount_received, change_amount, jumlah_bayar, verified_at, tanggal_pembayaran, kode_metode, id_metode_pembayaran, void_at, deleted_at, id_pesanan | FD-02, FD-09, FD-11 |
| Metode pembayaran | `metode_pembayaran` | `App\Models\MetodePembayaran` | kode, nama_metode | breakdown metode |
| Refund | `refunds` | `App\Models\V2\Refund` | nominal, status, paid_at, created_at, metode, jenis_refund, id_pesanan, void_at | FD-03, FD-04, FD-10 |
| Pengeluaran | `pengeluaran` | `App\Models\Pengeluaran` | jumlah, tanggal, status_pengeluaran, is_automatic, source_type/source_id/source_component, kategori_id, biaya_benar_dikeluarkan, tidak_dapat_dikembalikan, void_at, deleted_at | FD-06, FD-12, FD-14 |
| Kategori pengeluaran | `expense_categories` | `App\Models\V2\ExpenseCategory` | kode_kategori, nama_kategori, aktif | Pengeluaran |
| Histori status pengeluaran | `expense_status_histories` | `App\Models\V2\ExpenseStatusHistory` | status before/after, alasan, aktor | Audit pengeluaran |
| Audit trail BI | `bi_audit_trails` | `App\Models\V2\BiAuditTrail` | entity, action, actor, reason, before/after | Audit |
| Void register | pesanan/pembayaran/refunds/pengeluaran/antar_jemput | `VoidRegisterService` | void_at, void_reason | RPT-12, QD-13 |
| Saldo awal kas | **baru (diusulkan)** | **baru** | akun_kas, periode/tanggal, saldo_awal, created_by, approved_by | FD-13 |

### 13.2 Pemetaan konsep ke implementasi lama

| Konsep target | Implementasi existing | Status | Aksi |
|---|---|---|---|
| Pendapatan Jasa (accrual) | F-04 saat ini `SUM(amount_applied)` di `KpiSnapshot`/`ReportDataset` | **Konflik OD-09** | Ganti formula ke FD-01 berbasis selesai; jangan reuse definisi lama apa adanya. |
| Uang Masuk | F-05 di `KpiSnapshot` | Reuse | Label UI "Uang Masuk". |
| Refund Dibayar | F-11/R-02 | Reuse | Pisahkan dari Refund Diakui. |
| Refund Diakui | F-12 komponen recognized refund | Revisi | Harus terkait pendapatan yang telah diakui (OD-09). |
| Pendapatan Bersih | F-12 | Revisi | Formula accrual FD-05. |
| Pengeluaran/Beban Usaha | F-13, ExpenseService, RPT-04/14 | Reuse | Satukan tampilan. |
| Laba/Rugi | F-14 | Revisi | Berbasis FD-05 accrual. |
| Piutang | F-09/F-10, RPT-03 | Revisi | Piutang timbul saat jasa selesai (OD-09). |
| Arus Kas | F-05,F-11,F-13 parsial | Gap | Tambah saldo awal, klasifikasi kas, endpoint/report. |
| Saldo Awal | Tidak ada | Gap | Keputusan Owner + desain tabel baru. |

### 13.3 Ketersediaan data dan gap (hasil audit validasi)

| Kebutuhan | Bukti codebase | Status | Gap / rekomendasi |
|---|---|---|---|
| Waktu transisi ke `selesai` | `OrderService::complete()` (V2) set `status_pesanan='selesai'`, `tanggal_selesai=now`, `completed_at=now`, `completed_by`, lalu `recordStatus()` membuat `riwayat_status_pesanan` (`status_selanjutnya='selesai'`, `tanggal_perubahan=now`) dan audit. `KpiSnapshot` O-02 saat ini filter `tanggal_selesai`. | **Terverifikasi sebagian** | **Authoritative yang diusulkan:** `riwayat_status_pesanan.tanggal_perubahan` untuk transisi ke `selesai` (audit trail). **Fallback deterministik:** `completed_at` lalu `tanggal_selesai` jika riwayat tidak ada. **Gap:** V1 `DeliveryTaskController` juga mengeset `status_pesanan='selesai'` — harus diverifikasi apakah mengisi completed_at/tanggal_selesai/riwayat dengan paritas sama. Data historis perlu audit kelengkapan. |
| Nilai final jasa | `Pesanan`: `subtotal`, `diskon`, `total_harga`, `tipe_diskon`, `nilai_diskon`. `OrderService` V2 menghitung `subtotal`, resolve diskon, `total_harga=subtotal-diskon`, alokasi diskon proporsional. `DetailPesanan`: `harga_satuan`, `jumlah`, `subtotal`, `alokasi_diskon`, `netto`. | **Terverifikasi sebagian** | **Kanonik yang diusulkan:** `pesanan.total_harga` sebagai nilai final jasa yang diakui, dengan validasi konsistensi terhadap detail/alokasi diskon. **Gap:** perlu aturan koreksi pasca-selesai (OOD-10), perlakuan biaya antar-jemput/biaya tambahan nonjasa (OOD-11), dan cek tidak ada double count header vs detail. |
| Alokasi pembayaran / piutang | `Pembayaran`: `amount_applied`, `amount_received`, `status_pembayaran`, `verified_at/tanggal_pembayaran`, `void_at`. `PaymentReconciliation` menyimpan `total_harga,total_applied,piutang,status` dan disync oleh `PaymentAttemptService.syncReconciliation()` (`piutang=max(0,total_harga-totalApplied)`). | **Terverifikasi sebagian** | **Gap accrual:** reconciliation saat ini tidak mensyaratkan pesanan selesai; FD-09 baru harus menghitung piutang hanya untuk pesanan selesai. Pembayaran di muka sebelum selesai harus tetap tercatat kas tapi tidak menciptakan piutang jasa (OOD-09). Perlu aturan alokasi saat pesanan selesai. |
| Refund | `Refund`: `id_pesanan`, `id_pembayaran`, `jenis_refund`, `nominal`, `status`, `requested/approved/rejected/paid/void` timestamps, `void_at`. | **Tersedia** | **Gap kebijakan:** FD-04 butuh kaitan refund ke pendapatan yang telah diakui. Refund pesanan batal tidak boleh mengurangi FD-05. Refund belum dibayar bukan kas keluar. Kebijakan periode pengakuan refund masih OOD-01. |
| Riwayat status | `riwayat_status_pesanan` dengan `status_sebelumnya/status_selanjutnya/tanggal_perubahan/id_user/keterangan`. `OrderService.recordStatus()` menulisnya. | **Tersedia** | Audit kelengkapan historis diperlukan. |
| Pengeluaran | `Pengeluaran`: `jumlah`, `tanggal`, `status_pengeluaran`, `is_automatic`, `source_type/source_id/source_component`, `duplicate_key`, `biaya_benar_dikeluarkan`, `tidak_dapat_dikembalikan`, `void_at/deleted_at`. | **Tersedia** | Tidak ada `paid_at`; Arus Kas pengeluaran memakai proxy tanggal (A-06/OOD-06). Perlu verifikasi semua jalur otomatis mencatat duplicate_key. |
| Saldo awal kas | Tidak ditemukan tabel/model saldo awal. | **Tidak tersedia** | OOD-03. Jangan tampilkan saldo akhir aktual tanpa saldo awal terverifikasi. |
| Uang muka / unearned revenue | Tidak ada tabel/field eksplisit. | **Gap** | OOD-09. Pembayaran sebelum selesai harus terlihat sebagai kas masuk dan/atau kewajiban uang muka, bukan pendapatan. |


## 14. API & Backend Specification

### 14.1 Prinsip
- Pertahankan endpoint V2 existing selama transisi; tambah endpoint baru yang tipis dan kompatibel.
- Satu service/domain menghitung formula; controller tidak menghitung uang.
- Semua response keuangan menyertakan `period`, `timezone`, `compare`, `definitions`, dan `generated_at`.

### 14.2 Endpoint target

| Endpoint | Method | Tujuan | Sumber kalkulasi | Permission |
|---|---|---|---|---|
| `/api/v2/dashboard/finance-summary` | GET | 6 KPI utama dashboard | `FinanceDashboardService`/`KpiService` | `bi.finance.view` |
| `/api/v2/dashboard/finance-trend` | GET | Tren pendapatan/pengeluaran | query agregasi periode | `bi.finance.view` |
| `/api/v2/dashboard/finance-alerts` | GET | Item perhatian | KPI/QD/receivable/refund | `bi.finance.view` |
| `/api/v2/finance/revenue-summary` | GET | Ringkasan Pendapatan | FD-01..FD-05,FD-11 | `bi.finance.view` |
| `/api/v2/finance/profit-loss` | GET | Laba Rugi sederhana | FD-01,FD-04,FD-05,FD-06,FD-07,FD-08 | `bi.finance.view` |
| `/api/v2/finance/cash-flow` | GET | Arus Kas | FD-02,FD-03,FD-06/12,FD-13 | `bi.finance.view` |
| `/api/v2/finance/cash-opening-balances` | GET/POST | Saldo awal | tabel saldo awal | `bi.finance.view` / `bi.finance.manage` |
| `/api/v2/reports/*` existing | GET | Kompatibilitas | ReportService | sesuai existing |

### 14.3 Perubahan service yang diusulkan

| Komponen | Perubahan | Risiko | Keputusan |
|---|---|---|---|
| `KpiSnapshot` | Tetap sumber KPI; pastikan FD-01..FD-07 selaras. Tambah metrik eksplisit Refund Diakui jika perlu. | Rendah-sedang | Reuse |
| `ReportDataset::actualMoneyRows()` | **Perbaiki FL-01**: pisahkan pendapatan jasa vs uang masuk; jangan campur cancelled-order payment ke F-04-equivalent. | Sedang (mengubah angka laporan) | Wajib sebelum implementasi laporan Owner |
| `ReportService` | Pertahankan merge guard; tambahkan kontrak laporan Owner baru. | Sedang | Reuse + extend |
| `ExpenseService` | Pastikan dedup otomatis/manual dan audit Q-12.5. | Rendah | Reuse |
| `BiPeriodService` | Reuse; pastikan compare previous month default. | Rendah | Reuse |
| `FinanceFormulaService` (baru, opsional) | Pusatkan FD-01..FD-14 agar KPI/report/dashboard tidak drift. | Rendah | Disarankan |

### 14.4 Kontrak response ringkasan (contoh)

```json
{
  "period": {"type":"monthly","start":"...","end":"...","timezone":"Asia/Jakarta","compare":"previous_period"},
  "cards": {
    "pendapatan_bersih": {"value": 12500000, "previous": 11000000, "change": 1500000, "change_percent": 13.64, "formula_id":"FD-05"},
    "uang_masuk": {"value": 15000000, "formula_id":"FD-02"},
    "pengeluaran": {"value": 4200000, "formula_id":"FD-06"},
    "laba_rugi": {"value": 8300000, "formula_id":"FD-07"},
    "piutang": {"value": 2300000, "formula_id":"FD-09"},
    "refund_dibayar": {"value": 500000, "formula_id":"FD-03"}
  },
  "definitions": {"FD-05":"Pendapatan Jasa - Refund Diakui"}
}
```

## 15. Frontend Specification

### 15.1 Struktur halaman target

| Menu | View target | Komponen utama | Reuse existing |
|---|---|---|---|
| Dashboard Keuangan | `views/BI/V2/Dashboard/OwnerView.vue` (evolusi) | BiPeriodFilter, BiMetricCard, chart, alert panel | `BiMetricCard`, `BiMetricGrid`, `BiPeriodFilter`, `BiPanel`, `format.ts` |
| Pendapatan | `views/BI/V2/Finance/Revenue.vue` (baru) | summary cards, trend chart, detail table, refund table | `BiReportTable`, `BiDataTable`, services |
| Pengeluaran | `views/BI/V2/Expenses/Index.vue` (evolusi) | summary, category chart, expense table, form, history drawer | Existing expense view/components |
| Laba Rugi | `views/BI/V2/Finance/ProfitLoss.vue` (baru) | statement table, margin card, trend chart | Bi components |
| Arus Kas | `views/BI/V2/Finance/CashFlow.vue` (baru) | saldo cards, waterfall, mutasi table, opening balance form | Bi components |
| Laporan | `views/BI/V2/Reports/Index.vue` (simplifikasi) | 6 report cards, preview/export | Existing report/export flow |

### 15.2 Navigasi/sidebar
- Ubah `dashboard/src/components/layout/app-layout/sidebar/data.ts` untuk menampilkan 6 menu Owner.
- Pindahkan item non-keuangan ke mode internal/admin atau sembunyikan berdasarkan role+permission.
- Route lama tetap redirect ke route baru selama transisi.

### 15.3 UX rules
- Default periode bulanan, compare bulan sebelumnya.
- Tooltip definisi pada setiap KPI.
- Angka Rupiah konsisten, negatif jelas.
- Tidak lebih dari 6 kartu KPI di dashboard.
- Tabel detail paginasi; ringkasan tetap terlihat.
- Empty state menjelaskan apa yang belum ada (mis. saldo awal belum dikonfigurasi).

### 15.4 State/service frontend
- Reuse `dashboard/src/services/bi-v2.ts` dan `stores/biV2.ts`.
- Tambah normalizer untuk response finance-summary/profit-loss/cash-flow.
- Pertahankan invalidasi cache saat payment/refund/expense berubah.

## 16. Permission & Security Specification

| Area | Permission existing | Target Owner | Target Admin | Target Internal | Catatan |
|---|---|---|---|---|---|
| Dashboard Keuangan | `bi.finance.view` | allow | allow | deny default | - |
| Pendapatan | `bi.finance.view`, `bi.payments.view`, `bi.refunds.view` | allow | allow | payments/refunds hanya internal | - |
| Pengeluaran | `bi.expenses.view/create/manage` | allow | allow sesuai matrix | deny | Q-12.5: penentu biaya benar-benar dikeluarkan butuh `bi.expenses.manage`/`finance.manage` sesuai kebijakan. |
| Laba Rugi | `bi.finance.view` | allow | allow | deny | - |
| Arus Kas | `bi.finance.view` | allow | allow | deny | Input saldo awal: `bi.finance.manage` atau permission baru. |
| Laporan Owner | `bi.reports.view`, `bi.export` | allow | allow | deny | Export tetap diaudit. |
| Audit/void internal | `bi.audit.view`, `bi.void.*` | allow | allow terbatas | audit role | Bukan menu Owner. |

Keamanan:
- Semua endpoint tetap `auth:sanctum`.
- Filter query divalidasi; tidak ada SQL raw dari input user.
- Angka uang dihitung server-side; frontend hanya format.
- Aksi saldo awal/koreksi/void wajib audit trail (actor, reason, before/after, timestamp).

## 17. FL-01 Resolution Proposal (Diperbarui OD-09)

### 17.1 Lokasi masalah
- `backend/app/Services/V2/Report/ReportDataset.php:187` `actualMoneyRows()` — mengambil pembayaran `berhasil` non-void dalam periode, **tanpa filter `o.status_pesanan <> 'dibatalkan'`**; lalu menambahkan semua refund dibayarkan dari `refundRows()`.
- `ReportDataset.php:1206-1216` (RPT-01 summary) — `penerimaan_bruto` = SUM `amount_applied` dari `actualMoneyRows`, label F-04; `penerimaan_neto` = bruto-refund, label F-12.
- `ReportDataset.php:1367-1408` (RPT-11) — memakai `actualMoneyRows` untuk gross/refund; net = gross-refund; selisih = net-expense.
- `KpiSnapshot` financeMetric — F-04/F-12 saat ini berbasis `amount_applied` pembayaran berhasil pada pesanan non-batal.

### 17.2 Perilaku expected (kontrak baru OD-09)

| Konsep | Expected | Referensi |
|---|---|---|
| FD-01 / Pendapatan Jasa | Nilai jasa final pesanan `selesai`, non-batal, non-void; waktu transisi ke `selesai` | OD-09, OD-01, OD-03 |
| FD-02 / Uang Masuk | Semua pembayaran berhasil non-void, termasuk pesanan dibatalkan dan uang muka pesanan belum selesai | F-05, OD-03 |
| FD-03 / Refund Dibayar | Semua refund dibayarkan non-void berdasarkan `paid_at` | F-11 |
| FD-04 / Refund Diakui | Refund dibayarkan yang terkait pendapatan jasa yang telah diakui | OD-09, A-01 |
| FD-05 / Pendapatan Bersih | FD-01 - FD-04 | OD-09 |

### 17.3 Root cause (diperluas)

1. **Semantik campuran:** `actualMoneyRows()` mencampur kas/pembayaran dengan label pendapatan.
2. **Cancelled-order leak:** pembayaran pesanan batal ikut gross.
3. **Refund double-deduction risk:** net lama mengurangi semua refund dibayar, bukan refund diakui.
4. **Konflik OD-09:** bahkan jika cancelled-order leak diperbaiki, basis `amount_applied` tetap salah untuk Pendapatan Jasa karena OD-09 mengharuskan accrual saat selesai. Pesanan selesai belum dibayar harus diakui; pesanan belum selesai sudah dibayar tidak boleh diakui.

### 17.4 Dampak

| Area | Dampak |
|---|---|
| RPT-01 | Tidak bisa menjadi sumber Pendapatan Jasa accrual; harus dipisah menjadi pendapatan accrual dan uang masuk kas. |
| RPT-11 | Laba Rugi lama berbasis cash/applied; harus diubah ke FD-01/FD-04/FD-05/FD-06/FD-07. |
| KpiSnapshot F-04/F-12/F-14/F-15/F-17 | Definisi lama bertentangan dengan OD-09; perlu revisi formula. |
| Dashboard/exports | Semua tampilan "Pendapatan" harus diaudit agar tidak memakai amount_applied. |
| Piutang | FD-09 lama berbasis total_harga - applied tanpa syarat selesai; perlu revisi untuk jasa selesai. |

### 17.5 Contoh skenario pembuktian

**Skenario A - selesai belum dibayar (accrual):**
- Pesanan O-001 selesai 10 Jan, `total_harga` 100.000, belum ada pembayaran.
- Expected: FD-01 Jan=100.000, FD-02 Jan=0, FD-09 akhir Jan=100.000.

**Skenario B - belum selesai sudah dibayar (uang muka):**
- Pesanan O-002 belum selesai, pembayaran berhasil 100.000 pada 10 Jan.
- Expected: FD-01 Jan=0, FD-02 Jan=100.000, FD-09 Jan=0 (belum timbul piutang jasa; uang muka perlu kebijakan A-09).

**Skenario C - selesai bulan sebelumnya, dibayar bulan berikutnya:**
- O-003 selesai 31 Jan, nilai 100.000; dibayar 2 Feb.
- Expected Jan: FD-01=100.000, FD-02=0, FD-09 akhir Jan=100.000. Feb: FD-01=0, FD-02=100.000, FD-09 akhir Feb turun.

**Skenario D - batal, bayar, refund:**
- O-004 batal, pembayaran 80.000 diterima, refund dibayar 80.000.
- Expected: FD-01=0, FD-02=80.000, FD-03=80.000, FD-04=0, FD-05=0.

**Skenario E - FL-01 lama (kebetulan net sama):**
- O-005 selesai 100k; O-006 batal 80k bayar+refund 80k; O-007 selesai 50k refund sebagian 10k.
- Expected: FD-01=150.000, FD-02=240.000 (jika received 100k/80k/60k), FD-03=90.000, FD-04=10.000 (hanya O-007), FD-05=140.000.
- Old actualMoneyRows: gross applied 230.000, all refund 90.000, net 140.000 — net kebetulan sama tapi gross salah dan semantik salah.

### 17.6 Opsi perbaikan (desain, belum implementasi)

| Opsi | Desain | Pro | Kontra | Rekomendasi |
|---|---|---|---|---|
| A | Patch `actualMoneyRows()` agar exclude cancelled | Cepat | Tidak menyelesaikan OD-09 | Tidak cukup |
| B | Pisahkan `revenueRows()` accrual (berbasis pesanan selesai) dan `cashMovementRows()` (berbasis pembayaran/refund) | Selaras OD-09, semantik jelas | Perlu refactor RPT-01/02/03/11 dan KPI finance | **Disarankan** |
| C | `FinanceFormulaService` sebagai single source untuk FD-01..FD-14; KpiService/ReportDataset consume | Single source of truth, mencegah drift | Refactor lebih besar | **Disarankan sebagai target arsitektur** |

**Rekomendasi:** B + C. Jangan hanya patch FL-01 lama; implementasi harus mengikuti OD-09.

### 17.7 Acceptance criteria FL-01/OD-09
1. FD-01 dihitung dari pesanan selesai, bukan `amount_applied`.
2. Pesanan selesai belum dibayar masuk FD-01 dan FD-09, bukan FD-02.
3. Pesanan belum selesai sudah dibayar masuk FD-02, bukan FD-01/FD-09 jasa.
4. Pesanan batal tidak masuk FD-01; pembayaran/refund batal tetap masuk FD-02/FD-03.
5. Refund pesanan batal tidak mengurangi FD-05.
6. RPT-01/11/KPI dashboard merekonsiliasi dengan FD-01..FD-05.
7. Tes regresi mencakup skenario A-E di atas.


## 18. Data Integrity Rules

1. **Accrual revenue basis:** Pendapatan Jasa (FD-01) diakui saat pesanan bertransisi ke `selesai`, bukan saat pembayaran diterima.
2. **Cash basis separation:** Uang Masuk (FD-02) dan Kas Keluar (FD-03/FD-12) tetap berdasarkan transaksi kas aktual.
3. **No cash-as-revenue:** `amount_applied`/`amount_received` tidak boleh menjadi basis FD-01.
4. **Completion time authority:** waktu pengakuan memakai transisi `selesai` yang dapat diaudit (A-07). Sumber harus konsisten antara KPI, report, dan export.
5. **Final value authority:** nilai jasa final harus dikunci (A-08); perubahan setelah selesai memerlukan kebijakan koreksi/adjustment.
6. **Receivable timing:** piutang timbul saat jasa selesai; pembayaran di muka sebelum selesai tidak mengurangi piutang yang belum timbul.
7. **Void exclusion:** `void_at IS NULL` dan `deleted_at IS NULL` wajib untuk KPI aktif.
8. **Cancelled order exclusion:** pesanan `dibatalkan` dikeluarkan dari FD-01; pembayaran/refund tetap ada di kas sesuai aktual.
9. **No double refund deduction:** FD-04 hanya refund terkait pendapatan yang telah diakui.
10. **Expense dedup:** pengeluaran otomatis dengan `source_type+source_id+source_component` sama ditolak.
11. **Expense status independence:** status pengeluaran tidak otomatis mengikuti status transaksi sumber (Q-12.5).
12. **Refund liability separation:** FD-10 tidak masuk kas keluar atau laba rugi berjalan.
13. **Period consistency:** default bulanan, compare bulan sebelumnya, timezone Asia/Jakarta.
14. **Summary = detail:** agregasi ringkasan harus dapat ditelusuri ke baris detail.
15. **Audit trail:** create/correct/status/void/export/saldo awal wajib mencatat aktor, waktu, alasan, before/after.

## 19. Test Scenario Matrix

Semua skenario memakai asumsi periode Asia/Jakarta, data non-void kecuali disebut lain, dan nilai dalam Rupiah.

| ID | Skenario | Data awal / tindakan | Pendapatan (FD-01/04/05) | Piutang (FD-09) | Pengeluaran (FD-06) | Arus Kas (FD-02/03/11/12/13) | Laba Rugi (FD-07/08) | Laporan |
|---|---|---|---|---|---|---|---|---|
| TS-01 | Selesai, belum dibayar | Order selesai 100.000, belum ada pembayaran | FD-01 +100.000; FD-05 +100.000 | +100.000 | 0 | FD-02 0; FD-12 0 | +100.000 | Pendapatan bulan selesai; Arus Kas tidak berubah; Piutang muncul |
| TS-02 | Selesai, dibayar sebagian | Selesai 100.000, bayar 60.000 berhasil | FD-01 +100.000; FD-05 +100.000 | 40.000 | 0 | FD-02 +60.000 | +100.000 | Piutang sisa 40.000; kas masuk 60.000 |
| TS-03 | Sudah dibayar penuh sebelum selesai | Bayar 100.000 saat belum selesai; kemudian selesai | Saat bayar: FD-01 0. Saat selesai: FD-01 +100.000 | Saat bayar: 0 (belum timbul, A-09/OOD-09). Saat selesai: 0 | 0 | FD-02 +100.000 saat diterima | +100.000 pada periode selesai | Pendapatan periode selesai; kas periode bayar; tidak double count |
| TS-04 | Belum selesai, sudah dibayar | Bayar 100.000, status belum selesai | FD-01 0; FD-05 0 | Belum timbul | 0 | FD-02 +100.000 | 0 | Tampil sebagai uang muka/kas masuk; bukan pendapatan/piutang jasa |
| TS-05 | Batal, sudah dibayar, belum refund | Order batal, bayar 100.000 diterima, refund belum dibayar | FD-01 0; FD-04 0; FD-05 0 | 0 | 0 | FD-02 +100.000; FD-03 0; FD-10 bisa +100.000 jika refund diajukan | 0 | Bukan pendapatan; kas masuk tercatat; kewajiban refund terpisah |
| TS-06 | Batal, sudah dibayar, sudah refund | Sama TS-05, refund dibayar 100.000 | FD-01 0; FD-04 0; FD-05 0 | 0 | 0 | FD-02 +100.000; FD-03 +100.000; FD-12 +100.000 | 0 | Refund pesanan batal tidak mengurangi Pendapatan Bersih; kas keluar tercatat |
| TS-07 | Selesai akhir bulan, dibayar bulan berikutnya | Selesai 31 Jan 100.000, bayar 2 Feb 100.000 | Jan: FD-01 100.000. Feb: 0 | Akhir Jan: 100.000. Akhir Feb: 0 | 0 | Jan: FD-02 0. Feb: FD-02 100.000 | Jan: +100.000. Feb: 0 | Konsisten antar Pendapatan/Piutang/Arus Kas/Laba Rugi |
| TS-08 | Bayar sebagian lalu lunas periode berikutnya | Selesai Jan 100.000, bayar 60.000 Jan, 40.000 Feb | Jan: FD-01 100.000 | Akhir Jan: 40.000. Akhir Feb: 0 | 0 | Jan: +60.000. Feb: +40.000 | Jan: +100.000 | Pelunasan tidak menambah pendapatan |
| TS-09 | Uang muka bulan sebelumnya, selesai bulan berjalan | Bayar 100.000 Des, selesai Jan | Jan: FD-01 100.000 | Jan saat selesai: 0 jika lunas | 0 | Des: FD-02 100.000. Jan: 0 | Jan: +100.000 | Periode kas vs accrual berbeda; perlu alokasi uang muka |
| TS-10 | Batal setelah uang muka | Bayar 100.000, belum selesai, lalu batal | FD-01 0 | 0 | 0 | Kas masuk tetap 100.000; refund saat dibayar jadi FD-03 | 0 | Perlu kebijakan refund/uang muka; bukan pendapatan |
| TS-11 | Refund sebagian pesanan selesai | Selesai 100.000, bayar 100.000, refund dibayar 20.000 | FD-01 100.000; FD-04 20.000; FD-05 80.000 | 0 (atau sesuai kebijakan) | 0 | FD-02 100.000; FD-03 20.000 | 80.000 | Pendapatan turun oleh refund diakui; kas keluar tercatat |
| TS-12 | Refund penuh pesanan selesai | Selesai 100.000, refund dibayar 100.000 | FD-01 100.000; FD-04 100.000; FD-05 0 | 0/sesuai kebijakan | 0 | FD-03 100.000 saat dibayar | 0 | Kas masuk/kas keluar mengikuti aktual; pendapatan bersih nol |
| TS-13 | Void/soft-delete | Transaksi pembayaran/refund/pengeluaran/pesanan di-void | Dikeluarkan dari FD-01/04/05 aktif | Dikeluarkan dari FD-09 aktif | Dikeluarkan dari FD-06 aktif | Dikeluarkan dari FD-02/03/11/12 aktif | Ikut komponen aktif | Muncul di audit void, bukan KPI aktif |
| TS-14 | Koreksi transaksi | Koreksi nominal/status dengan audit trail | Ikut nilai before/after sesuai kebijakan OOD-10 | Ikut before/after | Ikut before/after | Ikut before/after | Ikut before/after | Wajib audit trail; periode koreksi/restatement sesuai OOD-10 |
| TS-15 | Beda periode accrual vs cash | Selesai Jan, bayar Feb, beban Jan | Jan diakui | Jan timbul | Jan jika beban terjadi | Feb kas masuk | Jan laba/rugi accrual | Semua 6 laporan konsisten dengan basisnya |
| TS-16 | Tunai dengan kembalian | Selesai 100.000, received 120.000, applied 100.000, change 20.000 | FD-01 100.000 | 0 | 0 | FD-02 120.000; change bukan pendapatan/kas keluar terpisah | 100.000 (sebelum beban) | amount_received vs amount_applied terpisah |
| TS-17 | Pending/kedaluwarsa | Pembayaran pending/kedaluwarsa 100.000 | FD-01 0 | Tidak berkurang | 0 | FD-02 0 | 0 | Tidak masuk pendapatan/kas/piutang pelunasan |
| TS-18 | Refund diajukan belum dibayar | Refund diajukan 50.000 | FD-04 0 | - | 0 | FD-03 0; FD-10 +50.000; FD-12 0 | 0 | Kewajiban refund terpisah; bukan kas keluar |
| TS-19 | Pengeluaran otomatis duplikat | Dua event dengan source sama | - | - | Hanya satu tercatat | Hanya satu kas keluar proxy | Hanya satu beban | Duplicate ditolak; audit tercatat |
| TS-20 | Q-12.5 biaya tidak dapat dikembalikan | Sumber batal, biaya aktual 30.000, tidak dapat dikembalikan | - | - | FD-06 +30.000; FD-14 +30.000 | FD-12 +30.000 (proxy) | -30.000 | Status pengeluaran tetap berlaku; tidak ikut batal sumber |
| TS-21 | Arus Kas dengan saldo awal | Saldo awal 1.000.000, masuk 240.000, keluar 130.000 | - | - | - | FD-13 1.110.000 | - | Saldo akhir valid hanya jika saldo awal terverifikasi |
| TS-22 | Saldo awal belum dikonfigurasi | Tidak ada opening balance | - | - | - | FD-13 tidak diklaim aktual | - | UI warning "Saldo awal belum dikonfigurasi" |
| TS-23 | FL-01 / OD-09 regression | Selesai non-batal 150.000 applied, batal 80.000 applied+refund 80.000, selesai 50.000 refund 10.000 | FD-01 150.000; FD-04 10.000; FD-05 140.000 | Sesuai sisa selesai | - | FD-02 sesuai received; FD-03 90.000 | Sesuai beban | RPT-01/11/KPI harus sama dengan FD; no cancelled leak/double deduction |
| TS-24 | Perbandingan bulan sebelumnya | Bulan ini vs bulan lalu tersedia | Delta FD-01/05 | Posisi akhir periode dibandingkan | Delta FD-06 | Delta FD-11/12/13 | Delta FD-07/08 | Persen null jika basis sebelumnya 0/tidak valid |
| TS-25 | Modal Owner masuk kas | Owner setor 5.000.000 ke Rekening Bank | FD-01 0; FD-05 0 | 0 | 0 | FD-11 +5.000.000 kategori modal; saldo bank naik | 0 | Kas Masuk Non-Operasional; bukan pendapatan Laba Rugi |
| TS-26 | Pinjaman diterima | Pinjaman 10.000.000 ke Rekening Bank | 0 | 0 | 0 | FD-11 +10.000.000 kategori pinjaman | 0 | Bukan Pendapatan Usaha; wajib kategori sumber |
| TS-27 | Transfer antar-akun | Saldo awal Bank 1.000.000, Tunai 100.000; transfer 300.000 Bank->Tunai | 0 | 0 | 0 | Bank: 1.000.000+0-0+0-300.000=700.000; Tunai: 100.000+0-0+300.000-0=400.000; total 1.100.000 | 0 | FD-13/FD-15. Bukan FD-11/FD-12; netral Pendapatan/Beban/total kas (OQ-02) |
| TS-28 | DP pesanan belum selesai lalu selesai | DP 30.000 saat belum selesai; pesanan selesai 100.000 | Saat DP: FD-01 0. Saat selesai: FD-01 +100.000 | Saat selesai: 70.000 (setelah DP diperhitungkan) | 0 | FD-02 +30.000 saat diterima | +100.000 periode selesai | DP = kewajiban uang muka sampai selesai (OOD-09) |
| TS-29 | DP pesanan batal, refund dibayar | DP 30.000, batal, refund dibayar 30.000 | FD-01 0; FD-04 0 | 0 | 0 | FD-02 +30.000; FD-03 +30.000 saat paid_at | 0 | Penyelesaian mengikuti transaksi aktual |
| TS-30 | Pendapatan Pengantaran terpisah | Pesanan selesai: laundry 100.000, antar 10.000 | FD-01A 100.000; FD-01B 10.000; FD-01 110.000 | 110.000 jika belum bayar | 0 | FD-02 sesuai bayar | +110.000 sebelum beban | Laundry dan pengantaran tidak digabung (OOD-11) |
| TS-31 | Biaya kurir dibayar | Kurir dibayar 8.000 (paid_at tercatat) | - | - | FD-06 +8.000 | FD-12 +8.000 saat paid_at; jika belum dibayar FD-12 0 | -8.000 | Beban terpisah dari Pendapatan Pengantaran |
| TS-32 | Pengeluaran dicatat belum dibayar, lalu dibayar sebagian | Beban valid 1.000.000 terjadi di periode beban; belum dibayar; lalu bayar 400.000 (`paid_at`) | - | - | FD-06 +1.000.000 pada periode beban; tidak bertambah saat pembayaran | Saat belum bayar: FD-12 0, saldo kas tidak berkurang. Saat bayar: FD-12 +400.000 saja; sisa 600.000 belum keluar kas | -1.000.000 pada periode beban (sebelum item lain) | OOD-06/FD-06/FD-12: beban vs kas dipisah; pembayaran tidak duplikasi |
| TS-33 | Aging piutang | Selesai 1 Jan, belum lunas 10 Jan; bayar sebagian 20 Jan | FD-01 di Jan | 0-7 hari sampai 8 Jan; 8-30 saat 10 Jan; sisa berkurang setelah bayar | 0 | Kas masuk saat bayar | - | Aging sejak selesai; lunas keluar aging (OOD-07) |
| TS-34 | Antar-jemput gratis, biaya aktual kurir | Pelanggan dapat antar-jemput gratis; kurir dibayar biaya aktual 15.000 | FD-01B 0; FD-01 tidak bertambah | 0 | FD-06 +15.000 (jika bisnis valid/dibayar sesuai kebijakan) | FD-12 +15.000 saat dibayar | -15.000 | `biaya_aktual` = beban operasional, bukan pendapatan (OQ-01) |
| TS-35 | Pendapatan Pengantaran nol tanpa tagihan pelanggan | Tidak ada biaya pengantaran ditagihkan ke pelanggan | FD-01B 0 | 0 | 0 | 0 | 0 | Jangan rekonstruksi historis dari biaya kurir (OQ-01) |
| TS-36 | Koreksi positif pesanan selesai (periode koreksi) | Pesanan selesai Jan 100.000; Feb ditemukan harus 120.000 | Jan tetap 100.000; Feb adjustment +20.000 | Bertambah 20.000 via transaksi koreksi | 0 | 0 kecuali ada pembayaran koreksi | Feb +20.000 adjustment | OQ-03: periode asal tetap; audit trail wajib |
| TS-37 | Koreksi negatif pesanan selesai (periode koreksi) | Pesanan selesai Jan 100.000; Feb dikoreksi menjadi 80.000 | Jan tetap 100.000; Feb adjustment -20.000 | Berkurang 20.000 via transaksi koreksi | 0 | Tergantung penyelesaian selisih bayar | Feb -20.000 adjustment | OQ-03: tidak batal+buat ulang |
| TS-38 | Koreksi mengubah piutang | Selesai 100.000, belum dibayar; koreksi +20.000 | Adjustment +20.000 periode koreksi | Piutang naik dari 100.000 ke 120.000 via transaksi koreksi | 0 | 0 | +20.000 | Dampak piutang lewat transaksi koreksi tersendiri (OQ-03) |
| TS-39 | Koreksi berkaitan dengan pembayaran sudah diterima | Selesai 100.000, sudah dibayar 100.000; koreksi +20.000 | Adjustment +20.000 periode koreksi | Piutang koreksi 20.000 (belum dibayar) | 0 | Kas masuk lama tetap; pembayaran tambahan jika ada dicatat saat diterima | +20.000 | Tidak ubah periode asal; selisih bayar dicatat terpisah (OQ-03) |
| TS-40 | Form Kas Masuk kategori wajib | Terima uang: bayar pelanggan/DP/modal/pinjaman/lain | Hanya pembayaran pelanggan/DP yang relevan ke konteks pendapatan; modal/pinjaman bukan pendapatan | - | - | Semua masuk FD-11 saat diterima dengan kategori | Modal/pinjaman tidak masuk Laba Rugi | OQ-04: 5 kategori wajib |


## 20. Implementation Roadmap

| Tahap | Lingkup | Deliverable | Dependensi | Exit criteria |
|---|---|---|---|---|
| 1 | Spesifikasi & validasi keuangan | Revisi spesifikasi OD-09 disetujui; audit data selesai; keputusan A-01..A-09/OOD ditutup | Review Owner | Owner sign-off |
| 2 | Audit data & desain accrual | Verifikasi sumber waktu `selesai` (riwayat/completed_at/tanggal_selesai), field nilai final, alokasi pembayaran, representasi uang muka; desain koreksi periode | Tahap 1 | Data gap terdokumentasi dan disetujui |
| 3 | Backend financial calculation & data consistency | `FinanceFormulaService`/refactor KpiSnapshot+ReportDataset; FD-01 accrual, FD-04/05/09 revisi; perbaikan FL-01; test TS-01..TS-24 | Tahap 2 | Semua tes keuangan lulus, KPI=report=export |
| 4 | Pendapatan & Piutang | Endpoint/UI Pendapatan accrual, piutang jasa selesai, pemisahan uang muka | Tahap 3 | OD-01, OD-09, OD-04 terpenuhi |
| 5 | Pengeluaran | Penyederhanaan Pengeluaran, dedup/audit Q-12.5, integrasi otomatis/manual | Tahap 3 | OD-08 terpenuhi |
| 6 | Laba Rugi & Arus Kas | Profit-loss accrual sederhana + margin; cash-flow saldo awal/kas masuk-keluar | Tahap 4-5, keputusan saldo awal | OD-02, OD-06 terpenuhi |
| 7 | Dashboard Keuangan & Laporan | 6 KPI cards, tren, perhatian, 6 paket laporan Owner, PDF/Excel konsisten | Tahap 4-6 | OD-04, OD-07 terpenuhi |
| 8 | Simplifikasi navigasi & integrasi frontend | 6 menu Owner, redirect route lama, modul non-keuangan disembunyikan | Tahap 7 | OD-05 terpenuhi |
| 9 | Regression, financial validation, UAT Owner | Full test matrix, rekonsiliasi accrual vs cash, UAT evidence, sign-off | Semua tahap | Owner menerima; tidak ada mismatch keuangan |

## 21. Keputusan Owner dan Outstanding Decisions

### 21.1 Keputusan Owner final

| ID | Keputusan | Tanggal | Alasan/rujukan | Status |
|---|---|---|---|---|
| OD-01 | Pisahkan Pendapatan Jasa, Refund, Pendapatan Bersih, dan Uang Masuk. | Final (Owner Directive awal) | Kejelasan semantik keuangan Owner. | Final |
| OD-02 | Arus Kas mencatat uang masuk, uang keluar, saldo awal, saldo akhir. | Final (Owner Directive awal) | Kontrol likuiditas. | Final |
| OD-03 | Pesanan dibatalkan tidak menghasilkan pendapatan jasa; pembayaran/refund tetap dicatat sesuai pergerakan uang. | Final (Owner Directive awal) | Mencegah pendapatan fiktif. | Final |
| OD-04 | Piutang menjadi KPI utama Dashboard Keuangan. | Final (Owner Directive awal) | Risiko piutang penting untuk UMKM. | Final |
| OD-05 | Modul non-keuangan tidak ditampilkan di navigasi Owner; fungsi internal tetap terbatas. | Final (Owner Directive awal) | Penyederhanaan UX Owner. | Final |
| OD-06 | Laba Rugi menampilkan margin keuntungan sederhana. | Final (Owner Directive awal) | Keterbacaan profitabilitas. | Final |
| OD-07 | Default periode bulanan dan perbandingan bulan sebelumnya. | Final (Owner Directive awal) | Ritme pelaporan Owner. | Final |
| OD-08 | Pengeluaran otomatis dan manual terintegrasi tanpa pencatatan ganda. | Final (Owner Directive awal) | Integritas beban. | Final |
| OD-09 | Pendapatan Jasa diakui saat jasa laundry selesai (accrual basis), bukan saat pembayaran diterima. Waktu transisi pesanan menjadi `selesai` adalah dasar tanggal pengakuan pendapatan. | 1 Des 2026 | Menyelaraskan pendapatan dengan penyelesaian jasa. | Final |
| OOD-01 | **Pengakuan Refund:** Refund mengurangi Pendapatan Bersih hanya ketika benar-benar dibayarkan. Gunakan `paid_at` sebagai dasar waktu pengakuan. Refund disetujui tapi belum dibayar dicatat sebagai Kewajiban Refund. Refund atas pesanan yang belum pernah menghasilkan pendapatan yang diakui tidak boleh mengurangi Pendapatan Bersih. Arus Kas mencatat pengeluaran refund ketika benar-benar dibayar. | 1 Des 2026 | Konsistensi cash-out dan pencegahan pengurangan pendapatan yang tidak diakui. | Final |
| OOD-02 | **Cakupan Beban Usaha:** Seluruh pengeluaran bisnis yang valid masuk Beban Usaha (operasional, perlengkapan, listrik, air, gaji, pemeliharaan, transportasi, biaya bisnis lainnya). Pengeluaran pribadi Owner bukan otomatis pengeluaran bisnis. Pengeluaran otomatis/manual tidak boleh terduplikasi. Koreksi transaksi wajib jejak audit. | 1 Des 2026 | Kelengkapan beban usaha. | Final |
| OOD-03 | **Saldo Awal:** Saldo awal dicatat per akun kas. Setiap saldo awal memiliki tanggal efektif. Saldo akhir = saldo awal + kas masuk - kas keluar. Saldo akhir dibawa menjadi saldo awal periode berikutnya. Jangan membuat/mengasumsikan saldo tanpa sumber data. | 1 Des 2026 | Keakuratan Arus Kas. | Final |
| OOD-04 | **Kelompok Akun Kas:** Tiga kelompok: Tunai, Rekening Bank, E-wallet. Masing-masing punya saldo awal, kas masuk, kas keluar, saldo akhir sendiri. Transfer antar-akun bukan pendapatan maupun pengeluaran; dicatat sebagai perpindahan saldo antar-akun. | 1 Des 2026 | Klasifikasi kas yang jelas. | Final |
| OOD-05 | **Kas Masuk:** Seluruh penerimaan uang aktual bisnis dicatat sebagai Kas Masuk, termasuk pembayaran pelanggan, uang muka pelanggan, pembayaran pesanan belum selesai, pembayaran pesanan kemudian dibatalkan, tambahan modal Owner, pinjaman/pendanaan, penerimaan sah lainnya. Setiap penerimaan wajib punya sumber/kategori. Modal dan pinjaman bukan Pendapatan Jasa dan bukan pendapatan Laba Rugi. Pembayaran pending/gagal/belum diterima tidak dicatat sebagai Kas Masuk. | 1 Des 2026 | Kelengkapan kas masuk dan pemisahan modal/pinjaman. | Final |
| OOD-06 | **Kas Keluar:** Berdasarkan tanggal pembayaran aktual. Pengeluaran belum dibayar tidak mengurangi kas. Tanggal pencatatan pengeluaran dan tanggal pembayaran harus dibedakan. Pembayaran sebagian dicatat sebesar nominal yang benar-benar dibayar. Diperlukan status pembayaran dan waktu pembayaran, termasuk kebutuhan `paid_at`. | 1 Des 2026 | Keakuratan kas keluar aktual. | Final |
| OOD-07 | **Aging Piutang:** Kelompok 0–7 hari, 8–30 hari, >30 hari. Umur dihitung sejak pesanan berubah menjadi `selesai`, bukan sejak dibuat. Piutang lunas tidak masuk aging. Pembayaran sebagian mengurangi sisa piutang. | 1 Des 2026 | Monitoring piutang yang operasional. | Final |
| OOD-08 | **Modul Internal:** Modul BI teknis/internal tetap dipertahankan. Akses via route dan permission khusus. Hanya Admin/pengguna berwenang. Tidak tampil di navigasi Owner. Jangan hapus fungsi internal hanya karena bukan 6 menu utama. | 1 Des 2026 | Keamanan dan kontinuitas operasional. | Final |
| OOD-09 | **Uang Muka Pelanggan:** DP untuk pesanan belum selesai dicatat sebagai kewajiban Uang Muka Pelanggan, bukan Pendapatan Jasa. Penerimaannya tetap Kas Masuk. Saat pesanan selesai, DP diperhitungkan terhadap pendapatan dan piutang. Jika pesanan dibatalkan, penyelesaian DP mengikuti transaksi aktual, termasuk refund bila benar-benar dibayarkan. | 1 Des 2026 | Pemisahan accrual, kas, dan kewajiban. | Final |
| OOD-10 | **Koreksi Periode Sebelumnya:** Koreksi dicatat sebagai penyesuaian pada periode saat koreksi dilakukan. Periode asal tidak diubah. Laporan periode tertutup tetap stabil. Riwayat koreksi wajib disimpan untuk audit, termasuk nilai sebelum/sesudah dan alasan koreksi. | 1 Des 2026 | Stabilitas laporan dan auditability. | Final |
| OOD-11 | **Pendapatan Pengantaran:** Biaya antar-jemput yang dibebankan kepada pelanggan dicatat terpisah sebagai Pendapatan Pengantaran. Tetap masuk total pendapatan usaha. Jangan digabung dengan Pendapatan Laundry. Biaya kurir yang dibayar dicatat terpisah sebagai pengeluaran. | 1 Des 2026 | Pemisahan komponen pendapatan. | Final |

### 21.2 Rekomendasi agent (non-final)

| ID | Rekomendasi | Alasan | Status |
|---|---|---|---|
| R-01 | Sumber waktu `selesai`: `riwayat_status_pesanan.tanggal_perubahan` authoritative, fallback `completed_at` lalu `tanggal_selesai`. | Auditability; V2 OrderService menulis ketiganya. | Rekomendasi, verifikasi data historis |
| R-02 | Nilai jasa final kanonik: `pesanan.total_harga` komponen laundry setelah diskon dialokasikan; validasi terhadap detail/alokasi diskon. | V2 menetapkan `total_harga=subtotal-diskon`; perlu memastikan alokasi komponen/edge case. | Rekomendasi, verifikasi edge case |
| R-03 | Tabel `cash_accounts`, `cash_opening_balances`, ledger mutasi kas, dan `cash_transfers` (dua sisi). | Mendukung OOD-03/04/OQ-02/FD-13/FD-15. | Rekomendasi desain |
| R-04 | Tambah `paid_at`, `payment_status`, `paid_amount`, `remaining_amount`/riwayat pembayaran parsial pada pengeluaran; pisahkan `incurred_at/tanggal_beban` dari `paid_at`. | OOD-06/FD-06/FD-12; skema belum ada. | Rekomendasi desain |
| R-05 | Representasikan uang muka sebagai kewajiban/ledger terkait pesanan/pembayaran. | OOD-09/FD-16. | Rekomendasi desain |
| R-06 | Tabel `order_adjustments`/audit koreksi: entity, periode asal, periode koreksi, before/after/delta, alasan, aktor, dampak piutang/pembayaran. | OQ-03/FD-17. | Rekomendasi desain |

### 21.3 Pertanyaan terbuka yang masih membutuhkan keputusan Owner

| ID | Pertanyaan | Konteks | Dampak jika tidak diputuskan |
|---|---|---|---|
| - | **Tidak ada pertanyaan bisnis terbuka yang tersisa pada revisi ini.** | OQ-01–OQ-04 sudah diputuskan Owner. Gap yang tersisa adalah desain teknis/implementasi, bukan keputusan bisnis. | - |


## 22. Ringkasan Validasi dan Kesiapan

### 22.1 Hasil validasi FD-01A–FD-17

| FD | Status | Catatan audit |
|---|---|---|
| FD-01A Pendapatan Laundry | Siap desain | OD-09 accrual saat selesai. Nilai final **setelah diskon dialokasikan** (bukan subtotal kotor). Koreksi +/- OQ-03 via adjustment periode koreksi. |
| FD-01B Pendapatan Pengantaran | Siap desain (kebijakan saat ini = 0) | OQ-01: antar-jemput gratis; `biaya_aktual` kurir = beban, bukan pendapatan. OOD-11 bersyarat hanya jika ada tagihan sah masa depan. |
| FD-01 Total | Siap desain | FD-01A+FD-01B; saat ini FD-01B=0. |
| FD-02 Uang Masuk | Siap desain | OOD-05/OQ-04 kategori wajib; modal/pinjaman bukan pendapatan Laba Rugi. |
| FD-03 Refund Dibayar | Siap desain | OOD-01 `paid_at`. |
| FD-04 Refund Diakui | Siap desain | OOD-01: dibayar dan terkait pendapatan diakui. |
| FD-05 Pendapatan Bersih | Siap desain | FD-01-FD-04. |
| FD-06 Beban Usaha | Siap desain dengan gap implementasi | OOD-02/06. Beban diakui pada periode terjadinya beban; kas keluar hanya saat `paid_at` (FD-12). Belum dibayar tidak mengurangi kas; bayar sebagian hanya nominal dibayar; tidak duplikasi. |
| FD-07 Laba/Rugi | Siap desain | FD-05-FD-06. |
| FD-08 Margin Laba | Siap desain | Null jika FD-05<=0. |
| FD-09 Piutang | Siap desain | OOD-07/09/OQ-03; timbul saat selesai; aging sejak selesai; koreksi via transaksi koreksi tersendiri. |
| FD-10 Kewajiban Refund | Siap desain | OOD-01. |
| FD-11 Kas Masuk Eksternal | Siap desain dengan gap implementasi | OOD-04/05/OQ-04; transfer bukan kas masuk. |
| FD-12 Kas Keluar Eksternal | Siap desain dengan gap implementasi | OOD-06/OQ-02; `paid_at`/status pembayaran parsial pengeluaran belum ada di skema. |
| FD-13 Saldo Akhir Kas per Akun | Siap desain dengan gap implementasi | `Saldo Awal + Kas Masuk Eksternal - Kas Keluar Eksternal + Transfer Masuk - Transfer Keluar`. Saldo awal per akun/ledger/transfer belum ada. |
| FD-14 Biaya Aktual Transaksi Batal | Siap desain | Bagian FD-06; kas keluar mengikuti FD-12. |
| FD-15 Transfer Antar Akun | Siap desain dengan gap implementasi | OQ-02: mutasi tersendiri, dua sisi, netral total kas/Pendapatan/Beban. |
| FD-16 Kewajiban Uang Muka Pelanggan | Siap desain dengan gap implementasi | OOD-09: kewajiban sampai selesai/alokasi; bukan pendapatan. |
| FD-17 Adjustment Koreksi Pesanan | Siap desain dengan gap implementasi | OQ-03: delta periode koreksi; periode asal tetap; audit trail wajib. |

### 22.2 Temuan audit koreksi v1.4.0-draft

- **FD-13 diperbaiki:** formula saldo akhir akun kini eksplisit menyertakan `+ Transfer Masuk - Transfer Keluar`; transfer tidak masuk FD-11/FD-12; contoh numerik Bank 1.000.000/Tunai 100.000/transfer 300.000 diverifikasi.
- **FD-01A ditegaskan:** pendapatan laundry menggunakan nilai final setelah diskon dialokasikan, bukan subtotal kotor; ditambah kontrol anti dobel/lewat diskon dan contoh numerik.
- **FD-06 ditegaskan:** pemisahan periode pengakuan beban (Laba Rugi) vs `paid_at` pembayaran aktual (Arus Kas); beban belum dibayar tetap FD-06, bukan FD-12; pembayaran sebagian hanya mengurangi kas sebesar nominal dibayar; pembayaran tidak menciptakan beban baru.
- **FD-15/16/17 ditambahkan** sebagai formula pendukung desain untuk transfer, uang muka, dan adjustment koreksi.
- **Konsistensi dicek:** FD-01A–FD-17, 6 menu Owner, Laba Rugi/Arus Kas, TS-01–TS-40. Stale OQ-02–OQ-04 di §21.3 dihapus; tidak ada pertanyaan bisnis terbuka tersisa.

### 22.3 Gap teknis yang masih ada (bukan keputusan bisnis)

- `Pengeluaran` belum memiliki `paid_at`, `payment_status`, `paid_amount`/riwayat pembayaran parsial; field `tanggal` belum tentu merepresentasikan tanggal terjadinya beban secara tegas (gap OOD-06/FD-06/FD-12).
- Tidak ada tabel/master saldo awal akun kas, ledger mutasi kas per akun, transfer antar-akun dua sisi, kategori penerimaan non-operasional, kewajiban uang muka eksplisit, atau model adjustment koreksi pesanan (OOD-03/04/05/09/OQ-02/03/04).
- `PaymentReconciliation.syncReconciliation()` menghitung piutang tanpa syarat pesanan selesai - tidak selaras FD-09.
- `ReportDataset::actualMoneyRows()` dan KPI finance lama masih cash/applied-based; perlu refactor ke FD accrual/cash terpisah.
- Paritas transisi `selesai` V1/V2 dan sumber timestamp authoritative masih perlu verifikasi data historis (A-07/R-01).
- Alokasi diskon order-level ke komponen laundry/pengantaran perlu aturan data kanonik saat komponen pengantaran masa depan aktif; saat ini OQ-01 membuat FD-01B=0.

### 22.4 Kesiapan

**Kesimpulan: READY FOR OWNER REVIEW**

Alasan: audit koreksi formula telah diterapkan pada FD-13, FD-01A, FD-06, Arus Kas, dan contoh numerik. OD-01–OD-09, OOD-01–OOD-11, OQ-01–OQ-04 tetap Final. Tidak ada pertanyaan bisnis terbuka tersisa. Gap tersisa adalah teknis/implementasi dan tidak mengubah keputusan bisnis. Dokumen ini **belum disetujui final**; persetujuan final tetap kewenangan Owner.

---

*Dokumen ini disiapkan untuk Owner Review. Tidak ada perubahan kode, skema database, API, permission, atau data produksi yang dilakukan dalam tahap ini. Persetujuan final tetap menjadi kewenangan Owner.*
