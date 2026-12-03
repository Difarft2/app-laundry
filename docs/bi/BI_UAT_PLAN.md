# Rencana UAT Owner BI V2 — Pemuda Laundry

> **ARCHIVED / SUPERSEDED (3 Dec 2026):** Dokumen historis. Kontrak akses di
> dokumen ini sudah tidak berlaku. Sumber kebenaran RBAC saat ini:
> `docs/audit/FEATURE_MATRIX.md`. Jangan gunakan dokumen ini untuk verifikasi
> izin/role terkini.

| Informasi | Detail |
|---|---|
| Judul | BI V2 Owner User Acceptance Test Plan |
| Produk | Pemuda Laundry |
| Versi dokumen | 1.0.0 |
| Tanggal | 29 November 2026 |
| Branch | `develop` |
| Baseline commit | `6802acee463344999ea7e1b8f91272016f9f85b8` |
| Acuan review | `docs/bi/BI_OWNER_REVIEW.md` (conditional go) |
| Acuan requirement | `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`, `docs/bi/BI_AUDIT_DECISION_LOG.md`, `docs/bi/BI_V2_OWNER_DECISIONS.md`, `docs/prd/prd-2.0.md` |
| Penguji | Owner (penerima), didampingi Admin/implementor sebagai fasilitator |
| Status | **Rencana historis.** UAT telah dijalankan ulang dan disetujui Owner sebagai **Approved / Passed by Owner** pada 29 November 2026; hasil akhir di `docs/bi/BI_UAT_RESULT.md`. Backfill dan deployment produksi belum diotorisasi; Phase 8 deployment belum dilaksanakan. |

---

## 1. Tujuan, Kedudukan, dan Batas

### 1.1 Tujuan

UAT ini bertujuan membuktikan bahwa permukaan BI V2 (`/api/v2` dan dashboard V2) dapat diterima oleh Owner berdasarkan:

1. Alur operasional laundry: penerimaan, produksi, penjemputan/pengantaran, serah terima, dan pembatalan.
2. Alur keuangan: pembayaran, percobaan pembayaran, kedaluwarsa, retry, verifikasi, refund, dan pengeluaran.
3. KPI, laporan (RPT-01 s.d. RPT-14), drill-down, dan ekspor PDF/Excel.
4. Matriks hak akses Owner/Admin/Karyawan/Kurir dan jejak audit.
5. Penutupan temuan yang tercatat di `BI_OWNER_REVIEW.md` Bagian 2.10.

### 1.2 Kedudukan dokumen

- Dokumen ini adalah **rencana**, bukan hasil UAT dan bukan berita acara penerimaan.
- Hasil UAT dicatat pada template Bagian 8 dan ditandatangani Owner sebelum menjadi berita acara.
- **Dokumen ini bukan izin** untuk memulai backfill historis, migrasi produksi, deployment, commit, atau push.
- Persetujuan Tahap 8 (backfill/UAT produksi/deploy) adalah keputusan terpisah yang diambil **setelah** UAT ini diterima.

### 1.3 Batas tegas — tidak boleh dilakukan dalam UAT

| Tidak boleh | Alasan |
|---|---|
| Menjalankan backfill historis (`amount_applied`, `customer_id`, wilayah, expense, status legacy) | Termasuk Tahap 8; belum disetujui Owner. |
| Menjalankan migrasi/seed pada database produksi | UAT memakai lingkungan terisolasi. |
| Memakai data pelanggan sungguhan | UAT wajib memakai data sintetis. |
| Mengubah kode, migration, konfigurasi, atau dokumentasi lama | Mode UAT adalah verifikasi, bukan perbaikan implisit. |
| Commit, push, merge, reset, checkout, stash, atau deploy | Dilarang sampai Owner memberi persetujuan terpisah. |
| Menganggap UAT lulus hanya karena test otomatis lolos | UAT menilai perilaku bisnis dari sudut pandang Owner. |

### 1.4 Entry criteria — prasyarat sebelum UAT dimulai

| # | Prasyarat | Cara memastikan |
|---|---|---|
| 1 | Owner Review selesai dan temuan kritis memiliki keputusan | `BI_OWNER_REVIEW.md` telah ditinjau; butir 4, 21, 22, 23 mendapat keputusan. |
| 2 | Lingkungan uji terisolasi tersedia | Koneksi `mysql/laundry_phase1_test` dan `--env=testing`; guard `BiTestDatabaseGuardProvider` aktif. |
| 3 | Migration `000001`–`000006` sudah `Ran` di lingkungan uji | Laporan akhir mencatat status `Ran`; UAT tidak menjalankan migrasi produksi. |
| 4 | Akun uji sintetis untuk 4 role tersedia | Bagian 2.3. |
| 5 | Master data uji (layanan, metode bayar, wilayah, kategori) tersedia | Bagian 2.4. |
| 6 | Jam uji dapat dikontrol | `BiClock`/`Carbon::setTestNow()` tersedia untuk simulasi expiry dan kohort. |

---

## 2. Lingkungan, Data Sintetis, dan Aktor

### 2.1 Lingkungan

| Item | Nilai |
|---|---|
| Backend | `php artisan serve` dengan `--env=testing`, koneksi `mysql/laundry_phase1_test` |
| Frontend | Dashboard V2 pada lingkungan uji yang sama, bukan produksi |
| Zona waktu bisnis | `Asia/Jakarta` (`BiClock`); simulasi waktu memakai `Carbon::setTestNow()` |
| Isolation guard | `backend/app/Providers/BiTestDatabaseGuardProvider.php` menolak command migrasi/test di luar `laundry_phase1_test` |
| Reset data | Hanya `migrate:fresh --env=testing` pada **database uji**, setelah Owner mengizinkan reset |
| Bukti UAT | Respons API, tangkapan layar, nomor entity, dan catatan pada Bagian 8 |

> Aturan isolasi: jika ada keraguan apakah perintah menyentuh database selain `laundry_phase1_test`, **jangan jalankan** perintah tersebut.

### 2.2 Prinsip data sintetis

1. Semua nama, nomor telepon, alamat, dan nomor referensi diawali `UAT-` dan tidak berasal dari data produksi.
2. Nomor telepon memakai rentang `0813xxxxxxx` yang sengaja dibuat-buat dan tidak aktif.
3. Nominal uji memakai angka bulat rupiah yang mudah direkonsiliasi (kelipatan 1.000), kecuali untuk uji presisi sen.
4. Tanggal uji memakai rentang 2026-11-01 s.d. 2026-12-31 dan dikontrol jamnya.
5. Data uji yang sudah dipakai tidak dibersihkan dengan hard delete; gunakan reset lingkungan uji yang disetujui.

### 2.3 Aktor dan akun uji

| Kode aktor | Role | Permission kunci | Digunakan pada skenario |
|---|---|---|---|
| `UAT-OWNER` | owner | Semua `bi.*`, `bi.payments.reopen`, `bi.refunds.approve`, `bi.regions.manage`, `bi.expense-categories.manage`, `finance.manage` | UAT-02, 04, 09, 10, 11, 13, 15, 16, 19, 20, 21 |
| `UAT-ADMIN` | admin | `bi.payments.verify`, `bi.expenses.manage`, `bi.reports.view`, `bi.export`, `finance.manage`; **tanpa** `bi.payments.reopen`, `bi.refunds.approve`, `bi.regions.manage`, `bi.expense-categories.manage` | UAT-01, 02, 04, 07, 10, 11, 12, 14, 17, 18, 19, 20, 22 |
| `UAT-KARYAWAN` | karyawan | `bi.dashboard.view`, `bi.reports.operational.view`, `bi.payments.view/create`, `bi.logistics.*`, `bi.orders.view/manage` | UAT-01, 02, 03, 05, 07, 11, 13, 14, 15, 19 |
| `UAT-KURIR` | kurir | `bi.dashboard.view`, `bi.logistics.view`, `bi.logistics.update` | UAT-03, 15, 19 |

Akun tambahan untuk uji negatif: `UAT-TANPAIZIN` ( pengguna tanpa permission BI ) dan `UAT-TAMU` (belum login).

### 2.4 Master data uji contoh

| Jenis | Data contoh | Catatan |
|---|---|---|
| Pelanggan | `UAT-PECIL-01` / 081300000001; `UAT-BAGUS-02` / 081300000002; `UAT-SARI-03` / 081300000003 | `UAT-SARI-03` memakai nomor yang sama dengan `UAT-PECIL-01` untuk uji ambiguitas. |
| Layanan | Cuci Setrika Rp10.000/kg; Express 1 Hari Rp12.000/kg; Express 4 Jam Rp15.000/kg; Setrika Rp8.000/kg | Sesuai PRD `5.1`; Express 4 Jam hanya kiloan. |
| Metode bayar | `tunai`, `transfer_bank`, `qris` | Kode harus persis sesuai Q-11. |
| Wilayah | `UAT-PROV-A` → `UAT-KOTA-A1` → `UAT-KEC-A11` → `UAT-DESA-A111` | Rantai provinsi→kota→kecamatan wajib; desa opsional. |
| Kategori pengeluaran | `UAT-BAHAN`, `UAT-TRANSPORT`, `UAT-LISTRIK`, `UAT-OPERASIONAL` | Dikelola `UAT-OWNER`. |
| Kurir | `UAT-KURIR-01` dengan role kurir | Untuk penugasan antar-jemput. |

### 2.5 Data contoh transaksi utama

| Kode data | Isi | Dipakai |
|---|---|---|
| `UAT-ORDER-01` | Drop-off, 3 baris: 3 kg Cuci Setrika (30.000) + 2 kg Express 4 Jam (30.000) + 1 kg Setrika (8.000). Subtotal 68.000, diskon 10% = 6.800, total **61.200**. | UAT-01, UAT-02, UAT-06 |
| `UAT-ORDER-02` | Pickup, 4 kg Cuci Setrika = 40.000, tanpa diskon. | UAT-03, UAT-07, UAT-08, UAT-09 |
| `UAT-ORDER-03` | Drop-off, 5 kg Express 1 Hari = 60.000, dibayar tunai 60.000, lalu dibatalkan. | UAT-04 |
| `UAT-ORDER-04` | Drop-off, 2 kg Setrika = 16.000, untuk kohort M+1. | UAT-16 |
| `UAT-TASK-01` | Penjemputan `UAT-ORDER-02`, biaya aktual 25.000. | UAT-03, UAT-12, UAT-13 |
| `UAT-TASK-02` | Pengantaran `UAT-ORDER-01`, biaya aktual 15.000. | UAT-03, UAT-12 |

---

## 3. Format Skenario dan Kriteria Penilaian

### 3.1 Struktur tiap skenario

Setiap skenario memuat: **ID, judul, requirement terkait, aktor, prasyarat, data contoh, langkah, hasil diharapkan, kriteria lulus, kriteria gagal, dan temuan Owner Review yang diuji**. Langkah ditulis sehingga Owner dapat mengulangnya.

### 3.2 Severity temuan

| Severity | Definisi | Contoh |
|---|---|---|
| **Blocker** | Alur inti tidak bisa dijalankan, angka uang salah, atau ada bypass permission | F-04/F-11/F-12 salah; Karyawan bisa approve refund; pembayaran gagal dicatat. |
| **Major** | Alur bisa dijalankan tetapi hasil laporan/audit tidak benar | Ringkasan ≠ detail; ekspor gagal; audit trail tanpa actor; void tidak masuk register. |
| **Minor** | Kosmetik atau administratif | Label “Laba Bersih”, metadata KPI `Sebagian`, file ekspor tanpa numerator/denominator. |

### 3.3 Kriteria lulus per skenario

- **Lulus:** semua langkah menghasilkan **hasil diharapkan** dan tidak ada temuan Blocker/Major. Temuan Minor dicatat, tidak menggagalkan skenario bila Owner menerimanya.
- **Gagal:** ada minimal satu hasil yang menyimpang dari **hasil diharapkan**, atau ada temuan Blocker/Major.
- **Ditunda:** skenario tidak dapat dijalankan karena prasyarat tidak tersedia; harus dicatat dan dijadwalkan ulang, tidak boleh dianggap lulus.

### 3.4 Aturan pencatatan

1. Setiap langkah dicatat dengan nomor entity yang dihasilkan (id pesanan, id attempt, id refund, id expense).
2. Setiap penyimpangan difoto/dicapture beserta respons API dan jam uji.
3. Temuan diberi severity, ID unik `UAT-F-xx`, dan tautan ke skenario.
4. Hasil tidak diubah setelah penandatanganan Owner tanpa persetujuan tertulis.

---

## 4. Skenario UAT

### 4.1 Alur Operasional Laundry

#### UAT-01 — Penerimaan drop-off multi-layanan dengan diskon presisi

| Item | Isi |
|---|---|
| Requirement | Q-03, Q-14, Q-15, Q-29; P-01, P-07 |
| Aktor | `UAT-ADMIN`, `UAT-KARYAWAN` |
| Prasyarat | Master layanan dan pelanggan `UAT-PECIL-01` tersedia. |
| Data | `UAT-ORDER-01`: subtotal 68.000, diskon 10% = 6.800, total 61.200. |
| Temuan terkait | — (menguatkan bukti Q-03/Q-14) |

Langkah:

1. Buat pesanan drop-off untuk `UAT-PECIL-01` dengan tiga baris layanan seperti `UAT-ORDER-01`.
2. Simpan, lalu buka detail pesanan dan daftar `detail_pesanan`.
3. Periksa subtotal, diskon, total, dan alokasi diskon per baris.
4. Periksa status awal dan riwayat status.

Hasil diharapkan:

- Satu pesanan/nota dengan tiga baris layanan sesuai keputusan Q-03/P-01. Catatan: PRD `4.4` masih menyatakan satu layanan = satu nota; Owner telah menyetujui P-01 sebagai dasar revisi PRD, jadi interpretasi ini perlu dipastikan dalam review.
- Alokasi diskon per baris presisi hingga sen; jumlah alokasi = 6.800 dan sisa pembulatan = 0.
- Total = 61.200; status awal = `menunggu`; riwayat status dan audit tercatat dengan actor dan waktu.

Kriteria lulus: seluruh angka cocok; tidak ada nota duplikat; alokasi deterministik.
Kriteria gagal: alokasi tidak presisi, total berbeda, status bukan `menunggu`, atau baris layanan hilang.

---

#### UAT-02 — Alur produksi, sub-status `siap_diambil`, dan konfirmasi selesai outlet

| Item | Isi |
|---|---|
| Requirement | Q-04, Q-05, Q-06, Q-23, Q-34; P-02, P-03, P-04, P-18 |
| Aktor | `UAT-KARYAWAN`, `UAT-KURIR`, `UAT-OWNER` |
| Prasyarat | `UAT-ORDER-01` sudah dibuat. |
| Data | `UAT-ORDER-01`, bukti serah terima `UAT-BUKTI-01`, penerima `UAT-PECIL-01`. |
| Temuan terkait | #16 (actor outlet diperluas), #15 (label UI) |

Langkah:

1. Transisikan `UAT-ORDER-01`: `menunggu` → `diproses` → `finishing`.
2. Tetapkan `sub_status = siap_diambil`; periksa KPI O-12 dan O-13.
3. Coba batalkan pesanan pada status `finishing`.
4. Selesaikan pesanan tanpa bukti serah terima.
5. Selesaikan pesanan sebagai `UAT-KARYAWAN` dengan bukti `UAT-BUKTI-01` dan nama penerima.
6. Coba selesaikan pesanan drop-off sebagai `UAT-KURIR`.

Hasil diharapkan:

- Status utama tetap `finishing` saat `siap_diambil`; O-12/O-13 menghitung pesanan tersebut.
- Pembatalan pada `finishing` ditolak (batal hanya dari `menunggu`).
- Penyelesaian tanpa bukti/nama penerima ditolak.
- `UAT-KARYAWAN` (aktor outlet) diterima untuk `dropoff`.
- `UAT-KURIR` ditolak untuk `dropoff`.
- Riwayat status dan audit memuat actor dan waktu setiap transisi.

Kriteria lulus: kelima poin terpenuhi; actor tercatat benar.
Kriteria gagal: batal berhasil di `finishing`, selesai tanpa bukti, atau kurir berhasil menyelesaikan `dropoff`.

---

#### UAT-03 — Penjemputan/pengantaran oleh kurir dan actor completion

| Item | Isi |
|---|---|
| Requirement | Q-19, Q-23, Q-34 |
| Aktor | `UAT-KURIR`, `UAT-ADMIN` |
| Prasyarat | `UAT-ORDER-02` dan tugas `UAT-TASK-01` tersedia. |
| Data | `UAT-TASK-01` biaya aktual 25.000; bukti `UAT-BUKTI-02`. |
| Temuan terkait | #16 |

Langkah:

1. Buat permintaan penjemputan untuk `UAT-ORDER-02` dan tugaskan `UAT-KURIR-01`.
2. Selesaikan tugas dengan `biaya_aktual = 25000`.
3. Tautkan tugas ke `UAT-ORDER-02` (`link-order`); periksa KPI L-08/QD-06.
4. Selesaikan pengantaran (`delivery`) sebagai `UAT-KURIR` dengan bukti dan penerima.
5. Coba selesaikan pengantaran sebagai `UAT-KARYAWAN`.
6. Coba selesaikan pesanan `pickup` sebagai `UAT-KURIR`.

Hasil diharapkan:

- Completion `delivery` hanya oleh role kurir; completion `pickup` hanya oleh petugas outlet (`owner/admin/karyawan/kasir/outlet`).
- Bukti dan nama penerima wajib; audit mencatat actor, waktu, dan status sebelum/sesudah.
- Biaya aktual 25.000 tersimpan pada tugas sumber; KPI pickup landing bertambah.

Kriteria lulus: pembatasan actor berjalan dua arah; bukti wajib; biaya aktual tersimpan.
Kriteria gagal: actor salah bisa menyelesaikan, bukti tidak wajib, atau tugas tidak tertaut ke pesanan.

---

#### UAT-04 — Pembatalan pesanan yang sudah dibayar dan perlakuan pendapatan (Q-16)

| Item | Isi |
|---|---|
| Requirement | Q-06, Q-07, Q-16, Q-33 |
| Aktor | `UAT-OWNER`, `UAT-ADMIN` |
| Prasyarat | `UAT-ORDER-03` dibuat pada bulan uji; jam dikontrol. |
| Data | `UAT-ORDER-03` = 60.000, tunai 60.000; refund 60.000 pada tanggal pembayaran refund. |
| Temuan terkait | #6 (Q-16 auto-exclusion belum terbukti) |

Langkah:

1. Catat pembayaran tunai 60.000; periksa F-04 = 60.000.
2. Batalkan `UAT-ORDER-03` dari status `menunggu`.
3. Periksa F-04, F-11, dan F-12 pada periode pembatalan **sebelum** refund.
4. Ajukan refund 60.000, setujui sebagai `UAT-OWNER`, lalu tandai dibayar pada tanggal `paid_at`.
5. Periksa F-04, F-11, F-12 pada periode `paid_at`; periksa F-04 periode asal.

Hasil diharapkan:

- Refund hanya dapat disetujui/dibayar oleh `UAT-OWNER`.
- F-11 periode `paid_at` = 60.000; F-12 mencerminkan penyesuaian refund dan boleh negatif.
- F-04 periode asal **tidak direstate** (Q-33).
- **Keputusan Owner yang masih terbuka:** apakah pembayaran pesanan batal otomatis dikeluarkan dari pendapatan sebelum refund dibayar. Jika ya, F-04 setelah batal turun; jika tidak, F-04 tetap sampai refund `paid_at` dan hal itu wajib dicantumkan sebagai catatan pada berita acara.

Kriteria lulus: refund dan periodisasi sesuai Q-33; keputusan Q-16 sudah ditetapkan Owner dan hasilnya sesuai keputusan tersebut.
Kriteria gagal: F-04 periode asal direstate; refund dapat disetujui Admin; atau hasil Q-16 tidak sesuai keputusan Owner.

---

#### UAT-05 — Status legacy bersifat read-only

| Item | Isi |
|---|---|
| Requirement | Q-36 |
| Aktor | `UAT-ADMIN`, `UAT-KARYAWAN` |
| Prasyarat | Data uji dengan status lama (`proses_laundry`) tersedia jika ada. |
| Data | Status lama `proses_laundry`; status baru `diproses`. |
| Temuan terkait | #24 (“read-only” bukan constraint DB) |

Langkah:

1. Coba transisikan pesanan V2 ke status lama `proses_laundry`.
2. Periksa apakah data status lama masih dapat dibaca.
3. Periksa apakah status lama berubah tanpa transaksi V2.
4. Dokumentasikan apakah “read-only” hanya di lapisan aplikasi atau juga constraint DB.

Hasil diharapkan: V2 menolak status lama sebagai transisi; data lama tetap terbaca dan tidak berubah melalui aplikasi.

Kriteria lulus: transisi ditolak; data lama utuh.
Kriteria gagal: status lama dapat ditulis via aplikasi V2, atau data lama hilang.

---

### 4.2 Pembayaran, Percobaan, dan Refund

#### UAT-06 — Pembayaran tunai, pemisahan nominal, dan idempotency

| Item | Isi |
|---|---|
| Requirement | Q-10, Q-11, Q-09.5 |
| Aktor | `UAT-KARYAWAN`, `UAT-ADMIN` |
| Prasyarat | `UAT-ORDER-01` tersedia. |
| Data | Total 61.200; bayar tunai 70.000; kembalian 8.800; idempotency key `UAT-IDEM-001`. |
| Temuan terkait | #5 (validitas `received = applied + change` bukan validator tulis) |

Langkah:

1. Catat pembayaran tunai dengan `amount_received = 70000`.
2. Periksa `amount_applied = 61200` dan `change_amount = 8800`.
3. Periksa F-04 = 61.200 (bukan 70.000).
4. Ulangi permintaan dengan idempotency key dan payload sama.
5. Ulangi dengan key sama tetapi payload berbeda.
6. Kirim `amount_received = 70000`, `amount_applied = 61200`, `change_amount = 99900`; dokumentasikan hasilnya.

Hasil diharapkan:

- Ketiga field tersimpan terpisah; kembalian tidak pendapatan; F-04 memakai `amount_applied`.
- Permintaan ke-4 mengembalikan attempt yang sama (tanpa duplikat).
- Permintaan ke-5 ditolak (409).
- Permintaan ke-6: sistem sebaiknya menolak; jika diterima, catat sebagai temuan Blocker/Major sesuai keputusan Owner tentang validasi saat tulis.

Kriteria lulus: angka dan idempotency benar; ketidakkonsistenan nominal ditolak atau menjadi keputusan Owner tertulis.
Kriteria gagal: F-04 memakai `amount_received`; duplikat attempt dibuat; kembalian dihitung sebagai pendapatan.

---

#### UAT-07 — Percobaan transfer/QRIS: pending, verifikasi, dan kedaluwarsa

| Item | Isi |
|---|---|
| Requirement | Q-08, Q-09, Q-10 |
| Aktor | `UAT-KARYAWAN` (mencatat), `UAT-ADMIN` (verifikasi/reject) |
| Prasyarat | Jam uji dapat diatur; `UAT-ORDER-02` dibuat pukul 09:00. |
| Data | Attempt transfer 40.000 pada 09:10 → `expires_at` 10:00 (1 jam dari pesanan dibuat). |
| Temuan terkait | #8 (uji negatif verifikasi) |

Langkah:

1. Catat attempt transfer; periksa status `pending` dan `expires_at = 10:00`.
2. Verifikasi sebagai `UAT-ADMIN`; periksa status berhasil, verifikator, waktu, dan alasan.
3. Coba verifikasi attempt lain sebagai `UAT-KARYAWAN` dan `UAT-KURIR`.
4. Pada order lain, lewati jam 10:00 lalu coba verifikasi attempt yang sudah kedaluwarsa.
5. Periksa status, event, audit, rekonsiliasi, dan piutang.
6. Coba tolak (`reject`) attempt yang sudah kedaluwarsa oleh `UAT-ADMIN`.

Hasil diharapkan:

- Expiry dihitung dari `created_at` pesanan, bukan dari attempt.
- Verifikasi/reject hanya Owner/Admin; Karyawan/Kurir ditolak (403).
- Attempt kedaluwarsa tidak dapat diverifikasi normal; transisi `kedaluwarsa` + event + audit + rekonsiliasi tetap tercatat sebelum respons 409.
- Piutang tidak berkurang pada attempt kedaluwarsa.
- `reject` pada attempt kedaluwarsa juga menulis jejak yang sama.

Kriteria lulus: seluruh poin terpenuhi.
Kriteria gagal: verifikasi oleh Karyawan berhasil; piutang berkurang saat expired; audit tidak ditulis.

---

#### UAT-08 — Retry pembayaran dan riwayat percobaan

| Item | Isi |
|---|---|
| Requirement | Q-09.5 |
| Aktor | `UAT-KARYAWAN`, `UAT-ADMIN` |
| Prasyarat | `UAT-ORDER-02` memiliki attempt #1 yang kedaluwarsa. |
| Data | Attempt #1 dibuat 09:00, expire 10:00; retry 09:30 → attempt #2 expire 10:30. |
| Temuan terkait | #19 (constraint DB dan jalur `POST /payments` dengan `parent_attempt_id`) |

Langkah:

1. Lakukan retry melalui endpoint `retry`; periksa attempt baru dengan `parent_attempt_id`, `attempt_no = 2`, `is_latest_attempt`.
2. Periksa `expires_at` attempt #2 = 10:30.
3. Buka riwayat percobaan; pastikan attempt #1 tetap tampil dengan statusnya.
4. Bayar attempt #2; periksa anti-double counting dan piutang.
5. Coba `POST /payments` dengan `parent_attempt_id` attempt yang sudah `ditolak`/`kedaluwarsa` tanpa endpoint `retry`; dokumentasikan hasilnya.

Hasil diharapkan:

- Setiap retry adalah attempt baru dengan identitas unik, tautan ke attempt sebelumnya, status sendiri, dan jendela 1 jam baru sejak attempt dibuat.
- Riwayat seluruh attempt tersedia, termasuk yang gagal/kedaluwarsa.
- Hanya attempt berhasil dan tidak di-void yang dihitung sebagai penerimaan.
- Jalur alternatif pada langkah 5 sebaiknya ditolak; jika diterima, catat sebagai temuan Major.

Kriteria lulus: riwayat lengkap, jendela baru benar, tidak ada double counting.
Kriteria gagal: overwrite attempt lama, expiry tidak diperbarui, atau dua attempt berhasil dihitung dua kali.

---

#### UAT-09 — Pembukaan kembali attempt kedaluwarsa hanya Owner

| Item | Isi |
|---|---|
| Requirement | Q-09, Q-09.5 |
| Aktor | `UAT-ADMIN`, `UAT-OWNER` |
| Prasyarat | Attempt kedaluwarsa tersedia. |
| Data | Alasan `UAT-REOPEN-01`: “Kesalahan expiry gateway”. |
| Temuan terkait | — |

Langkah:

1. Coba reopen sebagai `UAT-ADMIN`.
2. Coba reopen sebagai `UAT-OWNER` tanpa alasan.
3. Reopen sebagai `UAT-OWNER` dengan alasan.
4. Periksa status baru, `expires_at` (1 jam sejak reopen), audit actor/alasan/before-after, dan KPI F-19.

Hasil diharapkan: Admin dan reopen tanpa alasan ditolak; Owner berhasil; audit lengkap; F-19 bertambah 1.

Kriteria lulus: tiga poin terpenuhi.
Kriteria gagal: Admin berhasil reopen, alasan tidak wajib, atau audit kosong.

---

#### UAT-10 — Dana attempt expired sebagai refund `expired_funds` (Q-31)

| Item | Isi |
|---|---|
| Requirement | Q-31, Q-33 |
| Aktor | `UAT-KARYAWAN`, `UAT-ADMIN`, `UAT-OWNER` |
| Prasyarat | Attempt expired dengan dana diterima 100.000 dan `amount_applied = 0`. |
| Data | Refund `expired_funds` 100.000; cap `amount_received` per attempt. |
| Temuan terkait | #... (bukti penerimaan dana tidak independen dari input klien) |

Langkah:

1. Ajukan refund dengan `jenis_refund = expired_funds` dan tautan ke attempt sumber.
2. Coba setujui sebagai `UAT-ADMIN`.
3. Setujui sebagai `UAT-OWNER`; periksa bahwa refund dikecualikan dari plafon `amount_applied`.
4. Tandai dibayar pada `paid_at`; periksa F-11/R-02, F-12, dan penanda jenis refund.
5. Coba refund melebihi `amount_received` attempt.

Hasil diharapkan:

- Hanya Owner yang menyetujui/membayar.
- Refund `expired_funds` boleh melebihi `amount_applied` tetapi tidak melebihi `amount_received` attempt sumber.
- Masuk F-11/R-02, mengurangi F-12 pada periode `paid_at`, dan penanda jenis refund tampil di laporan.
- Bukti penerimaan dana dicatat; jika hanya berupa input `amount_received`, catat sebagai keterbatasan data.

Kriteria lulus: exempt cap bekerja, approval Owner, pelaporan benar.
Kriteria gagal: Admin menyetujui, cap `amount_applied` diberlakukan, atau refund tidak tampil di F-11/R-02.

---

#### UAT-11 — Workflow refund lengkap: request → approve → reject → pay → void

| Item | Isi |
|---|---|
| Requirement | Q-07, Q-16, Q-31, Q-33 |
| Aktor | `UAT-KARYAWAN`, `UAT-ADMIN`, `UAT-OWNER` |
| Prasyarat | Tiga refund uji tersedia: `UAT-REF-01` (dibayar), `UAT-REF-02` (ditolak), `UAT-REF-03` (di-void). |
| Data | Refund 20.000, 15.000, 10.000. |
| Temuan terkait | #7 (`reject`/`void` belum diuji), #8 (uji negatif) |

Langkah:

1. Ajukan ketiga refund sebagai `UAT-KARYAWAN`.
2. Setujui `UAT-REF-01` sebagai `UAT-OWNER`, lalu tandai dibayar.
3. Tolak `UAT-REF-02` sebagai `UAT-OWNER`.
4. Void `UAT-REF-03` sebagai `UAT-OWNER`.
5. Coba setujui/membayar/menolak/meng-void sebagai `UAT-ADMIN` dan `UAT-KARYAWAN`.
6. Periksa event refund, audit (actor/waktu/alasan/before-after), F-11/F-12, dan F-04 periode asal.

Hasil diharapkan:

- Kelima transisi berjalan untuk Owner; semua ditolak untuk Admin/Karyawan sesuai matriks.
- Setiap transisi memiliki event dan audit dengan actor, waktu, dan alasan.
- Hanya refund yang dibayar yang masuk F-11/F-12 pada `paid_at`; F-04 periode asal tidak direstate.

Kriteria lulus: kelima transisi dan pembatasan peran terpenuhi; audit lengkap.
Kriteria gagal: transisi gagal, audit kosong, atau Admin/Karyawan berhasil melakukan aksi Owner.

---

### 4.3 Pengeluaran dan Laporan Keuangan

#### UAT-12 — Pengeluaran otomatis saat tugas selesai dan anti-duplikasi

| Item | Isi |
|---|---|
| Requirement | Q-12 |
| Aktor | `UAT-KURIR`, `UAT-ADMIN` |
| Prasyarat | `UAT-TASK-01`, `UAT-TASK-02` tersedia. |
| Data | Biaya aktual 25.000 dan 15.000. |
| Temuan terkait | — |

Langkah:

1. Selesaikan `UAT-TASK-01` dengan `biaya_aktual = 25000`.
2. Periksa satu pengeluaran otomatis dengan `duplicate_key`, sumber tugas, status `berlaku`.
3. Selesaikan tugas yang sama lagi / panggil pembuatan otomatis kedua kali.
4. Ulangi untuk `UAT-TASK-02`.
5. Periksa F-13, F-14, dan RPT-11.

Hasil diharapkan: tepat satu pengeluaran per tugas; duplikat ditolak; nominal aktual; KPI dan selisih mencerminkan pengeluaran.

Kriteria lulus: tidak ada duplikat; angka cocok.
Kriteria gagal: dua expense dari satu tugas, nominal bukan aktual, atau F-13/F-14 tidak berubah.

---

#### UAT-13 — Status pengeluaran independen dari sumber (Q-12.5)

| Item | Isi |
|---|---|
| Requirement | Q-12.5 dan detail lanjutannya |
| Aktor | `UAT-ADMIN`, `UAT-OWNER`, `UAT-KARYAWAN`, `UAT-KURIR` |
| Prasyarat | Tiga expense uji: `UAT-EXP-01` (belum dikeluarkan), `UAT-EXP-02` (sudah dikeluarkan, tidak dapat dikembalikan), `UAT-EXP-03` (sudah dikeluarkan, dapat dikembalikan). |
| Data | Bukti biaya `UAT-BUKTI-BIAYA-01`. |
| Temuan terkait | #10 (flag dapat di-clear dua langkah) |

Langkah:

1. Batalkan `UAT-EXP-01`; periksa sumber tugas tetap `selesai`.
2. Coba batalkan/void `UAT-EXP-02`; periksa ditolak.
3. Coba tandai `biaya_benar_dikeluarkan = true` sebagai `UAT-KARYAWAN` dan `UAT-KURIR`.
4. Tandai biaya tanpa bukti; dokumentasikan hasilnya.
5. Pada `UAT-EXP-02`, ubah status ke `berlaku` dengan `biaya_benar_dikeluarkan = false` dan `tidak_dapat_dikembalikan = false`, lalu coba void.
6. Periksa riwayat status expense dan audit.

Hasil diharapkan:

- Status expense independen dari status sumber.
- Biaya belum dikeluarkan boleh dibatalkan; biaya sudah dikeluarkan dan tidak dapat dikembalikan tidak boleh dibatalkan/di-void.
- Penandaan `finance.manage` hanya Owner/Admin; bukti biaya wajib.
- Langkah 5: jika void berhasil setelah clear flag dua langkah, catat sebagai temuan Major dan minta keputusan Owner.

Kriteria lulus: aturan Q-12.5 terpenuhi; tidak ada jalur bypass flag.
Kriteria gagal: expense batal mengubah sumber; biaya non-refundable bisa dibatalkan; Karyawan bisa menandai biaya.

---

#### UAT-14 — Expense manual, duplikasi sumber, dan fallback kategori

| Item | Isi |
|---|---|
| Requirement | Q-12, Q-13 |
| Aktor | `UAT-ADMIN`, `UAT-KARYAWAN`, `UAT-OWNER` |
| Prasyarat | Master kategori `UAT-BAHAN`, `UAT-TRANSPORT`, dll. tersedia. |
| Data | Dua expense manual dengan `source_type = task`, `source_id = UAT-TASK-01`, masing-masing 5.000. |
| Temuan terkait | #9 (duplikat manual), #13 (fallback kategori teks) |

Langkah:

1. Buat dua expense manual dengan sumber yang sama; dokumentasikan apakah keduanya diterima.
2. Coba kelola kategori sebagai `UAT-KARYAWAN` dan `UAT-OWNER`.
3. Nonaktifkan/kosongkan master kategori pada lingkungan uji, lalu buat expense manual dengan kategori teks bebas.
4. Periksa laporan pengeluaran; dokumentasikan apakah kategori fallback tampil sebagai teks.
5. Kembalikan master kategori sesuai kondisi awal.

Hasil diharapkan: duplikasi sumber juga dicegah pada jalur manual; hanya Owner yang mengelola kategori; kategori wajib tersedia sehingga fallback tidak dipakai dalam kondisi normal.

Kriteria lulus: duplikat manual ditolak; otorisasi benar; tidak ada fallback di kondisi normal.
Kriteria gagal: duplikat diterima, Karyawan bisa mengelola kategori, atau laporan menampilkan kategori teks bebas tanpa penanda.

---

### 4.4 KPI, Laporan, Perbandingan, dan Ekspor

#### UAT-15 — Katalog KPI dan pembatasan scope per role

| Item | Isi |
|---|---|
| Requirement | Q-24; kontrak KPI V2 |
| Aktor | `UAT-OWNER`, `UAT-KARYAWAN`, `UAT-KURIR`, `UAT-TANPAIZIN`, `UAT-TAMU` |
| Prasyarat | KPI dihitung dari data skenario sebelumnya. |
| Data | 94 kode KPI; F-04 (keuangan), F-08/F-18/F-19/F-20 (operasional), L-08 (logistik). |
| Temuan terkait | #14 (metadata readiness), #8 (uji negatif) |

Langkah:

1. Ambil daftar KPI sebagai `UAT-OWNER`; hitung jumlah definisi.
2. Ambil metrik sebagai `UAT-KARYAWAN`; coba minta `only[]=F-04`.
3. Ambil metrik sebagai `UAT-KURIR`; periksa grup KPI yang tampil dan apakah hanya tugas sendiri yang dihitung.
4. Coba akses sebagai `UAT-TANPAIZIN` dan `UAT-TAMU`.
5. Periksa definisi KPI: `numerator`/`denominator`, status kesiapan, dan hasil pembagi nol.

Hasil diharapkan:

- 94 definisi tersedia; Owner melihat seluruh metrik.
- Karyawan hanya melihat metrik operasional; permintaan F-04 ditolak (403).
- Kurir hanya melihat metrik logistik untuk tugasnya sendiri.
- Tanpa izin/tamu ditolak.
- Rasio menampilkan pembilang dan penyebut; pembagi nol menghasilkan `null`/“tidak dapat dihitung”, bukan 0.
- Metadata status KPI sudah mencerminkan kondisi aktual (bukan `Sebagian`/`Belum siap` untuk KPI yang sudah berjalan).

Kriteria lulus: scope dan metadata benar.
Kriteria gagal: Karyawan melihat angka keuangan, Kurir melihat tugas orang lain, atau metadata menyesatkan dan Owner tidak menerimanya.

---

#### UAT-16 — Periode, perbandingan, dan kohort retensi M+1

| Item | Isi |
|---|---|
| Requirement | Q-17, Q-30, Q-32 |
| Aktor | `UAT-OWNER` |
| Prasyarat | Jam uji dikontrol; `UAT-ORDER-01`, `UAT-ORDER-04`, dan order M+1 tersedia. |
| Data | Kohort `UAT-PECIL-01`: first order 2026-11-01, returning 2026-12-05. Kohort 2026-12 belum lengkap observasinya. |
| Temuan terkait | #17 (timezone & `Belum final` global, tidak memblokir akses) |

Langkah:

1. Jalankan KPI untuk periode harian, mingguan (awal minggu Senin), bulanan, tahunan, dan custom.
2. Periksa `previous_value`, `change`, dan `change_percent`.
3. Periksa kohort 2026-11: status final, `returning = 1`.
4. Periksa kohort 2026-12: status `Belum final`; coba tetap mengaksesnya.
5. Bandingkan angka KPI kohort dengan baris detail laporan; periksa batas tanggap timezone di sekitar tengah malam.

Hasil diharapkan:

- Periode dan perbandingan sesuai definisi; awal minggu Senin.
- Kohort memakai `customer_id` dan first valid order; jendela observasi M+1.
- Kohort dengan jendela belum lengkap diberi status `Belum final` dan tetap dapat dilihat sebagai data sementara.
- Angka KPI dan detail laporan konsisten pada batas bulan/tengah malam.

Kriteria lulus: keempat poin terpenuhi.
Kriteria gagal: kohort memakai nomor telepon, `Belum final` memblokir akses, atau angka KPI/detail berbeda di batas bulan.

---

#### UAT-17 — Rekonsiliasi laporan RPT-01 s.d. RPT-14

| Item | Isi |
|---|---|
| Requirement | Q-17, Q-25, Q-28; P-16 |
| Aktor | `UAT-OWNER`, `UAT-ADMIN` |
| Prasyarat | Seluruh skenario sebelumnya sudah dijalankan. |
| Data | 14 laporan; fokus RPT-04, RPT-05, RPT-11, RPT-12, RPT-13, RPT-14. |
| Temuan terkait | #11, #13, #23 |

Langkah:

1. Untuk tiap laporan, buka ringkasan lalu drill-down/daftar detail dengan filter periode sama.
2. Bandingkan ringkasan dengan agregat detail, terutama:
   - RPT-04 pengeluaran dan RPT-11 selisih: F-13/F-14/F-21 harus masuk dan F-21 menjadi bagian F-13;
   - RPT-05 diskon: `nilai_sebelum` tidak boleh ditimpa nilai F-01 seluruh pesanan;
   - RPT-13 percobaan pembayaran: `pending`/`kedaluwarsa` adalah count, bukan rupiah;
   - RPT-14 status pengeluaran: status sumber dan penanda biaya tampil terpisah;
   - RPT-12 audit void: memuat `pesanan`, `pembayaran`, `pengeluaran`, `refund`, dan `antar_jemput`.
3. Periksa istilah pada RPT-11: **Selisih Pendapatan dan Pengeluaran**, bukan “Laba Bersih”.
4. Periksa dril-down menuju transaksi sumber dengan filter yang sama.

Hasil diharapkan: ringkasan = agregat detail untuk seluruh laporan; tidak ada nilai KPI yang menimpa agregat detail; RPT-12 mencakup void logistics.

Kriteria lulus: rekonsiliasi cocok untuk 14 laporan; label sesuai Q-17.
Kriteria gagal: selisih angka, RPT-12 tidak memuat `antar_jemput`, atau label “Laba Bersih” muncul di laporan V2.

---

#### UAT-18 — Ekspor PDF dan Excel untuk seluruh laporan dan periode

| Item | Isi |
|---|---|
| Requirement | Q-25; P-10 |
| Aktor | `UAT-OWNER`, `UAT-ADMIN`, `UAT-KARYAWAN`, `UAT-KURIR` |
| Prasyarat | Laporan tersedia untuk 5 periode. |
| Data | Matriks 14 laporan × 5 periode × 2 format = 140 berkas. |
| Temuan terkait | #12 (ekspor belum diuji lintas laporan), #14 (numerator/denominator tidak diekspor) |

Langkah:

1. Ekspor setiap laporan untuk periode harian, mingguan, bulanan, tahunan, dan custom dalam PDF dan XLSX.
2. Periksa Header: judul, periode/filter, waktu cetak, pembuat, dan definisi.
3. Bandingkan angka ringkasan dan detail di berkas dengan angka di layar.
4. Periksa nama berkas `{report}-{period}-{timestamp}.pdf|xlsx` dan bahwa XLSX memiliki dua sheet.
5. Coba ekspor sebagai `UAT-KARYAWAN` dan `UAT-KURIR`.

Hasil diharapkan: 140 berkas berhasil dibuat; angka konsisten; header lengkap; XLSX nyata (bukan CSV); ekspor ditolak untuk Karyawan/Kurir.

Kriteria lulus: seluruh kombinasi berhasil dan angka cocok.
Kriteria gagal: ada laporan/periode yang gagal diekspor, angka berbeda, atau role tanpa izin bisa mengekspor.

---

### 4.5 Permission, Audit, dan Batas V1/V2

#### UAT-19 — Matriks hak akses positif dan negatif

| Item | Isi |
|---|---|
| Requirement | Q-08, Q-25; matriks role BI |
| Aktor | Keempat role + `UAT-TANPAIZIN` + `UAT-TAMU` |
| Prasyarat | Akun uji tersedia; permission tidak dioverride menjelang UAT. |
| Data | Matriks aksi: verify, reject, reopen, refund approve, expense manage, expense-category manage, region import, export, finance KPI. |
| Temuan terkait | #8 |

Langkah:

1. Jalankan matriks aksi × role berikut:

| Aksi | Owner | Admin | Karyawan | Kurir |
|---|---|---|---|---|
| Verifikasi pembayaran | Ya | Ya | Tidak | Tidak |
| Reject pembayaran | Ya | Ya | Tidak | Tidak |
| Reopen attempt expired | Ya | Tidak | Tidak | Tidak |
| Approve/pay/void refund | Ya | Tidak | Tidak | Tidak |
| Expense manage & tandai biaya | Ya | Ya | Tidak | Tidak |
| Kelola kategori pengeluaran | Ya | Tidak | Tidak | Tidak |
| Import wilayah | Ya | Tidak | Tidak | Tidak |
| Ekspor PDF/Excel | Ya | Ya | Tidak | Tidak |
| Lihat KPI keuangan | Ya | Ya | Tidak | Tidak |
| Lihat logistik tugas sendiri | Ya | Ya | Ya | Ya |

2. Untuk setiap “Tidak”, akses langsung endpoint dengan token role tersebut.
3. Coba akses seluruh rute GET V2 sebagai `UAT-TANPAIZIN` dan `UAT-TAMU`.

Hasil diharapkan: semua aksi “Ya” berhasil; semua “Tidak” ditolak 403; tamu ditolak 401.

Kriteria lulus: seluruh sel matriks sesuai.
Kriteria gagal: satu saja aksi “Tidak” berhasil, atau tamu mendapat akses.

---

#### UAT-20 — Pemberian permission `bi.*` melalui endpoint V1

| Item | Isi |
|---|---|
| Requirement | Batas pemisahan V1/V2; matriks role |
| Aktor | `UAT-ADMIN`, `UAT-KARYAWAN` |
| Prasyarat | Endpoint V1 role-permission masih tersedia seperti pada HEAD. |
| Data | Permission `bi.refunds.approve` diberikan ke `UAT-KARYAWAN`. |
| Temuan terkait | #22 |

Langkah:

1. Sebagai `UAT-ADMIN`, beri permission `bi.refunds.approve` ke `UAT-KARYAWAN` melalui endpoint V1.
2. Sebagai `UAT-KARYAWAN`, coba menyetujui refund.
3. Periksa apakah berhasil; dokumentasikan sebagai kapabilitas yang disengaja atau celah.
4. Cabut kembali permission setelah uji.

Hasil diharapkan: endpoint V1 sebaiknya tidak dapat memberi permission khusus Owner; jika masih bisa, Owner menetapkan apakah ini diterima sebagai mekanisme user-level override atau perlu pembatasan.

Kriteria lulus: pembatasan diterapkan atau keputusan Owner tertulis menerima kondisi ini.
Kriteria gagal: Karyawan dapat approve refund tanpa keputusan Owner.

---

#### UAT-21 — Audit trail dan register void

| Item | Isi |
|---|---|
| Requirement | Q-21, Q-28 |
| Aktor | `UAT-OWNER` |
| Prasyarat | Skenario UAT-01 s.d. UAT-14 sudah dijalankan. |
| Data | `bi_audit_trails`, `payment_attempt_events`, `refund_events`, `expense_status_histories`. |
| Temuan terkait | #23 (cakupan void), immutability audit log |

Langkah:

1. Untuk setiap aksi pada UAT-01 s.d. UAT-14, buka endpoint audit dan periksa `actor`, `actor_name`, `reason`, `before`, `after`, dan `occurred_at`.
2. Buka `/api/v2/audit/void`; periksa apakah memuat void `pesanan`, `pembayaran`, `pengeluaran`, `refund`, dan `antar_jemput`.
3. Buka RPT-12 dan bandingkan isinya dengan endpoint audit.
4. Coba mengubah/menghapus record audit melalui API; dokumentasikan hasilnya.

Hasil diharapkan: audit lengkap; void logistics muncul di register; RPT-12 dan endpoint sejalan; record audit tidak dapat diubah/dihapus melalui API.

Kriteria lulus: keempat poin terpenuhi.
Kriteria gagal: actor/waktu/alasan kosong, void `antar_jemput` tidak muncul, RPT-12 menyembunyikan baris soft-deleted tanpa penjelasan, atau audit bisa diedit.

---

#### UAT-22 — Boundary V1/V2 dan regresi kompatibilitas

| Item | Isi |
|---|---|
| Requirement | Kontrak V1 tidak diubah; Q-10 |
| Aktor | `UAT-OWNER`, `UAT-ADMIN` |
| Prasyarat | Endpoint V1 tersedia di lingkungan uji. |
| Data | `UAT-ORDER-01` dengan `jumlah_bayar = 70000` dan `amount_applied = 61200`. |
| Temuan terkait | #4 (RolePermissionTest), #21 (SoftDeletes mengubah delete V1) |

Langkah:

1. Buka `/api/v1/services`, `/payment-methods`, `/orders`, `/payments`, dan `/dashboard`; pastikan merespons.
2. Periksa dashboard V1 tetap memakai `jumlah_bayar = 70000`.
3. Periksa V2 F-04 memakai `amount_applied = 61200`.
4. Hapus pesanan uji melalui endpoint V1; periksa apakah hard delete atau soft delete.
5. Catat bahwa `RolePermissionTest::test_admin_only_has_read_permissions` gagal karena test lama vs seeder V1, **bukan** defect V2; jangan menghitungnya sebagai kegagalan UAT V2.

Hasil diharapkan: endpoint V1 tetap berfungsi dengan semantik lama; V2 memakai `amount_applied`; perubahan `SoftDeletes` sudah menjadi keputusan Owner.

Kriteria lulus: kompatibilitas terjaga; keputusan atas `SoftDeletes` dan `RolePermissionTest` tercatat.
Kriteria gagal: endpoint V1 error, dashboard V1 memakai `amount_applied`, atau perubahan delete V1 belum mendapat keputusan.

---

## 5. Pemetaan Temuan Owner Review ke Skenario

| # temuan | Skenario / tindakan |
|---|---|
| 1 Phase 8 belum dimulai | Tidak di-UAT; tetap menunggu persetujuan terpisah. |
| 2 PRD belum diselaraskan | Keputusan Owner terpisah; bukan skenario UAT. |
| 3 Bukti sign-off per tahap | Keputusan administratif Owner. |
| 4 `RolePermissionTest` gagal | UAT-22 butir 5; keputusan Owner (perbarui test / ubah seeder). |
| 5 Q-11 bukan validator tulis | UAT-06 langkah 6. |
| 6 Q-16 auto-exclusion | UAT-04. |
| 7 Refund `reject`/`void` belum diuji | UAT-11. |
| 8 Uji negatif permission | UAT-07, UAT-15, UAT-19, UAT-11. |
| 9 Duplikat expense manual | UAT-14 langkah 1. |
| 10 Clear flag Q-12.5 dua langkah | UAT-13 langkah 5. |
| 11 Rekonsiliasi RPT-04/05/11/13/14 | UAT-17. |
| 12 Ekspor semua laporan × periode | UAT-18. |
| 13 `mergeKpi()` menimpa detail | UAT-17 langkah 2. |
| 14 Metadata KPI usang & numerator/denominator | UAT-15 langkah 5; UAT-18 langkah 2. |
| 15 Label “Laba Bersih” / “Pendapatan bersih” | UAT-17 langkah 3; UAT-02 (inspeksi UI). |
| 16 Actor outlet diperluas | UAT-02, UAT-03; keputusan Owner. |
| 17 Q-32 timezone & `Belum final` | UAT-16. |
| 18 QD-13 hard-coded `0` | UAT-21 langkah 1 (dokumentasi KPI kualitas). |
| 19 Constraint DB attempt/over-allocation | UAT-08 langkah 5; UAT-06 langkah 6. |
| 20 Backfill historis | Tidak di-UAT; Tahap 8. |
| 21 `SoftDeletes` mengubah delete V1 | UAT-22 langkah 4; keputusan Owner. |
| 22 `bi.*` diberikan lewat endpoint V1 | UAT-20. |
| 23 `/audit/void` tidak memuat `antar_jemput` | UAT-17 langkah 2, UAT-21 langkah 2. |
| 24 Q-36 bukan constraint DB | UAT-05 langkah 4. |

---

## 6. Exit Criteria dan Sign-off

### 6.1 Kriteria lulus UAT secara keseluruhan

1. **Semua 22 skenario** dinyatakan Lulus atau Ditunda dengan alasan yang disetujui Owner; tidak ada skenario Gagal yang tersisa.
2. **Tidak ada temuan Blocker.** Satu Blocker yang belum selesai membuat UAT gagal.
3. **Semua temuan Major** memiliki keputusan Owner: diperbaiki dan diuji ulang, atau diterima dengan catatan.
4. Angka keuangan inti rekonsiliasi: F-04/F-11/F-12, F-13/F-14/F-21, dan selisih pendapatan/pengeluaran konsisten antara KPI, laporan, detail, dan ekspor.
5. Matriks permission UAT-19 seluruhnya sesuai; tidak ada bypass.
6. Keputusan Owner atas temuan #4, #6, #10, #16, #21, #22, #23, dan #24 sudah tertulis.
7. Berita acara hasil UAT ditandatangani Owner.

### 6.2 Kriteria gagal UAT

- Ada temuan Blocker yang belum terselesaikan.
- Lebih dari satu skenario Major gagal dan belum ada keputusan Owner.
- Rekonsiliasi keuangan tidak cocok pada F-04/F-11/F-12 atau F-13/F-14/F-21.
- Ada aksi “Tidak” pada matriks permission yang ternyata berhasil.
- Backfill, migrasi produksi, atau deployment dilakukan sebelum berita acara ditandatangani — ini langsung menggagalkan UAT dan memerlukan eskalasi Owner.

### 6.3 Sign-off

| Peran | Nama | Tanggal | Tanda tangan |
|---|---|---|---|
| Owner (penerima) | | | |
| Admin/fasilitator | | | |
| Implementor | | | |

> Tanda tangan di atas **hanya** menyatakan penerimaan hasil UAT pada lingkungan uji. Tanda tangan ini **bukan** persetujuan backfill, migrasi produksi, deployment, commit, atau push.

---

## 7. Larangan dan Eskalasi

| Kondisi | Tindakan |
|---|---|
| Ragu apakah perintah menyentuh database produksi | Jangan jalankan; tanyakan Owner. |
| Ditemukan selisih angka keuangan | Hentikan skenario, capture bukti, eskalasi sebagai Blocker. |
| Ditemukan bypass permission | Hentikan seluruh UAT, eskalasi sebagai Blocker. |
| Diminta melakukan backfill/deploy saat UAT | Tolak; minta persetujuan Tahap 8 terpisah. |
| Prasyarat skenario tidak tersedia | Tandai Ditunda; jangan anggap Lulus. |
| Perlu perbaikan kode | Catat temuan; jangan mengubah kode dalam UAT tanpa persetujuan terpisah. |

---

## 8. Lampiran — Template Catatan Hasil UAT

| Field | Isi |
|---|---|
| ID temuan | `UAT-F-xx` |
| ID skenario | `UAT-xx` |
| Severity | Blocker / Major / Minor |
| Langkah ke- | |
| Data uji | |
| Hasil aktual | |
| Hasil diharapkan | |
| Bukti | Respons API / tangkapan layar / id entity |
| Jam uji | |
| Keputusan Owner | Perbaiki / terima dengan catatan / ditunda |
| Status | Open / Closed |
| Tanggal tutup | |

### Ringkasan harian

| Tanggal | Skenario dijalankan | Lulus | Gagal | Ditunda | Blocker | Major | Minor | Catatan Owner |
|---|---|---:|---:|---:|---:|---:|---:|---|
| | | | | | | | | |

---

## 9. Penutup

Rencana UAT ini disusun untuk ditinjau Owner. UAT **belum dijalankan** dan tidak boleh dijalankan pada data produksi. Setelah Owner menyetujui rencana ini dan keputusan atas temuan terbuka, UAT dapat dimulai pada lingkungan terisolasi memakai data sintetis. Hasil UAT menjadi dasar keputusan Tahap 8, bukan pengganti keputusan tersebut.
