# Full Repository Audit — Pemuda Laundry Management System

**Branch:** `feature/full-management-system-cleanup`
**Base:** `develop`
**Audit date:** 3 December 2026

## 1. Scope

Complete overhaul establishing three core domains: Operational Management,
Financial Management, and Administration. BI V2 is removed as a standalone UI
product domain; the backend V2 API is retained as a compatibility surface.

## 2. Domains

### Operational Management
- Dashboard, Pesanan, Pelanggan, Pembayaran, Proses Laundry, Antar-Jemput & Kurir
- Region system removed from navigation and UI; backend historical region
  relations preserved
- Laundry status mutation is Karyawan-only; Owner/Admin are read-only

### Financial Management
- Dashboard Keuangan, Pemasukan, Pengeluaran, Akun Kas, Saldo Awal, Refund,
  Laba Rugi, Laporan Keuangan
- Refund: Karyawan request/view; Owner view/approve/reject/pay/void;
  Admin and Kurir have no access
- Expenses: Owner only; Admin, Karyawan, Kurir have no access
- Backend financial engines, ledger, and audit trails intact

### Administration
- Pengguna, Role & Permission, Persetujuan, Pengaturan Sistem
- Audit Log UI view removed; backend audit trail preserved

## 3. RBAC Enforcement

Roles: Owner, Admin, Karyawan, Kurir.

Enforced at:
- UI sidebar (`dashboard/src/components/layout/app-layout/sidebar/data.ts`)
- Routing guards (`dashboard/src/router/index.ts`)
- Backend middleware (`spatie/laravel-permission` + V2 routes)
- Service layer (`BiAccessService`, `ownerOnly`, `allow`)

## 4. Refund Workflow

Karyawan requests → Owner approves → Owner pays.

Permissions (Owner-approved final contract):
- `bi.refunds.request` → Karyawan only (Owner cannot request)
- `bi.refunds.view` → Karyawan, Owner
- `bi.refunds.approve` → Owner only
- `bi.refunds.reject` → Owner only
- `bi.refunds.pay` → Owner only
- `bi.refunds.void` → Owner only
- Admin and Kurir → no refund permissions

Routes (`backend/routes/api/v2/refunds.php`):
- `POST /{refund}/pay` is registered exactly once.
- `reject` uses `bi.refunds.reject`; `void` uses `bi.refunds.void`.

## 5. Customers

- Operational Customers module (view + create/manage): Karyawan only.
- Owner/Admin/Kurir: no access to the operational module.
- Documented exception: customer mapping-review governance
  (`bi.customers.review`) remains Owner-only.

## 6. Preserved Items (NOT deleted)

- Legacy tables and migrations (all historical data intact)
- Backend V2 API compatibility surface
- BI V2 route definitions
- Backend audit trails (`bi_audit_trails`, refund events)
- Historical region relations
- Financial engine formulas and ledger contracts

## 7. Removed from UI

- BI V2 dashboard views (`BI/V2/Dashboard/*`)
- BI V2 reports/exports
- Regions UI view (`/regions`, `/regions/:id`)
- Audit Log UI view (`BI/V2/Audit/Index.vue`)
- Analytic menu entries from sidebar navigation

## 8. Files Changed (this remediation)

| File | Change |
|------|--------|
| `backend/routes/api/v2/refunds.php` | Removed duplicate `pay` route; `reject` → `bi.refunds.reject`; `void` → `bi.refunds.void`; single `pay` → `bi.refunds.pay` |
| `backend/database/migrations/2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php` | NEW forward-only migration: creates all refund permissions idempotently; grants Owner view/approve/reject/pay/void; grants Karyawan request/view; revokes Admin/Kurir; empty `down()` |
| `backend/database/migrations/2026_12_03_160000_reconcile_customer_operational_permissions.php` | NEW forward-only migration: Customers view/manage → Karyawan; Owner retains mapping review; Admin/Kurir revoked; empty `down()` |
| `backend/tests/Feature/V2/RefundRbacRegressionTest.php` | NEW: route uniqueness, dedicated reject/void permissions, Admin/Kurir denial, Owner/Karyawan boundary tests |
| `backend/tests/Feature/V2/RolePermissionMatrixTest.php` | Refund reject/void permissions, Customers operational grants |
| `backend/tests/Feature/V2/PermissionAndCompatibilityTest.php` | Refund reject/void expected middleware |
| `docs/audit/FEATURE_MATRIX.md` | Reconciled with final refund/expense/customers contract |
| `docs/audit/TEST_RESULTS.md` | Reconciled; actual run results |
| `docs/audit/MIGRATION_CLEANUP_PLAN.md` | Migration ordering + old-DB vs fresh-install matrix |
| `docs/audit/IMPLEMENTATION_CHANGELOG.md` | Corrected refund migration/route notes |

## 9. Decision Log

- **Retain backend V2 API** as compatibility surface; remove deprecated BI V2
  frontend routes and menu entries.
- **Refund:** Karyawan request/view; Owner manage/pay; Admin and Kurir excluded.
- **Expenses:** Owner only.
- **Customers:** Karyawan operational only; Owner mapping review is a separate
  governance exception.
- **Remove Regions and Audit Log UI views** while preserving backend audit
  trails and historical region relations.
- **Forward-only migrations** with empty `down()` for permission reconciliation.

## 10. Status

Implementation findings in this review are closed locally and covered by tests.
Branch sync with `origin/develop` remains a plan only (no merge/rebase).
Merge readiness is **not** declared here; see the final push report.
