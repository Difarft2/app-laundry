# Tracker Eksekusi Pengujian Manual — Core & BI V2

**Status:** BELUM DIEKSEKUSI. Semua kolom hasil kosong/`NR` (*not run*). **Jangan** mengisi PASS sebelum skenario benar-benar dijalankan dan buktinya dikumpulkan.

| Atribut | Nilai |
|---|---|
| Branch | `feature/bi-v2-core-integration` |
| Commit | `a3fabce` |
| Rencana Core | `docs/testing/CORE_MANUAL_TEST_PLAN.md` (CORE-01..CORE-34) |
| Rencana BI V2 | `docs/testing/BI_V2_MANUAL_TEST_PLAN.md` (BI2-01..BI2-35) |
| Hasil automated (konteks, bukan hasil manual) | Backend 148/148 passed; dashboard type-check & build PASS |
| Lingkungan | `APP_ENV=testing`, DB testing yang diotorisasi: `mysql/laundry_phase1_test` |

## 0. Cara pakai

| Status | Arti |
|---|---|
| `NR` | Belum dijalankan (**nilai awal semua skenario**) |
| `PASS` | Semua langkah sesuai, bukti lengkap, tanpa Blocker/Major |
| `FAIL` | Ada penyimpangan; isi ID temuan & severity |
| `DEFERRED` | Prasyarat `[EXT]`/`[BLOKIR]` belum tersedia; **tidak** dihitung PASS |
| `BLOCKED` | Eksekusi dihentikan karena Blocker/pencemaran data |

Aturan: isi `test_clock`, ID entitas uji, dan lokasi bukti untuk setiap skenario. Jika angka agregat tidak bisa direkonsiliasi, tandai `BLOCKED` dan buat temuan Blocker.

---

## 1. Urutan eksekusi (Core dulu, BI V2 kemudian)

| Fase | Lingkup | ID | Gate sebelum lanjut |
|---|---|---|---|
| 0 | Prasyarat & snapshot awal | PRE-C01..PRE-C11, PRE-01..PRE-10 | Semua prasyarat terjawab; snapshot tersimpan |
| 1A | Core — akun, master, dashboard | CORE-01..CORE-04 | Tidak ada Blocker; Q-C1 dijawab untuk skenario yang bergantung |
| 1B | Core — pemesanan, antrean, proses, pembatalan | CORE-05..CORE-11 | Status & aktor terverifikasi |
| 1C | Core — penugasan & antar-jemput | CORE-12..CORE-18 | Landing key & jam uji tersedia |
| 1D | Core — pembayaran | CORE-19..CORE-23 | Idempotensi & anti double count lolos |
| 1E | Core — pengeluaran | CORE-24..CORE-27 | Duplikasi & flag one-way lolos |
| 1F | Core — hak akses & boundary | CORE-28..CORE-34 | Tidak ada privilege escalation |
| 2A | BI V2 — dashboard & KPI | BI2-01..BI2-07 | Data Core tersedia & tidak tercemar |
| 2B | BI V2 — laporan, filter, drill-down | BI2-08..BI2-24 | Summary = detail |
| 2C | BI V2 — pembayaran, refund, pengeluaran | BI2-25..BI2-28 | Bukti refund tersedia |
| 2D | BI V2 — pelanggan & wilayah | BI2-29..BI2-30 | Master wilayah tersedia |
| 2E | BI V2 — audit & ekspor | BI2-31..BI2-35 | 140 ekspor selesai |
| 3 | Penutupan | Rekonsiliasi, temuan, sign-off | Owner sign-off tertulis |

---

## 2. Tracker Core

| ID | Fitur | Jenis | Role | Status | Tgl | Test clock | ID entitas uji | Bukti | Temuan | Severity | Keputusan Owner |
|---|---|---|---|---|---|---|---|---|---|---|---|
| CORE-01 | Login/me/dashboard per role | Normal/Permission | 4 role | NR | | | | | | | |
| CORE-02 | Master layanan & waktu layanan | Normal/Permission/Validasi | Admin/Karyawan/Owner | NR | | | | | | | |
| CORE-03 | Metode pembayaran & pengaturan | Normal/Permission/Validasi | Admin | NR | | | | | | | |
| CORE-04 | Pengguna & persetujuan | Normal/Permission | Admin/Owner | NR | | | | | | | Q-C1 |
| CORE-05 | Pemesanan V1 & min 5 kg | Normal/Validasi | Karyawan | NR | | | | | | | Q-C1, Q-C5 |
| CORE-06 | Pemesanan V2 multi-baris | Normal/Khusus | Karyawan/Admin | NR | | | | | | | Q-C1, Q-O3 |
| CORE-07 | Detail/struk/lookup/antrean | Normal | Karyawan/Admin | NR | | | | | | | |
| CORE-08 | Transisi status V1 vs V2 | Validasi/Khusus | Karyawan/Owner | NR | | | | | | | Q-C3 |
| CORE-09 | Proses laundry & scan QR | Normal/Permission | Karyawan | NR | | | | | | | Q-C2 |
| CORE-10 | Penyelesaian & aktor | Khusus/Validasi | Kurir/Karyawan | NR | | | | | | | Q-C4 |
| CORE-11 | Pembatalan/void pesanan | Pembatalan/Permission | Owner/Karyawan | NR | | | | | | | |
| CORE-12 | Task internal & landing | Normal/Validasi | Admin/Karyawan | NR | | | | | | | Q-C7 |
| CORE-13 | Verifikasi/tolak landing | Normal/Permission | Karyawan/Admin/Owner | NR | | | | | | | |
| CORE-14 | Penugasan kurir | Normal/Validasi/Permission | Owner/Admin/Karyawan | NR | | | | | | | |
| CORE-15 | Kurir update status task | Normal/Validasi | Kurir | NR | | | | | | | |
| CORE-16 | Link order & expense otomatis | Khusus | Karyawan/Kurir/Admin | NR | | | | | | | |
| CORE-17 | Void task & independensi biaya | Pembatalan/Khusus | Owner/Admin | NR | | | | | | | |
| CORE-18 | Transisi invalid & akses task | Kegagalan/Permission | Kurir/Karyawan/guest | NR | | | | | | | |
| CORE-19 | Pembayaran V1 & riwayat | Normal/Permission | Karyawan/Admin/Owner | NR | | | | | | | Q-C1 |
| CORE-20 | Tunai V2 & idempotensi | Normal/Validasi | Karyawan | NR | | | | | | | |
| CORE-21 | Non-tunai: pending/verify/expire/reopen | Permission/Kegagalan | Karyawan/Admin/Owner | NR | | | | | | | Q-C6 |
| CORE-22 | Retry & anti double count | Khusus | Karyawan/Admin | NR | | | | | | | |
| CORE-23 | Pembayaran pada order batal | Pembatalan/Validasi | Karyawan/Owner | NR | | | | | | | |
| CORE-24 | Pengeluaran V1 & hard delete | Normal/Permission | Owner/Admin | NR | | | | | | | Q-C1, Q-C12 |
| CORE-25 | Pengeluaran V2 manual & duplikat | Normal/Validasi | Admin/Owner | NR | | | | | | | |
| CORE-26 | Expense otomatis & anti-duplikasi | Khusus | Kurir/Admin | NR | | | | | | | |
| CORE-27 | Koreksi/void expense & flag | Pembatalan/Permission | Owner/Admin | NR | | | | | | | |
| CORE-28 | Role permission & penolakan `bi.*` | Permission/Validasi | Admin/Owner | NR | | | | | | | |
| CORE-29 | Override GRANT/DENY | Khusus/Permission | Admin | NR | | | | | | | Q-C8 |
| CORE-30 | Boundary V1/V2 & legacy | Khusus | Owner/Admin | NR | | | | | | | Q-C5, Q-C12 |
| CORE-31 | Error envelope & timestamp V2 | Kegagalan | Owner/guest | NR | | | | | | | |
| CORE-32 | Landing request & tracking | Normal/Kegagalan | Klien landing | NR | | | | | | | Q-C7 |
| CORE-33 | State UI Core | Kegagalan | Karyawan/Admin | NR | | | | | | | |
| CORE-34 | Regresi dashboard V1 | Normal | 4 role | NR | | | | | | | |

**Subtotal Core:** PASS `0` · FAIL `0` · DEFERRED `0` · BLOCKED `0` · NR `34`.

---

## 3. Tracker BI V2

| ID | Fitur | Jenis | Role | Status | Tgl | Test clock | ID entitas uji | Bukti | Temuan | Severity | Keputusan Owner |
|---|---|---|---|---|---|---|---|---|---|---|---|
| BI2-01 | Dashboard Owner & KPI keuangan | Normal | Owner | NR | | | | | | | |
| BI2-02 | Dashboard Operasional | Normal | Admin/Karyawan | NR | | | | | | | |
| BI2-03 | Dashboard Kurir & scope | Normal/Permission | Kurir | NR | | | | | | | |
| BI2-04 | Katalog 95 definisi KPI | Normal | Owner | NR | | | | | | | Q-O13 |
| BI2-05 | KPI keuangan & anti double count | Khusus | Owner | NR | | | | | | | Q-O9 |
| BI2-06 | Periode, perbandingan, nol | Validasi | Owner | NR | | | | | | | Q-O4 |
| BI2-07 | Scope KPI per role | Permission | 4 role + negatif | NR | | | | | | | Q-O2, Q-O3 |
| BI2-08 | Daftar RPT-01..14 & filter | Normal | Owner/Admin/Karyawan | NR | | | | | | | Q-O13 |
| BI2-09 | Filter periode & validasi | Validasi | Owner | NR | | | | | | | |
| BI2-10 | RPT-01 Uang Aktual + drill-down | Normal/Khusus | Owner | NR | | | | | | | |
| BI2-11 | RPT-02 & RPT-03 | Normal | Owner/Admin | NR | | | | | | | |
| BI2-12 | RPT-04 & Q-12.5 | Khusus | Owner/Admin | NR | | | | | | | Q-O9 |
| BI2-13 | RPT-05 diskon & presisi | Khusus | Owner | NR | | | | | | | Q-O12 |
| BI2-14 | RPT-06 refund & expired funds | Khusus | Owner | NR | | | | | | | Q-O9 |
| BI2-15 | RPT-07 layanan per baris | Normal | Owner | NR | | | | | | | |
| BI2-16 | RPT-08 pelanggan & kohort | Khusus | Owner | NR | | | | | | | Q-O11 |
| BI2-17 | RPT-09 logistik & wilayah | Normal | Owner/Admin | NR | | | | | | | |
| BI2-18 | RPT-10 & O-02 | Normal | Admin/Karyawan | NR | | | | | | | |
| BI2-19 | RPT-11 label Selisih | Normal/Validasi | Owner | NR | | | | | | | |
| BI2-20 | RPT-12 void register | Khusus | Owner | NR | | | | | | | |
| BI2-21 | RPT-13 satuan attempt | Validasi | Owner | NR | | | | | | | |
| BI2-22 | RPT-14 status pengeluaran | Normal | Owner/Admin | NR | | | | | | | |
| BI2-23 | Paritas summary/detail/dashboard/ekspor | Khusus | Owner | NR | | | | | | | |
| BI2-24 | State UI & error envelope | Kegagalan | Owner/guest | NR | | | | | | | |
| BI2-25 | Daftar pembayaran & riwayat | Normal | Admin | NR | | | | | | | Q-O7 |
| BI2-26 | Verify/reject/expire/retry/reopen | Permission/Kegagalan | Admin/Owner/Karyawan | NR | | | | | | | Q-O18 |
| BI2-27 | Alur refund lengkap | Normal/Pembatalan | Karyawan/Admin/Owner | NR | | | | | | | Q-O9 |
| BI2-28 | Pengeluaran & kategori | Normal/Permission | Admin/Owner | NR | | | | | | | Q-O3 |
| BI2-29 | Pelanggan & review pemetaan | Khusus | Admin/Owner | NR | | | | | | | |
| BI2-30 | Wilayah & import | Normal/Permission | Owner | NR | | | | | | | Q-O10 |
| BI2-31 | Audit 5 seksi & immutable | Khusus/Permission | Owner/Karyawan | NR | | | | | | | Q-O16 |
| BI2-32 | Ekspor 14×5×2 | Normal | Owner/Admin | NR | | | | | | | Q-O15 |
| BI2-33 | Ekspor ditolak tanpa izin | Permission | Karyawan/Kurir/guest | NR | | | | | | | |
| BI2-34 | Ekspor gagal & format invalid | Kegagalan/Validasi | Owner | NR | | | | | | | Q-O15 |
| BI2-35 | Inventarisasi keterbatasan UI | Khusus | Owner | NR | | | | | | | Q-O5, Q-O6, Q-O7 |

**Subtotal BI V2:** PASS `0` · FAIL `0` · DEFERRED `0` · BLOCKED `0` · NR `35`.

---

## 4. Matriks ekspor (BI2-32)

Isi tiap sel dengan `NR` → lalu `PASS`/`FAIL` + nomor bukti. Total 14 laporan × 5 periode × 2 format = **140 permintaan**. Format CSV **tidak** termasuk kontrak.

| Laporan | daily PDF | daily XLSX | weekly PDF | weekly XLSX | monthly PDF | monthly XLSX | yearly PDF | yearly XLSX | custom PDF | custom XLSX |
|---|---|---|---|---|---|---|---|---|---|---|
| RPT-01 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-02 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-03 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-04 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-05 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-06 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-07 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-08 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-09 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-10 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-11 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-12 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-13 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |
| RPT-14 | NR | NR | NR | NR | NR | NR | NR | NR | NR | NR |

**Rekap ekspor:** permintaan dijalankan `0/140` · sukses `0` · gagal `0` · selisih angka PDF/XLSX vs UI `0` (belum diukur).

---

## 5. Snapshot data & pemeriksaan pencemaran

Isi sebelum eksekusi (Fase 0) dan sesudah tiap fase. Delta dihitung dari entitas uji yang tercatat, bukan dari dugaan.

| Entitas | Sebelum | Sesudah Core | Sesudah BI V2 | Delta yang diharapkan | Delta aktual | Verdict |
|---|---|---|---|---|---|---|
| Pesanan (aktif) | | | | Hanya order uji | | NR |
| Pesanan void/batal | | | | Bertambah sesuai void uji | | NR |
| Attempt pembayaran | | | | Termasuk retry; tidak duplikat | | NR |
| Refund | | | | Termasuk void; tidak dihapus | | NR |
| Pengeluaran (berlaku) | | | | Hanya expense uji & auto task | | NR |
| Pengeluaran void/dibatalkan | | | | Bertambah sesuai uji | | NR |
| Task antar-jemput | | | | Termasuk task gagal/void | | NR |
| Customer | | | | Suffix unik per skenario | | NR |
| Region | | | | Tidak ada duplikat hasil import | | NR |
| Audit trail | | | | Bertambah, tidak bisa dihapus | | NR |
| F-04 / F-05 / F-11 / F-12 | | | | Rekonsiliasi sesuai `paid_at` | | NR |
| F-13 / F-14 / F-21 | | | | Sesuai expense berlaku & batal | | NR |

Aturan: jika `Delta aktual` ≠ `Delta yang diharapkan`, tandai **FAIL/BLOCKED** dan buat temuan Blocker.

---

## 6. Log pertanyaan Owner

Semua masih **Menunggu jawaban**. Jangan mengisi jawaban sendiri.

| ID | Pertanyaan singkat | Status | Jawaban Owner | Tgl | Dampak |
|---|---|---|---|---|---|
| Q-C1 | Matriks role V1: dokumen `test-accounts.md` vs seeder/migrasi `000006` | Menunggu | | | CORE-01/04/05/19/24; BI2-07 |
| Q-C2 | Menu `Proses Laundry` → `/laundry-process` (404), disengaja atau temuan? | Menunggu | | | CORE-09 |
| Q-C3 | V1 transisi bebas vs V2 alur ketat + `sub_status` | Menunggu | | | CORE-08 |
| Q-C4 | Acuan penyelesaian: V1 auto-complete vs V2 bukti+penerima | Menunggu | | | CORE-10 |
| Q-C5 | Aturan min 5 kg hanya di V1 — disengaja atau gap? | Menunggu | | | CORE-05/06, CORE-30 |
| Q-C6 | Scheduler expiry aktif atau tidak di testing? | Menunggu | | | CORE-21/22, BI2-26 |
| Q-C7 | File landingpage yang dimodifikasi lokal termasuk cakupan? Nilai `landing.key`? | Menunggu | | | CORE-12/32 |
| Q-C8 | Bolehkah jam diatur & akun/override dibuat di DB testing? | Menunggu | | | CORE-04/21/29 |
| Q-C9 | Apakah notifikasi WhatsApp/WAHA masuk cakupan? | Menunggu | | | Bagian 5 Core |
| Q-C10 | Data `UAT-` historis boleh dipakai atau harus suffix unik? | Menunggu | | | Semua |
| Q-C11 | Cakupan endpoint V2 untuk alur Core: semua atau minimal integrasi? | Menunggu | | | CORE-06/16/20–27 |
| Q-C12 | Hard delete V1 tetap expected behavior? | Menunggu | | | CORE-11/24/30 |
| Q-O1 | UAT historis jadi baseline atau harus dijalankan ulang di `a3fabce`? | Menunggu | | | Semua BI2 |
| Q-O2 | Nilai `VITE_API_BASE_URL` & akun `UAT-*` (termasuk negatif) | Menunggu | | | PRE-04/05, BI2-07/24/31/33 |
| Q-O3 | Matriks permission V1 vs V2 mana yang dipakai | Menunggu | | | BI2-07/25–28 |
| Q-O4 | Tampilan timestamp UTC vs perhitungan `Asia/Jakarta` | Menunggu | | | BI2-06/35 |
| Q-O5 | Selector format ekspor tidak berpengaruh — diterima atau temuan? | Menunggu | | | BI2-32/35 |
| Q-O6 | Tidak ada pagination di Pelanggan/Wilayah — diterima? | Menunggu | | | BI2-29/30/35 |
| Q-O7 | Pencarian pembayaran teks non-numerik diabaikan — disengaja? | Menunggu | | | BI2-25/35 |
| Q-O8 | Endpoint KPI mandiri & `/orders`,`/tasks` perlu diuji terpisah? | Menunggu | | | BI2-04/06 |
| Q-O9 | Nilai bukti & `verified_amount` untuk refund `expired_funds` | Menunggu | | | BI2-05/12/14/27 |
| Q-O10 | Berkas master wilayah yang boleh diimpor & sumbernya | Menunggu | | | BI2-30 |
| Q-O11 | Metode jam terkontrol untuk expiry & kohort M+1 | Menunggu | | | BI2-16/26 |
| Q-O12 | Multi-baris order boleh diuji walau PRD 2.0 masih draft? | Menunggu | | | BI2-13, CORE-06 |
| Q-O13 | Angka resmi: 62 vs 61 rute; 95 vs 94 KPI | Menunggu | | | BI2-04/08 |
| Q-O14 | Data `UAT-` historis boleh dipakai? | Menunggu | | | Bagian 2.1 BI2 |
| Q-O15 | tmp writable/kuota & simulasi gagal tulis ekspor | Menunggu | | | BI2-32/34 |
| Q-O16 | Filter audit lanjutan perlu diuji via API? | Menunggu | | | BI2-31 |
| Q-O17 | Hasil dibandingkan dengan angka UAT historis atau tidak? | Menunggu | | | Rekap akhir |
| Q-O18 | Konflik scheduler: kode ada, dokumen menyatakan tidak ada | Menunggu | | | BI2-26, CORE-21 |

---

## 7. Log temuan

Belum ada temuan karena belum ada eksekusi. Gunakan format ini saat mengisi.

| ID temuan | Skenario | Severity (Blocker/Major/Minor) | Deskripsi | Bukti | Keputusan Owner | Status |
|---|---|---|---|---|---|---|
| F-001 | | | | | | Open |
| F-002 | | | | | | Open |
| F-003 | | | | | | Open |

Aturan eskalasi: Blocker → hentikan fase, laporkan Owner; Major → harus ada keputusan tertulis sebelum sign-off; Minor → dicatat dalam berita acara.

---

## 8. Ringkasan harian

| Tanggal | Fase | Skenario dijalankan | PASS | FAIL | DEFERRED | BLOCKED | Catatan |
|---|---|---|---|---|---|---|---|
| | | | | | | | Belum ada eksekusi |

---

## 9. Kriteria keluar & sign-off (**belum terpenuhi**)

| # | Kriteria | Status |
|---|---|---|
| 1 | Seluruh CORE-01..CORE-34 berstatus PASS atau DEFERRED dengan persetujuan Owner | `[ ]` |
| 2 | Seluruh BI2-01..BI2-35 berstatus PASS atau DEFERRED dengan persetujuan Owner | `[ ]` |
| 3 | 140/140 permintaan ekspor selesai tanpa kegagalan | `[ ]` |
| 4 | F-04/F-05/F-11/F-12 dan F-13/F-14/F-21 rekonsiliasi di KPI, laporan, drill-down, dan ekspor | `[ ]` |
| 5 | Tidak ada Blocker; semua Major memiliki keputusan Owner | `[ ]` |
| 6 | Matriks permission Core & BI V2 sesuai keputusan Owner (Q-C1/Q-O3) | `[ ]` |
| 7 | Snapshot Bagian 5 menunjukkan tidak ada pencemaran/double counting | `[ ]` |
| 8 | Semua pertanyaan Bagian 6 dijawab Owner | `[ ]` |
| 9 | Berita acara eksekusi dibuat & ditandatangani | `[ ]` |

**Tanda tangan:** belum ada. UAT historis pada `develop @ 6802ace` (`Approved / Passed by Owner`, 29 Nov 2026) **tidak** dipakai sebagai tanda tangan untuk branch `a3fabce`.

---

## 10. Batasan yang tetap berlaku

- Tidak mengubah implementasi aplikasi, PRD, atau keputusan Owner.
- Tidak menjalankan migrasi/seeder selain DB testing yang diotorisasi.
- Tidak merge ke `develop`/`main`, tidak reset/clean/force push, tidak menghapus stash.
- Tidak memulai API V3 atau payment gateway.
- Tidak mengklaim pengujian manual lulus sebelum benar-benar dijalankan.
