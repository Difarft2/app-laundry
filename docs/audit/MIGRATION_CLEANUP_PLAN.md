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

- `2026_11_29_000003` was edited earlier to include `bi.refunds.pay`. Databases
  that already ran the pre-edit version never received it. Editing that
  migration again cannot repair those databases.
- `2026_12_03_000004` only revokes/grants permissions that already exist; it
  does not create missing permission rows.
- The new migrations are additive/idempotent (`updateOrInsert`) and therefore
  safe whether the database is fresh or old.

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
| `2026_11_29_000003_add_bi_v2_permissions.php` | Existing (historical edit) | Listed `bi.refunds.pay`; not relied on for old DBs |
| `2026_12_03_000004_reconcile_demo_permissions.php` | Existing | Forward-only reconciliation |
| `2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php` | NEW | Refund permission creation + grant reconciliation |
| `2026_12_03_160000_reconcile_customer_operational_permissions.php` | NEW | Operational Customers grant reconciliation |

## 5. No Data Changes

- No production data backfill
- No production data deletion
- No data type changes on existing columns
- No migration executed against the operational laundry DB
- Test database is isolated and refreshed per test run

## 6. Rollback Policy

The three reconciliation migrations (`000004`, `154010`, `160000`) have empty
`down()` intentionally — rollback would re-grant withdrawn permissions and
violate the Owner-approved contract.

## 7. Verification

- Full PHPUnit suite: 211/211 PASS (includes `RolePermissionMatrixTest`
  validating 107 routes and `RefundRbacRegressionTest` validating route
  uniqueness and role denials).
- No migration failures on isolated test database reset.

→ No migration was run on an operational database. Merge readiness is not
declared here.
