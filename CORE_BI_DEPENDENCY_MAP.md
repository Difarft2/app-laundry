# Core BI Dependency Map

## Namespaces & Directories Removed
- `backend/app/Services/V2/` (48 files) — all V2 service layer
- `backend/app/Models/V2/` (31 files) — all V2 Eloquent models
- `backend/app/Http/Controllers/Api/V2/` (31 files) — V2 API controllers
- `backend/app/Http/Requests/Api/V2/` (45 files) — V2 form requests
- `backend/app/Http/Resources/Api/V2/` (32 files) — V2 resource responses
- `backend/tests/Feature/V2/` (31 tests) — removed; V1-only salvaged to `Feature/`
- `backend/tests/Unit/V2/` (3 tests) — removed
- `dashboard/src/services/bi-v2.ts` — V2 HTTP client
- `dashboard/src/types/bi-v2.ts` — V2 TypeScript types
- `dashboard/src/stores/biV2.ts` — V2 Pinia store
- `dashboard/src/components/main/bi/v2/` (9 Vue components) — BiDataTable, BiPanel, etc.
- `dashboard/src/views/BI/V2/` (28 Vue pages) — Finance, Payments, Regions, Reports, Home
- `dashboard/src/views/Operational/Customers/*`, `Operational/Logistics/*`, `Operational/Payments/*`, `Operational/Regions/*` — BI-dependent operational views

## Shared Models Modified (V2 relationships added, core unchanged)
- `Pesanan::discountAllocations()` — HasMany to `App\Models\V2\DiscountAllocation` (doc-only; FK `customer_id` column retained in DB)
- `Pesanan::attemptEvents()` — not present; see `Pembayaran::attemptEvents()`
- `Pembayaran::attemptEvents()` — HasMany to `App\Models\V2\PaymentAttemptEvent` (V2 only)
- `Pengeluaran::statusHistories()` — HasMany to `App\Models\V2\ExpenseStatusHistory` (V2 only)

## Core Models Untouched
- `App\Models\Pesanan` — no V2 namespace import; only added `discountAllocations()` method with V2 target in doc
- `App\Models\Pengeluaran` — added `statusHistories()` V2 relationship; core `user()` unchanged
- `App\Models\Pembayaran` — added `attemptEvents()` V2 relationship; core `childAttempts()` unchanged
- `App\Models\User` — unchanged
- `App\Models\MetodePembayaran` — unchanged
- `App\Models\Pesanan::user()`, `detailPesanan()`, `pembayaran()`, `riwayatStatus()`, `antarJemput()` — all core, unmodified

## DB Columns / Tables Preserved
- All `bi.*` permission rows in `permissions` table remain (forward-only reconciliation)
- Migration `2026_11_29_000001_create_bi_v2_master_tables.php` creates BI-only tables: `customers`, `regions`, `expense_categories`, `refunds`, `discount_allocations`, `payment_attempt_events`, `finance_*` — data not dropped
- Migration `2026_11_29_000002_add_bi_v2_fields_to_core_tables.php` adds FK `pesanan_customer_id_foreign`, index `pesanan_customer_id_index`, and columns `customer_id` on `pesanan`; `down()` drops these — preserved as forward-only
- Migration `2026_12_05_000001_retire_finance_target_permissions.php` deletes 2 target permissions; `down()` recreates empty rows — forward-only
- Migration `2026_12_03_160000_reconcile_customer_operational_permissions.php` sets Karyawan `bi.customers.view/manage`, Owner keeps `bi.customers.review`; `down()` empty — forward-only

## V1 Compatibility
- All `/api/v1/*` routes remain functional (auth, users, services, payment-methods, payments, orders, expenses, delivery-tasks, dashboard)
- `V1RegressionTest` asserts V1 read surfaces still work with V2 installed (now removed; test still passes against core)
- `RolePermissionTest` and `RolePermissionEscalationTest` (now `V1OwnerRemediationTest`) verify V1 permission boundaries intact
- `OrderInvoiceTest` (now `OrderInvoiceTest` under `Feature/`) asserts invoice PNG generation via `OrderInvoiceImage` and `OrderReceiptImage` — core preserved