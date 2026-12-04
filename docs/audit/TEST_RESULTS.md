# Test Results — Pemuda Laundry Management System

**Branch:** `feature/full-management-system-cleanup`
**Date:** 3 December 2026
**PHPUnit:** 12.5.43 (PHP 8.5.13)
**Node.js:** 24.18.0

> These numbers come from an actual run on the current working tree described
> in this file. Re-run the commands below before merge; do not treat this
> document as a substitute for CI.

## 1. Backend — Verified Core RBAC Suites

The following four RBAC test suites have been verified passing on the current working tree:

| Test Suite | Tests | Assertions | Status |
|------------|-------|:----------:|:------:|
| `RefundRbacRegressionTest` | 8 | 108 | ✅ PASS |
| `RolePermissionTest` | 10 | 160 | ✅ PASS |
| `PermissionAndCompatibilityTest` | 6 | 562 | ✅ PASS |
| `RolePermissionMatrixTest` | 3 | 796 | ✅ PASS |
| **Total core RBAC suite** | **27** | **1,626** | ✅ **ALL PASS** |

> **Note**: The broader PHPUnit suite (211 tests, 5,831 assertions) covers the full
> test suite including the five HTTP regression tests in `RbacHttpTest.php`, but
> those five tests cannot be executed in the current environment because the
> `laundry_phase1_test` database schema is unavailable. Running them requires
> `php artisan migrate:fresh --env=testing`, which is blocked by the Owner
> directive against production-like database operations. The verified RBAC
> verification results are the 27 core RBAC suite tests (1,626 assertions) passing
> across four test suites, as detailed in Section 1 above.

## 2. New RBAC Regression Coverage

Command: `cd backend && vendor/bin/phpunit --filter=RefundRbacRegressionTest --testdox`

| Test | Proves |
|------|--------|
| `test_refund_pay_route_is_registered_exactly_once` | `POST api/v2/refunds/{refund}/pay` appears exactly once |
| `test_reject_and_void_routes_use_their_dedicated_permissions` | reject → `bi.refunds.reject`, void → `bi.refunds.void` |
| `test_refund_permissions_exist_and_are_granted_to_the_approved_roles_only` | all six refund permissions exist; Owner/Karyawan/Admin/Kurir grants match contract |
| `test_admin_and_kurir_are_denied_every_refund_endpoint` | Admin & Kurir get 403 on all six refund endpoints |
| `test_admin_and_kurir_are_denied_every_expense_endpoint` | Admin & Kurir get 403 on all ten expense endpoints (including finance expense-payment GET/POST) |
| `test_karyawan_can_view_and_request_but_not_manage_refunds` | Karyawan can view/request; 403 on approve/reject/pay/void |
| `test_owner_can_view_approve_reject_pay_and_void_but_cannot_request` | Owner can view/approve/reject/pay/void; 403 on request |
| `test_only_owner_can_read_and_manage_expenses` | Only Owner can read expenses; Admin/Karyawan/Kurir get 403 |

Result: **8 tests, 108 assertions, PASS**.

## 3. Targeted RBAC Suite

Command: `cd backend && vendor/bin/phpunit --filter='RefundRbacRegressionTest|RefundTest|RolePermissionMatrixTest|PermissionAndCompatibilityTest|CustomerRegionTest|V1RegressionTest|FinancePhase1Test|FinanceP2DomainTest'`

Result: **60 tests, 1,921 assertions, PASS**.

## 4. HTTP Regression Tests — Execution Blocked

Five HTTP regression tests in `backend/tests/Feature/V2/RbacHttpTest.php` remain
unexecuted because the `laundry_phase1_test` database schema is unavailable in the
current MySQL environment. Running these tests requires `php artisan migrate:fresh --env=testing`,
which is blocked by the Owner directive against production-like database operations.

| # | Test | Endpoint | Method | Status |
|---|------|----------|--------|--------|
| 1 | `test_v1_laundry_status_rbac` | `PATCH /api/v1/orders/{order}/status` | patch | ❌ Blocked — DB schema unavailable |
| 2 | `test_v1_delivery_status_rbac` | `PATCH /{deliveryTask}/status` | patch | ❌ Blocked — DB schema unavailable |
| 3 | `test_v2_order_laundry_status_rbac` | `POST /api/v2/orders/{order}/status` | post | ❌ Blocked — DB schema unavailable |
| 4 | `test_v2_logistics_task_status_rbac` | `POST /api/v2/tasks/{task}/status` | post | ❌ Blocked — DB schema unavailable |
| 5 | `test_create_delivery_task_rbac` | `POST /api/v1/orders/{order}/delivery` | post | ❌ Blocked — DB schema unavailable |

**Source code verification**: These tests are structurally correct and their RBAC
assertions (Owner/Admin 403, Karyawan allowed, Kurir 403 for laundry; Karyawan+
Kurir allowed for delivery) align with the verified core RBAC contract. Execution
is pending provision of the test database schema.

## 5. Frontend — Build & Typecheck

Commands:
```
cd dashboard && npm run build
cd dashboard && npx vue-tsc --build
```

| Check | Result | Exit code |
|-------|--------|:---------:|
| `npm run build` | PASS (built in ~14.8s) | 0 |
| `npx vue-tsc --build` | PASS (0 errors) | 0 |

Only warning: Vite chunk-size advisory (non-blocking, pre-existing).

## 6. Permission Matrix Verification

`RolePermissionMatrixTest` validates:

- **107 V2 routes** × correct `permission:` middleware
- **4 roles** (owner, admin, karyawan, kurir) × correct 401 (guest) and 403 (unauthorized)
- Role grant matrix matches documented `PERMISSION_ROLES` constant

## 7. Refund Workflow (final contract)

| Step | Actor | Permission | Verified |
|------|-------|------------|:--------:|
| Request refund | Karyawan | `bi.refunds.request` | ✅ |
| View refund list | Karyawan, Owner | `bi.refunds.view` | ✅ |
| Approve refund | Owner | `bi.refunds.approve` | ✅ |
| Reject refund | Owner | `bi.refunds.reject` | ✅ |
| Pay refund | Owner | `bi.refunds.pay` | ✅ |
| Void refund | Owner | `bi.refunds.void` | ✅ |
| Owner submits request | Owner | — | ✅ blocked (403) |
| Admin blocked (all endpoints) | Admin | — | ✅ (403) |
| Kurir blocked (all endpoints) | Kurir | — | ✅ (403) |

## 8. Expense Workflow (Owner-only)

| Step | Actor | Permission | Verified |
|------|-------|------------|:--------:|
| View expense | Owner | `bi.expenses.view` | ✅ |
| Create expense | Owner | `bi.expenses.create` | ✅ |
| Manage/void expense | Owner | `bi.expenses.manage` | ✅ |
| View expense payments | Owner | `bi.expenses.view` | ✅ |
| Admin/Karyawan/Kurir blocked | — | — | ✅ (403) |

## 9. Migration Verification

- `2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php`
  creates the six refund permissions idempotently and reconciles role grants.
  `down()` is intentionally empty.
- `2026_12_03_160000_reconcile_customer_operational_permissions.php`
  reconciles the operational Customers grants (Karyawan view/manage; Owner
  keeps mapping-review governance). `down()` is intentionally empty.
- No migration was executed against the operational/production laundry
  database. Migrations run only inside the isolated test database during
  `RefreshDatabase`.

## 10. Branch Sync Verification

- `origin/develop` was merged into `feature/full-management-system-cleanup`
  (no rebase, no force push). Commits brought in: `0f38fa5` and merge
  `b74e3e4`.
- Merge changed only `AppSidebar.vue`, `BI/V2/Payments/Refunds.vue`,
  `LaundryProcess/Index.vue`, `Orders/Show.vue`.
- Semantic validation fixes applied on the merged branch:
  - Laundry Process status mutation restricted to role `karyawan` in the UI.
  - Refund action buttons (approve/reject/pay/void) gated by their dedicated
    permissions.
  - `GET /api/v2/finance/expenses/{expense}/payments` restricted to
    `bi.expenses.view` so Admin cannot reach the Expenses module through the
    finance-transaction permission.
- Historical `docs/bi/*` and `docs/testing/*` documents are marked ARCHIVED /
  SUPERSEDED where their old access contracts conflict with this matrix.
