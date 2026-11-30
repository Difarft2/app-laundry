# Peta Linakan (Lineage) Data Demo BI V2 — Pemuda Laundry

**Status dokumen:** DRAFT pendukung pengujian manual. Angka di bawah adalah hasil rekonsiliasi data dan perhitungan independen, **bukan** hasil UAT Owner dan bukan penanda PASS untuk `BI2-*`.

**Sumber:** database `mysql` `127.0.0.1:3306` / `laundry`, `APP_ENV=local`, branch `develop`.  
**Identitas dataset:** `pemuda-laundry-demo-v1`.  
**Periode yang dihitung:** 2026-06 sampai 2026-11.  
**Zona waktu:** perhitungan BI memakai `Asia/Jakarta`; penyimpanan DB memakai `UTC`. Nilai tanggal pada tabel di bawah adalah konsep periode Jakarta; nilai yang tersimpan di DB sudah dikonversi ke UTC.

Dokumen ini menjawab: tabel mana yang menyumbang angka, rumus apa yang dipakai, bagaimana angka tersebut diverifikasi secara independen, dan rekam demo mana yang mendukung masing-masing laporan `RPT-01`–`RPT-14`.

---

## 1. Peta sumber data → KPI

| KPI | Arti | Sumber utama | Rumus/aturan yang dipakai code |
|---|---|---|---|
| F-01 | Nilai bruto pesanan | `pesanan.subtotal` | Order non-void, `tanggal_masuk` dalam periode; order `dibatalkan` dikecualikan dari `activeOrders()`. |
| F-02 | Total diskon | `pesanan.diskon`, `detail_pesanan.alokasi_diskon`, `discount_allocations.nominal` | Order aktif yang sama. Alokasi diskon presisi cent; jumlah alokasi harus sama dengan diskon nota. |
| F-03 | Nilai neto pesanan | `pesanan.total_harga` | `subtotal − diskon` pada order aktif. |
| F-04 | Pendapatan/Penerimaan aktual bruto | `pembayaran.amount_applied` | Pembayaran `berhasil`, `void_at IS NULL`, periode memakai `COALESCE(verified_at, tanggal_pembayaran)`. Pembayaran pada order `dibatalkan` dikecualikan, tetapi tetap muncul di breakdown `cancelled`. |
| F-05 | Uang diterima | `pembayaran.amount_received` | Semua pembayaran `berhasil` non-void pada periode yang sama, **termasuk** pembayaran order batal. F-05 bukan pendapatan bersih. |
| F-06 | Kembalian tunai | `pembayaran.change_amount` | `amount_received − amount_applied` untuk pembayaran tunai. |
| F-11 | Refund dibayarkan | `refunds.nominal` | Refund `dibayarkan`, non-void, `paid_at` dalam periode. Termasuk refund order batal dan `expired_funds`. |
| F-12 | Pendapatan aktual setelah refund | F-04 dan `refunds` | `F-04 − refund yang bukan dari order batal`. Breakdown: `recognized`, `recognized_refund`, `cancelled_order_refund_excluded`. |
| F-13 | Total pengeluaran berlaku | `pengeluaran.jumlah` | `void_at IS NULL`, `status_pengeluaran='berlaku'`, `tanggal` dalam periode. Otomatis dan manual keduanya masuk. |
| F-14 | Selisih Pendapatan dan Pengeluaran | F-12 dan F-13 | `F-12 − F-13`. |
| F-22 | Kewajiban refund belum dibayar | `refunds.nominal`, `status`, `created_at`, `paid_at` | Status `diajukan`/`disetujui`, non-void, `created_at <= akhir periode`, dan (`paid_at IS NULL` atau `paid_at > akhir periode`). Tidak mengurangi pendapatan aktual. |
| C-05 | Retensi kohort M+1 | `customers`, `pesanan` | Kohort resmi = bulan `MIN(tanggal_masuk)` pesanan valid pertama per `customer_id` (non-void, non-cancel). Observasi M+1. Jika jendela belum lengkap, status `Belum final`. |
| D-01…D-05 | Diskon & alokasi | `pesanan`, `detail_pesanan`, `discount_allocations` | Alokasi per baris memakai largest-remainder cents; baris terakhir menerima sisa agar `SUM(alokasi) = diskon nota`. |

Catatan khusus:

- `F-04` dan `F-05` sengaja berbeda. Contoh November: order batal `DEMO-ORD-202611-051` memiliki pembayaran Rp75.000 yang tetap `berhasil`; Rp75.000 itu masuk F-05 tetapi tidak masuk F-04.
- Status pembayaran `dibatalkan`/`kedaluwarsa` tidak menyumbang `amount_applied` ke pendapatan maupun piutang.
- `expired_funds` adalah refund, bukan pembayaran negatif dan bukan pengeluaran.
- `siap_diambil` bukan status utama di V2; pada `DEMO-ORD-202611-049`, `status_pesanan='finishing'` dan `sub_status='siap_diambil'`.

---

## 2. Angka independen per bulan

Semua nilai dalam Rupiah. Kolom `orders` adalah jumlah `pesanan` non-void dengan `tanggal_masuk` pada bulan itu, termasuk order batal.

| Bulan | Orders | F-01 | F-02 | F-03 | F-04 | F-05 | F-11 | F-12 | F-13 | F-14 | F-22 | F-22 count |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 2026-06 | 9 | 330.000 | 14.300 | 315.700 | 315.700 | 345.700 | 18.000 | 315.700 | 210.000 | 105.700 | 0 | 0 |
| 2026-07 | 9 | 447.000 | 21.500 | 425.500 | 425.500 | 467.500 | 0 | 425.500 | 142.000 | 283.500 | 42.000 | 1 |
| 2026-08 | 9 | 383.000 | 10.000 | 373.000 | 373.000 | 373.000 | 0 | 373.000 | 151.000 | 222.000 | 42.000 | 1 |
| 2026-09 | 9 | 393.000 | 12.900 | 380.100 | 380.100 | 455.100 | 0 | 380.100 | 154.000 | 226.100 | 79.500 | 2 |
| 2026-10 | 8 | 293.000 | 9.200 | 283.800 | 283.800 | 342.800 | 0 | 283.800 | 125.000 | 158.800 | 79.500 | 2 |
| 2026-11 | 9 | 407.000 | 4.800 | 402.200 | 138.600 | 218.600 | 75.000 | 63.600 | 192.000 | -128.400 | 79.500 | 2 |

Perbandingan terhadap `KpiService` untuk F-01/F-02/F-03/F-04/F-05/F-11/F-12/F-13/F-14/F-22 pada keenam bulan menghasilkan **0 `MISMATCH`**. Ini adalah verifikasi perhitungan, bukan eksekusi manual `BI2-01`…`BI2-35`.

---

## 3. Contoh rekonsiliasi November 2026

### 3.1 F-04 — Pendapatan aktual bruto

Pembayaran `berhasil` non-void dengan `COALESCE(verified_at, tanggal_pembayaran)` di November:

| Payment ID | Kode | Order | Status order | Applied | Dihitung di F-04? |
|---:|---|---|---|---:|---|
| 48 | `DEMO-PAY-047-B` | `DEMO-ORD-202611-048` | `finishing` | 30.000 | Ya |
| 49 | `DEMO-PAY-050-A` | `DEMO-ORD-202611-051` | `dibatalkan` | 75.000 | Tidak |
| 50 | `DEMO-PAY-052-A` | `DEMO-ORD-202611-053` | `diproses` | 5.400 | Ya |
| 51 | `DEMO-PAY-053-A` | `DEMO-ORD-202611-054` | `selesai` | 60.000 | Ya |
| 54 | `DEMO-PAY-049-A` | `DEMO-ORD-202611-050` | `selesai` | 43.200 | Ya |

```text
F-04 = 30.000 + 5.400 + 60.000 + 43.200 = 138.600
Breakdown cancelled = 75.000
```

### 3.2 F-05 — Uang diterima

```text
F-05 = amount_received semua pembayaran berhasil non-void
     = 30.000 + 75.000 + 5.400 + 60.000 + 48.200
     = 218.600
```

Rp75.000 dari order batal tetap dihitung karena F-05 mencatat kas masuk, bukan pendapatan yang diakui. `DEMO-PAY-049-A` menerima Rp48.200 tetapi hanya Rp43.200 yang applied; selisih Rp5.000 adalah F-06 kembalian.

### 3.3 F-11, F-12, dan F-22

Refund November yang `dibayarkan`: hanya `DEMO-REF-004` (`expired_funds`) Rp75.000, dengan `bukti_transfer`, `verified_amount` Rp75.000, dan `verified_by` Owner. Karena order terkait tidak berstatus `dibatalkan`, seluruh Rp75.000 adalah refund recognized.

```text
F-11 = 75.000 (termasuk expired_funds 75.000)
F-12 = F-04 − recognized refund = 138.600 − 75.000 = 63.600
```

Refund belum dibayar pada akhir November:

| Kode | Order | Status | Nominal | Alasan belum masuk F-11 |
|---|---|---|---:|---|
| `DEMO-REF-002` | `DEMO-ORD-202607-018` | `diajukan` | 42.000 | `paid_at = NULL` |
| `DEMO-REF-003` | `DEMO-ORD-202609-030` | `disetujui` | 37.500 | `paid_at = NULL` |

```text
F-22 = 42.000 + 37.500 = 79.500 (count = 2)
```

F-22 adalah kewajiban/eksposur, bukan kas keluar periode berjalan, sehingga tidak mengurangi F-12.

### 3.4 F-13 dan F-14

Pengeluaran November yang `berlaku` dan non-void:

| Kode | Jenis | Nominal | Catatan |
|---|---|---:|---|
| `DEMO-EXP-M010` | Manual | 130.000 | Tagihan listrik November |
| `DEMO-EXP-A015` | Otomatis | 17.000 | Dari task 15 yang sudah di-void; biaya tetap berlaku |
| `DEMO-EXP-M011` | Manual | 45.000 | Plastik kemasan November |

```text
F-13 = 130.000 + 17.000 + 45.000 = 192.000
     = otomatis 17.000 + manual 175.000
F-14 = F-12 − F-13 = 63.600 − 192.000 = -128.400
```

`DEMO-EXP-A016` Rp13.000 tidak masuk F-13 karena `status_pengeluaran='dibatalkan'`. `DEMO-EXP-M008` juga tidak masuk KPI aktif karena `void_at` terisi.

---

## 4. Kohort C-05

### Definisi resmi di code

`ReportDataset::customerRows()` menentukan kohort dari bulan pesanan valid pertama (`MIN(tanggal_masuk)` untuk order non-void, non-deleted, bukan `dibatalkan`, dengan `customer_id` terisi). Observasi retensi adalah M+1. Jika jendela observasi belum lewat, labelnya `Belum final`.

### Sanity check independen yang dijalankan saat verifikasi

Pemeriksaan terpisah mengelompokkan pelanggan berdasarkan `customers.created_at` dan menghitung pelanggan yang memiliki pesanan pada bulan berikutnya:

| Kohort berdasarkan `created_at` | Ukuran | Returning M+1 |
|---|---:|---:|
| 2026-06 | 4 | 2 |
| 2026-07 | 4 | 1 |
| 2026-08 | 4 | 1 |
| 2026-09 | 4 | 2 |
| 2026-10 | 4 | 1 |

Angka di atas **bukan** angka final RPT-08/C-05; dasarnya berbeda dari definisi resmi di atas. Angka ini hanya membuktikan dataset memiliki pelanggan dan pesanan lintas bulan.

Jika kohort dihitung mengikuti definisi resmi `MIN(tanggal_masuk)`,hasil pemeriksaan tambahan adalah:

| Kohort first-order | Ukuran | Returning M+1 |
|---|---:|---:|
| 2026-06 | 8 | 0 |
| 2026-07 | 8 | 0 |
| 2026-08 | 6 | 0 |
| 2026-11 | 1 | 0 |

Karena tidak ada pelanggan yang kembali tepat pada M+1 menurut definisi first-order, Owner harus memakai filter `kohort=YYYY-MM` di UI/API dan jendela jam yang disetujui sebelum menilai C-05. Tanpa jam terkontrol, jangan menandai BI2-16 sebagai final.

---

## 5. Dukungan data untuk RPT-01–RPT-14

Status smoke test kolom terakhir hanya merujuk pemeriksaan API yang sudah dijalankan. Data tersedia tidak berarti skenario manual telah dijalankan.

| Laporan | Nama | Tabel/field utama | Rekam demo kunci | Smoke test |
|---|---|---|---|---|
| RPT-01 | Laporan Uang Aktual | `pembayaran`, `refunds` | payment id 48/50/51/54, `DEMO-REF-004`, order batal 51 | Summary, drill-down, dan ekspor PDF `200` |
| RPT-02 | Laporan Nilai Pesanan | `pesanan`, `detail_pesanan`, `pembayaran` | order 46–53, `DEMO-PAY-047-A/B` | Data tersedia |
| RPT-03 | Laporan Piutang | `payment_reconciliations` | order 46 Rp70.000, 47 Rp50.000, 49 Rp75.000, 52 Rp56.000, 53 Rp12.600 | Data tersedia |
| RPT-04 | Laporan Pengeluaran | `pengeluaran`, `expense_categories` | 12 otomatis + 11 manual; `DEMO-EXP-M004`, `DEMO-EXP-A015` | Data tersedia |
| RPT-05 | Laporan Diskon | `discount_allocations`, `detail_pesanan` | 12 order berdiskon; 54 baris alokasi | Data tersedia; multi-baris masih terkait Q-O12 |
| RPT-06 | Laporan Refund | `refunds`, `refund_events` | `DEMO-REF-001`…`005`, termasuk `expired_funds` | Data tersedia |
| RPT-07 | Laporan Layanan | `layanan`, `detail_pesanan` | 17 layanan, 54 detail, satu layanan per nota | Data tersedia |
| RPT-08 | Laporan Pelanggan | `customers`, `pesanan`, `customer_mapping_reviews` | 24 pelanggan, 3 review, HP ambigu `081377700077` | Endpoint `200`; C-05 perlu jam terkontrol |
| RPT-09 | Laporan Logistik | `antar_jemput`, `riwayat_antar_jemput`, `regions`, `pengeluaran` | task 11–16, 7 wilayah, 80 riwayat task | Data tersedia |
| RPT-10 | Laporan Operasional | `pesanan`, `riwayat_status_pesanan`, `proses_laundry` | 195 status history, 47 proses, 227 riwayat proses; order 49 `siap_diambil` | Data tersedia |
| RPT-11 | Laporan Selisih | F-04, F-11, F-12, F-13, F-14, F-22 | Tabel bulanan pada Bagian 2 | Data tersedia |
| RPT-12 | Audit Data Void | `pesanan`, `pembayaran`, `pengeluaran`, `refunds`, `antar_jemput` | order 42 void, task 15 void, `DEMO-EXP-M008` void | Endpoint audit void `200` |
| RPT-13 | Percobaan Pembayaran | `pembayaran`, `payment_attempt_events` | pending 45, expired 46, rejected 47, retry 48; 108 event | Data tersedia; tidak ada `reopened` |
| RPT-14 | Status Pengeluaran | `pengeluaran`, `expense_status_histories` | `DEMO-EXP-A015` berlaku walau task void; `DEMO-EXP-A016` dibatalkan; `DEMO-EXP-M004` dibatalkan | Endpoint `200` |

---

## 6. Jejak audit dan drill-down

`bi_audit_trails` berisi 110 baris dengan `after` memuat identitas `pemuda-laundry-demo-v1`. Jejak yang tersedia:

- `order_created` untuk 54 pesanan.
- `payment_verified` untuk pembayaran berhasil, termasuk retry `DEMO-PAY-047-B`.
- `refund_<status>` untuk kelima refund.
- `demo_dataset_built` sebagai penanda pembangunan dataset.

Lima seksi audit yang diharapkan rencana BI V2 memiliki data pendukung: pesanan, pembayaran, refund, pengeluaran, dan void. Endpoint yang sudah dicoba: `/api/v2/audit`, `/api/v2/audit/void`, `/api/v2/audit/refunds`, `/api/v2/audit/payment-attempts`, `/api/v2/audit/expense-status`.

Drill-down RPT-01 yang dicoba memakai filter yang sama dengan summary dan mengembalikan `200`. Paritas drill-down untuk seluruh 14 laporan belum dijalankan satu per satu.

---

## 7. Hasil smoke test API terkait BI

| Permintaan | Hasil |
|---|---|
| Login owner/admin/karyawan/kurir/kurir2 | Token diterima; `kurir2` sempat `429` karena `throttle:5,1`, lalu `200` setelah reset |
| `/api/v1/auth/me` owner | `200` |
| `/api/v1/dashboard` owner/admin/karyawan | `200` |
| `/api/v2/dashboard/owner` owner | `200` |
| `/api/v2/dashboard/operational` admin/karyawan | `200` |
| `/api/v2/dashboard/courier` kurir | `200` |
| `/api/v2/dashboard/owner` kurir | `403` — sesuai batas izin |
| `/api/v2/kpi?period=monthly` | `200` |
| `/api/v2/kpi/definitions` | `200`, 95 definisi |
| `/api/v2/reports` | `200`, 14 definisi |
| `/api/v2/reports/RPT-01?period=monthly` | `200` |
| `/api/v2/reports/RPT-01/drilldown?period=monthly` | `200` |
| `/api/v2/reports/RPT-08?period=monthly` | `200` |
| `/api/v2/reports/RPT-14?period=monthly` | `200` |
| `/api/v2/reports/RPT-01/export?period=monthly&format=pdf` | `200`, 884.785 bytes |

Tidak dijalankan: seluruh matriks 140 ekspor, format XLSX untuk 14 laporan, simulasi kegagalan tmp, dan skenario role negatif yang tidak memiliki akun.

---

## 8. Caveat yang tetap harus disampaikan kepada Owner

1. **Environment berbeda dari rencana lama.** Rencana menyebut `testing`/`laundry_phase1_test`/`a3fabce`; dataset ini berada di `local`/`laundry`/`develop @ e16b930` sesuai instruksi Owner.
2. **Jam terkontrol belum tersetujui.** C-05 dan expiry 1 jam tidak reproducible tanpa `Carbon::setTestNow()` atau metode lain yang disetujui.
3. **Scheduler belum diputuskan.** Kode mendaftarkan `bi:payments:expire-due` tiap 5 menit, tetapi dokumentasi menyatakan tidak ada scheduler/queue. Jangan mengasumsikan expiry otomatis.
4. **Bukti `expired_funds` masih fiktif.** Q-O9 belum dijawab; `DEMO-REF-004` memakai `bukti_transfer`, `DEMO-DATA/BUKTI-EXPIRED-046`, dan `verified_amount` Rp75.000.
5. **Tidak ada attempt `reopened`.** RPT-13/BI2-26 tidak bisa dianggap teruji penuh tanpa data tambahan.
6. **Satu layanan per nota.** Sesuai keputusan Owner, tetapi bertentangan dengan sebagian ekspektasi multi-baris di PRD/Q-O12.
7. **Status operasional mengikuti enum aktual.** `siap_diambil` adalah `sub_status` pada order 49; jangan memakai label legacy sebagai status utama.
8. **Frontend belum diverifikasi satu per satu.** Smoke test memakai API langsung. BI2-24/35 tetap perlu inventarisasi UI oleh Owner.

---

## 9. Referensi silang

- `docs/testing/DEVELOPMENT_DEMO_DATA_GUIDE.md` — daftar akun, rekam khusus, dan langkah manual.
- `docs/testing/CORE_MANUAL_TEST_PLAN.md` — lampiran pemetaan `CORE-01`…`CORE-34`.
- `docs/testing/BI_V2_MANUAL_TEST_PLAN.md` — lampiran pemetaan `BI2-01`…`BI2-35`.
- `docs/testing/MANUAL_TEST_EXECUTION_TRACKER.md` — tempat Owner mencatat hasil eksekusi.
