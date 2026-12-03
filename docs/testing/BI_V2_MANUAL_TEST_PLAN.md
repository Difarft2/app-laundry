# Rencana Pengujian Manual — BI V2

> **ARCHIVED / SUPERSEDED (3 Dec 2026):** Dokumen historis. Kontrak akses di
> dokumen ini sudah tidak berlaku. Sumber kebenaran RBAC saat ini:
> `docs/audit/FEATURE_MATRIX.md`. Jangan gunakan dokumen ini untuk verifikasi
> izin/role terkini.

**Status dokumen:** DRAFT — **belum dijalankan**. Tidak ada skenario di bawah yang boleh ditandai PASS sebelum dieksekusi dan dibuktikan.

| Atribut | Nilai |
|---|---|
| Branch | `feature/bi-v2-core-integration` |
| Commit yang diaudit | `a3fabce` |
| Baseline dokumen | `develop @ 6802ace` (historis), disesuaikan dengan kontrak `a3fabce` |
| Sumber utama | `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`, `docs/bi/BI_AUDIT_DECISION_LOG.md`, `docs/bi/BI_V2_OWNER_DECISIONS.md`, `docs/bi/BI_V2_INTERNAL_CONTRACT.md`, `docs/bi/BI_KPI_METADATA_AUDIT.md`, `docs/bi/BI_UAT_PLAN.md`, `docs/bi/BI_UAT_RESULT.md`, `docs/api-docs/v2/README.md`, `backend/routes/api/v2/*.php`, `dashboard/src/router/index.ts`, `dashboard/src/services/bi-v2.ts`, `dashboard/src/stores/biV2.ts`, `dashboard/src/views/BI/V2/**` |
| Urutan eksekusi | **Setelah** seluruh skenario `CORE_MANUAL_TEST_PLAN.md` selesai |
| Lingkungan | **Hanya** `APP_ENV=testing` + database `mysql/laundry_phase1_test` yang sudah diotorisasi |

> **Pemisahan keputusan:** UAT historis (`docs/bi/BI_UAT_RESULT.md`) mencatat *Approved / Passed by Owner* pada 29 November 2026 pada baseline `develop`. Itu **bukan** bukti bahwa branch `a3fabce` telah diuji manual, dan **bukan** izin migrasi produksi, backfill, deployment, scheduler, monitoring, atau perubahan PRD. Rencana ini hanya menyiapkan eksekusi ulang pada branch ini.

---

## 1. Konvensi penulisan skenario

Setiap skenario memiliki: ID, fitur/tujuan, peran, prasyarat & data demo, langkah berurutan, hasil aktual yang diharapkan, kriteria PASS/FAIL, dan bukti.

**Jenis skenario:** `Normal` · `Validasi` · `Permission` · `Kegagalan` · `Pembatalan` · `Khusus`.

**Penanda ketersediaan:**

| Tag | Arti |
|---|---|
| `[EXT]` | Membutuhkan konfigurasi/layanan eksternal atau akses yang belum terkonfirmasi. **Tidak boleh dijalankan** sebelum Owner menjawab pertanyaan terkait. |
| `[BLOKIR]` | Belum dapat diuji tanpa persiapan tambahan (data master, jam terkontrol, berkas bukti, akun khusus). |
| `[OWNER]` | Mengandung ekspektasi yang masih memerlukan keputusan Owner; jangan pilih salah satu interpretasi sendiri. |

**Aturan PASS/FAIL global:**

- **PASS** hanya jika seluruh langkah menghasilkan hasil yang diharapkan, **tidak ada** temuan Blocker/Major pada skenario tersebut, dan bukti lengkap (response API, tanggal/jam uji, ID entitas, screenshot).
- **FAIL** jika ada penyimpangan, permission bypass, angka uang/KPI salah, aktor salah, atau error envelope bukan JSON.
- **DEFERRED** jika prasyarat `[EXT]`/`[BLOKIR]` belum tersedia. DEFERRED **tidak** dihitung sebagai PASS.
- **Blocker** (hentikan eksekusi skenario, laporkan segera): alur inti rusak, angka uang/KPI salah, privilege escalation, data tercampur antar-skenario.
- **Major**: laporan/audit tidak rekonsiliasi, drill-down ≠ summary, ekspor ≠ layar.
- **Minor**: kosmetik/label administratif; tetap dicatat, tidak otomatis FAIL bila Owner menyetujui.

**Envelope API V2 yang diharapkan:** sukses `{success, message, data}`; gagal `{success, message, errors}`; `401` tidak terautentikasi, `403` tidak berizin, `404` tidak ditemukan, `422` validasi, `500` fallback. **Tidak boleh** mengembalikan HTML.

---

## 2. Prasyarat eksekusi (semua skenario)

| ID | Prasyarat | Cara verifikasi | Status |
|---|---|---|---|
| PRE-01 | Branch dan commit sesuai (`a3fabce`), tidak ada perubahan implementasi yang dibuat oleh penguji | `git status --short --branch`, `git rev-parse --short HEAD` | `[ ]` |
| PRE-02 | Backend aktif dengan `APP_ENV=testing` dan terhubung hanya ke `mysql/laundry_phase1_test` | `BiTestDatabaseGuardProvider` menolak DB lain; **jangan** menjalankan perintah jika ragu | `[ ]` |
| PRE-03 | Migrasi `2026_11_29_000001` s.d. `000008` sudah `Ran` di DB testing yang diotorisasi | `php artisan migrate:status --env=testing` (hanya di DB testing) | `[ ]` |
| PRE-04 | Akun `UAT-OWNER`, `UAT-ADMIN`, `UAT-KARYAWAN`, `UAT-KURIR`, `UAT-TANPAIZIN`, `UAT-TAMU` tersedia dan permission dimuat ulang (logout/login) | Login tiap akun, cek `/auth/me` dan daftar permission | `[ ]` `[EXT]` |
| PRE-05 | `VITE_API_BASE_URL` dashboard mengarah ke backend testing yang sama; client menambahkan `/v2` | `dashboard/.env`, cek Network tab saat login | `[ ]` `[EXT]` |
| PRE-06 | Jam uji terkontrol (`Carbon::setTestNow()` atau mekanisme testing yang disetujui) dan dicatat per skenario | Catat `test_clock` di bukti | `[ ]` `[BLOKIR]` |
| PRE-07 | Data master demo tersedia: layanan, metode `tunai`/`transfer_bank`/`qris`, kategori pengeluaran, wilayah `UAT-PROV-A → UAT-KOTA-A1 → UAT-KEC-A11`, kurir `UAT-KURIR-01` | Query DB testing / UI | `[ ]` |
| PRE-08 | Ranking/agregat awal (snapshot) dicatat **sebelum** skenario apa pun: jumlah order, attempt, refund, expense, customer, region, audit trail | Simpan snapshot di tracker | `[ ]` |
| PRE-09 | Berkas bukti untuk `evidence_reference` refund dan bukti serah terima tersedia di lingkungan testing | Konfirmasi ke Owner | `[ ]` `[EXT]` |
| PRE-10 | Penulisan direktori temporari backend untuk XLSX/PDF tersedia dan kuota mencukupi | Uji satu ekspor kecil; OPS-05 masih terbuka | `[ ]` `[EXT]` |

### 2.1 Aturan data demo anti-pencemaran

1. Semua entitas baru wajib berprefiks `UAT-` plus suffix unik per run, mis. `UAT-BI2-<TANGGAL>-<RUN>-<NOMOR>`. **Jangan** memakai kembali `UAT-ORDER-01/02/03/04`, `UAT-TASK-01/02`, atau nominal `61.200`, `40.000`, `60.000`, `25.000`, `15.000` karena sudah dipakai fixture historis.
2. Gunakan `customer_id` berbeda per skenario. **Jangan** memakai nomor telepon nyata; pakai rentang `0813xxxxxxx` yang sengaja tidak aktif.
3. Gunakan nominal bulat kelipatan `1.000`, kecuali skenario presisi (BI2-13) yang wajib memakai sen unik.
4. Jangan hard delete, reset, clean, atau reseed untuk "membersihkan" data. Void dibuat melalui API dan tetap menjadi bukti.
5. Sebelum setiap skenario, catat nilai agregat terkait; sesudah skenario, verifikasi **delta** hanya berasal dari entitas skenario itu. KPI yang memakai `paid_at` harus dicek pada periode yang benar (UTC `Z` disimpan, batas `Asia/Jakarta` inklusif).
6. Entitas yang dibatalkan/void harus tetap terlihat di `RPT-12`/audit, dan **tidak** boleh menambah F-04/F-11/F-12/F-13.
7. Jika angka agregat tidak kembali ke baseline yang diharapkan setelah dikurangi entitas uji, tandai **FAIL — potensi double counting/pencemaran**.

---

## 3. Indeks skenario

| ID | Fitur | Jenis | Role utama | Catatan |
|---|---|---|---|---|
| BI2-01 | Dashboard Owner & KPI keuangan | Normal | Owner | — |
| BI2-02 | Dashboard Operasional | Normal | Admin/Karyawan | — |
| BI2-03 | Dashboard Kurir & scope | Normal/Permission | Kurir | — |
| BI2-04 | Katalog 95 definisi KPI | Normal | Owner | — |
| BI2-05 | KPI F-04/F-05/F-11/F-12/F-14/F-22 & breakdown | Khusus | Owner | Anti double count |
| BI2-06 | Periode, perbandingan, penyebut nol | Validasi | Owner | — |
| BI2-07 | Scope KPI per role | Permission | 4 role + negatif | — |
| BI2-08 | Daftar RPT-01–RPT-14 & filter dinamis | Normal | Owner/Admin | — |
| BI2-09 | Filter periode & custom invalid | Validasi | Owner | — |
| BI2-10 | RPT-01 Uang Aktual + drill-down | Normal/Khusus | Owner | Summary = detail |
| BI2-11 | RPT-02 Nilai Pesanan & RPT-03 Piutang | Normal | Owner/Admin | — |
| BI2-12 | RPT-04 Pengeluaran & Q-12.5 | Khusus | Owner/Admin | — |
| BI2-13 | RPT-05 Diskon & alokasi presisi | Khusus | Owner | `[OWNER]` |
| BI2-14 | RPT-06 Refund & `expired_funds` | Khusus | Owner | `[EXT]` bukti |
| BI2-15 | RPT-07 Layanan (grain baris) | Normal | Owner | — |
| BI2-16 | RPT-08 Pelanggan & kohort C-05 | Khusus | Owner | `[BLOKIR]` jam |
| BI2-17 | RPT-09 Logistik & wilayah | Normal | Owner/Admin | — |
| BI2-18 | RPT-10 Operasional & O-02 | Normal | Admin/Karyawan | — |
| BI2-19 | RPT-11 label Selisih | Normal/Validasi | Owner | — |
| BI2-20 | RPT-12 Audit Data Void | Khusus | Owner | — |
| BI2-21 | RPT-13 Percobaan Pembayaran | Validasi | Owner | Satuan count vs rupiah |
| BI2-22 | RPT-14 Status Pengeluaran | Normal | Owner/Admin | — |
| BI2-23 | Paritas filter drill-down vs summary | Khusus | Owner | — |
| BI2-24 | State loading/error/empty & envelope error | Kegagalan | Owner + guest | — |
| BI2-25 | Daftar pembayaran, pencarian, riwayat, attempt | Normal | Admin | — |
| BI2-26 | Verify/reject/expire/retry/reopen | Permission/Kegagalan | Admin + Owner | `[OWNER]` expiry |
| BI2-27 | Alur refund lengkap + expired funds | Normal/Pembatalan | Karyawan/Admin/Owner | `[EXT]` bukti |
| BI2-28 | Pengeluaran, kategori, status, koreksi, void | Normal/Permission | Admin + Owner | — |
| BI2-29 | Pelanggan & review pemetaan nomor | Khusus | Admin/Owner | — |
| BI2-30 | Wilayah: list, lookup, import | Normal/Permission | Owner | `[EXT]` master |
| BI2-31 | Audit 5 seksi & immutable | Khusus/Permission | Owner/Karyawan | — |
| BI2-32 | Ekspor PDF & XLSX 14 laporan × 5 periode | Normal | Owner/Admin | Matriks 140 request |
| BI2-33 | Ekspor ditolak untuk role tanpa izin | Permission | Karyawan/Kurir | — |
| BI2-34 | Ekspor gagal & format invalid | Kegagalan/Validasi | Owner | `[EXT]` tmp |
| BI2-35 | Inventarisasi keterbatasan UI | Khusus | Owner | `[OWNER]` |

---

## 4. Skenario detail

### A. Dashboard & KPI

#### BI2-01 — Dashboard Owner: KPI keuangan
- **Fitur / tujuan:** Memastikan halaman `/bi/v2/dashboard` menampilkan KPI keuangan dengan nilai dan label sesuai kontrak V2.
- **Jenis / role:** Normal — `UAT-OWNER` (memiliki `bi.finance.view`).
- **Prasyarat & data demo:** PRE-01 s.d. PRE-08; satu order uji dengan dua attempt terverifikasi; satu refund dibayar; satu pengeluaran `berlaku` yang dibuat khusus skenario ini. Catat `test_clock`.
- **Langkah:**
  1. Login sebagai `UAT-OWNER`, buka `/bi/v2`.
  2. Klik kartu **Dashboard Owner** (atau buka `/bi/v2/dashboard`).
  3. Pilih periode `monthly`; klik **Muat ulang**.
  4. Periksa kartu F-04, F-05, F-11, F-12, F-14, F-22 beserta badge `status`/`readiness`.
  5. Bandingkan angka dengan query DB testing untuk entitas berprefiks skenario ini.
- **Hasil aktual yang diharapkan:** Halaman termuat; kartu menampilkan nilai dari backend (`/api/v2/dashboard/owner`), bukan komputasi frontend; F-04 memakai `amount_applied`; F-11 memakai refund ber-`paid_at`; F-14 berlabel **Selisih Pendapatan dan Pengeluaran**; `extra.breakdown` tersedia untuk F-04/F-05/F-11/F-12/F-14/F-22; tidak ada angka dari order void.
- **Kriteria PASS/FAIL:** PASS jika semua nilai cocok dengan DB dan label/basis sesuai. FAIL jika ada nilai `jumlah_bayar` dipakai sebagai dasar, label “Laba Bersih” muncul, atau entitas void ikut terhitung.
- **Bukti:** Screenshot dashboard, response `/dashboard/owner` (JSON), query DB + angka, `test_clock`, ID order/attempt/refund/expense.

#### BI2-02 — Dashboard Operasional
- **Fitur / tujuan:** Memastikan `/bi/v2/dashboard/operational` menampilkan KPI operasional dan antrean sesuai alur status baru.
- **Jenis / role:** Normal — `UAT-ADMIN`; ulangi dengan `UAT-KARYAWAN`.
- **Prasyarat & data demo:** Order uji pada status `Menunggu`, `Diproses`, `Finishing` (termasuk sub-status `siap_diambil`), dan `Selesai`; satu order dibatalkan.
- **Langkah:**
  1. Login sebagai `UAT-ADMIN`, buka `/bi/v2/dashboard/operational`.
  2. Pilih tiap periode: `daily`, `weekly`, `monthly`, `yearly`.
  3. Periksa kartu O-01–O-13, khususnya O-02, O-12, O-13.
  4. Ulangi dengan `UAT-KARYAWAN`.
- **Hasil aktual yang diharapkan:** Payload dari `/api/v2/dashboard/operational`; O-02 hanya menghitung `selesai`; `siap_diambil` termasuk Finishing (O-13), bukan status mandiri; order batal tidak masuk KPI aktif; role Admin/Karyawan mendapatkan data sesuai scope.
- **Kriteria PASS/FAIL:** PASS jika status flow dan hitungan sesuai Q-04/Q-05/Q-06. FAIL jika status legacy (`proses_laundry`, `dicuci`, dll.) ikut dihitung atau muncul sebagai status utama.
- **Bukti:** Screenshot per periode, response JSON, ID order per status, daftar status yang terlihat.

#### BI2-03 — Dashboard Kurir & batas scope
- **Fitur / tujuan:** Memastikan scope kurir hanya menampilkan KPI logistik yang diizinkan.
- **Jenis / role:** Normal + Permission — `UAT-KURIR`; negatif: buka URL Owner/Operational langsung.
- **Prasyarat & data demo:** `UAT-KURIR` memiliki `bi.dashboard.view`, `bi.logistics.view`, `bi.logistics.update` **saja**.
- **Langkah:**
  1. Login `UAT-KURIR`, buka `/bi/v2`; catat kartu/menu yang tampil.
  2. Buka `/bi/v2/dashboard/courier`.
  3. Coba buka langsung `/bi/v2/dashboard` dan `/bi/v2/dashboard/operational`.
  4. Coba panggil `GET /api/v2/dashboard/owner` dengan token kurir.
- **Hasil aktual yang diharapkan:** Halaman kurir tampil; menu KPI keuangan tidak tampil; akses langsung ke halaman/dashboardOwner ditolak (halaman Forbidden); API `403` dengan envelope JSON.
- **Kriteria PASS/FAIL:** PASS jika frontend dan backend konsisten menolak. FAIL jika KPI finance tampil di UI kurir atau API mengembalikan data.
- **Bukti:** Screenshot Forbidden, response `403`, daftar permission `/auth/me`.

#### BI2-04 — Katalog definisi KPI
- **Fitur / tujuan:** Verifikasi 95 definisi KPI dan metadata lengkap.
- **Jenis / role:** Normal — `UAT-OWNER`.
- **Prasyarat & data demo:** `GET /api/v2/kpi/definitions` tersedia (meski tidak dipakai halaman dashboard).
- **Langkah:**
  1. Panggil `GET /api/v2/kpi/definitions` dengan token Owner.
  2. Hitung jumlah entri dan kelompokkan: O-01..O-13 (13), F-01..F-22 (22), C-01..C-09 (9), S-01..S-09 (9), L-01..L-12 (12), D-01..D-07 (7), R-01..R-03 (3), QD-01..QD-20 (20).
  3. Periksa field `code`, `label`, `group`, `unit`, `formula`, `source`, `grain`, `filters`, `timezone`, `readiness`.
- **Hasil aktual yang diharapkan:** 95 definisi; `basis = amount_applied` untuk KPI keuangan; `readiness` C-05/C-09/F-04/F-05/F-11/F-12/F-14/F-22 = `Siap`; timezone `Asia/Jakarta`.
- **Kriteria PASS/FAIL:** PASS jika jumlah dan metadata sesuai. FAIL jika 94 (versi laporan historis) atau ada field wajib kosong.
- **Bukti:** Response JSON lengkap, hasil hitung per grup, catatan konflik dokumen 94 vs 95.

#### BI2-05 — KPI keuangan kritis & anti double counting
- **Fitur / tujuan:** Memastikan F-04/F-05/F-11/F-12/F-14/F-22 tidak menghitung ganda dan memisahkan komponen secara benar.
- **Jenis / role:** Khusus — `UAT-OWNER`.
- **Prasyarat & data demo:** Order uji `UAT-BI2-05-...`: DP tunai + pelunasan transfer; retry attempt; refund dibayar pada periode berbeda; order batal dengan pembayaran belum direfund; satu pengeluaran void. `[EXT]` bukti refund.
- **Langkah:**
  1. Catat agregat baseline.
  2. Buat order dengan 2 baris layanan, diskon, DP tunai, lalu pelunasan non-tunai.
  3. Lakukan retry attempt dan biarkan attempt lama `kedaluwarsa`.
  4. Ajukan + setujui + bayar refund sebagian.
  5. Batalkan order kedua yang sudah dibayar (belum direfund).
  6. Void satu pengeluaran uji.
  7. Panggil `GET /api/v2/kpi/F-04`, `F-05`, `F-11`, `F-12`, `F-14`, `F-22` untuk periode pembayaran, periode refund, dan periode pembatalan.
- **Hasil aktual yang diharapkan:** F-04 = jumlah `amount_applied` terverifikasi (attempt kedaluwarsa tidak masuk); F-05 = uang diterima aktual; F-11 hanya refund dengan `paid_at` di periode bersangkutan (termasuk `expired_funds`); F-12 = F-04 − refund periode itu, **boleh negatif**; F-14 = F-12 − F-13 dengan label tepat; F-22 = kewajiban refund belum dibayar; pengeluaran void tidak masuk F-13/F-14; `extra.breakdown` memisahkan komponen.
- **Kriteria PASS/FAIL:** PASS jika rekonsiliasi manual per KPI cocok dan tidak ada attempt/refund dihitung dua kali. FAIL jika ada selisih, F-04 direstate oleh refund, atau F-12 dibatasi nol.
- **Bukti:** Response per KPI, tabel rekonsiliasi manual, ID seluruh entitas, bukti refund, `test_clock`.

#### BI2-06 — Periode, perbandingan, penyebut nol
- **Fitur / tujuan:** Memastikan filter periode dan perbandingan bekerja, termasuk rasio tanpa penyebut.
- **Jenis / role:** Validasi — `UAT-OWNER`.
- **Prasyarat & data demo:** Data uji di dua periode berurutan; satu periode tanpa order sama sekali. `[BLOKIR]` jam terkontrol.
- **Langkah:**
  1. Panggil `GET /api/v2/kpi?period=custom&from=...&to=...&compare=1` untuk dua periode.
  2. Ulangi untuk `daily`, `weekly` (Senin awal minggu), `monthly`, `yearly`.
  3. Panggil KPI rasio pada periode kosong.
  4. Kirim `period=custom` tanpa `from`/`to`.
- **Hasil aktual yang diharapkan:** Batas periode inklusif; `previous_value`, `change`, `change_percent` muncul hanya bila `compare` diminta; rasio dengan penyebut nol mengembalikan `null`/`Belum dapat dihitung`, bukan `0`; permintaan custom tanpa tanggal ditolak `422`.
- **Kriteria PASS/FAIL:** PASS jika keempat poin terpenuhi. FAIL jika perbandingan muncul tanpa permintaan, nol dipaksakan, atau validasi lolos.
- **Bukti:** Response JSON per periode, error `422`, `test_clock`.

#### BI2-07 — Scope KPI per role
- **Fitur / tujuan:** Memastikan KPI hanya dapat diakses sesuai permission.
- **Jenis / role:** Permission — Owner, Admin, Karyawan, Kurir, `UAT-TANPAIZIN`, `UAT-TAMU`.
- **Prasyarat & data demo:** Enam akun dengan permission berbeda seperti PRE-04.
- **Langkah:**
  1. Untuk tiap akun, panggil `GET /api/v2/kpi/definitions`, `/kpi`, `/kpi/F-04`, `/dashboard/owner`, `/dashboard/operational`, `/dashboard/courier`.
  2. Catat kode status dan `success` tiap response.
- **Hasil aktual yang diharapkan:** Owner lolos semua; Admin lolos sesuai grant (tanpa `bi.payments.reopen`, `bi.refunds.approve`, `bi.regions.manage`, `bi.expense-categories.manage`); Karyawan hanya view operational/payments/logistics/orders; Kurir hanya dashboard + logistics; `UAT-TANPAIZIN` `403`; `UAT-TAMU` `401`.
- **Kriteria PASS/FAIL:** PASS jika matriks persis sesuai migrasi `000003`. FAIL jika satu endpoint lolos di luar grant.
- **Bukti:** Tabel 6×6 status code, response JSON, daftar permission tiap akun.

### B. Laporan, filter, dan drill-down

#### BI2-08 — Daftar laporan & filter dinamis
- **Fitur / tujuan:** Memastikan 14 definisi laporan tampil dan filter dirender dari definisi backend.
- **Jenis / role:** Normal — `UAT-OWNER`, `UAT-ADMIN`, `UAT-KARYAWAN`.
- **Prasyarat & data demo:** `GET /api/v2/reports` tersedia; tidak ada filter Tambahan di luar definisi.
- **Langkah:**
  1. Buka `/bi/v2/reports`.
  2. Hitung kartu/entri laporan RPT-01..RPT-14.
  3. Pilih satu laporan, periksa filter yang muncul (periode, metode, status, kategori, jenis, `status_pengeluaran`, layanan, satuan, wilayah, `jenis_data`, sumber, pesanan, kohort).
  4. Ulangi dengan Admin dan Karyawan; catat laporan yang hilang.
- **Hasil aktual yang diharapkan:** Owner/Admin melihat 14 laporan; Karyawan melihat laporan operasional saja; filter muncul sesuai `filter_definitions` backend; tidak ada filter `period/from/to` yang diduplikasi di kontrol dinamis.
- **Kriteria PASS/FAIL:** PASS jika daftar dan filter konsisten dengan katalog. FAIL jika laporan finance tampil untuk Karyawan atau filter tidak sesuai definisi.
- **Bukti:** Screenshot daftar laporan per role, response `/reports`.

#### BI2-09 — Filter periode & validasi rentang
- **Fitur / tujuan:** Memastikan filter periode pada komponen `BiPeriodFilter` mengirim parameter yang benar dan menolak rentang invalid.
- **Jenis / role:** Validasi — `UAT-OWNER`.
- **Prasyarat & data demo:** PRE-06; dua tanggal valid dan satu pasangan terbalik.
- **Langkah:**
  1. Pilih `custom`, isi `from` > `to`; klik **Muat ulang**.
  2. Perbaiki menjadi `from` < `to`; muat ulang.
  3. Ganti ke `weekly`, `yearly`; periksa URL/request.
  4. Kosongkan salah satu tanggal custom.
- **Hasil aktual yang diharapkan:** Rentang terbalik/incomplete memunculkan pesan error dan **`period` fallback ke `monthly`** pada permintaan; refresh dinonaktifkan saat error; `from`/`to` dikirim berpasangan; tidak ada duplikasi `period/from/to` dari filter generik.
- **Kriteria PASS/FAIL:** PASS jika UI error dan request sesuai `periodParams`. FAIL jika request mengirim `custom` dengan tanggal invalid atau error tidak tampil.
- **Bukti:** Screenshot error, Network request URL, response.

#### BI2-10 — RPT-01 Laporan Uang Aktual & drill-down
- **Fitur / tujuan:**_memastikan laporan uang aktual rekonsiliasi dengan detail transaksi.
- **Jenis / role:** Normal + Khusus — `UAT-OWNER`.
- **Prasyarat & data demo:** DP + pelunasan + refund dibayar pada periode uji; satu attempt `pending`.
- **Langkah:**
  1. Buka `/bi/v2/reports/RPT-01`; pilih periode uji.
  2. Terapkan filter `metode=transfer_bank`.
  3. Catat ringkasan: penerimaan, refund, penerimaan neto.
  4. Klik baris/drill-down ke `/bi/v2/reports/RPT-01/drilldown` dengan filter sama.
  5. Jumlahkan detail dan bandingkan dengan ringkasan.
- **Hasil aktual yang diharapkan:** Ringkasan = aggregat detail; nominal pending hanya tampilan, bukan pendapatan; filter metode terbawa ke drill-down; tidak ada data void; tidak ada attempt kedaluwarsa yang dihitung.
- **Kriteria PASS/FAIL:** PASS jika angka sama persis. FAIL jika selisih, filter hilang, atau pending ikut pendapatan.
- **Bukti:** Screenshot ringkasan & drill-down, response `/reports/RPT-01` dan `/drilldown`, tabel penjumlahan.

#### BI2-11 — RPT-02 Nilai Pesanan & RPT-03 Piutang
- **Fitur / tujuan:** Memastikan bruto/disko/neto/sisa tagihan dan piutang mengikuti `amount_applied`.
- **Jenis / role:** Normal — `UAT-OWNER`; lanjutan `UAT-ADMIN`.
- **Prasyarat & data demo:** Order 2 baris layanan dengan diskon persen dan order dengan diskon nominal; satu order belum dibayar.
- **Langkah:**
  1. Buka RPT-02 periode uji; periksa bruto, diskon, neto, sisa tagihan.
  2. Terapkan filter `status`.
  3. Buka RPT-03; drill-down ke attempt.
  4. Bandingkan sisa tagihan dengan `total − amount_applied`.
- **Hasil aktual yang diharapkan:** Bruto dari `detail_pesanan` per baris; diskon dialokasikan proporsional; sisa tagihan = tagihan − pembayaran terverifikasi; piutang drill-down menampilkan attempt terkait.
- **Kriteria PASS/FAIL:** PASS jika rekonsiliasi cocok. FAIL jika memakai `jumlah_bayar` dari attempt pending/expired sebagai pelunasan.
- **Bukti:** Screenshot RPT-02/RPT-03, response JSON, hitungan manual.

#### BI2-12 — RPT-04 Pengeluaran & perlakuan Q-12.5
- **Fitur / tujuan:** Memastikan laporan pengeluaran memisahkan status transaksi sumber dari status biaya.
- **Jenis / role:** Khusus — `UAT-OWNER`, `UAT-ADMIN`.
- **Prasyarat & data demo:** Tiga expense: (a) sumber batal sebelum biaya dikeluarkan → expense dibatalkan; (b) sumber batal setelah biaya dikeluarkan & tidak dapat dikembalikan → `berlaku` + `tidak_dapat_dikembalikan = ya` + referensi sumber batal; (c) expense void. `[EXT]` nota/bukti transfer untuk (b).
- **Langkah:**
  1. Buka RPT-04 dengan filter `status_pengeluaran`, `jenis`, `kategori`.
  2. Periksa ketiga expense di ringkasan dan detail.
  3. Buka RPT-14 untuk melihat statusnya.
  4. Cek F-13/F-14 pada periode sama.
- **Hasil aktual yang diharapkan:** Hanya expense (b) dan expense aktif lain masuk nominal; (a) dan (c) tidak menambah F-13/F-14 tetapi tetap tercatat di audit; status sumber batal tidak otomatis mengubah status expense; koreksi satu arah hanya via Owner `POST /expenses/{id}/correct` dengan alasan/bukti/actor/waktu.
- **Kriteria PASS/FAIL:** PASS jika ketiga kasus sesuai Q-12.5. FAIL jika expense (b) ikut dibatalkan, (a)/(c) masuk KPI, atau status bisa diubah tanpa bukti.
- **Bukti:** Screenshot RPT-04/RPT-14, response JSON, bukti nota, audit status history, ID expense.

#### BI2-13 — RPT-05 Diskon & alokasi presisi
- **Fitur / tujuan:** Memastikan alokasi diskon ke baris layanan presisi dan jumlahnya sama dengan diskon order.
- **Jenis / role:** Khusus — `UAT-OWNER`. **`[OWNER]`** konflik PRD 2.0 (satu layanan = satu nota) vs Q-03/P-01 (multi-baris).
- **Prasyarat & data demo:** Order dengan 3 baris, subtotal dengan sen, diskon persen menghasilkan pecahan; order lain dengan diskon nominal; satu order diskon melebihi subtotal.
- **Langkah:**
  1. Buat order multi-baris dengan diskon persen via alur Core (lihat `CORE-02`).
  2. Buka RPT-05; filter `jenis`.
  3. Jumlahkan `nilai_alokasi` per baris dan bandingkan dengan diskon order.
  4. Cek `nilai_sebelum` tidak ditimpa oleh F-01.
  5. Coba diskon > subtotal.
- **Hasil aktual yang diharapkan:** Alokasi deterministik largest-remainder, jumlah persis sama dengan diskon order (termasuk sen); `nilai_sebelum` = nilai sebelum diskon; diskon > subtotal ditolak/dibatasi sesuai Q-15.
- **Kriteria PASS/FAIL:** PASS jika selisih alokasi = 0 dan validasi benar. FAIL jika ada pembulatan ganda atau `nilai_sebelum` berubah.
- **Bukti:** Response RPT-05, rincian per baris, hitungan manual, response validasi. **Tandai untuk keputusan Owner** jika hasil mengikuti Q-03 tetapi PRD 2.0 masih belum direvisi.

#### BI2-14 — RPT-06 Refund & `expired_funds`
- **Fitur / tujuan:** Memastikan refund dikenali pada `paid_at`, kelas `expired_funds` dicatat terpisah, dan tidak melanggar plafon normal.
- **Jenis / role:** Khusus — `UAT-OWNER`; **`[EXT]`** bukti refund.
- **Prasyarat & data demo:** Satu refund normal dibayar; satu refund `expired_funds` dari attempt kedaluwarsa dengan dana benar-benar diterima; satu refund diajukan tapi belum dibayar; satu refund di-void.
- **Langkah:**
  1. Buka RPT-06; filter `metode`, `status`, periode.
  2. Periksa baris `expired_funds` dan penanda jenisnya.
  3. Bandingkan total dengan F-11/R-02 pada periode `paid_at`.
  4. Coba bayar refund `expired_funds` tanpa `evidence_*` / `verified_amount`.
  5. Cek refund belum dibayar tidak masuk F-11, tetapi masuk F-22.
- **Hasil aktual yang diharapkan:** Refund diakui pada `paid_at`; F-04 periode asal tidak direstate; `expired_funds` dikecualikan dari plafon `amount_applied` tetapi tetap butuh approval Owner dan bukti; tanpa bukti/verified_amount ditolak `422`; refund void tidak masuk KPI, tetap di audit.
- **Kriteria PASS/FAIL:** PASS jika semua poin sesuai Q-31/Q-33. FAIL jika refund diakui saat request dibuat, atau `expired_funds` diperlakukan sebagai refund normal.
- **Bukti:** Screenshot RPT-06, response `422`, bukti transfer, ID refund, `paid_at`.

#### BI2-15 — RPT-07 Laporan Layanan
- **Fitur / tujuan:** Memastikan laporan berada pada grain baris layanan dan satuan tidak dicampur.
- **Jenis / role:** Normal — `UAT-OWNER`.
- **Prasyarat & data demo:** Layanan dengan satuan `kg` dan `pcs` dalam periode sama; order multi-baris.
- **Langkah:**
  1. Buka RPT-07; filter `layanan`, `satuan`.
  2. Hitung S-01 dari jumlah baris `detail_pesanan`.
  3. Terapkan filter satuan; pastikan quantity tidak dijumlahkan lintas satuan.
- **Hasil aktual yang diharapkan:** Jumlah pesanan (order) terpisah dari jumlah layanan (baris); quantity per satuan; filter `satuan` benar-benar memisahkan.
- **Kriteria PASS/FAIL:** PASS jika kedua metrik terpisah dan filter bekerja. FAIL jika S-01 menghitung order atau kg dicampur pcs.
- **Bukti:** Response RPT-07, screenshot, ID order/baris.

#### BI2-16 — RPT-08 Pelanggan & kohort C-05
- **Fitur / tujuan:** Memastikan retensi kohort memakai `customer_id`, window M+1, dan status `Belum final`.
- **Jenis / role:** Khusus — `UAT-OWNER`; **`[BLOKIR]`** jam terkontrol & data dua bulan.
- **Prasyarat & data demo:** Kohort `UAT-BI2-16-...` dengan first valid order di M, satu returning order di M+1, satu kohort tanpa M+1 (window belum lengkap). **Jangan** pakai `UAT-ORDER-04` lama.
- **Langkah:**
  1. Set `test_clock` ke M; buat order pertama per kohort.
  2. Majukan jam ke M+1; buat returning order hanya untuk kohort pertama.
  3. Buka RPT-08 filter `kohort`; cek C-05/C-09.
  4. Ekspor/data period M+1 untuk kohort kedua.
- **Hasil aktual yang diharapkan:** C-09 = ukuran kohort; C-05 menghitung returning berdasarkan `customer_id` dan first valid order; kohort dengan window belum lengkap berstatus `Belum final`, tetap bisa dibaca/ekspor, tidak dibandingkan sebagai final.
- **Kriteria PASS/FAIL:** PASS jika status dan perhitungan sesuai Q-32/Q-30. FAIL jika memakai nomor telepon sebagai kunci, window M+1 tertukar, atau kohort belum final dianggap 0%.
- **Bukti:** Screenshot RPT-08, response JSON, `test_clock` M dan M+1, ID customer/order.

#### BI2-17 — RPT-09 Logistik & wilayah
- **Fitur / tujuan:** Memastikan laporan logistik menampilkan tugas, biaya aktual, dan wilayah terstruktur.
- **Jenis / role:** Normal — `UAT-OWNER`; lanjutan `UAT-ADMIN`.
- **Prasyarat & data demo:** Dua task (`pickup`, `delivery`) dengan biaya aktual berbeda; wilayah `UAT-PROV-A → UAT-KOTA-A1 → UAT-KEC-A11` (desa opsional).
- **Langkah:**
  1. Selesaikan kedua task melalui alur Core (lihat `CORE-07`).
  2. Buka RPT-09; filter `jenis`, `wilayah`, periode.
  3. Cocokkan biaya aktual dengan expense otomatis yang dibuat saat task selesai.
  4. Periksa L-11 tampil sebagai audit aktivitas, bukan ranking.
- **Hasil aktual yang diharapkan:** Task dan biaya aktual cocok; wilayah provinsi→kota→kecamatan wajib tampil; desa tidak menjadi syarat KPI; tidak ada biaya ganda.
- **Kriteria PASS/FAIL:** PASS jika cocok. FAIL jika duplikat expense atau wilayah kosong pada task yang seharusnya punya.
- **Bukti:** Screenshot RPT-09, response JSON, ID task/expense, bukti biaya.

#### BI2-18 — RPT-10 Operasional & O-02
- **Fitur / tujuan:** Memastikan `pesanan_selesai` pada laporan mengikuti O-02.
- **Jenis / role:** Normal — `UAT-ADMIN`, `UAT-KARYAWAN`.
- **Prasyarat & data demo:** Order selesai dengan bukti serah terima & nama penerima; order dibatalkan; order status legacy read-only (jika ada di DB testing).
- **Langkah:**
  1. Buka RPT-10; filter `status`, periode.
  2. Bandingkan `pesanan_selesai` dengan O-02 di dashboard operasional.
  3. Cek order batal dan legacy tidak masuk hitungan aktif.
- **Hasil aktual yang diharapkan:** Angka RPT-10 = O-02; status baru saja; completion memerlukan bukti + nama penerima dan aktor berasal dari user terautentikasi.
- **Kriteria PASS/FAIL:** PASS jika identik. FAIL jika selisih atau completion tanpa bukti diterima.
- **Bukti:** Screenshot RPT-10 & dashboard, response JSON, bukti serah terima.

#### BI2-19 — RPT-11 label Selisih Pendapatan dan Pengeluaran
- **Fitur / tujuan:** Memastikan label seragam di UI, JSON, PDF, dan XLSX.
- **Jenis / role:** Normal + Validasi — `UAT-OWNER`.
- **Prasyarat & data demo:** Satu periode dengan pendapatan dan pengeluaran.
- **Langkah:**
  1. Buka RPT-11; periksa judul ringkasan dan detail.
  2. Ekspor PDF dan XLSX; periksa judul di kedua berkas.
  3. Cari string “Laba Bersih” di UI, response, PDF, XLSX, dan dokumentasi V2 yang dipakai penguji.
- **Hasil aktual yang diharapkan:** Label persis **Selisih Pendapatan dan Pengeluaran** di semua media; “Laba Bersih” tidak muncul; angka = F-12 − F-13.
- **Kriteria PASS/FAIL:** PASS jika label dan angka sesuai. FAIL jika ada “Laba Bersih” atau angka berbeda.
- **Bukti:** Screenshot, response JSON, berkas PDF/XLSX, hasil grep.

#### BI2-20 — RPT-12 Audit Data Void
- **Fitur / tujuan:** Memastikan register void mencakup kelima jenis entitas dan memakai layanan yang sama dengan QD-13.
- **Jenis / role:** Khusus — `UAT-OWNER`.
- **Prasyarat & data demo:** Satu void per jenis: `pesanan`, `pembayaran`, `pengeluaran`, `refund`, `antar_jemput` (lihat `CORE-13`, `BI2-27`, `BI2-28`).
- **Langkah:**
  1. Void satu entitas dari tiap jenis melalui endpoint yang sesuai dengan alasan.
  2. Buka RPT-12; filter `jenis_data`, periode.
  3. Panggil `GET /api/v2/audit/void`.
  4. Bandingkan jumlah baris dan field aktor/waktu/alasan.
- **Hasil aktual yang diharapkan:** Kelima jenis muncul; aktor, alasan, waktu, before/after tercatat; entitas void tidak masuk KPI aktif maupun laporan keuangan; RPT-12 dan QD-13/show audit/void konsisten.
- **Kriteria PASS/FAIL:** PASS jika kelima jenis dan field lengkap. FAIL jika `antar_jemput` tidak tercatat atau data void masih masuk KPI.
- **Bukti:** Screenshot RPT-12, response audit/void & QD-13, ID entitas, alasan void.

#### BI2-21 — RPT-13 Percobaan Pembayaran (satuan)
- **Fitur / tujuan:** Memastikan count vs rupiah tidak dicampur dan field tampilan hanya display.
- **Jenis / role:** Validasi — `UAT-OWNER`.
- **Prasyarat & data demo:** Attempt `pending`, `kedaluwarsa`, `berhasil`, dan `ditolak` pada periode uji.
- **Langkah:**
  1. Buka RPT-13; filter `status`, `metode`, `pesanan`, periode.
  2. Periksa `pending`/`kedaluwarsa` bertipe count; `nominal_pending`, `nominal_kedaluwarsa`, `nominal_tampilan_pending` bertipe rupiah display-only.
  3. Coba gabungkan KPI count dan rupiah dalam satu permintaan yang tidak kompatibel (jika tersedia via API).
- **Hasil aktual yang diharapkan:** Satuan tidak tercampur; `mergeKpi()` menolak family unit yang tidak kompatibel; nominal pending tidak menambah pendapatan/piutang.
- **Kriteria PASS/FAIL:** PASS jika satuan konsisten. FAIL jika pending dikurangi piutang atau count dijumlahkan dengan rupiah.
- **Bukti:** Response RPT-13, screenshot, error/penolakan bila ada.

#### BI2-22 — RPT-14 Status Pengeluaran
- **Fitur / tujuan:** Memastikan status pengeluaran independen dari status transaksi sumber.
- **Jenis / role:** Normal — `UAT-OWNER`, `UAT-ADMIN`.
- **Prasyarat & data demo:** Expense dengan flag `biaya_benar_dikeluarkan`, `tidak_dapat_dikembalikan`, dan status `berlaku`/`dibatalkan`/`void`.
- **Langkah:**
  1. Buka RPT-14; filter `status_pengeluaran`, `sumber`, periode.
  2. Ubah status pengeluaran uji melalui alur Core/BI2-28.
  3. Batalkan transaksi sumber; periksa status expense tidak ikut berubah otomatis.
  4. Coba menghapus flag `biaya_benar_dikeluarkan` langsung tanpa koreksi Owner.
- **Hasil aktual yang diharapkan:** Status sumber dan status biaya terpisah; flag hanya bisa dibersihkan via `POST /expenses/{id}/correct` Owner dengan alasan & bukti; riwayat perubahan tersedia.
- **Kriteria PASS/FAIL:** PASS jika independensi dan one-way flag terpenuhi. FAIL jika status ikut berubah otomatis atau flag bisa dihapus bebas.
- **Bukti:** Screenshot RPT-14, response status, history, bukti koreksi.

#### BI2-23 — Paritas filter drill-down, summary, dashboard, dan ekspor
- **Fitur / tujuan:** Memastikan filter yang sama menghasilkan angka yang sama di empat permukaan.
- **Jenis / role:** Khusus — `UAT-OWNER`.
- **Prasyarat & data demo:** Satu kombinasi filter unik (periode + metode + wilayah + status) dengan data uji.
- **Langkah:**
  1. Catat ringkasan RPT-04/RPT-01 pada filter kombinasi.
  2. Buka drill-down dengan filter identik; jumlahkan detail.
  3. Buka dashboard terkait; bandingkan KPI yang relevan.
  4. Ekspor PDF & XLSX dengan filter identik; bandingkan angka.
  5. Ulangi dengan satu filter void diaktifkan (jika tersedia).
- **Hasil aktual yang diharapkan:** Keempat permukaan identik; filter tidak ada yang hilang saat drill-down; perlakuan void konsisten.
- **Kriteria PASS/FAIL:** PASS jika selisih = 0 di semua pasangan. FAIL jika ada perbedaan (Major).
- **Bukti:** Empat screenshot/berkas, tabel perbandingan, URL lengkap tiap permintaan.

#### BI2-24 — State UI, error envelope, dan kegagalan jaringan
- **Fitur / tujuan:** Memastikan loading/error/empty tampil dan error API berbentuk JSON.
- **Jenis / role:** Kegagalan — `UAT-OWNER`, `UAT-TAMU`, `UAT-TANPAIZIN`.
- **Prasyarat & data demo:** Backend bisa dimatikan/diblokir sementara di lingkungan testing; akun guest & tanpa izin.
- **Langkah:**
  1. Buka halaman laporan saat backend lambat → periksa spinner.
  2. Matikan backend / blokir request → periksa panel error dan tombol **Coba lagi**.
  3. Hapus semua data uji pada filter tertentu → periksa empty state (jangan hard delete data lain).
  4. Panggil endpoint dengan token invalid → `401`; tanpa izin → `403`; ID tidak ada → `404`; field invalid → `422`.
  5. Pastikan tidak ada response HTML.
- **Hasil aktual yang diharapkan:** `BiStatePanel` tampil sesuai keadaan; tombol retry berfungsi; envelope JSON sesuai konvensi; `401` mengarahkan ke `/signin?...&expired=1`.
- **Kriteria PASS/FAIL:** PASS jika kelima poin sesuai. FAIL jika halaman kosong tanpa pesan, HTML error, atau redirect tidak terjadi.
- **Bukti:** Screenshot tiap state, response error, Network tab.

### C. Pembayaran, refund, dan pengeluaran (permukaan BI V2)

#### BI2-25 — Daftar pembayaran, pencarian, riwayat, attempt
- **Fitur / tujuan:** Memastikan halaman pembayaran dapat mencari, memfilter, dan menampilkan riwayat attempt.
- **Jenis / role:** Normal — `UAT-ADMIN`.
- **Prasyarat & data demo:** Order dengan beberapa attempt; satu attempt berhasil, satu pending, satu kedaluwarsa.
- **Langkah:**
  1. Buka `/bi/v2/payments`; periksa daftar dan pagination.
  2. Cari dengan ID pesanan numerik; cari dengan teks non-numerik.
  3. Terapkan `status_pembayaran`.
  4. Buka `/bi/v2/payments/attempts/{order}`.
  5. Buka `/bi/v2/payments/{payment}/history`.
- **Hasil aktual yang diharapkan:** Pencarian numerik mengirim `id_pesanan`; **teks non-numerik diabaikan** (keterbatasan UI yang sudah diketahui — catat, jangan anggap bug tanpa keputusan Owner); custom range diterjemahkan ke `tanggal_mulai`/`tanggal_selesai`; attempt & event tampil lengkap.
- **Kriteria PASS/FAIL:** PASS jika hasil filter sesuai dan history lengkap. FAIL jika attempt hilang atau filter mengirim `period/from/to` (seharusnya dibuang).
- **Bukti:** Screenshot, URL request, response JSON, ID order/payment.

#### BI2-26 — Verify, reject, expire, retry, reopen
- **Fitur / tujuan:** Memastikan aksi pembayaran terikat permission dan aturan kedaluwarsa 1 jam.
- **Jenis / role:** Permission + Kegagalan — `UAT-ADMIN`, `UAT-OWNER`, `UAT-KARYAWAN`; **`[OWNER]`** konfirmasi pemicu expiry (lihat konflik dokumentasi di bawah).
- **Prasyarat & data demo:** Attempt transfer `pending`; attempt yang sudah lewat 1 jam; order uji yang sama untuk retry. `[BLOKIR]` jam terkontrol. Konfirmasi apakah `php artisan schedule:run` dijalankan di lingkungan testing.
- **Langkah:**
  1. Sebagai Admin, verifikasi attempt `pending` → berhasil.
  2. Buat attempt baru, tolak (`reject`) → status ditolak.
  3. Coba verifikasi attempt yang sudah kedaluwarsa → harus ditolak.
  4. Panggil `POST /api/v2/payments/expire-due` (pemicu manual). Catat apakah attempt juga berubah status tanpa panggilan manual (untuk memeriksa apakah scheduler benar-benar berjalan).
  5. Sebagai Admin, coba `reopen` → `403`; sebagai Owner, `reopen` dengan alasan → berhasil + audit.
  6. Sebagai Karyawan, coba verifikasi langsung → `403`.
  7. Lakukan `retry` pada order yang sama; cek jendela 1 jam baru dihitung dari attempt baru.
- **Hasil aktual yang diharapkan:** Expired tidak bisa diverifikasi biasa; retry membuat attempt baru pada order yang sama dengan riwayat lama tetap ada; tidak ada double count; reopen hanya Owner dan tercatat; tombol UI mengikuti permission (`bi.payments.verify`, `bi.payments.create`, `bi.payments.reopen`). Status scheduler dicatat apa adanya: `backend/bootstrap/app.php:26-30` mendaftarkan `bi:payments:expire-due` setiap 5 menit, tetapi dokumen `docs/api-docs/v2/README.md:59` dan `BI_V2_PRODUCTION_READINESS...:125-126` menyatakan tidak ada scheduler/queue. **Jangan** mengasumsikan scheduler aktif hanya karena kode terdaftar — keberadaan OS cron/`schedule:run` harus dikonfirmasi Owner.
- **Kriteria PASS/FAIL:** PASS jika seluruh batasan terpenuhi. FAIL jika verifikasi expired lolos, retry mengganti riwayat, atau Karyawan bisa verifikasi.
- **Bukti:** Screenshot tombol per role, response `403`/`422`, audit reopen, daftar attempt dengan timestamp, `test_clock`.

#### BI2-27 — Alur refund lengkap & dana kedaluwarsa
- **Fitur / tujuan:** Memastikan request→approve→reject→pay→void dan refund `expired_funds` sesuai keputusan Owner.
- **Jenis / role:** Normal + Pembatalan — `UAT-KARYAWAN` (request), `UAT-ADMIN` (approve/reject/pay/void), `UAT-OWNER` (kasus kadaluwarsa). **`[EXT]`** bukti & `verified_amount`.
- **Prasyarat & data demo:** Order lunas tunai, bukti transfer, satu attempt expired dengan dana diterima; nomor referensi bukti unik `UAT-BI2-27-...`.
- **Langkah:**
  1. Karyawan mengajukan refund 100% dari **pembayaran yang benar-benar diterima** (bukan nilai order), lengkap dengan alasan.
  2. Admin menolak satu refund, menyetujui refund lain, membayar refund yang disetujui.
  3. Admin mencoba membayar refund `expired_funds` tanpa `evidence_type`/`evidence_reference`/`evidence_detail`/`verified_amount` → `422`.
  4. Owner melengkapi bukti & verified amount, membayar refund `expired_funds`.
  5. Admin me-void refund yang belum dibayar; cek audit.
- **Hasil aktual yang diharapkan:** Refund terpisah dari pembayaran dan dari pengeluaran; 100% = 100% uang diterima; pembayaran dicatat pada `paid_at`; F-11/R-02 bertambah sesuai periode `paid_at`; F-12 berkurang; F-04 periode asal tidak direstate; refund void tidak masuk KPI; `expired_funds` dikecualikan dari plafon namun tetap butuh approval + bukti.
- **Kriteria PASS/FAIL:** PASS jika kelima langkah sesuai Q-07/Q-16/Q-31/Q-33. FAIL jika nominal 100% dihitung dari nilai order, refund masuk pengeluaran, atau bukti bisa dilewati.
- **Bukti:** Screenshot tiap status, response API, bukti transfer, ID refund, audit/event, `paid_at`.

#### BI2-28 — Pengeluaran: buat, kategori, status, koreksi, void
- **Fitur / tujuan:** Memastikan CRUD pengeluaran, kategori master, dan pembatasan peran.
- **Jenis / role:** Normal + Permission — `UAT-ADMIN`, `UAT-OWNER`, `UAT-KARYAWAN`, `UAT-KURIR`.
- **Prasyarat & data demo:** Kategori `UAT-BIANGSI-...`; dua pengeluaran manual dengan sumber berbeda; satu duplikat sumber; satu expense auto dari task.
- **Langkah:**
  1. Admin membuat kategori; Karyawan/Kurir mencoba membuat kategori → `403`.
  2. Admin membuat pengeluaran manual dengan nominal aktual & kategori.
  3. Ajukan pengeluaran dengan sumber yang sama persis seperti yang sudah ada → ditolak duplikat.
  4. Karyawan melaporkan biaya (tanpa menetapkan status akhir); Owner/Admin `finance.manage` menetapkan `berlaku` dengan bukti.
  5. Ubah status pengeluaran; lihat history.
  6. Owner melakukan koreksi `biaya_benar_dikeluarkan` dengan alasan & bukti; Admin mencoba koreksi → `403`.
  7. Admin me-void expense; cek RPT-12.
- **Hasil aktual yang diharapkan:** Hanya nominal aktual; duplikat ditolak; status akhir hanya oleh `finance.manage` dengan bukti; koreksi satu arah Owner-only; void tercatat dan tidak masuk F-13; automatic expense tidak dibuat dua kali saat task selesai.
- **Kriteria PASS/FAIL:** PASS jika seluruh pembatasan terpenuhi. FAIL jika duplikat lolos, Karyawan menetapkan status akhir, atau Admin bisa koreksi.
- **Bukti:** Screenshot form/table, response `403`/`422`, history, bukti nota, ID expense.

### D. Pelanggan & wilayah

#### BI2-29 — Pelanggan & review pemetaan nomor telepon
- **Fitur / tujuan:** Memastikan master customer, pencocokan otomatis berdasarkan nomor, dan review data ambigu.
- **Jenis / role:** Khusus — `UAT-ADMIN`, `UAT-OWNER`.
- **Prasyarat & data demo:** Dua customer dengan nomor telepon yang sama (sengaja ambigu, `no_hp` memang tidak unik); satu customer valid dengan `customer_id`. `[BLOKIR]` persetujuan Owner atas data ambigu.
- **Langkah:**
  1. Buat customer uji dengan `customer_id` unik via `POST /api/v2/customers`.
  2. Buat order dengan nomor telepon yang sama dengan dua customer → cek apakah mapping review muncul.
  3. Buka `/bi/v2/customers`, tab **Review Pemetaan**.
  4. Admin/Owner tinjau dan koreksi mapping; cek apakah data ambigu otomatis digabung.
- **Hasil aktual yang diharapkan:** Pencocokan otomatis terjadi untuk data tidak ambigu; data ambigu **tidak** auto-merge dan masuk review; reviewer/actor/waktu tercatat; koreksi bisa dilakukan oleh role dengan `bi.customers.review`.
- **Kriteria PASS/FAIL:** PASS jika tidak ada penggabungan otomatis pada data ambigu. FAIL jika dua customer digabung atau review tidak tercatat.
- **Bukti:** Screenshot tab review, response JSON, ID customer, nomor telepon uji, audit review.

#### BI2-30 — Wilayah: daftar, lookup, import
- **Fitur / tujuan:** Memastikan hierarki wilayah dan import master berjalan dengan permission benar.
- **Jenis / role:** Normal + Permission — `UAT-OWNER`, `UAT-ADMIN`; **`[EXT]`** berkas master wilayah resmi.
- **Prasyarat & data demo:** `UAT-PROV-A → UAT-KOTA-A1 → UAT-KEC-A11 → UAT-DESA-A111`; berkas import JSON yang disetujui Owner; jangan memakai data produksi.
- **Langkah:**
  1. Buka `/bi/v2/regions`; periksa daftar dan filter `level`, `parent_code`, `search`.
  2. Gunakan lookup bertingkat `provinsi_code` → `kota_kabupaten_code` → `kecamatan_code`.
  3. Coba import sebagai Admin → `403`; sebagai Owner dengan berkas uji → berhasil.
  4. Import ulang berkas yang sama → cek duplikat ditolak/tidak menambah baris.
  5. Coba lookup dengan `desa_code` langsung via API (UI tidak mengirim parameter ini).
- **Hasil aktual yang diharapkan:** Hierarki provinsi→kota→kecamatan tampil; desa opsional; import hanya `bi.regions.manage`; re-import tidak menimbulkan duplikat; lookup API menerima `desa_code` meski UI tidak menyediakannya.
- **Kriteria PASS/FAIL:** PASS jika hierarki, permission, dan idempotensi import sesuai. FAIL jika duplikat wilayah dibuat atau Admin bisa import.
- **Bukti:** Screenshot lookup, response import, berkas uji, jumlah baris sebelum/sesudah.

### E. Audit & ekspor

#### BI2-31 — Audit lima seksi & immutable
- **Fitur / tujuan:** Memastikan audit trail memiliki aktor, alasan, waktu, before/after dan tidak bisa diubah/dihapus via API.
- **Jenis / role:** Khusus + Permission — `UAT-OWNER`; negatif `UAT-KARYAWAN`, `UAT-TANPAIZIN`.
- **Prasyarat & data demo:** Aksi sensitif dari skenario BI2-05, BI2-14, BI2-26, BI2-27, BI2-28, BI2-29 sudah dilakukan.
- **Langkah:**
  1. Buka `/bi/v2/audit`; klik kelima seksi: umum, payment-attempts, expense-status, refunds, void.
  2. Terapkan filter periode; periksa `actor`, `actor_name`, `reason`, `before`, `after`, `occurred_at`.
  3. Panggil `GET /api/v2/audit/void` dan bandingkan dengan RPT-12.
  4. Coba `PATCH`/`DELETE` pada endpoint audit (jika ada) → `404`/`405`; Karyawan & tanpa izin → `403`.
  5. Coba filter lanjutan (`entity_type`, `action`, `actor_id`, `status_refund`) langsung via API (UI tidak menyediakannya).
- **Hasil aktual yang diharapkan:** Kelima seksi menampilkan data uji dengan aktor & alasan lengkap; audit tidak bisa dimodifikasi; HTTP error JSON; filter backend lanjutan bekerja.
- **Kriteria PASS/FAIL:** PASS jika audit lengkap dan immutable. FAIL jika alasan/aktor kosong pada aksi wajib atau audit bisa dihapus.
- **Bukti:** Screenshot per seksi, response JSON, hasil `PATCH`/`DELETE`, ID trail.

#### BI2-32 — Ekspor PDF & XLSX seluruh laporan
- **Fitur / tujuan:** Memastikan 14 laporan × 5 periode × 2 format dapat diekspor dan angkanya sama dengan layar.
- **Jenis / role:** Normal — `UAT-OWNER`, `UAT-ADMIN`.
- **Prasyarat & data demo:** PRE-10; daftar RPT-01..RPT-14; lima periode `daily`, `weekly`, `monthly`, `yearly`, `custom`. **`[EXT]`** direktori tmp yang bisa ditulis.
- **Langkah:**
  1. Buka `/bi/v2/exports`.
  2. Untuk tiap laporan RPT-01..RPT-14 dan tiap periode, unduh PDF **dan** XLSX (140 permintaan). Gunakan tabel matriks di `MANUAL_TEST_EXECUTION_TRACKER.md` untuk centang.
  3. Periksa header `Content-Disposition: attachment`, `X-Report-ID`, `X-Export-Format`.
  4. Periksa nama berkas `{report}-{period}-{timestamp}.pdf|xlsx`.
  5. Buka XLSX: harus berkas Excel asli dengan dua sheet `Ringkasan` dan `Detail`.
  6. Bandingkan angka PDF/XLSX dengan ringkasan UI.
- **Hasil aktual yang diharapkan:** Semua 140 permintaan sukses, `failed_count = 0`; angka identik; tidak ada data di luar scope role; dua sheet hadir; tidak ada format CSV.
- **Kriteria PASS/FAIL:** PASS jika 140/140 dan rekonsiliasi cocok. FAIL jika ada yang gagal, sheet hilang, atau angka berbeda.
- **Bukti:** Log 140 permintaan (status, header, nama berkas), berkas contoh per laporan, tabel perbandingan angka.

#### BI2-33 — Ekspor ditolak untuk role tanpa izin
- **Fitur / tujuan:** Memastikan `bi.export` benar-benar diperlukan.
- **Jenis / role:** Permission — `UAT-KARYAWAN`, `UAT-KURIR`, `UAT-TANPAIZIN`, `UAT-TAMU`.
- **Prasyarat & data demo:** Token valid untuk tiga akun pertama; tidak ada token untuk guest.
- **Langkah:**
  1. Buka `/bi/v2/exports` dengan masing-masing akun → halaman Forbidden / kartu tidak tampil.
  2. Panggil `GET /api/v2/reports/RPT-01/export?format=pdf&period=monthly` langsung.
- **Hasil aktual yang diharapkan:** UI menolak; API `403` (atau `401` untuk guest) dengan envelope JSON; tidak ada berkas terunduh.
- **Kriteria PASS/FAIL:** PASS jika semua ditolak. FAIL jika unduhan berhasil untuk salah satu akun.
- **Bukti:** Screenshot Forbidden, response `403`/`401`, daftar permission.

#### BI2-34 — Ekspor gagal & format invalid
- **Fitur / tujuan:** Memastikan kegagalan pembuatan berkas dan format salah ditangani.
- **Jenis / role:** Kegagalan + Validasi — `UAT-OWNER`; **`[EXT]`** akses ke direktori tmp untuk simulasi gagal tulis.
- **Prasyarat & data demo:** Izin tulis tmp bisa diubah hanya di lingkungan testing; satu laporan dengan data kosong.
- **Langkah:**
  1. Kirim `format=csv` → `422`.
  2. Kirim tanpa `format` → `422`.
  3. Kirim `period=custom` tanpa `from`/`to` → `422`.
  4. Simulasikan tmp tidak dapat ditulis (jika diizinkan Owner) →-error JSON, bukan HTML/500 mentah.
  5. Ekspor laporan dengan hasil kosong → berkas tetap dihasilkan dengan tabel kosong.
- **Hasil aktual yang diharapkan:** Validasi `422` dengan `errors`; kegagalan internal dibersihkan (`@unlink` di `finally`) dan dikembalikan sebagai JSON; tidak ada berkas sisa di tmp; empty report tetap diekspor.
- **Kriteria PASS/FAIL:** PASS jika keenam poin sesuai. FAIL jika HTML error, berkas sisa, atau crash.
- **Bukti:** Response error, daftar isi tmp sebelum/sesudah, berkas empty report.

#### BI2-35 — Inventarisasi keterbatasan UI yang diketahui
- **Fitur / tujuan:** Mendokumentasikan perilaku UI yang berbeda dari ekspektasi umum agar Owner dapat memutuskan, **tanpa mengubah implementasi** pada tahap ini.
- **Jenis / role:** Khusus — `UAT-OWNER`; **`[OWNER]`**.
- **Prasyarat & data demo:** Semua halaman BI V2 dapat diakses; data uji tersedia.
- **Langkah:**
  1. Di `/bi/v2/exports`, pilih format selector `XLSX`, lalu klik tombol **Unduh PDF** dan **Unduh XLSX**; catat bahwa selector tidak memengaruhi tombol.
  2. Di `/bi/v2/customers` dan `/bi/v2/regions`, cek apakah ada kontrol pagination meskipun `page` dikirim.
  3. Di halaman pembayaran, cari teks non-numerik; catat bahwa filter tidak diterapkan.
  4. Periksa tampilan timestamp: UI menampilkan `UTC`, sementara subtitle dashboard menyebut `Asia/Jakarta`.
  5. Periksa daftar audit: UI hanya menyediakan seksi + periode, sementara API mendukung filter lanjutan.
- **Hasil aktual yang diharapkan:** Perilaku dicatat apa adanya; **tidak ada kriteria PASS otomatis** — setiap temuan menjadi pertanyaan Owner (lihat Bagian 6).
- **Kriteria PASS/FAIL:** PASS hanya jika Owner memberikan keputusan tertulis untuk setiap temuan; sebaliknya tandai `[OWNER]` / DEFERRED.
- **Bukti:** Screenshot, catatan perilaku, daftar keputusan Owner.

---

## 5. Fitur yang memerlukan konfigurasi eksternal / persiapan tambahan

| Fitur | Tag | Yang dibutuhkan | Dampak jika belum ada |
|---|---|---|---|
| Semua endpoint V2 | `[EXT]` | Backend testing aktif, `VITE_API_BASE_URL`, Sanctum, permission hasil migrasi `000003` | Semua skenario DEFERRED |
| Ekspor PDF/XLSX | `[EXT]` | Directories tmp writable + kuota (OPS-05), library PDF/XLSX terpasang | BI2-32/34 DEFERRED |
| Refund `expired_funds` & Q-12.5 | `[EXT]` | Bukti nota/transfer, `evidence_type/reference/detail`, `verified_amount` | BI2-12/14/27 DEFERRED |
| Import wilayah | `[EXT]` | Berkas master wilayah resmi (Kemendagri/BIG) yang disetujui Owner | BI2-30 sebagian DEFERRED |
| Akun negatif (`UAT-TANPAIZIN`, `UAT-TAMU`) | `[EXT]` | Akun/token uji | BI2-07/24/31/33 DEFERRED |
| Masa kedaluwarsa pembayaran | `[OWNER]` | Kode mendaftarkan scheduler tiap 5 menit (`backend/bootstrap/app.php:26-30`), tetapi dokumentasi menyatakan tidak ada scheduler/queue dan tidak ada konfirmasi OS cron/`schedule:run` | BI2-26 tidak boleh mengasumsikan expiry otomatis **atau** manual-saja; kedua kondisi dicatat sebagai temuan |
| Kohort M+1 | `[BLOKIR]` | Jam terkontrol & data dua periode | BI2-16 DEFERRED |
| Backfill / historis | **DILARANG** | Tidak ada izin; placeholder tanggal belum diisi | Jangan dijalankan, jangan diisi perkiraan |
| Deployment produksi / migrasi produksi | **DILARANG** | Izin Owner eksplisit terpisah; status `Production Deployed = No` | Tidak termasuk rencana ini |
| Payment gateway / API V3 | **DILARANG** | Belum dimulai sesuai batasan tugas | Tidak termasuk rencana ini |

---

## 6. Pertanyaan spesifik untuk Owner (jangan diasumsikan)

| # | Pertanyaan | Mengapa perlu keputusan | Terkait |
|---|---|---|---|
| Q-O1 | Apakah UAT historis pada `develop @ 6802ace` (`Approved / Passed by Owner`, 29 Nov 2026) boleh dipakai sebagai baseline, atau harus dijalankan ulang seluruhnya pada `a3fabce`? | Rencana ini tidak boleh mengklaim lulus tanpa eksekusi pada branch ini | Semua |
| Q-O2 | Apa nilai `VITE_API_BASE_URL` dan URL backend testing yang boleh dipakai? Akun `UAT-*` mana yang sudah tersedia (termasuk `UAT-TANPAIZIN` dan `UAT-TAMU`)? | Konfigurasi eksternal & kredensial belum dikonfirmasi | PRE-04, PRE-05 |
| Q-O3 | Mana yang menjadi acuan ekspektasi: tabel permission V1 di `docs/test-accounts.md` (Admin read-only, Owner tidak buat order) atau matriks V2 migrasi `000003` (Admin punya `finance.manage` & tulis order)? | Keduanya bertentangan; penguji tidak boleh memilih sendiri | BI2-07, BI2-25–BI2-28 |
| Q-O4 | Untuk tampilan waktu, apakah UI BI V2 boleh tetap menampilkan `UTC` sementara perhitungan memakai `Asia/Jakarta`, atau harus ada penyesuaian terpisah? | Inkonsistensi tampilan vs subtitle dashboard | BI2-06, BI2-35 |
| Q-O5 | Apakah selector format di halaman Ekspor memang boleh tidak berpengaruh (tombol PDF/XLSX eksplisit), atau ini temuan yang harus ditindaklanjuti di luar tahap ini? | Perilaku aktual berbeda dari ekspektasi umum | BI2-32, BI2-35 |
| Q-O6 | Apakah tidak adanya kontrol pagination di halaman Pelanggan dan Wilayah diterima untuk tahap ini? | `page` dikirim tetapi tidak ada UI pagination | BI2-29, BI2-30, BI2-35 |
| Q-O7 | Apakah pencarian pembayaran dengan teks non-numerik sengaja diabaikan? | UI hanya menerapkan `id_pesanan` jika digit | BI2-25, BI2-35 |
| Q-O8 | Apakah endpoint KPI mandiri (`/kpi`, `/kpi/{code}`) dan endpoint `/orders`, `/tasks` yang tidak dipakai halaman BI V2 perlu diuji terpisah dalam tahap ini, atau cukup lewat dashboard/laporan? | Endpoint ada di backend tetapi tidak dikonsumsi UI | BI2-04, BI2-06 |
| Q-O9 | Berapa nilai `evidence_type`, `evidence_reference`, `evidence_detail`, dan `verified_amount` yang boleh dipakai untuk refund `expired_funds` di data demo? | Wajib ada sebelum `pay()`, belum ada nilai resmi | BI2-14, BI2-27 |
| Q-O10 | Berkas master wilayah mana yang boleh diimpor ke DB testing, dan dari mana sumber resminya? | Import master belum tersedia; jangan mengarang path | BI2-30 |
| Q-O11 | Apakah jam testing boleh diatur melalui `Carbon::setTestNow()` untuk skenario expiry 1 jam dan kohort M+1? Jika tidak, metode apa yang disetujui? | Tanpa jam terkontrol, dua skenario tidak reproducible | BI2-16, BI2-26 |
| Q-O12 | Apakah skenario RPT-05 boleh mengasumsikan multi-baris per order (Q-03/P-01) meskipun `docs/prd/prd-2.0.md` masih berstatus draft dan menyatakan satu layanan = satu nota? | Konflik dokumen; P-01 baru dasar revisi PRD | BI2-13 |
| Q-O13 | Mana yang dipakai sebagai angka resmi: **62 rute** (`docs/api-docs/v2/README.md`) atau **61 rute** (`docs/bi/BI_V2_FINAL_REPORT.md`), dan **95 KPI** atau **94** seperti laporan lama? | Dokumen saling bertentangan; penguji memakai 62/95 sebagai sementara | BI2-04, BI2-08 |
| Q-O14 | Apakah data `UAT-` historis (`UAT-ORDER-01..04`, `UAT-TASK-01/02`, nominal `61.200`/`40.000`/`60.000`/`25.000`/`15.000`) masih boleh dipakai, atau harus dibuat entitas baru dengan suffix unik? | Risiko bentrok agregat & double counting | Bagian 2.1, semua |
| Q-O15 | Apakah direktori tmp backend testing sudah writable & kuota cukup untuk 140 ekspor, dan siapa yang boleh melakukan simulasi kegagalan tulis? | OPS-05 masih terbuka | BI2-32, BI2-34 |
| Q-O16 | Apakah filter lanjutan audit (`entity_type`, `action`, `actor_id`, status) perlu diuji dari API meski tidak tersedia di UI? | Backend mendukung, UI tidak | BI2-31 |
| Q-O17 | Apakah hasil pengujian perlu dibandingkan dengan angka historis UAT (509 langkah, 140 ekspor, 75 request matriks), atau hanya dengan kondisi branch ini? | Menghindari klaim hasil historis tanpa eksekusi | Tracker |
| Q-O18 | `backend/bootstrap/app.php:26-30` mendaftarkan `bi:payments:expire-due` tiap 5 menit, tetapi `docs/api-docs/v2/README.md:59` dan `BI_V2_PRODUCTION_READINESS_2026-11-29.md:125-126` menyatakan **tidak ada scheduler/queue**. Mana yang berlaku di lingkungan testing, dan apakah OS cron/`php artisan schedule:run` benar-benar aktif? | Inkonsistensi kode vs dokumen; menentukan apakah expiry otomatis boleh diharapkan | BI2-26, Bagian 5 |

---

## 7. Catatan penutup

- Dokumen ini **hanya rencana**. Belum ada eksekusi, belum ada PASS, dan belum ada sign-off.
- Jangan menjalankan migrasi/seeders di luar `mysql/laundry_phase1_test`; jangan reset, clean, force push, hapus stash, merge ke `develop/main`, mulai API V3/payment gateway, atau mengubah implementasi/PRD/keputusan Owner.
- Hentikan eksekusi dan tanya Owner jika menemukan salah satu dari: angka uang/KPI tidak dapat direkonsiliasi, permission bypass, aktor completion tidak sesuai, atau data uji mulai mencemari agregat di luar skenario.

---

## 8. Lampiran — Pemetaan Dataset Development Demo (DRAFT)

Lampiran ini hanya menunjukkan data awal dan angka referensi. Ia **tidak** mengubah status DRAFT/DEFERRED dan **tidak** mencatat PASS/FAIL.

Dataset berada pada `APP_ENV=local`, MySQL `127.0.0.1:3306`, database `laundry`, branch `develop`, identitas `pemuda-laundry-demo-v1`. Rencana historis tetap menyebut `testing`/`laundry_phase1_test`/`a3fabce`; selisih ini sengaja tidak ditimpa. Formula dan angka lengkap ada di `BI_DEMO_DATA_LINEAGE.md`.

| ID | Rekam/data awal yang tersedia | Catatan pemakaian |
|---|---|---|
| BI2-01 | November: F-04 138.600, F-05 218.600, F-14 -128.400 | Dashboard owner di-smoke `200` |
| BI2-02 | 54 order, 195 status history, 47 proses | Dashboard operasional admin/karyawan `200` |
| BI2-03 | 16 task; kurir id 4, kurir2 id 5; task 14 untuk kurir2 | Dashboard kurir `200`; dashboard owner oleh kurir `403` |
| BI2-04 | `/kpi/definitions` mengembalikan 95 definisi | Q-O13 tetap perlu keputusan resmi |
| BI2-05 | Payment 48/50/51/54 vs payment 49; refund `DEMO-REF-004`; F-22 79.500 | Perbandingan independen vs `KpiService`: 0 mismatch |
| BI2-06 | Rentang 2026-06…2026-11 tersedia; tiap bulan punya order | Tidak ada bulan kosong; gunakan rentang di luar dataset untuk penyebut nol |
| BI2-07 | 5 akun dengan permission berbeda | Akun negatif `UAT-*` belum ada; BI2-07 sebagian DEFERRED |
| BI2-08 | 14 definisi RPT, `/reports` `200` | Filter dinamis mengikuti katalog |
| BI2-09 | Periode custom tersedia; rentang invalid bisa diuji langsung | Tidak perlu data tambahan |
| BI2-10 | RPT-01 summary, drill-down, ekspor PDF `200` (884.785 bytes) | Paritas summary/detail perlu diperiksa Owner |
| BI2-11 | Order 46–53; reconciliation dengan piutang 70.000/50.000/75.000/56.000/12.600 | RPT-02/RPT-03 data tersedia |
| BI2-12 | 23 expense; `DEMO-EXP-M004` dibatalkan, `DEMO-EXP-M008` void, `A015` berlaku | Q-12.5/Q-O9 bukti masih fiktif |
| BI2-13 | 12 order diskon, 54 alokasi presisi | Satu layanan per nota; Q-O12 belum diputuskan |
| BI2-14 | 5 refund; `DEMO-REF-004` `expired_funds` Rp75.000 dengan bukti fiktif | Q-O9 belum dijawab |
| BI2-15 | 17 layanan, 54 detail, `kg` dan `pcs` | Satuan berbeda tidak digabung |
| BI2-16 | 24 pelanggan, kohort first-order 2026-06/07/08/11; 3 review | Jam terkontrol `[BLOKIR]`; angka created_at-only bukan C-05 final |
| BI2-17 | 16 task, 7 wilayah, 80 riwayat task, expense otomatis | RPT-09 data tersedia |
| BI2-18 | Order 49 `finishing` + `siap_diambil`, 2 finishing lain | Label legacy tidak dipakai sebagai status utama |
| BI2-19 | F-14 November -128.400 | Label “Selisih Pendapatan dan Pengeluaran” sesuai katalog |
| BI2-20 | Order 42 void, task 15 void, `DEMO-EXP-M008` void, refund 5 ditolak | `/audit/void` `200` |
| BI2-21 | Payment 45 pending, 46 expired, 47 rejected, 48 retry; 108 event | Tidak ada attempt `reopened`; satuan count vs rupiah harus dibaca terpisah |
| BI2-22 | A015 berlaku walau task void; A016 dibatalkan; M004 dibatalkan | RPT-14 `200` |
| BI2-23 | RPT-01 drill-down sudah `200` | Paritas 14 laporan belum dijalankan satu per satu |
| BI2-24 | `403` kurir, `429` throttle login | Envelope/error UI tetap diverifikasi Owner |
| BI2-25 | `/payments` `200`, payment idempotency key & attempt unik | Pencarian non-numerik masih tercatat Q-O7 |
| BI2-26 | Pending/expired/rejected/retry tersedia; tidak ada reopened | Q-O11/Q-O18 mengikat expiry & scheduler |
| BI2-27 | Refund 001 dibayarkan, 002 diajukan, 003 disetujui, 004 expired_funds, 005 ditolak | Bukti Q-O9 fiktif |
| BI2-28 | 6 kategori, 23 expense, 25 riwayat status | Aksi koreksi/void belum dijalankan seeder |
| BI2-29 | Review id 1 `perlu_ditinjau` (order 52), id 2 disetujui, id 3 ditolak | HP ambigu `081377700077` |
| BI2-30 | 7 region hierarkis, 1 `region_import` | Berkas master resmi `[EXT]` belum ada |
| BI2-31 | 110 audit trail; endpoint audit/void/refund/attempt/expense-status `200` | Immutability dan filter lanjutan Q-O16 belum diuji |
| BI2-32 | Hanya ekspor RPT-01 PDF yang di-smoke | Matriks 140 request belum dijalankan; tmp/kuota Q-O15 belum diputuskan |
| BI2-33 | Role kurir/karyawan tidak punya `bi.export` | Ekspor ditolak belum di-smoke; perlu token role tersebut |
| BI2-34 | Tidak ada fixture khusus | `[EXT]` tmp/gagal tulis dan format invalid masih perlu simulasi |
| BI2-35 | Status enum aktual, UTC vs Asia/Jakarta, pagination/selector/pencarian tercatat | Q-O4…Q-O7 tetap terbuka |

