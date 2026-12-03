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
- Admin: removed expense, refund, audit, regions permissions (view-only finance retained)
- Karyawan: added `bi.refunds.request`, `bi.refunds.view`, `bi.customers.view`
- Owner: removed `bi.refunds.request`, `bi.customers.view` (per Owner-approved contract)

### Migration (`2026_12_03_000004_reconcile_demo_permissions.php`)
- Forward-only: revokes Admin refund/expense/audit/regions permissions
- Grants Karyawan refund request/view/customers view
- Revokes Owner refund request and customers view
- `down()` intentionally empty

## Phase 3 — Refund Workflow

### Routes (`backend/routes/api/v2/refunds.php`)
- `POST /api/v2/refunds/{refund}/pay` → `bi.refunds.pay` (was `bi.refunds.approve`)

### Test updates (`backend/tests/Feature/V2/RefundTest.php`)
- Refund requests use Karyawan actor (was Owner)
- Approve/pay use Owner actor
- Cap logic assertions preserved

## Phase 4 — Test Matrix Alignment

### RolePermissionMatrixTest (`backend/tests/Feature/V2/RolePermissionMatrixTest.php`)
- 107 V2 routes documented with permissions
- Permission-to-role matrix updated per Owner decisions
- OR permission parsing verified (`bi.finance.transactions.view|bi.expenses.view`)

### PermissionAndCompatibilityTest (`backend/tests/Feature/V2/PermissionAndCompatibilityTest.php`)
- Route count updated: 62 → 107
- All V2 routes listed with expected permissions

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

## Build & Typecheck Results

| Check | Result |
|-------|--------|
| `npm run build` | PASS |
| `npx vue-tsc --build` | PASS (0 errors) |
| PHPUnit suite | PASS (203/203) |

→ Skipped: none. Implementation complete across all six phases.
→ Next: write remaining audit docs and commit.
