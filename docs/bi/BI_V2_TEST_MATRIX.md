# Matriks Pengujian Implementasi BI V2

Semua pengujian dijalankan pada `mysql/laundry_phase1_test` dengan `php artisan test --env=testing`. Clock dikontrol dengan `Carbon::setTestNow()`.

| No | Skenario wajib | File uji |
|---:|---|---|
| 1 | Satu vs banyak line layanan | `tests/Feature/V2/OrderIntegrityTest.php` |
| 2 | Cash dengan kembalian | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 3 | Transfer/QRIS pending lalu diverifikasi | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 4 | Non-cash ditolak | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 5 | Kedaluwarsa setelah 1 jam | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 6 | Verifikasi normal attempt expired ditolak | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 7 | Reopen Owner + audit | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 8 | Reopen Admin/Karyawan ditolak | `tests/Feature/V2/PermissionAndCompatibilityTest.php` |
| 9 | Expiry tidak auto-cancel order | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 10 | Cash tanpa window expiry | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 11 | Retry attempt baru pada order sama | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 12 | Dua attempt sukses tidak double count | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 13 | Attempt expired tidak mengurangi piutang | `tests/Feature/V2/PaymentIntegrityTest.php` |
| 14 | Refund payment expired + approval Owner | `tests/Feature/V2/RefundTest.php` |
| 15 | Batal saat Menunggu | `tests/Feature/V2/OrderIntegrityTest.php` |
| 16 | Batal setelah Diproses ditolak | `tests/Feature/V2/OrderIntegrityTest.php` |
| 17 | Diskon persen dan nominal | `tests/Feature/V2/OrderIntegrityTest.php` |
| 18 | Diskon melebihi subtotal ditolak | `tests/Feature/V2/OrderIntegrityTest.php` |
| 19 | Alokasi diskon multi-line exact | `tests/Unit/V2/DiscountAllocatorTest.php`, `tests/Feature/V2/OrderIntegrityTest.php` |
| 20 | Piutang DP + pelunasan | `tests/Feature/V2/PaymentIntegrityTest.php`, `tests/Feature/V2/KpiReportTest.php` |
| 21 | Selesai tepat waktu dan terlambat | `tests/Feature/V2/OrderIntegrityTest.php`, `tests/Feature/V2/KpiReportTest.php` |
| 22 | Selesai tanpa estimasi | `tests/Feature/V2/OrderIntegrityTest.php` |
| 23 | Landing pickup terhubung setelah inspeksi | `tests/Feature/V2/LogisticsExpenseTest.php` |
| 24 | Expense otomatis saat task selesai | `tests/Feature/V2/LogisticsExpenseTest.php` |
| 25 | Duplikat expense otomatis ditolak | `tests/Feature/V2/LogisticsExpenseTest.php` |
| 26 | Expense manual tanpa nominal sistem | `tests/Feature/V2/LogisticsExpenseTest.php` |
| 27 | Batal sebelum biaya terjadi | `tests/Feature/V2/LogisticsExpenseTest.php` |
| 28 | Batal sesudah biaya terjadi non-refundable | `tests/Feature/V2/LogisticsExpenseTest.php` |
| 29 | Status expense terpisah dari source | `tests/Feature/V2/LogisticsExpenseTest.php` |
| 30 | Void tidak masuk KPI aktif | `tests/Feature/V2/KpiReportTest.php` |
| 31 | Laporan audit void terpisah | `tests/Feature/V2/PermissionAndCompatibilityTest.php` |
| 32 | Mapping otomatis + review, ambigu tidak digabung | `tests/Feature/V2/CustomerRegionTest.php` |
| 33 | Kohort dari `customer_id` valid | `tests/Feature/V2/KpiReportTest.php` |
| 34 | Analisis wilayah via master, unmapped ditandai | `tests/Feature/V2/CustomerRegionTest.php` |
| 35 | PDF = Excel angka | `tests/Feature/V2/KpiReportTest.php` |
| 36 | Drill-down = summary | `tests/Feature/V2/KpiReportTest.php` |
| 37 | Akses Karyawan/Kurir | `tests/Feature/V2/PermissionAndCompatibilityTest.php` |
| 38 | Perbandingan harian/mingguan/bulanan/tahunan | `tests/Unit/V2/BiPeriodServiceTest.php`, `tests/Feature/V2/KpiReportTest.php` |

Tambahan: idempotency/duplicate request, alokasi pembayaran berlebih, kompatibilitas endpoint V1, endpoint/permission V2, dan audit trail diuji di file yang sama.
