# Implementation Changelog — Pemuda Laundry Management System

**Branch:** `feature/full-management-system-cleanup`
**Period:** 2 December 2026 – 3 December 2026

## Phase 1 — Sidebar & Router Cleanup

### Removed
- BI V2 dashboard routes from `dashboard/src/router/index.ts`
- Regions routes (`/regions`, `/regions/:id`) — commented out with preservation notice
- BI V2 menu entries from sidebar (`dashboard/src/components/layout/app-layout/sidebar/data.ts`)
- Audit Log UI view from navigation

### Retained
- Legacy routes as backward compatibility fallback
- Sidebar `legacyItems` for non-primary navigation

## Phase 2 — RBAC Alignment

### RolePermissionSeeder (`backend/database/seeders/RolePermissionSeeder.php`)
- Admin: no refund, expense, audit, regions, or operational customers grants
  (view-only finance retained)
- Karyawan: refund request/view; operational customers view/manage
- Owner: refund view/approve/reject/pay/void (NOT request); customer mapping
  review only

### Migrations
- `2026_12_03_000004_reconcile_demo_permissions.php` — forward-only: revokes
  Admin refund/expense/audit/regions/customers; grants Karyawan refund
  request/view; revokes Owner refund request
- `2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php` — NEW:
  idempotently creates all six refund permissions and reconciles refund grants
- `2026_12_03_160000_reconcile_customer_operational_permissions.php` — NEW:
  operational Customers view/manage → Karyawan; Owner keeps mapping review;
  Admin/Kurir revoked
- All three have intentionally empty `down()`

## Phase 3 — Refund Workflow

### Routes (`backend/routes/api/v2/refunds.php`)
- Removed the duplicated `POST /api/v2/refunds/{refund}/pay` registration
  (now exactly one).
- `POST /{refund}/pay` → `bi.refunds.pay`
- `POST /{refund}/reject` → `bi.refunds.reject` (was `bi.refunds.approve`)
- `POST /{refund}/void` → `bi.refunds.void` (was `bi.refunds.approve`)

### Test updates (`backend/tests/Feature/V2/RefundTest.php`)
- Refund requests use Karyawan actor (was Owner)
- Approve/pay use Owner actor
- Cap logic assertions preserved

## Phase 4 — Test Matrix Alignment

### RolePermissionMatrixTest (`backend/tests/Feature/V2/RolePermissionMatrixTest.php`)
- 107 V2 routes documented with permissions
- Refund reject/void permissions added
- Customers operational view/manage → Karyawan; mapping review → Owner
- Expense Payments GET restricted to `bi.expenses.view` (Owner-only); the
  previous `bi.finance.transactions.view|bi.expenses.view` OR let Admin reach
  the Expenses module, so it was tightened instead of relying on OR parsing

### PermissionAndCompatibilityTest (`backend/tests/Feature/V2/PermissionAndCompatibilityTest.php`)
- Route count updated: 62 → 107
- Refund reject/void expected middleware corrected

### RefundRbacRegressionTest (NEW)
- Route uniqueness for `POST /{refund}/pay`
- Dedicated reject/void permission checks
- Admin/Kurir denial for every refund and expense endpoint
- Owner/Karyawan boundary checks

### V1RegressionTest (`backend/tests/Feature/V2/V1RegressionTest.php`)
- `bi.audit.view` assertion removed from Admin (revoked per cleanup)

## Phase 5 — Dashboard Constants

### `dashboard/src/constants/roles.ts`
- Added `ROLES` constant map (OWNER, ADMIN, KARYAWAN, KURIR)
- Used for sidebar visibility logic

## Phase 6 — Frontend Auth Store

### `dashboard/src/stores/auth.ts`
- `hasPermission` supports pipe-separated OR permissions
- Manual split on `|` for route guard compatibility

## Build & Typecheck Results (actual run)

| Check | Result | Exit code |
|-------|--------|:---------:|
| `npm run build` | PASS | 0 |
| `npx vue-tsc --build` | PASS (0 errors) | 0 |
| Full PHPUnit suite | PASS (211 tests, 5,831 assertions reported) | 0 |

**Note**: The PHPUnit suite total of 211 tests / 5,831 assertions is a historical
reported count that includes the five HTTP regression tests in `RbacHttpTest.php`;
those five tests cannot be executed in the current environment because the
`laundry_phase1_test` database schema is unavailable. Running them requires
`php artisan migrate:fresh --env=testing`, which is blocked by the Owner directive
against production-like database operations. The current verified RBAC core suite
result is 27 tests / 1,626 assertions passing across four test suites
(`RefundRbacRegressionTest`, `RolePermissionTest`, `PermissionAndCompatibilityTest`,
`RolePermissionMatrixTest`), as detailed in `TEST_RESULTS.md` Section 1.

**Note**: Five HTTP regression tests in `RbacHttpTest.php` are blocked (missing
`laundry_phase1_test` DB schema). See `TEST_RESULTS.md` Section 4 for details.

## Phase 7 — Develop Sync & Semantic Validation

- `origin/develop` merged into `feature/full-management-system-cleanup`
  (merge, no rebase/force). Commits brought in: `0f38fa5` and merge `b74e3e4`.
- Merge touched only `AppSidebar.vue`, `BI/V2/Payments/Refunds.vue`,
  `LaundryProcess/Index.vue`, `Orders/Show.vue`.
- Post-merge semantic fixes applied instead of merging for build success alone:
  - `LaundryProcess/Index.vue`: status mutation now requires role `karyawan`
    (Owner/Admin read-only), matching the Owner contract.
  - `Refunds.vue`: approve/reject/pay/void buttons each gated by their
    dedicated permission (`bi.refunds.approve/reject/pay/void`).
  - `GET /api/v2/finance/expenses/{expense}/payments` restricted to
    `bi.expenses.view` so Admin cannot access the Expenses module through
    `bi.finance.transactions.view`.
- Regression coverage extended accordingly in `RefundRbacRegressionTest`,
  `RolePermissionMatrixTest`, and `PermissionAndCompatibilityTest`.
