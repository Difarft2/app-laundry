# FINANCE_SIMPLE_SPECIFICATION.md

## Finance Simple Scope - What Must Be Preserved

### Core Principle
Keep simple financial recording for daily laundry operations. Remove BI-specific financial analytics, dashboards, and reporting. Preserve expense recording, payment tracking, and basic financial operations.

### A. Pencatatan Pengeluaran (Expense Recording)

#### 1. Expense Registration
- **Endpoint**: `POST /api/v1/expenses`
- **Controller**: `PengeluaranController@store`
- **Permission**: `finance.manage`
- **Model**: `Pengeluaran`
- **Fields**: 
  - `user_id` - penginput
  - `kategori` - kategori pengeluaran
  - `jumlah` - nominal
  - `deskripsi` - deskripsi/referensi
  - `tanggal` - tanggal pengeluaran
  - `order_id` - opsional: terkait pesanan
  - `category_id` - opsional: kategori ID
- **Status**: ✅ PRESERVE - Core expense recording

#### 2. Expense Listing
- **Endpoint**: `GET /api/v1/expenses`
- **Controller**: `PengeluaranController@index`
- **Permission**: `finance.view`
- **Filters**: 
  - `tanggal_awal`, `tanggal_akhir` - rentang tanggal
  - `kategori` - filter kategori
  - `order_id` - filter terkait pesanan
- **Status**: ✅ PRESERVE - Core expense listing

#### 3. Expense Correction
- **Endpoint**: `PUT /api/v1/expenses/{expense}`
- **Controller**: `PengeluaranController@update`
- **Permission**: `finance.manage`
- **Audit Trail**: 
  - Catat perubahan nilai sebelum/dari
  - Catat user yang melakukan koreksi
  - Catat waktu koreksi
  - Jangan hapus data lama (soft delete or history table)
- **Status**: ✅ PRESERVE - Koreksi dengan audit trail

#### 4. Expense Cancellation
- **Endpoint**: `DELETE /api/v1/expenses/{expense}`
- **Controller**: `PengeluaranController@destroy`
- **Permission**: `finance.manage`
- **Audit Trail**: 
  - Jangan truncate tabel
  - Soft delete atau move ke history
  - Catat alasan pembatalan
  - Maintain referential integrity
- **Status**: ✅ PRESERVE - Pembatalan dengan audit trail

#### 5. Expense Categories
- **Core Categories** (must preserve):
  - Operasional (operational costs)
  - Tenaga Kerja (labor costs)
  - Peralatan (equipment/supplies)
  - Lain-lain (other)
- **BI Categories** (can remove):
  - Analitik khusus BI
  - Target vs actual comparisons
  - BI-specific reporting categories
- **Action**: Keep core categories, remove BI-specific categories from V2

### B. Riwayat Pembayaran (Payment History)

#### 1. Payment Recording
- **Endpoint**: `POST /api/v1/payments`
- **Controller**: `PaymentController@store`
- **Permission**: `payments.create`
- **Model**: `Pembayaran`, `Payment`
- **Fields**:
  - `pesanan_id` - terkait pesanan
  - `jumlah` - nominal pembayaran
  - `jenis_bayar` - DP, lunas, cicilan
  - `metode_pembayaran` - tunai, transfer, dll
  - `bukti_bayar` - bukti transfer/foto
  - `user_id` - pelanggan/user
- **Status**: ✅ PRESERVE - Core payment recording

#### 2. Payment History Listing
- **Endpoint**: `GET /api/v1/payments`
- **Controller**: `PaymentController@index`
- **Permission**: `payments.view`
- **Filters**:
  - `pesanan_id` - filter per order
  - `tanggal_awal`, `tanggal_akhir` - rentang tanggal
  - `jenis_bayar` - filter jenis pembayaran
- **Status**: ✅ PRESERVE - Payment history

#### 3. Payment Status Tracking
- **Status Values**: `belum_bayar`, `dp_dibayar`, `lunas`, `overdue`
- **Backend**: `Pesanan` model status tracking, `Pembayaran` model status
- **Status**: ✅ PRESERVE - Payment status tracking

#### 4. DP (Down Payment) Tracking
- **Fields**: 
  - `dp_dibayar` - nominal DP yang dibayar
  - `sisa_bayar` - sisa pembayaran setelah DP
  - `tanggal_dp` - tanggal DP dibayar
- **Status**: ✅ PRESERVE - DP tracking

#### 5. Pelunasan (Final Payment)
- **Fields**:
  - `lunas` - status lunas penuh
  - `tanggal_lunas` - tanggal pelunasan
  - `sisa_pembayaran` - sisa nominal yang masih harus dibayar
- **Status**: ✅ PRESERVE - Pelunasan tracking

### C. Laporan Operasional Sederhana (Simple Operational Reports)

#### 1. Summary Pendapapan
- **Content**: Total pendapatan, total DP diterima, total sisa bayar
- **Timeframe**: Harian, mingguan, bulanan
- **Backend**: Query from `pesanan` + `pembayaran` tables
- **Status**: ✅ PRESERVE - Simple revenue summary

#### 2. Summary Pengeluaran
- **Content**: Total pengeluaran per kategori, periode
- **Backend**: Query from `pengeluaran` table
- **Status**: ✅ PRESERVE - Simple expense summary

#### 3. Laba Kosar (Basic Profit)
- **Content**: Pendapatan - Pengeluaran = Laba kasar
- **Backend**: Simple subtraction from revenue and expense summaries
- **Status**: ✅ PRESERVE - Basic profit calculation

#### 4. Riwayat Transaksi (Transaction History)
- **Content**: Gabungan pembayaran dan pengeluaran
- **Backend**: Join `pembayaran` + `pengeluaran` tables with `pesanan`
- **Status**: ✅ PRESERVE - Transaction history

### D. What Must NOT Be Preserved (BI-Specific)

#### 1. Finance Target
- **Model**: `FinanceTarget` (V2, `backend/app/Models/V2/FinanceTarget.php`)
- **Purpose**: BI financial targets/goals setting
- **Action**: REMOVE - BI-specific, not needed for operations

#### 2. Finance Budget
- **Model**: `FinanceBudget` (V2, `backend/app/Models/V2/FinanceBudget.php`)
- **Purpose**: BI budget planning and management
- **Action**: REMOVE - BI-specific planning

#### 3. Finance Snapshots
- **Models**: `FinanceSummarySnapshot`, `FinanceSummaryRun`, `FinanceSummaryWindow` (V2)
- **Purpose**: BI periodic financial snapshots
- **Action**: REMOVE - BI reporting cadence

#### 4. Revenue Analytics
- **Services**: BI revenue analytics engines
- **Endpoints**: V2 `/finance/p3/revenue` etc.
- **Action**: REMOVE - BI-specific analytics

#### 5. Profit & Loss Engine
- **Services**: BI P&L calculation engines
- **Endpoints**: V2 `/finance/p3/profit-loss`
- **Action**: REMOVE - BI-specific

#### 6. Cash Flow Engine
- **Services**: BI cash flow analysis
- **Endpoints**: V2 `/finance/p3/cash-flow`
- **Action**: REMOVE - BI-specific

#### 7. KPI Engine (BI Version)
- **Services**: BI-specific KPI calculation
- **Endpoints**: V2 `/api/v2/kpi` with BI scope
- **Action**: REMOVE - Keep only V1 core KPI/dashboard

#### 8. BI Financial Reports
- **Endpoints**: V2 `/finance/p3/reports`, `/finance/p4/*`, `/finance/p5/*`
- **Controllers**: `FinanceReportController` (V2 paths p3-p5)
- **Action**: REMOVE - BI-specific reporting

#### 9. Financial Snapshot Engine
- **Services**: `FinanceSummaryService` (V2 specific methods)
- **Endpoints**: V2 `/finance/summaries/generate`
- **Action**: REMOVE - BI-specific snapshot generation

#### 10. Alert Engine (BI Configuration)
- **Services**: `FinanceAlertController` (V2 rules/acks/dismisses)
- **Endpoints**: V2 `/finance/alerts/rules`, `/finance/alerts/{alert}`
- **Action**: REMOVE - BI-specific alert configuration

#### 11. Service Performance Reporting
- **Services**: `FinanceServicePerformanceController` (V2)
- **Endpoints**: V2 `/finance/p3/service-performance`
- **Action**: REMOVE - BI-specific

#### 12. Cash Account Management (BI)
- **Controllers**: `CashAccountController` (V2)
- **Endpoints**: V2 `/finance/p3/cash-accounts`
- **Action**: REMOVE - BI-specific cash account management

#### 13. Opening Balance (BI Extension)
- **Controllers**: `OpeningBalanceController` (V2)
- **Endpoints**: V2 `/finance/p3/opening-balances`
- **Action**: REMOVE - BI-specific (core opening balance flow already functional per commit 944730d)

#### 14. Transfer Management (BI)
- **Services**: `CashTransferController` (V2)
- **Endpoints**: V2 `/finance/p3/transfers`
- **Action**: REMOVE - BI-specific transfers

#### 15. Expense Payment Management (BI overlap)
- **Services**: `ExpensePaymentController` (V2)
- **Endpoints**: V2 `/finance/p3/expenses/{expense}/payments`
- **Action**: SEPARATE - Keep core expense payment recording (V1), remove BI V2 layer

#### 16. Finance Category BI Extensions
- **Services**: V2 finance category management beyond core
- **Endpoints**: V2 `/finance/p3/categories`
- **Action**: REMOVE - Keep core expense categories only

#### 17. BI-Specific Charts & Composables
- **Frontend**: Apexcharts configs for BI, Vue composables with `bi.` prefix
- **Action**: Remove BI chart configurations, keep operational charts

#### 18. BI Stores
- **Frontend**: `stores/biV2.ts`, any store with `biV2` prefix
- **Action**: Remove BI state management

#### 19. BI Period Service
- **Services**: `BiPeriodService` (V2 shared services)
- **Action**: Remove BI period calculation, keep core date filtering

#### 20. BI Number Formatting
- **Services**: `BiNumberService` (V2 specific formatting)
- **Action**: Remove BI-specific number formatting, keep core

## Finance Simple Final Specification

### Preserved Functions (FINANCE_SIMPLE)

1. **Expense Recording** - `POST/GET/PUT/DELETE /api/v1/expenses`
   - Manual expense entry for operational costs
   - Kategori: Operasional, Tenaga Kerja, Peralatan, Lain-lain
   - Koreksi dengan audit trail
   - Pembatalan dengan histori

2. **Payment Recording** - `POST/GET /api/v1/payments`
   - Pembayaran pesanan per transaksi
   - Jenis: DP, cicilan, lunas
   - Metode: Tunai, Transfer, dll
   - Riwayat lengkap

3. **Payment Integrity** - Double transaction protection, nominal validation
   - Cegah transaksi ganda
   - Validasi nominal sesuai aturan
   - Audit transaksi

4. **Simple Revenue Summary** - Operational pendapatan per periode
   - Total pendapatan harian/mingguan/bulanan
   - Total DP diterima
   - Total sisa bayar

5. **Simple Expense Summary** - Operational pengeluaran per periode
   - Total pengeluaran per kategori
   - Periode filtering

6. **Profit Calculation** - Laba = Pendapatan - Pengeluaran
   - Perhitungan sederhana
   - Tidak ada BI laba rugi kompleks

7. **Payment Status Tracking** - status: belum_bayar, dp_dibayar, lunas, overdue
   - Tracking status setiap pesanan
   - Riwayat transaksi lengkap

8. **Expense-Payment Linking** - Terkait pengeluaran dengan pesanan
   - Opsional: order_id di expenses
   - Track which expenses relate to which orders

### Removed Functions (BI_ONLY)

1. FinanceTarget model and database table
2. FinanceBudget model and database table
3. FinanceSummarySnapshot, FinanceSummaryRun, FinanceSummaryWindow models
4. Revenue Analytics engine and endpoints
5. Profit & Loss Engine and endpoints
6. Cash Flow Engine and endpoints
7. KPI Engine (BI version, V2)
8. BI Report Engine and all p3/p4/p5 report endpoints
9. Financial Snapshot Engine
10. Alert Engine (BI rules configuration)
11. Service Performance Reporting
12. Cash Account Management (BI V2)
13. Opening Balance BI extensions (V2)
14. Transfer Management (BI V2)
15. Expense Payment BI V2 layer (separate from core)
16. Finance Category BI extensions
17. BI-specific charts and composables
18. BI stores (biV2.ts)
19. BI period service (BiPeriodService)
20. BI number formatting (BiNumberService)

### Database Impact Assessment Summary

**Tables to Preserve (Core)**:
- `pengeluaran` - expense records (core)
- `pembayaran` - payment records (core)  
- `pesanan` - order records (core) - includes DP/lunas status
- `setting` - global settings (may include finance-related settings)

**Tables to Audit/Legacy (BI)**:
- `finance_targets` - BI financial targets
- `finance_budgets` - BI budgets
- `finance_summary_snapshots` - BI summaries
- `finance_summary_runs` - BI run records
- `finance_summary_windows` - BI time windows
- `bi_audit_trails` - BI audit logging
- `finance_revenue_recognitions` - BI revenue
- `finance_refund_records` - BI refunds
- `finance_reconciliations` - BI reconciliations
- `finance_adjustments` - BI adjustments
- `finance_categories` - BI categories (vs core expense categories)
- `finance_customer_advances` - BI customer advances
- `finance_alert_rules` - BI alert rules
- `finance_alert_events` - BI alert events
- `finance_alert_reads` - BI alert reads

**Action**: 
1. Preserve core tables and data
2. Audit foreign keys before removing BI tables
3. Mark BI tables as legacy if references exist
4. Do NOT truncate or destructively remove operational data
5. Create migration plan for BI table removal (non-destructive, set to legacy status)

### Migration Notes

1. **Core expense recording** stays exactly as-is in V1
2. **Core payment recording** stays exactly as-is in V1
3. **BI V2 expense/payment endpoints** removed from routes/api.php
4. **BI V2 models** removed or marked legacy
5. **BI V2 frontend** removed from dashboard/src
6. **BI permissions** (bi.*) removed from role/permission matrix
7. **Core V1 permissions** remain: finance.view, finance.manage, payments.view, payments.create
8. **Regression tests** must pass for all core finance operations
9. **TypeScript** must pass without BI/V2 references
10. **Build** must succeed with core features only