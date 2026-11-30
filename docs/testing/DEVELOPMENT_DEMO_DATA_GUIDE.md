# Panduan Data Demo Development — Pemuda Laundry

**Status dokumen:** DRAFT pendukung pengujian manual. Dokumen ini **bukan** hasil UAT dan tidak boleh dipakai untuk menandai `CORE-*` atau `BI2-*` sebagai PASS. Owner tetap mencatat hasil eksekusi di `MANUAL_TEST_EXECUTION_TRACKER.md`.

**Tanggal pembuatan dataset:** 2026-11-29  
**Branch:** `develop` (HEAD `e16b930` saat dataset dibuat)  
**Environment:** `APP_ENV=local`  
**Database:** `mysql` `127.0.0.1:3306` / `laundry`  
**Identitas dataset:** `pemuda-laundry-demo-v1`  
**Penanda baris:** `DEMO-`, `DEMO-CUST-`, `DEMO-DATA`

> Dataset ini sengaja dibuat di `laundry` sesuai instruksi Owner untuk Development. Rencana uji historis masih menyebut `APP_ENV=testing` dan `mysql/laundry_phase1_test` pada branch `feature/bi-v2-core-integration @ a3fabce`. Perbedaan itu **tidak** ditimpa di dokumen lama; cukup dicatat di sini dan disampaikan kepada Owner.

---

## 1. Tujuan dan batas

Dataset ini menyediakan data yang saling terhubung agar Owner dapat langsung melakukan pengujian manual Core dan BI V2 tanpa membuat data sendiri.

### Diizinkan

- Menjalankan `php artisan demo:seed --force` hanya pada `APP_ENV=local`, MySQL lokal `127.0.0.1:3306`, database `laundry`.
- Menjalankan migrasi yang sudah disetujui Owner pada database `laundry` (`BI_DB_MIGRATION_TARGET=laundry`).
- Login dengan akun lokal yang sudah terdokumentasi dan melakukan skenario uji.
- Membaca data, memanggil API, dan mencatat hasil pengujian.

### Dilarang

- `migrate:fresh`, `db:wipe`, `migrate:refresh`, `truncate`, `delete`, reset, atau “clean up” database demo.
- Menyasar `laundry_phase1_test` atau Production.
- Mengubah data asli Owner, kata sandi akun lama, atau `app_settings`.
- Commit, push, merge, deploy, atau mengubah keputusan Owner/PRD.
- Menganggap dataset ini sebagai bukti PASS tanpa eksekusi manual oleh Owner.

### Perubahan kode yang menyertai dataset

| File | Status | Alasan |
|---|---|---|
| `backend/app/Services/Demo/DemoDatasetSeeder.php` | Baru | Membangun dataset deterministik bertransaksi. |
| `backend/app/Console/Commands/DemoSeed.php` | Baru | Perintah `demo:seed` dengan guard environment/database. |
| `backend/database/migrations/2026_11_29_000005_add_bi_v2_waktu_layanan_estimates.php` | Dimodifikasi | Perbaikan bug: `chunkById()` mengasumsikan kolom `id`, padahal primary key `waktu_layanan` adalah `id_waktu_layanan`. Diganti `chunk()` terurut dan toleran terhadap kolom `estimasi_hari` yang sudah nullable. |

Semua perubahan masih **uncommitted** di `develop`.

---

## 2. Menjalankan dan mengulang seeder

```bash
cd backend
php artisan demo:seed --force
```

Perilaku:

1. Guard menolak environment selain `local`.
2. Guard menolak koneksi selain `mysql`, database selain `laundry`, dan host/port selain lokal `3306`.
3. Guard menolak `BI_DB_MIGRATION_TARGET` yang bukan `laundry`.
4. Guard memastikan tabel yang dibutuhkan sudah ada.
5. Jika `DEMO-CUST-%` atau `DEMO-ORD-%` sudah ada, perintah **tidak menulis apa pun** dan mencetak counts yang sudah ada.
6. Jika belum ada, seluruh penulisan berada dalam satu transaksi. Jika gagal, semua perubahan dibatalkan.

Contoh keluaran cabutan ulang:

```text
Dataset pemuda-laundry-demo-v1 sudah ada. Tidak ada baris yang dibuat atau diubah.
Counts: {"users":5,"roles":4,...,"customer_mapping_reviews":3}
```

Guard yang sudah diuji:

```bash
DB_DATABASE=laundry_phase1_test php artisan demo:seed --force
# demo:seed hanya boleh menyasar database 'laundry'. Database aktif: 'laundry_phase1_test'.

APP_ENV=testing php artisan demo:seed --force
# demo:seed hanya boleh dijalankan pada lingkungan Development/local. Environment aktif: testing.
```

Kedua perintah di atas kembali dengan exit code `1` dan **tidak** menulis data.

> Jangan menghapus marker demo untuk memaksa seeder berjalan ulang. Cabutan ulang memang sengaja menjadi no-op.

---

## 3. Kondisi database sebelum dan sesudah

Tabel teknis (`personal_access_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens`, `migrations`) tidak dimasukkan dalam tabel di bawah. Token login dari smoke test dapat bertambah dan bukan bagian dari dataset.

| Tabel | Sebelum | Sesudah | Keterangan |
|---|---:|---:|---|
| users | 0 | 5 | 4 akun terdokumentasi + 1 kurir cadangan |
| roles | 4 | 4 | Tidak diubah |
| permissions | 30 | 65 | +35 izin V1/V2 (additive) |
| role_has_permissions | 68 | 131 | +63 grant |
| model_has_roles | 0 | 5 | Satu role per akun |
| model_has_permissions | 0 | 0 | Tidak ada override langsung |
| user_permission_overrides | 0 | 0 | Tidak dibuat |
| metode_pembayaran | 0 | 3 | `tunai`, `transfer_bank`, `qris` |
| waktu_layanan | 0 | 3 | Reguler, Express 1 Hari, Express 4 Jam |
| layanan | 0 | 17 | 11 kiloan + 6 satuan |
| customers | 0 | 24 | `DEMO-CUST-001`…`DEMO-CUST-024` |
| regions | 0 | 7 | 1 provinsi, 2 kota/kabupaten, 4 kecamatan |
| region_imports | 0 | 1 | `pemuda-laundry-demo-v1` |
| expense_categories | 0 | 6 | BBM, parkir, deterjen, plastik, listrik/air, lain |
| pesanan | 0 | 54 | Juni–November 2026 |
| detail_pesanan | 0 | 54 | Satu layanan per nota |
| discount_allocations | 0 | 54 | Satu alokasi per nota, termasuk nol |
| riwayat_status_pesanan | 0 | 195 | Jejak transisi status |
| proses_laundry | 0 | 47 | Untuk order diproses/finishing/selesai |
| riwayat_proses_laundry | 0 | 227 | Jejak proses |
| pembayaran | 0 | 54 | 51 berhasil, 1 menunggu, 1 dibatalkan, 1 kedaluwarsa |
| payment_attempt_events | 0 | 108 | created/verified/rejected/expired/retried |
| payment_reconciliations | 0 | 54 | Satu rekonsiliasi per order |
| antar_jemput | 0 | 16 | 11 selesai, 1 menunggu verifikasi, 1 menunggu, 1 ditugaskan, 1 menuju lokasi, 1 gagal |
| riwayat_antar_jemput | 0 | 80 | Jejak tugas |
| pengeluaran | 0 | 23 | 12 otomatis + 11 manual |
| expense_status_histories | 0 | 25 | Riwayat status pengeluaran |
| refunds | 0 | 5 | 1 dibayarkan, 1 diajukan, 1 disetujui, 1 dibayarkan (`expired_funds`), 1 ditolak |
| refund_events | 0 | 11 | requested/approved/rejected/paid |
| bi_audit_trails | 0 | 110 | Jejak audit demo |
| customer_mapping_reviews | 0 | 3 | perlu_ditinjau, disetujui, ditolak |
| app_settings | 1 | 1 | **Tidak diubah** |

Status migrasi: **37/37 `Ran`**. Seluruh migrasi sudah diterapkan melalui `migrate` biasa; tidak ada `fresh`, `refresh`, atau `wipe`.

Sebelum seeder dijalankan, tabel operasional di atas berisi `0` baris, sehingga seluruh baris demo dapat diidentifikasi secara jelas. Data lama yang tidak demo tidak dihapus atau ditimpa.

---

## 4. Akun demo

Kredensial berikut memakai akun lokal yang sudah terdokumentasi di `docs/test-accounts.md`. Kata sandi hanya untuk lokal; jangan dipakai di Production dan jangan menambahkan secret nyata ke Git.

| Role | Email | Password | Nama | ID |
|---|---|---|---|---:|
| Owner | `owner@owner.com` | `owner123` | Owner Laundry | 1 |
| Admin | `admin@admin.com` | `admin123` | Administrator | 2 |
| Karyawan | `karyawan@karyawan.com` | `karyawan123` | Karyawan Laundry | 3 |
| Kurir | `kurir@kurir.com` | `kurir123` | Kurir Laundry | 4 |
| Kurir cadangan | `kurir2@kurir.com` | `kurir123` | Kurir Cadangan Demo | 5 |

`kurir2` ditambahkan hanya untuk menguji pembatasan scope antar kurir. Owner tidak mengubah kata sandi akun lain.

Login:

```bash
curl -s -X POST http://127.0.0.1:8000/api/v1/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"owner@owner.com","password":"owner123"}'
```

> Endpoint login memakai `throttle:5,1`. Lima login cepat dari IP yang sama dapat menghasilkan `429 Too Many Requests`. Ini sudah terjadi sekali pada smoke test `kurir2`; setelah rate limit reset, permintaan berhasil. Beri jeda antar login jika perlu.

API base yang teramati: `http://127.0.0.1:8000/api`. Frontend dev server teramati di `http://[::1]:5173` dan satu proses Node di port `3000`.

---

## 5. Isi dataset

### 5.1 Master data

- **Metode pembayaran:** `tunai`, `transfer_bank`, `qris`.
- **Waktu layanan:** Reguler (48–72 jam), Express 1 Hari (24 jam), Express 4 Jam (4 jam). Nilai `estimasi_hari` tetap terisi agar skema lama dan V2 kompatibel.
- **Layanan:** 17 entri; harga Rp2.000–Rp25.000. Layanan kiloan memakai `satuan=kg`; layanan satuan memakai `satuan=pcs`.
- **Wilayah:** `DEMO-REG-PV-01` (Jawa Barat) → `DEMO-REG-KK-01/02` (Kota/Kabupaten Bandung) → 4 kecamatan.
- **Kategori pengeluaran:** `DEMO-CAT-BBM`, `DEMO-CAT-PARKIR`, `DEMO-CAT-DETERGEN`, `DEMO-CAT-PLASTIK`, `DEMO-CAT-LISTRIK`, `DEMO-CAT-LAIN`.

### 5.2 Pelanggan

24 pelanggan fiktif dengan pola `DEMO-CUST-001`…`DEMO-CUST-024`, nama akhir `(Demo)`, alamat mengandung `DEMO-DATA`, dan nomor telepon fiktif `0813…`.

Dua pelanggan sengaja memakai nomor yang sama:

| Kode | Nama | No. HP | Status |
|---|---|---|---|
| `DEMO-CUST-023` | Tania Rahmawati (Demo) | `081377700077` | `perlu_ditinjau` |
| `DEMO-CUST-024` | Ferdian Ramdani (Demo) | `081377700077` | `perlu_ditinjau` |

Nomor itu dipakai oleh order `DEMO-ORD-202611-052` dengan `customer_id=NULL` untuk menguji review pemetaan.

### 5.3 Pesanan

54 nota dari 2026-06 sampai 2026-11:

| Bulan | Jumlah nota | Kode contoh |
|---|---:|---|
| 2026-06 | 9 | `DEMO-ORD-202606-001`…`009` |
| 2026-07 | 9 | `DEMO-ORD-202607-010`…`018` |
| 2026-08 | 9 | `DEMO-ORD-202608-019`…`027` |
| 2026-09 | 9 | `DEMO-ORD-202609-028`…`036` |
| 2026-10 | 8 | `DEMO-ORD-202610-037`…`044` |
| 2026-11 | 9 | `DEMO-ORD-202611-045`…`053` |

Distribusi status akhir:

| Status | Jumlah |
|---|---:|
| `menunggu` | 2 |
| `diproses` | 2 |
| `finishing` | 2 |
| `selesai` | 43 |
| `dibatalkan` | 5 |

Dari 54 nota, 12 memakai diskon (10% atau Rp5.000). Setiap nota memiliki tepat satu `detail_pesanan` dan satu `discount_allocations`; ini sesuai keputusan Owner “satu layanan per nota”.

### 5.4 Pembayaran, rekonsiliasi, refund

- 54 `pembayaran`: 51 `berhasil`, 1 `menunggu` (QRIS), 1 `dibatalkan` (transfer ditolak), 1 `kedaluwarsa` (transfer).
- 54 `payment_reconciliations`, satu per nota.
- 108 `payment_attempt_events`.
- 5 refund dengan semua status penting: `dibayarkan`, `diajukan`, `disetujui`, `ditolak`, termasuk satu `expired_funds`.
- 11 `refund_events`.

### 5.5 Logistik dan pengeluaran

- 16 `antar_jemput`: 2 ber-sumber `landing`, 14 internal.
- 80 `riwayat_antar_jemput`.
- 23 `pengeluaran`: 12 otomatis dari `biaya_aktual` tugas, 11 manual.
- `duplicate_key` expense otomatis berbentuk `antar_jemput:{id_antar_jemput}:biaya_aktual`.
- 25 `expense_status_histories`.

### 5.6 Audit dan pemetaan

- 110 `bi_audit_trails` dengan `after` memuat `pemuda-laundry-demo-v1`.
- 3 `customer_mapping_reviews`: `perlu_ditinjau`, `disetujui`, `ditolak`.

---

## 6. Rekam khusus untuk skenario manual

Nilai waktu di bawah adalah nilai yang tersimpan di database. Aplikasi memakai `UTC` sebagai timezone DB dan `Asia/Jakarta` untuk perhitungan BI, sehingga waktu yang dimasukkan dalam jam Jakarta tampak lebih awal di DB.

| Rekam | Kondisi awal | Dipakai untuk |
|---|---|---|
| `DEMO-ORD-202611-046` (id 46) | `menunggu`; QRIS `DEMO-PAY-045-A` masih `menunggu`, `expires_at` `2026-12-05 16:59:00` UTC; task landing 11 `DEMO-LAND-045` `menunggu_verifikasi`; piutang Rp70.000 | CORE-12/13/21, BI2-09/13/26, verifikasi landing, attempt pending |
| `DEMO-ORD-202611-047` (id 47) | `diproses`; transfer `DEMO-PAY-046-A` `kedaluwarsa`; task landing 12 `DEMO-LAND-046` `menunggu`; refund `DEMO-REF-004` `expired_funds` Rp75.000, `bukti_transfer`, `verified_amount` Rp75.000, `dibayarkan`; piutang Rp50.000 | CORE-21, BI2-14/27, `expired_funds`, F-11/F-22 |
| `DEMO-ORD-202611-048` (id 48) | `finishing`; `DEMO-PAY-047-A` transfer `dibatalkan`, retry `DEMO-PAY-047-B` QRIS `berhasil` dengan `parent_attempt_id=47`; task 13 `menuju_lokasi` oleh kurir id 4 | CORE-22, BI2-21/26, retry dan anti double count |
| `DEMO-ORD-202611-049` (id 49) | `finishing` + `sub_status=siap_diambil`; belum dibayar, piutang Rp75.000; task 14 `ditugaskan` ke kurir2 (id 5) | CORE-08/14/15, BI2-18/03, status legacy vs V2 dan scope kurir |
| `DEMO-ORD-202611-050` (id 50) | `selesai`; tunai `DEMO-PAY-049-A` diterima Rp48.200, applied Rp43.200, `change_amount` Rp5.000; task 15 `selesai` lalu `void_at`; expense `DEMO-EXP-A015` Rp17.000 tetap `berlaku` | CORE-17/20, BI2-12/14, kembalian, void task vs biaya |
| `DEMO-ORD-202611-051` (id 51) | `dibatalkan`; pembayaran QRIS `DEMO-PAY-050-A` Rp75.000 tetap `berhasil`; tidak ada refund | CORE-11/23, BI2-05/10, F-04 vs F-05 |
| `DEMO-ORD-202611-052` (id 52) | `menunggu`; `customer_id=NULL`, HP `081377700077`; belum dibayar; review pemetaan id 1 `perlu_ditinjau`; piutang Rp56.000 | CORE-06, BI2-29, pelanggan ambigu |
| `DEMO-ORD-202611-053` (id 53) | `diproses`; DP tunai `DEMO-PAY-052-A` Rp5.400; task 16 `gagal` oleh kurir2; expense `DEMO-EXP-A016` Rp13.000 `dibatalkan`; sisa piutang Rp12.600 | CORE-16/26/27, BI2-22/28, expense dari task gagal |
| `DEMO-ORD-202606-006` (id 6) | `dibatalkan`; pembayaran id 52 Rp30.000; refund `DEMO-REF-001` `dibayarkan` Rp18.000 | CORE-19/23, BI2-06, refund order batal |
| `DEMO-ORD-202607-018` (id 18) | `dibatalkan`; DP + pelunasan `DEMO-PAY-017-A/B`; refund `DEMO-REF-002` `diajukan` Rp42.000, `paid_at=NULL` | F-22, CORE-19, BI2-27 |
| `DEMO-ORD-202609-030` (id 30) | `dibatalkan`; refund `DEMO-REF-003` `disetujui` Rp37.500, `paid_at=NULL` | F-22, BI2-27 |
| `DEMO-ORD-202610-042` (id 42) | `dibatalkan` dan `void_at` terisi; refund `DEMO-REF-005` `ditolak` Rp13.500 | CORE-11, BI2-20, audit void |
| `DEMO-EXP-M004` | Manual Rp25.000, `dibatalkan` | CORE-25/27, BI2-12/22 |
| `DEMO-EXP-M008` | Manual Rp30.000, `berlaku`, tetapi `void_at` terisi | BI2-20/22, audit void |
| Mapping review 2 / 3 | `disetujui` / `ditolak` oleh admin | BI2-29 review pemetaan |

Catatan penting:

- Tidak ada status pembayaran `gagal` di skema aktual. Kondisi gagal direpresentasikan sebagai `dibatalkan` (rejected) pada `DEMO-PAY-047-A` dan `gagal` pada task 16.
- Tidak ada attempt dengan `reopened_at` atau event `reopened`. Jika Owner ingin menguji reopen, data tambahan/keputusan masih diperlukan.
- Status operasional aktual adalah `menunggu`, `diproses`, `finishing`, `siap_diambil`, `selesai`, `dibatalkan`. `siap_diambil` disimpan sebagai `sub_status` pada order 49, sementara `status_pesanan` tetap `finishing`. Label lama di rencana uji tidak diubah.

---

## 7. Hubungan antar tabel

```text
users ──< model_has_roles >── roles ──< role_has_permissions >── permissions
users ──< personal_access_tokens (dibuat saat login, bukan dataset)

regions (hierarchy: provinsi → kota/kabupaten → kecamatan)
  └──< customers (provinsi_code, kota_kabupaten_code, kecamatan_code)
  └──< pesanan
  └──< antar_jemput

customers ──< pesanan ──< detail_pesanan ──< proses_laundry
                                   └──< riwayat_proses_laundry
pesanan ──< discount_allocations
pesanan ──< riwayat_status_pesanan
pesanan ──< pembayaran ──< payment_attempt_events
pesanan ──< payment_reconciliations
pesanan ──< refunds ──< refund_events
pesanan ──< antar_jemput ──< riwayat_antar_jemput
antar_jemput ──< pengeluaran (source_type='antar_jemput', source_id=id_antar_jemput)
pengeluaran ──< expense_status_histories
customer_mapping_reviews ──> pesanan / customers
bi_audit_trails ──> entity_type + entity_id (pesanan, pembayaran, refund, expense, dll.)
```

Kunci alami yang dipakai untuk identifikasi demo: `kode_customer`, `kode_pesanan`, `kode_pembayaran`, `kode_pengeluaran`, `kode_refund`, `code` wilayah, `kode_kategori`, dan `duplicate_key`.

---

## 8. Alur manual yang siap dijalankan Owner

Berikut adalah urutan praktis. Semua hasil tetap dicatat oleh Owner; panduan ini hanya menunjukkan data awal dan endpoint/record yang relevan.

### 8.1 Akses dan peran

1. Login sebagai `owner@owner.com`, lalu buka `/api/v1/auth/me`, dashboard V1, dan `/api/v2/dashboard/owner`.
2. Ulangi untuk admin, karyawan, kurir, dan kurir2. Beri jeda agar tidak kena `throttle:5,1`.
3. Coba `/api/v2/dashboard/owner` dengan token kurir: respons yang teramati adalah `403` dengan pesan izin.

### 8.2 Pemesanan dan status

1. Buka `DEMO-ORD-202611-046` (`menunggu`, QRIS pending, landing belum diverifikasi).
2. Buka `DEMO-ORD-202611-048` (`finishing`, retry pembayaran sukses).
3. Buka `DEMO-ORD-202611-049` (`finishing`, `sub_status=siap_diambil`, belum dibayar, task untuk kurir2).
4. Bandingkan dengan `DEMO-ORD-202611-050` (`selesai`, tunai lebih bayar, task sudah di-void tetapi expense tetap berlaku).
5. Gunakan `DEMO-ORD-202611-052` untuk menguji order tanpa `customer_id` dan review nomor ambigu.

### 8.3 Pembayaran

1. Pending QRIS: `DEMO-PAY-045-A` pada order 46.
2. Expired transfer: `DEMO-PAY-046-A` pada order 47.
3. Rejected + retry: `DEMO-PAY-047-A` → `DEMO-PAY-047-B` pada order 48.
4. Tunai lebih bayar: `DEMO-PAY-049-A`, diterima Rp48.200, applied Rp43.200, kembalian Rp5.000.
5. Pembayaran pada order batal: `DEMO-PAY-050-A` pada order 51.
6. DP + pelunasan: `DEMO-PAY-017-A/B` pada order 18.

### 8.4 Logistik dan biaya

1. Landing belum diverifikasi: task 11 (`DEMO-LAND-045`) dan task 12 (`DEMO-LAND-046`).
2. Task berjalan: 13 `menuju_lokasi` (kurir), 14 `ditugaskan` (kurir2).
3. Task 15 selesai tetapi di-void; expense `DEMO-EXP-A015` Rp17.000 tetap `berlaku`.
4. Task 16 gagal; expense `DEMO-EXP-A016` Rp13.000 `dibatalkan`.

### 8.5 Refund

1. `DEMO-REF-001`: order batal, refund sudah dibayarkan.
2. `DEMO-REF-002` dan `DEMO-REF-003`: belum dibayar, dipakai untuk F-22.
3. `DEMO-REF-004`: `expired_funds`, bukti fiktif dan `verified_amount` Rp75.000.
4. `DEMO-REF-005`: refund ditolak pada order yang di-void.

### 8.6 BI V2

Gunakan rentang `2026-11-01` sampai `2026-11-30` untuk angka ringkas November:

| KPI | Nilai |
|---|---:|
| F-04 | Rp138.600 |
| F-05 | Rp218.600 |
| F-11 | Rp75.000 |
| F-12 | Rp63.600 |
| F-13 | Rp192.000 |
| F-14 | -Rp128.400 |
| F-22 | Rp79.500 (2 refund belum dibayar) |

Endpoint yang sudah dicoba dalam smoke test: `/api/v2/kpi`, `/api/v2/kpi/definitions`, `/api/v2/reports`, `/api/v2/reports/RPT-01`, `/api/v2/reports/RPT-01/drilldown`, `/api/v2/reports/RPT-08`, `/api/v2/reports/RPT-14`. Detail perhitungan dan pemetaan RPT ada di `BI_DEMO_DATA_LINEAGE.md`.

---

## 9. Hasil verifikasi otomatis

Pemeriksaan berikut dijalankan terhadap `laundry` setelah dataset final. Ini adalah verifikasi data, bukan eksekusi manual UAT.

| Pemeriksaan | Hasil |
|---|---|
| Foreign key constraints | 37 constraints, 0 orphan |
| Duplicate natural keys | 0 grup duplikat |
| Konsistensi uang order (`subtotal`, `diskon`, alokasi, `total_harga`) | 0 mismatch dari 54 order |
| Konsistensi pembayaran (`amount_received`, `amount_applied`, `change_amount`, verifikasi) | 0 mismatch dari 54 pembayaran |
| Rekonsiliasi pembayaran | 0 mismatch dari 54 order |
| Aturan refund (`paid_at`, bukti `expired_funds`, batas nominal) | 0 issue dari 5 refund |
| Aturan pengeluaran (`duplicate_key`, kategori, nominal, flag biaya) | 0 issue dari 23 pengeluaran |
| Perbandingan KPI independen vs `KpiService` | 0 `MISMATCH` untuk F-01/F-02/F-03/F-04/F-05/F-11/F-12/F-13/F-14/F-22 atas 6 bulan |
| Smoke test API | 200 untuk login/dashboard/KPI/definitions/reports list/RPT-01 summary+drilldown/RPT-08/RPT-14/orders/payments/expenses/customers/tasks/refunds/audit/audit void/mapping reviews/regions/expense categories/payment attempts; 403 untuk akses owner dashboard oleh kurir |
| Ekspor RPT-01 PDF | HTTP 200, 884.785 bytes |

Smoke test API tidak mencakup seluruh matriks 14 laporan × 5 periode × PDF/XLSX, tidak menguji 140 request ekspor, dan tidak menggantikan pengujian UI oleh Owner.

---

## 10. Prasyarat dan keterbatasan yang belum terselesaikan

Hal-hal ini harus tetap dilaporkan, bukan diasumsikan:

| Topik | Status | Dampak |
|---|---|---|
| Landing key `[EXT]` | Nilai `landing.key` belum dikonfirmasi | CORE-12/32 dan verifikasi landing tidak boleh diasumsikan penuh |
| WAHA / notifikasi WhatsApp | Cakupan dan konfigurasi belum diputuskan | Jangan menguji notifikasi sebagai PASS |
| Jam terkontrol `Carbon::setTestNow()` | Belum ada persetujuan | Expiry 1 jam dan kohort M+1 belum reproducible secara deterministik |
| Scheduler `bi:payments:expire-due` | Kode mendaftarkan tiap 5 menit, dokumen menyatakan tidak ada scheduler/queue | Jangan mengasumsikan expiry otomatis atau manual-saja |
| Bukti fisik `[OWNER]` / `[EXT]` | Path berkas bukti serah terima, nota, transfer belum disetujui | Dataset hanya memakai referensi fiktif `DEMO-DATA/...` |
| Q-O9 bukti `expired_funds` | Nilai resmi belum ada | Dataset memakai nilai fiktif; Owner harus memutuskan sebelum UAT |
| Keterbatasan UI | Pagination, selector format ekspor, pencarian non-numerik masih tercatat di rencana BI | Masuk inventarisasi BI2-35 |
| Akun negatif `UAT-TANPAIZIN`, `UAT-TAMU` | Tidak dibuat oleh seeder | BI2-07/24/31/33 tidak bisa dianggap terpenuhi |
| Attempt `reopened` | Tidak ada record di dataset | BI2-26 perlu data/keputusan tambahan |
| Multi-baris per nota | Dataset memakai satu layanan per nota sesuai keputusan Owner | BI2-13/Q-O12 masih perlu keputusan PRD |
| Environment/branch pada rencana lama | Rencana menyebut `testing` + `laundry_phase1_test` + `a3fabce` | Dataset ini memakai `local` + `laundry` + `develop/e16b930` sesuai instruksi Owner |

---

## 11. Cross-reference dokumen

- Pemetaan `CORE-01`…`CORE-34` ke rekam demo: `docs/testing/CORE_MANUAL_TEST_PLAN.md`, lampiran “Pemetaan Dataset Development Demo”.
- Pemetaan `BI2-01`…`BI2-35` ke rekam demo: `docs/testing/BI_V2_MANUAL_TEST_PLAN.md`, lampiran “Pemetaan Dataset Development Demo”.
- Formula, angka bulanan, dan lineage laporan: `docs/testing/BI_DEMO_DATA_LINEAGE.md`.
- Status eksekusi dan tanda tangan: `docs/testing/MANUAL_TEST_EXECUTION_TRACKER.md` — tetap diisi oleh Owner.

---

## 12. Checklist serah terima

- [ ] Owner mengetahui dataset berada di `APP_ENV=local`, `laundry`, branch `develop`.
- [ ] Owner tidak menjalankan `fresh`/`refresh`/`wipe`/`truncate`/delete pada database demo.
- [ ] Owner login dengan akun yang terdokumentasi dan memahami batas `throttle:5,1`.
- [ ] Owner menjalankan Core terlebih dahulu, lalu BI V2.
- [ ] Owner mencatat DRAFT/DEFERRED/PASS/FAIL sesuai hasil eksekusinya sendiri.
- [ ] Tidak ada commit, push, merge, atau deploy yang dilakukan sebagai bagian dari penyiapan data ini.
