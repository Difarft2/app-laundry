# Migration Cleanup Plan — Pemuda Laundry Management System

**Branch:** `feature/full-management-system-cleanup`
**Policy:** No destructive migrations. All historical data, audit trails, and table structures preserved.

## 1. Principle

Keep all legacy tables and migrations. No `dropTable`, `dropColumn`, or data-deleting migration operations. Historical relations (regions, audit logs, BI V2) remain in the database even when removed from UI navigation.

## 2. Migrations Preserved (ALL)

| Migration | Status | Reason |
|-----------|--------|--------|
| All BI V2 permission migrations | Preserved | Backward compatibility |
| Region table migrations | Preserved | Historical region relations |
| Audit trail migrations | Preserved | Audit trail integrity |
| Refund/expense migrations | Preserved | Financial history |
| All V1/V2 schema migrations | Preserved | No schema regression |

## 3. Migration Modified

| Migration | Change |
|-----------|--------|
| `database/migrations/2026_11_29_000003_add_bi_v2_permissions.php` | Added `bi.refunds.pay` permission row |
| `database/migrations/2026_12_03_000004_reconcile_demo_permissions.php` | NEW — forward-only permission reconciliation (Admin/Karyawan/Owner grant/revoke) |

## 4. No Data Changes

- No production data backfill
- No production data deletion
- No data type changes on existing columns
- Test database isolated (`laundry_phase1_test`, refreshed per test run)

## 5. Rollback Policy

`2026_12_03_000004_reconcile_demo_permissions.php` has empty `down()` intentionally — rollback would re-grant withdrawn Admin permissions, violating Owner-approved contract. All other migrations retain standard reversible `down()` where applicable.

## 6. Verification

- PHPUnit suite: 203/203 PASS (includes `RolePermissionMatrixTest` validating 107 routes)
- No migration failures on test database reset

→ Skipped: none. Migration policy is preservation-only; no destructive operations planned.
→ Next: write FEATURE_MATRIX.md and TEST_RESULTS.md, then commit.
