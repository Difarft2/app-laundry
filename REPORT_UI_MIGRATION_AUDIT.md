# LAPORAN AUDIT & PERENCANAAN MIGRASI UI — MANAGEMENT SYSTEM

> **ARCHIVED / SUPERSEDED (3 Dec 2026):** Dokumen historis read-only. Tidak
> mencerminkan kontrak RBAC final. Sumber kebenaran saat ini:
> `docs/audit/FEATURE_MATRIX.md`.

Status: READ-ONLY audit dan perencanaan. Tidak ada implementasi perubahan.

---

## PHASE A — INVENTARIS UI READ-ONLY

### A.1 Sidebar & Konfigurasi Navigasi

**File:** `dashboard/src/components/layout/app-layout/sidebar/data.ts`

Struktur sidebar saat ini:

1. **`navItems`** (daftar datar, section 'Operasional'):
   - Dashboard → `/`
   - Pesanan → `/orders` (permission: `orders.view`)
   - Antar-Jemput → `/pickup-delivery` (permission: `delivery.view`)

2. **`othersItems`** (lainnya):
   - Layanan → `/services` (section: Master Data)
   - Waktu Layanan → `/service-times` (section: Master Data)
   - Metode Pembayaran → `/payment-methods` (section: Master Data)
   - Riwayat Pembayaran → `/payments` (section: Keuangan)
   - Pengguna → `/users` (section: Pengguna & Akses)
   - Laporan & Histori → `/reports` (section: Keuangan, hiddenForRoles: ['admin'])
   - **BI V2** → `/bi/v2` (section: 'Analitik', permission: `bi.dashboard.view`, hiddenForRoles: BI_V2_DENIED_ROLES=['karyawan','kurir'])
     - subItemGroups: Dashboard (Owner, Operasional, Kurir), Laporan, Keuangan, Data & Pelanggan, Audit & Pengawasan
   - Pengaturan → `/settings` (section: Pengaturan)
   - Manajemen Akses → Role Permission (`/settings/role-permission`), User Permission (`/settings/user-permission`) (section: Pengguna & Akses)

**Masalah identifikasi:**
- Menu **BI V2 masih terlihat** di sidebar sebagai item utama dengan `section: 'Analitik'` (tidak konsisten dengan target).
- Route guard `BI_V2_DENIED_ROLES = ['karyawan', 'kurir']` — karyawan dan kurir tidak bisa buka BI V2, tapi **admin dan owner masih bisa**.
- Nama section tidak konsisten: 'Operasional', 'Master Data', 'Keuangan', 'Pengguna & Akses', 'Pengaturan', 'Analitik' (6 section, bukan 3 domain target).

---

### A.2 Router & Route Metadata

**File:** `dashboard/src/router/index.ts` — 46+ route

**Route non-BI V2 (28 route):**

| Route | Path | Component | Permission | Section (nav) |
|---|---|---|---|---|
| Dashboard | `/` | views/Dashboard/Laundry.vue | `dashboard.view` | Operasional |
| Orders | `/orders` | views/Orders/Index.vue | `orders.view` | Operasional |
| OrderDetail | `/orders/:id` | views/Orders/Show.vue | `orders.view` | Operasional |
| LaundryProcess | `/laundry-process` | views/LaundryProcess/Index.vue | `laundry.view` | Operasional |
| LaundryProcessQueue | `/laundry-process/queue` | views/LaundryProcess/Index.vue | `laundry.view` | Operasional |
| LaundryProcessActive | `/laundry-process/processing` | views/LaundryProcess/Index.vue | `laundry.view` | Operasional |
| LaundryProcessFinishing | `/laundry-process/finishing` | views/LaundryProcess/Index.vue | `laundry.view` | Operasional |
| LaundryProcessHistory | `/laundry-process/history` | views/LaundryProcess/Index.vue | `laundry.view` | Operasional |
| Payments | `/payments` | views/Payments/Index.vue | `payments.view` | Keuangan |
| PickupDelivery | `/pickup-delivery` | views/Courier/Index.vue | `delivery.view` | Operasional |
| PickupDeliveryDetail | `/pickup-delivery/:id` | views/Courier/Show.vue | `delivery.view` | Operasional |
| Users | `/users` | views/Users/Index.vue | `users.view` | Administrasi |
| Services | `/services` | views/Services/Index.vue | `services.view` | Master Data |
| ServiceTimes | `/service-times` | views/ServiceTimes/Index.vue | `service-times.view` | Master Data |
| PaymentMethods | `/payment-methods` | views/PaymentMethods/Index.vue | `payment-methods.view` | Master Data |
| Reports | `/reports` | views/Reports/Index.vue | `reports.view` | Keuangan |
| Settings | `/settings` | views/Settings/Index.vue | `settings.manage` | Administrasi |
| RolePermission | `/settings/role-permission` | views/Settings/RolePermission.vue | `roles.manage` | Administrasi |
| UserPermission | `/settings/user-permission` | views/Settings/UserPermission.vue | `roles.manage` | Administrasi |
| Account | `/account` | views/Account.vue | (none) | Administrasi |
| Signin | `/signin` | views/Auth/Signin.vue | public | — |
| Forbidden | `/forbidden` | views/Errors/Forbidden.vue | — | — |
| Error404 | `/error-404` | views/Errors/FourZeroFour.vue | public | — |
| NotFound | `/:pathMatch(.*)*` | views/Errors/FourZeroFour.vue | public | — |
| OperationalDashboard | `/operations/dashboard` | views/Operational/Dashboard.vue | `bi.reports.operational.view` | Operasional |
| OperationalOrders | `/operations/orders` | views/Orders/Index.vue | `bi.orders.view` | Operasional |
| OperationalOrderDetail | `/operations/orders/:id` | views/Orders/Show.vue | `bi.orders.view` | Operasional |
| OperationalPayments | `/operations/payments` | views/Operational/Payments/Index.vue | `bi.payments.view` | Operasional |
| OperationalPaymentDetail | `/operations/payments/:id` | views/Operational/Payments/Show.vue | `bi.payments.view` | Operasional |
| OperationalPaymentAttempts | `/operations/payments/attempts` | views/Operational/Payments/Attempts.vue | `bi.payments.view` | Operasional |
| OperationalPaymentAttemptsDetail | `/operations/payments/attempts/:order` | views/Operational/Payments/Attempts.vue | `bi.payments.view` | Operasional |
| OperationalCustomers | `/operations/customers` | views/Operational/Customers/Index.vue | `bi.customers.view` | Operasional |
| OperationalCustomerDetail | `/operations/customers/:id` | views/Operational/Customers/Show.vue | `bi.customers.view` | Operasional |
| OperationalLogistics | `/operations/logistics` | views/Operational/Logistics/Index.vue | `bi.logistics.view` | Operasional |
| OperationalLogisticsDetail | `/operations/logistics/:id` | views/Operational/Logistics/Show.vue | `bi.logistics.view` | Operasional |
| OperationalRegions | `/operations/regions` | views/Operational/Regions/Index.vue | `bi.regions.view` | Operasional |
| OperationalRegionDetail | `/operations/regions/:id` | views/Operational/Regions/Show.vue | `bi.regions.view` | Operasional |

**Route BI V2 (45+ route) — semua di bawah `/bi/v2/*`:**

| Route | Path | Component | Permission |
|---|---|---|---|
| BiV2Home | `/bi/v2` | views/BI/V2/Home.vue | `bi.dashboard.view` |
| BiV2DashboardOwner | `/bi/v2/dashboard` | views/BI/V2/Dashboard/OwnerView.vue | `bi.finance.view` |
| BiV2DashboardOperational | `/bi/v2/dashboard/operational` | views/BI/V2/Dashboard/OperationalView.vue | `bi.reports.operational.view` |
| BiV2DashboardCourier | `/bi/v2/dashboard/courier` | views/BI/V2/Dashboard/CourierView.vue | `bi.logistics.view` |
| BiV2Reports | `/bi/v2/reports` | views/BI/V2/Reports/Index.vue | `bi.reports.operational.view` |
| BiV2ReportsOperational | `/bi/v2/reports/operational` | views/BI/V2/Reports/Operational.vue | `bi.reports.operational.view` |
| BiV2OperationalReportDrilldown | `/bi/v2/reports/operational/:report/drilldown` | views/BI/V2/Reports/Drilldown.vue | `bi.reports.operational.view` |
| BiV2ReportDrilldown | `/bi/v2/reports/:report/drilldown` | views/BI/V2/Reports/Drilldown.vue | `bi.reports.operational.view` |
| BiV2ReportDetail | `/bi/v2/reports/:report` | views/BI/V2/Reports/ReportDetail.vue | `bi.reports.operational.view` |
| BiV2Exports | `/bi/v2/exports` | views/BI/V2/Exports/Index.vue | `bi.export` |
| BiV2PaymentAttempts | `/bi/v2/payments/attempts` | views/BI/V2/Payments/Attempts.vue | `bi.payments.view` |
| BiV2PaymentHistory | `/bi/v2/payments/:payment/history` | views/BI/V2/Payments/PaymentHistory.vue | `bi.payments.view` |
| BiV2Payments | `/bi/v2/payments` | views/BI/V2/Payments/Index.vue | `bi.payments.view` |
| BiV2Refunds | `/bi/v2/refunds` | views/BI/V2/Payments/Refunds.vue | `bi.refunds.view` |
| FinanceDashboard | `/bi/v2/finance/dashboard` | views/BI/V2/Finance/DashboardKeuangan.vue | `bi.finance.dashboard.view` |
| FinanceRevenue | `/bi/v2/finance/revenue` | views/BI/V2/Finance/Pendapatan.vue | `bi.finance.reports.view` |
| FinanceProfitLoss | `/bi/v2/finance/profit-loss` | views/BI/V2/Finance/LabaRugi.vue | `bi.finance.reports.view` |
| FinanceCashFlow | `/bi/v2/finance/cash-flow` | views/BI/V2/Finance/ArusKas.vue | `bi.finance.reports.view` |
| FinanceExpenses | `/bi/v2/finance/expenses` | views/BI/V2/Finance/Pengeluaran.vue | `bi.expenses.view` |
| FinanceBudgets | `/bi/v2/finance/budgets` | views/BI/V2/Finance/Budgets.vue | `bi.finance.budget.view` |
| FinanceReconciliations | `/bi/v2/finance/reconciliations` | views/BI/V2/Finance/Reconciliations.vue | `bi.finance.reconciliation.view` |
| FinanceCashReceipts | `/bi/v2/finance/cash-receipts` | views/BI/V2/Finance/CashReceipts.vue | `bi.finance.transactions.view\|bi.finance.cash_in.create` |
| FinanceTransfers | `/bi/v2/finance/transfers` | views/BI/V2/Finance/TransferAntarAkun.vue | `bi.finance.transactions.view\|bi.finance.transfer.create` |
| FinanceExpensePayments | `/bi/v2/finance/expenses/:expenseId/payments` | views/BI/V2/Finance/ExpensePayments.vue | `bi.finance.transactions.view\|bi.expenses.view` |
| FinanceExpenseApprovals | `/bi/v2/finance/expense-approvals` | views/BI/V2/Finance/ExpenseApprovals.vue | `bi.finance.expense_approval.view` |
| FinancePendapatan | `/bi/v2/finance/pendapatan` | views/BI/V2/Finance/Pendapatan.vue (DUPLIKAT) | `bi.finance.reports.view` |
| FinanceLaporan | `/bi/v2/finance/laporan` | views/BI/V2/Finance/Laporan.vue | `bi.finance.reports.view` |
| FinanceArusKas | `/bi/v2/finance/arus-kas` | views/BI/V2/Finance/ArusKas.vue (DUPLIKAT) | `bi.finance.reports.view` |
| BiV2Customers | `/bi/v2/customers` | views/BI/V2/Customers/Index.vue | `bi.customers.view` |
| BiV2Regions | `/bi/v2/regions` | views/BI/V2/Regions/Index.vue | `bi.regions.view` |
| BiV2Audit | `/bi/v2/audit` | views/BI/V2/Audit/Index.vue | `bi.audit.view` |
| FinanceOpeningBalances | `/bi/v2/finance/opening-balances` | views/BI/V2/Finance/SaldoAwal.vue | `bi.finance.cash_accounts.manage` |

**Halaman duplikat (sama komponen, route berbeda):**
- `/bi/v2/finance/revenue` dan `/bi/v2/finance/pendapatan` → sama-sama `Pendapatan.vue`
- `/bi/v2/finance/cash-flow` dan `/bi/v2/finance/arus-kas` → sama-sama `ArusKas.vue`

**Route guard:**
- `adminOnly`: `settings/role-permission`, `settings/user-permission`
- `karyawanOnly`: semua route `/laundry-process/*`
- `BI_V2_DENIED_ROLES = ['karyawan', 'kurir']` — blokir semua `/bi/v2/*`
- Permission: dicek via `auth.hasPermission()` pada `to.meta.permission`

---

### A.3 Halaman BI V2 (36 file .vue)

**Dashboard BI V2 (4):**
- `views/BI/V2/Dashboard/OwnerView.vue` — Dashboard Owner
- `views/BI/V2/Dashboard/OperationalView.vue` — Dashboard Operasional
- `views/BI/V2/Dashboard/CourierView.vue` — Dashboard Kurir
- `views/BI/V2/Dashboard/ScopedDashboard.vue` — Scoped Dashboard
- `views/BI/V2/Home.vue` — Home BI V2

**Reports BI V2 (5):**
- `views/BI/V2/Reports/Index.vue`
- `views/BI/V2/Reports/Operational.vue`
- `views/BI/V2/Reports/ReportDetail.vue`
- `views/BI/V2/Reports/Drilldown.vue`
- `views/BI/V2/Reports/ReportsWorkspace.vue`

**Payments BI V2 (4):**
- `views/BI/V2/Payments/Index.vue`
- `views/BI/V2/Payments/Attempts.vue`
- `views/BI/V2/Payments/PaymentHistory.vue`
- `views/BI/V2/Payments/Refunds.vue`

**Finance BI V2 (19):**
- `views/BI/V2/Finance/DashboardKeuangan.vue`
- `views/BI/V2/Finance/Pendapatan.vue`
- `views/BI/V2/Finance/LabaRugi.vue`
- `views/BI/V2/Finance/ArusKas.vue`
- `views/BI/V2/Finance/Pengeluaran.vue`
- `views/BI/V2/Finance/Budgets.vue`
- `views/BI/V2/Finance/Reconciliations.vue`
- `views/BI/V2/Finance/CashReceipts.vue`
- `views/BI/V2/Finance/TransferAntarAkun.vue`
- `views/BI/V2/Finance/ExpensePayments.vue`
- `views/BI/V2/Finance/ExpenseApprovals.vue`
- `views/BI/V2/Finance/Laporan.vue`
- `views/BI/V2/Finance/SaldoAwal.vue`
- `views/BI/V2/Finance/CashAccounts.vue`
- `views/BI/V2/Finance/CashOutflows.vue`
- `views/BI/V2/Finance/Alerts.vue`
- `views/BI/V2/Finance/ServicePerformance.vue`
- `views/BI/V2/Finance/Summaries.vue`
- `views/BI/V2/Finance/Targets.vue`

**Customer & Region & Audit BI V2 (3):**
- `views/BI/V2/Customers/Index.vue`
- `views/BI/V2/Regions/Index.vue`
- `views/BI/V2/Audit/Index.vue`

**Exports BI V2 (1):**
- `views/BI/V2/Exports/Index.vue`

**Komponen BI V2 shared (10):**
- `components/main/bi/v2/BiDataTable.vue`
- `components/main/bi/v2/BiFieldErrors.vue`
- `components/main/bi/v2/BiMetricCard.vue`
- `components/main/bi/v2/BiMetricGrid.vue`
- `components/main/bi/v2/BiPanel.vue`
- `components/main/bi/v2/BiPeriodFilter.vue`
- `components/main/bi/v2/BiReportTable.vue`
- `components/main/bi/v2/BiSectionPanel.vue`
- `components/main/bi/v2/BiStatePanel.vue`
- `components/main/bi/v2/format.ts`

---

### A.4 Halaman Operasional (15 file .vue)

**Operational (10):**
- `views/Operational/Dashboard.vue`
- `views/Operational/Customers/Index.vue`, `Show.vue`
- `views/Operational/Logistics/Index.vue`, `Show.vue`
- `views/Operational/Orders/Index.vue`, `Show.vue`
- `views/Operational/Payments/Attempts.vue`, `Index.vue`, `Show.vue`
- `views/Operational/Regions/Index.vue`, `Show.vue`

**Courier (2):**
- `views/Courier/Index.vue`, `Show.vue`

**Laundry Process (1):**
- `views/LaundryProcess/Index.vue`

---

### A.5 Dashboard & Layout Komponen

- `views/Dashboard/Laundry.vue` — Dashboard utama
- `components/layout/AppSidebar.vue`, `SidebarHeader.vue`, `SidebarMenuItem.vue`, `SidebarNavGroup.vue`, `SidebarSubmenuItem.vue`, `SidebarSubmenuList.vue`, `SidebarWidget.vue`, `data.ts`, `types.ts`
- `components/layout/AdminLayout.vue`, `AppHeader.vue`, `AppLogo.vue`, `AppFooter.vue`, `AuthLayout.vue`
- `components/layout/SidebarProvider.vue`, `ThemeProvider.vue`
- `components/main/dashboard/laundry/` — 20 komponen metrik dashboard (MetricCard, MetricsGrid, CourierHistory, DailyActivity, EmployeeActivity, ExpenseBreakdown, ExpenseDialog, PaymentBreakdown, PickupRequests, CourierTasks, LandingDeliveryRequests, LaundryQueue, dll)
- `components/common/PageBreadcrumb.vue`, `ComponentCard.vue`, `CommonGridShape.vue`

---

### A.6 Permission Frontend & Backend

**Roles (dari `constants/roles.ts`):** owner, admin, karyawan, kurir

**`BI_V2_DENIED_ROLES`:** karyawan, kurir (tidak boleh akses BI V2)

**Permission `bi.*` (29 permission sesuai dokumen BI):**
`bi.dashboard.view`, `bi.finance.view`, `bi.finance.dashboard.view`, `bi.finance.reports.view`, `bi.finance.budget.view`, `bi.finance.reconciliation.view`, `bi.finance.transactions.view`, `bi.finance.cash_in.create`, `bi.finance.transfer.create`, `bi.finance.cash_accounts.manage`, `bi.finance.expense_approval.view`, `bi.expenses.view`, `bi.reports.operational.view`, `bi.export`, `bi.payments.view`, `bi.refunds.view`, `bi.customers.view`, `bi.regions.view`, `bi.logistics.view`, `bi.audit.view`, `bi.orders.view`, dll

**Route yang pakai permission V1:** orders.view, delivery.view, users.view, services.view, service-times.view, payment-methods.view, payments.view, reports.view, settings.manage, roles.manage, dashboard.view, laundry.view

**Route yang pakai permission bi.*:** Semua `/operations/*` dan semua `/bi/v2/*`

---

### A.7 Penggunaan API V2 per Halaman

**Service:** `dashboard/src/services/bi-v2.ts` — semua panggilan lewat `httpV2` ke `/api/v2/*`

| Area | Endpoint V2 yang dipakai | Halaman frontend |
|---|---|---|
| KPI / Dashboard | `/kpi/definitions`, `/kpi`, `/kpi/{code}`, `/dashboard/{scope}` | OwnerView, OperationalView, CourierView, DashboardKeuangan |
| Reports | `/reports`, `/reports/{id}`, `/reports/{id}/drilldown` | Reports/Index, ReportDetail, Drilldown |
| Exports | `/reports/{id}/export` | Exports/Index |
| Payments | `/payments`, `/payments/{id}/verify`, `/payments/{id}/reject`, `/payments/{id}/expire`, `/payments/{id}/reopen`, `/payments/{id}/retry`, `/payments/attempts/{order}`, `/payments/expire-due`, `/payments/{id}/history` | Payments/Index, Attempts, PaymentHistory |
| Refunds | `/refunds`, `/refunds/{id}/approve`, `/refunds/{id}/reject`, `/refunds/{id}/pay`, `/refunds/{id}/void` | Payments/Refunds |
| Expenses | `/expenses`, `/expenses/{id}/status`, `/expenses/{id}/correct`, `/expenses/{id}/void`, `/expenses/{id}/history`, `/expense-categories`, `/expense-categories` | Finance/Pengeluaran, ExpenseApprovals, ExpensePayments |
| Customers | `/customers`, `/customers/{id}`, `/customers/mapping-reviews`, `/customers/mapping-reviews/{id}/review` | Customers/Index |
| Regions | `/regions`, `/regions/lookup`, `/regions/import` | Regions/Index |
| Audit | `/audit`, `/audit/payment-attempts`, `/audit/expense-status`, `/audit/refunds`, `/audit/void` | Audit/Index |
| Cash Accounts | `/cash-accounts`, `/cash-accounts/{id}`, `/cash-accounts/{id}/opening-balance` | Finance/CashAccounts |
| Cash Receipts | `/cash-receipts` | Finance/CashReceipts |
| Transfers | `/transfers` | Finance/TransferAntarAkun |
| Expense Payments | `/expenses/{id}/payments`, `/expense-payments` | Finance/ExpensePayments |
| Opening Balances | — (hanya POST, tidak ada GET listing) | Finance/SaldoAwal |
| Cash Outflows | — (DEFERRED, return `[]`) | Finance/CashOutflows |
| Budgets (P4) | `/p4/budgets`, `/p4/budgets` upsert | Finance/Budgets |
| Targets (P4) | `/p4/targets` (route guard removed, methods kept for API compat) | Finance/Targets |
| Reconciliations (P4) | `/p4/reconciliations`, status, decide | Finance/Reconciliations |
| Expense Approvals (P4) | `/p4/expense-approvals`, submit, decide | Finance/ExpenseApprovals |
| P3 Dashboard | `/p3/dashboard`, `/p3/revenue`, `/p3/expenses`, `/p3/profit-loss`, `/p3/cash-flow` | Finance/DashboardKeuangan, Pendapatan, LabaRugi, ArusKas |
| P3 Reports | `/p3/reports`, `/p3/reports/{id}`, drilldown, export | Finance/Laporan |
| P5 Alerts | `/p5/alerts`, `/p5/alerts/{id}`, read, acknowledge, dismiss | Finance/Alerts |
| P5 Service Performance | `/p5/service-performance` | Finance/ServicePerformance |
| P5 Summaries | `/p5/summaries`, `/p5/summaries/{id}`, generate, regenerate | Finance/Summaries |
| Dashboard API | `/dashboard/courier`, `/dashboard/operational`, `/dashboard/owner` | Dashboard views |
| KPI | `/kpi/definitions`, `/kpi` | Semua dashboard |

**API V2 tetap dipertahankan** — tidak boleh diubah backend/API.

---

### A.8 Matriks Fitur Lengkap

| # | Fitur | Route saat ini | Komponen | API | Permission | Target menu | Status |
|---|---|---|---|---|---|---|---|
| 1 | Dashboard | `/` | views/Dashboard/Laundry.vue | `/api/v2/dashboard/*` | `dashboard.view` | Dashboard | Aktif |
| 2 | Pesanan | `/orders` | views/Orders/Index.vue | `/api/v2/orders` | `orders.view` | Manajemen Operasional > Pesanan | Aktif |
| 3 | Detail Pesanan | `/orders/:id` | views/Orders/Show.vue | `/api/v2/orders/{id}` | `orders.view` | Manajemen Operasional > Pesanan | Aktif |
| 4 | Pembayaran (operasional) | `/payments` | views/Payments/Index.vue | `/api/v2/payments` | `payments.view` | Manajemen Operasional > Pembayaran | Aktif |
| 5 | Pelanggan | `/operations/customers` | views/Operational/Customers/Index.vue | `/api/v2/customers` | `bi.customers.view` | Manajemen Operasional > Pelanggan | Aktif |
| 6 | Detail Pelanggan | `/operations/customers/:id` | views/Operational/Customers/Show.vue | `/api/v2/customers/{id}` | `bi.customers.view` | Manajemen Operasional > Pelanggan | Aktif |
| 7 | Proses Laundry | `/laundry-process/*` | views/LaundryProcess/Index.vue | — | `laundry.view` | Manajemen Operasional > Proses Laundry | Aktif |
| 8 | Logistik / Antar Jemput | `/pickup-delivery` | views/Courier/Index.vue | `/api/v2/logistics` | `delivery.view` | Manajemen Operasional > Logistik | Aktif |
| 9 | Detail Logistik | `/pickup-delivery/:id` | views/Courier/Show.vue | `/api/v2/logistics/{id}` | `delivery.view` | Manajemen Operasional > Logistik | Aktif |
| 10 | Wilayah | `/operations/regions` | views/Operational/Regions/Index.vue | `/api/v2/regions` | `bi.regions.view` | Manajemen Operasional > Wilayah | Aktif |
| 11 | Dashboard Keuangan | `/bi/v2/finance/dashboard` | views/BI/V2/Finance/DashboardKeuangan.vue | `/api/v2/finance/p3/dashboard` | `bi.finance.dashboard.view` | Manajemen Keuangan > Dashboard Keuangan | Aktif (di BI V2) |
| 12 | Pemasukan / Revenue | `/bi/v2/finance/revenue` | views/BI/V2/Finance/Pendapatan.vue | `/api/v2/finance/p3/revenue` | `bi.finance.reports.view` | Manajemen Keuangan > Pemasukan | Aktif (di BI V2) |
| 13 | Pengeluaran | `/bi/v2/finance/expenses` | views/BI/V2/Finance/Pengeluaran.vue | `/api/v2/expenses` | `bi.expenses.view` | Manajemen Keuangan > Pengeluaran | Aktif (di BI V2) |
| 14 | Akun Kas | `/bi/v2/finance/cash-accounts` | views/BI/V2/Finance/CashAccounts.vue | `/api/v2/finance/cash-accounts` | `bi.finance.cash_accounts.manage` | Manajemen Keuangan > Akun Kas | Aktif (di BI V2) |
| 15 | Transfer Kas | `/bi/v2/finance/transfers` | views/BI/V2/Finance/TransferAntarAkun.vue | `/api/v2/finance/transfers` | `bi.finance.transfer.create` | Manajemen Keuangan > Transfer Kas | Aktif (di BI V2) |
| 16 | Pembayaran Pengeluaran | `/bi/v2/finance/expenses/:id/payments` | views/BI/V2/Finance/ExpensePayments.vue | `/api/v2/finance/expenses/{expense}/payments` | `bi.expenses.view` | Manajemen Keuangan > Pembayaran Pengeluaran | Aktif (di BI V2) |
| 17 | Saldo Awal | `/bi/v2/finance/opening-balances` | views/BI/V2/Finance/SaldoAwal.vue | (hanya POST, tidak ada GET listing) | `bi.finance.cash_accounts.manage` | Manajemen Keuangan > Saldo Awal | Aktif (di BI V2) |
| 18 | Refund | `/bi/v2/refunds` | views/BI/V2/Payments/Refunds.vue | `/api/v2/refunds` | `bi.refunds.view` | Manajemen Keuangan > Refund | Aktif (di BI V2) |
| 19 | Rekonsiliasi | `/bi/v2/finance/reconciliations` | views/BI/V2/Finance/Reconciliations.vue | `/api/v2/finance/p4/reconciliations` | `bi.finance.reconciliation.view` | Manajemen Keuangan > Rekonsiliasi | Aktif (di BI V2) |
| 20 | Laporan Laba Rugi | `/bi/v2/finance/profit-loss` | views/BI/V2/Finance/LabaRugi.vue | `/api/v2/finance/p3/profit-loss` | `bi.finance.reports.view` | Manajemen Keuangan > Laporan Laba Rugi | Aktif (di BI V2) |
| 21 | Arus Kas | `/bi/v2/finance/cash-flow` | views/BI/V2/Finance/ArusKas.vue | `/api/v2/finance/p3/cash-flow` | `bi.finance.reports.view` | Manajemen Keuangan > Arus Kas | Aktif (di BI V2) |
| 22 | Laporan Keuangan | `/bi/v2/finance/laporan` | views/BI/V2/Finance/Laporan.vue | `/api/v2/finance/p3/reports` | `bi.finance.reports.view` | Manajemen Keuangan > Laporan Keuangan | Aktif (di BI V2) |
| 23 | Budget | `/bi/v2/finance/budgets` | views/BI/V2/Finance/Budgets.vue | `/api/v2/finance/p4/budgets` | `bi.finance.budget.view` | (dipertahankan, bukan menu utama) | Aktif (di BI V2) |
| 24 | Expense Approvals | `/bi/v2/finance/expense-approvals` | views/BI/V2/Finance/ExpenseApprovals.vue | `/api/v2/finance/p4/expense-approvals` | `bi.finance.expense_approval.view` | Administrasi > Persetujuan | Aktif (di BI V2) |
| 25 | Audit Log | `/bi/v2/audit` | views/BI/V2/Audit/Index.vue | `/api/v2/audit` | `bi.audit.view` | Administrasi > Audit Log | Aktif (di BI V2) |
| 26 | Users | `/users` | views/Users/Index.vue | `/api/v1/users` | `users.view` | Administrasi > Pengguna | Aktif |
| 27 | Role & Permission | `/settings/role-permission` | views/Settings/RolePermission.vue | `/api/v1/roles` | `roles.manage` | Administrasi > Role & Permission | Aktif |
| 28 | User Permission | `/settings/user-permission` | views/Settings/UserPermission.vue | `/api/v1/users` | `roles.manage` | Administrasi > Role & Permission | Aktif |
| 29 | Pengaturan Sistem | `/settings` | views/Settings/Index.vue | `/api/v1/settings` | `settings.manage` | Administrasi > Pengaturan Sistem | Aktif |
| 30 | Ekspor | `/bi/v2/exports` | views/BI/V2/Exports/Index.vue | `/api/v2/reports/{id}/export` | `bi.export` | Manajemen Keuangan > Laporan Keuangan | Aktif (di BI V2) |
| 31 | Layanan | `/services` | views/Services/Index.vue | `/api/v1/services` | `services.view` | Master Data (tidak dalam target) | Aktif |
| 32 | Waktu Layanan | `/service-times` | views/ServiceTimes/Index.vue | `/api/v1/service-times` | `service-times.view` | Master Data (tidak dalam target) | Aktif |
| 33 | Metode Pembayaran | `/payment-methods` | views/PaymentMethods/Index.vue | `/api/v1/payment-methods` | `payment-methods.view` | Master Data (tidak dalam target) | Aktif |
| 34 | Laporan & Histori | `/reports` | views/Reports/Index.vue | `/api/v1/reports` | `reports.view` | (tidak dalam target) | Aktif |
| 35 | BI V2 Dashboard Owner | `/bi/v2/dashboard` | views/BI/V2/Dashboard/OwnerView.vue | `/api/v2/dashboard/owner` | `bi.finance.view` | **Dihapus sebagai menu** | Aktif (di BI V2) |
| 36 | BI V2 Dashboard Operasional | `/bi/v2/dashboard/operational` | views/BI/V2/Dashboard/OperationalView.vue | `/api/v2/dashboard/operational` | `bi.reports.operational.view` | **Dihapus sebagai menu** | Aktif (di BI V2) |
| 37 | BI V2 Dashboard Kurir | `/bi/v2/dashboard/courier` | views/BI/V2/Dashboard/CourierView.vue | `/api/v2/dashboard/courier` | `bi.logistics.view` | **Dihapus sebagai menu** | Aktif (di BI V2) |
| 38 | BI V2 Home | `/bi/v2` | views/BI/V2/Home.vue | — | `bi.dashboard.view` | **Dihapus sebagai menu** | Aktif (di BI V2) |
| 39 | BI V2 Reports | `/bi/v2/reports/*` | views/BI/V2/Reports/* | `/api/v2/reports/*` | `bi.reports.operational.view` | **Dihapus sebagai menu** | Aktif (di BI V2) |
| 40 | BI V2 Payments | `/bi/v2/payments/*` | views/BI/V2/Payments/* | `/api/v2/payments*` | `bi.payments.view` | **Dihapus sebagai menu** | Aktif (di BI V2) |
| 41 | BI V2 Customers | `/bi/v2/customers` | views/BI/V2/Customers/Index.vue | `/api/v2/customers` | `bi.customers.view` | **Dihapus sebagai menu** | Aktif (di BI V2) |
| 42 | BI V2 Regions | `/bi/v2/regions` | views/BI/V2/Regions/Index.vue | `/api/v2/regions` | `bi.regions.view` | **Dihapus sebagai menu** | Aktif (di BI V2) |
| 43 | BI V2 Cash Outflows | `/bi/v2/finance/cash-outflows` | views/BI/V2/Finance/CashOutflows.vue | (return `[]`, DEFERRED) | — | **Tidak ada di target** | Placeholder (kosong) |
| 44 | BI V2 Targets | `/bi/v2/finance/targets` | views/BI/V2/Finance/Targets.vue | `/api/v2/p4/targets` (guard removed) | — | **Pensiun** | Tidak aktif sebagai fitur produk |
| 45 | BI V2 Alerts | `/bi/v2/finance/alerts` | views/BI/V2/Finance/Alerts.vue | `/api/v2/p5/alerts` | — | (tidak dalam target) | Aktif (di BI V2) |
| 46 | BI V2 Service Performance | `/bi/v2/finance/service-performance` | views/BI/V2/Finance/ServicePerformance.vue | `/api/v2/p5/service-performance` | — | (tidak dalam target) | Aktif (di BI V2) |
| 47 | BI V2 Summaries | `/bi/v2/finance/summaries` | views/BI/V2/Finance/Summaries.vue | `/api/v2/p5/summaries` | — | (tidak dalam target) | Aktif (di BI V2) |

---

### A.9 Identifikasi Masalah

1. **Menu BI V2 masih terlihat** — `data.ts` baris 209-219, item 'BI V2' dengan section 'Analitik' dan `subItemGroups` berisi 5 grup.
2. **Route BI V2 masih aktif** — 45+ route di `/bi/v2/*` terdaftar di `router/index.ts`.
3. **Route duplikat** — `/bi/v2/finance/revenue` = `/bi/v2/finance/pendapatan` (sama `Pendapatan.vue`); `/bi/v2/finance/cash-flow` = `/bi/v2/finance/arus-kas` (sama `ArusKas.vue`).
4. **Cash Outflows adalah placeholder** — service mengembalikan `[]`, tidak ada backend GET listing, DEFERRED.
5. **FinanceTarget** — route guard dihapus, method service tetap ada untuk kompatibilitas API, **harus dipensiunkan sebagai fitur produk**.
6. **Operasional duplikasi** — `/orders` dan `/operations/orders` sama komponen (`views/Orders/Index.vue`) tapi permission berbeda (`orders.view` vs `bi.orders.view`).
7. **Permission inconsistent** — beberapa route operasional pakai `bi.*` permission, beberapa pakai V1 permission.
8. **Section tidak konsisten** — 6 section berbeda, target hanya 3 domain (Operasional, Keuangan, Administrasi).
9. **Halaman belum memiliki route** — tidak ada halaman yang cukup untuk: Pembayaran Pengeluaran (terdapat tapi di BI V2), Persetujuan (terdapat tapi di BI V2).
10. **FinanceBudget dipertahankan** — tidak boleh dihapus.

---

## PHASE B — MIGRASI PLAN

### Prinsip Desain
- **BI V2 bukan lagi identitas menu produk** — nama menu 'BI V2' dihapus dari sidebar.
- **API V2 tetap dipertahankan** — tidak ada perubahan backend/API.
- **Mesin keuangan P1–P5.1 tidak berubah** — tidak ada perubahan formula/ledger/kontrak finansial.
- **FinanceBudget dipertahankan** — tetap tersedia.
- **FinanceTarget dipensiunkan sebagai fitur produk** — route dan komponen tetap untuk kompatibilitas API, tapi tidak muncul di menu.
- **Core financial reports tetap tersedia** — Pemasukan, Pengeluaran, Laba Rugi, Arus Kas, Laporan Keuangan.
- **Cash Outflows tetap DEFERRED** — tidak diaktifkan.
- **Tidak menghilangkan fitur hanya karena nama BI V2** — semua fungsi keuangan dipindahkan ke menu Manajemen Keuangan.
- **Setiap halaman harus punya route, permission, navigasi konsisten.**
- **Pisahkan hak akses:** melihat (view), membuat (create), mengubah (update), menyetujui (approve), membayar (pay), mengoreksi (correct).

### Target Struktur Menu (3 Domain)

**Domain 1: Manajemen Operasional**
| Menu Item | Route Baru | Komponen | Permission | Hak Akses |
|---|---|---|---|---|
| Dashboard | `/` | views/Dashboard/Laundry.vue | `dashboard.view` | Lihat |
| Pesanan | `/orders` | views/Orders/Index.vue | `orders.view` | Lihat, Buat, Ubah status |
| Detail Pesanan | `/orders/:id` | views/Orders/Show.vue | `orders.view` | Lihat |
| Pembayaran | `/payments` | views/Payments/Index.vue | `payments.view` | Lihat, Buat, Verifikasi, Tolak, Kedaluwarsa, Buka ulang, Coba ulang |
| Pelanggan | `/customers` | views/Operational/Customers/Index.vue | `customers.view` | Lihat, Buat |
| Detail Pelanggan | `/customers/:id` | views/Operational/Customers/Show.vue | `customers.view` | Lihat, Ubah |
| Proses Laundry | `/laundry-process` | views/LaundryProcess/Index.vue | `laundry.view` | Lihat, Ubah status |
| Logistik / Antar Jemput | `/pickup-delivery` | views/Courier/Index.vue | `delivery.view` | Lihat, Buat, Ubah status tugas |
| Detail Logistik | `/pickup-delivery/:id` | views/Courier/Show.vue | `delivery.view` | Lihat |
| Wilayah | `/regions` | views/Operational/Regions/Index.vue | `regions.view` | Lihat, Buat, Impor |

**Domain 2: Manajemen Keuangan**
| Menu Item | Route Baru | Komponen | Permission | Hak Akses |
|---|---|---|---|---|
| Dashboard Keuangan | `/keuangan/dashboard` | views/BI/V2/Finance/DashboardKeuangan.vue | `finance.dashboard.view` | Lihat |
| Pemasukan | `/keuangan/pemasukan` | views/BI/V2/Finance/Pendapatan.vue | `finance.revenue.view` | Lihat |
| Pengeluaran | `/keuangan/pengeluaran` | views/BI/V2/Finance/Pengeluaran.vue | `finance.expense.view` | Lihat, Buat, Ubah status, Koreksi, Void |
| Akun Kas | `/keuangan/akun-kas` | views/BI/V2/Finance/CashAccounts.vue | `finance.cash_accounts.manage` | Lihat, Buat, Ubah |
| Transfer Kas | `/keuangan/transfer-kas` | views/BI/V2/Finance/TransferAntarAkun.vue | `finance.transfer.create` | Buat |
| Pembayaran Pengeluaran | `/keuangan/pengeluaran/:id/pembayaran` | views/BI/V2/Finance/ExpensePayments.vue | `finance.expense_payment.view` | Lihat, Buat |
| Saldo Awal | `/keuangan/saldo-awal` | views/BI/V2/Finance/SaldoAwal.vue | `finance.opening_balance.manage` | Buat, Koreksi |
| Refund | `/keuangan/refund` | views/BI/V2/Payments/Refunds.vue | `finance.refund.view` | Lihat, Buat, Setujui, Tolak, Bayar, Void |
| Rekonsiliasi | `/keuangan/rekonsiliasi` | views/BI/V2/Finance/Reconciliations.vue | `finance.reconciliation.view` | Lihat, Buat, Ubah status |
| Laporan Laba Rugi | `/keuangan/laporan/laba-rugi` | views/BI/V2/Finance/LabaRugi.vue | `finance.report.profit_loss.view` | Lihat, Ekspor |
| Arus Kas | `/keuangan/laporan/arus-kas` | views/BI/V2/Finance/ArusKas.vue | `finance.report.cash_flow.view` | Lihat, Ekspor |
| Laporan Keuangan | `/keuangan/laporan` | views/BI/V2/Finance/Laporan.vue | `finance.report.view` | Lihat, Ekspor |
| Budget | `/keuangan/budget` | views/BI/V2/Finance/Budgets.vue | `finance.budget.view` | Lihat, Buat, Ubah |

**Domain 3: Administrasi**
| Menu Item | Route Baru | Komponen | Permission | Hak Akses |
|---|---|---|---|---|
| Pengguna | `/admin/pengguna` | views/Users/Index.vue | `users.view` | Lihat, Buat, Ubah, Nonaktifkan |
| Role & Permission | `/admin/role-permission` | views/Settings/RolePermission.vue | `roles.manage` | Lihat, Buat, Ubah |
| Persetujuan | `/admin/persetujuan` | views/BI/V2/Finance/ExpenseApprovals.vue | `finance.expense_approval.view` | Lihat, Setujui, Tolak |
| Audit Log | `/admin/audit-log` | views/BI/V2/Audit/Index.vue | `audit.view` | Lihat, Ekspor |
| Pengaturan Sistem | `/admin/pengaturan` | views/Settings/Index.vue | `settings.manage` | Lihat, Ubah |

**Tidak ada di menu target (tetap tersedia sebagai route internal):**
- Cash Outflows (DEFERRED)
- FinanceTarget (dipensiunkan)
- Alerts, Service Performance, Summaries (P5 monitoring)
- Reports & Histori (V1)
- Layanan, Waktu Layanan, Metode Pembayaran (Master Data)

### Matriks Permission yang Dipisahkan

| Akses | Permission | Digunakan Oleh |
|---|---|---|
| Lihat data | `*.view` | Semua halaman read |
| Buat data | `*.create` | Pesanan, Pembayaran, Pelanggan, Pengeluaran, Transfer Kas, Akun Kas, Refund, Rekonsiliasi |
| Ubah data | `*.update` | Pesanan (status), Pelanggan, Akun Kas, Pengeluaran (status), Rekonsiliasi |
| Setujui | `*.approve` | Refund, Persetujuan Pengeluaran |
| Tolak | `*.reject` | Pembayaran, Refund, Persetujuan Pengeluaran |
| Bayar | `*.pay` | Refund (bayarkan), Pembayaran Pengeluaran |
| Koreksi | `*.correct` | Pengeluaran, Saldo Awal |
| Void | `*.void` | Pengeluaran, Refund |
| Ekspor | `*.export` | Laporan Keuangan, Audit Log |

### Komponen & Service yang Digunakan Ulang
- `components/main/bi/v2/*` — BiDataTable, BiMetricCard, BiPanel, BiPeriodFilter, BiReportTable, dll — **digunakan ulang**
- `services/bi-v2.ts` — **digunakan ulang**, tidak diubah
- `services/http-v2.ts` — **digunakan ulang**
- `views/BI/V2/Finance/*` — komponen dipindahkan (tidak ditulis ulang) ke route baru di bawah `/keuangan/*`
- `views/Operational/*` — komponen dipindahkan ke route baru di bawah `/operasional/*`
- `views/Courier/*` — digunakan ulang
- `views/LaundryProcess/Index.vue` — digunakan ulang

### Komponen yang Dihapus dari Menu (tetap ada di kode untuk kompatibilitas)
- `views/BI/V2/Home.vue` — tidak ada route menu lagi
- `views/BI/V2/Dashboard/*` — tidak ada route menu lagi
- `views/BI/V2/Reports/*` — diganti oleh route `/keuangan/laporan/*`
- `views/BI/V2/Payments/*` — diganti oleh route `/keuangan/refund` dan `/operasional/pembayaran`
- `views/BI/V2/Finance/CashOutflows.vue` — tetap DEFERRED, tidak ada route menu
- `views/BI/V2/Finance/Targets.vue` — dipensiunkan, tidak ada route menu

### Risiko Migrasi
1. **Permission bocor** — jika route baru tidak dikonfigurasi dengan permission yang benar, user bisa mengakses halaman tanpa izin.
2. **Route duplikat** — `/orders` dan `/operations/orders` sama komponen; perlu konsolidasikan ke satu route kanonik.
3. **Breadcrumb salah** — `navigation.ts` memetakan path ke domain; perlu update untuk route baru.
4. **Role karyawan/kurir terkena dampak** — `BI_V2_DENIED_ROLES` hanya blokir `/bi/v2/*`; route baru di bawah `/keuangan/*` dan `/operasional/*` perlu pengecekan ulang role.
5. **Saldo Awal tidak punya GET listing** — service mengembalikan `[]`, UI perlu menangani kosong.

---

## PHASE C — REKOMENDASI URUTAN PENGERJAAN

### Tahap 1: Management System Navigation dan Sidebar
**File yang diedit:** `sidebar/data.ts`, `constants/navigation.ts`, `router/index.ts`

1. Ganti item sidebar 'BI V2' (section 'Analitik') dengan 3 domain: Operasional, Keuangan, Administrasi.
2. Pindahkan semua sub-item BI V2 ke domain yang sesuai.
3. Hapus item 'Laporan & Histori' (atau pindahkan ke Keuangan).
4. Update `NAV_SECTIONS` dan `SECTION_PREFIXES` di `navigation.ts` untuk route baru.
5. Tambahkan route baru di `router/index.ts` yang memetakan ke komponen yang sudah ada.
6. **Dependensi:** Tidak ada.
7. **Risiko:** Sidebar bisa menampilkan route yang belum ada permission yang benar.

### Tahap 2: Integrasi UI Operasional
**File yang diedit:** `router/index.ts`, `sidebar/data.ts`

1. Rute operasional kanonik: `/orders`, `/payments`, `/customers`, `/pickup-delivery`, `/regions`, `/laundry-process`.
2. Konsolidasikan duplikasi `/operations/*` ke route utama (atau alias).
3. Pastikan permission V1 (`orders.view`, `payments.view`, `customers.view`, `delivery.view`, `regions.view`, `laundry.view`) diterapkan.
4. **Dependensi:** Tahap 1 (sidebar sudah mencakup menu operasional).
5. **Risiko:** Route `/operations/*` masih terdaftar dan bisa diakses via URL langsung.

### Tahap 3: Integrasi UI Keuangan
**File yang diedit:** `router/index.ts`, `sidebar/data.ts`

1. Rute keuangan: `/keuangan/dashboard`, `/keuangan/pemasukan`, `/keuangan/pengeluaran`, `/keuangan/akun-kas`, `/keuangan/transfer-kas`, `/keuangan/pengeluaran/:id/pembayaran`, `/keuangan/saldo-awal`, `/keuangan/refund`, `/keuangan/rekonsiliasi`, `/keuangan/laporan/laba-rugi`, `/keuangan/laporan/arus-kas`, `/keuangan/laporan`, `/keuangan/budget`.
2. Komponen dipindahkan dari `views/BI/V2/Finance/*` tanpa modifikasi internal.
3. Pastikan permission `finance.*` dipisahkan (view, create, update, approve, reject, pay, correct, void, export).
4. **Cash Outflows:** tidak ada route menu, tetap DEFERRED.
5. **FinanceTarget:** tidak ada route menu, tetap untuk kompatibilitas API.
6. **Dependensi:** Tahap 1 (sidebar sudah mencakup menu keuangan).
7. **Risiko:** Saldo Awal tidak punya GET listing, perlu penanganan UI kosong.

### Tahap 4: Administrasi
**File yang diedit:** `router/index.ts`, `sidebar/data.ts`

1. Rute admin: `/admin/pengguna`, `/admin/role-permission`, `/admin/persetujuan`, `/admin/audit-log`, `/admin/pengaturan`.
2. Komponen dari `views/Users/*`, `views/Settings/*`, `views/BI/V2/Finance/ExpenseApprovals.vue`, `views/BI/V2/Audit/Index.vue`.
3. Permission `adminOnly` untuk role-permission dan user-permission.
4. **Dependensi:** Tahap 1.
5. **Risiko:** `adminOnly` cek `auth.hasRole('admin')`, tapi Owner juga perlu akses.

### Tahap 5: Dashboard dan Konsistensi Layout
**File yang diedit:** `views/Dashboard/Laundry.vue`, `components/layout/*`, `components/main/dashboard/laundry/*`

1. Update dashboard untuk mencerminkan domain Management System (bukan BI).
2. Konsistensi breadcrumb via `PageBreadcrumb.vue` dan `navigation.ts`.
3. Hapus referensi 'BI V2' di judul halaman dan breadcrumb.
4. **Dependensi:** Tahap 1–4.
5. **Risiko:** Dashboard masih menampilkan metrik dengan label BI V2.

### Tahap 6: Pengujian Navigasi, Permission, Build, dan Type-Check
**Aksi:** `npm run build`, `npm run type-check` (tidak dijalankan sekarang, hanya rekomendasi)

1. Verifikasi semua route baru bisa diakses dengan role yang benar.
2. Verifikasi `BI_V2_DENIED_ROLES` tidak bisa akses route keuangan/admin yang sensitif.
3. `npm run build` berhasil tanpa error.
4. `npm run type-check` berhasil tanpa error TypeScript.
5. **Dependensi:** Semua tahap sebelumnya.
6. **Risiko:** Build gagal karena import yang hilang saat pemindahan komponen.

---

## BATASAN DIPATUHI

- Tidak ada perubahan backend/API.
- Tidak ada perubahan database atau konfigurasi database.
- Tidak ada migration, reset, seeding, atau backfill.
- Tidak ada perubahan formula, ledger, dan kontrak finansial.
- API V2 tidak dihapus.
- Komponen yang masih dipakai tidak dihapus.
- FinanceTarget tidak diaktifkan.
- Cash Outflows tidak diimplementasikan.
- Tidak ada commit, push, atau merge.
- Hanya audit dan perencanaan.

---

**Laporan selesai. Menunggu evaluasi Owner.**