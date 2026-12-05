# FULL_REPOSITORY_AUDIT.md

## Repository State
- **Branch**: refactor/selective-bi-domain-rollback
- **HEAD**: 972d28f fix(finance): correct saldo awal/cashflow contracts and safe revenue backfill
- **Base Branch**: fix/full-management-system-remediation
- **Status**: Clean working tree after restoring FinanceReconciliationService.php

## Git History (Last 15 Commits)
```
972d28f fix(finance): correct saldo awal/cashflow contracts and safe revenue backfill
944730d fix(finance): make opening-balance flow functional and harden revenue backfill
49de3b0 fix(finance-ui): remove BI V2 labels and fix finance report export/navigation
07f3674 chore(finance): remove out-of-scope BI finance UI routes and refresh final audit
6d81743 fix(finance): fix revenue/expense payload shape, dedupe routes, and tighten report RBAC
58279de audit(bi): full backend BI dependency audit + safe cleanup (PR #32)
f645104 docs: add final audit report
06003d6 test(owner-remediation): update expectation to 403 for Owner laundry status change (security posture)
85f6349 fix(management): bi-v2 API paths /finance/p3/p4/p5, route fixes
72e1a20 feat: secure order refunds and API remediation
142196c Merge pull request #30: Complete management system cleanup and RBAC reconciliation
2cfe86b docs: final audit corrections - historical count labeling and section renumbering
1fc1d69 docs: final consistency fixes - orphaned row removed, verification claims clarified
56caf0c docs: polish RBAC documentation clarifications
52b8ce6 docs: reconcile RBAC documentation with verified contract state
4d34884 fix(rbac): fix V2 logistics task status - independent tasks for Karyawan and Kurir
f0181a8 fix(rbac): correct V1 delivery task assignment, V2 HTTP method, and task ownership
```

## Backend Route Classification

### BI V2 Routes (`/api/v2/*`)
**Registered in** `routes/api.php` lines 245-256

**Audit endpoints**: `audit.php` - bi.audit.view permission
**Customer endpoints**: `customers.php` - bi.customers.view/manage/review permissions
**Expense endpoints**: `expenses.php` - bi.expenses.view/manage/create permissions  
**Finance endpoints**: `finance.php` - Complete BI finance system (p3/p4/p5 paths)
**KPI endpoints**: `kpi.php` - bi.dashboard.view permissions
**Logistics endpoints**: `logistics.php` - bi.logistics.view/manage/update-status permissions
**Order endpoints**: `orders.php` - bi.orders.view/manage/void permissions
**Payment endpoints**: `payments.php` - bi.payments.view/create/verify permissions
**Refund endpoints**: `refunds.php` - bi.refunds.view/approve/reject/pay/void permissions
**Region endpoints**: `regions.php` - bi.regions.view/manage permissions
**Reports endpoints**: `reports.php` - bi.reports.operational.view/bi.export permissions

**Models (V2)**: 38 files under `backend/app/Models/V2/` covering:
- FinanceTarget, FinanceBudget, FinanceSummarySnapshot, FinanceSummaryRun
- FinanceReconciliation, FinanceRevenueRecognition, FinanceRefundRecord
- FinanceAdjustment, FinanceCategory, FinanceCustomerAdvance
- FinanceAlert, FinanceAlertRule, FinanceAlertEvent, FinanceAlertRead
- FinanceBudgetRevision, FinanceExpenseApproval, FinanceRefundRecord
- BiAuditTrail

**Services (V2)**: Multiple services under `backend/app/Services/V2/`:
- Finance services: FinanceAdjustmentService, FinanceBudgetService, FinanceExpenseApprovalService
- FinanceRefundService, FinanceSummaryService, FinanceTargetService
- P3FinanceReportService, FinanceReconciliationService
- BI shared services: BiAccessService, BiAuditService, BiClock, BiNumberService, BiPeriodService
- Console commands: BiExpireDuePayments, EvaluateFinanceAlertsCommand, GenerateFinanceSummariesCommand, FinanceBackfillRevenueRecognitions

**Controllers (V2)**: 16 files under `backend/app/Http/Controllers/Api/V2/`

### V1 Core Routes (`/api/v1/*`)
**Registered in** `routes/api.php` lines 19-243

**Auth**: Login/logout, me, profile, password
**Dashboard**: Dashboard data with permission: dashboard.view
**Settings**: Global settings with permission: settings.manage
**Users**: User management with permissions: users.view/create/update/delete/approve
**Services/Service Times**: Service management
**Payment Methods**: Payment method CRUD
**Payments**: Core payment operations with permissions: payments.view/create
**Expenses**: Core expense management with permissions: finance.view/manage
**Orders**: Core order management with permissions: orders.view/create/update
**Delivery Tasks**: Courier/delivery management with permissions: delivery.view/assign/verify
**Role/Permission**: Admin-only role/permission management

## Frontend Classification

### BI/V2 Frontend (45 files)
- **Components**: `components/main/bi/v2/` - 10 files (BiDataTable, BiFieldErrors, BiMetricCard, BiMetricGrid, BiPanel, BiPeriodFilter, BiReportTable, BiSectionPanel, BiStatePanel, format.ts)
- **Stores**: `stores/biV2.ts` - BI V2 state store
- **Services**: `services/bi-v2.ts` - BI V2 API service
- **Types**: `types/bi-v2.ts` - BI V2 type definitions
- **Views (BI/V2)**: 45 files under `views/BI/V2/` covering:
  - Dashboard: OwnerView, OperationalView, CourierView, ScopedDashboard
  - Finance: DashboardKeuangan, CashAccounts, ArusKas, LabaRugi, SaldoAwal, Laporan, Pendapatan, ServicePerformance, Summaries
  - Expenses: Index.vue
  - Payments: Attempts.vue, Index.vue, PaymentHistory.vue, Refunds.vue
  - Regions: Index.vue
  - Reports: Drilldown.vue, Index.vue, Operational.vue, ReportDetail.vue, ReportsWorkspace.vue
  - Customers: Index.vue
  - Exports: Index.vue
  - Audit: Index.vue
  - Home.vue

### Core Frontend (operational)
- **Components**: Dashboard layout, laundry metrics, order forms, payment records, user management
- **Stores**: `stores/dashboard.ts`, `stores/settings.ts`, `stores/auth.ts`
- **Services**: `services/dashboard` (operational dashboard data)
- **Views**: Operational laundry views, order management, customer management, payment recording, expense recording

## Dependency Mapping (Preliminary)

### Shared Components requiring separation
1. **Expense system**: Core `PengeluaranController` (V1) + BI V2 `expenses.php` routes
   - Need to separate: Core expense recording vs BI expense analytics
2. **Order/Status**: Core V1 orders + BI V2 order endpoints  
   - Need to preserve: V1 order creation/status updates
3. **Payment system**: Core V1 payments + BI V2 payment/refund endpoints
   - Need to preserve: V1 payment recording and integrity
4. **KPI/Dashboard**: Operational dashboard (V1) + BI V2 KPI endpoints
   - Need to preserve: V1 dashboard data

### Models requiring audit
- `FinanceSummarySnapshot`, `FinanceSummaryRun`, `FinanceSummaryWindow` - need to verify if used by core
- `FinanceTarget`, `FinanceBudget` - BI financial planning, likely BI-only
- `FinanceReconciliation` - needs dependency check
- `BiAuditTrail` - BI audit logging

## Protected Features (Provisional)
Based on initial audit, the following MUST be preserved:

1. **Core Operations**: V1 API endpoints, order management, customer management, payment recording, expense recording, delivery management, user management, settings
2. **Invoice System**: Invoice PDF/PNG generation, WhatsApp invoice sending, QR code tracking
3. **WhatsApp Integration**: WAHA integration, template NOTA ELEKTRONIK, order tracking messages
4. **QR Tracking**: QR code generation, tracking URL, public order tracking
5. **Payment Integrity**: Double-transaction protection, transaction history, DP/pelunasan status
6. **RBAC**: Role Owner, Role Admin, Role Karyawan, Role Kurir permissions
7. **API V1 Contract**: All V1 endpoints must remain functional and compatible

## BI-Only Targets for Removal
- All V2 (`/api/v2/*`) routes and controllers
- All BI/V2 frontend views and components (45 files)
- BI-specific analytics: Revenue Analytics, Profit & Loss, Cash Flow Analytics, KPI Dashboard (BI version)
- BI-specific financial models: FinanceTarget, FinanceBudget, FinanceSnapshots
- BI-specific reporting tables and relationships
- BI-specific permissions (bi.*, V2 dashboard scopes)