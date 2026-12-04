# Tahap 0 — Baseline Test dan Inventaris UI Awal
**Tanggal:** 2 Desember 2026  
**Baseline:** Working tree saat ini (uncommitted P5.1)  
**Status:** Baseline test SELESAI; desain UI awal SELESAI; implementasi UI Tahap 1 belum dimulai

---

## 1. Lingkungan dan perintah

- Direktori: `backend/`
- Perintah: `php vendor/bin/phpunit --colors=never`
- PHPUnit: 12.5.43
- DB test: `laundry_phase1_test` (di-reset oleh `RefreshDatabase`, disetujui Owner)
- Tidak ada perubahan dev/production, tidak ada commit/push/merge.

## 2. Hasil baseline

| Metrik | Nilai |
|---|---:|
| Test dijalankan | 203 |
| PASS | 203 |
| FAIL | 0 |
| ERROR | 0 |
| Assertion | 5.701 |
| Durasi | 26.932 ms |
| Exit code | 0 |

**Kesimpulan:** Suite saat ini **hijau**. Tidak ada defect yang perlu diklasifikasikan pada baseline ini.

### 2.1 Cache lama tidak valid

`.phpunit.result.cache` masih menunjukkan:

- `times`: 231
- `defects`: 111 (49 failure, 62 error)

Cache tersebut **stale** dan **tidak diperbarui** oleh runner saat ini. Angka 111 **tidak boleh** dipakai sebagai status terkini. Sumber kebenaran baseline adalah hasil rerun 203/203 PASS.

### 2.2 Cakupan test

- 29 file test, 203 method test.
- 193 test Feature; 170 di antaranya `tests/Feature/V2`.
- 10 test Unit.
- Seluruh file finance (`FinancePhase1Test`, `FinanceP2DomainTest`, `FinanceP2HardeningTest`, `FinanceP3ReportTest`, `FinanceP4ControlsTest`, `FinanceP5Test`, `FinanceP5ConcurrencyTest`) ikut dijalankan.
- Test `RolePermissionMatrixTest` menghitung 107 route V2 dan lulus.
- Test `PermissionAndCompatibilityTest` menghitung 107 route V2 dan lulus.

### 2.3 Catatan konsistensi

- `RolePermissionMatrixTest` masih memiliki nama method/komentar “seventy five”/“75 route”, tetapi assertion dan jumlah aktual adalah 107. Ini kosmetik, bukan kegagalan.
- `.phpunit.result.cache` tidak boleh dijadikan gate; gunakan hasil runner.

## 3. Klasifikasi defect

Tidak ada defect pada baseline ini. Kategori environment, migration/schema, permission, logic, dan test usang tidak memiliki item aktif.

**Tindak lanjut:** pertahankan suite hijau sebagai gate setiap tahap. Jika muncul defect baru, klasifikasikan dengan kategori yang sama.

## 4. Test prioritas yang masih perlu ditambah

Meskipun suite hijau, gap berikut belum tercakup eksplisit dan perlu ditambahkan pada Tahap 5:

1. V1 `updateStatus` tidak boleh menetapkan `selesai` tanpa bukti.
2. V1 `destroy` tidak boleh `forceDelete` transaksi yang sudah memiliki jejak keuangan.
3. V1 `PaymentController@store` tidak boleh menulis `berhasil` untuk transfer/QRIS.
4. V1 `PengeluaranController@destroy` tidak boleh hard delete.
5. `PaymentAttemptService@verify` memposting `CashReceipt`/`CashLedgerEntry` (atau kontrak eksplisit jika tidak).
6. Idempotensi refund pay + `FinanceRefundService::markPaid`.
7. Idempotensi `OrderService::complete` + revenue + advance pada retry.
8. Konkurensi scheduler finance vs regenerate summary.
9. Permission `refunds.pay` terpisah dari `refunds.approve`.
10. Permission `alerts.read` terpisah dari `alerts.view`.

## 5. Inventaris UI lama → domain baru

### 5.1 Operations

| Kebutuhan | View lama | Route lama | Status |
|---|---|---|---|
| Dashboard operasional | `Dashboard/Laundry.vue` | `/` | Reuse/refactor |
| Pesanan | `Orders/Index.vue`, `Orders/Show.vue` | `/orders`, `/orders/:id` | Perlu migrasi ke endpoint V2 |
| Proses laundry | `LaundryProcess/Index.vue` | `/laundry-process` | Reuse |
| Pembayaran | `Payments/Index.vue` | `/payments` | Perlu migrasi ke V2 attempt/verify |
| Pembayaran V2 | `BI/V2/Payments/Index.vue`, `Attempts.vue`, `PaymentHistory.vue` | `/bi/v2/payments*` | Calon komponen Operations |
| Antar-jemput/kurir | `Courier/Index.vue`, `Courier/Show.vue` | `/pickup-delivery*` | Perlu migrasi ke task V2 |
| Pelanggan | `BI/V2/Customers/Index.vue` | `/bi/v2/customers` | Pindah ke Operations |
| Wilayah | `BI/V2/Regions/Index.vue` | `/bi/v2/regions` | Pindah ke Operations |
| Layanan | `Services/Index.vue`, `ServiceTimes/Index.vue` | `/services`, `/service-times` | Reuse |
| Metode pembayaran | `PaymentMethods/Index.vue` | `/payment-methods` | Reuse |

### 5.2 Finance

| Kebutuhan | View lama | Status |
|---|---|---|
| Akun kas | **Belum ada** | Baru |
| Buku besar kas | **Belum ada** | Baru |
| Kas masuk | **Belum ada** | Baru |
| Kas keluar | **Belum ada** | Baru |
| Transfer kas | **Belum ada** | Baru |
| Saldo awal/koreksi | **Belum ada** | Baru |
| Pengeluaran | `BI/V2/Expenses/Index.vue` | Reuse/refactor |
| Pembayaran pengeluaran | **Belum ada** (partial di Expenses) | Baru |
| Anggaran | `BI/V2/Finance/Budgets.vue` | Pertahankan |
| Approval pengeluaran | `BI/V2/Finance/ExpenseApprovals.vue` | Reuse/refactor |
| Refund | `BI/V2/Payments/Refunds.vue` | Reuse + tambah pilih akun kas |
| Rekonsiliasi | `BI/V2/Finance/Reconciliations.vue` | Reuse/refactor |
| Pendapatan | `BI/V2/Finance/Pendapatan.vue` | Pertahankan |
| Pengeluaran (laporan) | `BI/V2/Finance/Pengeluaran.vue` | Pertahankan |
| Laba rugi | `BI/V2/Finance/LabaRugi.vue` | Pertahankan |
| Arus kas | `BI/V2/Finance/ArusKas.vue` | Pertahankan |
| Laporan keuangan | `BI/V2/Finance/Laporan.vue` | Pertahankan |
| Dashboard keuangan | `BI/V2/Finance/DashboardKeuangan.vue` | Pertahankan/refactor |

### 5.3 Administration

| Kebutuhan | View lama | Status |
|---|---|---|
| Pengguna | `Users/Index.vue` | Reuse |
| Role & permission | `Settings/RolePermission.vue` | Reuse |
| User permission | `Settings/UserPermission.vue` | Reuse |
| Audit trail | `BI/V2/Audit/Index.vue` | Pindah ke Administration |
| Riwayat approval | `BI/V2/Finance/ExpenseApprovals.vue` | Perlu halaman riwayat |
| Riwayat perubahan | `BI/V2/Audit/Index.vue` | Perlu filter entitas |
| Pengaturan | `Settings/Index.vue` | Reuse |

### 5.4 Komponen analitik yang dipensiunkan dari navigasi

- `BI/V2/Dashboard/*` (Owner/Operational/Courier)
- `BI/V2/Reports/*`, `BI/V2/Exports/*`
- `BI/V2/Finance/Targets.vue`
- `BI/V2/Finance/Alerts.vue` (evaluasi: hanya alert operasional/keuangan yang disetujui)
- `BI/V2/Finance/ServicePerformance.vue`
- `BI/V2/Finance/Summaries.vue`
- `BI/V2/Home.vue`

## 6. Desain shell Tahap 1

Struktur navigasi target:

```
Operasional
├─ Dashboard
├─ Pesanan
├─ Pelanggan
├─ Pembayaran
├─ Antar-Jemput & Kurir
├─ Wilayah
└─ Layanan & Waktu Layanan

Keuangan
├─ Akun Kas & Saldo
├─ Buku Besar
├─ Kas Masuk
├─ Kas Keluar
├─ Transfer
├─ Saldo Awal
├─ Pengeluaran
├─ Pembayaran Pengeluaran
├─ Anggaran
├─ Approval Pengeluaran
├─ Refund
├─ Rekonsiliasi
└─ Laporan Keuangan

Administrasi
├─ Pengguna
├─ Role & Permission
├─ Approval & Riwayat
├─ Audit Trail
└─ Riwayat Perubahan
```

Prinsip Tahap 1:

- Tidak mengubah API dan permission.
- Tidak menghapus view/tabel.
- BI V2 tetap tersedia sebagai fallback.
- Menu analitik disembunyikan dari navigasi, bukan dihapus.
- Halaman yang belum punya UI baru memakai view lama sebagai fallback.

## 7. Status tahap

| Tahap | Status |
|---|---|
| Tahap 0 — baseline test | **SELESAI** (203/203 PASS) |
| Tahap 0 — inventaris/desain UI | **SELESAI** (dokumen ini) |
| Tahap 1 — UI shell | **BELUM DIMULAI** |
| Tahap 2–7 | **BELUM DIMULAI** |

## 8. Batasan

- Tidak ada commit/push/merge.
- Tidak ada perubahan dev/production.
- Tidak ada migration destruktif di luar DB test terisolasi.
- Working tree masih berisi layer P5.1 uncommitted; baseline ini adalah baseline working tree, bukan commit hash.
