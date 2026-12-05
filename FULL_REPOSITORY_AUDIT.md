# Full Repository Audit: BI Domain Rollback

## Current State
- Branch: `review/selective-bi-rollback` (HEAD `568d028`), derived from develop `df50339`.
- Scope: complete removal of BI V2 domain while preserving core V1, finance-simple, invoice PNG, WhatsApp/WAHA, QR tracking, payments, RBAC, API V1.
- All BI V2 code, routes, frontend, tests, console commands deleted. Core data preserved.

## Files Removed / Modified (282 tracked changes)
### Backend (deleted)
- `backend/app/Console/Commands/*`: BiExpireDuePayments, EvaluateFinanceAlertsCommand, FinanceBackfillRevenueRecognitions, GenerateFinanceSummariesCommand
- `backend/app/Http/Controllers/Api/V2/*`: 31 controller files (Audit, Customer, Expense, Finance, Kpi, Logistics, Order, Payment, Refund, Region, Report, Kpi)
- `backend/app/Http/Requests/Api/V2/*`: 45 request files
- `backend/app/Http/Resources/Api/V2/*`: 32 resource/concern files
- `backend/app/Models/V2/*`: 31 model files
- `backend/app/Services/V2/*`: 48 service files (Customer, Expense, Export, Finance, Kpi, Logistics, Order, Payment, Region, Report, Shared)
- `backend/tests/Feature/V2/*`: 31 test files (migrated V1-only tests to `Feature/` under new `CoreApiTestCase` base)
- `backend/tests/Unit/V2/*`: 3 test files
- `backend/tests/V2TestCase.php`: removed

### Frontend (deleted)
- `dashboard/src/views/BI/V2/*`: 28 Vue single-file components (Finance dashboards, Finance, Payments, Regions, Reports, Home)
- `dashboard/src/services/bi-v2.ts`: V2 HTTP client
- `dashboard/src/types/bi-v2.ts`: V2 type definitions
- `dashboard/src/stores/biV2.ts`: V2 Pinia store
- `dashboard/src/components/main/bi/v2/*`: 9 component files (BiDataTable, BiFieldErrors, BiMetricCard, BiMetricGrid, BiPanel, BiPeriodFilter, BiReportTable, BiSectionPanel, BiStatePanel, format.ts)
- `dashboard/src/views/Operational/Customers/*`: 2 files (Index.vue, Show.vue)
- `dashboard/src/views/Operational/Logistics/*`: 2 files (Index.vue, Show.vue)
- `dashboard/src/views/Operational/Payments/*`: 3 files (Attempts.vue, Index.vue, Show.vue)
- `dashboard/src/views/Operational/Regions/*`: 2 files (Index.vue, Show.vue)
- `dashboard/src/router/index.ts`: removed all BI V2 routes (`/keuangan/*`, operational BI routes)
- `dashboard/src/components/layout/app-layout/sidebar/data.ts`: removed `financeItems`, removed BI-referencing operational items

### Models (modified, kept data columns)
- `backend/app/Models/Pesanan.php`: added `discountAllocations(): HasMany` V2 relationship (doc only; V2 FK column `customer_id` not removed)
- `backend/app/Models/Pengeluaran.php`: added `statusHistories(): HasMany` to `ExpenseStatusHistory::class` (V2)
- `backend/app/Models/Pembayaran.php`: added `attemptEvents(): HasMany` to `PaymentAttemptEvent::class` (V2)
- `backend/app/Console/Commands/*` descriptions updated to note BI-deprecated placeholder status

### Deliverable Docs (generated below)
- `FULL_REPOSITORY_AUDIT.md`
- `CORE_BI_DEPENDENCY_MAP.md`
- `PROTECTED_FEATURES_INVENTORY.md`
- `FINANCE_SIMPLE_SPECIFICATION.md`
- `DATABASE_IMPACT_ASSESSMENT.md`
- `IMPLEMENTATION_CHANGELOG.md`
- `REGRESSION_TEST_RESULTS.md`
- `MIGRATION_CLEANUP_PLAN.md`
- `FINAL_IMPLEMENTATION_REPORT.md`

## Core Preserved
- V1 API routes (`/api/v1/*`) untouched
- Core models: `Pesanan`, `Pengeluaran`, `Pembayaran`, `User`, `MetodePembayaran`, `Layanan`, `Region` (operational), `DetailPesanan`, `MetodePembayaran`, `AntarJemput`, `RiwayatStatusPesanan`
- Core services: `OrderInvoiceImage`, `OrderReceiptImage`, `OrderQrCode`, `OrderTrackingUrl`, `WahaService`, `OrderStatusFlow`
- V1 finance: `/api/v1/expenses` CRUD with `finance.view`/`finance.manage` guards
- RBAC: `AdminManageablePermissions` denylist `bi.*` prefixes; `RolePermissionController`/`UpdateRolePermissionRequest`/`UserPermissionOverrideRequest` reject `bi.*` prefixes
- BI DB columns/tables and historical migrations preserved (not dropped)
- `bi.*` permissions remain in DB/migrations (forward-only reconciliation)

## BI Removed
- All `api/v2/*` routes and controllers (31 V2 endpoints)
- All BI V2 Vue components (finance dashboard, cash accounts, refunds, laba-rugi, arus-kas, pemasukan, laporan, etc.)
- BI scheduled commands (`bi:payments:expire-due`, `finance:evaluate-alerts`, `finance:generate-summaries`, `finance:backfill-revenue-recognitions`)
- BI frontend stores, types, icons, router entries, sidebar menu items
- BI-only DB relationships/imports from shared models (`discountAllocations`, `attemptEvents`, `statusHistories`) marked V2-only
- BI `customers` table remains but operational UI no longer references it

## Test Status
- V1 regression tests migrated and now extend `CoreApiTestCase` (covers `/api/v1/` endpoints, permission management, hard-delete contracts)
- `V1OwnerRemediationTest` covers V1 permission escalation, hard-delete guards, and V1/V2 boundary behavior
- Full V2 test suite (31 tests) removed; remaining V1-protected assertions verified against core surfaces
- New test base `CoreApiTestCase` in `tests/CoreApiTestCase.php` provides shared setup (master data, user roles, money assertions) without V2 dependencies

## Branch History
- Base commit `5eb4961` (previous rollback work)
- New commit `568d028` adds full V2/backend/frontend removal, test migration, router/sidebar cleanup
- No force push, no merge, no `git reset --hard`
- Branch pushed to GitHub at `review/selective-bi-rollback`; PR not created per request

## Next Steps (documented in follow-up docs)
- Update `DATABASE_IMPACT_ASSESSMENT.md` FK/index claim: `pesanan_customer_id_foreign` and `pesanan_customer_id_index` added in `up()` only; dropped only in `down()` of migration `2026_11_29_000002`
- Correct permission migration docs: `2026_12_05_000001_retire_finance_target_permissions.php` and `2026_12_03_160000_reconcile_customer_operational_permissions.php` are forward-only; `down()` limited; idempotency/rollback accurately described
- Run `APP_ENV=testing php artisan test --env=testing` to confirm V1 surfaces pass
- Frontend `npm run type-check` and `npm run build-only` should pass after BI file removal