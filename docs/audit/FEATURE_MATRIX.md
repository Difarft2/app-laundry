# Feature Matrix — Pemuda Laundry Management System

**Branch:** `feature/full-management-system-cleanup`
**Last updated:** 3 December 2026
**Source of truth:** this file + `backend/tests/Feature/V2/RolePermissionMatrixTest.php`

> Historical BI V2 documents describe the pre-cleanup contract. Where they
> conflict with this file, this file wins. See the ARCHIVED banners on those
> documents.

## 1. Operational Management → UI Mapping

| Feature | UI Route | Permission | Roles |
|---------|----------|------------|-------|
| Dashboard | `/` | `dashboard.view` | owner, admin, karyawan, kurir |
| Orders | `/orders`, `/orders/:id` | `orders.view` | owner, admin, karyawan |
| Customers (operational) | `/customers`, `/customers/:id` | `bi.customers.view` / `bi.customers.manage` | karyawan |
| Laundry Process | `/laundry-process`, `/laundry-process/queue`, `/laundry-process/processing`, `/laundry-process/finishing`, `/laundry-process/history` | `laundry.view` | owner, admin, karyawan (UI mutation Karyawan-only) |
| Pickup-Delivery / Kurir | `/pickup-delivery`, `/pickup-delivery/:id` | `delivery.view` | owner, admin, karyawan, kurir |
| Services | `/services` | `services.view` | all |
| Service Times | `/service-times` | `service-times.view` | all |
| Payment Methods | `/payment-methods` | `payment-methods.view` | all |
| **Regions** | **removed from nav** | — | — (backend retained) |
| **BI V2 Dashboard** | **removed from nav** | — | — |

## 2. Financial Management → UI Mapping

| Feature | UI Route | Permission | Roles |
|---------|----------|------------|-------|
| Dashboard Keuangan | `/keuangan/dashboard` | `bi.finance.dashboard.view` | owner, admin |
| Pemasukan | `/keuangan/pemasukan` | `bi.finance.reports.view` | owner, admin |
| Akun Kas | `/keuangan/akun-kas` | `bi.finance.cash_accounts.manage` | owner |
| Saldo Awal | `/keuangan/saldo-awal` | `bi.finance.cash_accounts.manage` | owner |
| Refund | `/keuangan/refund` | `bi.refunds.view` | karyawan (request/view), owner (view/approve/reject/pay/void) |
| Pengeluaran (Expenses) | `/keuangan/pengeluaran` | `bi.expenses.view` | owner |
| Laba Rugi | `/keuangan/laba-rugi` | `bi.finance.reports.view` | owner, admin |
| Laporan Keuangan | `/keuangan/laporan` | `bi.finance.reports.view` | owner, admin |
| Arus Kas | `/keuangan/arus-kas` | `bi.finance.reports.view` | owner, admin |
| **BI V2 Finance Views** | **removed from nav** | — | — |

## 3. Administration → UI Mapping

| Feature | UI Route | Permission | Roles |
|---------|----------|------------|-------|
| Pengguna | `/admin/pengguna` | `users.view` | owner, admin |
| Role & Permission | `/admin/role-permission` | `roles.manage` | owner, admin |
| Persetujuan | `/admin/persetujuan` | `bi.finance.expense_approval.view` | owner, admin |
| Pengaturan Sistem | `/admin/pengaturan` | `settings.manage` | owner, admin |
| **Audit Log** | **removed from nav** | — | — (backend audit trail retained) |

## 4. Refund Contract (final)

| Action | Owner | Admin | Karyawan | Kurir | Permission |
|--------|:-----:|:-----:|:--------:|:-----:|------------|
| Request | ❌ | ❌ | ✅ | ❌ | `bi.refunds.request` |
| View | ✅ | ❌ | ✅ | ❌ | `bi.refunds.view` |
| Approve | ✅ | ❌ | ❌ | ❌ | `bi.refunds.approve` |
| Reject | ✅ | ❌ | ❌ | ❌ | `bi.refunds.reject` |
| Pay | ✅ | ❌ | ❌ | ❌ | `bi.refunds.pay` |
| Void | ✅ | ❌ | ❌ | ❌ | `bi.refunds.void` |

Owner **cannot** submit a refund request. Admin and Kurir have no refund access.

## 5. Expense Contract (final)

| Action | Owner | Admin | Karyawan | Kurir |
|--------|:-----:|:-----:|:--------:|:-----:|
| View expenses | ✅ | ❌ | ❌ | ❌ |
| Create/manage/void expenses | ✅ | ❌ | ❌ | ❌ |
| Expense categories | ✅ | ❌ | ❌ | ❌ |
| View expense payments | ✅ | ❌ | ❌ | ❌ |

The Expenses **module** (including the expense-payments endpoint
`GET /api/v2/finance/expenses/{expense}/payments`) is Owner-only. Admin retains
the separately approved **finance reporting** view (`bi.finance.reports.view`,
`bi.finance.transactions.view`) for reports/dashboards, not for the Expenses
module.

## 6. Route → Permission Middleware

| Route | Permission |
|-------|-----------|
| `GET api/v2/refunds` | `bi.refunds.view` |
| `POST api/v2/refunds` | `bi.refunds.request` |
| `POST api/v2/refunds/{refund}/approve` | `bi.refunds.approve` |
| `POST api/v2/refunds/{refund}/pay` | `bi.refunds.pay` |
| `POST api/v2/refunds/{refund}/reject` | `bi.refunds.reject` |
| `POST api/v2/refunds/{refund}/void` | `bi.refunds.void` |
| `GET api/v2/expenses` | `bi.expenses.view` |
| `POST api/v2/expenses` | `bi.expenses.create` |
| `POST api/v2/expenses/{expense}/status` | `bi.expenses.manage` |
| `POST api/v2/expenses/{expense}/correct` | `bi.expenses.manage` |
| `POST api/v2/expenses/{expense}/void` | `bi.expenses.manage` |
| `GET api/v2/customers` | `bi.customers.view` |
| `POST api/v2/customers` | `bi.customers.manage` |
| `GET api/v2/customers/mapping-reviews` | `bi.customers.review` |
| `POST api/v2/customers/mapping-reviews/{review}/review` | `bi.customers.review` |
| `GET api/v2/finance/expenses/{expense}/payments` | `bi.expenses.view` |
| `POST api/v2/finance/expenses/{expense}/payments` | `bi.finance.expense_payment.manage` |

`POST api/v2/refunds/{refund}/pay` is registered **exactly once** (regression
test: `RefundRbacRegressionTest::test_refund_pay_route_is_registered_exactly_once`).

## 7. Customers Contract

- Operational Customers module (view + create/manage): **Karyawan only**.
- Owner/Admin/Kurir: no access to the operational Customers module.
- Exception (kept intentionally and documented, not hidden):
  `bi.customers.review` — customer mapping-review governance remains
  **Owner-only** because it is a data-governance action, not the operational
  module. Covered by `CustomerRegionTest`.

## 8. Regions & Audit

- Regions: UI, route, menu removed. Backend routes/permissions and historical
  relations retained. Owner retains backend-only access.
- Audit: Audit Log UI removed for all roles. Backend audit trails
  (`bi_audit_trails`, refund events, financial audit) retained.

## 9. Access Control Summary

| Module | Owner | Admin | Karyawan | Kurir |
|--------|:-----:|:-----:|:--------:|:-----:|
| Refund request | ❌ | ❌ | ✅ | ❌ |
| Refund view | ✅ | ❌ | ✅ | ❌ |
| Refund approve/reject/pay/void | ✅ | ❌ | ❌ | ❌ |
| Expense view/manage | ✅ | ❌ | ❌ | ❌ |
| Customers (operational) | ❌ | ❌ | ✅ | ❌ |
| Customers (mapping review) | ✅ | ❌ | ❌ | ❌ |
| Regions UI | ❌ | ❌ | ❌ | ❌ |
| Audit Log UI | ❌ | ❌ | ❌ | ❌ |
| Finance dashboard/reports | ✅ | ✅ | ❌ | ❌ |
| Laundry status mutation | ❌ | ❌ | ✅ | ❌ |
| Delivery task status mutation (V1 `/status`) | ❌ | ❌ | ✅ | ✅ |

## 10. Laundry & Delivery Mutation Notes

- **Laundry Process** is readable by Owner/Admin/Karyawan. The UI status
  mutation is enforced to **Karyawan only** in
  `dashboard/src/views/LaundryProcess/Index.vue` (`canUpdateStatus` requires
  role `karyawan`). Owner/Admin see the board read-only.
- Backend V2 `POST /api/v2/orders/{order}/status` uses
  `bi.orders.update-status` (Karyawan only). This is the laundry status
  mutation gateway; it is separate from general `bi.orders.manage` which
  covers broader order management operations.
- **Delivery task status** via V1 `PATCH /api/v1/delivery-tasks/{task}/status`
  uses `delivery.update`. The approved permission matrix grants this to
  **Karyawan and Kurir**, with assignment verification (`delivery.assign`,
  `delivery.verify`) checked per-task. The courier status transition
  is a separate approved flow for outlet staff.
