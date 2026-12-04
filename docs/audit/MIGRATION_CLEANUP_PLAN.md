# Migration Cleanup Plan — Pemuda Laundry Management System

**Branch:** `feature/full-management-system-cleanup`
**Policy:** No destructive migrations. All historical data, audit trails, and
table structures preserved. **Do not run migrations against the operational /
production laundry database.**

## 1. Principle

- Keep all legacy tables and migrations.
- No `dropTable`, `dropColumn`, or data-deleting migration operations.
- Historical relations (regions, audit logs, BI V2) remain in the database even
  when removed from UI navigation.
- Permission reconciliation is **forward-only**. Do not rely on edits to an
  already-run migration to repair existing databases.

## 2. Refund/Customer Permission Migration Ordering

Apply in filename/timestamp order. Only permission and `role_has_permissions`
rows are touched; no business data is changed.

| Order | Migration | Purpose | `down()` |
|------:|-----------|---------|----------|
| 1 | `2026_11_29_000003_add_bi_v2_permissions.php` | Base BI V2 permissions + initial role grants | reversible |
| 2 | `2026_12_03_000004_reconcile_demo_permissions.php` | Revoke Admin refund/expense/audit/regions/customers; grant Karyawan refund request/view; revoke Owner refund request | empty |
| 3 | `2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php` | **NEW** — idempotently ensure all six refund permissions exist; Owner view/approve/reject/pay/void; Karyawan request/view; Admin/Kurir revoked | empty |
| 4 | `2026_12_03_160000_reconcile_customer_operational_permissions.php` | **NEW** — Customers view/manage → Karyawan; Owner mapping review only; Admin/Kurir revoked | empty |

Why these new migrations exist:

- `2026_11_29_000003_add_bi_v2_permissions.php` was the base migration that
  initially added BI V2 permissions. Between commit `ffb436b` (216 lines) and
  `c934a7f` (219 lines), three permission entries were added:
  `bi.orders.update-status`, `bi.delivery.update-status` (to owner), and
  `bi.delivery.update-status` (to kurir). Databases that ran the
  `ffb436b` version never received these three entries; editing that migration
  again cannot repair those databases.
- `2026_12_03_000004_reconcile_demo_permissions.php` only revokes/grants
  permissions that already exist; it does not create missing permission rows.
- `2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php` is NEW:
  idempotently ensures all six refund permissions exist; grants Owner
  view/approve/reject/pay/void; grants Karyawan request/view; revokes
  Admin/Kurir; empty `down()`.
- `2026_12_03_160000_reconcile_customer_operational_permissions.php` is NEW:
  operational Customers view/manage → Karyawan; Owner retains mapping review;
  Admin/Kurir revoked; empty `down()`.
- The new migrations (154010, 160000) are additive/idempotent
  (`updateOrInsert`) and therefore safe whether the database is fresh or old.

## 3. Old Database vs Fresh Install

| Scenario | Result |
|----------|--------|
| Fresh install (all migrations) | All six refund permissions created; Owner/Karyawan/Admin/Kurir grants match contract; customers reconciled |
| Old DB that ran pre-edit `2026_11_29_000003` (missing `pay`/`reject`/`void`) | New `154010` creates missing permissions and grants them correctly |
| Old DB that ran `2026_12_03_000004` | New `154010` and `160000` are idempotent; no duplicate pivot rows |
| Old DB with extra Admin/Kurir refund grants | New `154010` revokes them |
| Old DB with Owner `bi.refunds.request` | New `154010` revokes it |
| Old DB with Owner `bi.customers.manage` | New `160000` revokes it; Owner keeps `bi.customers.review` |

## 4. Migration Modified vs Added

| Migration | Status | Change |
|-----------|--------|--------|
| `2026_11_29_000003_add_bi_v2_permissions.php` | Existing (historical edit) | 216 lines at `ffb436b`; +3 lines between `ffb436b` and `c934a7f` (219 lines); not relied on for old DBs |
| `2026_12_03_000004_reconcile_demo_permissions.php` | Existing | Forward-only reconciliation |
| `2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php` | NEW | Refund permission creation + grant reconciliation |
| `2026_12_03_160000_reconcile_customer_operational_permissions.php` | NEW | Operational Customers grant reconciliation |

## 5. No Data Changes

- No production data backfill
- No production data deletion
- No data type changes on existing columns
- No migration executed against the operational laundry DB
- Test database is isolated per test run; `laundry_phase1_test` schema
  unavailable in current MySQL environment, preventing execution of five HTTP
  regression tests in `RbacHttpTest.php` (see `TEST_RESULTS.md` Section 4).

## 6. Rollback Policy

The three reconciliation migrations (`000004`, `154010`, `160000`) have empty
`down()` intentionally — rollback would re-grant withdrawn permissions and
violate the Owner-approved contract.

## 7. Verification

- Core RBAC suites verified passing in current environment: `RefundRbacRegressionTest`
  (8/8, 108 assertions), `RolePermissionTest` (10/10, 160 assertions),
  `PermissionAndCompatibilityTest` (6/6, 562 assertions),
  `RolePermissionMatrixTest` (3/3, 796 assertions). Total: 27 tests, 1,626 assertions,
  ALL PASS.
- The PHPUnit suite reported total (211 tests, 5,831 assertions) is a historical
  run count that includes the five HTTP regression tests in `RbacHttpTest.php`;
  those five tests cannot be executed in the current environment because the
  `laundry_phase1_test` database schema is unavailable. See `TEST_RESULTS.md`
  Section 4 for the blocked test details.
- No migration was run on an operational database. Merge readiness is not declared
  here.
