# Proposal Penyelarasan PRD v2.0.0 — Pemuda Laundry

| Informasi | Detail |
|---|---|
| Judul | PRD Alignment Proposal v2.0.0 |
| Produk | Pemuda Laundry |
| Versi dokumen | 1.1.0 |
| Tanggal | 29 November 2026 |
| Status | **P-01 s.d. P-18 disetujui Owner sebagai dasar revisi PRD. PRD resmi belum diubah.** |
| Baseline resmi | PRD v2.0.0 (`docs/prd/prd-2.0.md`) — **tidak diubah** pada tugas ini |
| Acuan keputusan | `docs/bi/BI_AUDIT_DECISION_LOG.md` revisi 1.3.0 (Q-01 s.d. Q-30, Q-09.5, Q-12.5 versi terbaru, detail lanjutan, dan persetujuan P-01 s.d. P-18) |
| Acuan BI | `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md` revisi 2.0.0-r4 |
| Acuan teknis | `docs/bi/BI_DATA_READINESS_AUDIT.md`, `docs/bi/BI_IMPLEMENTATION_READINESS.md`, `docs/bi/BI_IMPLEMENTATION_ROADMAP.md` |
| Sifat pekerjaan | Dokumentasi, audit, dan perencanaan. Tidak ada kode, migration, database, API, konfigurasi, backfill, dashboard, atau laporan yang dibuat/diubah. |

---

## 1. Ringkasan Tujuan Perubahan

Proposal ini bertujuan menyelaraskan **PRD v2.0.0** dengan keputusan Owner yang telah final dan dengan spesifikasi BI yang telah disusun. Owner telah menyetujui **seluruh P-01 s.d. P-18 sebagai dasar penyelarasan dan revisi PRD**. Persetujuan tersebut **bukan** persetujuan implementasi teknis dan **tidak** mengubah PRD resmi pada tugas ini. Hasil revisi PRD wajib ditinjau Owner sebelum ditetapkan sebagai versi resmi.

Ruang lingkup penyelarasan meliputi:

1. Identitas dan agregasi pelanggan serta layanan (P-01, P-08, P-14, P-17).
2. Status produksi, sub-status, pembatalan, konfirmasi selesai, dan audit trail (P-02, P-03, P-04, P-16, P-18).
3. Pembayaran, verifikasi, kedaluwarsa, pembayaran ulang, dan riwayat percobaan (P-11).
4. Refund dan pemisahan uang aktual dari nilai pesanan (P-05, P-12).
5. Pengeluaran otomatis/manual, status pengeluaran independen, dan biaya aktual transaksi batal (P-13).
6. Diskon, alokasi proporsional, dan presisi pembulatan (P-07).
7. Wilayah logistik (P-15).
8. Periode, pelabelan, drill-down, dan ekspor laporan (P-06, P-09, P-10).

Prinsip penting: **perubahan PRD tidak dijadikan alasan untuk mengimplementasikan BI sebelum integritas data sumber tervalidasi.**

---

## 2. Kondisi PRD Saat Ini

PRD v2.0.0 berstatus “Draft kebutuhan bisnis” dan menjadi acuan resmi proses operasional, keuangan, dan BI. Kondisi yang relevan:

| Bagian PRD | Kondisi saat ini | Kesenjangan utama |
|---|---|---|
| 4.4 Ketentuan Nota | Satu layanan = satu nota; beberapa layanan = pesanan terpisah | Bertentangan dengan Q-03: satu pesanan dapat memuat beberapa layanan dan BI per baris layanan |
| 4.1, 19 | Data pelanggan masih berupa snapshot pada pesanan | Tidak ada kewajiban master pelanggan dan `customer_id`; pemetaan historis belum diatur |
| 6.1 | Alur MENUNGGU → GILIRAN DICUCI → DICUCI → DIKERINGKAN → FINISHING → SELESAI | Q-04 menetapkan Menunggu → Diproses → Finishing → Selesai; `siap_diambil` belum menjadi sub-status |
| 6.2, 6.3, 7 | SELESAI setelah pakaian diterima; batal hanya di MENUNGGU; antar-jemput terpisah | Belum mengatur pelaku konfirmasi selesai dan jejak audit yang seragam |
| 8.3–8.6 | Status BELUM BAYAR/SUDAH BAYAR; pembayaran berhasil dialokasikan | Tidak mengatur verifikasi per role, pending 1 jam, kedaluwarsa, pembayaran ulang, dan percobaan pembayaran |
| 9.1–9.3 | Refund 100%, hanya Owner, transaksi terpisah | “100%” dapat ditafsirkan sebagai nilai pesanan, bukan pembayaran berhasil yang diterima; pesanan batal belum dinyatakan berpiutang 0 |
| 10 | Mekanisme diskon mengikuti aturan lama | Belum mengatur jenis diskon, alokasi proporsional per layanan, batas maksimal, dan sisa pembulatan |
| 11.1–11.2 | Seluruh biaya usaha dapat dicatat | Tidak membedakan otomatis/manual, nominal aktual, sumber transaksi, anti-duplikasi, dan status pengeluaran |
| 12.2 | Indikator bisnis tersedia secara umum | Belum membedakan pesanan vs baris layanan, belum ada definisi kohort, pending/kedaluwarsa, dan biaya transaksi batal |
| 13.5 | Istilah “Selisih Pendapatan dan Pengeluaran” sudah benar di PRD | Implementasi UI masih memakai “Laba Bersih”; perlu penegasan |
| 14.1–14.4 | Periode, perbandingan, drill-down, PDF, dan Excel sudah diatur | Belum menetapkan zona waktu, batas periode, cakupan format, dan laporan audit void/percobaan pembayaran/status pengeluaran |
| 19 | Prinsip konsistensi data transaksi | Belum ada definisi void, perlakuan pelaporan, dan filter KPI aktif |

---

## 3. Konflik atau Kesenjangan yang Ditemukan

| Jenis | ID | Ringkasan | Bersifat |
|---|---|---|---|
| Konflik aturan langsung | P-01, P-02, P-03, P-11, P-13 | PRD dan keputusan Owner berbeda secara nyata | Perubahan aturan |
| Ambiguitas yang berisiko salah hitung | P-05, P-07, P-12, P-16, P-17 | Teks PRD dapat ditafsirkan lebih dari satu cara | Penegasan + tambahan aturan |
| Kesenjangan implementasi | P-04, P-06, P-09, P-10, P-18 | Aturan PRD sudah benar atau hampir benar, tetapi belum ditegakkan/diterapkan konsisten | Penegasan teknis/UI |
| Kesenjangan data master | P-14, P-15 | PRD belum mewajibkan master pendukung yang dibutuhkan BI | Penambahan kebutuhan |
| Kesenjangan BI lanjutan | P-08, P-17 | Definisi KPI belum cukup spesifik untuk menghasilkan angka yang dapat direkonsiliasi | Penambahan definisi |

Catatan khusus:

- **Q-09.5** menambahkan siklus pembayaran ulang pada pesanan yang sama. PRD v2.0.0 tidak memuat konsep “percobaan pembayaran”, sehingga P-11 tidak cukup hanya menambah status kedaluwarsa.
- **Q-12.5 versi terbaru** menggantikan aturan lama “semua pengeluaran otomatis ikut dibatalkan”. P-13 wajib menuliskan aturan baru: status pengeluaran terpisah; pembatalan hanya jika biaya belum benar-benar dikeluarkan; biaya yang sudah dikeluarkan dan tidak dapat dikembalikan tetap tercatat dan masuk laporan.
- Detail lanjutan Q-09.5 dan Q-12.5 sudah ditetapkan Owner dan menjadi bagian dari dasar revisi ini. Catatan teknis pada Bagian 10.2 hanya mengidentifikasi field/relasi yang belum tersedia; tidak menambah keputusan bisnis baru.

---

## 4. Usulan Perubahan P-01 s.d. P-18

### P-01 — Ketentuan Nota dan Baris Layanan

- **Bagian PRD:** 4.4 Ketentuan Nota.
- **Teks/aturan saat ini:** satu layanan = satu nota; beberapa layanan = pesanan terpisah.
- **Usulan perubahan:** ubah agar satu pesanan dapat memuat beberapa baris layanan pada satu nota; definisikan “jumlah pesanan” dan “jumlah baris layanan” sebagai dua metrik berbeda.
- **Alasan perubahan:** Q-03 menetapkan satu pesanan dapat berisi beberapa layanan dan BI dilakukan per baris layanan. Tanpa perubahan, KPI layanan dan nilai transaksi akan salah agregasi.
- **Dampak teknis:**
  - Aplikasi: form pesanan dan nota mendukung beberapa baris.
  - Database: relasi `order_item`/baris layanan dengan nominal dan kuantitas.
  - API: payload pembuatan pesanan menerima array layanan.
  - UI: nota dan rincian pesanan menampilkan banyak baris.
  - BI: katalog F/KPI memisahkan pesanan, baris, kuantitas, dan nilai layanan.
- **Risiko jika tidak diubah:** laporan “layanan terlaris” dan total nilai layanan tidak dapat direkonsiliasi.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-02 — Alur Status Produksi Utama

- **Bagian PRD:** 6.1 Alur Status Pesanan.
- **Teks/aturan saat ini:** MENUNGGU → GILIRAN DICUCI → DICUCI → DIKERINGKAN → FINISHING → SELESAI.
- **Usulan perubahan:** ganti alur utama menjadi Menunggu → Diproses → Finishing → Selesai; tetapkan pemetaan status lama untuk data historis.
- **Alasan perubahan:** Q-04(final) menyederhanakan status produksi. Status lama masih tersimpan di data historis dan perlu diterjemahkan tanpa mengubah makna.
- **Dampak teknis:**
  - Aplikasi: validasi transisi status dan pemicu otomatis.
  - Database: enum/status master + tabel pemetaan historis.
  - API: daftar status yang diterima dan validasi transisi.
  - UI: label dan filter status.
  - BI: KPI antrean, WIP, dan finishing memakai status baru.
- **Risiko jika tidak diubah:** KPI antrean salah dan migrasi status gagal saat enum diselaraskan.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-03 — Sub-status `siap_diambil`

- **Bagian PRD:** 6.1 Alur Status Pesanan.
- **Teks/aturan saat ini:** `siap_diambil` tidak tercantum sebagai bagian alur.
- **Usulan perubahan:** tambahkan `siap_diambil` sebagai sub-status Finishing, bukan status utama terpisah.
- **Alasan perubahan:** Q-05 menetapkan sub-status tersebut agar dashboard dapat menampilkan agregat Finishing sekaligus rincian kesiapan pengambilan.
- **Dampak teknis:**
  - Aplikasi: transisi Finishing ke sub-status.
  - Database: kolom/relasi sub-status.
  - API: field `sub_status` pada payload status.
  - UI: tampilan agregat dan rincian.
  - BI: KPI finishing = induk; KPI siap diambil = rincian, tanpa double count.
- **Risiko jika tidak diubah:** pesanan siap diambil tidak dapat dibedakan dari finishing aktif.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-04 — Validasi Pembatalan

- **Bagian PRD:** 6.3 Pembatalan Pesanan.
- **Teks/aturan saat ini:** pembatalan hanya saat MENUNGGU.
- **Usulan perubahan:** tidak mengubah aturan; tegaskan bahwa sistem wajib menolak pembatalan di luar Menunggu dan mencatat percobaan pembatalan yang ditolak.
- **Alasan perubahan:** Q-06 menguatkan aturan yang sudah ada; implementasi saat ini belum membatasi status secara konsisten.
- **Dampak teknis:**
  - Aplikasi: validasi server-side.
  - Database: jejak percobaan pembatalan opsional untuk audit.
  - API: kode error yang jelas.
  - UI: tombol batal hanya tersedia saat Menunggu.
  - BI: jumlah pesanan batal hanya berasal dari transisi valid.
- **Risiko jika tidak diubah:** angka pembatalan dan refund menjadi tidak dapat dipertanggungjawabkan.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-05 — Refund 100% dan Pemisahan Transaksi

- **Bagian PRD:** 9.1–9.3 Refund.
- **Teks/aturan saat ini:** refund 100%, tanpa potongan, hanya Owner, dan tercatat sebagai transaksi keuangan tersendiri.
- **Usulan perubahan:** tegaskan bahwa “100%” berarti seluruh **pembayaran berhasil yang benar-benar diterima** untuk pesanan tersebut, bukan 100% nilai pesanan jika pelanggan belum membayar penuh; sisa tagihan pesanan batal menjadi 0 dan tidak ditagihkan.
- **Alasan perubahan:** Q-07 dan Q-16. Tanpa penegasan, refund dapat melebihi kas yang diterima dan piutang pesanan batal tetap tampak.
- **Dampak teknis:**
  - Aplikasi: alur refund dengan persetujuan Owner.
  - Database: tabel refund terpisah, relasi ke pesanan dan percobaan pembayaran.
  - API: endpoint pengajuan/persetujuan refund.
  - UI: formulir refund dengan validasi nominal maksimal.
  - BI: refund tidak masuk pendapatan; piutang batal = 0.
- **Risiko jika tidak diubah:** kas keluar overstated dan laporan piutang tidak konsisten.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-06 — Label Selisih Pendapatan dan Pengeluaran

- **Bagian PRD:** 13.5 Laporan Selisih.
- **Teks/aturan saat ini:** PRD sudah menggunakan istilah “Selisih Pendapatan dan Pengeluaran”, bukan laba bersih.
- **Usulan perubahan:** tidak mengubah aturan; tegaskan bahwa seluruh UI, laporan, ekspor PDF/Excel, dan tooltip harus memakai istilah yang sama dan tidak menampilkan “Laba Bersih”.
- **Alasan perubahan:** Q-17. Implementasi dashboard saat ini masih memakai label “Laba Bersih”.
- **Dampak teknis:**
  - Aplikasi: tidak ada perubahan logika perhitungan.
  - Database: tidak ada.
  - API: nama metadata laporan diselaraskan.
  - UI: label kartu dan judul ekspor diganti.
  - BI: definisi KPI dan metadata laporan identik.
- **Risiko jika tidak diubah:** Owner dapat mengartikan angka sebagai laba akuntansi.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-07 — Jenis, Alokasi, dan Presisi Diskon

- **Bagian PRD:** 10 Kebijakan Diskon.
- **Teks/aturan saat ini:** mekanisme dan jenis diskon mengikuti aturan yang sudah diterapkan; laporan menampilkan total dan rincian per pesanan.
- **Usulan perubahan:** tambahkan jenis diskon (`persen`/`nominal`), nilai asli, nominal final, batas maksimal subtotal, alokasi proporsional ke baris layanan, dan metode deterministik distribusi sisa pembulatan sehingga total alokasi sama persis dengan diskon pesanan.
- **Alasan perubahan:** Q-14, Q-15, dan Q-29. Tanpa algoritma presisi, nilai neto per layanan dapat berbeda Rp1 dari total diskon.
- **Dampak teknis:**
  - Aplikasi: kalkulator diskon dan validasi batas.
  - Database: kolom jenis/nilai dan alokasi per baris.
  - API: payload diskon eksplisit, bukan hanya angka final.
  - UI: input persen/nominal dan rincian alokasi.
  - BI: laporan diskon per jenis dan rekonsiliasi alokasi = 0 selisih.
- **Risiko jika tidak diubah:** nilai layanan, penerimaan, dan laporan diskon tidak dapat direkonsiliasi.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-08 — Definisi Pesanan vs Baris Layanan pada KPI

- **Bagian PRD:** 12.2 Indikator Bisnis.
- **Teks/aturan saat ini:** “Jumlah pesanan”, “Layanan paling populer”, dan “Jumlah penggunaan setiap layanan” belum didefinisikan secara eksplisit.
- **Usulan perubahan:** tambahkan definisi: jumlah pesanan = `COUNT(DISTINCT pesanan)`; jumlah baris layanan = `COUNT(order_item)`; kuantitas = `SUM(kuantitas)`; nilai layanan = nilai neto setelah alokasi diskon.
- **Alasan perubahan:** Q-03 menetapkan BI per baris layanan. Definisi ganda saat ini menyebabkan “layanan terlaris” ambigu.
- **Dampak teknis:**
  - Aplikasi: tidak ada perubahan alur utama.
  - Database: bergantung pada P-01.
  - API: parameter agregasi yang jelas.
  - UI: label metrik diperjelas.
  - BI: katalog F/KPI dan drill-down memakai grain yang berbeda secara sadar.
- **Risiko jika tidak diubah:** dashboard dapat menghitung layanan dengan `COUNT(*)` pesanan.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-09 — Periode dan Zona Waktu Laporan

- **Bagian PRD:** 14.1–14.2 Periode dan Perbandingan.
- **Teks/aturan saat ini:** harian, mingguan, bulanan, tahunan, rentang khusus; perbandingan antarperiode tersedia.
- **Usulan perubahan:** tidak mengubah daftar periode; tegaskan zona waktu `Asia/Jakarta`, minggu Senin–Minggu, batas inklusif pada tanggal awal dan akhir, serta metadata judul laporan yang menyebut basis tanggal (pesanan, pembayaran, refund, pengeluaran).
- **Alasan perubahan:** Q-17. Periode yang tidak eksplisit menyebabkan angka harian berbeda antarhalaman.
- **Dampak teknis:**
  - Aplikasi: konversi timezone terpusat.
  - Database: tidak ada perubahan struktur.
  - API: filter `start`/`end` dan timezone eksplisit.
  - UI: label periode dan metadata.
  - BI: satu fungsi periode untuk semua KPI dan ekspor.
- **Risiko jika tidak diubah:** rekonsiliasi harian dan perbandingan periode tidak deterministik.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-10 — Cakupan Ekspor PDF dan Excel

- **Bagian PRD:** 14.4 Ekspor Laporan.
- **Teks/aturan saat ini:** PDF untuk arsip/ringkasan; Excel untuk pengolahan rincian; keduanya tersedia untuk semua periode.
- **Usulan perubahan:** tidak mengubah format; tegaskan cakupan: PDF memuat ringkasan + metadata + rincian sesuai jenis laporan; Excel memuat rincian transaksi + ringkasan; keduanya memakai query dan filter yang sama dengan dashboard.
- **Alasan perubahan:** Q-25. Ekspor yang berbeda dari dashboard dapat menyesatkan Owner.
- **Dampak teknis:**
  - Aplikasi: layanan ekspor terpusat.
  - Database: tidak ada perubahan struktur.
  - API: endpoint ekspor dengan parameter identik.
  - UI: tombol ekspor pada setiap laporan.
  - BI: uji kesetaraan angka PDF = Excel = dashboard.
- **Risiko jika tidak diubah:** laporan formal dan analisis mandiri berbeda angka.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-11 — Verifikasi, Kedaluwarsa, Pembayaran Ulang, dan Riwayat Percobaan

- **Bagian PRD:** 8.3 Status Pembayaran dan 8.6 Ketentuan Perhitungan.
- **Teks/aturan saat ini:** hanya BELUM BAYAR/SUDAH BAYAR; pembayaran menunggu/dibatalkan tidak dihitung; pembayaran sama tidak dihitung berulang. Tidak ada aturan verifikasi transfer/QRIS, pending 1 jam, kedaluwarsa, atau pembayaran ulang.
- **Usulan perubahan:** tambahkan status/penanda `menunggu`, `berhasil`, `dibatalkan`, `kedaluwarsa`; verifikasi transfer/QRIS oleh Owner/Admin; Karyawan hanya mencatat; batas 1 jam sejak pesanan dibuat untuk percobaan awal; kedaluwarsa tidak diverifikasi normal; pembukaan kembali hanya Owner dengan alasan dan audit; pembayaran ulang pada pesanan yang sama membentuk percobaan baru dengan jendela 1 jam dan riwayat yang tetap tersimpan; satu percobaan dihitung sekali dan total `amount_applied` per pesanan tidak melebihi `total_harga`.
- **Alasan perubahan:** Q-08, Q-09, dan Q-09.5. Tanpa identitas percobaan, riwayat pembayaran tidak dapat ditelusuri dan pembayaran ulang berisiko double count.
- **Dampak teknis:**
  - Aplikasi: mesin kedaluwarsa, pembayaran ulang, dan verifikasi berbasis role.
  - Database: `expires_at` per percobaan, `id_percobaan`, `parent_attempt_id`, `attempt_no`, `is_latest_attempt`, verifikator, alasan, idempotency.
  - API: endpoint verifikasi, penolakan, pembayaran ulang, dan pembukaan kembali Owner.
  - UI: riwayat percobaan per pesanan dan indikator sisa waktu.
  - BI: KPI percobaan pending/kedaluwarsa/ulang; penerimaan hanya dari percobaan berhasil.
- **Keputusan lanjutan yang belum diisi:** titik awal jendela 1 jam pada pembayaran ulang dan perlakuan dana dari percobaan kedaluwarsa yang benar-benar diterima. Rekomendasi ada di log keputusan; belum diterapkan.
- **Risiko jika tidak diubah:** pendapatan tidak sah, piutang tidak berkurang, dan pelanggan harus membuat pesanan baru tanpa alasan bisnis.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-12 — Batas Refund dan Piutang Pesanan Batal

- **Bagian PRD:** 9.1 Kebijakan Refund.
- **Teks/aturan saat ini:** “Pelanggan mendapatkan pengembalian dana 100%”; DP dan pembayaran lunas dikembalikan seluruhnya.
- **Usulan perubahan:** perjelas batas refund = 100% dari total pembayaran berhasil yang diterima untuk pesanan tersebut; jika baru DP, yang dikembalikan DP; jika belum ada pembayaran, tidak ada refund; pesanan batal memiliki piutang 0.
- **Alasan perubahan:** Q-07 dan Q-16. Melengkapi P-05 pada sisi batas nominal dan piutang.
- **Dampak teknis:**
  - Aplikasi: validasi nominal refund.
  - Database: relasi refund ke percobaan pembayaran berhasil.
  - API: penolakan refund melebihi pembayaran diterima.
  - UI: menampilkan dasar perhitungan refund.
  - BI: refund terpisah dari pendapatan dan tidak menambah piutang.
- **Risiko jika tidak diubah:** refund dapat melebihi kas yang diterima.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-13 — Pengeluaran Otomatis, Manual, dan Q-12.5

- **Bagian PRD:** 11.1–11.2 Pencatatan Pengeluaran.
- **Teks/aturan saat ini:** seluruh biaya usaha dapat dicatat, memiliki nominal dan tanggal, dapat ditelusuri berdasarkan kategori; biaya antar-jemput tetap dicatat. Tidak ada aturan otomatis/manual, sumber, duplikasi, atau pembatalan.
- **Usulan perubahan:** tambahkan komponen wajib (operasional antar-jemput, transportasi kurir, bahan laundry, listrik/air, operasional lain); pencatatan otomatis jika nominal aktual tersedia dari transaksi sistem dan manual melalui Owner/Admin jika tidak; nominal aktual saja; duplikasi dari sumber yang sama ditolak; dicatat saat kurir menyelesaikan tugas; **status pengeluaran terpisah dari status transaksi sumber**; pembatalan hanya jika biaya belum benar-benar dikeluarkan; biaya yang sudah dikeluarkan dan tidak dapat dikembalikan tetap `berlaku`, memuat nominal aktual, dan tetap masuk laporan; riwayat status kedua objek tetap tersedia.
- **Aturan lama yang harus dihapus:** “semua pengeluaran otomatis ikut dibatalkan ketika transaksi sumber dibatalkan”. Aturan ini **superseded** oleh Q-12.5 versi terbaru.
- **Alasan perubahan:** Q-12 dan Q-12.5. Tanpa status independen, laporan dapat understate biaya nyata.
- **Dampak teknis:**
  - Aplikasi: mesin pengeluaran otomatis pada penyelesaian tugas + form manual.
  - Database: `source_type`, `source_id`, `is_automatic`, kunci unik, `status_pengeluaran`, penanda biaya benar-benar dikeluarkan/tidak dapat dikembalikan, bukti, pelaku, waktu, alasan.
  - API: endpoint pencatatan manual dan perubahan status pengeluaran.
  - UI: rincian sumber, status, dan riwayat perubahan status.
  - BI: total pengeluaran memakai status pengeluaran, bukan status sumber; F-21 menjadi rincian F-13, bukan pengurang.
- **Keputusan lanjutan yang belum diisi:** penentu biaya benar-benar dikeluarkan, bukti yang diperlukan, dan representasi biaya tidak dapat dikembalikan.
- **Risiko jika tidak diubah:** biaya aktual hilang dari laporan dan Selisih Pendapatan dan Pengeluaran terlalu tinggi.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-14 — Master Pelanggan dan `customer_id`

- **Bagian PRD:** 4.1 Jalur Penerimaan dan 19 Prinsip Konsistensi Data.
- **Teks/aturan saat ini:** data pelanggan tercatat sebagai nama/nomor/alamat pada pesanan; tidak ada kewajiban master pelanggan.
- **Usulan perubahan:** tambahkan kewajiban master pelanggan dan `customer_id` pada setiap pesanan; nomor telepon boleh menjadi kandidat pencocokan historis, tetapi hasilnya wajib ditinjau/diperbaiki Owner/Admin; data ambigu tidak digabung otomatis; status validasi pemetaan tercatat.
- **Alasan perubahan:** Q-02 dan Q-26. Tanpa `customer_id`, KPI pelanggan baru/berulang dan kohort memakai `no_hp`, yang bertentangan dengan keputusan Owner.
- **Dampak teknis:**
  - Aplikasi: modul master pelanggan dan antarmuka review.
  - Database: tabel `customer`, kolom `customer_id`, tabel kandidat/review.
  - API: CRUD pelanggan dan endpoint review pemetaan.
  - UI: pemilihan pelanggan pada pembuatan pesanan.
  - BI: KPI pelanggan dan kohort hanya memakai pemetaan disetujui.
- **Risiko jika tidak diubah:** pelanggan berbeda tergabung atau pelanggan sama terhitung dua kali.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-15 — Master Wilayah Logistik

- **Bagian PRD:** 7 Pengelolaan Antar-Jemput dan 19 Prinsip Konsistensi Data.
- **Teks/aturan saat ini:** alamat dicatat sebagai teks bebas; wilayah tidak diatur.
- **Usulan perubahan:** tambahkan level wilayah minimum kecamatan dan kota/kabupaten; master lokal bersumber resmi Kemendagri/BIG dengan versi dan tanggal sumber; pembaruan melalui alur terkontrol; relasi wilayah pada tugas antar-jemput; alamat tak terpetakan ditandai, tidak ditebak.
- **Alasan perubahan:** Q-18 dan Q-27. Analisis logistik tidak mungkin tanpa wilayah terstruktur.
- **Dampak teknis:**
  - Aplikasi: pemilihan wilayah bertingkat.
  - Database: tabel master wilayah, kode, induk, sumber, versi, relasi.
  - API: endpoint wilayah dan validasi alamat.
  - UI: dropdown wilayah pada pickup/pelanggan.
  - BI: KPI logistik per kecamatan/kota-kabupaten dengan cakupan pemetaan yang jelas.
- **Risiko jika tidak diubah:** analisis wilayah tidak dapat direkonsiliasi dan data kedaluwarsa tidak terdeteksi.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-16 — Definisi Void dan Pelaporan Audit

- **Bagian PRD:** 19 Prinsip Konsistensi Data Bisnis.
- **Teks/aturan saat ini:** transaksi dapat ditelusuri, tetapi tidak ada definisi void dan perlakuan pelaporannya.
- **Usulan perubahan:** tambahkan definisi void/soft delete dengan alasan, pelaku, dan waktu; data void tetap disimpan, ditampilkan terpisah pada laporan audit, dan tidak masuk KPI aktif maupun pendapatan.
- **Alasan perubahan:** Q-21 dan Q-28. Tanpa definisi ini, penghapusan data menghilangkan jejak audit.
- **Dampak teknis:**
  - Aplikasi: soft delete/void menggantikan hard delete pada entitas keuangan.
  - Database: `deleted_at`/`void_at`, `void_by`, `void_reason`.
  - API: endpoint void dengan otorisasi.
  - UI: status “void” dan tautan laporan audit.
  - BI: filter void global + laporan audit terpisah.
- **Risiko jika tidak diubah:** total historis berubah tanpa jejak dan KPI aktif tercemar.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-17 — Definisi Retensi Cohort

- **Bagian PRD:** 12.2 Indikator Bisnis.
- **Teks/aturan saat ini:** retensi pelanggan belum didefinisikan.
- **Usulan perubahan:** tambahkan definisi Cohort Analysis berdasarkan `customer_id` dan pesanan pertama yang valid; kohort bulan pesanan pertama valid; jendela observasi dan status aktif dinyatakan eksplisit; pesanan batal/void tidak menjadi pesanan pertama yang valid.
- **Alasan perubahan:** Q-30. Retensi berbasis `no_hp` tidak dapat dipertanggungjawabkan.
- **Dampak teknis:**
  - Aplikasi: tidak ada perubahan alur transaksi.
  - Database: bergantung pada P-14 dan status valid P-16.
  - API: parameter kohort dan observasi.
  - UI: tabel kohort pada dashboard/laporan.
  - BI: query kohort terpisah dari KPI pelanggan umum.
- **Risiko jika tidak diubah:** retensi menyesatkan dan tidak dapat ditelusuri ke pelanggan yang benar.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

### P-18 — Konfirmasi Penyelesaian

- **Bagian PRD:** 6.2 Ketentuan Produksi dan 7.3 Pengantaran.
- **Teks/aturan saat ini:** SELESAI hanya setelah pakaian diterima pelanggan; belum mengatur siapa yang mengonfirmasi dan buktinya.
- **Usulan perubahan:** tambahkan aturan konfirmasi per jenis pemenuhan: kurir untuk pengantaran, petugas outlet untuk drop-off; simpan waktu dan pelaku konfirmasi; tanpa bukti serah terima pesanan tidak boleh menjadi SELESAI.
- **Alasan perubahan:** Q-23. Audit Q-23 belum lengkap pada struktur data saat ini.
- **Dampak teknis:**
  - Aplikasi: konfirmasi selesai dengan peran yang sesuai.
  - Database: `completed_at`, `completed_by`, `fulfillment_type`.
  - API: endpoint konfirmasi dengan validasi role.
  - UI: tombol konfirmasi dan riwayat serah terima.
  - BI: KPI ketepatan waktu memakai `estimasi_selesai` dan waktu konfirmasi yang valid.
- **Risiko jika tidak diubah:** pesanan selesai tanpa bukti dan KPI ketepatan waktu salah.
- **Status persetujuan:** **DISETUJUI OWNER sebagai dasar revisi PRD**; PRD resmi belum diubah dan implementasi teknis belum disetujui.

---

## 5. Bagian PRD yang Terdampak (Ringkasan)

| Bagian PRD | ID proposal | Perubahan utama |
|---|---|---|
| 4.1, 19 | P-14, P-16 | Master pelanggan, `customer_id`, review historis, void/audit |
| 4.4 | P-01 | Beberapa baris layanan dalam satu pesanan/nota |
| 6.1 | P-02, P-03 | Status utama dan sub-status `siap_diambil` |
| 6.2 | P-18, P-07 | Konfirmasi selesai; ketergantungan alokasi diskon pada baris layanan |
| 6.3 | P-04 | Penegasan validasi batal Menunggu |
| 7 | P-15 | Wilayah dan master lokal |
| 8.3, 8.6 | P-11 | Verifikasi, kedaluwarsa, pembayaran ulang, riwayat percobaan |
| 9.1–9.3 | P-05, P-12 | Batas refund dan piutang pesanan batal |
| 10 | P-07 | Jenis, alokasi, dan presisi diskon |
| 11.1–11.2 | P-13 | Pengeluaran otomatis/manual dan Q-12.5 |
| 12.2 | P-08, P-17, P-11, P-13 | Definisi KPI lanjutan |
| 13.5 | P-06 | Penegasan label laporan selisih |
| 14.1–14.4 | P-09, P-10 | Periode, metadata, dan cakupan ekspor |

---

## 6. Dampak terhadap Aplikasi, Database, API, UI, dan BI

| Dimensi | Dampak aggregate |
|---|---|
| Aplikasi | Validasi status/batal/refund, mesin kedaluwarsa dan pembayaran ulang, mesin pengeluaran otomatis, kalkulator diskon alokasi presisi, soft delete/void, alur review pelanggan/wilayah |
| Database | Master pelanggan, `customer_id`, baris layanan, identitas percobaan pembayaran, refund, kategori pengeluaran, status pengeluaran independen, master wilayah, field void/audit, alokasi diskon, timestamp konfirmasi |
| API | Parameter array layanan, endpoint verifikasi/penolakan/pembayaran ulang/pembukaan kembali, refund, review pemetaan, wilayah, void, laporan, dan ekspor dengan filter identik |
| UI | Form multi-layanan, pemilih pelanggan, riwayat percobaan, status/source pengeluaran, input diskon persen/nominal, label “Selisih Pendapatan dan Pengeluaran”, filter periode, drill-down, tombol PDF/Excel |
| BI | Satu definisi sumber data; `amount_applied` sebagai dasar penerimaan; per-attempt reporting; status pengeluaran independen; filter void; kohort berbasis `customer_id`; rekonsiliasi dashboard = laporan = ekspor |

Dampak teknis bersifat **perkiraan area terdampak**, bukan implementasi yang sudah disetujui. Rincian file/modul ada di `BI_IMPLEMENTATION_ROADMAP.md`.

---

## 7. Dependensi antarperubahan

1. **P-14 (customer_id)** harus mendahului **P-17 (kohort)** dan KPI pelanggan.
2. **P-01 (baris layanan)** harus mendahului **P-07 (alokasi diskon)** dan **P-08 (KPI layanan)**.
3. **P-02/P-03 (status)** harus mendahului **P-04 (validasi batal)**, **P-18 (konfirmasi selesai)**, dan KPI operasional.
4. **P-11 (pembayaran)** harus mendahului **P-05/P-12 (refund)** dan KPI uang aktual/piutang.
5. **P-16 (void)** harus tersedia sebelum **P-06/P-09/P-10** digunakan sebagai pelaporan final, karena filter void memengaruhi semua angka.
6. **P-13 (pengeluaran dan Q-12.5)** bergantung pada **P-02/P-03** (status sumber), **P-14** untuk kategori/master pendukung, dan **P-16** untuk jejak void; harus selesai sebelum laporan Selisih final.
7. **P-15 (wilayah)** harus tersedia sebelum KPI logistik per wilayah.
8. **P-09/P-10/P-06** bergantung pada definisi KPI dan sumber data yang stabil; ekspor tidak boleh menjadi solusi untuk data yang belum valid.
9. Detail lanjutan **Q-09.5** mengunci P-11 sebelum validasi jendela ulang dan pelaporan dana kedaluwarsa dianggap final.
10. Detail lanjutan **Q-12.5** mengunci P-13 sebelum mekanisme pembatalan pengeluaran dianggap final.

---

## 8. Risiko Jika Perubahan Tidak Dilakukan

| ID proposal | Risiko utama |
|---|---|
| P-01, P-08, P-07 | Agregasi layanan dan diskon tidak dapat direkonsiliasi ke pesanan |
| P-02, P-03, P-04, P-18 | KPI status/antrean salah; konfirmasi selesai tanpa bukti |
| P-05, P-11, P-12 | Pembayaran, refund, dan piutang tidak mencerminkan uang yang benar-benar diterima; double counting |
| P-13 | Biaya aktual transaksi batal hilang; status pengeluaran mengikuti status sumber secara keliru |
| P-14, P-15, P-17 | Pelanggan/wilayah/kohort tidak valid; retensi menyesatkan |
| P-06, P-09, P-10, P-16 | Label, periode, ekspor, dan data void tidak konsisten; Owner mengambil keputusan dari angka yang salah |

Risiko lintas proposal: PRD tetap resmi, tetapi implementasi dan spesifikasi BI bergerak lebih cepat daripada baseline tertulis. Hal ini menyebabkan ketidaksesuaian antara aturan yang disetujui, aturan yang didokumentasikan, dan angka yang ditampilkan.

---

## 9. Rekomendasi Urutan Penyelarasan

Urutan ini adalah **rekomendasi teknis**, bukan persetujuan Owner:

1. **P-14, P-02, P-03, P-16** — identitas pelanggan, status, dan audit/void sebagai fondasi.
2. **P-01, P-08** — grain pesanan vs baris layanan agar KPI tidak ambigu.
3. **P-11** — integritas pembayaran, percobaan pembayaran, dan Q-09.5.
4. **P-05, P-12** — refund dan batas piutang setelah pembayaran dapat dipercaya.
5. **P-13** — pengeluaran dan Q-12.5 setelah status sumber/audit tersedia.
6. **P-07** — alokasi diskon setelah baris layanan tersedia.
7. **P-18, P-04, P-15** — konfirmasi selesai, validasi batal, dan wilayah.
8. **P-17** — kohort setelah `customer_id` dan pemetaan historis valid.
9. **P-09, P-06, P-10** — periode, label, dan ekspor setelah KPI stabil.
10. **P-04, P-06, P-09, P-10** dapat diproses lebih awal sebagai penegasan dokumentasi, tetapi implementasi UI/API tetap mengikuti urutan dependensi di atas.

Setiap penyelarasan PRD harus menjadi tugas terpisah dengan persetujuan Owner. PRD resmi tidak boleh diubah sebagai bagian dari tugas dokumentasi BI ini.

---

## 10. Status Persetujuan Owner dan Catatan Tindak Lanjut

### 10.1 Persetujuan Proposal P-01 s.d. P-18

| Proposal | Status |
|---|---|
| P-01 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-02 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-03 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-04 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-05 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-06 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-07 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-08 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-09 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-10 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-11 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-12 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-13 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-14 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-15 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-16 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-17 | **DISETUJUI OWNER** — dasar revisi PRD |
| P-18 | **DISETUJUI OWNER** — dasar revisi PRD |

Persetujuan ini mengunci dasar penyelarasan PRD. PRD resmi (`docs/prd/prd-2.0.md`) **tidak diubah** pada tugas ini; hasil revisi harus ditinjau dan disetujui Owner sebelum ditetapkan sebagai versi resmi. Persetujuan ini juga **tidak** otomatis menyetujui implementasi teknis tahap mana pun.

### 10.2 Detail Lanjutan yang Telah Ditetapkan Owner

| Topik | Keputusan Owner final | Status | Catatan teknis untuk ditinjau Owner |
|---|---|---|---|
| Q-09.5-01 | Jendela 1 jam untuk pembayaran ulang dimulai sejak percobaan pembayaran baru dibuat. | **Final** | Perlu `created_at`/`expires_at` per percobaan dan bukti waktu pembuatan percobaan. |
| Q-09.5-02 | Dana dari percobaan kedaluwarsa yang benar-benar diterima secara default ditangani melalui refund; pembukaan kembali hanya dengan persetujuan Owner. | **Final** | Perlu relasi refund ke percobaan sumber dan pencegahan penghitungan ganda. |
| Q-12.5-01 | Owner/Admin dengan izin `finance.manage` menetapkan bahwa biaya benar-benar dikeluarkan; Karyawan/Kurir hanya melaporkan. | **Final** | Izin perlu diverifikasi pada lingkungan uji; otorisasi harus ditegakkan server-side. |
| Q-12.5-02 | Nota, kuitansi, atau bukti transfer wajib dicatat sebelum status biaya ditetapkan. | **Final** | Mekanisme penyimpanan bukti perlu dipilih pada desain teknis. |
| Q-12.5-03 | Biaya tidak dapat dikembalikan tetap menjadi pengeluaran `berlaku` dengan nominal aktual, penanda khusus, referensi transaksi sumber, dan riwayat perubahan. | **Final** | Perlu field status independen, penanda tidak dapat dikembalikan, `source_type`/`source_id`, dan kunci anti-duplikasi. |

Keputusan di atas bersifat mengikat dan menjadi dasar P-11/P-13. Catatan teknis hanya mengidentifikasi representasi yang belum tersedia; tidak menambah atau mengubah keputusan bisnis.

---

## 11. Penutup

Dokumen ini mencatat persetujuan Owner atas P-01 s.d. P-18 sebagai dasar revisi PRD. PRD v2.0.0 tetap menjadi baseline resmi dan **tidak diubah** pada tugas ini; hasil revisi wajib ditinjau Owner sebelum ditetapkan sebagai versi resmi. Persetujuan proposal tidak otomatis menyetujui implementasi teknis. Tidak ada perubahan aplikasi, database, migration, API, konfigurasi, backfill, dashboard, laporan, commit, atau push yang dilakukan. Pekerjaan berhenti di sini dan menunggu peninjauan hasil revisi PRD serta persetujuan implementasi per tahap.

---

## 12. Riwayat Revisi

| Versi | Tanggal | Perubahan |
|---|---|---|
| 1.0.0 | 29 November 2026 | Usulan P-01 s.d. P-18 disusun dengan status `MENUNGGU OWNER`. |
| 1.1.0 | 29 November 2026 | Owner menyetujui seluruh P-01 s.d. P-18 sebagai dasar revisi PRD. Detail lanjutan Q-09.5/Q-12.5 dicatat sebagai keputusan final dengan catatan teknis. PRD resmi tetap tidak diubah. |
