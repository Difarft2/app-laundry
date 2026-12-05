# CORE_BI_DEPENDENCY_MAP.md

## Mapping Principle
- **CORE** = V1 routes, operational models, frontend views without BI/V2 prefix
- **BI** = V2 routes, BI-specific models, BI/V2 frontend components
- **SHARED** = Files used by both, require function separation
- **PROTECTED** = Features mandated by spec (invoice, WhatsApp, QR, payment, RBAC, V1 API)

## Backend Dependency Map

### 1. Core (Preserve - V1)
**Routes**: `routes/api.php` - V1 prefix only
**Controllers**: `Api/V1/` - Auth, Users, Roles, Services, Service Times, Payment Methods, Payments, Expenses, Orders, Delivery Tasks, Settings, Landing
**Models**: `App/Models/` - Layanan, MetodePembayaran, ProsesLaundry, RiwayatAntarJemput, RiwayatProsesLaundry, RiwayatStatusPesanan, AppSetting, AntarJemput, DetailPesanan, Pembayaran, Pesanan, User, Role, Permission
**Services**: `App/Services/` - OrderQrCode, OrderReceiptImage, OrderInvoiceImage, OrderTrackingUrl, WahaService, OrderStatusFlow, OrderInvoiceImage
**Requests**: `App/Http/Requests/Api/V1/` - V1 validation requests

### 2. BI V2 (Remove)
**Routes**: `routes/api.php` lines 245-256 - V2 prefix with bi.* permissions
**Controllers**: `Api/V2/` - All 16 controllers (BiDashboardController, V2Controller, AuditController, CustomerController, CustomerMappingReviewController, ExpenseCategoryController, ExpenseController, FinanceAlertController, FinanceCategoryController, FinanceControlController, FinanceLedgerController, FinanceReportController, FinanceServicePerformanceController, FinanceSummaryController, KpiController, OrderController, PaymentAttemptController, PaymentController, RefundController, RegionController, ReportController, ExportController)
**Models**: `App/Models/V2/` - 38 files including FinanceTarget, FinanceBudget, FinanceSummarySnapshot, FinanceSummaryRun, FinanceSummaryWindow, FinanceRevenueRecognition, FinanceRefundRecord, FinanceReconciliation, FinanceAdjustment, FinanceCategory, FinanceCustomerAdvance, FinanceAlert, FinanceAlertRule, FinanceAlertEvent, FinanceAlertRead, BiAuditTrail, FinanceBudgetRevision, FinanceTargetRevision
**Services**: `App/Services/V2/` - All V2 services including FinanceAdjustmentService, FinanceBudgetService, FinanceExpenseApprovalService, FinanceRefundService, FinanceSummaryService, FinanceTargetService, P3FinanceReportService, FinanceReconciliationService, and BI shared services (BiAccessService, BiAuditService, BiClock, BiNumberService, BiPeriodService)
**Requests**: `App/Http/Requests/Api/V2/` - All V2 validation requests
**Console Commands**: `App/Console/Commands/Bi*` - 4 BI-specific commands

### 3. Shared - Requires Separation
**Expense System**:
- Core: `PengeluaranController` (V1), `Pengeluaran` model, `finance.view`/`finance.manage` permissions
- BI: `ExpenseController` (V2), `bi.expenses.view`/`bi.expenses.create`/`bi.expenses.manage` permissions, `ExpenseCategoryController` (V2), `finance.php` expense routes (p3/p4/p5)
- **Action**: Separate core expense recording from BI expense analytics. Core `Pengeluaran` stays. BI V2 expense endpoints removed.

**Payment/Refund System**:
- Core: `PaymentController` (V1), `PaymentAttemptController` (V1), `bi.payments.view`/`bi.payments.create` permissions - but these V2 permissions may overlap
- BI: `PaymentController` (V2 - different endpoint), `PaymentAttemptController` (V2), `bi.payments.view/create/verify` permissions, `RefundController` (V2), `bi.refunds.view/approve/reject/pay/void` permissions
- **Action**: Preserve V1 payment endpoints. Remove V2 BI payment/refund endpoints. Verify core payment integrity remains.

**Order System**:
- Core: `OrderController` (V1) with orders.view/create/update/delete, order status transitions, invoice generation, delivery assignment
- BI: `OrderController` (V2) with bi.orders.view/manage/void permissions, separate order creation/status endpoints
- **Action**: Preserve V1 OrderController. Remove V2 BI order endpoints or ensure they don't override V1 behavior.

**KPI/Dashboard**:
- Core: `DashboardController` (V1) with permission: dashboard.view, V1 /api/v1/dashboard endpoint
- BI: `BiDashboardController` (V2) with bi.finance.view/bi.reports.operational.view/bi.logistics.view, V2 /api/v2/kpi and /api/v2/dashboard/* endpoints
- **Action**: Preserve V1 dashboard. V2 BI KPI/dashboard endpoints can be removed if not referenced by core frontend.

### 4. Protected Features (Must Preserve)
**Invoice System**:
- `OrderInvoiceImage` service (V1, `backend/app/Services/OrderInvoiceImage.php`)
- `OrderReceiptImage` service (V1, `backend/app/Services/OrderReceiptImage.php`)
- `OrderTrackingUrl` service (V1, `backend/app/Services/OrderTrackingUrl.php`)
- V1 OrderController@invoice and @receipt endpoints
- Invoice PNG generation (core functionality)
- **Do not touch**: These are core invoice operations

**WhatsApp Integration**:
- `WahaService` (V1, `backend/app/Services/WahaService.php`)
- Invoice WhatsApp sending via V1 OrderController@invoice/whatsapp
- Template NOTA ELEKTRONIK
- **Do not touch**: WAHA integration is core communication

**QR Code & Tracking**:
- `OrderQrCode` service (V1, `backend/app/Services/OrderQrCode.php`)
- QR code generation for invoices
- Public order tracking endpoint (V1)
- **Do not touch**: QR tracking is core logistics

**Payment Integrity**:
- V1 PaymentController with payments.view/create
- Double-transaction protection
- Transaction history/riwayat
- **Do not touch**: Payment integrity is core financial

**RBAC & Permissions**:
- Role Owner, Role Admin, Role Karyawan, Role Kurir
- V1 permissions: dashboard.view, settings.manage, users.view/create/update/delete/approve, services.view/create/update/delete, payment-methods.view/create, payments.view, finance.view/manage, orders.view/create/update, delivery.view/assign/verify
- **Do not touch**: RBAC structure must remain intact

**API V1 Contract**:
- All `/api/v1/*` endpoints must remain functional
- V1 routes in `routes/api.php` must not be modified or removed
- V1 authorization middleware must remain

### 5. Database Models Impact Assessment
**Core Tables** (Preserve):
- `pengeluaran` - expense records (core)
- `pembayaran` - payment records (core)
- `pesanan` - order records (core)
- `pelanggan` - customer records (core)
- `layanan` - service records (core)
- `pembayaran` - payment records (core)
- `setting` - global settings (core)

**BI Tables** (Can be Audited/Legacy):
- `finance_targets` - BI financial targets
- `finance_budgets` - BI budgets
- `finance_summary_snapshots` - BI summaries
- `finance_summary_runs` - BI run records
- `finance_summary_windows` - BI time windows
- `bi_audit_trails` - BI audit logging
- `finance_revenue_recognitions` - BI revenue recognition
- `finance_refund_records` - BI refund records
- `finance_reconciliations` - BI reconciliations
- `finance_adjustments` - BI adjustments
- `finance_categories` - BI categories
- `finance_customer_advances` - BI customer advances
- `finance_alert_rules` - BI alert rules
- `finance_alert_events` - BI alert events
- `finance_alert_reads` - BI alert reads

**Shared Tables Requiring Audit**:
- Any table used by both core and BI must be verified
- Foreign key relationships must be checked

## Frontend Dependency Map

### 1. Core Frontend (Preserve)
- `dashboard/src/views/Operational/` - Operational laundry views
- `dashboard/src/components/main/laundry/` - Laundry process components
- `dashboard/src/components/main/orders/` - Order management dialogs
- `dashboard/src/components/main/payments/` - Payment recording components
- `dashboard/src/components/main/payment-methods/` - Payment method management
- `dashboard/src/components/main/users/` - User management components
- `dashboard/src/components/main/service-times/` - Service time management
- `dashboard/src/components/main/services/` - Service management
- `dashboard/src/components/main/dashboard/` - Dashboard metrics (operational)
- `dashboard/src/stores/dashboard.ts` - Dashboard state store
- `dashboard/src/stores/settings.ts` - Settings state store
- `dashboard/src/stores/auth.ts` - Auth store (roles/permissions)
- `dashboard/src/services/dashboard` - Dashboard API service
- `dashboard/src/constants/roles.ts` - Role definitions (operational)
- `dashboard/src/constants/orders.ts` - Order status constants
- `dashboard/src/constants/services.ts` - Service constants

### 2. BI V2 Frontend (Remove)
- `dashboard/src/views/BI/V2/` - 45+ files including all BI dashboards, finance pages, reports, payments, expenses, customers, regions, exports, audit
- `dashboard/src/components/main/bi/v2/` - 10 BI-specific components (BiDataTable, BiMetricCard, BiMetricGrid, BiPanel, BiPeriodFilter, BiReportTable, BiSectionPanel, BiStatePanel, BiFieldErrors, format.ts)
- `dashboard/src/stores/biV2.ts` - BI V2 state store
- `dashboard/src/services/bi-v2.ts` - BI V2 API service
- `dashboard/src/types/bi-v2.ts` - BI V2 type definitions
- `dashboard/src/views/Errors/Forbidden.vue` - May reference BI access

### 3. Shared Frontend (Require Verification)
- Any component importing from `bi-v2` or using `bi.*` permissions
- Dashboard sidebar items referencing BI menus
- Route references to `/bi/v2/*` paths

### 4. Protected Frontend (Must Preserve)
- Invoice PDF/PNG generation components
- WhatsApp invoice sending UI
- QR code scanning/display components
- Payment recording UI
- Order status update UI
- Customer management UI
- Expense recording UI (core, not BI analytics)
- Role/permission management UI
- Global settings UI
- Landing page / authentication UI
- Operational dashboard metrics

## API Contract Preservation

### V1 Endpoints That Must NOT Change
```
/api/v1/auth/login, /api/v1/auth/logout, /api/v1/auth/me, /api/v1/auth/profile, /api/v1/auth/password
/api/v1/dashboard, /api/v1/settings, /api/v1/users, /api/v1/services, /api/v1/service-times
/api/v1/payment-methods, /api/v1/payments, /api/v1/expenses, /api/v1/orders, /api/v1/delivery-tasks
/api/v1/role-permission
```

### V2 BI Endpoints to Remove
All `/api/v2/*` endpoints with `bi.*` permissions, specifically:
- `/api/v2/audit/*`
- `/api/v2/customers/*` (bi.* permissions)
- `/api/v2/expenses/*`
- `/api/v2/finance/*` (p3/p4/p5 paths)
- `/api/v2/kpi/*`
- `/api/v2/dashboard/*` (owner/operational/courier)
- `/api/v2/orders/*` (bi.* permissions)
- `/api/v2/payments/*`
- `/api/v2/refunds/*`
- `/api/v2/regions/*`
- `/api/v2/reports/*`
- `/api/v2/kpi` definitions/metrics

## Implementation Sequence

1. **Phase 1**: Document all BI V2 files for removal
2. **Phase 2**: Separate shared functions (expenses, payments, orders) - keep core, remove BI
3. **Phase 3**: Remove V2 routes, controllers, models, services, stores, components
4. **Phase 4**: Update permissions - remove bi.* permissions, keep operational
5. **Phase 5**: Update frontend - remove BI/V2 views/components, keep operational
6. **Phase 6**: Run regression tests
7. **Phase 7**: Final verification and PR preparation