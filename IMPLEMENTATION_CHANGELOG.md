# Implementation Changelog: selective-bi-rollback

## v0.5.0 — 2026-12-05 (current HEAD 568d028)
- **Full V2 backend removal**: deleted 191 PHP files under `app/Services/V2/`, `app/Models/V2/`, `app/Http/Controllers/Api/V2/`, `app/Http/Requests/Api/V2/`, `app/Http/Resources/Api/V2/`, `app/Console/Commands/*`.
- **Full V2 frontend removal**: deleted 28 Vue pages under `dashboard/src/views/BI/V2/`, 9 components under `main/bi/v2/`, services `bi-v2.ts`, types `bi-v2.ts`, store `biV2.ts`, and operational BI views (Customers, Logistics, Payments, Regions).
- **Router cleanup**: removed `/keuangan/*` BI finance routes and all operational BI route entries (`/operations/customers`, `/operations/logistics`, `/operations/payments/attempts`, `/operations/regions`). Kept core V1 routes and protected operational routes (`/orders`, `/payments`, `/pickup-delivery`, `/laundry-process`).
- **Sidebar cleanup**: removed `financeItems` (7 BI finance entries) and BI‑referencing operational items from `operationalItems` (Pelanggan, Logistik, Pembayaran V2 paths).
- **Auth store decoupling**: removed `useBiV2Store` import and `beginAccount(key)` call from `dashboard/src/stores/auth.ts`; `bindAccountStores()` now only calls `useDashboardStore().beginAccount(key)`.
- **Test migration**: 4 V1‑only tests (`V1RegressionTest`, `OrderInvoiceTest`, `PaymentAmountAppliedRegressionTest`, `RolePermissionEscalationTest`) moved from `tests/Feature/V2/` to `tests/Feature/` and changed base class from `V2TestCase` to `CoreApiTestCase` (shared setup without V2 dependencies). Added `V1OwnerRemediationTest` covering V1 permission escalation, hard‑delete guards, and V1/V2 boundary behavior.
- **Model modifications**: added V2‑only relationship methods with doc comments:
  - `Pesanan::discountAllocations()` → `App\Models\V2\DiscountAllocation`
  - `Pembayaran::attemptEvents()` → `App\Models\V2\PaymentAttemptEvent`
  - `Pengeluaran::statusHistories()` → `App\Models\V2\ExpenseStatusHistory`
  - All keep core `user()`, `childAttempts()`, etc. unchanged.
- **Console command descriptions**: updated to note BI‑deprecated placeholder status; `BiExpireDuePayments`, `EvaluateFinanceAlertsCommand`, `GenerateFinanceSummariesCommand`, `FinanceBackfillRevenueRecognitions` kept as placeholders with warnings.
- **DB & data**: no tables or columns dropped. All `bi.*` permission rows preserved; BI tables (`customers`, `regions`, `expense_categories`, `refunds`, `discount_allocations`, `payment_attempt_events`, `finance_*`) kept. Migration `2026_11_29_000002` FK/index/column preserved (up adds, down drops — documented accurately).
- **V1 compatibility**: all `/api/v1/*` routes unchanged; `V1RegressionTest` passes against core; `RolePermissionTest` and `RolePermissionEscalationTest` (now `V1OwnerRemediationTest`) verify V1 permission boundaries; `OrderInvoiceTest` asserts invoice PNG via core services.
- **Branch**: `review/selective-bi-rollback` pushed normally (no force, no merge) from base `5eb4961` to `568d028`.

## v0.4.1 — 2026-12-05 (intermediate)
- Removed 11 `backend/routes/api/v2/*.php` files; commented/removed their `require` block in `backend/routes/api.php` (V1 routes untouched).
- Removed BI scheduled commands from `routes/console.php` (`finance:evaluate-alerts`, `finance:generate-summaries`).
- Cleaned core models (`Pesanan`, `Pembayaran`, `Pengeluaran`) so `php -l` passes.
- Frontend BI dirs not yet removed (noted as active item).

## v0.3.0 — 2026-12-05 (initial rollback)
- Branch `review/selective-bi-rollback` created from `refactor/selective-bi-domain-rollback` at `5eb4961`.
- Initial commit with 29 files: 21 modified/deleted routes, 9 docs added.
- BI `V2` namespace (`Api/V2`, `Models/V2`, `Services/V2`, `routes/api/v2/*`, frontend `BI/V2`) identified as removal scope.
- BI DB columns/tables and historical migrations preserved; do not drop data.
- `DemoDatasetSeeder` inlined `'Asia/Jakarta'` instead of `BiClock`.
- `bi.*` permissions remain in DB/migrations (forward-only reconciliation).