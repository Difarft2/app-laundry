# Audit & Simplifikasi Business Intelligence Pemuda Laundry

| Informasi | Detail |
|---|---|
| Dokumen | BI Simplification Audit |
| Tanggal audit | 2026-12-01 |
| Workspace | `/mnt/Data/coding/app-laundry` |
| Branch aktif | `feature/payment-integrity` (`git status` menunjukkan perubahan pre-existing/untracked; audit ini tidak mengubah kode) |
| Mode | **READ-ONLY** — tidak ada perubahan kode, migration, DB, API, frontend, commit, push, atau deployment |
| Acuan bisnis Owner | 6 menu: Dashboard Keuangan, Pendapatan, Pengeluaran, Laba Rugi, Arus Kas, Laporan |
| Acuan implementasi | BI V2 `/api/v2`, dokumen `docs/bi/*`, kode backend/frontend saat ini |

## A. Executive Summary

BI V2 saat ini **secara teknis luas dan kaya fitur**, tetapi **tidak selaras dengan kebutuhan Owner UMKM laundry** yang ingin memantau keuangan inti: pendapatan, pengeluaran, arus kas, laba/rugi. Implementasi mencakup 95 KPI, 14 laporan, 61 endpoint V2, dashboard Owner/Operasional/Kurir, modul pembayaran/attempt/refund, pengeluaran/kategori, pelanggan/mapping review, region/import, audit, dan ekspor PDF/XLSX.

**Temuan utama:**

1. **Overbuilt untuk UMKM.** Banyak KPI/logistik/kualitas data/customer intelligence/region/audit yang tidak langsung membantu Owner memantau uang masuk, uang keluar, laba/rugi, dan kas.
2. **Struktur menu tidak sesuai target 6 menu Owner.** Navigasi BI V2 saat ini terfragmentasi menjadi dashboard, laporan, ekspor, pembayaran, attempts, refund, pengeluaran, pelanggan, region, audit.
3. **Laba Rugi belum menjadi laporan sederhana yang jelas.** RPT-11 "Selisih Pendapatan dan Pengeluaran" sudah dekat, tetapi belum menyajikan format P&L sederhana UMKM (pendapatan diakui, beban, laba/rugi, margin, perbandingan periode) sebagai menu utama.
4. **Arus Kas belum ada.** Tidak ada laporan/layanan saldo kas, uang masuk kas, uang keluar kas, saldo awal/akhir, atau rekonsiliasi kas. RPT-01 "Uang Aktual" adalah laporan penerimaan/refund, bukan cashflow statement.
5. **Ada risiko/kompleksitas definisi keuangan.** V2 sudah membedakan `amount_applied` vs `amount_received` vs `jumlah_bayar` (baik), refund `paid_at`, dan status pengeluaran Q-12.5. Namun ada area yang perlu validasi: RPT-01/RPT-11 detail dataset menghitung pembayaran berhasil tanpa filter `pesanan.status_pesanan != dibatalkan`, sementara KPI F-04 mengecualikan pesanan dibatalkan. ReportService dapat menimpa summary dengan KPI saat filter kompatibel, tetapi perilaku ini kompleks dan berpotensi membingungkan saat filter laporan khusus dipakai.
6. **Fondasi data penting sudah ada dan harus dipertahankan.** `amount_applied/received/change_amount`, refund terpisah, expense status history, void/soft-delete, audit trail, payment attempt events, discount allocation, dan permission server-side adalah aset yang tidak boleh dibuang sembarangan.

**Rekomendasi arah:** sederhanakan BI menjadi 6 menu keuangan Owner, pertahankan mesin integritas data/audit di backend, sembunyikan/arsipkan modul teknis yang tidak relevan dari navigasi utama, dan bangun Arus Kas/Laba Rugi sederhana dengan definisi bisnis yang disetujui Owner.

## B. Existing BI Inventory

### B.1 Frontend - Halaman BI V2

| Halaman/Route | File | Akses/Permission | Fungsi saat ini | Temuan |
|---|---|---|---|---|
| `/bi/v2` | `dashboard/src/views/BI/V2/Home.vue` | `bi.dashboard.view` | Landing modul BI V2 | Menu katalog, bukan kebutuhan Owner. **REMOVE/MERGE** ke Dashboard Keuangan. |
| `/bi/v2/dashboard` | `views/BI/V2/Dashboard/OwnerView.vue` + `ScopedDashboard.vue` | `bi.finance.view` | Dashboard Owner dengan semua KPI finansial yang diizinkan scope | Terlalu banyak KPI. **SIMPLIFY** menjadi Dashboard Keuangan. |
| `/bi/v2/dashboard/operational` | `Dashboard/OperationalView.vue` | `bi.reports.operational.view` | Dashboard operasional antrean/proses | Bukan target 6 menu Owner. **REMOVE dari BI utama**; bisa tetap sebagai modul operasional terpisah jika masih dipakai. |
| `/bi/v2/dashboard/courier` | `Dashboard/CourierView.vue` | `bi.logistics.view` | Dashboard kurir/logistik | Tidak relevan untuk keuangan Owner. **REMOVE dari BI utama**. |
| `/bi/v2/reports` | `Reports/Index.vue`, `ReportsWorkspace.vue` | `bi.reports.operational.view` | Daftar RPT-01..RPT-14, filter, tabel, drilldown | Terlalu teknis/luas. **SIMPLIFY** menjadi menu Laporan keuangan. |
| `/bi/v2/reports/operational` | `Reports/Operational.vue` | `bi.reports.operational.view` | Workspace laporan operasional | **REMOVE dari BI keuangan Owner**. |
| `/bi/v2/reports/:report` | `Reports/ReportDetail.vue` | `bi.reports.operational.view` | Detail laporan | **SIMPLIFY**. |
| `/bi/v2/reports/:report/drilldown` | `Reports/Drilldown.vue` | `bi.reports.operational.view` | Drilldown baris laporan | **KEEP konsep**, sederhanakan untuk laporan keuangan. |
| `/bi/v2/exports` | `Exports/Index.vue` | `bi.export` | Unduh PDF/XLSX | **MERGE** ke menu Laporan. |
| `/bi/v2/payments` | `Payments/Index.vue` | `bi.payments.view` | Daftar pembayaran, verify/reject/expire/reopen | Operasional pembayaran teknis. **SIMPLIFY/MERGE** ke Pendapatan/Arus Kas sesuai kebutuhan. |
| `/bi/v2/payments/attempts` | `Payments/Attempts.vue` | `bi.payments.view` | Attempt/retry pembayaran | Sangat teknis. **REMOVE dari BI Owner utama**; tetap di audit/operasional jika perlu. |
| `/bi/v2/payments/:payment/history` | `Payments/PaymentHistory.vue` | `bi.payments.view` | Riwayat event attempt | Teknis audit. **REMOVE dari menu utama**. |
| `/bi/v2/refunds` | `Payments/Refunds.vue` | `bi.refunds.view` | Pengajuan/approve/pay/void refund | Relevan sebagai kontrol, tapi bukan menu utama 6. **MERGE** ke Pendapatan/Arus Kas/audit internal. |
| `/bi/v2/expenses` | `Expenses/Index.vue` | `bi.expenses.view` | Daftar pengeluaran, kategori, status, koreksi, void | Relevan. **SIMPLIFY** menjadi menu Pengeluaran. |
| `/bi/v2/customers` | `Customers/Index.vue` | `bi.customers.view` | Master pelanggan, mapping review | Bukan kebutuhan keuangan Owner. **REMOVE dari BI utama**. |
| `/bi/v2/regions` | `Regions/Index.vue` | `bi.regions.view` | Master/import region, lookup | Bukan kebutuhan keuangan Owner. **REMOVE dari BI utama**. |
| `/bi/v2/audit` | `Audit/Index.vue` | `bi.audit.view` | Audit payment attempts, expense status, refunds, void | Penting untuk integritas, tapi teknis. **REMOVE dari menu utama Owner**; simpan sebagai Audit Internal/Admin. |

### B.2 Frontend - Komponen & State BI

| Komponen/File | Fungsi | Temuan |
|---|---|---|
| `components/main/bi/v2/BiMetricCard.vue`, `BiMetricGrid.vue` | Menampilkan KPI card | Cocok untuk dashboard sederhana; perlu dibatasi jumlah KPI. |
| `BiPeriodFilter.vue` | Filter periode | **KEEP**; penting untuk semua menu. |
| `BiReportTable.vue`, `BiDataTable.vue`, `BiPanel.vue`, `BiSectionPanel.vue`, `BiStatePanel.vue` | Tampilan tabel/panel | **KEEP/SIMPLIFY**. |
| `stores/biV2.ts` | State periode/filter/cache/loading/error | **KEEP**; sudah cukup baik. Perlu penyesuaian setelah menu disederhanakan. |
| `services/bi-v2.ts` | Normalisasi API V2, metrics/reports/payments/expenses/customers/regions/audit | **SIMPLIFY**; banyak normalizer untuk modul yang mungkin tidak dipakai Owner. |
| `types/bi-v2.ts` | Tipe generik BI | **KEEP/SIMPLIFY**. |
| `router/index.ts` | Route BI V2 + guard permission + BI_V2_DENIED_ROLES | **REVIEW**; route guard ada, tapi struktur route terlalu banyak. |
| `sidebar/data.ts` | Navigasi BI V2 berkelompok | **SIMPLIFY** ke 6 menu target. |

### B.3 Backend - Endpoint & Controller V2

| Domain | Endpoint (ringkas) | Controller/Service | Temuan |
|---|---|---|---|
| KPI/Dashboard | `/kpi/definitions`, `/kpi`, `/kpi/{code}`, `/dashboard/owner|operational|courier` | `KpiController`, `BiDashboardController`, `KpiService`, `KpiScopeService` | Terlalu banyak KPI. Dashboard operasional/courier di luar target Owner. |
| Reports/Export | `/reports`, `/reports/{report}`, `/reports/{report}/drilldown`, `/reports/{report}/export` | `ReportController`, `ExportController`, `ReportService`, `ReportDataset`, `ExportService` | Mesin laporan bagus; katalog 14 laporan terlalu luas. |
| Payments | `/payments`, attempts, verify/reject/expire/reopen/retry/history, expire-due | `PaymentController`, `PaymentAttemptController`, `PaymentAttemptService` | Integritas pembayaran penting, tapi UI/API sangat teknis. |
| Refunds | `/refunds` CRUD status | `RefundController`, `RefundService` | Diperlukan untuk integritas keuangan; tampilkan sederhana di menu terkait. |
| Expenses | `/expenses`, history/status/correct/void, categories | `ExpenseController`, `ExpenseCategoryController`, `ExpenseService` | Relevan. Perlu UI sederhana Owner. |
| Customers | `/customers`, mapping reviews | `CustomerController`, `CustomerMappingReviewController`, `CustomerService` | Tidak termasuk 6 menu Owner. |
| Regions | `/regions`, lookup, import | `RegionController`, `RegionService` | Tidak termasuk 6 menu Owner. |
| Logistics | `/tasks` CRUD/status/verify/assign/link/void | `LogisticsController`, `LogisticsService` | Tidak termasuk 6 menu Owner. |
| Audit | `/audit`, payment-attempts, expense-status, refunds, void | `AuditController`, `BiAuditService`, `VoidRegisterService` | Penting untuk jejak audit, bukan menu utama Owner. |
| Orders V2 | `/orders` list/show/create/status/complete/void | `OrderController`, `OrderService` | Fondasi transaksi; bukan menu BI target. |

### B.4 Database - Tabel BI/Keuangan Relevan

| Tabel | Sumber | Fungsi | Temuan |
|---|---|---|---|
| `pesanan`, `detail_pesanan` | core + migrasi V2 | Nilai pesanan, diskon, status, void, customer link | **KEEP**. |
| `pembayaran` | core + payment integrity + V2 | Attempt, amount_received/applied/change, status, expiry, verify/reopen, void | **KEEP**. Sangat penting. |
| `refunds`, `refund_events` | V2 | Refund terpisah, status, paid_at, expired_funds, bukti | **KEEP**. |
| `pengeluaran`, `expense_categories`, `expense_status_histories` | core + V2 | Pengeluaran, kategori, status Q-12.5, audit | **KEEP**. |
| `payment_attempt_events`, `bi_audit_trails`, `payment_reconciliations` | V2 | Audit dan rekonsiliasi | **KEEP backend**; tidak perlu diekspos ke Owner secara penuh. |
| `customers`, `customer_mapping_reviews` | V2 | Customer intelligence/mapping | **REVIEW/DEFER** dari BI keuangan sederhana. |
| `regions`, `region_imports` | V2 | Master wilayah | **REVIEW/DEFER**. |
| `discount_allocations` | V2 | Alokasi diskon presisi | **KEEP backend** untuk akurasi; tidak perlu UI utama. |
| `antar_jemput` | core + V2 | Logistik | **DEFER** dari BI keuangan Owner. |
| `users`, `roles/permissions`, `user_permission_overrides` | core/spatie | Akses | **KEEP**. |

### B.5 Dokumentasi & Pengujian

| Dokumen | Isi | Temuan Audit |
|---|---|---|
| `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md` | Spesifikasi BI V2 sangat luas, 95 KPI, 14 laporan | Masih jadi baseline teknis, tapi **tidak lagi selaras** dengan arah Owner yang disederhanakan. |
| `BI_KPI_METADATA_AUDIT.md` | Metadata 95 KPI | Berguna sebagai inventaris; banyak KPI seharusnya tidak masuk dashboard Owner sederhana. |
| `BI_V2_FINAL_REPORT.md` | Klaim implementasi teknis selesai Tahap 0-7, UAT passed | Tidak boleh dianggap alasan mempertahankan fitur. Perlu audit ulang terhadap kebutuhan baru. |
| `BI_UAT_RESULT.md` | Hasil UAT V2 | Harus dibaca sebagai validasi implementasi lama, bukan validasi kecocokan dengan arah baru. |
| `BI_V2_INTERNAL_CONTRACT.md` | Kontrak teknis V2 | Penting untuk aturan amount_applied, refund, Q-12.5, timestamp, permission. |
| `docs/testing/results/*` | Tracker/hasil testing | Ada bukti proses testing; audit ini tidak menjalankan ulang test karena mode read-only. |

## C. KPI Audit Matrix

**Total KPI terinventarisasi: 95** (sesuai `KpiDefinitions.php` dan `BI_KPI_METADATA_AUDIT.md`).

Legenda rekomendasi: **KEEP** = pertahankan untuk Owner; **SIMPLIFY** = pertahankan tapi tampilkan lebih sederhana; **MERGE** = gabung ke kartu/indikator lain; **REMOVE** = keluarkan dari BI Owner utama; **REVIEW** = butuh keputusan Owner/data.

### C.1 Ringkasan Domain KPI

| Domain | Kode | Jumlah | Rekomendasi umum |
|---|---|---:|---|
| Pesanan/Operasional | O-01..O-13 | 13 | Mayoritas **REMOVE** dari BI keuangan Owner; sebagian kecil bisa **REVIEW** jika Owner ingin ringkasan operasional minimal. |
| Keuangan | F-01..F-22 | 22 | Campuran **KEEP/SIMPLIFY/MERGE/REVIEW**. Ini inti audit. |
| Pelanggan/Kohort | C-01..C-09 | 9 | **REMOVE** dari BI Owner sederhana. |
| Layanan | S-01..S-09 | 9 | Sebagian **SIMPLIFY/MERGE** untuk "Pendapatan berdasarkan layanan". |
| Logistik | L-01..L-12 | 12 | **REMOVE** dari BI keuangan Owner. |
| Diskon | D-01..D-07 | 7 | Umumnya **MERGE/REMOVE**; diskon cukup sebagai komponen pendapatan/laporan detail. |
| Refund | R-01..R-03 | 3 | **MERGE** ke Pendapatan/Arus Kas/Laba Rugi. |
| Kualitas Data | QD-01..QD-20 | 20 | **REMOVE** dari menu Owner; simpan sebagai audit internal/data quality. |

### C.2 KPI Keuangan (Inti)

| KPI | Definisi bisnis | Rumus/sumber (ringkas) | Lokasi saat ini | Manfaat Owner UMKM | Duplikasi/Risiko | Rekomendasi |
|---|---|---|---|---|---|---|
| F-01 Nilai pesanan bruto | Nilai sebelum diskon | `SUM(subtotal)` pesanan aktif; `pesanan+detail_pesanan` | KPI/Reports RPT-02,05 | Menengah; berguna untuk memahami diskon, tapi bukan uang diterima | Mudah tertukar dengan pendapatan | **MERGE** ke Pendapatan/Laba Rugi detail |
| F-02 Total diskon | Diskon diberikan | `SUM(diskon)` | RPT-02,05 | Menengah | Duplikat dengan D-02 | **MERGE** |
| F-03 Nilai pesanan neto | Tagihan setelah diskon | `SUM(total_harga)` | RPT-02,05 | Tinggi untuk nilai penjualan | Bukan kas | **SIMPLIFY** sebagai "Nilai Penjualan/Tagihan" |
| F-04 Penerimaan bruto | Pendapatan/penerimaan diakui berbasis amount_applied | `SUM(amount_applied)` pembayaran berhasil non-void pada pesanan tidak dibatalkan | RPT-01,02,03,11,13; dashboard | Sangat tinggi | Harus dibedakan dari kas/F-05; RPT dataset detail perlu dicek konsistensi cancelled-order | **KEEP/SIMPLIFY** sebagai "Pendapatan Diakui" |
| F-05 Uang diterima | Kas masuk dari pembayaran berhasil | `SUM(amount_received)` semua pembayaran berhasil | RPT-01; KPI | Tinggi untuk arus kas | Bukan pendapatan diakui; bisa termasuk pesanan batal sesuai breakdown | **KEEP** untuk Arus Kas |
| F-06 Kembalian tunai | Uang kembali ke pelanggan | `SUM(change_amount)` tunai | RPT-01 | Rendah-menengah | Bukan beban/pengeluaran usaha | **MERGE** ke detail kas tunai |
| F-07 Pembayaran per metode | Komposisi metode | `SUM(amount_applied)` per metode | RPT-01 | Tinggi | Detail bisa terlalu banyak | **SIMPLIFY** |
| F-08 Pembayaran pending | Percobaan menunggu | count/sum `jumlah_bayar` pending | RPT-13, dashboard | Rendah untuk Owner; operasional | `jumlah_bayar` display-only, rawan salah tafsir | **REMOVE** dari Owner utama |
| F-09 Total piutang | Sisa tagihan | `total_harga - SUM(amount_applied berhasil)` | RPT-02,03 | Tinggi | Perlu definisi tegas, bukan kas | **KEEP/SIMPLIFY** |
| F-10 Pesanan belum lunas | Jumlah order piutang | count piutang>0 | RPT-02,03 | Menengah | Bisa diganti ringkasan piutang | **MERGE** |
| F-11 Refund dibayarkan | Uang keluar refund | `SUM(nominal)` refund dibayarkan `paid_at` | RPT-01,06,11 | Tinggi | Harus dipisah dari beban operasional | **KEEP** |
| F-12 Pendapatan aktual | Pendapatan setelah refund recognized | `F-04 - refund recognized` | RPT-01,11 | Sangat tinggi | Bisa negatif; perlu label jelas | **KEEP** sebagai inti Laba Rugi |
| F-13 Total pengeluaran | Beban/pengeluaran berlaku | `SUM(jumlah)` pengeluaran `berlaku` | RPT-04,11,14 | Sangat tinggi | Harus bedakan berlaku/dibatalkan/Q-12.5 | **KEEP** |
| F-14 Selisih Pendapatan dan Pengeluaran | Laba/rugi sederhana | `F-12 - F-13` | RPT-11 | Sangat tinggi | Label bukan laba bersih akuntansi; perlu margin | **KEEP/SIMPLIFY** menjadi "Laba/Rugi" dengan catatan definisi |
| F-15 Collection rate | Rasio penagihan | `F-04/F-03` | KPI | Menengah | Bisa membingungkan Owner | **REVIEW/MERGE** |
| F-16 Rata-rata pembayaran per pesanan | Nilai rata-rata pembayaran | `F-04 / distinct paid orders` | KPI | Rendah | Tidak inti | **REMOVE** |
| F-17 Rasio refund | Refund vs penerimaan | `F-11/F-04` | KPI | Rendah-menengah | Bisa dipakai jika refund tinggi | **REVIEW** |
| F-18 Percobaan kedaluwarsa | Attempt expired | count/sum expired | RPT-13 | Rendah, teknis | Bukan keuangan inti | **REMOVE** dari Owner utama |
| F-19 Pembukaan kembali pembayaran | Reopen attempt | count reopened | RPT-13 | Rendah, teknis | Audit internal | **REMOVE** |
| F-20 Percobaan pembayaran ulang | Retry attempt | count retry | RPT-13 | Rendah, teknis | Audit internal | **REMOVE** |
| F-21 Biaya aktual transaksi batal | Beban Q-12.5 | sum expense berlaku dari transaksi batal, tidak dapat dikembalikan | RPT-04,11,14 | Menengah | Penting integritas, tapi detail teknis | **MERGE** ke detail Pengeluaran |
| F-22 Kewajiban refund | Refund belum dibayar | sum refund diajukan/disetujui belum paid | RPT-06,11 | Menengah | Bukan kas keluar; perlu ditampilkan hati-hati | **REVIEW/MERGE** ke Arus Kas/Laba Rugi catatan |

### C.3 KPI Non-Keuangan (Keputusan Ringkas)

| Kelompok | KPI | Rekomendasi | Alasan |
|---|---|---|---|
| Pesanan/Operasional | O-01..O-13 | **REMOVE** dari BI Owner utama (kecuali O-01/O-02/O-06 bisa **REVIEW** untuk ringkasan kecil) | Fokus Owner adalah keuangan; operasional sudah ada di modul operasional/dashboard lain. |
| Pelanggan/Kohort | C-01..C-09 | **REMOVE** | Customer intelligence/retensi tidak diminta; butuh data customer_id matang. |
| Layanan | S-01..S-09 | **S-01/S-02/S-04/S-06 SIMPLIFY/MERGE**; lainnya **REMOVE/REVIEW** | Owner hanya perlu "pendapatan berdasarkan layanan" sederhana. |
| Logistik | L-01..L-12 | **REMOVE** | Logistik/kurir bukan target 6 menu. |
| Diskon | D-01..D-07 | **MERGE** ke Pendapatan/Laba Rugi detail | Diskon cukup sebagai informasi tambahan, bukan menu utama. |
| Refund | R-01..R-03 | **MERGE** | Sudah tercakup F-11/F-22/RPT-06; tidak perlu KPI terpisah di dashboard utama. |
| Kualitas Data | QD-01..QD-20 | **REMOVE** dari Owner UI, **KEEP** internal audit/data quality | Penting untuk integritas, tapi terlalu teknis untuk Owner UMKM. |

## D. Report Audit Matrix

**Total laporan terinventarisasi: 14** (`ReportDefinitionCatalog.php`).

| Laporan | Isi saat ini | Kesesuaian target 6 menu | Keputusan | Target menu | Catatan |
|---|---|---|---|---|---|
| RPT-01 Laporan Uang Aktual | Penerimaan bruto, tunai/transfer/QRIS, DP/pelunasan, refund, penerimaan neto | Sebagian (Pendapatan/Arus Kas) | **SIMPLIFY/SPLIT** | Pendapatan + Arus Kas | Bukan cashflow penuh; tidak mencakup uang keluar beban operasional/saldo kas. |
| RPT-02 Laporan Nilai Pesanan | Nilai bruto, diskon, neto, pembayaran diterima, sisa tagihan, lunas/belum | Sebagian (Pendapatan) | **SIMPLIFY** | Pendapatan | Berguna, tapi istilah "nilai pesanan" vs "pendapatan" harus jelas. |
| RPT-03 Laporan Piutang | Piutang, belum lunas/lunas | Sebagian | **MERGE** | Pendapatan / Arus Kas | Piutang penting; tampilkan sebagai ringkasan, bukan laporan kompleks. |
| RPT-04 Laporan Pengeluaran | Total/kategori/tanggal/otomatis-manual/status sumber | Cocok | **SIMPLIFY** | Pengeluaran | Pertahankan; sederhanakan filter dan status teknis. |
| RPT-05 Laporan Diskon | Diskon per pesanan, jenis, alokasi baris | Rendah | **MERGE/REMOVE** | Pendapatan detail | Terlalu detail untuk Owner UMKM. |
| RPT-06 Laporan Refund | Refund dibayarkan, metode, expired_funds, kewajiban refund | Sebagian | **MERGE** | Pendapatan/Arus Kas/Laporan | Tetap perlu untuk audit; bukan menu utama. |
| RPT-07 Laporan Layanan | Kuantitas/nilai bruto-neto per layanan | Sebagian | **SIMPLIFY** | Pendapatan | Hanya tampilkan pendapatan/nilai layanan sederhana. |
| RPT-08 Laporan Pelanggan | Aktif/baru/berulang/retensi kohort | Tidak cocok | **REMOVE** | - | Di luar target keuangan. |
| RPT-09 Laporan Logistik | Pickup/delivery/durasi/wilayah/biaya | Tidak cocok | **REMOVE** | - | Di luar target keuangan. |
| RPT-10 Laporan Operasional | Pesanan masuk/selesai/batal/antrean/WIP/ketepatan waktu | Tidak cocok | **REMOVE** | - | Di luar target keuangan. |
| RPT-11 Laporan Selisih | Penerimaan bruto, refund, pendapatan aktual, pengeluaran, selisih | Sangat dekat | **KEEP/SIMPLIFY** | Laba Rugi | Kandidat utama Laba Rugi sederhana; perlu margin dan perbandingan periode. |
| RPT-12 Laporan Audit Data Void | Data void terpisah | Tidak cocok untuk Owner utama | **REMOVE dari menu utama** | Audit Internal | Penting integritas, bukan BI keuangan Owner. |
| RPT-13 Laporan Percobaan Pembayaran | Pending/kedaluwarsa/retry/reopen | Tidak cocok | **REMOVE dari menu utama** | Audit Internal/Operasional | Terlalu teknis. |
| RPT-14 Laporan Status Pengeluaran | Status pengeluaran berlaku/dibatalkan, Q-12.5 | Sebagian | **MERGE** | Pengeluaran | Gabungkan ke detail/riwayat Pengeluaran. |

## E. Financial Logic Audit

### E.1 Definisi yang Sudah Benar dan Harus Dipertahankan

| Area | Bukti kode | Status | Catatan |
|---|---|---|---|
| Basis penerimaan BI | `KpiSnapshot` F-04 memakai `amount_applied`; `ReportDataset` memakai `amount_applied` | **Baik** | Jangan kembali ke `jumlah_bayar`. |
| Pemisahan uang diterima vs diterapkan vs kembalian | Model `Pembayaran` punya `amount_received/applied/change_amount`; F-05/F-06 | **Baik** | Penting untuk kas vs pendapatan. |
| Refund terpisah | Tabel `refunds`, F-11/F-12, RPT-06 | **Baik** | Refund tidak boleh jadi pengeluaran operasional biasa. |
| Refund paid_at | F-11/F-12/RPT-01/06/11 menggunakan `paid_at` | **Baik** | Sesuai keputusan Owner. |
| Pengeluaran status berlaku | F-13 hanya `status_pengeluaran=berlaku` | **Baik** | Selaras Q-12.5. |
| Void/soft delete | Banyak query mengecualikan `void_at/deleted_at`; RPT-12/QD-13 terpisah | **Baik** | Data historis/audit tetap terjaga. |
| Idempotency/payment attempts | PaymentAttemptService, events, unique id_percobaan, idempotency/payload hash | **Baik** | Kompleks tapi penting integritas. |

### E.2 Temuan/Risiko Logika Keuangan

| ID | Temuan | Bukti | Dampak | Rekomendasi |
|---|---|---|---|---|
| FL-01 | **RPT-01/RPT-11 detail dataset tidak memfilter pembayaran pesanan dibatalkan.** `actualMoneyRows()` mengambil pembayaran berhasil non-void/non-deleted pada periode, tanpa `o.status_pesanan <> 'dibatalkan'`. Sementara KPI F-04 mengecualikan cancelled orders. | `ReportDataset::actualMoneyRows`, `KpiSnapshot::financeMetric` F-04 | Potensi inkonsistensi gross/net antara ringkasan KPI-overridden dan drilldown/detail saat filter tertentu atau saat ada pembayaran pesanan batal. | **PRIORITAS TINGGI.** Validasi dengan kasus uji; jika benar, selaraskan dataset report dengan definisi F-04 atau definisikan aturan bisnis eksplisit. |
| FL-02 | **RPT-01 disebut Uang Aktual, tapi bukan arus kas.** Tidak ada uang keluar beban, tidak ada saldo awal/akhir kas. | `ReportDefinitionCatalog` RPT-01; RPT-04 terpisah | Owner bisa salah mengira "uang aktual" = saldo kas/laba. | Ganti istilah/menu menjadi "Penerimaan" atau pisahkan jelas dari "Arus Kas". |
| FL-03 | **RPT-11 dekat laba rugi, tetapi bukan P&L UMKM lengkap.** Tidak ada margin, perbandingan periode pada report, klasifikasi beban sederhana, atau penjelasan pendapatan diakui vs kas. | RPT-11 rows/summary | Owner belum mendapat tampilan laba rugi sederhana yang siap pakai. | Buat menu Laba Rugi sederhana berbasis F-04/F-11/F-12/F-13/F-14 dengan margin dan perbandingan. |
| FL-04 | **Arus Kas belum dimodelkan.** Tidak ada saldo kas, kas awal/akhir, kas keluar operasional/refund, rekonsiliasi. | Tidak ada report/kpi saldo kas; RPT-01 hanya penerimaan+refund | Kebutuhan Owner nomor 5 belum terpenuhi. | Definisikan model Arus Kas sederhana sebelum implementasi (lihat Owner Decisions). |
| FL-05 | **Refund pesanan batal dan expired_funds kompleks.** F-11 memasukkan semua refund dibayarkan; F-12 mengecualikan cancelled-order refund dari pengurang F-04 agar tidak double-count. | `KpiSnapshot` F-11/F-12, `ReportDataset` refund handling | Benar secara teknis, tapi sulit dipahami Owner. | Sembunyikan kompleksitas di UI Owner; tampilkan "Refund Dibayar" dan catatan sederhana. |
| FL-06 | **Kewajiban refund (F-22) bukan kas keluar.** Sudah benar, tapi mudah disalahartikan. | F-22 definition | Risiko salah baca arus kas/laba. | Tampilkan terpisah sebagai "Refund Belum Dibayar/Kewajiban" hanya jika Owner butuh. |
| FL-07 | **Pengeluaran otomatis vs manual butuh guard UX.** Backend sudah punya duplicate key, source_type/source_id, status history. | `ExpenseService`, migrations | Risiko duplikasi input manual untuk sumber otomatis. | Di UI Pengeluaran sederhana, tandai jelas sumber otomatis dan batasi input manual. |
| FL-08 | **Piutang dihitung dari total_harga - amount_applied berhasil.** Ini benar untuk tagihan; bukan kas. | F-09, RPT-03 | Owner bisa mencampur piutang dengan kas. | Tampilkan piutang di Pendapatan, bukan Arus Kas, kecuali sebagai informasi. |
| FL-09 | **Perbandingan periode tidak konsisten di semua laporan.** KPI punya compare; RPT-11 summary tidak menampilkan previous period. | `KpiService` compare; `ReportDataset` summary | Kebutuhan Laba Rugi/keuangan periodik belum optimal. | Tambahkan perbandingan periode pada menu keuangan baru. |

### E.3 Pemetaan Definisi Keuangan (Wajib Dipisah)

| Konsep | Definisi yang harus dipakai | Sumber saat ini | Status |
|---|---|---|---|
| Pendapatan diakui | `amount_applied` pembayaran berhasil non-void, sesuai aturan pesanan batal/refund | F-04/F-12 | **Ada, perlu disederhanakan label** |
| Uang diterima/kas masuk | `amount_received` pembayaran berhasil | F-05 | **Ada** |
| Piutang | `max(0, total_harga - SUM(amount_applied berhasil))` untuk pesanan aktif | F-09 | **Ada** |
| Beban/pengeluaran usaha | Pengeluaran `status_pengeluaran=berlaku` | F-13 | **Ada** |
| Uang keluar | Belum didefinisikan utuh; saat ini refund dibayarkan dan pengeluaran berlaku terpisah | F-11, F-13 | **Belum lengkap** |
| Saldo kas | Tidak ada model/sumber data | - | **Belum ada** |
| Laba/rugi sederhana | `F-12 - F-13` | F-14/RPT-11 | **Ada secara teknis** |

## F. Data Source & Dependency Map

### F.1 Target Menu -> Sumber Data

| Menu Target | KPI/Report/Endpoint saat ini yang relevan | Tabel utama | Dependency | Kesiapan |
|---|---|---|---|---|
| Dashboard Keuangan | F-04,F-05,F-09,F-11,F-12,F-13,F-14; RPT-01/11; `/dashboard/owner`, `/kpi` | `pembayaran`, `refunds`, `pengeluaran`, `pesanan` | Period filter, definisi cancelled/refund, permission finance view | **Sebagian siap** - data ada, UI perlu disederhanakan |
| Pendapatan | F-01,F-03,F-04,F-07,F-09,F-10,R-01..R-03; RPT-01,02,03,07 | `pembayaran`, `pesanan`, `detail_pesanan`, `refunds`, `metode_pembayaran`, `layanan` | Definisi pendapatan vs kas; mapping layanan; status lunas | **Sebagian siap** |
| Pengeluaran | F-13,F-21; RPT-04,RPT-14; `/expenses`, categories | `pengeluaran`, `expense_categories`, `expense_status_histories` | Kategori, source otomatis/manual, Q-12.5 | **Siap secara data**, UI perlu sederhana |
| Laba Rugi | F-04,F-11,F-12,F-13,F-14,F-22; RPT-11 | `pembayaran`, `refunds`, `pengeluaran`, `pesanan` | Konsistensi cancelled-order, paid_at, expense berlaku | **Sebagian siap** |
| Arus Kas | F-05,F-06,F-11,F-13; RPT-01 sebagian | `pembayaran`, `refunds`, `pengeluaran` | **Tidak ada model saldo kas/uang keluar terintegrasi** | **Belum siap** |
| Laporan | RPT-01..04,06,07,11 disederhanakan; export service | report dataset/export | Definisi laporan baru, permission export | **Sebagian siap** |

### F.2 Ketergantungan Teknis Penting

| Dependency | Status | Dampak ke Simplifikasi |
|---|---|---|
| `amount_applied` backfill/validitas data | Ada risiko data historis; QD-01/02 ada | Angka pendapatan bisa belum final jika data lama belum divalidasi. |
| `customer_id` mapping | Belum final/parsial (C-* banyak belum siap) | Jangan jadikan customer intelligence fitur utama. |
| Region master | Ada modul, belum relevan ke Owner | Aman dihapus dari menu utama. |
| Refund model | Ada, termasuk expired_funds/evidence | Perlu disederhanakan di UI. |
| Expense auto/manual | Ada, Q-12.5 kompleks | Perlu dipertahankan dengan UX sederhana. |
| Export PDF/XLSX | Ada | Bisa dipertahankan untuk laporan keuangan baru. |
| Permission Spatie | Ada, server-side | Harus tetap ditegakkan saat menu disederhanakan. |

## G. Target BI Structure (Mapping ke 6 Menu Owner)

| Menu Target Owner | Komponen Lama yang Bisa Dipakai | Komponen yang Perlu Disederhanakan | Komponen yang Perlu Dibuat/Diubah | Komponen yang Disembunyikan/Diarsipkan |
|---|---|---|---|---|
| 1. Dashboard Keuangan | `BiDashboardController` owner, `KpiService`, `BiPeriodFilter`, metric cards | Batasi ke 5-8 KPI inti: Pendapatan Diakui, Uang Masuk, Pengeluaran, Laba/Rugi, Piutang, Refund Dibayar | Grafik tren sederhana bulanan/harian; kartu perbandingan periode | Dashboard operasional/courier, 95 KPI catalog view, QD metrics |
| 2. Pendapatan | RPT-01/02/07, payments/refunds data, F-04/F-07/F-09 | Sederhanakan istilah; gabungkan lunas/belum lunas; breakdown layanan/metode | Tampilan "Pendapatan Diakui" vs "Uang Diterima" berdampingan tapi terpisah jelas | Payment attempts, retry/reopen UI, audit event detail |
| 3. Pengeluaran | `/expenses`, categories, RPT-04, Q-12.5 backend | Sederhanakan status teknis; form manual Owner/Admin; filter kategori/periode | Ringkasan kategori sederhana; label "Otomatis dari sistem"/"Input manual" | RPT-14 terpisah, expense correction UI kompleks kecuali Admin internal |
| 4. Laba Rugi | RPT-11, F-12/F-13/F-14 | Ubah presentasi ke P&L sederhana; tambahkan margin dan perbandingan | Laporan laba rugi periodik: Pendapatan Diakui - Refund - Beban = Laba/Rugi; margin % | Istilah teknis F-code di UI Owner |
| 5. Arus Kas | RPT-01 sebagian, F-05/F-11/F-13 | Pisahkan kas masuk/keluar | **Baru:** definisi saldo kas, kas masuk, kas keluar, saldo akhir, metode perhitungan | Jangan pakai RPT-01 apa adanya sebagai arus kas |
| 6. Laporan | ReportService/ExportService, PDF/XLSX | Batasi ke laporan keuangan inti | Paket laporan: Pendapatan, Pengeluaran, Laba Rugi, Arus Kas; filter periode; export | RPT-05,08,09,10,12,13,14 dari menu Owner |

## H. Gap Analysis

| Gap | Kebutuhan Owner | Kondisi saat ini | Prioritas | Catatan |
|---|---|---|---|---|
| G-01 | Dashboard Keuangan sederhana | Dashboard Owner penuh KPI teknis | Tinggi | Perlu kurasi KPI. |
| G-02 | Pendapatan berdasarkan periode/layanan/metode/lunas-belum lunas | Data ada di RPT-01/02/07 | Tinggi | Perlu UI sederhana. |
| G-03 | Pengeluaran sederhana otomatis/manual/kategori | Ada, tapi UI teknis Q-12.5 | Tinggi | Pertahankan integritas backend. |
| G-04 | Laporan Laba Rugi jelas | RPT-11 ada tapi belum P&L ramah Owner | Tinggi | Tambah margin/perbandingan. |
| G-05 | Arus Kas | Tidak ada | **Kritis** | Butuh keputusan definisi kas. |
| G-06 | Laporan keuangan terpadu | 14 laporan campur operasional/teknis | Tinggi | Kurasi dan gabung. |
| G-07 | Istilah keuangan konsisten | Ada istilah teknis F-code, amount_applied, actual money | Menengah | UI Owner harus bahasa bisnis sederhana. |
| G-08 | Konsistensi cancelled-order di report dataset | Potensi mismatch RPT detail vs F-04 | Tinggi | Perlu verifikasi sebelum simplifikasi. |

## I. Simplification Proposal

### I.1 Prinsip Simplifikasi

1. **Sederhanakan tampilan, bukan integritas data.** Jangan hapus tabel/audit/validasi yang mencegah salah hitung.
2. **Menu Owner hanya 6.** Modul teknis (attempts, audit, region, customer mapping, logistics) pindah ke area Admin/Internal atau disembunyikan.
3. **Satu angka satu arti.** Label UI harus "Pendapatan Diakui", "Uang Masuk", "Piutang", "Pengeluaran", "Laba/Rugi", "Kas Keluar".
4. **Default sedikit, detail tersedia saat dibutuhkan.** Dashboard tampilkan 5-8 kartu, bukan 95 KPI.

### I.2 Usulan Struktur Menu Final

| Menu | Isi utama | Sumber data | KPI/komponen yang dipakai |
|---|---|---|---|
| Dashboard Keuangan | Kartu ringkas + tren periode | KPI/report service baru | F-04, F-05, F-11, F-12, F-13, F-14, F-09 |
| Pendapatan | Tabel transaksi pendapatan, ringkasan periode, per layanan, per metode, lunas/belum lunas | payments/orders/details/refunds | F-03/F-04/F-07/F-09/F-10, RPT-01/02/07 yang disederhanakan |
| Pengeluaran | Daftar pengeluaran, tambah manual, kategori, otomatis/manual, status sederhana | expenses/categories | F-13, F-21 detail, RPT-04 disederhanakan |
| Laba Rugi | P&L sederhana + margin + perbandingan periode | payments/refunds/expenses | F-04,F-11,F-12,F-13,F-14 |
| Arus Kas | Kas masuk, kas keluar, saldo awal/akhir/pergerakan | payments/refunds/expenses + model kas | F-05,F-11,F-13 + definisi saldo kas baru |
| Laporan | Paket laporan keuangan + PDF/XLSX | report/export service | RPT baru/kurasi dari RPT-01,02,04,11 + Arus Kas |

### I.3 Keputusan Keep / Simplify / Merge / Remove

| Area | Keep | Simplify | Merge | Remove dari menu Owner |
|---|---|---|---|---|
| Dashboard | Period filter, metric cards, tren | Owner dashboard jadi Dashboard Keuangan | Dashboard operasional/courier ke modul terpisah | Home BI V2, KPI catalog besar |
| KPI | F-04,F-05,F-09,F-11,F-12,F-13,F-14 | F-03,F-07 | F-01,F-02,F-06,F-10,F-15,F-21,F-22,R-* | O-*,C-*,L-*,D-* mayoritas,S-* detail,QD-* dari UI Owner |
| Laporan | RPT-11 sebagai dasar Laba Rugi, RPT-04 sebagai dasar Pengeluaran | RPT-01,02,07 | RPT-03,05,06,14 | RPT-08,09,10,12,13 |
| Modul | Expenses, export, permission | Payments/refunds jadi ringkasan keuangan | Attempts/refund detail ke drilldown internal | Customers, regions, audit, logistics dari navigasi BI Owner |
| Backend integrity | amount_applied, refund model, expense status history, void/audit, idempotency | API response shape untuk UI baru | - | Tidak ada penghapusan data historis |

## J. Risks & Required Owner Decisions

### J.1 Risiko

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Menyederhanakan UI tanpa menyepakati definisi kas | Arus Kas salah/tidak dipercaya | Tetapkan definisi kas sebelum implementasi. |
| Menghapus akses ke modul teknis yang masih dipakai Admin | Operasional terganggu | Sembunyikan dari menu Owner, pertahankan route/permission Admin internal. |
| Inkonsistensi cancelled-order pada RPT dataset | Angka keuangan salah | Validasi FL-01 dengan test case sebelum redesign. |
| Data historis amount_applied/customer belum matang | KPI/pendapatan historis tidak final | Tandai status data, jangan klaim final. |
| Over-simplification menghilangkan jejak audit | Sulit investigasi sengketa pembayaran/refund | Pertahankan audit trail di backend dan Admin internal. |

### J.2 Keputusan Owner yang Dibutuhkan

| ID | Keputusan | Opsi/Rekomendasi | Dampak |
|---|---|---|---|
| OD-01 | Definisi "Pendapatan" di UI Owner | **Rekomendasi:** gunakan "Pendapatan Diakui" = F-12 atau F-04? Perlu tegas: gross diterima vs setelah refund. | Menentukan label Dashboard/Laba Rugi. |
| OD-02 | Definisi Arus Kas | Apakah kas masuk = F-05 (amount_received berhasil)? Kas keluar = refund dibayarkan + pengeluaran berlaku? Apakah perlu saldo awal kas manual? | Tanpa ini Arus Kas tidak bisa dibangun jujur. |
| OD-03 | Perlakuan pembayaran pesanan batal pada laporan penerimaan | Ikuti F-04 (exclude cancelled) atau tampilkan terpisah? | Menyelesaikan FL-01. |
| OD-04 | Apakah piutang ditampilkan di Dashboard Keuangan | **Rekomendasi:** ya, sebagai kartu terpisah "Piutang Belum Dibayar". | Memengaruhi dashboard. |
| OD-05 | Modul non-keuangan BI V2 | Sembunyikan dari Owner saja, atau hapus total dari produk? **Rekomendasi:** sembunyikan dari Owner, pertahankan Admin/Internal bila masih dipakai. | Memengaruhi scope refactor. |
| OD-06 | Laba Rugi menampilkan margin | **Rekomendasi:** ya, margin sederhana = Laba/Rugi ÷ Pendapatan Diakui. | Tampilan P&L. |
| OD-07 | Perbandingan periode default | Harian/mingguan/bulanan/tahunan; default bulanan untuk Owner? | UX dashboard/laporan. |
| OD-08 | Pengeluaran otomatis/manual di UI | Apakah Owner tetap bisa input manual dan melihat otomatis? **Rekomendasi:** ya, dengan label jelas. | Menu Pengeluaran. |

## K. Implementation Roadmap (Setelah Audit Disetujui)

| Fase | Tujuan | Ruang lingkup | Prasyarat | Risiko |
|---|---|---|---|---|
| F0 - Keputusan Owner | Kunci definisi keuangan | OD-01..OD-08, validasi FL-01 | Audit disetujui | Tanpa ini implementasi bisa salah arah |
| F1 - Desain IA & Kontrak Keuangan | Finalkan 6 menu, label, rumus, API kontrak | Wireframe sederhana, glossary istilah, mapping KPI/report baru | F0 | Salah definisi |
| F2 - Backend Financial Summary | Sediakan endpoint ringkas keuangan | Dashboard Keuangan, Pendapatan, Pengeluaran, Laba Rugi; perbaiki FL-01 | F1 | Regresi perhitungan |
| F3 - Arus Kas | Bangun model kas sederhana | Definisi saldo awal/akhir, kas masuk/keluar, rekonsiliasi | F1, OD-02 | Model kas terlalu kompleks/salah |
| F4 - Frontend Simplification | Ubah navigasi ke 6 menu | Sidebar, route, dashboard, 4 menu keuangan, laporan | F2/F3 | UX regresi, permission bocor |
| F5 - Audit Internal & Cleanup | Pindahkan modul teknis | Attempts/audit/regions/customers/logistics ke Admin internal | F4 | Hilangnya alat investigasi |
| F6 - UAT & Regression | Validasi angka dan akses | Test perhitungan, role permission, export, drilldown | F2-F5 | Data historis belum final |

## Lampiran 1. Inventaris File Bukti Utama

- Backend BI V2: `backend/app/Http/Controllers/Api/V2/*`, `backend/app/Services/V2/*`, `backend/routes/api/v2/*.php`
- KPI: `backend/app/Services/V2/Kpi/KpiDefinitions.php`, `KpiService.php`, `KpiSnapshot.php`, `KpiScopeService.php`
- Laporan: `backend/app/Services/V2/Report/ReportDefinitionCatalog.php`, `ReportDataset.php`, `ReportService.php`, `ReportKpiBridge.php`, `ExportService.php`
- Frontend BI V2: `dashboard/src/views/BI/V2/**`, `dashboard/src/components/main/bi/v2/**`, `dashboard/src/services/bi-v2.ts`, `dashboard/src/stores/biV2.ts`, `dashboard/src/types/bi-v2.ts`, `dashboard/src/router/index.ts`, `dashboard/src/components/layout/app-layout/sidebar/data.ts`
- Migrasi BI V2: `backend/database/migrations/2026_11_29_000001_*` sampai `000008_*`, payment integrity migration `2026_11_27_121256_*`
- Dokumen: `docs/bi/BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`, `BI_KPI_METADATA_AUDIT.md`, `BI_V2_FINAL_REPORT.md`, `BI_UAT_RESULT.md`, `BI_V2_INTERNAL_CONTRACT.md`

## Lampiran 2. Batasan Audit

- Audit ini **read-only** dan berbasis inspeksi kode/dokumen yang tersedia di workspace.
- Audit ini **tidak menjalankan ulang** PHPUnit/build/UAT karena instruksi melarang proses yang berpotensi mengubah environment; status test/UAT dikutip dari dokumen dan kode yang ada.
- Temuan FL-01 ditandai sebagai **risiko yang perlu verifikasi uji** karena ada perbedaan pola filter antara dataset laporan dan KPI F-04; perlu test case spesifik sebelum perubahan implementasi.
- Dokumen ini adalah usulan audit/simplifikasi. **Tidak ada persetujuan implementasi** yang diberikan oleh dokumen ini.
