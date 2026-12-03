# ROADMAP IMPLEMENTASI BI PEMUDA LAUNDRY
## Berdasarkan Keputusan dan Spesifikasi Kebutuhan BI v1.0

| Informasi | Detail |
|---|---|
| Dokumen | BI Implementation Roadmap — Decision Spec v1.0 |
| Versi | 1.0-draft |
| Tanggal | 2 Desember 2026 |
| Status | **Draft — menunggu persetujuan Owner sebelum implementasi dimulai** |
| Acuan utama | `docs/bi/BI_DECISION_AND_REQUIREMENTS_SPEC_v1.0.md` |
| Acuan gap | Laporan Tahap 1+2 (percakapan analisis, 2 Desember 2026) |
| Dokumen terkait | `BI_FINANCIAL_REDESIGN_SPECIFICATION.md`, `BI_IMPLEMENTATION_PLAN.md`, `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md`, `BI_V2_*`, `PHASE1_FOUNDATION_IMPLEMENTATION.md` |
| Sifat | Roadmap teknis. Tidak mengubah kode, migration, route, konfigurasi, atau database. |

> **Keterangan:** Dokumen ini menyusun urutan implementasi berdasarkan keputusan Owner yang sudah disetujui (A1–A8, prinsip keuangan, 6 menu, A8). Dokumen ini **tidak** menetapkan OP-01 (tanggal cutover) dan OP-02 (saldo awal aktual). Dokumen existing tidak ditimpa.

---

## 1. Tujuan Roadmap

Roadmap ini menerjemahkan spec v1.0 menjadi urutan kerja yang dapat dieksekusi, dengan memastikan:

- Fondasi Phase 1 yang sudah ada dipertahankan dan dilanjutkan.
- Konflik semantik BI V2 lama diselesaikan sesuai keputusan Owner terbaru.
- Seluruh 6 menu Owner dan A1–A8 memiliki pekerjaan implementasi yang terpetakan.
- Pekerjaan yang bisa memakai data pengujian dipisahkan dari pekerjaan yang benar-benar membutuhkan OP-01/OP-02.
- Tidak ada double-write, double-counting, atau perubahan data historis tanpa prosedur yang disetujui.

## 2. Baseline yang Dipertahankan (Phase 1)

Fondasi berikut **dipertahankan** dan menjadi dasar, bukan dianggap selesai sebagai BI penuh:

| Fondasi | Bukti saat ini | Status roadmap |
|---|---|---|
| Cash accounts dinamis | `cash_accounts`, `CashAccountService/Controller/Resource` | Dipakai dan diperluas. |
| Opening balance owner-only, per akun, effective date, audit, koreksi preserving history, no auto-zero | `cash_account_opening_balances`, `OpeningBalanceService` | Dipakai; nilai aktual menunggu OP-02. |
| Cash ledger terpusat + idempotensi + validasi akun aktif | `cash_ledger_entries`, `CashLedgerService` | Dipakai sebagai buku mutasi kas; diperluas untuk source events baru. |
| Transfer dua sisi netral total kas | `cash_transfers`, `CashTransferService` | Dipakai. |
| Cash receipts + kategori kas masuk (termasuk Modal Owner, Pinjaman, DP, Pembayaran, Penerimaan lain) | `cash_receipts`, `finance_categories`, `CashReceiptService` | Dipakai; integrasi DP liability ditambah. |
| Expense payments parsial, `paid_at` aktual, idempotent, audit | `expense_payments`, `ExpensePaymentService`, migration extend `pengeluaran` | Dipakai; dipisahkan dari approval/pengakuan beban. |
| Permission names Phase 1 | migration `2026_12_01_000003_add_bi_phase1_finance_permissions.php` | Nama dipertahankan; assignment/policy disesuaikan untuk A8. |
| Audit trail service | `BiAuditService`, `bi_audit_trails` | Dipakai; distandarisasi metadata audit. |

**Larangan baseline:** tidak menghapus/mengganti tabel/service Phase 1 tanpa migrasi kompatibel; tidak menulis ulang ledger dengan jalur ganda; tidak menganggap integrasi order/payment/refund ke BI baru sudah selesai.

## 3. Prinsip Eksekusi

1. **Satu sumber kebenaran finansial baru.** Perhitungan BI baru melalui service/domain kalkulasi terpusat; UI tidak menghitung aturan bisnis.
2. **Idempotent by design.** Semua event finansial yang dapat diputar ulang harus memiliki idempotency/dedup key (`source_type`, `source_id`, `event_type`, atau key bisnis yang setara).
3. **No double-write.** Selama transisi, event operasional tidak boleh menulis dua angka final yang sama ke dua sistem pelaporan. Gunakan adapter/read model atau bridge yang eksplisit.
4. **No double-counting.** Revenue, refund, expense, cash-in, cash-out, transfer, DP, dan adjustment harus memiliki aturan inklusi/eksklusi tunggal.
5. **No silent fix.** Selisih data ditampilkan sebagai anomali/data quality issue; koreksi melalui prosedur audit/adjustment.
6. **Backend-enforced authorization.** Permission dicek di route/policy/service; frontend hanya menyembunyikan.
7. **Audit wajib untuk tindakan sensitif.** Saldo awal, koreksi, adjustment, approval, export sensitif, rekonsiliasi, perubahan threshold/target/anggaran.
8. **Test data first, real cutover last.** Logika dapat diuji dengan data uji/simulasi; OP-01/OP-02 hanya untuk aktivasi operasional nyata.

## 4. Resolusi Konflik Semantik (Wajib Sebelum Implementasi Fitur)

| Konflik | Keputusan Owner v1.0 | Tindakan roadmap | Artefak terdampak |
|---|---|---|---|
| Revenue basis BI V2 lama = `amount_applied` | §5.1: Pendapatan Jasa diakui saat pesanan `selesai`, nilai final setelah diskon. | Buat `RevenueRecognitionService`/kalkulasi accrual baru; tandai KPI/report BI V2 lama sebagai legacy/compatibility, jangan campur ke 6 menu baru. | `BI_V2_INTERNAL_CONTRACT.md` (referensi lama), KPI/report V2, dashboard finance. |
| Net revenue/refund | §5.2: Refund mengurangi Pendapatan Bersih hanya saat refund dibayar; `paid_at`. Refund disetujui belum dibayar = kewajiban refund. | Pisahkan `refund_approved_liability` dan `refund_paid_cash_out`; P&L pakai refund dibayar; Arus Kas pakai kas keluar refund dibayar. | Refund service/model/report. |
| DP sebelum selesai | §5.5: DP pesanan belum selesai = kewajiban Uang Muka Pelanggan, bukan pendapatan jasa. | Tambah liability ledger/advance allocation; saat selesai alokasikan ke pendapatan/piutang; saat batal/refund ikuti transaksi aktual. | Cash receipt, order/payment integration, P&L, cash flow, receivable. |
| Pengeluaran beban vs kas keluar | §5.3: Beban saat biaya valid terjadi; kas keluar saat dibayar. | Pisahkan expense accrual (P&L) dan expense payment (Arus Kas); pembayaran parsial tidak membuat beban baru. | `pengeluaran`, `expense_payments`, reports. |
| A8 akses Admin | §6 A8: semua Admin boleh melihat seluruh laporan keuangan; aksi butuh permission granular. | Buat policy assignment: Admin mendapat `bi.finance.dashboard.view`, `bi.finance.reports.view`, `bi.finance.transactions.view` (atau setara yang disetujui implementasi) tanpa aksi finansial. Owner tetap full. | Permission migration/seeder/policy tests. |
| Menu Owner | §4: 6 menu wajib saat BI resmi digunakan. | Bangun navigasi baru BI v1; BI V2 lama diberi label/route legacy dan tidak menjadi default Owner setelah cutover fitur tervalidasi. | Dashboard router/sidebar/views. |
| Legacy permission names | `finance.view/manage` vs `bi.finance.*`. | Buat compatibility map read-only; tidak memberi akses implisit baru. Semua endpoint BI baru pakai `bi.finance.*`/`bi.*`. | Routes, policies, tests. |

## 5. Peta Cakupan: 6 Menu Owner & A1–A8

| Cakupan | Fase utama | Backend | Frontend | DB | Integrasi | Permission/Audit | Testing |
|---|---:|---|---|---|---|---|---|
| Dashboard Keuangan | P3 | KPI summary API, trend, attention items | Dashboard page + cards/charts/filter | Read model/view/query indexes | Order/payment/refund/expense/cash/alert | `bi.finance.dashboard.view` | Unit KPI, feature API, UI smoke, permission |
| Pendapatan | P3 | Revenue recognition, refund paid, net revenue, DP allocation summary | Revenue page, drilldown | Revenue events/read model, adjustment refs | Orders selesai, refunds paid, DP | view + export + audit drilldown | Accrual/refund/DP cases |
| Pengeluaran | P3/P4 | Expense accrual, payment status, approval status, category | Expense page, filters, approval actions | expense/budget/approval tables | pengeluaran, expense payments, cash out | `cash_out.create`, `expense_payment.manage`, approval perms | Accrual vs cash, partial, approval |
| Laba Rugi | P3 | P&L aggregation service | P&L page/table/trend | Read model/query | Revenue net, expenses, adjustments | `bi.finance.reports.view` | Margin N/A, period compare |
| Arus Kas | P3 | Cash flow aggregator from ledger | Cash flow page, account filter, mutation drilldown | ledger/opening/transfer/receipt/payment/refund cash | cash ledger, opening, transfer, refund paid, expense payment | view + transfer/cash_in perms | Saldo formula, transfer neutral |
| Laporan | P3/P5/P6 | Report definitions, drilldown, export, summaries | Report center, export, summary history | report runs/snapshots/exports metadata | semua domain | `bi.finance.reports.view`, `bi.export` | export parity, drilldown parity |
| A1 Budgeting | P4 | Budget CRUD, realization calc, threshold warning | Budget page/config/history | `finance_budgets`, `finance_budget_revisions` | expense categories, expense accrual | manage + audit | over-budget tx allowed, realization |
| A2 Target | P4 | Target CRUD, realization, progress warning | Target page/config/trend | `finance_targets`, revisions | revenue/P&L metrics | owner manage + audit | target vs realization |
| A3 Financial Alerts | P5 | Rule engine, scheduler/event triggers, notification center | Alert center, badge, read/unread | `finance_alert_rules`, `finance_alerts`, `finance_alert_events` | saldo, budget, piutang, refund, anomaly, reconciliation, target | view/manage thresholds + audit | trigger, dedup, escalation |
| A4 Rekonsiliasi | P4 | Reconciliation sessions, diff, resolution workflow | Reconciliation page/form/history | `cash_reconciliations`, items, attachments refs | cash accounts, ledger balances | manage/reconcile + audit | no auto-adjust, diff tracking |
| A5 Persetujuan Pengeluaran | P4 | Submission/approval state machine | Approval inbox/detail/action | `expense_approval_requests`, events | pengeluaran, categories, users, notifications | submit/approve/reject + no self-approve | threshold/sensitive, no cash effect |
| A6 Performa Layanan | P5 | Service performance aggregator | Service performance report/page | read model/query indexes | orders, detail_pesanan, layanan, cancellations | view/export | volume/revenue/trend/cancel |
| A7 Ringkasan Berkala | P5 | Summary generator/scheduler, snapshot | Summary inbox/detail/schedule | `finance_report_summaries`, runs | all BI reports/KPI | view/manage schedule + audit | scheduled/manual, incomplete marker |
| A8 Hak akses Admin | P1/P6 | Policy/permission assignment, endpoint guards | Menu/aksi sesuai permission | permission sync/migration | all BI endpoints | backend checks + tests | Admin view all, no action without perm |

## 6. Urutan Implementasi yang Direkomendasikan

### Fase P0 — Governance & Contract Alignment (Dokumentasi/Desain Teknis, tanpa kode)

**Tujuan:** mengunci kontrak implementasi agar tidak mewarisi konflik BI V2 lama.

**Pekerjaan:**
- **Dokumen/arsitektur:** buat ADR/contract note untuk: accrual revenue on selesai, net revenue with refund paid, DP liability, expense accrual vs cash, cash flow formula, delta adjustment, A8 permission assignment, legacy BI V2 compatibility.
- **Data contract:** definisikan canonical event names, idempotency keys, source refs, audit payload minimum.
- **Compatibility map:** tetapkan status BI V2 endpoints/reports/KPI lama: `legacy-readonly`, `compatibility`, `replaced`, `forbidden for new BI`.
- **Permission map:** petakan permission spec v1.0 ke role default (Owner full; Admin view all reports; action granular; Karyawan/Kurir no finance).
- **Test strategy:** tentukan test DB isolated, fixture dataset, golden-case financial scenarios.

**Dependensi:** spec v1.0 + gap report.  
**Dapat berjalan dengan data uji:** Ya (desain).  
**Butuh OP-01/OP-02:** Tidak.

**Risiko teknis:**
- Tim melanjutkan implementasi BI V2 lama karena endpoint sudah ada.
- Definisi “biaya valid terjadi” untuk pengeluaran belum diterjemahkan ke field/status operasional.

**Definition of Done (DoD):**
- Ada dokumen kontrak teknis yang disetujui Owner/maintainer.
- Ada tabel mapping BI V2 lama -> keputusan baru.
- Ada daftar event finansial dan idempotency key.
- Tidak ada kode produksi berubah.

### Fase P1 — Security, Permission, Audit, and Domain Guardrails

**Tujuan:** menyiapkan guardrail agar implementasi berikutnya tidak melanggar A8/audit/prinsip akses.

**Database:**
- Migration/seed additive untuk assignment A8 view permissions ke Admin (tanpa aksi finansial). Jangan hapus permission existing yang masih dipakai.
- Jika perlu, tabel `finance_audit_metadata` atau standarisasi kolom audit pada tabel domain baru; utamakan perluasan `bi_audit_trails` secara backward-compatible.

**Backend:**
- Policy/service authorization terpusat untuk `bi.finance.*`, `bi.export`, `bi.audit.view`, `bi.finance.legacy.view`.
- Middleware/guard pada semua endpoint BI baru.
- Audit helper yang mewajibkan before/after, reason, source ref, approval status/result untuk aksi sensitif.

**Frontend:**
- Guard menu/route/action berdasarkan permission dari backend capability response.
- Tampilkan status read-only untuk Admin tanpa permission aksi.

**Integrasi:**
- Peta kompatibilitas `finance.view/manage` lama -> tidak auto-grant ke BI baru.

**Permission/Audit:**
- Uji A8: Admin bisa view semua laporan keuangan; Admin tanpa action permission mendapat 403 pada aksi.
- Uji Owner full access.
- Uji Karyawan/Kurir ditolak.

**Testing:**
- Feature tests policy matrix.
- Regression tests route existing.

**Dependensi:** P0.  
**Dapat berjalan dengan data uji:** Ya.  
**Butuh OP-01/OP-02:** Tidak.

**Risiko teknis:**
- Memberi permission view terlalu luas sampai endpoint aksi ikut terbuka.
- Cache permission Spatie tidak di-reset di test/migration.

**DoD:**
- Semua endpoint BI baru memiliki backend permission check.
- Admin view-all finance reports lulus test.
- Admin action tanpa permission ditolak.
- Audit trail dapat merekam aksi sensitif dengan metadata minimum.

### Fase P2 — Financial Domain Core (Accrual, DP, Piutang, Refund Liability, Cash Flow)

**Tujuan:** membangun mesin perhitungan keuangan yang benar sebelum UI/menu final.

**Database (additive):**
- `finance_revenue_events` atau read model accrual (source: order selesai; amount final after discount; period; correction refs).
- `customer_advance_ledgers` / `finance_customer_advances` untuk DP kewajiban.
- `finance_receivables` atau kalkulasi terpusat berbasis order selesai + payments applied + adjustments.
- `refund_liabilities`/status tracking atau perluasan refund model untuk kewajiban disetujui-belum-dibayar.
- `finance_adjustments` (delta adjustment, periode asal, periode koreksi, before/after/delta, reason, actor, approval, source refs).
- Index untuk tanggal selesai, paid_at, occurred_at, status, account, category, source refs.

**Backend:**
- `RevenueRecognitionService`: recognize on `selesai`, final after discount; exclude canceled/non-final as per rules.
- `RefundFinanceService`: paid refund reduces net revenue; approved unpaid = liability; paid creates cash out impact.
- `CustomerAdvanceService`: DP before selesai = liability; allocate on selesai; handle cancel/refund actual.
- `ReceivableService`: receivable after selesai; aging 0–7/8–30/>30 from selesai date.
- `CashFlowService`: Saldo Awal + Kas Masuk - Kas Keluar + Transfer Masuk - Transfer Keluar; modal/pinjaman not revenue.
- `AdjustmentService`: delta adjustment, period correction, no rewrite of source period.
- `FinancialAnomalyService`: flag inconsistencies, do not auto-fix.

**Integrasi:**
- Hook/event dari order completion, payment verified/received, refund approved/paid, expense valid/paid, transfer, opening balance, adjustment.
- Semua hook idempotent dan memakai transaction boundary.
- Jangan double-write ke KPI BI V2 lama; buat adapter read-only jika perlu untuk transisi.

**Permission/Audit:**
- Adjustment submit/approve sesuai §7.2.
- Semua posting/adjustment punya audit trail.

**Testing:**
- Unit tests: semua rumus §5.1–§5.10.
- Feature tests: order selesai, DP, refund approved vs paid, partial expense payment, transfer, modal/pinjaman, delta correction.
- Idempotency tests: replay event tidak menggandakan angka.
- Reconciliation tests: ledger balance = formula.

**Dependensi:** P1.  
**Dapat berjalan dengan data uji:** Ya, penuh dengan fixture.  
**Butuh OP-01/OP-02:** Tidak untuk logika; OP-02 dibutuhkan untuk saldo awal aktual operasional, OP-01 untuk cutover historis.

**Risiko teknis:**
- Sumber waktu `selesai` tidak konsisten (`tanggal_selesai`, `completed_at`, riwayat status).
- Data historis pembayaran/refund/DP ambigu.
- Double-counting antara cash receipt manual, payment order, dan advance allocation.

**DoD:**
- Semua rumus §5 lulus unit/feature test.
- Replay event idempotent.
- Tidak ada double-write ke laporan final baru.
- Anomali tercatat, tidak auto-fix.

### Fase P3 — 6 Menu Owner (MVP Keuangan Inti)

**Tujuan:** menghadirkan 6 menu Owner yang terintegrasi pada data uji/staging.

**Backend API (v2 finance/BI namespace baru atau perluasan terkontrol):**
- `/dashboard` keuangan: KPI ringkas, tren, perhatian, saldo kas, piutang, laba, target ringkas.
- `/revenue`: Pendapatan Jasa, Refund Dibayar, Pendapatan Bersih, rincian periode, drilldown.
- `/expenses`: beban usaha, status bayar, kategori, bukti, drilldown; pisahkan beban vs kas keluar.
- `/profit-loss`: Pendapatan Bersih, Beban Usaha, Laba Bersih, margin N/A.
- `/cash-flow`: saldo awal, kas masuk, kas keluar, transfer masuk/keluar, saldo akhir, mutasi.
- `/reports`: pusat laporan, filter periode, drilldown, export.

**Frontend:**
- Navigasi Owner baru 6 menu. BI V2 lama tidak dijadikan default menu Owner baru.
- Komponen filter periode konsisten, drilldown, empty/loading/error/data-quality states.
- Tampilan badge “data belum lengkap / belum direkonsiliasi / belum final cutover”.

**Database:**
- Materialized/read-model tables atau query terindeks jika perlu; hindari kalkulasi berat ad-hoc di UI.

**Integrasi:**
- Semua menu baca dari kalkulasi/domain P2.
- Export memakai query/service yang sama dengan layar.

**Permission/Audit:**
- `bi.finance.dashboard.view`, `bi.finance.reports.view`, `bi.finance.transactions.view`, `bi.export`.
- A8: Admin bisa view semua; aksi export/tindakan lain tetap permission-based.

**Testing:**
- Feature tests endpoint per menu.
- Snapshot/parity tests: layar = drilldown = export.
- Frontend smoke/e2e untuk 6 menu.
- Permission tests A8.

**Dependensi:** P1, P2.  
**Dapat berjalan dengan data uji:** Ya.  
**Butuh OP-01/OP-02:** Tidak untuk uji; OP-02 diperlukan sebelum saldo akhir operasional diklaim final.

**Risiko teknis:**
- UI mengambil data dari endpoint BI V2 lama yang semantiknya berbeda.
- Performa query agregasi pada data besar.

**DoD:**
- 6 menu tersedia di staging/test.
- Angka antar menu konsisten untuk dataset uji.
- Drilldown/export sama dengan ringkasan.
- A8 lulus untuk view reports.

### Fase P4 — Kontrol Keuangan: A1, A2, A4, A5

**Tujuan:** menambahkan kontrol operasional keuangan.

**A1 Budgeting**
- DB: `finance_budgets`, `finance_budget_revisions`, optional `finance_budget_alert_thresholds`.
- Backend: CRUD anggaran bulanan per kategori, realisasi otomatis dari beban/pengeluaran valid, warning near/over limit, riwayat/audit.
- Frontend: halaman anggaran, progress bar, riwayat.
- Rule: anggaran tidak memblokir transaksi.

**A2 Target**
- DB: `finance_targets`, revisions.
- Backend: target bulanan Pendapatan Jasa, Pendapatan Bersih, Laba Bersih; realisasi otomatis; % capaian; tren; warning behind pace.
- Frontend: konfigurasi Owner, grafik tren, status capaian.
- Rule: target tidak mengubah transaksi/harga/anggaran.

**A4 Rekonsiliasi**
- DB: `cash_reconciliations`, `cash_reconciliation_items`, attachment refs.
- Backend: sesi rekonsiliasi per akun/scope, input saldo aktual, selisih, status, bukti, catatan, penyelesaian lewat prosedur koreksi/adjustment yang diaudit.
- Frontend: form rekonsiliasi, riwayat, detail selisih.
- Rule: selisih tidak auto-adjust saldo sistem.

**A5 Persetujuan Pengeluaran**
- DB: `expense_approval_requests`, `expense_approval_events`, threshold/config.
- Backend: submit, approve, reject, request revision; threshold nominal; kategori sensitif; no self-approve; approval != cash reduction.
- Frontend: inbox pengajuan, detail bukti, aksi Owner/Admin berwenang.
- Integrasi: expense payment hanya setelah kebijakan pembayaran terpenuhi; kas keluar hanya saat paid.

**Dependensi:** P1–P3.  
**Dapat berjalan dengan data uji:** Ya.  
**Butuh OP-01/OP-02:** Tidak.

**Risiko teknis:**
- Approval flow bercampur dengan expense payment flow.
- Budget realization memakai basis kas, bukan beban (harus sesuai definisi laporan yang dipilih dan dinyatakan jelas).

**DoD:**
- A1/A2/A4/A5 memiliki CRUD/flow, audit, permission, test.
- Anggaran terlampaui tidak memblokir transaksi.
- Rekonsiliasi tidak mengubah saldo otomatis.
- Approval tidak mengurangi kas.

### Fase P5 — Intelligence & Monitoring: A3, A6, A7

**Tujuan:** melengkapi monitoring, analisis layanan, dan ringkasan berkala.

**A3 Financial Alerts**
- DB: `finance_alert_rules`, `finance_alerts`, `finance_alert_reads`, escalation/audit.
- Backend: rule evaluator untuk saldo kas rendah, budget near/over, piutang aging, refund approved unpaid, unusual expense, target behind pace, reconciliation diff, incomplete/problem transaction.
- Frontend: notification center, filter prioritas/kategori, read/unread, link ke sumber.
- Rule: alert tidak melakukan tindakan finansial otomatis.

**A6 Performa Layanan**
- Backend: agregasi volume, pendapatan, tren, perbandingan, AOV, kg, populer, pembatalan per layanan.
- Frontend: report/page dengan filter periode dan perbandingan.
- Rule: profit per layanan belum ditampilkan sebagai angka final sebelum dasar biaya langsung/alokasi valid.

**A7 Ringkasan Berkala**
- DB: `finance_summary_runs`, `finance_summary_snapshots`, delivery/read markers.
- Backend: generator harian/mingguan/bulanan/custom; scheduler; marker incomplete/unreconciled.
- Frontend: pusat ringkasan di dashboard BI; riwayat; notifikasi in-app.
- Channel eksternal (email/Telegram/WA) bukan syarat rilis awal.

**Dependensi:** P2–P4.  
**Dapat berjalan dengan data uji:** Ya.  
**Butuh OP-01/OP-02:** Tidak, kecuali ringkasan operasional final pasca-cutover.

**Risiko teknis:**
- Alert spam/duplikat.
- Scheduler menghasilkan ringkasan dari data belum final.
- Definisi “pengeluaran tidak biasa” ambigu.

**DoD:**
- Alert rules dapat dikonfigurasi, dedup, audit, read/unread.
- Laporan performa layanan akurat untuk metrik volume/revenue/trend.
- Ringkasan tersimpan, dapat dibuka ulang, dan menandai data incomplete/unreconciled.

### Fase P6 — Legacy Transition, Data Quality, Cutover Readiness, UAT

**Tujuan:** menyiapkan rilis aman tanpa merusak data historis.

**Pekerjaan:**
- **Legacy bridge:** petakan BI V2 lama ke status legacy; route/menu lama diberi tanda dan permission `bi.finance.legacy.view` sesuai kebijakan.
- **No double-write gate:** pastikan event operasional hanya menghasilkan satu sumber kebenaran finansial baru; laporan lama tidak dihitung ulang diam-diam dari jalur ganda.
- **Data quality dashboard/report:** anomali, missing refs, unpaid refund liability, DP tidak teralokasi, pengeluaran belum terverifikasi, selisih rekonsiliasi.
- **Backfill/reconciliation procedure:** hanya jika disetujui Owner; dry-run, bukti, rollback, audit. Tidak mengubah historis tanpa prosedur.
- **Cutover checklist:** OP-01 dan OP-02 wajib diisi Owner sebelum go-live operasional.
- **UAT:** skenario end-to-end seluruh 6 menu + A1–A8 + permission + audit.

**Dependensi:** P1–P5.  
**Dapat berjalan dengan data uji:** Sebagian besar Ya.  
**Butuh OP-01/OP-02:** **Ya untuk aktivasi operasional final.**

**Risiko teknis:**
- User melihat angka berbeda antara BI legacy dan BI baru.
- Cutover dilakukan sebelum saldo awal/reconciliation siap.
- Backfill historis merusak jejak audit.

**DoD:**
- Tidak ada double-write/double-counting pada uji integrasi.
- Legacy view dibatasi sesuai policy.
- OP-01/OP-02 terdokumentasi sebagai blocker go-live, bukan diisi otomatis.
- UAT Owner lulus.
- Go-live checklist §11 spec v1.0 terpenuhi.

## 7. Ketergantungan Antarmodul

| Modul | Bergantung pada | Alasan |
|---|---|---|
| Permission/A8 | P0 contract | A8 mengubah assignment view Admin. |
| Revenue recognition | Order selesai, discount final, audit, idempotency | §5.1. |
| DP liability | Cash receipt/payment, order selesai/batal/refund | §5.5. |
| Receivable aging | Revenue recognition, payment allocation, selesai date | §5.6. |
| Refund net revenue & liability | Refund approval/paid events, paid_at | §5.2. |
| Expense accrual vs cash | Pengeluaran valid, expense payments, approval flow | §5.3, A5. |
| P&L | Revenue net, expense accrual, adjustments | §5.4. |
| Cash flow | Opening balance, ledger, receipts, expense payments, refund paid, transfers | §5.7. |
| Delta adjustment | P&L, receivable, cash impact, audit, approval | §5.9. |
| Budgeting A1 | Expense categories, expense accrual/cash policy | A1. |
| Targets A2 | Revenue net, P&L | A2. |
| Reconciliation A4 | Cash accounts, ledger, opening balance | A4. |
| Approval A5 | Expense model, categories, user/roles, notifications | A5. |
| Alerts A3 | Cash flow, budget, target, receivable, refund, reconciliation, anomaly | A3. |
| Service performance A6 | Order/detail layanan/cancellation data | A6. |
| Summaries A7 | Semua KPI/report, alert/data quality flags | A7. |
| Cutover | Semua fase + OP-01 + OP-02 | §11.5. |

## 8. Pekerjaan yang Bisa Lanjut dengan Data Uji vs Butuh OP-01/OP-02

| Dapat lanjut dengan data uji/simulasi | Butuh OP-01/OP-02 sebelum operasional final |
|---|---|
| Desain kontrak, ADR, mapping legacy. | Tanggal cutover BI resmi (OP-01). |
| Permission A8, audit schema, policy tests. | Aktivasi operasional BI baru pada tanggal efektif. |
| Revenue/refund/DP/receivable/P&L/cash flow engine dengan fixture. | Saldo awal aktual per akun kas (OP-02). |
| 6 menu UI/API dengan dataset uji. | Klaim saldo akhir kas aktual operasional. |
| A1–A8 logic, UI, scheduler, notifications in-app dengan data uji. | Ringkasan/laporan operasional final pasca-cutover. |
| Idempotency, double-write, double-counting, regression tests. | Backfill historis resmi dan verifikasi saldo awal. |
| Legacy compatibility read-only. | Pengalihan navigasi produksi dan penonaktifan legacy per fitur. |

## 9. Strategi Anti Double-Write / Double-Counting / Perubahan Historis

| Risiko | Pencegahan wajib | Verifikasi |
|---|---|---|
| Double-write event ke ledger/report lama dan baru | Satu event finansial menghasilkan satu posting ledger/domain event; adapter read-only untuk legacy. | Integration test replay + row count/idempotency key. |
| Double-counting revenue | Revenue hanya dari order `selesai` final; exclude DP liability before selesai; adjustment lewat delta. | Unit test order selesai/DP/adjustment. |
| Double-counting refund | Refund approved unpaid = liability only; refund paid = cash out + net revenue reducer once by paid_at/refund id. | Test approved vs paid vs void. |
| Double-counting expense | Beban valid dicatat sekali per source; pembayaran parsial hanya cash out; tidak buat beban baru. | Test partial payment, duplicate submission. |
| Transfer dihitung sebagai income/expense | Entry type transfer_in/out terpisah; P&L exclude transfer. | Cash flow vs P&L parity tests. |
| Perubahan historis diam-diam | Koreksi pakai delta adjustment; backfill hanya prosedur disetujui; audit before/after. | Audit log review, migration guard, manual approval gate. |
| Legacy/new report angka berbeda tanpa penjelasan | Label “legacy/compatibility” dan data-quality banner; reconciliation report sebelum cutover. | UAT perbandingan periode uji. |

## 10. Risiko Teknis dan Mitigasi

| Risiko | Dampak | Mitigasi | Fase |
|---|---|---|---|
| Semantik BI V2 lama (`amount_applied`) bercampur dengan accrual baru | Laporan keuangan salah | Namespace/kalkulasi baru, legacy label, parity tests, jangan reuse KPI lama tanpa mapping | P0-P3 |
| Sumber tanggal selesai/order tidak konsisten | Revenue/receivable salah periode | Tetapkan canonical source waktu selesai; audit data quality; test histori | P2 |
| DP/cash receipt manual terintegrasi ganda | Kas masuk/ liability ganda | Idempotency key source_type+source_id+event; reconciliation rules | P2 |
| A8 salah implementasi | Admin bisa aksi finansial atau tidak bisa lihat laporan | Backend policy matrix tests; permission seeding terpisah view/action | P1 |
| Approval pengeluaran mengurangi kas | Arus kas salah | State machine tegas: approval != payment; cash out only on expense payment | P4 |
| Rekonsiliasi auto-adjust | Saldo sistem rusak | Selisih hanya tercatat; penyelesaian lewat adjustment/audit | P4 |
| Alert/scheduler duplikat | Spam/notifikasi salah | Dedup key, cooldown, alert status lifecycle | P5 |
| Performa agregasi 6 menu | Dashboard lambat | Index, read model/materialized summary, pagination drilldown | P3-P6 |
| Backfill historis tanpa bukti | Audit trail rusak | Dry-run, Owner approval, rollback, no auto-fill OP-02 | P6 |

## 11. Kriteria Penerimaan per Fase

| Fase | Kriteria penerimaan |
|---|---|
| P0 | Kontrak semantik, event/idempotency, permission map, legacy map, dan test strategy terdokumentasi; tidak ada perubahan kode. |
| P1 | Backend permission enforcement aktif untuk endpoint baru; A8 view-all Admin lulus; aksi tanpa permission 403; audit metadata minimum tersedia. |
| P2 | Rumus §5.1–§5.10 lulus unit/feature/idempotency/reconciliation tests; tidak ada double-counting pada skenario uji utama. |
| P3 | 6 menu Owner tampil di staging/test; angka ringkasan=drilldown=export; filter periode konsisten; A8 view lulus. |
| P4 | A1–A5 berfungsi sesuai aturan: anggaran tidak blokir transaksi, target tidak ubah transaksi, rekonsiliasi tidak auto-adjust, approval tidak kurangi kas. |
| P5 | A3/A6/A7 berfungsi: alert dedup/read/unread, service performance metrik awal benar, ringkasan terjadwal dan bertanda incomplete/unreconciled bila perlu. |
| P6 | Tidak ada double-write; legacy policy aktif; data quality/backfill procedure siap; OP-01/OP-02 masih pending ditandai jelas; UAT Owner lulus sebelum go-live. |

## 12. Definisi Selesai (Global)

Implementasi BI v1.0 dianggap selesai hanya jika:

1. Semua 6 menu Owner tersedia dan terintegrasi.
2. A1–A8 berfungsi sesuai keputusan Owner.
3. Rumus keuangan §5 lulus test.
4. A8 dan permission granular ditegakkan di backend.
5. Audit trail lengkap untuk aksi sensitif.
6. Tidak ada double-write/double-counting.
7. Export/drilldown/ringkasan konsisten dengan sumber yang sama.
8. OP-01 dan OP-02 diputuskan dan diisi data aktual terverifikasi.
9. Legacy transition dilakukan sesuai §9 spec.
10. Owner menyetujui UAT dan go-live.

---

**Status dokumen:** Draft roadmap, siap ditinjau Owner. Implementasi belum dimulai.